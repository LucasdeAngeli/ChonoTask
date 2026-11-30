<?php
namespace ChronoTask\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Papéis e capabilities do ChronoTask.
 * Administrador do WP recebe tudo (exceto o portal de cliente).
 */
class PermissionManager {

	public const CAP_ACCESS         = 'ct_access';          // entrar em /chronotask/
	public const CAP_VIEW_ALL       = 'ct_view_all_tasks';  // ver tarefas de todos
	public const CAP_MANAGE_TASKS   = 'ct_manage_tasks';    // criar/editar tarefas
	public const CAP_MANAGE_WS      = 'ct_manage_workspace';// clientes, pastas, tags
	public const CAP_MANAGE_TEAM    = 'ct_manage_team';     // equipe e permissões
	public const CAP_LOG_TIME       = 'ct_log_time';        // cronômetro e apontamentos
	public const CAP_VIEW_RATES     = 'ct_view_rates';      // taxas/valores faturáveis (LGPD)
	public const CAP_EXPORT         = 'ct_export';          // CSV/PDF
	public const CAP_MANAGE_MEMBERS = 'ct_manage_members';  // convidar/gerir Colaboradores e Clientes (Gestor)

	/** Incrementar quando os papéis/capabilities mudarem: Plugin::maybe_upgrade() recria os papéis. */
	public const ROLES_VERSION = '2';
	public const OPT_ROLES_VERSION = 'chronotask_roles_version';
	public const CAP_CLIENT_PORTAL  = 'ct_client_portal';   // perfil Cliente (só vê o que é público)

	public const ROLE_MANAGER  = 'ct_gestor';
	public const ROLE_MEMBER   = 'ct_colaborador';
	public const ROLE_CLIENT   = 'ct_cliente';

	/** @return array<string, array{label:string, caps:string[]}> */
	public static function role_map(): array {
		return array(
			self::ROLE_MANAGER => array(
				'label' => 'ChronoTask — Gestor',
				'caps'  => array(
					self::CAP_ACCESS, self::CAP_VIEW_ALL, self::CAP_MANAGE_TASKS, self::CAP_MANAGE_WS,
					self::CAP_LOG_TIME, self::CAP_VIEW_RATES, self::CAP_EXPORT, self::CAP_MANAGE_MEMBERS,
				),
			),
			self::ROLE_MEMBER  => array(
				'label' => 'ChronoTask — Colaborador',
				'caps'  => array( self::CAP_ACCESS, self::CAP_MANAGE_TASKS, self::CAP_LOG_TIME ),
			),
			self::ROLE_CLIENT  => array(
				'label' => 'ChronoTask — Cliente',
				'caps'  => array( self::CAP_ACCESS, self::CAP_CLIENT_PORTAL ),
			),
		);
	}

	public static function admin_caps(): array {
		return array(
			self::CAP_ACCESS, self::CAP_VIEW_ALL, self::CAP_MANAGE_TASKS, self::CAP_MANAGE_WS,
			self::CAP_MANAGE_TEAM, self::CAP_MANAGE_MEMBERS, self::CAP_LOG_TIME, self::CAP_VIEW_RATES, self::CAP_EXPORT,
		);
	}

	public static function register_roles(): void {
		foreach ( self::role_map() as $slug => $def ) {
			remove_role( $slug ); // recria para refletir mudanças de capabilities em updates
			$caps = array( 'read' => true );
			foreach ( $def['caps'] as $cap ) {
				$caps[ $cap ] = true;
			}
			add_role( $slug, $def['label'], $caps );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::admin_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
		update_option( self::OPT_ROLES_VERSION, self::ROLES_VERSION, false );
	}

	public static function remove_roles(): void {
		foreach ( array_keys( self::role_map() ) as $slug ) {
			remove_role( $slug );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_merge( self::admin_caps(), array( self::CAP_CLIENT_PORTAL ) ) as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}

	/** Papel ChronoTask atual do usuário: 'admin' | 'gestor' | 'colaborador' | 'cliente' | 'none'. */
	public static function role_of( \WP_User $user ): string {
		if ( user_can( $user, 'manage_options' ) ) {
			return 'admin';
		}
		foreach ( array( 'gestor' => self::ROLE_MANAGER, 'colaborador' => self::ROLE_MEMBER, 'cliente' => self::ROLE_CLIENT ) as $key => $slug ) {
			if ( in_array( $slug, (array) $user->roles, true ) ) {
				return $key;
			}
		}
		return 'none';
	}

	/**
	 * Define o papel ChronoTask (gestor|colaborador|cliente|none) preservando os demais papéis do WP.
	 * Administradores do WP e o próprio usuário logado não podem ser alterados (evita escalada e auto-bloqueio).
	 *
	 * @return true|\WP_Error
	 */
	/**
	 * Quem pode atribuir o quê:
	 *  - ct_manage_team (Administrador): qualquer papel do ChronoTask, em qualquer usuário não-admin;
	 *  - ct_manage_members (Gestor): só colaborador/cliente/none, e apenas sobre usuários que hoje são none/colaborador/cliente
	 *    (nunca promove a Gestor, nunca mexe em Gestores).
	 */
	public static function can_assign( int $actor_id, string $current_role, string $new_role ): bool {
		if ( user_can( $actor_id, self::CAP_MANAGE_TEAM ) ) {
			return true;
		}
		if ( ! user_can( $actor_id, self::CAP_MANAGE_MEMBERS ) ) {
			return false;
		}
		$allowed = array( 'none', 'colaborador', 'cliente' );
		return in_array( $current_role, $allowed, true ) && in_array( $new_role, $allowed, true );
	}

	public static function set_user_role( int $user_id, string $role, int $acting_user_id ) {
		$map  = array( 'gestor' => self::ROLE_MANAGER, 'colaborador' => self::ROLE_MEMBER, 'cliente' => self::ROLE_CLIENT );
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'ct_not_found', 'Usuário não encontrado.', array( 'status' => 404 ) );
		}
		if ( 'none' !== $role && ! isset( $map[ $role ] ) ) {
			return new \WP_Error( 'ct_invalid_role', 'Papel inválido.', array( 'status' => 422 ) );
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return new \WP_Error( 'ct_admin_locked', 'Administradores do WordPress têm acesso total e não podem ser alterados aqui.', array( 'status' => 422 ) );
		}
		if ( ! self::can_assign( $acting_user_id, self::role_of( $user ), $role ) ) {
			return new \WP_Error( 'ct_forbidden_role', 'Você não tem permissão para atribuir ou alterar esse papel.', array( 'status' => 403 ) );
		}
		if ( $user_id === $acting_user_id ) {
			return new \WP_Error( 'ct_self_change', 'Você não pode alterar o seu próprio papel.', array( 'status' => 422 ) );
		}
		foreach ( $map as $slug ) {
			$user->remove_role( $slug );
		}
		if ( 'none' !== $role ) {
			$user->add_role( $map[ $role ] );
		}
		return true;
	}

	public static function can( string $cap, ?int $user_id = null ): bool {
		return $user_id ? user_can( $user_id, $cap ) : current_user_can( $cap );
	}

	/** Anexos: só a equipe baixa/vê. Perfil Cliente nunca (mesmo em tarefas visíveis a ele). */
	public static function can_access_attachments( ?int $user_id = null ): bool {
		return self::can( self::CAP_ACCESS, $user_id ) && ! self::is_client( $user_id );
	}

	/** Cliente nunca enxerga tarefas internas nem taxas. */
	public static function is_client( ?int $user_id = null ): bool {
		return self::can( self::CAP_CLIENT_PORTAL, $user_id ) && ! self::can( self::CAP_VIEW_ALL, $user_id );
	}
}
