<?php
namespace ChronoTask\Core;

defined( 'ABSPATH' ) || exit;

class Helper {

	/** 3725 => "01:02:05" (contador mono-timer) */
	public static function format_clock( int $seconds ): string {
		$seconds = max( 0, $seconds );
		return sprintf( '%02d:%02d:%02d', intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 );
	}

	/** 5400 => "1h 30m" */
	public static function format_hours( int $seconds ): string {
		$seconds = max( 0, $seconds );
		$h       = intdiv( $seconds, 3600 );
		$m       = intdiv( $seconds % 3600, 60 );
		return $h > 0 ? sprintf( '%dh %02dm', $h, $m ) : sprintf( '%dm', $m );
	}

	/** Código de tarefa: ("AQ", 1082) => "#AQ-1082" */
	public static function task_code( string $client_code, int $sequence ): string {
		$prefix = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $client_code ) ?? '' );
		return sprintf( '#%s-%d', '' !== $prefix ? $prefix : 'CT', $sequence );
	}

	/** Hash do IP (LGPD: nunca gravamos o IP em claro). */
	public static function ip_hash(): string {
		return hash_hmac( 'sha256', self::client_ip(), wp_salt( 'auth' ) );
	}

	/**
	 * IP do cliente. Por padrão é REMOTE_ADDR. Atrás de proxy/CDN todos teriam o mesmo IP (e um atacante bloquearia
	 * o login de todo mundo), então o administrador pode declarar no wp-config.php o cabeçalho CONFIÁVEL:
	 *   define( 'CHRONOTASK_TRUSTED_PROXY_HEADER', 'HTTP_CF_CONNECTING_IP' );   // Cloudflare
	 *   define( 'CHRONOTASK_TRUSTED_PROXY_HEADER', 'HTTP_X_FORWARDED_FOR' );    // só se o proxy SOBRESCREVE o cabeçalho
	 * O cabeçalho nunca é confiado sem essa constante (senão qualquer um forjaria o IP).
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security
		if ( defined( 'CHRONOTASK_TRUSTED_PROXY_HEADER' ) && is_string( CHRONOTASK_TRUSTED_PROXY_HEADER ) && preg_match( '/^HTTP_[A-Z0-9_]+$/', CHRONOTASK_TRUSTED_PROXY_HEADER ) && ! empty( $_SERVER[ CHRONOTASK_TRUSTED_PROXY_HEADER ] ) ) {
			$cand = trim( explode( ',', (string) $_SERVER[ CHRONOTASK_TRUSTED_PROXY_HEADER ] )[0] ); // phpcs:ignore WordPress.Security
			if ( false !== filter_var( $cand, FILTER_VALIDATE_IP ) ) {
				return $cand;
			}
		}
		return $ip;
	}

	public static function hex_color( $value, string $default = '#4648d4' ): string {
		$value = sanitize_hex_color( is_string( $value ) ? $value : '' );
		return $value ?: $default;
	}

	public const META_RATE = 'chronotask_hourly_rate';

	/** Taxa horária do usuário (R$). Dado sensível: nunca enviar a quem não tem ct_view_rates. */
	public static function user_rate( int $user_id ): string {
		$rate = (float) get_user_meta( $user_id, self::META_RATE, true );
		return number_format( max( 0, $rate ), 2, '.', '' );
	}

	/**
	 * URL externa segura para link de anexo: só http/https, com host, sem credenciais embutidas
	 * (anti-phishing "https://banco.com@evil.com"), sem espaços/controles e até 2000 caracteres.
	 */
	public static function safe_url( string $url ): ?string {
		$url = trim( $url, ' ' ); // só espaços nas pontas; NUL/tab/quebras de linha são rejeitados abaixo
		if ( '' === $url || strlen( $url ) > 2000 || preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
			return null;
		}
		$p = parse_url( $url );
		if ( ! $p || ! isset( $p['scheme'], $p['host'] ) || ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) || isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return null;
		}
		return $url;
	}

	public static function asset_url( string $relative ): string {
		return CHRONOTASK_URL . 'assets/' . ltrim( $relative, '/' );
	}

	public static function asset_version( string $relative ): string {
		$file = CHRONOTASK_DIR . 'assets/' . ltrim( $relative, '/' );
		return is_readable( $file ) ? (string) filemtime( $file ) : CHRONOTASK_VERSION;
	}
}
