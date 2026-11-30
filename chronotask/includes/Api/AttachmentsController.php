<?php
namespace ChronoTask\Api;

use ChronoTask\Core\Helper;
use ChronoTask\Database\AttachmentRepository;
use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\TaskRepository;
use ChronoTask\Security\PermissionManager;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/**
 * Anexos de tarefas. Upload multipart seguro (vault fora da web root), links externos e exclusão.
 * O DOWNLOAD não é REST: é servido por GET /chronotask/download/{id} (Router::serve_download), que
 * valida login + papel de equipe e faz streaming — o caminho/hash do arquivo nunca chega ao navegador.
 */
class AttachmentsController extends RestController {

	private AttachmentRepository $files;
	private TaskRepository $tasks;
	private AuditRepository $audit;

	public function __construct() {
		$this->files = new AttachmentRepository();
		$this->tasks = new TaskRepository();
		$this->audit = new AuditRepository();
	}

	public function register_routes(): void {
		$write = $this->can( PermissionManager::CAP_MANAGE_TASKS );
		$id    = array( 'id' => array( 'validate_callback' => static fn( $v ) => ctype_digit( (string) $v ) ) );
		register_rest_route( self::NS, '/tarefas/(?P<id>\d+)/anexos', array( 'methods' => 'POST', 'callback' => array( $this, 'upload' ), 'permission_callback' => $write, 'args' => $id ) );
		register_rest_route( self::NS, '/tarefas/(?P<id>\d+)/links', array( 'methods' => 'POST', 'callback' => array( $this, 'add_link' ), 'permission_callback' => $write, 'args' => $id ) );
		register_rest_route( self::NS, '/anexos/(?P<id>\d+)', array( 'methods' => 'DELETE', 'callback' => array( $this, 'destroy' ), 'permission_callback' => $write, 'args' => $id ) );
	}

	public function upload( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'attach_write', 40 ) ) {
			return $err;
		}
		$task = $this->tasks->basics( (int) $req['id'] );
		if ( ! $task ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		$file = (array) ( $req->get_file_params()['file'] ?? array() );
		if ( empty( $file['tmp_name'] ) || (int) ( $file['error'] ?? 0 ) !== UPLOAD_ERR_OK ) {
			return $this->fail( 'ct_upload_failed', 'Falha no envio do arquivo (ele pode exceder o limite do servidor).', 400 );
		}
		$meta = SecureStorage::store( (string) $file['tmp_name'], (string) ( $file['name'] ?? 'arquivo' ), (int) $task['id'] );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}
		$id = $this->files->add_file( (int) $task['id'], $this->user_id(), $meta );
		$this->audit->log( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), 'attachment_added', array( 'name' => $meta['original_name'], 'size' => $meta['file_size'] ) );
		return $this->ok( array( 'id' => $id, 'attachments' => $this->files->for_task( (int) $task['id'] ) ), 201 );
	}

	public function add_link( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'attach_write', 40 ) ) {
			return $err;
		}
		$task = $this->tasks->basics( (int) $req['id'] );
		$b    = $this->body( $req );
		$url  = Helper::safe_url( (string) ( $b['url'] ?? '' ) );
		if ( ! $task ) {
			return $this->fail( 'ct_not_found', 'Tarefa não encontrada.', 404 );
		}
		if ( ! $url ) {
			return $this->fail( 'ct_invalid_url', 'Informe um link http(s) válido, sem usuário/senha embutidos.', 422 );
		}
		$title = mb_substr( trim( sanitize_text_field( (string) ( $b['title'] ?? '' ) ) ), 0, 255 );
		if ( '' === $title ) {
			$title = mb_substr( (string) wp_parse_url( $url, PHP_URL_HOST ), 0, 255 );
		}
		$id = $this->files->add_link( (int) $task['id'], $this->user_id(), $url, $title );
		$this->audit->log( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), 'link_added', array( 'title' => $title ) );
		return $this->ok( array( 'id' => $id, 'attachments' => $this->files->for_task( (int) $task['id'] ) ), 201 );
	}

	/** Só quem enviou (ou quem gerencia o workspace) remove. */
	public function destroy( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$row = $this->files->find( (int) $req['id'] );
		if ( ! $row ) {
			return $this->fail( 'ct_not_found', 'Anexo não encontrado.', 404 );
		}
		if ( (int) $row['uploaded_by'] !== $this->user_id() && ! PermissionManager::can( PermissionManager::CAP_MANAGE_WS ) ) {
			return $this->fail( 'ct_forbidden', 'Sem permissão para remover este anexo.', 403 );
		}
		$task = $this->tasks->basics( (int) $row['tarefa_id'] );
		$this->files->delete( $row );
		if ( $task ) {
			$this->audit->log( (int) $task['workspace_id'], (int) $task['id'], $this->user_id(), 'attachment_removed', array( 'name' => $row['original_name'] ) );
		}
		return $this->ok( array( 'attachments' => $this->files->for_task( (int) $row['tarefa_id'] ) ) );
	}

	/** Chamado pelo Router (GET /chronotask/download/{id}). Termina a requisição. */
	public static function serve_download( int $attachment_id, bool $inline ): void {
		if ( ! is_user_logged_in() || ! PermissionManager::can_access_attachments() ) {
			status_header( 403 );
			exit;
		}
		$files = new AttachmentRepository();
		$row   = $files->find( $attachment_id );
		if ( ! $row || 'file' !== $row['attachment_type'] || empty( $row['stored_hash'] ) ) {
			status_header( 404 );
			exit;
		}
		if ( ! SecureStorage::exists( $row['stored_hash'] ) ) {
			status_header( 404 );
			exit;
		}
		$range = (string) ( $_SERVER['HTTP_RANGE'] ?? '' ); // phpcs:ignore WordPress.Security
		if ( '' === $range || 0 === strpos( $range, 'bytes=0-' ) ) { // buscas em vídeo não contam como novo download
			$task = ( new TaskRepository() )->basics( (int) $row['tarefa_id'] );
			( new AuditRepository() )->log( (int) ( $task['workspace_id'] ?? 0 ), (int) $row['tarefa_id'], get_current_user_id(), 'attachment_downloaded', array( 'name' => $row['original_name'] ) );
		}
		$res = SecureStorage::stream( $row['stored_hash'], $row['original_name'], (string) $row['mime_type'], $inline );
		if ( is_wp_error( $res ) ) {
			$data = $res->get_error_data();
			status_header( (int) ( is_array( $data ) ? ( $data['status'] ?? 404 ) : 404 ) );
		}
		exit;
	}
}
