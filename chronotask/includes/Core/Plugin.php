<?php
namespace ChronoTask\Core;

use ChronoTask\Database\Schema;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/** Orquestrador: registra hooks. Controllers REST entram aqui na próxima etapa. */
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

		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
		add_action( 'admin_notices', array( $this, 'vault_notice' ) );
	}

	/** Reexecuta dbDelta quando o plugin é atualizado por FTP/Git (sem reativar). */
	public function maybe_upgrade(): void {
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
