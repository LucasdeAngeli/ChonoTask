<?php
namespace ChronoTask\Api;

use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/**
 * Base dos controllers. A validação do X-WP-Nonce é feita pelo próprio core do WP
 * (rest_cookie_check_errors): sem nonce válido o usuário é tratado como anônimo,
 * e os permission_callbacks abaixo recusam com 401/403.
 */
abstract class RestController {

	public const NS = 'chronotask/v1';

	abstract public function register_routes(): void;

	/** permission_callback: logado + capability. */
	protected function can( string $cap ): callable {
		return static function () use ( $cap ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'ct_unauthenticated', 'Autenticação necessária.', array( 'status' => 401 ) );
			}
			return PermissionManager::can( $cap ) ?: new \WP_Error( 'ct_forbidden', 'Sem permissão.', array( 'status' => 403 ) );
		};
	}

	protected function ok( $data, int $status = 200 ): \WP_REST_Response {
		return new \WP_REST_Response( $data, $status );
	}

	protected function fail( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/** Limite simples por usuário/janela (padrão: por minuto) para escritas (transient). */
	protected function throttle( string $bucket, int $limit = 120, int $window = MINUTE_IN_SECONDS ): ?\WP_Error {
		$key   = 'ct_rl_' . md5( $bucket . '|' . get_current_user_id() );
		$now   = time();
		$slot  = get_transient( $key ); // janela FIXA: [contagem, início]; escrever não renova o prazo
		if ( ! is_array( $slot ) || ! isset( $slot[1] ) || $now - (int) $slot[1] >= $window ) {
			$slot = array( 0, $now );
		}
		if ( (int) $slot[0] >= $limit ) {
			return $this->fail( 'ct_rate_limited', 'Muitas requisições. Aguarde um instante.', 429 );
		}
		set_transient( $key, array( (int) $slot[0] + 1, (int) $slot[1] ), max( 1, $window - ( $now - (int) $slot[1] ) ) );
		return null;
	}

	protected function user_id(): int {
		return (int) get_current_user_id();
	}

	/** Lê o corpo JSON como array (ignora o que não for array). */
	protected function body( \WP_REST_Request $req ): array {
		$json = $req->get_json_params();
		return is_array( $json ) ? $json : array();
	}
}
