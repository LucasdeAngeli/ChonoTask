<?php
namespace ChronoTask\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Consultas agregadas do Dashboard de Início. Tudo é do próprio usuário (tarefas atribuídas a ele).
 * Datas de prazo são "ingênuas" (data local do site, sem fuso); conclusões e sessões ficam em UTC
 * e são comparadas com os limites do dia local convertidos para UTC.
 */
class DashboardRepository extends BaseRepository {

	private function mine(): string {
		return 't.id IN (SELECT r.tarefa_id FROM ' . $this->t( 'tarefa_responsaveis' ) . ' r WHERE r.user_id = %d)';
	}

	public function done_between( int $uid, string $from_utc, string $to_utc ): int {
		return (int) $this->var(
			'SELECT COUNT(*) FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . $this->mine() . " AND t.status = 'done' AND t.completed_at >= %s AND t.completed_at < %s",
			array( $uid, $from_utc, $to_utc )
		);
	}

	public function logged_seconds_between( int $uid, string $from_utc, string $to_utc ): int {
		return (int) $this->var(
			'SELECT COALESCE(SUM(duration_seconds), 0) FROM ' . $this->t( 'time_logs' ) . ' WHERE user_id = %d AND ended_at IS NOT NULL AND started_at >= %s AND started_at < %s',
			array( $uid, $from_utc, $to_utc )
		);
	}

	/** @return array{count:int,urgent:int,clients:string[]} */
	public function overdue( int $uid, string $today ): array {
		$where = $this->mine() . " AND t.status <> 'done' AND t.is_archived = 0 AND t.due_date IS NOT NULL AND t.due_date < %s";
		$args  = array( $uid, $today . ' 00:00:00' );
		$row   = $this->row( "SELECT COUNT(*) AS n, SUM(t.priority = 'urgent') AS urgent FROM " . $this->t( 'tarefas' ) . " t WHERE $where", $args );
		$names = $this->rows( 'SELECT DISTINCT c.name FROM ' . $this->t( 'tarefas' ) . ' t JOIN ' . $this->t( 'clientes' ) . " c ON c.id = t.cliente_id WHERE $where ORDER BY c.name LIMIT 5", $args );
		return array( 'count' => (int) ( $row['n'] ?? 0 ), 'urgent' => (int) ( $row['urgent'] ?? 0 ), 'clients' => array_column( $names, 'name' ) );
	}

	/** Abertas com prazo de $from a $to (datas, inclusive). */
	public function due_between( int $uid, string $from, string $to ): int {
		return (int) $this->var(
			'SELECT COUNT(*) FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . $this->mine() . " AND t.status <> 'done' AND t.is_archived = 0 AND t.due_date >= %s AND t.due_date < %s",
			array( $uid, $from . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $to . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00' )
		);
	}

	/** @return array{status:array<string,int>,priority:array<string,int>} */
	public function distribution( int $uid ): array {
		$status = array( 'todo' => 0, 'in_progress' => 0, 'review' => 0, 'done' => 0 );
		foreach ( $this->rows( 'SELECT t.status, COUNT(*) AS n FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . $this->mine() . ' AND t.is_archived = 0 GROUP BY t.status', array( $uid ) ) as $r ) {
			$status[ $r['status'] ] = (int) $r['n'];
		}
		$prio = array( 'urgent' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'none' => 0 );
		foreach ( $this->rows( 'SELECT t.priority, COUNT(*) AS n FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . $this->mine() . " AND t.is_archived = 0 AND t.status <> 'done' GROUP BY t.priority", array( $uid ) ) as $r ) {
			$prio[ $r['priority'] ] = (int) $r['n'];
		}
		return array( 'status' => $status, 'priority' => $prio );
	}

	/** Blocos de foco do dia: tarefas com prazo hoje e timebox definido. */
	public function agenda( int $uid, string $today ): array {
		return array_map(
			static fn( $r ) => array(
				'id' => (int) $r['id'], 'code' => $r['code'], 'title' => $r['title'], 'status' => $r['status'],
				'start' => substr( $r['timebox_start'], 0, 5 ), 'end' => substr( (string) $r['timebox_end'], 0, 5 ), 'color' => $r['color_hex'],
			),
			$this->rows(
				'SELECT t.id, t.code, t.title, t.status, t.timebox_start, t.timebox_end, c.color_hex FROM ' . $this->t( 'tarefas' ) . ' t JOIN ' . $this->t( 'clientes' ) . ' c ON c.id = t.cliente_id
				 WHERE ' . $this->mine() . ' AND t.is_archived = 0 AND t.timebox_start IS NOT NULL AND t.due_date >= %s AND t.due_date < %s ORDER BY t.timebox_start ASC',
				array( $uid, $today . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00' )
			)
		);
	}

	/** Clientes com entregas hoje ou atrasadas (para o card "Projetos ativos"). */
	public function projects( int $uid, string $today ): array {
		return array_map(
			static fn( $r ) => array( 'id' => (int) $r['id'], 'name' => $r['name'], 'color' => $r['color_hex'], 'today' => (int) $r['today_n'], 'overdue' => (int) $r['overdue_n'], 'pasta_id' => (int) $r['pasta_id'] ),
			$this->rows(
				'SELECT c.id, c.name, c.color_hex, MIN(t.pasta_id) AS pasta_id,
					SUM(t.due_date >= %s AND t.due_date < %s) AS today_n, SUM(t.due_date < %s) AS overdue_n
				 FROM ' . $this->t( 'tarefas' ) . ' t JOIN ' . $this->t( 'clientes' ) . ' c ON c.id = t.cliente_id
				 WHERE ' . $this->mine() . " AND t.status <> 'done' AND t.is_archived = 0 AND t.due_date IS NOT NULL AND t.due_date < %s
				 GROUP BY c.id, c.name, c.color_hex ORDER BY overdue_n DESC, today_n DESC LIMIT 6",
				array( $today . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00', $today . ' 00:00:00', $uid, gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00' )
			)
		);
	}

	/** @return array<string,int> data => nº de tarefas abertas com prazo, no mês (AAAA-MM). */
	public function calendar( int $uid, string $month ): array {
		$from = $month . '-01 00:00:00';
		$to   = gmdate( 'Y-m-d 00:00:00', strtotime( $month . '-01 UTC +1 month' ) );
		$out  = array();
		foreach ( $this->rows(
			'SELECT DATE(t.due_date) AS d, COUNT(*) AS n FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . $this->mine() . " AND t.status <> 'done' AND t.is_archived = 0 AND t.due_date >= %s AND t.due_date < %s GROUP BY DATE(t.due_date)",
			array( $uid, $from, $to )
		) as $r ) {
			$out[ $r['d'] ] = (int) $r['n'];
		}
		return $out;
	}
}
