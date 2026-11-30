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

		if ( ! wp_next_scheduled( 'chronotask_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'chronotask_daily_cleanup' );
		}

		( new Router() )->add_rewrite_rules();
		flush_rewrite_rules( false );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'chronotask_daily_cleanup' );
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
