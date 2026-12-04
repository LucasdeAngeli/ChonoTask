<?php
namespace ChronoTask\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Agregações dos Relatórios (sem acesso a banco => testável).
 *
 * Definições:
 *  - concluída no período: status done com completed_at (UTC) dentro do intervalo;
 *  - entrega no prazo: data LOCAL da conclusão <= data do prazo (só tarefas que têm prazo);
 *  - ciclo: da criação à conclusão, em dias;
 *  - valor faturável: soma de (horas faturáveis x taxa gravada no apontamento) — nunca calculado sem `with_money`;
 *  - "rentabilidade" aqui = faturamento, aproveitamento (faturável/total), R$/hora efetiva e consumo do orçamento de horas.
 *    O sistema não tem custo por hora, então não há margem (lucro) — só receita sobre horas.
 */
class ReportBuilder {

	/**
	 * @param array $in {
	 *   days: string[] datas locais do período; tz: \DateTimeZone; with_money: bool;
	 *   done: array<array{id,cliente_id,due_date,created_at,completed_at}>; assignees: array<int,int[]>;
	 *   time: array<array{user_id,cliente_id,started_at,duration_seconds,is_billable,hourly_rate}>;
	 *   clientes: array<int,array{name,color}>; users: array<int,string>; budgets: array; overdue_open: int; db_offset: int
	 * }
	 */
	public static function build( array $in ): array {
		$tz     = $in['tz'];
		$utc    = new \DateTimeZone( 'UTC' );
		$money  = ! empty( $in['with_money'] );
		$local  = static fn( string $u ): \DateTimeImmutable => ( new \DateTimeImmutable( $u, $utc ) )->setTimezone( $tz );

		$series = array();
		foreach ( $in['days'] as $d ) {
			$series[ $d ] = array( 'date' => $d, 'completed' => 0, 'seconds' => 0, 'billable_seconds' => 0 );
		}
		$by_cliente = array();
		$by_user    = array();
		$ensure_c   = static function ( int $cid ) use ( &$by_cliente, $in ): void {
			$by_cliente[ $cid ] ??= array(
				'id' => $cid, 'name' => $in['clientes'][ $cid ]['name'] ?? '—', 'color' => $in['clientes'][ $cid ]['color'] ?? '#4648d4',
				'completed' => 0, 'on_time' => 0, 'late' => 0, 'seconds' => 0, 'billable_seconds' => 0, 'amount' => 0.0,
			);
		};
		$ensure_u   = static function ( int $uid ) use ( &$by_user, $in ): void {
			$by_user[ $uid ] ??= array( 'id' => $uid, 'name' => $in['users'][ $uid ] ?? 'Usuário removido', 'completed' => 0, 'seconds' => 0, 'billable_seconds' => 0, 'amount' => 0.0 );
		};

		/* ---- Tarefas concluídas ---- */
		$completed = $on_time = $late = 0;
		$cycle_sum = 0.0;
		$cycle_n   = 0;
		foreach ( $in['done'] as $t ) {
			$cid = (int) $t['cliente_id'];
			$ensure_c( $cid );
			$day = $local( $t['completed_at'] )->format( 'Y-m-d' );
			$completed++;
			$by_cliente[ $cid ]['completed']++;
			if ( isset( $series[ $day ] ) ) {
				$series[ $day ]['completed']++;
			}
			if ( ! empty( $t['due_date'] ) ) {
				if ( $day <= substr( $t['due_date'], 0, 10 ) ) {
					$on_time++;
					$by_cliente[ $cid ]['on_time']++;
				} else {
					$late++;
					$by_cliente[ $cid ]['late']++;
				}
			}
			$created    = strtotime( $t['created_at'] . ' UTC' ) - (int) $in['db_offset']; // created_at usa o fuso do MySQL
			$cycle_sum += max( 0, strtotime( $t['completed_at'] . ' UTC' ) - $created ) / 86400;
			$cycle_n++;
			foreach ( $in['assignees'][ (int) $t['id'] ] ?? array() as $uid ) {
				$ensure_u( (int) $uid );
				$by_user[ (int) $uid ]['completed']++;
			}
		}

		/* ---- Horas ---- */
		$sec    = $bil = 0;
		$amount = 0.0;
		foreach ( $in['time'] as $r ) {
			$s   = (int) $r['duration_seconds'];
			$b   = $r['is_billable'] ? $s : 0;
			$val = $money ? $b / 3600 * (float) $r['hourly_rate'] : 0.0;
			$day = $local( $r['started_at'] )->format( 'Y-m-d' );
			$cid = (int) $r['cliente_id'];
			$uid = (int) $r['user_id'];
			$ensure_c( $cid );
			$ensure_u( $uid );
			$sec    += $s;
			$bil    += $b;
			$amount += $val;
			if ( isset( $series[ $day ] ) ) {
				$series[ $day ]['seconds']          += $s;
				$series[ $day ]['billable_seconds'] += $b;
			}
			$by_cliente[ $cid ]['seconds']          += $s;
			$by_cliente[ $cid ]['billable_seconds'] += $b;
			$by_cliente[ $cid ]['amount']           += $val;
			$by_user[ $uid ]['seconds']             += $s;
			$by_user[ $uid ]['billable_seconds']    += $b;
			$by_user[ $uid ]['amount']              += $val;
		}

		/* ---- Acabamento ---- */
		$by_cliente = array_values( array_map( static function ( $c ) use ( $money ) {
			$dated                = $c['on_time'] + $c['late'];
			$c['on_time_pct']     = $dated ? (int) round( 100 * $c['on_time'] / $dated ) : null;
			$c['billable_pct']    = $c['seconds'] ? (int) round( 100 * $c['billable_seconds'] / $c['seconds'] ) : null;
			$c['amount']          = $money ? round( $c['amount'], 2 ) : null;
			$c['effective_rate']  = ( $money && $c['seconds'] ) ? round( $c['amount'] / ( $c['seconds'] / 3600 ), 2 ) : null;
			return $c;
		}, $by_cliente ) );
		usort( $by_cliente, static fn( $a, $b ) => ( $b['seconds'] <=> $a['seconds'] ) ?: ( $b['completed'] <=> $a['completed'] ) );

		$by_user = array_values( array_map( static function ( $u ) use ( $money ) {
			$u['billable_pct'] = $u['seconds'] ? (int) round( 100 * $u['billable_seconds'] / $u['seconds'] ) : null;
			$u['amount']       = $money ? round( $u['amount'], 2 ) : null;
			return $u;
		}, $by_user ) );
		usort( $by_user, static fn( $a, $b ) => ( $b['completed'] <=> $a['completed'] ) ?: ( $b['seconds'] <=> $a['seconds'] ) );

		$budgets = array_map( static function ( $b ) {
			$budget = (int) $b['budget_minutes'] * 60;
			return array(
				'pasta_id' => (int) $b['id'], 'name' => $b['name'], 'cliente' => $b['cliente'],
				'budget_minutes' => (int) $b['budget_minutes'], 'logged_seconds' => (int) $b['logged'],
				'pct' => $budget ? (int) round( 100 * (int) $b['logged'] / $budget ) : 0,
			);
		}, $in['budgets'] );
		usort( $budgets, static fn( $a, $b ) => $b['pct'] <=> $a['pct'] );

		$dated = $on_time + $late;
		return array(
			'summary' => array(
				'completed'        => $completed,
				'seconds'          => $sec,
				'billable_seconds' => $bil,
				'billable_pct'     => $sec ? (int) round( 100 * $bil / $sec ) : null,
				'on_time'          => $on_time,
				'late'             => $late,
				'on_time_pct'      => $dated ? (int) round( 100 * $on_time / $dated ) : null,
				'avg_cycle_days'   => $cycle_n ? round( $cycle_sum / $cycle_n, 1 ) : null,
				'overdue_open'     => (int) $in['overdue_open'],
				'amount'           => $money ? round( $amount, 2 ) : null,
				'effective_rate'   => ( $money && $sec ) ? round( $amount / ( $sec / 3600 ), 2 ) : null,
			),
			'series'     => array_values( $series ),
			'by_cliente' => $by_cliente,
			'by_user'    => $by_user,
			'budgets'    => $budgets,
		);
	}
}
