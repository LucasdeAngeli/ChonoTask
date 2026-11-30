<?php
namespace ChronoTask\Database;

use ChronoTask\Core\Avatar;

defined( 'ABSPATH' ) || exit;

class NotificationRepository extends BaseRepository {

	/**
	 * Cria a notificação; `dedupe_key` único por usuário impede repetir o mesmo aviso (INSERT IGNORE).
	 *
	 * @return int id criado ou 0 se já existia
	 */
	public function create( int $workspace_id, int $user_id, string $type, ?int $task_id, ?int $actor_id, string $snippet = '', array $meta = array(), ?string $dedupe = null ): int {
		$db = $this->db();
		$db->query( $db->prepare( // phpcs:ignore WordPress.DB
			'INSERT IGNORE INTO ' . $this->t( 'notificacoes' ) . ' (workspace_id, user_id, type, tarefa_id, actor_id, snippet, meta_json, dedupe_key, created_at) VALUES (%d, %d, %s, %d, %d, %s, %s, %s, %s)',
			$workspace_id, $user_id, $type, (int) $task_id, (int) $actor_id, mb_substr( $snippet, 0, 255 ), $meta ? wp_json_encode( $meta ) : '', $dedupe ?? 'n:' . bin2hex( random_bytes( 8 ) ), $this->now() // sem chave: única por notificação (UNIQUE não deve colidir em '')
		) );
		return (int) $db->insert_id;
	}

	public function unread_count( int $user_id ): int {
		return (int) $this->var( 'SELECT COUNT(*) FROM ' . $this->t( 'notificacoes' ) . ' n JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = n.tarefa_id WHERE n.user_id = %d AND n.read_at IS NULL', array( $user_id ) );
	}

	/** Mais recentes primeiro; só de tarefas que ainda existem. */
	public function list( int $user_id, int $limit = 30 ): array {
		return array_map(
			static function ( array $r ): array {
				$actor = $r['actor_id'] ? get_userdata( (int) $r['actor_id'] ) : null;
				$meta  = $r['meta_json'] ? json_decode( $r['meta_json'], true ) : array();
				return array(
					'id'         => (int) $r['id'],
					'type'       => $r['type'],
					'bucket'     => is_array( $meta ) ? ( $meta['bucket'] ?? null ) : null,
					'task_id'    => (int) $r['tarefa_id'],
					'task_code'  => $r['code'],
					'task_title' => $r['title'],
					'actor'      => $actor ? $actor->display_name : null,
					'actor_avatar' => $actor ? Avatar::url( (int) $actor->ID ) : null,
					'snippet'    => $r['snippet'],
					'created_at' => $r['created_at'],
					'read'       => null !== $r['read_at'],
				);
			},
			$this->rows(
				'SELECT n.*, t.code, t.title FROM ' . $this->t( 'notificacoes' ) . ' n JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = n.tarefa_id WHERE n.user_id = %d ORDER BY n.id DESC LIMIT %d',
				array( $user_id, $limit )
			)
		);
	}

	/** @param int[]|null $ids null = todas */
	public function mark_read( int $user_id, ?array $ids ): void {
		$db    = $this->db();
		$table = $this->t( 'notificacoes' );
		if ( null === $ids ) {
			$db->query( $db->prepare( "UPDATE {$table} SET read_at = %s WHERE user_id = %d AND read_at IS NULL", $this->now(), $user_id ) ); // phpcs:ignore WordPress.DB
			return;
		}
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( $ids ) {
			$db->query( $db->prepare( "UPDATE {$table} SET read_at = %s WHERE user_id = %d AND read_at IS NULL AND id IN (" . $this->in_ints( $ids ) . ')', array_merge( array( $this->now(), $user_id ), $ids ) ) ); // phpcs:ignore WordPress.DB
		}
	}

	public function find( int $id ): ?array {
		return $this->row( 'SELECT n.*, t.code, t.title FROM ' . $this->t( 'notificacoes' ) . ' n JOIN ' . $this->t( 'tarefas' ) . ' t ON t.id = n.tarefa_id WHERE n.id = %d', array( $id ) );
	}

	public function mark_emailed( int $id ): void {
		$this->db()->update( $this->t( 'notificacoes' ), array( 'emailed_at' => $this->now() ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	public function purge_for_task( int $task_id ): void {
		$this->db()->delete( $this->t( 'notificacoes' ), array( 'tarefa_id' => $task_id ), array( '%d' ) );
	}

	/** Limpeza (cron diário): lidas há mais de 60 dias e quaisquer com mais de 180. */
	public function prune(): void {
		$db    = $this->db();
		$table = $this->t( 'notificacoes' );
		$db->query( "DELETE FROM {$table} WHERE (read_at IS NOT NULL AND read_at < (UTC_TIMESTAMP() - INTERVAL 60 DAY)) OR created_at < (UTC_TIMESTAMP() - INTERVAL 180 DAY)" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Tarefas abertas com prazo até amanhã (inclui atrasadas), por responsável — base do aviso de prazo crítico.
	 *
	 * @return array<int, array{task_id:int,workspace_id:int,user_id:int,due:string,code:string,title:string}>
	 */
	public function deadline_candidates( string $tomorrow ): array {
		return array_map(
			static fn( $r ) => array( 'task_id' => (int) $r['id'], 'workspace_id' => (int) $r['workspace_id'], 'user_id' => (int) $r['user_id'], 'due' => substr( $r['due_date'], 0, 10 ), 'code' => $r['code'], 'title' => $r['title'] ),
			$this->rows(
				'SELECT t.id, t.workspace_id, t.due_date, t.code, t.title, r.user_id FROM ' . $this->t( 'tarefas' ) . ' t JOIN ' . $this->t( 'tarefa_responsaveis' ) . " r ON r.tarefa_id = t.id
				 WHERE t.status <> 'done' AND t.is_archived = 0 AND t.due_date IS NOT NULL AND t.due_date < %s ORDER BY t.due_date ASC LIMIT 5000",
				array( gmdate( 'Y-m-d', strtotime( $tomorrow . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00' )
			)
		);
	}

	/** Atrasadas e que vencem hoje de um usuário (para o resumo diário). */
	public function digest_tasks( int $user_id, string $today ): array {
		return $this->rows(
			'SELECT t.id, t.code, t.title, t.due_date FROM ' . $this->t( 'tarefas' ) . ' t JOIN ' . $this->t( 'tarefa_responsaveis' ) . " r ON r.tarefa_id = t.id
			 WHERE r.user_id = %d AND t.status <> 'done' AND t.is_archived = 0 AND t.due_date IS NOT NULL AND t.due_date < %s ORDER BY t.due_date ASC LIMIT 50",
			array( $user_id, gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00' )
		);
	}
}
