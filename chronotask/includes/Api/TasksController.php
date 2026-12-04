<?php
namespace ChronoTask\Api;

use ChronoTask\Core\Notifier;
use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\BaseRepository;
use ChronoTask\Database\TaskRepository;
use ChronoTask\Database\WorkspaceRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

class TasksController extends RestController {

	private TaskRepository $tasks;
	private WorkspaceRepository $ws;
	private AuditRepository $audit;

	public function __construct() {
		$this->tasks = new TaskRepository();
		$this->ws    = new WorkspaceRepository();
		$this->audit = new AuditRepository();
	}

	public function register_routes(): void {
		$read  = $this->can( PermissionManager::CAP_ACCESS );
		$write = $this->can( PermissionManager::CAP_MANAGE_TASKS );
		$id    = array( 'id' => array( 'validate_callback' => static fn( $v ) => ctype_digit( (string) $v ) ) );

		register_rest_route( self::NS, '/tarefas', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $read ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $write ),
		) );
		register_rest_route( self::NS, '/tarefas/bulk', array(
			'methods' => 'POST', 'callback' => array( $this, 'bulk' ), 'permission_callback' => $write,
		) );
		register_rest_route( self::NS, '/tarefas/reorder', array(
			'methods' => 'POST', 'callback' => array( $this, 'reorder' ), 'permission_callback' => $write,
		) );
		register_rest_route( self::NS, '/tarefas/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => $read, 'args' => $id ),
			array( 'methods' => 'PATCH', 'callback' => array( $this, 'update' ), 'permission_callback' => $write, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $write, 'args' => $id ),
		) );
		register_rest_route( self::NS, '/tarefas/(?P<id>\d+)/subtarefas', array(
			'methods' => 'POST', 'callback' => array( $this, 'add_subtask' ), 'permission_callback' => $write, 'args' => $id,
		) );
		register_rest_route( self::NS, '/subtarefas/(?P<id>\d+)', array(
			array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_subtask' ), 'permission_callback' => $write, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_subtask' ), 'permission_callback' => $write, 'args' => $id ),
		) );
		register_rest_route( self::NS, '/tarefas/(?P<id>\d+)/comentarios', array(
			'methods' => 'POST', 'callback' => array( $this, 'add_comment' ), 'permission_callback' => $write, 'args' => $id,
		) );
		register_rest_route( self::NS, '/tarefas/(?P<id>\d+)/dependencias', array(
			array( 'methods' => 'POST', 'callback' => array( $this, 'add_dependency' ), 'permission_callback' => $write, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'remove_dependency' ), 'permission_callback' => $write, 'args' => $id ),
		) );
	}

	private function scope(): ?array {
		return $this->ws->client_scope( $this->user_id(), PermissionManager::is_client() );
	}

	/* ------------------------------ Leitura ------------------------------ */

	public function index( \WP_REST_Request $req ): \WP_REST_Response {
		$assignee = $req->get_param( 'assignee' );
		$filters  = array(
			'pasta_id' => absint( $req->get_param( 'pasta_id' ) ),
			'status'   => sanitize_key( (string) $req->get_param( 'status' ) ),
			'priority' => sanitize_key( (string) $req->get_param( 'priority' ) ),
			'q'        => mb_substr( sanitize_text_field( (string) $req->get_param( 'q' ) ), 0, 100 ),
			'assignee' => 'me' === $assignee ? $this->user_id() : absint( $assignee ),
			'cliente_id' => absint( $req->get_param( 'cliente_id' ) ),
		);
		$from = BaseRepository::sanitize_datetime( (string) $req->get_param( 'from' ) );
		$to   = BaseRepository::sanitize_datetime( (string) $req->get_param( 'to' ) );
		if ( $from && $to ) {
			$filters['from'] = substr( $from, 0, 10 );
			$filters['to']   = substr( $to, 0, 10 );
		}
		return $this->ok( array( 'items' => $this->tasks->list( $filters, $this->scope() ) ) );
	}

	public function show( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$task = $this->tasks->get( (int) $req['id'], $this->scope() );
		if ( ! $task ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		if ( PermissionManager::is_client() ) { // histórico e comentários são internos
			$task['comments'] = array();
			$task['timeline'] = array();
			$task['time_logs'] = array();
			$task['attachments'] = array(); // Cliente nunca vê nem baixa anexos
		} else {
			$task['timeline'] = $this->audit->timeline( (int) $req['id'] );
			$task['time_logs'] = ( new \ChronoTask\Database\TimeLogRepository() )->for_task( (int) $req['id'] );
			$task['attachments'] = ( new \ChronoTask\Database\AttachmentRepository() )->for_task( (int) $req['id'] );
		}
		return $this->ok( $task );
	}

	/* ------------------------------ Escrita ------------------------------ */

	/**
	 * Valida/sanitiza o payload. Só devolve chaves presentes no request (PATCH parcial).
	 *
	 * @return array|\WP_Error
	 */
	private function sanitize( array $b, bool $creating ) {
		$out = array();

		if ( array_key_exists( 'title', $b ) || $creating ) {
			$title = trim( sanitize_text_field( (string) ( $b['title'] ?? '' ) ) );
			if ( '' === $title || mb_strlen( $title ) > 255 ) {
				return $this->fail( 'ct_invalid_title', 'Título obrigatório (até 255 caracteres).', 422 );
			}
			$out['title'] = $title;
		}
		foreach ( array( 'description', 'guidelines' ) as $f ) {
			if ( array_key_exists( $f, $b ) ) {
				$out[ $f ] = wp_kses_post( (string) $b[ $f ] );
			}
		}
		foreach ( array( 'status' => TaskRepository::STATUSES, 'priority' => TaskRepository::PRIORITIES, 'item_type' => array( 'task', 'milestone' ) ) as $f => $allowed ) {
			if ( array_key_exists( $f, $b ) ) {
				if ( ! in_array( $b[ $f ], $allowed, true ) ) {
					return $this->fail( 'ct_invalid_' . $f, "Valor inválido para {$f}.", 422 );
				}
				$out[ $f ] = $b[ $f ];
			}
		}
		foreach ( array( 'start_date', 'due_date' ) as $f ) {
			if ( array_key_exists( $f, $b ) ) {
				$dt = BaseRepository::sanitize_datetime( $b[ $f ] );
				if ( null === $dt && ! in_array( $b[ $f ], array( null, '' ), true ) ) {
					return $this->fail( 'ct_invalid_' . $f, 'Data inválida.', 422 );
				}
				$out[ $f ] = $dt;
			}
		}
		if ( isset( $out['start_date'], $out['due_date'] ) && $out['due_date'] < $out['start_date'] ) {
			return $this->fail( 'ct_invalid_range', 'O término não pode ser anterior ao início.', 422 );
		}
		foreach ( array( 'timebox_start', 'timebox_end' ) as $f ) {
			if ( array_key_exists( $f, $b ) ) {
				if ( in_array( $b[ $f ], array( null, '' ), true ) ) {
					$out[ $f ] = null;
				} elseif ( is_string( $b[ $f ] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $b[ $f ] ) ) {
					$out[ $f ] = $b[ $f ] . ':00';
				} else {
					return $this->fail( 'ct_invalid_' . $f, 'Horário inválido (use HH:MM).', 422 );
				}
			}
		}
		if ( ! empty( $out['timebox_start'] ) && ! empty( $out['timebox_end'] ) && $out['timebox_end'] <= $out['timebox_start'] ) {
			return $this->fail( 'ct_invalid_range', 'O fim do bloco deve ser depois do início.', 422 );
		}
		if ( array_key_exists( 'estimated_minutes', $b ) ) {
			$out['estimated_minutes'] = min( 100000, max( 0, (int) $b['estimated_minutes'] ) );
		}
		foreach ( array( 'is_client_visible', 'is_archived' ) as $f ) {
			if ( array_key_exists( $f, $b ) ) {
				$out[ $f ] = $b[ $f ] ? 1 : 0;
			}
		}
		if ( array_key_exists( 'position', $b ) ) {
			$out['position'] = (int) $b['position'];
		}
		if ( array_key_exists( 'assignees', $b ) ) {
			$out['assignees'] = is_array( $b['assignees'] ) ? array_map( 'absint', $b['assignees'] ) : array();
		}
		if ( array_key_exists( 'tags', $b ) ) {
			$out['tags'] = is_array( $b['tags'] ) ? array_map( static fn( $t ) => sanitize_text_field( (string) $t ), $b['tags'] ) : array();
		}
		if ( array_key_exists( 'pasta_id', $b ) ) {
			$out['pasta_id'] = absint( $b['pasta_id'] );
		}
		if ( array_key_exists( 'fase_id', $b ) ) {
			$out['fase_id'] = absint( $b['fase_id'] ) ?: null;
		}
		return $out;
	}

	public function create( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'task_write' ) ) {
			return $err;
		}
		$data = $this->sanitize( $this->body( $req ), true );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$pasta = $this->ws->find_pasta( (int) ( $data['pasta_id'] ?? 0 ) );
		if ( ! $pasta ) {
			return $this->fail( 'ct_invalid_pasta', 'Pasta inválida.', 422 );
		}
		if ( ! empty( $data['fase_id'] ) ) {
			$fase = $this->ws->find_fase( (int) $data['fase_id'] );
			if ( ! $fase || (int) $fase['pasta_id'] !== (int) $pasta['id'] ) {
				return $this->fail( 'ct_invalid_fase', 'Fase inválida para esta pasta.', 422 );
			}
		}
		$id = $this->tasks->create( $data, $pasta, $this->user_id() );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$this->audit->log( (int) $pasta['workspace_id'], $id, $this->user_id(), 'task_created', array( 'title' => $data['title'] ) );
		Notifier::assigned( (int) $pasta['workspace_id'], $id, $data['assignees'] ?? array(), $this->user_id() );
		return $this->ok( $this->tasks->get( $id, null ), 201 );
	}

	public function update( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'task_write' ) ) {
			return $err;
		}
		$id    = (int) $req['id'];
		$basic = $this->tasks->basics( $id );
		if ( ! $basic ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		$data = $this->sanitize( $this->body( $req ), false );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$start = array_key_exists( 'start_date', $data ) ? $data['start_date'] : $basic['start_date'];
		$due   = array_key_exists( 'due_date', $data ) ? $data['due_date'] : $basic['due_date'];
		if ( $start && $due && $due < $start ) {
			return $this->fail( 'ct_invalid_range', 'O término não pode ser anterior ao início.', 422 );
		}
		$new_pasta = null;
		if ( isset( $data['pasta_id'] ) ) {
			if ( (int) $data['pasta_id'] === (int) $basic['pasta_id'] ) {
				unset( $data['pasta_id'] );
			} else {
				$new_pasta = $this->ws->find_pasta( $data['pasta_id'] );
				if ( ! $new_pasta ) {
					return $this->fail( 'ct_invalid_pasta', 'Pasta inválida.', 422 );
				}
			}
		}
		// Fase: precisa pertencer à pasta de destino; ao mover de pasta sem informar fase, a tarefa fica "sem fase".
		$target_pasta = $new_pasta ? (int) $new_pasta['id'] : (int) $basic['pasta_id'];
		if ( $new_pasta && ! array_key_exists( 'fase_id', $data ) ) {
			$data['fase_id'] = null;
		}
		if ( ! empty( $data['fase_id'] ) ) {
			$fase = $this->ws->find_fase( (int) $data['fase_id'] );
			if ( ! $fase || (int) $fase['pasta_id'] !== $target_pasta ) {
				return $this->fail( 'ct_invalid_fase', 'Fase inválida para esta pasta.', 422 );
			}
		}
		$diff = $this->tasks->update( $id, $data, $new_pasta );
		if ( is_wp_error( $diff ) ) {
			return $diff;
		}
		$rescheduled = array();
		if ( isset( $diff['start_date'] ) || isset( $diff['due_date'] ) ) { // reagendamento automático das dependentes
			$rescheduled = $this->tasks->cascade( $id );
			$this->log_cascade( (int) $basic['workspace_id'], $rescheduled, $id );
		}
		if ( isset( $diff['assignees'] ) ) { // só quem acabou de ser atribuído é avisado
			Notifier::assigned( (int) $basic['workspace_id'], $id, array_diff( (array) $diff['assignees']['to'], (array) $diff['assignees']['from'] ), $this->user_id() );
		}
		if ( $diff ) {
			unset( $diff['description'], $diff['guidelines'] ); // textos longos não vão para o payload do log
			if ( $diff ) {
				$this->audit->log( (int) $basic['workspace_id'], $id, $this->user_id(), 'task_updated', $diff );
			}
		}
		$out = $this->tasks->get( $id, null );
		$out['rescheduled'] = $rescheduled;
		return $this->ok( $out );
	}

	/** Registra no histórico das dependentes que foram reagendadas em cascata. */
	private function log_cascade( int $workspace_id, array $moved, int $cause_id ): void {
		foreach ( $moved as $m ) {
			$this->audit->log( $workspace_id, (int) $m['id'], $this->user_id(), 'task_updated', array( 'due_date' => array( 'from' => $m['from_due'], 'to' => $m['due'] ), 'via' => 'cascade', 'cause' => $cause_id ) );
		}
	}

	public function destroy( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'task_write' ) ) {
			return $err;
		}
		$id    = (int) $req['id'];
		$basic = $this->tasks->basics( $id );
		if ( ! $basic ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		$this->tasks->delete( $id );
		$this->audit->log( (int) $basic['workspace_id'], $id, $this->user_id(), 'task_deleted' );
		return $this->ok( array( 'deleted' => true ) );
	}

	public function bulk( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'task_write' ) ) {
			return $err;
		}
		$b   = $this->body( $req );
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) ( $b['ids'] ?? array() ) ) ) ) ), 0, 200 );
		if ( ! $ids ) {
			return $this->fail( 'ct_invalid', 'Nenhuma tarefa selecionada.', 422 );
		}
		$action  = $b['action'] ?? 'update';
		$changes = array();
		if ( 'update' === $action ) {
			$changes = $this->sanitize( array_intersect_key( (array) ( $b['changes'] ?? array() ), array_flip( array( 'status', 'priority', 'due_date', 'assignees' ) ) ), false );
			if ( is_wp_error( $changes ) ) {
				return $changes;
			}
		} elseif ( 'delete' !== $action ) {
			return $this->fail( 'ct_invalid', 'Ação inválida.', 422 );
		}

		$done = 0;
		foreach ( $ids as $id ) {
			$basic = $this->tasks->basics( $id );
			if ( ! $basic ) {
				continue;
			}
			if ( 'delete' === $action ) {
				$this->tasks->delete( $id );
				$this->audit->log( (int) $basic['workspace_id'], $id, $this->user_id(), 'task_deleted', array( 'bulk' => true ) );
			} else {
				$diff = $this->tasks->update( $id, $changes );
				if ( $diff && ! is_wp_error( $diff ) ) {
					$this->audit->log( (int) $basic['workspace_id'], $id, $this->user_id(), 'task_updated', $diff + array( 'bulk' => true ) );
					if ( isset( $diff['due_date'] ) ) {
						$this->log_cascade( (int) $basic['workspace_id'], $this->tasks->cascade( $id ), $id );
					}
					if ( isset( $diff['assignees'] ) ) {
						Notifier::assigned( (int) $basic['workspace_id'], $id, array_diff( (array) $diff['assignees']['to'], (array) $diff['assignees']['from'] ), $this->user_id() );
					}
				}
			}
			$done++;
		}
		return $this->ok( array( 'affected' => $done ) );
	}

	/**
	 * Drag & drop do Kanban: body { status, ids: [ordem final da coluna] }.
	 * Cada tarefa recebe o status da coluna e a posição 1..n (mudança de status gera audit log).
	 */
	public function reorder( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'task_write' ) ) {
			return $err;
		}
		$b      = $this->body( $req );
		$status = $b['status'] ?? '';
		$ids    = array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) ( $b['ids'] ?? array() ) ) ) ) ), 0, 500 );
		if ( ! in_array( $status, TaskRepository::STATUSES, true ) || ! $ids ) {
			return $this->fail( 'ct_invalid', 'Dados de reordenação inválidos.', 422 );
		}
		foreach ( $ids as $i => $id ) {
			$basic = $this->tasks->basics( $id );
			if ( ! $basic ) {
				continue;
			}
			if ( $basic['status'] !== $status ) {
				$diff = $this->tasks->update( $id, array( 'status' => $status ) );
				if ( $diff && ! is_wp_error( $diff ) ) {
					$this->audit->log( (int) $basic['workspace_id'], $id, $this->user_id(), 'task_updated', $diff + array( 'via' => 'kanban' ) );
				}
			}
			$this->tasks->set_position( $id, $i + 1 );
		}
		return $this->ok( array( 'ok' => true ) );
	}

	/* --------------------------- Subtarefas ---------------------------- */

	public function add_subtask( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$basic = $this->tasks->basics( (int) $req['id'] );
		$title = trim( sanitize_text_field( (string) ( $this->body( $req )['title'] ?? '' ) ) );
		if ( ! $basic ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		if ( '' === $title || mb_strlen( $title ) > 255 ) {
			return $this->fail( 'ct_invalid_title', 'Título inválido.', 422 );
		}
		$this->tasks->add_subtask( (int) $basic['id'], $title );
		return $this->ok( $this->tasks->get( (int) $basic['id'], null ), 201 );
	}

	public function update_subtask( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$sub = $this->tasks->find_subtask( (int) $req['id'] );
		if ( ! $sub ) {
			return $this->fail( 'ct_not_found', 'Subtarefa não encontrada.', 404 );
		}
		$b    = $this->body( $req );
		$data = array();
		if ( isset( $b['title'] ) ) {
			$data['title'] = mb_substr( trim( sanitize_text_field( (string) $b['title'] ) ), 0, 255 );
		}
		if ( array_key_exists( 'done', $b ) ) {
			$data['done'] = (bool) $b['done'];
		}
		$this->tasks->update_subtask( (int) $sub['id'], $data, $this->user_id() );
		return $this->ok( $this->tasks->get( (int) $sub['tarefa_id'], null ) );
	}

	public function delete_subtask( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$sub = $this->tasks->find_subtask( (int) $req['id'] );
		if ( ! $sub ) {
			return $this->fail( 'ct_not_found', 'Subtarefa não encontrada.', 404 );
		}
		$this->tasks->delete_subtask( (int) $sub['id'] );
		return $this->ok( $this->tasks->get( (int) $sub['tarefa_id'], null ) );
	}

	/* ------------------- Comentários e dependências -------------------- */

	public function add_comment( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'comment', 30 ) ) {
			return $err;
		}
		$basic   = $this->tasks->basics( (int) $req['id'] );
		$content = trim( sanitize_textarea_field( (string) ( $this->body( $req )['content'] ?? '' ) ) );
		if ( ! $basic ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		if ( '' === $content || mb_strlen( $content ) > 5000 ) {
			return $this->fail( 'ct_invalid', 'Comentário vazio ou longo demais.', 422 );
		}
		$res = $this->tasks->add_comment( (int) $basic['id'], $this->user_id(), $content );
		$this->audit->log( (int) $basic['workspace_id'], (int) $basic['id'], $this->user_id(), 'comment_added', array( 'mentions' => $res['mentions'] ) );
		Notifier::mentioned( (int) $basic['workspace_id'], (int) $basic['id'], $res['mentions'], $this->user_id(), $content );
		return $this->ok( $this->tasks->get( (int) $basic['id'], null ), 201 );
	}

	public function add_dependency( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		return $this->dependency( $req, true );
	}

	public function remove_dependency( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		return $this->dependency( $req, false );
	}

	/** Body: { "other_id": 12, "direction": "blocked_by" | "blocks" } */
	private function dependency( \WP_REST_Request $req, bool $add ) {
		$b     = $this->body( $req );
		$id    = (int) $req['id'];
		$other = absint( $b['other_id'] ?? 0 );
		$dir   = $b['direction'] ?? 'blocked_by';
		$basic = $this->tasks->basics( $id );
		if ( ! $basic || ! $this->tasks->exists( $other ) || ! in_array( $dir, array( 'blocked_by', 'blocks' ), true ) ) {
			return $this->fail( 'ct_invalid', 'Dependência inválida.', 422 );
		}
		[ $blocker, $blocked ] = 'blocked_by' === $dir ? array( $other, $id ) : array( $id, $other );
		$rescheduled = array();
		if ( $add ) {
			$res = $this->tasks->add_dependency( $blocker, $blocked, (string) ( $b['type'] ?? 'finish_to_start' ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$rescheduled = $this->tasks->cascade( $blocker ); // a nova dependência já respeita as datas
			$this->log_cascade( (int) $basic['workspace_id'], $rescheduled, $blocker );
		} else {
			$this->tasks->remove_dependency( $blocker, $blocked );
		}
		$this->audit->log( (int) $basic['workspace_id'], $id, $this->user_id(), $add ? 'dependency_added' : 'dependency_removed', array( 'blocker' => $blocker, 'blocked' => $blocked ) );
		$out = $this->tasks->get( $id, null );
		$out['rescheduled'] = $rescheduled;
		return $this->ok( $out );
	}
}
