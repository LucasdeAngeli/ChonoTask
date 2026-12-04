<?php
namespace ChronoTask\Api;

use ChronoTask\Core\Scheduler;
use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\TaskRepository;
use ChronoTask\Database\WorkspaceRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/** Dados do Gantt (tarefas + dependências + caminho crítico) e gestão de fases. */
class PlanningController extends RestController {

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

		register_rest_route( self::NS, '/pastas/(?P<id>\d+)/gantt', array( 'methods' => 'GET', 'callback' => array( $this, 'gantt' ), 'permission_callback' => $read, 'args' => $id ) );
		register_rest_route( self::NS, '/pastas/(?P<id>\d+)/fases', array( 'methods' => 'POST', 'callback' => array( $this, 'create_fase' ), 'permission_callback' => $write, 'args' => $id ) );
		register_rest_route( self::NS, '/fases/(?P<id>\d+)', array(
			array( 'methods' => 'PATCH', 'callback' => array( $this, 'update_fase' ), 'permission_callback' => $write, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_fase' ), 'permission_callback' => $write, 'args' => $id ),
		) );
	}

	public function gantt( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$pasta_id = (int) $req['id'];
		$pasta    = $this->ws->find_pasta( $pasta_id );
		$scope    = $this->ws->client_scope( $this->user_id(), PermissionManager::is_client() );
		if ( ! $pasta || ( null !== $scope && ! in_array( (int) $pasta['cliente_id'], $scope, true ) ) ) {
			return $this->fail( 'ct_not_found', 'Pasta não encontrada.', 404 );
		}
		$items = $this->tasks->list( array( 'pasta_id' => $pasta_id ), $scope );
		$ids   = array_map( static fn( $t ) => (int) $t['id'], $items );
		$edges = $this->tasks->edges_among( $ids );

		$map = array();
		foreach ( $items as $t ) {
			$map[ (int) $t['id'] ] = array(
				'start'  => $t['start_date'] ? substr( $t['start_date'], 0, 10 ) : null,
				'due'    => $t['due_date'] ? substr( $t['due_date'], 0, 10 ) : null,
				'status' => $t['status'],
			);
		}
		return $this->ok( array(
			'pasta'    => array( 'id' => $pasta_id, 'name' => $pasta['name'] ),
			'fases'    => $this->ws->fases_of( $pasta_id ),
			'items'    => $items,
			'edges'    => $edges,
			'critical' => Scheduler::critical_ids( $map, $edges ),
		) );
	}

	private function pasta_or_error( int $pasta_id ) {
		$pasta = $this->ws->find_pasta( $pasta_id );
		return $pasta ?: $this->fail( 'ct_not_found', 'Pasta não encontrada.', 404 );
	}

	private function fase_name( array $b ) {
		$name = trim( sanitize_text_field( (string) ( $b['name'] ?? '' ) ) );
		return ( '' === $name || mb_strlen( $name ) > 150 ) ? $this->fail( 'ct_invalid', 'Nome da fase obrigatório (até 150 caracteres).', 422 ) : $name;
	}

	public function create_fase( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'fase_write', 60 ) ) {
			return $err;
		}
		$pasta = $this->pasta_or_error( (int) $req['id'] );
		$name  = $this->fase_name( $this->body( $req ) );
		if ( is_wp_error( $pasta ) ) {
			return $pasta;
		}
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$fid = $this->ws->create_fase( (int) $pasta['id'], $name );
		$this->audit->log( (int) $pasta['workspace_id'], null, $this->user_id(), 'fase_created', array( 'id' => $fid, 'pasta' => (int) $pasta['id'] ) );
		return $this->ok( array( 'id' => $fid, 'fases' => $this->ws->fases_of( (int) $pasta['id'] ) ), 201 );
	}

	public function update_fase( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$fase = $this->ws->find_fase( (int) $req['id'] );
		$b    = $this->body( $req );
		$name = $this->fase_name( $b );
		if ( ! $fase ) {
			return $this->fail( 'ct_not_found', 'Fase não encontrada.', 404 );
		}
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$this->ws->update_fase( (int) $fase['id'], $name, isset( $b['position'] ) ? (int) $b['position'] : null );
		return $this->ok( array( 'fases' => $this->ws->fases_of( (int) $fase['pasta_id'] ) ) );
	}

	public function delete_fase( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$fase = $this->ws->find_fase( (int) $req['id'] );
		if ( ! $fase ) {
			return $this->fail( 'ct_not_found', 'Fase não encontrada.', 404 );
		}
		$this->ws->delete_fase( (int) $fase['id'] );
		return $this->ok( array( 'fases' => $this->ws->fases_of( (int) $fase['pasta_id'] ) ) );
	}
}
