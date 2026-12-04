<?php
namespace ChronoTask\Database;

defined( 'ABSPATH' ) || exit;

/** Consultas cruas dos Relatórios (a agregação fica em Core\ReportBuilder). */
class ReportsRepository extends BaseRepository {

	/** Segundos de diferença entre o fuso do MySQL (NOW) e UTC — corrige created_at (CURRENT_TIMESTAMP). */
	public function db_offset(): int {
		return (int) $this->var( 'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())' );
	}

	public function done_tasks( string $from_utc, string $to_utc, int $cliente_id ): array {
		$where = array( "t.status = 'done'", 't.completed_at >= %s', 't.completed_at < %s' );
		$args  = array( $from_utc, $to_utc );
		if ( $cliente_id ) {
			$where[] = 't.cliente_id = %d';
			$args[]  = $cliente_id;
		}
		return $this->rows( 'SELECT t.id, t.cliente_id, t.due_date, t.created_at, t.completed_at FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . implode( ' AND ', $where ) . ' LIMIT 20000', $args );
	}

	/** @param int[] $task_ids @return array<int,int[]> */
	public function assignees_of( array $task_ids ): array {
		$out = array();
		foreach ( array_chunk( $task_ids, 500 ) as $chunk ) {
			foreach ( $this->rows( 'SELECT tarefa_id, user_id FROM ' . $this->t( 'tarefa_responsaveis' ) . ' WHERE tarefa_id IN (' . $this->in_ints( $chunk ) . ')', $chunk ) as $r ) {
				$out[ (int) $r['tarefa_id'] ][] = (int) $r['user_id'];
			}
		}
		return $out;
	}

	public function time_rows( string $from_utc, string $to_utc, int $cliente_id ): array {
		$where = array( 'l.ended_at IS NOT NULL', 'l.started_at >= %s', 'l.started_at < %s' );
		$args  = array( $from_utc, $to_utc );
		if ( $cliente_id ) {
			$where[] = 't.cliente_id = %d';
			$args[]  = $cliente_id;
		}
		return $this->rows(
			'SELECT l.user_id, t.cliente_id, l.started_at, l.duration_seconds, l.is_billable, l.hourly_rate FROM ' . $this->t( 'time_logs' ) . ' l JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = l.tarefa_id WHERE ' . implode( ' AND ', $where ) . ' LIMIT 100000',
			$args
		);
	}

	/** Pastas com orçamento de horas e o total já registrado (todo o histórico). */
	public function budgets( int $cliente_id ): array {
		$sql  = 'SELECT p.id, p.name, p.budget_minutes, c.name AS cliente,
			(SELECT COALESCE(SUM(l.duration_seconds), 0) FROM ' . $this->t( 'time_logs' ) . ' l JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = l.tarefa_id WHERE t.pasta_id = p.id AND l.ended_at IS NOT NULL) AS logged
			FROM ' . $this->t( 'pastas' ) . ' p JOIN ' . $this->t( 'clientes' ) . ' c ON c.id = p.cliente_id WHERE p.budget_minutes > 0';
		$args = array();
		if ( $cliente_id ) {
			$sql   .= ' AND c.id = %d';
			$args[] = $cliente_id;
		}
		return $this->rows( $sql . ' LIMIT 500', $args );
	}

	public function overdue_open( string $today, int $cliente_id ): int {
		$sql  = 'SELECT COUNT(*) FROM ' . $this->t( 'tarefas' ) . " t WHERE t.status <> 'done' AND t.is_archived = 0 AND t.due_date IS NOT NULL AND t.due_date < %s";
		$args = array( $today . ' 00:00:00' );
		if ( $cliente_id ) {
			$sql   .= ' AND t.cliente_id = %d';
			$args[] = $cliente_id;
		}
		return (int) $this->var( $sql, $args );
	}

	/** @return array<int,array{name:string,color:string}> */
	public function clientes_map(): array {
		$out = array();
		foreach ( $this->rows( 'SELECT id, name, color_hex FROM ' . $this->t( 'clientes' ) ) as $c ) {
			$out[ (int) $c['id'] ] = array( 'name' => $c['name'], 'color' => $c['color_hex'] );
		}
		return $out;
	}
}
