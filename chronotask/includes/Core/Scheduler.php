<?php
namespace ChronoTask\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Regras de agendamento em dias corridos (sem DB, testável isoladamente).
 *
 * Tarefas: [ id => ['start' => 'Y-m-d'|null, 'due' => 'Y-m-d'|null, 'status' => string] ]
 * Arestas: [ ['blocker' => id, 'blocked' => id, 'type' => 'finish_to_start'|'start_to_start'] ]
 *
 * Política de cascata (reagendamento automático): quando uma tarefa muda, as dependentes são EMPURRADAS
 * para frente, mantendo a duração, apenas se violarem a restrição. Nunca puxamos para trás (se a
 * bloqueadora adiantar, as dependentes ficam onde estão) e tarefas concluídas não são movidas.
 *  - finish_to_start: dependente começa no dia seguinte ao término da bloqueadora;
 *  - start_to_start:  dependente começa no mesmo dia (ou depois) do início da bloqueadora.
 */
class Scheduler {

	private const MAX_STEPS = 5000;

	public static function add_days( string $date, int $n ): string {
		return ( new \DateTimeImmutable( $date . ' 00:00:00', new \DateTimeZone( 'UTC' ) ) )->modify( ( $n >= 0 ? '+' : '' ) . $n . ' day' )->format( 'Y-m-d' );
	}

	public static function diff_days( string $a, string $b ): int {
		$u = new \DateTimeZone( 'UTC' );
		return (int) ( new \DateTimeImmutable( $a, $u ) )->diff( new \DateTimeImmutable( $b, $u ) )->format( '%r%a' );
	}

	/** Início efetivo: sem início, a tarefa dura 1 dia (início = prazo). Marcos também. */
	private static function span( array $t ): ?array {
		$due   = $t['due'] ?? null;
		$start = $t['start'] ?? null;
		if ( ! $due && ! $start ) {
			return null;
		}
		$due   = $due ?: $start;
		$start = $start ?: $due;
		return array( $start, $due >= $start ? $due : $start );
	}

	/**
	 * Calcula quem precisa mover quando $moved_id mudou.
	 *
	 * @return array<int, array{start:string, due:string}>  novas datas das dependentes afetadas
	 */
	public static function cascade_plan( array $tasks, array $edges, int $moved_id ): array {
		$out   = array();
		$queue = array( $moved_id );
		$steps = 0;
		while ( $queue && $steps++ < self::MAX_STEPS ) {
			$cur      = array_shift( $queue );
			$cur_task = $out[ $cur ] ?? null;
			$cur_span = $cur_task ? array( $cur_task['start'], $cur_task['due'] ) : self::span( $tasks[ $cur ] ?? array() );
			if ( ! $cur_span ) {
				continue;
			}
			foreach ( $edges as $e ) {
				if ( (int) $e['blocker'] !== $cur ) {
					continue;
				}
				$dep_id = (int) $e['blocked'];
				$dep    = $tasks[ $dep_id ] ?? null;
				if ( ! $dep || 'done' === ( $dep['status'] ?? '' ) ) {
					continue;
				}
				$dep_span = isset( $out[ $dep_id ] ) ? array( $out[ $dep_id ]['start'], $out[ $dep_id ]['due'] ) : self::span( $dep );
				if ( ! $dep_span ) {
					continue; // sem datas: nada a empurrar
				}
				$required = 'start_to_start' === ( $e['type'] ?? '' ) ? $cur_span[0] : self::add_days( $cur_span[1], 1 );
				$delta    = self::diff_days( $dep_span[0], $required );
				if ( $delta > 0 ) {
					$out[ $dep_id ] = array( 'start' => self::add_days( $dep_span[0], $delta ), 'due' => self::add_days( $dep_span[1], $delta ) );
					$queue[]        = $dep_id;
				}
			}
		}
		unset( $out[ $moved_id ] );
		return $out;
	}

	/**
	 * Caminho crítico: tarefas encadeadas por dependência sem folga em relação ao fim do projeto.
	 * Passo para trás: LF(t) = min(LS(sucessor) - 1) ou o fim do projeto; folga = LF - término atual.
	 * Tarefas concluídas ou sem dependências não entram.
	 *
	 * @return int[]
	 */
	public static function critical_ids( array $tasks, array $edges ): array {
		$spans = array();
		foreach ( $tasks as $id => $t ) {
			if ( 'done' !== ( $t['status'] ?? '' ) && ( $s = self::span( $t ) ) ) {
				$spans[ (int) $id ] = $s;
			}
		}
		if ( ! $spans ) {
			return array();
		}
		$edges = array_values( array_filter( $edges, static fn( $e ) => isset( $spans[ (int) $e['blocker'] ], $spans[ (int) $e['blocked'] ] ) ) );
		$linked = array();
		foreach ( $edges as $e ) {
			$linked[ (int) $e['blocker'] ] = $linked[ (int) $e['blocked'] ] = true;
		}
		if ( ! $linked ) {
			return array();
		}
		$project_end = max( array_map( static fn( $s ) => $s[1], array_intersect_key( $spans, $linked ) ) );
		$succ        = array();
		foreach ( $edges as $e ) {
			$succ[ (int) $e['blocker'] ][] = $e;
		}
		$lf = array(); // latest finish (memo, DAG)
		$latest_finish = null;
		$latest_finish = static function ( int $id ) use ( &$latest_finish, &$lf, $succ, $spans, $project_end ): string {
			if ( isset( $lf[ $id ] ) ) {
				return $lf[ $id ];
			}
			$best = $project_end;
			foreach ( $succ[ $id ] ?? array() as $e ) {
				$s_id = (int) $e['blocked'];
				$dur  = Scheduler::diff_days( $spans[ $s_id ][0], $spans[ $s_id ][1] ); // dias além do primeiro
				$s_lf = $latest_finish( $s_id );
				$s_ls = Scheduler::add_days( $s_lf, -$dur );                 // latest start do sucessor
				$cand = 'start_to_start' === ( $e['type'] ?? '' )
					? Scheduler::add_days( $s_ls, Scheduler::diff_days( $spans[ $id ][0], $spans[ $id ][1] ) )   // SS: início do pred <= LS do suc
					: Scheduler::add_days( $s_ls, -1 );                       // FS: término do pred <= LS do suc - 1
				if ( $cand < $best ) {
					$best = $cand;
				}
			}
			return $lf[ $id ] = $best;
		};
		$out = array();
		foreach ( array_keys( $linked ) as $id ) {
			if ( Scheduler::diff_days( $spans[ $id ][1], $latest_finish( $id ) ) <= 0 ) {
				$out[] = $id;
			}
		}
		sort( $out );
		return $out;
	}
}
