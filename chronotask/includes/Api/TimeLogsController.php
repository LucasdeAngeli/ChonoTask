<?php
namespace ChronoTask\Api;

use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\BaseRepository;
use ChronoTask\Database\TaskRepository;
use ChronoTask\Database\TimeLogRepository;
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
