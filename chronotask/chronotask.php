<?php
/**
 * Plugin Name:       ChronoTask
 * Description:       Gestão de tarefas, projetos por cliente, timesheet, calendário e Gantt, em uma SPA isolada em /chronotask/.
 * Version:           1.0.0-rc.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Text Domain:       chronotask
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'CHRONOTASK_VERSION', '1.0.0-rc.1' );
define( 'CHRONOTASK_FILE', __FILE__ );
define( 'CHRONOTASK_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHRONOTASK_URL', plugin_dir_url( __FILE__ ) );

// Autoloader PSR-4. Usa o do Composer se existir; senão, um fallback próprio
// (assim o plugin funciona mesmo sem rodar `composer install` no servidor).
if ( file_exists( CHRONOTASK_DIR . 'vendor/autoload.php' ) ) {
	require_once CHRONOTASK_DIR . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix = 'ChronoTask\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );
			$file     = CHRONOTASK_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \ChronoTask\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \ChronoTask\Core\Activator::class, 'deactivate' ) );

\ChronoTask\Core\Plugin::instance()->boot();
