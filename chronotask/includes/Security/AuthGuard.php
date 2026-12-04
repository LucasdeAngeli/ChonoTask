<?php
namespace ChronoTask\Security;

use ChronoTask\Core\Helper;
use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Anti-brute-force acoplado ao login padrão do WordPress (authenticate / wp_login_failed).
 *
 * Regras:
 *  - 3 falhas seguidas            => bloqueio de 10 min (nível 1)
 *  - nova falha em até 30 min após
 *    o desbloqueio (reincidência) => bloqueio rígido de 60 min (nível 2)
 *  - login com sucesso            => zera o contador
 * O bloqueio vale por usuário (qualquer IP) E por IP (qualquer usuário),
 * para barrar tanto ataque a uma conta quanto "password spraying".
 * Identificador e IP são guardados apenas como HMAC (LGPD).
 */
class AuthGuard {

	public const MAX_ATTEMPTS     = 3;
	public const LOCK1_SECONDS    = 600;
	public const LOCK2_SECONDS    = 3600;
	public const RECIDIVISM_WINDOW = 1800;

	public function register(): void {
		add_filter( 'authenticate', array( $this, 'block_if_locked' ), 1, 2 );
		add_action( 'wp_login_failed', array( $this, 'record_failure' ), 10, 1 );
		add_action( 'wp_login', array( $this, 'record_success' ), 10, 2 );
		add_action( 'chronotask_daily_cleanup', array( $this, 'cleanup' ) );
	}

	/** @param mixed $user */
	public function block_if_locked( $user, $username ) {
		if ( ! is_string( $username ) || '' === $username ) {
			return $user;
		}
		$wait = $this->seconds_locked( $username );
		if ( $wait > 0 ) {
			return new \WP_Error(
				'ct_locked',
				sprintf( 'Muitas tentativas de login. Tente novamente em %d minuto(s).', (int) ceil( $wait / 60 ) )
			);
		}
		return $user;
	}

	public function record_failure( $username ): void {
		global $wpdb;
		if ( ! is_string( $username ) || '' === $username ) {
			return;
		}
		$table = Schema::table( 'login_attempts' );
		$id    = $this->ident( $username );
		$ip    = Helper::ip_hash();
		$now   = time();

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE identifier_hash = %s AND ip_hash = %s", $id, $ip ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			$wpdb->insert( $table, array( 'identifier_hash' => $id, 'ip_hash' => $ip, 'attempts_count' => 0, 'lock_level' => 0 ), array( '%s', '%s', '%d', '%d' ) );
			$row = array( 'attempts_count' => 0, 'lock_level' => 0, 'locked_until' => null, 'last_attempt_at' => gmdate( 'Y-m-d H:i:s', $now ) );
		}

		if ( ! empty( $row['locked_until'] ) && strtotime( $row['locked_until'] . ' UTC' ) > $now ) {
			return; // já bloqueado: tentativas barradas não contam nem estendem o bloqueio
		}
		$attempts = (int) $row['attempts_count'] + 1;
		$level    = (int) $row['lock_level'];
		$until    = null;

		$locked_until_ts = $row['locked_until'] ? strtotime( $row['locked_until'] . ' UTC' ) : 0;
		$recidivism      = $level >= 1 && $locked_until_ts > 0 && $now > $locked_until_ts && ( $now - $locked_until_ts ) <= self::RECIDIVISM_WINDOW;

		if ( $recidivism ) {
			$level    = 2;
			$until    = $now + self::LOCK2_SECONDS;
			$attempts = 0;
		} elseif ( $attempts >= self::MAX_ATTEMPTS ) {
			$level    = max( 1, $level );
			$until    = $now + ( $level >= 2 ? self::LOCK2_SECONDS : self::LOCK1_SECONDS );
			$attempts = 0;
		}

		$wpdb->update(
			$table,
			array(
				'attempts_count'  => $attempts,
				'lock_level'      => $level,
				'locked_until'    => $until ? gmdate( 'Y-m-d H:i:s', $until ) : $row['locked_until'],
				'last_attempt_at' => gmdate( 'Y-m-d H:i:s', $now ),
			),
			array( 'identifier_hash' => $id, 'ip_hash' => $ip ),
			array( '%d', '%d', '%s', '%s' ),
			array( '%s', '%s' )
		);

		if ( $until ) {
			( new AuditRepository() )->log( 0, null, 0, 'login_locked', array( 'level' => $level, 'minutes' => (int) ( ( $until - $now ) / 60 ) ) );
		}
	}

	public function record_success( $username, $user = null ): void {
		global $wpdb;
		if ( $user instanceof \WP_User ) {
			update_user_meta( $user->ID, InviteService::META_LAST_LOGIN, time() ); // marca convite como aceito
		}
		if ( is_string( $username ) && '' !== $username ) {
			$wpdb->delete( Schema::table( 'login_attempts' ), array( 'identifier_hash' => $this->ident( $username ), 'ip_hash' => Helper::ip_hash() ), array( '%s', '%s' ) );
		}
	}

	/** Segundos restantes de bloqueio (0 = liberado) por usuário OU por IP. */
	public function seconds_locked( string $username ): int {
		global $wpdb;
		$table = Schema::table( 'login_attempts' );
		$until = $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB
			"SELECT MAX(locked_until) FROM {$table} WHERE locked_until > UTC_TIMESTAMP() AND (identifier_hash = %s OR ip_hash = %s)",
			$this->ident( $username ),
			Helper::ip_hash()
		) );
		return $until ? max( 0, strtotime( $until . ' UTC' ) - time() ) : 0;
	}

	/** Remove registros antigos (cron diário). Mantém os bloqueios ainda ativos. */
	public function cleanup(): void {
		global $wpdb;
		$table = Schema::table( 'login_attempts' );
		$wpdb->query( "DELETE FROM {$table} WHERE last_attempt_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY) AND (locked_until IS NULL OR locked_until < UTC_TIMESTAMP())" ); // phpcs:ignore WordPress.DB
	}

	private function ident( string $username ): string {
		return hash_hmac( 'sha256', strtolower( trim( $username ) ), wp_salt( 'auth' ) );
	}
}
