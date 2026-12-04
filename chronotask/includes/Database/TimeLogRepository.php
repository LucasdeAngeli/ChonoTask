<?php
namespace ChronoTask\Database;

defined( 'ABSPATH' ) || exit;

use ChronoTask\Core\Helper;

/**
 * Sessões de tempo. Regras:
 *  - no máximo UMA sessão ativa (ended_at IS NULL) por usuário; iniciar outra encerra a anterior;
 *  - horários em UTC (gmdate); o cliente converte para o fuso local;
 *  - uma sessão não conta mais que MAX_SESSION_SECONDS (cronômetro esquecido ligado);
 *  - hourly_rate é um snapshot da taxa do usuário no momento do registro (dado sensível: só sai para ct_view_rates).
 */
class TimeLogRepository extends BaseRepository {

	public const MAX_SESSION_SECONDS = 43200; // 12h
	public const MAX_RANGE_ROWS      = 20000; // range() devolve até MAX+1 linhas: quem chama detecta o corte

	public function active( int $user_id ): ?array {
		return $this->row(
			'SELECT l.*, t.code AS task_code, t.title AS task_title FROM ' . $this->t( 'time_logs' ) . ' l JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = l.tarefa_id
			 WHERE l.user_id = %d AND l.ended_at IS NULL ORDER BY l.id DESC LIMIT 1',
			array( $user_id )
		);
	}

	public function find( int $id ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'time_logs' ) . ' WHERE id = %d', array( $id ) );
	}

	/** Encerra a sessão ativa do usuário (se houver). Devolve a sessão encerrada. */
	public function stop_active( int $user_id ): ?array {
		$active = $this->active( $user_id );
		if ( ! $active ) {
			return null;
		}
		$elapsed  = max( 0, time() - strtotime( $active['started_at'] . ' UTC' ) );
		$duration = min( $elapsed, self::MAX_SESSION_SECONDS );
		$this->db()->update(
			$this->t( 'time_logs' ),
			array( 'ended_at' => gmdate( 'Y-m-d H:i:s', strtotime( $active['started_at'] . ' UTC' ) + $duration ), 'duration_seconds' => $duration ),
			array( 'id' => (int) $active['id'] ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		return $this->find( (int) $active['id'] );
	}

	/** @return array{started:array, stopped:?array} */
	public function start( int $workspace_id, int $task_id, int $user_id, bool $billable = true ): array {
		$stopped = $this->stop_active( $user_id );
		$this->db()->insert(
			$this->t( 'time_logs' ),
			array(
				'workspace_id' => $workspace_id,
				'tarefa_id'    => $task_id,
				'user_id'      => $user_id,
				'started_at'   => $this->now(),
				'is_billable'  => (int) $billable,
				'hourly_rate'  => Helper::user_rate( $user_id ), // snapshot: mudar a taxa depois não altera o histórico
			),
			array( '%d', '%d', '%d', '%s', '%d', '%s' )
		);
		return array( 'started' => $this->find( (int) $this->db()->insert_id ), 'stopped' => $stopped );
	}

	/** Meio-dia local (fuso do WP) da data, em UTC "Y-m-d H:i:s" — evita que a sessão caia no dia vizinho. */
	public static function local_noon_utc( string $date ): string {
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		return ( new \DateTimeImmutable( $date . ' 12:00:00', $tz ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/** Início/fim (UTC) do dia local `$date`. */
	public static function day_bounds_utc( string $date ): array {
		$tz  = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$utc = new \DateTimeZone( 'UTC' );
		$d   = new \DateTimeImmutable( $date . ' 00:00:00', $tz );
		return array( $d->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), $d->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	}

	/** Apontamento manual (minutos) no dia local `$date`. */
	public function add_manual( int $workspace_id, int $task_id, int $user_id, string $date, int $minutes, string $description, bool $billable ): int {
		return $this->insert_manual( $workspace_id, $task_id, $user_id, $date, $minutes * 60, $description, $billable );
	}

	private function insert_manual( int $workspace_id, int $task_id, int $user_id, string $date, int $seconds, string $description, bool $billable ): int {
		$start = strtotime( self::local_noon_utc( $date ) . ' UTC' );
		$this->db()->insert(
			$this->t( 'time_logs' ),
			array(
				'workspace_id'     => $workspace_id,
				'tarefa_id'        => $task_id,
				'user_id'          => $user_id,
				'description'      => '' !== $description ? $description : null,
				'started_at'       => gmdate( 'Y-m-d H:i:s', $start ),
				'ended_at'         => gmdate( 'Y-m-d H:i:s', $start + $seconds ),
				'duration_seconds' => $seconds,
				'is_billable'      => (int) $billable,
				'hourly_rate'      => Helper::user_rate( $user_id ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		return (int) $this->db()->insert_id;
	}

	/**
	 * Define o TOTAL do dia (minutos) para (usuário, tarefa, dia local), ajustando sessões fechadas:
	 * aumenta com um apontamento manual; diminui apagando/encurtando as sessões mais recentes.
	 *
	 * @return int segundos que o dia tinha antes do ajuste
	 */
	public function set_day_total( int $workspace_id, int $task_id, int $user_id, string $date, int $minutes, bool $billable ): int {
		[ $from, $to ] = self::day_bounds_utc( $date );
		$sessions      = $this->rows(
			'SELECT id, started_at, duration_seconds FROM ' . $this->t( 'time_logs' ) . ' WHERE user_id = %d AND tarefa_id = %d AND ended_at IS NOT NULL AND started_at >= %s AND started_at < %s ORDER BY started_at DESC, id DESC',
			array( $user_id, $task_id, $from, $to )
		);
		$current = (int) array_sum( array_column( $sessions, 'duration_seconds' ) );
		$target  = $minutes * 60;

		if ( $target > $current ) {
			$this->insert_manual( $workspace_id, $task_id, $user_id, $date, $target - $current, 'Ajuste na grade semanal', $billable );
		} elseif ( $target < $current ) {
			$remove = $current - $target;
			foreach ( $sessions as $sess ) {
				if ( $remove <= 0 ) {
					break;
				}
				$dur = (int) $sess['duration_seconds'];
				if ( $dur <= $remove ) {
					$this->delete( (int) $sess['id'] );
					$remove -= $dur;
				} else {
					$new = $dur - $remove;
					$this->db()->update( $this->t( 'time_logs' ), array( 'duration_seconds' => $new, 'ended_at' => gmdate( 'Y-m-d H:i:s', strtotime( $sess['started_at'] . ' UTC' ) + $new ) ), array( 'id' => (int) $sess['id'] ), array( '%d', '%s' ), array( '%d' ) );
					$remove = 0;
				}
			}
		}
		return $current;
	}

	/**
	 * Sessões fechadas num intervalo UTC [from, to). $f: user_id, cliente_id, pasta_id, billable (0|1).
	 * Cada sessão é atribuída ao dia (local) em que COMEÇOU.
	 */
	public function range( string $from_utc, string $to_utc, array $f = array() ): array {
		$where = array( 'l.ended_at IS NOT NULL', 'l.started_at >= %s', 'l.started_at < %s' );
		$args  = array( $from_utc, $to_utc );
		foreach ( array( 'user_id' => 'l.user_id', 'cliente_id' => 't.cliente_id', 'pasta_id' => 't.pasta_id' ) as $key => $col ) {
			if ( ! empty( $f[ $key ] ) ) {
				$where[] = "$col = %d";
				$args[]  = (int) $f[ $key ];
			}
		}
		if ( isset( $f['billable'] ) && in_array( $f['billable'], array( 0, 1 ), true ) ) {
			$where[] = 'l.is_billable = %d';
			$args[]  = $f['billable'];
		}
		return $this->rows(
			'SELECT l.id, l.user_id, l.tarefa_id, l.description, l.started_at, l.ended_at, l.duration_seconds, l.is_billable, l.hourly_rate,
				t.code, t.title, t.cliente_id, t.pasta_id, c.name AS cliente_name, c.color_hex AS cliente_color, p.name AS pasta_name
			 FROM ' . $this->t( 'time_logs' ) . ' l
			 JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = l.tarefa_id
			 JOIN ' . $this->t( 'clientes' ) . ' c ON c.id = t.cliente_id
			 JOIN ' . $this->t( 'pastas' ) . ' p ON p.id = t.pasta_id
			 WHERE ' . implode( ' AND ', $where ) . ' ORDER BY l.started_at ASC, l.id ASC LIMIT ' . ( self::MAX_RANGE_ROWS + 1 ),
			$args
		);
	}

	public function delete( int $id ): void {
		$this->db()->delete( $this->t( 'time_logs' ), array( 'id' => $id ), array( '%d' ) );
	}

	/** Sessões da tarefa (mais recentes primeiro) para o drawer. */
	public function for_task( int $task_id, int $limit = 20 ): array {
		return array_map(
			static function ( array $r ): array {
				$u = get_userdata( (int) $r['user_id'] );
				return array(
					'id'          => (int) $r['id'],
					'user_id'     => (int) $r['user_id'],
					'user'        => $u ? $u->display_name : 'Usuário removido',
					'description' => $r['description'],
					'started_at'  => $r['started_at'],
					'ended_at'    => $r['ended_at'],
					'seconds'     => (int) $r['duration_seconds'],
					'billable'    => (bool) $r['is_billable'],
					'running'     => null === $r['ended_at'],
				);
			},
			$this->rows( 'SELECT * FROM ' . $this->t( 'time_logs' ) . ' WHERE tarefa_id = %d ORDER BY started_at DESC, id DESC LIMIT %d', array( $task_id, $limit ) )
		);
	}

	/** Cron diário: fecha sessões abertas há mais de 24h (limitadas a MAX_SESSION_SECONDS). */
	public function close_stale(): void {
		$db    = $this->db();
		$table = $this->t( 'time_logs' );
		$db->query( $db->prepare( // phpcs:ignore WordPress.DB
			"UPDATE {$table} SET ended_at = DATE_ADD(started_at, INTERVAL %d SECOND), duration_seconds = %d WHERE ended_at IS NULL AND started_at < (UTC_TIMESTAMP() - INTERVAL 24 HOUR)",
			self::MAX_SESSION_SECONDS,
			self::MAX_SESSION_SECONDS
		) );
	}
}
