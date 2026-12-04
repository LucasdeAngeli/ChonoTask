<?php
namespace ChronoTask\Security;

use ChronoTask\Core\Router;
use ChronoTask\Database\WorkspaceRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Convite de usuários por e-mail (cria o usuário do WP com o papel do ChronoTask e envia o link
 * para o próprio usuário definir a senha — nenhuma senha trafega por e-mail).
 *
 * Quem pode convidar quem: ver PermissionManager::can_assign().
 *  - Gestor: apenas Colaborador/Cliente, e só e-mails que ainda NÃO existem no site;
 *  - Administrador: qualquer papel; também pode liberar acesso a um usuário que já existe no WP.
 */
class InviteService {

	public const META_INVITED_AT = 'chronotask_invited_at';
	public const META_LAST_LOGIN = 'chronotask_last_login';

	/** Login único a partir do e-mail: "ana.souza@x.com" => "ana.souza", "ana.souza2"... */
	public static function login_from_email( string $email ): string {
		$base = sanitize_user( strstr( $email, '@', true ) ?: 'usuario', true );
		$base = substr( '' !== $base ? $base : 'usuario', 0, 50 );
		$login = $base;
		for ( $i = 2; username_exists( $login ); $i++ ) {
			$login = $base . $i;
		}
		return $login;
	}

	/**
	 * @param int[] $client_ids  Só usado no papel "cliente".
	 * @return array{user_id:int,created:bool,mail_sent:bool}|\WP_Error
	 */
	public static function invite( string $name, string $email, string $role, array $client_ids, int $actor_id ) {
		$email = sanitize_email( $email );
		$name  = trim( preg_replace( '/[\r\n]+/', ' ', sanitize_text_field( $name ) ) ?? '' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'ct_invalid_email', 'E-mail inválido.', array( 'status' => 422 ) );
		}
		if ( '' === $name || mb_strlen( $name ) > 100 ) {
			return new \WP_Error( 'ct_invalid_name', 'Informe o nome (até 100 caracteres).', array( 'status' => 422 ) );
		}
		if ( ! in_array( $role, array( 'gestor', 'colaborador', 'cliente' ), true ) ) {
			return new \WP_Error( 'ct_invalid_role', 'Papel inválido.', array( 'status' => 422 ) );
		}
		if ( ! PermissionManager::can_assign( $actor_id, 'none', $role ) ) {
			return new \WP_Error( 'ct_forbidden_role', 'Você não tem permissão para convidar esse papel.', array( 'status' => 403 ) );
		}

		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			if ( PermissionManager::role_of( $existing ) !== 'none' ) {
				return new \WP_Error( 'ct_already_member', 'Essa pessoa já faz parte do ChronoTask.', array( 'status' => 409 ) );
			}
			if ( ! user_can( $actor_id, PermissionManager::CAP_MANAGE_TEAM ) ) {
				// Mensagem neutra: não confirma a quem não é administrador se o e-mail existe no site (evita enumeração de usuários).
				return new \WP_Error( 'ct_email_taken', 'Não foi possível convidar este e-mail. Peça a um administrador para concluir o convite.', array( 'status' => 409 ) );
			}
			$res = PermissionManager::set_user_role( (int) $existing->ID, $role, $actor_id );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			self::save_clients( (int) $existing->ID, $role, $client_ids );
			return array( 'user_id' => (int) $existing->ID, 'created' => false, 'mail_sent' => self::send_mail( $existing, false ) );
		}

		$map     = array( 'gestor' => PermissionManager::ROLE_MANAGER, 'colaborador' => PermissionManager::ROLE_MEMBER, 'cliente' => PermissionManager::ROLE_CLIENT );
		$user_id = wp_insert_user( array(
			'user_login'           => self::login_from_email( $email ),
			'user_email'           => $email,
			'user_pass'            => wp_generate_password( 32, true, true ),
			'display_name'         => $name,
			'first_name'           => $name,
			'role'                 => $map[ $role ],
			'show_admin_bar_front' => 'false',
		) );
		if ( is_wp_error( $user_id ) ) {
			return new \WP_Error( 'ct_user_create', 'Não foi possível criar o usuário.', array( 'status' => 500 ) );
		}
		update_user_meta( $user_id, self::META_INVITED_AT, time() );
		self::save_clients( (int) $user_id, $role, $client_ids );

		return array( 'user_id' => (int) $user_id, 'created' => true, 'mail_sent' => self::send_mail( get_userdata( $user_id ), true ) );
	}

	/** Reenvia o link (novo) para quem foi convidado e ainda não entrou. */
	public static function resend( int $user_id, int $actor_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! get_user_meta( $user_id, self::META_INVITED_AT, true ) || get_user_meta( $user_id, self::META_LAST_LOGIN, true ) ) {
			return new \WP_Error( 'ct_not_pending', 'Só é possível reenviar para convites pendentes.', array( 'status' => 422 ) );
		}
		$role = PermissionManager::role_of( $user );
		if ( ! PermissionManager::can_assign( $actor_id, $role, $role ) ) {
			return new \WP_Error( 'ct_forbidden_role', 'Sem permissão sobre esse usuário.', array( 'status' => 403 ) );
		}
		return self::send_mail( $user, true );
	}

	private static function save_clients( int $user_id, string $role, array $client_ids ): void {
		if ( 'cliente' !== $role ) {
			return;
		}
		$repo = new WorkspaceRepository();
		$ok   = array();
		foreach ( $client_ids as $cid ) {
			if ( $repo->find_cliente( absint( $cid ) ) ) {
				$ok[] = absint( $cid );
			}
		}
		update_user_meta( $user_id, WorkspaceRepository::META_CLIENT_IDS, array_values( array_unique( $ok ) ) );
	}

	private static function send_mail( \WP_User $user, bool $with_password_link ): bool {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array( sprintf( 'Olá, %s!', $user->display_name ), '', sprintf( 'Você recebeu acesso ao ChronoTask (%s).', $site ), '' );

		if ( $with_password_link ) {
			$key = get_password_reset_key( $user );
			if ( is_wp_error( $key ) ) {
				return false;
			}
			$link    = network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );
			$lines[] = 'Defina a sua senha por este link (válido por tempo limitado; se expirar, peça um novo convite):';
			$lines[] = $link;
			$lines[] = '';
			$lines[] = 'Seu usuário: ' . $user->user_login;
		}
		$lines[] = 'Depois de entrar, acesse: ' . Router::url();
		$lines[] = '';
		$lines[] = 'Se você não esperava este convite, ignore esta mensagem.';

		$subject = preg_replace( '/[\r\n]+/', ' ', sprintf( 'Você foi convidado para o ChronoTask — %s', $site ) );
		return (bool) wp_mail( $user->user_email, $subject, implode( "\n", $lines ) );
	}
}
