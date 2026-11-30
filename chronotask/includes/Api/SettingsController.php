<?php
namespace ChronoTask\Api;

use ChronoTask\Core\Health;
use ChronoTask\Core\Helper;
use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\WorkspaceRepository;
use ChronoTask\Security\InviteService;
use ChronoTask\Security\PermissionManager;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/** Configurações: workspace, clientes/pastas, tags, equipe (papéis, vínculo de Cliente, taxas) e armazenamento. */
class SettingsController extends RestController {

	private WorkspaceRepository $ws;
	private AuditRepository $audit;

	public function __construct() {
		$this->ws    = new WorkspaceRepository();
		$this->audit = new AuditRepository();
	}

	public function register_routes(): void {
		$manage = $this->can( PermissionManager::CAP_MANAGE_WS );
		$team   = static function () {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'ct_unauthenticated', 'Autenticação necessária.', array( 'status' => 401 ) );
			}
			return ( PermissionManager::can( PermissionManager::CAP_MANAGE_TEAM ) || PermissionManager::can( PermissionManager::CAP_MANAGE_MEMBERS ) ) ?: new \WP_Error( 'ct_forbidden', 'Sem permissão.', array( 'status' => 403 ) );
		};
		$admin  = static fn() => current_user_can( 'manage_options' ) ?: new \WP_Error( 'ct_forbidden', 'Somente administradores.', array( 'status' => 403 ) );
		$id     = array( 'id' => array( 'validate_callback' => static fn( $v ) => ctype_digit( (string) $v ) ) );

		register_rest_route( self::NS, '/settings', array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $manage ) );
		register_rest_route( self::NS, '/settings/workspace', array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_workspace' ), 'permission_callback' => $manage ) );
		register_rest_route( self::NS, '/clientes/(?P<id>\d+)', array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_cliente' ), 'permission_callback' => $manage, 'args' => $id ) );
		register_rest_route( self::NS, '/pastas/(?P<id>\d+)', array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_pasta' ), 'permission_callback' => $manage, 'args' => $id ) );
		register_rest_route( self::NS, '/tags', array( 'methods' => 'POST', 'callback' => array( $this, 'create_tag' ), 'permission_callback' => $manage ) );
		register_rest_route( self::NS, '/tags/(?P<id>\d+)', array(
			array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_tag' ), 'permission_callback' => $manage, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_tag' ), 'permission_callback' => $manage, 'args' => $id ),
		) );
		register_rest_route( self::NS, '/team', array( 'methods' => 'GET', 'callback' => array( $this, 'team' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/team/invite', array( 'methods' => 'POST', 'callback' => array( $this, 'invite' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/team/(?P<id>\d+)/resend', array( 'methods' => 'POST', 'callback' => array( $this, 'resend' ), 'permission_callback' => $team, 'args' => $id ) );
		register_rest_route( self::NS, '/team/(?P<id>\d+)', array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_member' ), 'permission_callback' => $team, 'args' => $id ) );
		register_rest_route( self::NS, '/settings/health', array( 'methods' => 'GET', 'callback' => array( $this, 'health' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/settings/health/test-mail', array( 'methods' => 'POST', 'callback' => array( $this, 'test_mail' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/settings/storage', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'storage' ), 'permission_callback' => $admin ),
			array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_storage' ), 'permission_callback' => $admin ),
		) );
	}

	private function ws_id(): int {
		return (int) $this->ws->default_workspace()['id'];
	}

	public function index(): \WP_REST_Response {
		$ws = $this->ws->default_workspace();
		return $this->ok( array(
			'workspace' => array( 'id' => (int) $ws['id'], 'name' => $ws['name'], 'daily_goal_minutes' => (int) $ws['daily_goal_minutes'], 'weekly_goal_minutes' => (int) $ws['weekly_goal_minutes'], 'daily_task_goal' => (int) get_option( DashboardController::OPT_TASK_GOAL, 5 ), 'support_text' => (string) get_option( 'chronotask_support_text', '' ) ),
			'clientes'  => $this->ws->admin_tree( (int) $ws['id'] ),
			'tags'      => $this->ws->tags_with_usage( (int) $ws['id'] ),
		) );
	}

	/* ------------------------------ Workspace ------------------------------ */

	public function update_workspace( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$b = $this->body( $req );
		$d = array();
		if ( isset( $b['name'] ) ) {
			$name = trim( sanitize_text_field( (string) $b['name'] ) );
			if ( '' === $name || mb_strlen( $name ) > 150 ) {
				return $this->fail( 'ct_invalid', 'Nome do workspace inválido.', 422 );
			}
			$d['name'] = $name;
		}
		foreach ( array( 'daily_goal_minutes' => array( 30, 1440 ), 'weekly_goal_minutes' => array( 60, 10080 ) ) as $f => [ $min, $max ] ) {
			if ( isset( $b[ $f ] ) ) {
				$v = (int) $b[ $f ];
				if ( $v < $min || $v > $max ) {
					return $this->fail( 'ct_invalid', "Valor fora do intervalo permitido ({$min} a {$max} minutos).", 422 );
				}
				$d[ $f ] = $v;
			}
		}
		if ( isset( $b['support_text'] ) ) { // texto puro (aparece em Ajuda e Suporte); o front o exibe como texto
			update_option( 'chronotask_support_text', mb_substr( sanitize_textarea_field( (string) $b['support_text'] ), 0, 600 ), false );
		}
		if ( isset( $b['daily_task_goal'] ) ) {
			$g = (int) $b['daily_task_goal'];
			if ( $g < 1 || $g > 100 ) {
				return $this->fail( 'ct_invalid', 'Meta de tarefas por dia: de 1 a 100.', 422 );
			}
			update_option( DashboardController::OPT_TASK_GOAL, $g, false );
		}
		if ( $d ) {
			$this->ws->update_workspace( $this->ws_id(), $d );
			$this->audit->log( $this->ws_id(), null, $this->user_id(), 'workspace_updated', $d );
		}
		return $this->index();
	}

	/* ------------------------- Clientes e pastas -------------------------- */

	public function update_cliente( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$id = (int) $req['id'];
		if ( ! $this->ws->find_cliente( $id ) ) {
			return $this->fail( 'ct_not_found', 'Cliente não encontrado.', 404 );
		}
		$b = $this->body( $req );
		$d = array();
		if ( isset( $b['name'] ) ) {
			$name = trim( sanitize_text_field( (string) $b['name'] ) );
			if ( '' === $name || mb_strlen( $name ) > 150 ) {
				return $this->fail( 'ct_invalid', 'Nome inválido.', 422 );
			}
			$d['name'] = $name;
		}
		if ( isset( $b['code'] ) ) { // só afeta códigos de tarefas NOVAS
			$code = substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $b['code'] ) ?? '' ), 0, 8 );
			if ( '' === $code ) {
				return $this->fail( 'ct_invalid', 'Sigla inválida.', 422 );
			}
			$d['code'] = $code;
		}
		if ( isset( $b['color'] ) ) {
			$d['color_hex'] = Helper::hex_color( $b['color'] );
		}
		if ( isset( $b['status'] ) ) {
			if ( ! in_array( $b['status'], array( 'active', 'archived' ), true ) ) {
				return $this->fail( 'ct_invalid', 'Status inválido.', 422 );
			}
			$d['status'] = $b['status'];
		}
		$this->ws->update_cliente( $id, $d );
		$this->audit->log( $this->ws_id(), null, $this->user_id(), 'cliente_updated', array( 'id' => $id ) + $d );
		return $this->ok( array( 'ok' => true ) );
	}

	public function update_pasta( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$id = (int) $req['id'];
		if ( ! $this->ws->find_pasta( $id ) ) {
			return $this->fail( 'ct_not_found', 'Pasta não encontrada.', 404 );
		}
		$b = $this->body( $req );
		$d = array();
		if ( isset( $b['name'] ) ) {
			$name = trim( sanitize_text_field( (string) $b['name'] ) );
			if ( '' === $name || mb_strlen( $name ) > 150 ) {
				return $this->fail( 'ct_invalid', 'Nome inválido.', 422 );
			}
			$d['name'] = $name;
		}
		if ( isset( $b['color'] ) ) {
			$d['color_hex'] = Helper::hex_color( $b['color'] );
		}
		if ( isset( $b['campaign_status'] ) ) {
			$d['campaign_status'] = mb_substr( sanitize_text_field( (string) $b['campaign_status'] ), 0, 60 );
		}
		if ( isset( $b['budget_minutes'] ) ) {
			$d['budget_minutes'] = min( 10000000, max( 0, (int) $b['budget_minutes'] ) );
		}
		if ( isset( $b['is_client_visible'] ) ) {
			$d['is_client_visible'] = $b['is_client_visible'] ? 1 : 0;
		}
		$this->ws->update_pasta( $id, $d );
		$this->audit->log( $this->ws_id(), null, $this->user_id(), 'pasta_updated', array( 'id' => $id ) + $d );
		return $this->ok( array( 'ok' => true ) );
	}

	/* -------------------------------- Tags --------------------------------- */

	/** @return array{0:string,1:string}|\WP_Error */
	private function tag_fields( array $b ) {
		$name = mb_substr( ltrim( trim( sanitize_text_field( (string) ( $b['name'] ?? '' ) ) ), '#' ), 0, 60 );
		if ( '' === $name ) {
			return $this->fail( 'ct_invalid', 'Nome da tag obrigatório.', 422 );
		}
		return array( $name, Helper::hex_color( $b['color'] ?? '' ) );
	}

	public function create_tag( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$f = $this->tag_fields( $this->body( $req ) );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( $this->ws->tag_by_name( $this->ws_id(), $f[0] ) ) {
			return $this->fail( 'ct_duplicate', 'Já existe uma tag com esse nome.', 409 );
		}
		return $this->ok( array( 'id' => $this->ws->create_tag( $this->ws_id(), $f[0], $f[1] ) ), 201 );
	}

	public function update_tag( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$tag = $this->ws->find_tag( (int) $req['id'] );
		$f   = $this->tag_fields( $this->body( $req ) );
		if ( ! $tag ) {
			return $this->fail( 'ct_not_found', 'Tag não encontrada.', 404 );
		}
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$other = $this->ws->tag_by_name( (int) $tag['workspace_id'], $f[0] );
		if ( $other && (int) $other['id'] !== (int) $tag['id'] ) {
			return $this->fail( 'ct_duplicate', 'Já existe uma tag com esse nome.', 409 );
		}
		$this->ws->update_tag( (int) $tag['id'], $f[0], $f[1] );
		return $this->ok( array( 'ok' => true ) );
	}

	public function delete_tag( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( ! $this->ws->find_tag( (int) $req['id'] ) ) {
			return $this->fail( 'ct_not_found', 'Tag não encontrada.', 404 );
		}
		$this->ws->delete_tag( (int) $req['id'] );
		return $this->ok( array( 'deleted' => true ) );
	}

	/* -------------------------------- Equipe -------------------------------- */

	public function team(): \WP_REST_Response {
		$me        = $this->user_id();
		$is_admin  = PermissionManager::can( PermissionManager::CAP_MANAGE_TEAM );
		$see_rates = PermissionManager::can( PermissionManager::CAP_VIEW_RATES );
		$out       = array();
		foreach ( get_users( array( 'number' => 500, 'orderby' => 'display_name' ) ) as $u ) {
			$role    = PermissionManager::role_of( $u );
			$invited = (bool) get_user_meta( $u->ID, InviteService::META_INVITED_AT, true );
			// Gestor só enxerga quem já faz parte do ChronoTask (não lista todos os usuários do WordPress).
			if ( ! $is_admin && 'none' === $role && ! $invited ) {
				continue;
			}
			$ids   = get_user_meta( $u->ID, WorkspaceRepository::META_CLIENT_IDS, true );
			$out[] = array(
				'id'         => (int) $u->ID,
				'name'       => $u->display_name,
				'login'      => $u->user_login,
				'avatar'     => \ChronoTask\Core\Avatar::url( (int) $u->ID ),
				'role'       => $role,
				'client_ids' => is_array( $ids ) ? array_map( 'intval', $ids ) : array(),
				'is_self'    => (int) $u->ID === $me,
				'pending'    => $invited && ! get_user_meta( $u->ID, InviteService::META_LAST_LOGIN, true ), // convite ainda não aceito
				'locked'     => 'admin' === $role || ! PermissionManager::can_assign( $me, $role, $role ), // sem poder de edição sobre este usuário
				'rate'       => $see_rates ? (float) Helper::user_rate( $u->ID ) : null, // nunca enviado sem ct_view_rates
			);
		}
		return $this->ok( array(
			'users'          => $out,
			'can_edit_rates' => $see_rates,
			'assignable'     => $is_admin ? array( 'none', 'colaborador', 'gestor', 'cliente' ) : array( 'none', 'colaborador', 'cliente' ),
		) );
	}

	public function invite( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		// Limite por hora: impede usar o convite como relé de e-mail.
		if ( $err = $this->throttle( 'invite', 20, HOUR_IN_SECONDS ) ) {
			return $err;
		}
		$b   = $this->body( $req );
		$res = InviteService::invite( (string) ( $b['name'] ?? '' ), (string) ( $b['email'] ?? '' ), (string) ( $b['role'] ?? '' ), (array) ( $b['client_ids'] ?? array() ), $this->user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		// O e-mail da pessoa não vai para o log (LGPD): só o ID e o papel.
		$this->audit->log( $this->ws_id(), null, $this->user_id(), 'user_invited', array( 'user' => $res['user_id'], 'role' => $b['role'], 'created' => $res['created'] ) );
		return $this->ok( array( 'user_id' => $res['user_id'], 'created' => $res['created'], 'mail_sent' => $res['mail_sent'] ) + (array) $this->team()->get_data(), 201 );
	}

	public function resend( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'invite', 20, HOUR_IN_SECONDS ) ) {
			return $err;
		}
		$sent = InviteService::resend( (int) $req['id'], $this->user_id() );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		return $this->ok( array( 'mail_sent' => $sent ) );
	}

	public function update_member( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'team_write', 60 ) ) {
			return $err;
		}
		$uid  = (int) $req['id'];
		$user = get_userdata( $uid );
		$b    = $this->body( $req );
		if ( ! $user ) {
			return $this->fail( 'ct_not_found', 'Usuário não encontrado.', 404 );
		}
		$cur = PermissionManager::role_of( $user );
		if ( ! PermissionManager::can_assign( $this->user_id(), $cur, $cur ) && ! ( 'admin' === $cur && PermissionManager::can( PermissionManager::CAP_MANAGE_TEAM ) ) ) {
			return $this->fail( 'ct_forbidden_role', 'Você não tem permissão sobre este usuário.', 403 );
		}
		$changes = array();

		if ( isset( $b['role'] ) ) {
			$res = PermissionManager::set_user_role( $uid, (string) $b['role'], $this->user_id() );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$changes['role'] = $b['role'];
		}
		$role = PermissionManager::role_of( get_userdata( $uid ) );

		if ( array_key_exists( 'client_ids', $b ) ) {
			$ids = array();
			if ( 'cliente' === $role ) {
				foreach ( (array) $b['client_ids'] as $cid ) {
					if ( $this->ws->find_cliente( absint( $cid ) ) ) {
						$ids[] = absint( $cid );
					}
				}
			}
			update_user_meta( $uid, WorkspaceRepository::META_CLIENT_IDS, array_values( array_unique( $ids ) ) );
			$changes['client_ids'] = $ids;
		} elseif ( isset( $changes['role'] ) && 'cliente' !== $role ) {
			delete_user_meta( $uid, WorkspaceRepository::META_CLIENT_IDS ); // saiu do perfil Cliente: perde o escopo
		}

		if ( array_key_exists( 'rate', $b ) ) {
			if ( ! PermissionManager::can( PermissionManager::CAP_VIEW_RATES ) ) {
				return $this->fail( 'ct_forbidden', 'Sem permissão para alterar taxas.', 403 );
			}
			$rate = is_numeric( $b['rate'] ) ? (float) $b['rate'] : -1;
			if ( $rate < 0 || $rate > 100000 ) {
				return $this->fail( 'ct_invalid', 'Taxa inválida.', 422 );
			}
			update_user_meta( $uid, Helper::META_RATE, number_format( $rate, 2, '.', '' ) );
			$changes['rate_changed'] = true; // o valor em si não vai para o log
		}
		if ( $changes ) {
			$this->audit->log( $this->ws_id(), null, $this->user_id(), 'team_updated', array( 'user' => $uid ) + $changes );
		}
		return $this->team();
	}

	/* ------------------------------ Diagnóstico ------------------------------ */

	public function health(): \WP_REST_Response {
		$checks = Health::evaluate( Health::collect() );
		return $this->ok( array( 'checks' => $checks, 'summary' => Health::summary( $checks ) ) );
	}

	/** E-mail de teste para o próprio administrador (valida o envio de e-mails do site). */
	public function test_mail(): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'test_mail', 5, HOUR_IN_SECONDS ) ) {
			return $err;
		}
		$user = wp_get_current_user();
		$ok   = wp_mail( $user->user_email, 'ChronoTask — e-mail de teste', "Se você recebeu esta mensagem, o envio de e-mails do site está funcionando.\n\nConvites, avisos e o resumo diário usam o mesmo caminho." );
		return $ok ? $this->ok( array( 'sent' => true ) ) : $this->fail( 'ct_mail_failed', 'O WordPress não conseguiu enviar o e-mail. Configure um plugin de SMTP ou verifique a função mail() da hospedagem.', 502 );
	}

	/* ------------------------------ Armazenamento ------------------------------ */

	public function storage(): \WP_REST_Response {
		$st = SecureStorage::status();
		return $this->ok( array(
			'status'        => $st,
			'custom_path'   => (string) get_option( SecureStorage::OPT_CUSTOM_PATH, '' ),
			'constant_set'  => defined( 'CHRONOTASK_VAULT_PATH' ),
			'max_upload_mb' => (int) get_option( SecureStorage::OPT_MAX_MB, SecureStorage::DEFAULT_MAX_MB ),
			'purge_on_uninstall' => (bool) get_option( 'chronotask_purge_on_uninstall' ),
			'purge_vault'        => (bool) get_option( 'chronotask_purge_vault' ),
		) );
	}

	public function update_storage( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$b = $this->body( $req );
		if ( isset( $b['custom_path'] ) ) {
			$path = trim( (string) $b['custom_path'] );
			if ( '' !== $path && ( ! preg_match( '#^(/|[A-Za-z]:[\\\\/])#', $path ) || false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) ) {
				return $this->fail( 'ct_invalid', 'Informe um caminho absoluto, sem "..".', 422 );
			}
			update_option( SecureStorage::OPT_CUSTOM_PATH, $path, false );
		}
		if ( isset( $b['max_upload_mb'] ) ) {
			update_option( SecureStorage::OPT_MAX_MB, min( 50, max( 1, (int) $b['max_upload_mb'] ) ), false );
		}
		foreach ( array( 'purge_on_uninstall' => 'chronotask_purge_on_uninstall', 'purge_vault' => 'chronotask_purge_vault' ) as $k => $opt ) {
			if ( isset( $b[ $k ] ) ) {
				update_option( $opt, $b[ $k ] ? 1 : 0, false );
			}
		}
		SecureStorage::bootstrap(); // revalida o caminho e atualiza o diagnóstico
		$this->audit->log( $this->ws_id(), null, $this->user_id(), 'storage_updated', array( 'custom_path' => (string) get_option( SecureStorage::OPT_CUSTOM_PATH, '' ) ) );
		return $this->storage();
	}
}
