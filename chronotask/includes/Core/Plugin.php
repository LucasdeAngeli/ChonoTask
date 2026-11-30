<?php
namespace ChronoTask\Core;

use ChronoTask\Database\Schema;
use ChronoTask\Api\TasksController;
use ChronoTask\Api\AttachmentsController;
use ChronoTask\Api\DashboardController;
use ChronoTask\Api\NotificationsController;
use ChronoTask\Api\PlanningController;
use ChronoTask\Api\ReportsController;
use ChronoTask\Api\SettingsController;
use ChronoTask\Api\TimeLogsController;
use ChronoTask\Api\WorkspaceController;
use ChronoTask\Database\TimeLogRepository;
use ChronoTask\Security\AuthGuard;
use ChronoTask\Security\PermissionManager;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/** Orquestrador: registra hooks, rotas REST e proteção de login. */
final class Plugin {

	private static ?Plugin $instance = null;
	private bool $booted             = false;

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		( new Router() )->register();
		( new AuthGuard() )->register();
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		add_action( 'chronotask_daily_cleanup', array( new TimeLogRepository(), 'close_stale' ) );
		add_action( Notifier::HOOK_SCAN, array( Notifier::class, 'scan_deadlines' ) );
		add_action( Notifier::HOOK_DIGEST, array( Notifier::class, 'send_digests' ) );
		add_action( Notifier::HOOK_EMAIL, array( Notifier::class, 'send_email' ) );

		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
		add_action( 'admin_notices', array( $this, 'vault_notice' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 80 );
		add_filter( 'plugin_action_links_' . plugin_basename( CHRONOTASK_FILE ), array( $this, 'action_links' ) );
	}

	/** Atalho no menu do painel: o app vive em /chronotask/ (fora do wp-admin), então o item apenas redireciona. */
	public function admin_menu(): void {
		$hook = add_menu_page( 'ChronoTask', 'ChronoTask', PermissionManager::CAP_ACCESS, 'chronotask', '__return_null', 'dashicons-clock', 3 );
		add_action( 'load-' . $hook, static function () {
			wp_safe_redirect( Router::url() );
			exit;
		} );
	}

	public function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( current_user_can( PermissionManager::CAP_ACCESS ) ) {
			$bar->add_node( array( 'id' => 'chronotask', 'title' => '<span class="ab-icon dashicons dashicons-clock" style="margin-top:2px"></span> ChronoTask', 'href' => Router::url() ) );
		}
	}

	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( Router::url() ) . '">Abrir ChronoTask</a>' );
		return $links;
	}

	public function register_rest(): void {
		foreach ( array( new WorkspaceController(), new TasksController(), new TimeLogsController(), new SettingsController(), new DashboardController(), new PlanningController(), new ReportsController(), new AttachmentsController(), new NotificationsController() ) as $controller ) {
			$controller->register_routes();
		}
	}

	/** Reexecuta dbDelta quando o plugin é atualizado por FTP/Git (sem reativar). */
	public function maybe_upgrade(): void {
		Activator::schedule_events(); // idempotente: garante os crons também em atualizações sem reativar
		if ( get_option( PermissionManager::OPT_ROLES_VERSION ) !== PermissionManager::ROLES_VERSION ) {
			PermissionManager::register_roles();
		}
		if ( Schema::needs_migration() ) {
			Schema::migrate();
			flush_rewrite_rules( false );
		}
	}

	/** Avisa administradores se o vault não está seguro. */
	public function vault_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = get_option( SecureStorage::OPT_RESOLVED );
		if ( ! is_array( $status ) ) {
			return;
		}
		$messages = (array) ( $status['warnings'] ?? array() );
		if ( empty( $status['ok'] ) ) {
			$messages[] = 'O armazenamento de anexos do ChronoTask não está funcional.';
		}
		if ( ! $messages ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>ChronoTask:</strong></p><ul>';
		foreach ( $messages as $m ) {
			echo '<li>' . esc_html( $m ) . '</li>';
		}
		echo '</ul></div>';
	}
}
