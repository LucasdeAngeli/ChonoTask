<?php
namespace ChronoTask\Database;

use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/** Metadados de anexos (arquivos no vault e links externos). O conteúdo nunca passa por aqui. */
class AttachmentRepository extends BaseRepository {

	public function for_task( int $task_id ): array {
		return array_map(
			static function ( array $r ): array {
				$u = get_userdata( (int) $r['uploaded_by'] );
				return array(
					'id'         => (int) $r['id'],
					'type'       => $r['attachment_type'],
					'name'       => $r['original_name'],
					'mime'       => $r['mime_type'],
					'size'       => (int) $r['file_size'],
					'url'        => 'link' === $r['attachment_type'] ? $r['external_url'] : null, // hash do vault nunca é exposto
					'user_id'    => (int) $r['uploaded_by'],
					'user'       => $u ? $u->display_name : 'Usuário removido',
					'created_at' => $r['created_at'],
				);
			},
			$this->rows( 'SELECT * FROM ' . $this->t( 'anexos' ) . ' WHERE tarefa_id = %d ORDER BY id DESC LIMIT 200', array( $task_id ) )
		);
	}

	public function find( int $id ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'anexos' ) . ' WHERE id = %d', array( $id ) );
	}

	/** @param array{stored_hash:string,original_name:string,mime_type:string,file_size:int} $meta */
	public function add_file( int $task_id, int $user_id, array $meta ): int {
		$this->db()->insert(
			$this->t( 'anexos' ),
			array(
				'tarefa_id' => $task_id, 'uploaded_by' => $user_id, 'attachment_type' => 'file',
				'original_name' => $meta['original_name'], 'stored_hash' => $meta['stored_hash'], 'mime_type' => $meta['mime_type'], 'file_size' => $meta['file_size'], 'created_at' => $this->now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		return (int) $this->db()->insert_id;
	}

	public function add_link( int $task_id, int $user_id, string $url, string $title ): int {
		$this->db()->insert(
			$this->t( 'anexos' ),
			array( 'tarefa_id' => $task_id, 'uploaded_by' => $user_id, 'attachment_type' => 'link', 'original_name' => $title, 'external_url' => $url, 'created_at' => $this->now() ),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		return (int) $this->db()->insert_id;
	}

	/** Remove a linha e, se for arquivo, o conteúdo do vault. */
	public function delete( array $row ): void {
		if ( 'file' === $row['attachment_type'] && ! empty( $row['stored_hash'] ) ) {
			SecureStorage::delete( $row['stored_hash'] );
		}
		$this->db()->delete( $this->t( 'anexos' ), array( 'id' => (int) $row['id'] ), array( '%d' ) );
	}

	/** Ao excluir a tarefa: apaga os arquivos do vault (sem deixar órfãos) e as linhas. */
	public function purge_for_task( int $task_id ): void {
		foreach ( $this->rows( 'SELECT * FROM ' . $this->t( 'anexos' ) . ' WHERE tarefa_id = %d', array( $task_id ) ) as $row ) {
			$this->delete( $row );
		}
	}
}
