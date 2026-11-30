<?php
namespace ChronoTask\Database;

use ChronoTask\Core\Helper;

defined( 'ABSPATH' ) || exit;

/** Histórico imutável: só INSERT e SELECT (nunca UPDATE/DELETE). */
class AuditRepository extends BaseRepository {

	public function log( int $workspace_id, ?int $task_id, int $user_id, string $action, array $payload = array() ): void {
		$this->db()->insert(
			$this->t( 'logs' ),
			array(
				'workspace_id' => $workspace_id,
				'tarefa_id'    => $task_id,
				'user_id'      => $user_id,
				'action_type'  => substr( sanitize_key( $action ), 0, 50 ),
				'payload_json' => $payload ? wp_json_encode( $payload ) : null,
				'ip_hash'      => Helper::ip_hash(),
				'created_at'   => $this->now(), // UTC: o front converte para o fuso local
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/** Timeline da tarefa, mais recente primeiro. */
	public function timeline( int $task_id, int $limit = 50 ): array {
		$rows = $this->rows(
			'SELECT id, user_id, action_type, payload_json, created_at FROM ' . $this->t( 'logs' ) . ' WHERE tarefa_id = %d ORDER BY id DESC LIMIT %d',
			array( $task_id, $limit )
		);
		return array_map(
			static function ( array $r ): array {
				$user = get_userdata( (int) $r['user_id'] );
				return array(
					'id'      => (int) $r['id'],
					'user'    => $user ? $user->display_name : 'Sistema',
					'action'  => $r['action_type'],
					'payload' => $r['payload_json'] ? json_decode( $r['payload_json'], true ) : null,
					'at'      => $r['created_at'],
				);
			},
			$rows
		);
	}
}
