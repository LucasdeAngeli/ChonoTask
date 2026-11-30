<?php
namespace ChronoTask\Core;

use ChronoTask\Database\Schema;
use ChronoTask\Security\PermissionManager;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

class Activator {

	public const MIN_PHP = '8.0';
	public const MIN_WP  = '6.0';

	public static function activate( bool $network_wide = false ): void {
		global $wp_version;
		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) || version_compare( $wp_version, self::MIN_WP, '<' ) ) {
			deactivate_plugins( plugin_basename( CHRONOTASK_FILE ) );
			wp_die( esc_html( sprintf( 'ChronoTask requer PHP %s+ e WordPress %s+.', self::MIN_PHP, self::MIN_WP ) ) );
		}

		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				self::setup_site();
				restore_current_blog();
			}
			return;
		}
		self::setup_site();
	}

	/** Tudo que é por-site: tabelas, papéis, vault, workspace inicial e rewrite. */
	public static function setup_site(): void {
		Schema::migrate();
		PermissionManager::register_roles();
		SecureStorage::bootstrap();
		self::seed_default_workspace();

		self::schedule_events();

		( new Router() )->add_rewrite_rules();
		flush_rewrite_rules( false );
	}

	/** Agenda os crons (idempotente): limpeza diária, varredura horária de prazos e resumo diário às 07:00 locais. */
	public static function schedule_events(): void {
		if ( ! wp_next_scheduled( 'chronotask_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'chronotask_daily_cleanup' );
		}
		if ( ! wp_next_scheduled( Notifier::HOOK_SCAN ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', Notifier::HOOK_SCAN );
		}
		if ( ! wp_next_scheduled( Notifier::HOOK_DIGEST ) ) {
			$at = new \DateTimeImmutable( 'today 07:00', wp_timezone() );
			if ( $at->getTimestamp() <= time() ) {
				$at = $at->modify( '+1 day' );
			}
			wp_schedule_event( $at->getTimestamp(), 'daily', Notifier::HOOK_DIGEST );
		}
	}

	public static function deactivate(): void {
		foreach ( array( 'chronotask_daily_cleanup', Notifier::HOOK_SCAN, Notifier::HOOK_DIGEST ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		flush_rewrite_rules( false );
		// Tabelas, papéis e arquivos permanecem; remoção só via uninstall.php com flag.
	}

	private static function seed_default_workspace(): void {
		global $wpdb;
		$table = Schema::table( 'workspaces' );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
		if ( $count > 0 ) {
			return;
		}
		$name = get_bloginfo( 'name' ) ?: 'Meu Workspace';
		$wpdb->insert(
			$table,
			array(
				'name' => sanitize_text_field( $name ),
				'slug' => sanitize_title( $name ) ?: 'workspace',
			),
			array( '%s', '%s' )
		);
	}
}
