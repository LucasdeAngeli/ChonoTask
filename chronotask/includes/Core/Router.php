<?php
namespace ChronoTask\Core;

use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/**
 * Serve a SPA em /chronotask/ (e qualquer subcaminho, ex.: /chronotask/pasta/12)
 * com template próprio, sem wp_head()/wp_footer() do tema.
 */
class Router {

	public const QUERY_VAR = 'chronotask_route';
	public const SLUG      = 'chronotask';

	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'template_include', array( $this, 'template_include' ), 99 );
		add_filter( 'redirect_canonical', array( $this, 'skip_canonical' ), 10, 2 );
	}

	public function add_rewrite_rules(): void {
		// Captura tudo depois de /chronotask/ para o roteador client-side.
		add_rewrite_rule( '^' . self::SLUG . '(?:/(.*))?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/** @param string[] $vars */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function is_app_request(): bool {
		return null !== get_query_var( self::QUERY_VAR, null );
	}

	public static function url( string $path = '' ): string {
		return home_url( '/' . self::SLUG . '/' . ltrim( $path, '/' ) );
	}

	/** Evita que o WP "corrija" /chronotask/xyz para outra URL. */
	public function skip_canonical( $redirect, $requested ) {
		return self::is_app_request() ? false : $redirect;
	}

	public function template_include( string $template ): string {
		if ( ! self::is_app_request() ) {
			return $template;
		}

		self::send_headers();

		// Avatares enviados (arquivos do vault): rota GET autenticada, fora da SPA.
		if ( preg_match( '#^avatar/(\d+)$#', (string) get_query_var( self::QUERY_VAR, '' ), $m ) && is_user_logged_in() ) {
			Avatar::serve( (int) $m[1] );
		}

		// Download de anexos: GET autenticado, só equipe (ver AttachmentsController::serve_download).
		if ( preg_match( '#^download/(\d+)$#', (string) get_query_var( self::QUERY_VAR, '' ), $m ) && is_user_logged_in() ) {
			\ChronoTask\Api\AttachmentsController::serve_download( (int) $m[1], ! empty( $_GET['inline'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}

		if ( ! is_user_logged_in() ) {
			// Login via wp-login.php (protegido pelo AuthGuard); volta para a SPA depois.
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}

		if ( ! PermissionManager::can( PermissionManager::CAP_ACCESS ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar o ChronoTask.', 'chronotask' ), '', array( 'response' => 403 ) );
		}

		$shell = CHRONOTASK_DIR . 'templates/app-shell.php';
		return is_readable( $shell ) ? $shell : $template;
	}

	private static function send_headers(): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: same-origin' );
		// Sem recursos de terceiros: fontes, ícones e avatares são locais (data: e mesmo domínio).
		header( "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'" );
	}

	/** Dados entregues ao JS (somente do usuário autenticado; nada de taxas/segredos). */
	public static function client_config(): array {
		$user = wp_get_current_user();
		return array(
			'version'   => CHRONOTASK_VERSION,
			'supportText' => (string) get_option( 'chronotask_support_text', '' ),
			'maxUploadMb' => (int) round( \ChronoTask\Security\SecureStorage::max_bytes() / 1048576 ),
			'baseUrl'   => self::url(),
			'restUrl'   => esc_url_raw( rest_url( 'chronotask/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'wpAdmin'   => current_user_can( 'manage_options' ) ? admin_url() : '',
			'logoutUrl' => wp_logout_url( self::url() ),
			'theme'     => get_user_meta( $user->ID, 'chronotask_theme', true ) ?: '', // vazio = ainda não escolheu: segue o tema do sistema
			'user'      => array(
				'id'     => (int) $user->ID,
				'name'   => $user->display_name,
				'avatar' => Avatar::url( (int) $user->ID ),
				'caps'   => array(
					'viewAll'  => PermissionManager::can( PermissionManager::CAP_VIEW_ALL ),
					'manage'   => PermissionManager::can( PermissionManager::CAP_MANAGE_TASKS ),
					'workspace'=> PermissionManager::can( PermissionManager::CAP_MANAGE_WS ),
					'rates'    => PermissionManager::can( PermissionManager::CAP_VIEW_RATES ),
					'time'     => PermissionManager::can( PermissionManager::CAP_LOG_TIME ),
					'export'   => PermissionManager::can( PermissionManager::CAP_EXPORT ),
					'team'     => PermissionManager::can( PermissionManager::CAP_MANAGE_TEAM ) || PermissionManager::can( PermissionManager::CAP_MANAGE_MEMBERS ),
					'admin'    => current_user_can( 'manage_options' ),
					'client'   => PermissionManager::is_client(),
				),
			),
		);
	}
}
