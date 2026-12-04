<?php
namespace ChronoTask\Api;

use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\BaseRepository;
use ChronoTask\Database\TaskRepository;
use ChronoTask\Database\TimeLogRepository;
use ChronoTask\Database\WorkspaceRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/** Cronômetro global (start/stop), apontamento manual e exclusão de sessões. */
class TimeLogsController extends RestController {

	private TimeLogRepository $logs;
	private TaskRepository $tasks;
	private AuditRepository $audit;

	public function __construct() {
		$this->logs  = new TimeLogRepository();
		$this->tasks = new TaskRepository();
		$this->audit = new AuditRepository();
	}

	public function register_routes(): void {
		$perm = $this->can( PermissionManager::CAP_LOG_TIME );
		register_rest_route( self::NS, '/time/active', array( 'methods' => 'GET', 'callback' => array( $this, 'active' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/time/start', array( 'methods' => 'POST', 'callback' => array( $this, 'start' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/time/stop', array( 'methods' => 'POST', 'callback' => array( $this, 'stop' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/time/manual', array( 'methods' => 'POST', 'callback' => array( $this, 'manual' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/time/timesheet', array( 'methods' => 'GET', 'callback' => array( $this, 'timesheet' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/time/cell', array( 'methods' => 'POST', 'callback' => array( $this, 'cell' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/time/export', array( 'methods' => 'GET', 'callback' => array( $this, 'export' ), 'permission_callback' => $this->can( PermissionManager::CAP_EXPORT ) ) );
		register_rest_route( self::NS, '/time/(?P<id>\d+)', array(
			'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $perm,
			'args'    => array( 'id' => array( 'validate_callback' => static fn( $v ) => ctype_digit( (string) $v ) ) ),
		) );
	}

	/** Formato usado pelo pill do header. server_now permite ao JS corrigir diferença de relógio. */
	private function payload( ?array $row ): array {
		return array(
			'active'     => $row ? array(
				'id'         => (int) $row['id'],
				'task_id'    => (int) $row['tarefa_id'],
				'task_code'  => $row['task_code'],
				'task_title' => $row['task_title'],
				'started_at' => $row['started_at'],
			) : null,
			'server_now' => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	public function active(): \WP_REST_Response {
		return $this->ok( $this->payload( $this->logs->active( $this->user_id() ) ) );
	}

	public function start( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'time_write', 60 ) ) {
			return $err;
		}
		$task = $this->tasks->basics( absint( $this->body( $req )['task_id'] ?? 0 ) );
		if ( ! $task ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		$uid = $this->user_id();
		$res = $this->logs->start( (int) $task['workspace_id'], (int) $task['id'], $uid );
		if ( $res['stopped'] ) {
			$this->audit->log( (int) $res['stopped']['workspace_id'], (int) $res['stopped']['tarefa_id'], $uid, 'time_stopped', array( 'seconds' => (int) $res['stopped']['duration_seconds'], 'auto' => true ) );
		}
		$this->audit->log( (int) $task['workspace_id'], (int) $task['id'], $uid, 'time_started' );
		return $this->ok( $this->payload( $this->logs->active( $uid ) ) );
	}

	public function stop(): \WP_REST_Response {
		$uid  = $this->user_id();
		$done = $this->logs->stop_active( $uid );
		if ( $done ) {
			$this->audit->log( (int) $done['workspace_id'], (int) $done['tarefa_id'], $uid, 'time_stopped', array( 'seconds' => (int) $done['duration_seconds'] ) );
		}
		return $this->ok( $this->payload( null ) + array( 'stopped_task_id' => $done ? (int) $done['tarefa_id'] : null ) );
	}

	public function manual( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'time_write', 60 ) ) {
			return $err;
		}
		$b       = $this->body( $req );
		$task    = $this->tasks->basics( absint( $b['task_id'] ?? 0 ) );
		$date    = BaseRepository::sanitize_datetime( $b['date'] ?? '' );
		$minutes = (int) ( $b['minutes'] ?? 0 );
		if ( ! $task ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		if ( ! $date || $minutes < 1 || $minutes > 1440 ) {
			return $this->fail( 'ct_invalid', 'Informe uma data válida e uma duração entre 1 e 1440 minutos.', 422 );
		}
		$date = substr( $date, 0, 10 );
		if ( $date > gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) ) {
			return $this->fail( 'ct_invalid_date', 'Não é possível apontar horas no futuro.', 422 );
		}
		$desc = mb_substr( trim( sanitize_text_field( (string) ( $b['description'] ?? '' ) ) ), 0, 255 );
		$id   = $this->logs->add_manual( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), $date, $minutes, $desc, ! empty( $b['billable'] ) );
		$this->audit->log( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), 'time_manual', array( 'minutes' => $minutes, 'date' => $date ) );
		return $this->ok( array( 'id' => $id ), 201 );
	}

	/* ----------------------------- Timesheet ----------------------------- */

	private function tz(): \DateTimeZone {
		return wp_timezone();
	}

	/** Segunda-feira (local) da semana que contém $date; hoje se inválida. */
	private function week_start( $date ): \DateTimeImmutable {
		$clean = BaseRepository::sanitize_datetime( is_string( $date ) ? $date : '' );
		$d     = new \DateTimeImmutable( $clean ? substr( $clean, 0, 10 ) : 'today', $this->tz() );
		return $d->modify( 'monday this week' )->setTime( 0, 0 );
	}

	private function local_date( string $utc ): string {
		return ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $this->tz() )->format( 'Y-m-d' );
	}

	/**
	 * Filtros comuns. Colaborador só enxerga os próprios apontamentos; ver outros exige ct_view_all_tasks.
	 *
	 * @return array|\WP_Error
	 */
	private function filters( \WP_REST_Request $req ) {
		$user = (string) ( $req->get_param( 'user' ) ?: 'me' );
		$f    = array(
			'cliente_id' => absint( $req->get_param( 'cliente_id' ) ),
			'pasta_id'   => absint( $req->get_param( 'pasta_id' ) ),
		);
		if ( 'me' === $user || (string) $this->user_id() === $user ) {
			$f['user_id'] = $this->user_id();
		} elseif ( ! PermissionManager::can( PermissionManager::CAP_VIEW_ALL ) ) {
			return $this->fail( 'ct_forbidden', 'Sem permissão para ver horas de outros usuários.', 403 );
		} elseif ( 'all' !== $user ) {
			$f['user_id'] = absint( $user );
		}
		$b = (string) $req->get_param( 'billable' );
		if ( '1' === $b || '0' === $b ) {
			$f['billable'] = (int) $b;
		}
		return $f;
	}

	public function timesheet( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$f = $this->filters( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$start = $this->week_start( $req->get_param( 'start' ) );
		$days  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[] = $start->modify( "+$i day" )->format( 'Y-m-d' );
		}
		[ $from ] = TimeLogRepository::day_bounds_utc( $days[0] );
		[ , $to ] = TimeLogRepository::day_bounds_utc( $days[6] );

		$rows   = array();
		$totals = array( 'days' => array_fill_keys( $days, array( 's' => 0, 'b' => 0 ) ), 'total' => 0, 'billable' => 0 );
		$amount = 0.0;
		$all = $this->logs->range( $from, $to, $f );
		$truncated = count( $all ) > TimeLogRepository::MAX_RANGE_ROWS;
		foreach ( array_slice( $all, 0, TimeLogRepository::MAX_RANGE_ROWS ) as $r ) {
			$day = $this->local_date( $r['started_at'] );
			if ( ! isset( $totals['days'][ $day ] ) ) {
				continue;
			}
			$sec = (int) $r['duration_seconds'];
			$bil = $r['is_billable'] ? $sec : 0;
			$tid = (int) $r['tarefa_id'];
			$rows[ $tid ] ??= array(
				'task_id' => $tid, 'code' => $r['code'], 'title' => $r['title'], 'cliente_name' => $r['cliente_name'],
				'pasta_name' => $r['pasta_name'], 'color' => $r['cliente_color'],
				'days' => array_fill_keys( $days, array( 's' => 0, 'b' => 0 ) ), 'total' => 0,
			);
			$rows[ $tid ]['days'][ $day ]['s'] += $sec;
			$rows[ $tid ]['days'][ $day ]['b'] += $bil;
			$rows[ $tid ]['total']             += $sec;
			$totals['days'][ $day ]['s']       += $sec;
			$totals['days'][ $day ]['b']       += $bil;
			$totals['total']                   += $sec;
			$totals['billable']                += $bil;
			$amount                            += $bil / 3600 * (float) $r['hourly_rate'];
		}
		$ws = ( new WorkspaceRepository() )->default_workspace();
		return $this->ok( array(
			'week'     => array( 'start' => $days[0], 'end' => $days[6], 'number' => (int) $start->format( 'W' ), 'days' => $days, 'today' => ( new \DateTimeImmutable( 'today', $this->tz() ) )->format( 'Y-m-d' ) ),
			'editable' => isset( $f['user_id'] ) && $f['user_id'] === $this->user_id(),
			'goals'    => array( 'daily_minutes' => (int) ( $ws['daily_goal_minutes'] ?? 480 ), 'weekly_minutes' => (int) ( $ws['weekly_goal_minutes'] ?? 2400 ) ),
			'truncated' => $truncated,
			'rows'     => array_values( $rows ),
			'totals'   => $totals,
			// Valor monetário: só para quem tem ct_view_rates (LGPD); senão a chave nem existe.
			'amount'   => PermissionManager::can( PermissionManager::CAP_VIEW_RATES ) ? round( $amount, 2 ) : null,
		) );
	}

	/** Grade editável: define o total (minutos) de uma tarefa num dia, só para o próprio usuário. */
	public function cell( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'time_write', 120 ) ) {
			return $err;
		}
		$b       = $this->body( $req );
		$task    = $this->tasks->basics( absint( $b['task_id'] ?? 0 ) );
		$dt      = BaseRepository::sanitize_datetime( $b['date'] ?? '' );
		$minutes = (int) ( $b['minutes'] ?? -1 );
		if ( ! $task ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		if ( ! $dt || $minutes < 0 || $minutes > 1440 ) {
			return $this->fail( 'ct_invalid', 'Data ou duração inválida (0 a 1440 minutos).', 422 );
		}
		$date  = substr( $dt, 0, 10 );
		$today = ( new \DateTimeImmutable( 'today', $this->tz() ) )->format( 'Y-m-d' );
		if ( $date > $today ) {
			return $this->fail( 'ct_invalid_date', 'Não é possível apontar horas no futuro.', 422 );
		}
		$before = $this->logs->set_day_total( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), $date, $minutes, ! isset( $b['billable'] ) || ! empty( $b['billable'] ) );
		$this->audit->log( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), 'time_adjusted', array( 'date' => $date, 'from_seconds' => $before, 'to_minutes' => $minutes ) );
		return $this->ok( array( 'ok' => true ) );
	}

	/** CSV (separador ";" + BOM, abre direto no Excel pt-BR). Devolve JSON { filename, csv } para o JS baixar. */
	public function export( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$f = $this->filters( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$start = $this->week_start( $req->get_param( 'start' ) );
		$end   = $req->get_param( 'end' ) ? $this->week_start( $req->get_param( 'end' ) )->modify( '+6 day' ) : $start->modify( '+6 day' );
		if ( $end < $start || $end->diff( $start )->days > 366 ) {
			return $this->fail( 'ct_invalid', 'Intervalo inválido (máximo de 1 ano).', 422 );
		}
		[ $from ] = TimeLogRepository::day_bounds_utc( $start->format( 'Y-m-d' ) );
		[ , $to ] = TimeLogRepository::day_bounds_utc( $end->format( 'Y-m-d' ) );

		$rows = $this->logs->range( $from, $to, $f );
		if ( count( $rows ) > TimeLogRepository::MAX_RANGE_ROWS ) {
			return $this->fail( 'ct_too_large', 'Período grande demais para um único arquivo. Reduza o intervalo ou filtre por pessoa/cliente.', 422 );
		}
		$lines = array( implode( ';', array( 'Data', 'Colaborador', 'Cliente', 'Pasta', 'Código', 'Tarefa', 'Descrição', 'Início', 'Fim', 'Duração (h:mm)', 'Duração (horas)', 'Tipo' ) ) );
		foreach ( $rows as $r ) {
			$u   = get_userdata( (int) $r['user_id'] );
			$sec = (int) $r['duration_seconds'];
			$st  = ( new \DateTimeImmutable( $r['started_at'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $this->tz() );
			$en  = ( new \DateTimeImmutable( $r['ended_at'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $this->tz() );
			$lines[] = implode( ';', array_map( array( $this, 'csv_cell' ), array(
				$st->format( 'd/m/Y' ), $u ? $u->display_name : '', $r['cliente_name'], $r['pasta_name'], $r['code'], $r['title'], (string) $r['description'],
				$st->format( 'H:i' ), $en->format( 'H:i' ), sprintf( '%d:%02d', intdiv( $sec, 3600 ), intdiv( $sec % 3600, 60 ) ),
				number_format( $sec / 3600, 2, ',', '' ), $r['is_billable'] ? 'Faturável' : 'Não faturável',
			) ) );
		}
		$this->audit->log( 0, null, $this->user_id(), 'time_exported', array( 'from' => $start->format( 'Y-m-d' ), 'to' => $end->format( 'Y-m-d' ) ) );
		return $this->ok( array(
			'filename' => sprintf( 'chronotask-horas-%s_%s.csv', $start->format( 'Ymd' ), $end->format( 'Ymd' ) ),
			'csv'      => "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n",
		) );
	}

	/** Escapa para CSV e neutraliza injeção de fórmulas (=, +, -, @) em planilhas. */
	private function csv_cell( $v ): string {
		$v = (string) $v;
		if ( preg_match( '/^[=+\-@\t\r]/', $v ) ) {
			$v = "'" . $v;
		}
		return preg_match( '/[;"\r\n]/', $v ) ? '"' . str_replace( '"', '""', $v ) . '"' : $v;
	}

	/** Só o dono da sessão (ou quem gerencia o workspace) pode apagar. */
	public function destroy( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$log = $this->logs->find( (int) $req['id'] );
		if ( ! $log ) {
			return $this->fail( 'ct_not_found', 'Sessão não encontrada.', 404 );
		}
		if ( (int) $log['user_id'] !== $this->user_id() && ! PermissionManager::can( PermissionManager::CAP_MANAGE_WS ) ) {
			return $this->fail( 'ct_forbidden', 'Sem permissão.', 403 );
		}
		$this->logs->delete( (int) $log['id'] );
		$this->audit->log( (int) $log['workspace_id'], (int) $log['tarefa_id'], $this->user_id(), 'time_deleted', array( 'seconds' => (int) $log['duration_seconds'] ) );
		return $this->ok( array( 'deleted' => true ) );
	}
}
