<?php
namespace ChronoTask\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Sessões de tempo. Regras:
 *  - no máximo UMA sessão ativa (ended_at IS NULL) por usuário; iniciar outra encerra a anterior;
 *  - horários em UTC (gmdate); o cliente converte para o fuso local;
 *  - uma sessão não conta mais que MAX_SESSION_SECONDS (cronômetro esquecido ligado);
 *  - hourly_rate fica 0 até existir a tela de taxas (dado sensível/LGPD).
 */
class TimeLogRepository extends BaseRepository {

	public const MAX_SESSION_SECONDS = 43200; // 12h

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
			),
			array( '%d', '%d', '%d', '%s', '%d' )
		);
		return array( 'started' => $this->find( (int) $this->db()->insert_id ), 'stopped' => $stopped );
	}

	/** Apontamento manual: grava ao meio-dia da data informada (evita virar de dia por fuso). */
	public function add_manual( int $workspace_id, int $task_id, int $user_id, string $date, int $minutes, string $description, bool $billable ): int {
		$start = strtotime( $date . ' 12:00:00 UTC' );
		$this->db()->insert(
			$this->t( 'time_logs' ),
			array(
				'workspace_id'     => $workspace_id,
				'tarefa_id'        => $task_id,
				'user_id'          => $user_id,
				'description'      => '' !== $description ? $description : null,
				'started_at'       => gmdate( 'Y-m-d H:i:s', $start ),
				'ended_at'         => gmdate( 'Y-m-d H:i:s', $start + $minutes * 60 ),
				'duration_seconds' => $minutes * 60,
				'is_billable'      => (int) $billable,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d' )
		);
		return (int) $this->db()->insert_id;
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
