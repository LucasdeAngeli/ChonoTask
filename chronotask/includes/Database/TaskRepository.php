<?php
namespace ChronoTask\Database;

use ChronoTask\Core\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * Tarefas, responsáveis, tags, subtarefas, comentários e dependências.
 * `$scope` = null (sem restrição) ou lista de cliente_id permitidos (perfil Cliente,
 * que além disso só enxerga tarefas com is_client_visible = 1).
 */
class TaskRepository extends BaseRepository {

	public const STATUSES   = array( 'todo', 'in_progress', 'review', 'done' );
	public const PRIORITIES = array( 'none', 'low', 'medium', 'high', 'urgent' );

	/* ------------------------------ Leitura ------------------------------ */

	/**
	 * @param array{pasta_id?:int,status?:string,priority?:string,assignee?:int,q?:string,include_archived?:bool} $f
	 */
	public function list( array $f, ?array $scope ): array {
		if ( array() === $scope ) {
			return array();
		}
		[ $where, $args ] = $this->scope_where( $scope );

		if ( ! empty( $f['pasta_id'] ) ) {
			$where[] = 't.pasta_id = %d';
			$args[]  = (int) $f['pasta_id'];
		}
		if ( ! empty( $f['cliente_id'] ) ) {
			$where[] = 't.cliente_id = %d';
			$args[]  = (int) $f['cliente_id'];
		}
		// Período [from, to] (datas Y-m-d): tarefas cujo intervalo início–prazo se sobrepõe ao período.
		if ( ! empty( $f['from'] ) && ! empty( $f['to'] ) ) {
			$where[] = '(COALESCE(t.start_date, t.due_date) IS NOT NULL AND COALESCE(t.start_date, t.due_date) < %s AND COALESCE(t.due_date, t.start_date) >= %s)';
			$args[]  = gmdate( 'Y-m-d', strtotime( $f['to'] . ' UTC' ) + DAY_IN_SECONDS ) . ' 00:00:00';
			$args[]  = $f['from'] . ' 00:00:00';
		}
		if ( ! empty( $f['status'] ) && in_array( $f['status'], self::STATUSES, true ) ) {
			$where[] = 't.status = %s';
			$args[]  = $f['status'];
		}
		if ( ! empty( $f['priority'] ) && in_array( $f['priority'], self::PRIORITIES, true ) ) {
			$where[] = 't.priority = %s';
			$args[]  = $f['priority'];
		}
		if ( ! empty( $f['assignee'] ) ) {
			$where[] = 'EXISTS (SELECT 1 FROM ' . $this->t( 'tarefa_responsaveis' ) . ' r WHERE r.tarefa_id = t.id AND r.user_id = %d)';
			$args[]  = (int) $f['assignee'];
		}
		if ( ! empty( $f['q'] ) ) {
			$like    = '%' . $this->db()->esc_like( (string) $f['q'] ) . '%';
			$where[] = '(t.title LIKE %s OR t.code LIKE %s)';
			$args[]  = $like;
			$args[]  = $like;
		}
		if ( empty( $f['include_archived'] ) ) {
			$where[] = 't.is_archived = 0';
		}

		$rows = $this->rows(
			'SELECT t.* FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . implode( ' AND ', $where ) . ' ORDER BY t.position ASC, t.id DESC LIMIT 1000',
			$args
		);
		return $this->hydrate( $rows, false );
	}

	public function get( int $id, ?array $scope ): ?array {
		if ( array() === $scope ) {
			return null;
		}
		[ $where, $args ] = $this->scope_where( $scope );
		$where[]          = 't.id = %d';
		$args[]           = $id;
		$row              = $this->row( 'SELECT t.* FROM ' . $this->t( 'tarefas' ) . ' t WHERE ' . implode( ' AND ', $where ), $args );
		if ( ! $row ) {
			return null;
		}
		$task = $this->hydrate( array( $row ), true )[0];

		$task['subtasks'] = array_map(
			static fn( $s ) => array( 'id' => (int) $s['id'], 'title' => $s['title'], 'done' => (bool) $s['is_completed'] ),
			$this->rows( 'SELECT id, title, is_completed FROM ' . $this->t( 'subtarefas' ) . ' WHERE tarefa_id = %d ORDER BY position ASC, id ASC', array( $id ) )
		);
		$task['comments']   = $this->comments( $id );
		$task['blocked_by'] = $this->dependency_list( $id, 'blocked_by', $scope );
		$task['blocks']     = $this->dependency_list( $id, 'blocks', $scope );
		return $task;
	}

	/** Cláusulas de visibilidade (perfil Cliente nunca vê tarefa interna). */
	private function scope_where( ?array $scope ): array {
		if ( null === $scope ) {
			return array( array( '1=1' ), array() );
		}
		return array(
			array( 't.is_client_visible = 1', 't.cliente_id IN (' . $this->in_ints( $scope ) . ')' ),
			$scope,
		);
	}

	/** Adiciona responsáveis, tags, contadores e cliente/pasta; formata saída. */
	private function hydrate( array $rows, bool $detail ): array {
		if ( ! $rows ) {
			return array();
		}
		$ids = array_map( 'intval', array_column( $rows, 'id' ) );
		$in  = $this->in_ints( $ids );

		$assignees = array();
		foreach ( $this->rows( 'SELECT tarefa_id, user_id FROM ' . $this->t( 'tarefa_responsaveis' ) . " WHERE tarefa_id IN ($in)", $ids ) as $r ) {
			$assignees[ (int) $r['tarefa_id'] ][] = (int) $r['user_id'];
		}
		$tags = array();
		foreach ( $this->rows( 'SELECT tt.tarefa_id, g.name FROM ' . $this->t( 'tarefa_tags' ) . ' tt JOIN ' . $this->t( 'tags' ) . " g ON g.id = tt.tag_id WHERE tt.tarefa_id IN ($in)", $ids ) as $r ) {
			$tags[ (int) $r['tarefa_id'] ][] = $r['name'];
		}
		$subs = array();
		foreach ( $this->rows( 'SELECT tarefa_id, COUNT(*) AS total, SUM(is_completed) AS done FROM ' . $this->t( 'subtarefas' ) . " WHERE tarefa_id IN ($in) GROUP BY tarefa_id", $ids ) as $r ) {
			$subs[ (int) $r['tarefa_id'] ] = array( (int) $r['done'], (int) $r['total'] );
		}
		$comments = $this->counts( 'comentarios', $ids );
		$files    = $this->counts( 'anexos', $ids );
		$blocked  = array();
		foreach ( $this->rows(
			'SELECT d.blocked_task_id AS id, COUNT(*) AS n FROM ' . $this->t( 'dependencias' ) . ' d JOIN ' . $this->t( 'tarefas' ) . " b ON b.id = d.blocker_task_id AND b.status <> 'done' WHERE d.blocked_task_id IN ($in) GROUP BY d.blocked_task_id",
			$ids
		) as $r ) {
			$blocked[ (int) $r['id'] ] = (int) $r['n'];
		}
		$logged = array();
		foreach ( $this->rows( 'SELECT tarefa_id, SUM(duration_seconds) AS s FROM ' . $this->t( 'time_logs' ) . " WHERE tarefa_id IN ($in) GROUP BY tarefa_id", $ids ) as $r ) {
			$logged[ (int) $r['tarefa_id'] ] = (int) $r['s'];
		}

		$pastas = $this->context( array_unique( array_map( 'intval', array_column( $rows, 'pasta_id' ) ) ) );

		return array_map(
			function ( array $r ) use ( $assignees, $tags, $subs, $comments, $files, $blocked, $logged, $pastas, $detail ): array {
				$id  = (int) $r['id'];
				$ctx = $pastas[ (int) $r['pasta_id'] ] ?? array();
				$out = array(
					'id'               => $id,
					'code'             => $r['code'],
					'title'            => $r['title'],
					'item_type'        => $r['item_type'],
					'status'           => $r['status'],
					'priority'         => $r['priority'],
					'start_date'       => $r['start_date'],
					'due_date'         => $r['due_date'],
					'estimated_minutes' => (int) $r['estimated_minutes'],
					'timebox_start'    => $r['timebox_start'] ? substr( $r['timebox_start'], 0, 5 ) : null,
					'timebox_end'      => $r['timebox_end'] ? substr( $r['timebox_end'], 0, 5 ) : null,
					'logged_seconds'   => $logged[ $id ] ?? 0,
					'progress'         => (int) $r['progress_percent'],
					'is_client_visible' => (bool) $r['is_client_visible'],
					'is_archived'      => (bool) $r['is_archived'],
					'pasta_id'         => (int) $r['pasta_id'],
					'fase_id'          => $r['fase_id'] ? (int) $r['fase_id'] : null,
					'cliente_id'       => (int) $r['cliente_id'],
					'pasta_name'       => $ctx['pasta'] ?? '',
					'cliente_name'     => $ctx['cliente'] ?? '',
					'cliente_color'    => $ctx['color'] ?? '#4648d4',
					'assignees'        => $assignees[ $id ] ?? array(),
					'tags'             => $tags[ $id ] ?? array(),
					'subtask_done'     => $subs[ $id ][0] ?? 0,
					'subtask_total'    => $subs[ $id ][1] ?? 0,
					'comment_count'    => $comments[ $id ] ?? 0,
					'attachment_count' => $files[ $id ] ?? 0,
					'blocked_count'    => $blocked[ $id ] ?? 0,
				);
				if ( $detail ) {
					// Rich-text já passou por wp_kses_post na gravação; reaplicamos na saída (defesa em profundidade).
					$out['description'] = wp_kses_post( (string) $r['description'] );
					$out['guidelines']  = wp_kses_post( (string) $r['guidelines'] );
				}
				return $out;
			},
			$rows
		);
	}

	private function counts( string $table, array $ids ): array {
		$out = array();
		foreach ( $this->rows( 'SELECT tarefa_id, COUNT(*) AS n FROM ' . $this->t( $table ) . ' WHERE tarefa_id IN (' . $this->in_ints( $ids ) . ') GROUP BY tarefa_id', $ids ) as $r ) {
			$out[ (int) $r['tarefa_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	private function context( array $pasta_ids ): array {
		if ( ! $pasta_ids ) {
			return array();
		}
		$out = array();
		foreach ( $this->rows(
			'SELECT p.id, p.name AS pasta, c.name AS cliente, c.color_hex AS color FROM ' . $this->t( 'pastas' ) . ' p JOIN ' . $this->t( 'clientes' ) . ' c ON c.id = p.cliente_id WHERE p.id IN (' . $this->in_ints( $pasta_ids ) . ')',
			array_values( $pasta_ids )
		) as $r ) {
			$out[ (int) $r['id'] ] = $r;
		}
		return $out;
	}

	/* ------------------------------ Escrita ------------------------------ */

	/**
	 * @param array $d  Dados já validados pelo controller.
	 * @return int|\WP_Error
	 */
	public function create( array $d, array $pasta, int $user_id ) {
		$db   = $this->db();
		$code = '';
		$ok   = false;

		// Código sequencial por prefixo do cliente; a chave UNIQUE garante que corrida => retry.
		for ( $i = 0; $i < 5 && ! $ok; $i++ ) {
			$prefix = '#' . strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $pasta['cliente_code'] ) ?: 'CT' ) . '-';
			$max    = (int) $this->var(
				'SELECT MAX(CAST(SUBSTRING_INDEX(code, %s, -1) AS UNSIGNED)) FROM ' . $this->t( 'tarefas' ) . ' WHERE code LIKE %s',
				array( '-', $db->esc_like( $prefix ) . '%' )
			);
			$code = $prefix . ( $max + 1 + $i );
			$ok   = false !== $db->insert(
				$this->t( 'tarefas' ),
				array(
					'workspace_id'      => (int) $pasta['workspace_id'],
					'cliente_id'        => (int) $pasta['cliente_id'],
					'pasta_id'          => (int) $pasta['id'],
					'code'              => $code,
					'title'             => $d['title'],
					'description'       => $d['description'] ?? null,
					'item_type'         => $d['item_type'] ?? 'task',
					'status'            => $d['status'] ?? 'todo',
					'priority'          => $d['priority'] ?? 'none',
					'start_date'        => $d['start_date'] ?? null,
					'due_date'          => $d['due_date'] ?? null,
					'estimated_minutes' => (int) ( $d['estimated_minutes'] ?? 0 ),
					'is_client_visible' => (int) ( $d['is_client_visible'] ?? 0 ),
					'guidelines'        => $d['guidelines'] ?? null,
					'fase_id'           => $d['fase_id'] ?? null,
					'timebox_start'     => $d['timebox_start'] ?? null,
					'timebox_end'       => $d['timebox_end'] ?? null,
					'position'          => (int) ( $d['position'] ?? 0 ),
					'is_archived'       => (int) ( $d['is_archived'] ?? 0 ),
					'created_by'        => $user_id,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%d' )
			);
		}
		if ( ! $ok ) {
			return new \WP_Error( 'ct_task_create', 'Não foi possível criar a tarefa.', array( 'status' => 500 ) );
		}
		$id = (int) $db->insert_id;
		if ( isset( $d['assignees'] ) ) {
			$this->set_assignees( $id, $d['assignees'] );
		}
		if ( isset( $d['tags'] ) ) {
			$this->set_tags( $id, (int) $pasta['workspace_id'], $d['tags'] );
		}
		return $id;
	}

	/** Colunas editáveis => formato. Qualquer outra chave do request é ignorada. */
	private const EDITABLE = array(
		'title' => '%s', 'description' => '%s', 'guidelines' => '%s', 'status' => '%s', 'priority' => '%s',
		'start_date' => '%s', 'due_date' => '%s', 'estimated_minutes' => '%d', 'is_client_visible' => '%d',
		'is_archived' => '%d', 'pasta_id' => '%d', 'position' => '%d', 'timebox_start' => '%s', 'timebox_end' => '%s', 'fase_id' => '%d',
	);

	/**
	 * Atualiza campos permitidos. Devolve o que mudou (para o audit log) ou WP_Error.
	 *
	 * @return array<string, array{from:mixed,to:mixed}>|\WP_Error
	 */
	public function update( int $id, array $d, ?array $new_pasta = null ) {
		$current = $this->row( 'SELECT * FROM ' . $this->t( 'tarefas' ) . ' WHERE id = %d', array( $id ) );
		if ( ! $current ) {
			return new \WP_Error( 'ct_not_found', 'Tarefa não encontrada.', array( 'status' => 404 ) );
		}

		$set = array();
		$fmt = array();
		$diff = array();
		foreach ( self::EDITABLE as $col => $format ) {
			if ( ! array_key_exists( $col, $d ) ) {
				continue;
			}
			$value = $d[ $col ];
			if ( (string) $current[ $col ] === (string) $value ) {
				continue;
			}
			$set[ $col ]  = $value;
			$fmt[]        = $format;
			$diff[ $col ] = array( 'from' => $current[ $col ], 'to' => $value );
		}
		if ( $new_pasta ) { // mover de pasta => acompanha cliente/workspace
			$set['cliente_id']   = (int) $new_pasta['cliente_id'];
			$set['workspace_id'] = (int) $new_pasta['workspace_id'];
			$fmt[]               = '%d';
			$fmt[]               = '%d';
		}
		if ( isset( $set['status'] ) ) {
			$set['completed_at'] = 'done' === $set['status'] ? $this->now() : null;
			$fmt[]               = '%s';
			if ( 'done' === $set['status'] ) {
				$set['progress_percent'] = 100;
				$fmt[]                   = '%d';
			}
		}
		if ( $set ) {
			$ok = $this->db()->update( $this->t( 'tarefas' ), $set, array( 'id' => $id ), $fmt, array( '%d' ) );
			if ( false === $ok ) {
				return new \WP_Error( 'ct_task_update', 'Falha ao atualizar a tarefa.', array( 'status' => 500 ) );
			}
		}
		if ( isset( $d['assignees'] ) ) {
			$before = $this->assignee_ids( $id );
			$this->set_assignees( $id, $d['assignees'] );
			if ( $before !== $this->assignee_ids( $id ) ) {
				$diff['assignees'] = array( 'from' => $before, 'to' => $this->assignee_ids( $id ) );
			}
		}
		if ( isset( $d['tags'] ) ) {
			$this->set_tags( $id, (int) $current['workspace_id'], $d['tags'] );
		}
		return $diff;
	}

	public function set_position( int $id, int $position ): void {
		$this->db()->update( $this->t( 'tarefas' ), array( 'position' => $position ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
	}

	public function delete( int $id ): void {
		$db = $this->db();
		foreach ( array( 'tarefa_responsaveis', 'subtarefas', 'tarefa_tags', 'comentarios' ) as $table ) {
			$db->delete( $this->t( $table ), array( 'tarefa_id' => $id ), array( '%d' ) );
		}
		$db->query( $db->prepare( 'DELETE FROM ' . $this->t( 'dependencias' ) . ' WHERE blocker_task_id = %d OR blocked_task_id = %d', $id, $id ) ); // phpcs:ignore WordPress.DB
		( new AttachmentRepository() )->purge_for_task( $id ); // arquivos do vault não ficam órfãos
		( new NotificationRepository() )->purge_for_task( $id );
		// time_logs: preservados de propósito (histórico de horas/timesheet).
		$db->delete( $this->t( 'tarefas' ), array( 'id' => $id ), array( '%d' ) );
	}

	public function exists( int $id ): bool {
		return (bool) $this->var( 'SELECT id FROM ' . $this->t( 'tarefas' ) . ' WHERE id = %d', array( $id ) );
	}

	/** Dados mínimos para auditoria/ACL. */
	public function basics( int $id ): ?array {
		return $this->row( 'SELECT id, workspace_id, cliente_id, pasta_id, fase_id, status, start_date, due_date FROM ' . $this->t( 'tarefas' ) . ' WHERE id = %d', array( $id ) );
	}

	/** @return int[] */
	public function assignee_ids( int $id ): array {
		$ids = array_map( 'intval', array_column( $this->rows( 'SELECT user_id FROM ' . $this->t( 'tarefa_responsaveis' ) . ' WHERE tarefa_id = %d', array( $id ) ), 'user_id' ) );
		sort( $ids );
		return $ids;
	}

	/** @param int[] $user_ids */
	public function set_assignees( int $id, array $user_ids ): void {
		$db       = $this->db();
		$user_ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) );
		$valid    = array_values( array_filter( $user_ids, static fn( $u ) => user_can( $u, 'ct_access' ) && ! user_can( $u, 'ct_client_portal' ) ) );
		$db->delete( $this->t( 'tarefa_responsaveis' ), array( 'tarefa_id' => $id ), array( '%d' ) );
		foreach ( $valid as $uid ) {
			$db->insert( $this->t( 'tarefa_responsaveis' ), array( 'tarefa_id' => $id, 'user_id' => $uid ), array( '%d', '%d' ) );
		}
	}

	/** @param string[] $names */
	public function set_tags( int $id, int $workspace_id, array $names ): void {
		$db = $this->db();
		$db->delete( $this->t( 'tarefa_tags' ), array( 'tarefa_id' => $id ), array( '%d' ) );
		foreach ( array_slice( array_unique( $names ), 0, 20 ) as $name ) {
			$name = ltrim( sanitize_text_field( $name ), '#' );
			if ( '' === $name ) {
				continue;
			}
			$name   = mb_substr( $name, 0, 60 );
			$tag_id = (int) $this->var( 'SELECT id FROM ' . $this->t( 'tags' ) . ' WHERE workspace_id = %d AND name = %s', array( $workspace_id, $name ) );
			if ( ! $tag_id ) {
				$db->insert( $this->t( 'tags' ), array( 'workspace_id' => $workspace_id, 'name' => $name ), array( '%d', '%s' ) );
				$tag_id = (int) $db->insert_id;
			}
			if ( $tag_id ) {
				$db->query( $db->prepare( 'INSERT IGNORE INTO ' . $this->t( 'tarefa_tags' ) . ' (tarefa_id, tag_id) VALUES (%d, %d)', $id, $tag_id ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/* --------------------------- Subtarefas ---------------------------- */

	public function add_subtask( int $task_id, string $title ): int {
		$pos = (int) $this->var( 'SELECT COALESCE(MAX(position), 0) + 1 FROM ' . $this->t( 'subtarefas' ) . ' WHERE tarefa_id = %d', array( $task_id ) );
		$this->db()->insert( $this->t( 'subtarefas' ), array( 'tarefa_id' => $task_id, 'title' => $title, 'position' => $pos ), array( '%d', '%s', '%d' ) );
		$this->recalc_progress( $task_id );
		return (int) $this->db()->insert_id;
	}

	public function find_subtask( int $id ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'subtarefas' ) . ' WHERE id = %d', array( $id ) );
	}

	public function update_subtask( int $id, array $d, int $user_id ): void {
		$sub = $this->find_subtask( $id );
		if ( ! $sub ) {
			return;
		}
		$set = array();
		$fmt = array();
		if ( isset( $d['title'] ) ) {
			$set['title'] = $d['title'];
			$fmt[]        = '%s';
		}
		if ( isset( $d['done'] ) ) {
			$set['is_completed'] = (int) (bool) $d['done'];
			$set['completed_by'] = $d['done'] ? $user_id : null;
			$set['completed_at'] = $d['done'] ? $this->now() : null;
			array_push( $fmt, '%d', '%d', '%s' );
		}
		if ( $set ) {
			$this->db()->update( $this->t( 'subtarefas' ), $set, array( 'id' => $id ), $fmt, array( '%d' ) );
			$this->recalc_progress( (int) $sub['tarefa_id'] );
		}
	}

	public function delete_subtask( int $id ): void {
		$sub = $this->find_subtask( $id );
		if ( $sub ) {
			$this->db()->delete( $this->t( 'subtarefas' ), array( 'id' => $id ), array( '%d' ) );
			$this->recalc_progress( (int) $sub['tarefa_id'] );
		}
	}

	/** Progresso % = subtarefas concluídas (tarefas "done" ficam em 100). */
	private function recalc_progress( int $task_id ): void {
		$r = $this->row( 'SELECT COUNT(*) AS total, COALESCE(SUM(is_completed),0) AS done FROM ' . $this->t( 'subtarefas' ) . ' WHERE tarefa_id = %d', array( $task_id ) );
		if ( ! $r || 0 === (int) $r['total'] ) {
			return;
		}
		$pct = (int) round( 100 * (int) $r['done'] / (int) $r['total'] );
		$this->db()->query( $this->db()->prepare( 'UPDATE ' . $this->t( 'tarefas' ) . " SET progress_percent = %d WHERE id = %d AND status <> 'done'", $pct, $task_id ) ); // phpcs:ignore WordPress.DB
	}

	/* --------------------------- Comentários --------------------------- */

	public function comments( int $task_id ): array {
		return array_map(
			static function ( $c ) {
				$u = get_userdata( (int) $c['user_id'] );
				return array(
					'id'      => (int) $c['id'],
					'user'    => $u ? $u->display_name : 'Usuário removido',
					'avatar'  => $u ? \ChronoTask\Core\Avatar::url( (int) $u->ID ) : '',
					'content' => $c['content'],
					'at'      => $c['created_at'],
				);
			},
			$this->rows( 'SELECT id, user_id, content, created_at FROM ' . $this->t( 'comentarios' ) . ' WHERE tarefa_id = %d ORDER BY id ASC', array( $task_id ) )
		);
	}

	/** Detecta @login e devolve ids de usuários existentes da equipe. */
	public function add_comment( int $task_id, int $user_id, string $content ): array {
		$mentions = array();
		if ( preg_match_all( '/@([A-Za-z0-9_.\-]{2,60})/', $content, $m ) ) {
			foreach ( array_unique( $m[1] ) as $login ) {
				$u = get_user_by( 'login', $login );
				if ( $u && user_can( $u, 'ct_access' ) && ! user_can( $u, 'ct_client_portal' ) ) {
					$mentions[] = (int) $u->ID;
				}
			}
		}
		$this->db()->insert(
			$this->t( 'comentarios' ),
			array( 'tarefa_id' => $task_id, 'user_id' => $user_id, 'content' => $content, 'mentions_json' => $mentions ? wp_json_encode( $mentions ) : null, 'created_at' => $this->now() ),
			array( '%d', '%d', '%s', '%s', '%s' )
		);
		return array( 'id' => (int) $this->db()->insert_id, 'mentions' => $mentions );
	}

	/* --------------------------- Dependências -------------------------- */

	/** Com $scope (perfil Cliente), só devolve tarefas visíveis ao cliente e dos clientes permitidos. */
	private function dependency_list( int $id, string $dir, ?array $scope = null ): array {
		[ $where, $args ] = $this->scope_where( $scope );
		[ $self_col, $other_col ] = 'blocked_by' === $dir ? array( 'blocked_task_id', 'blocker_task_id' ) : array( 'blocker_task_id', 'blocked_task_id' );
		return array_map(
			static fn( $r ) => array( 'id' => (int) $r['id'], 'code' => $r['code'], 'title' => $r['title'], 'status' => $r['status'] ),
			$this->rows(
				'SELECT t.id, t.code, t.title, t.status FROM ' . $this->t( 'dependencias' ) . ' d JOIN ' . $this->t( 'tarefas' ) . " t ON t.id = d.$other_col WHERE d.$self_col = %d AND " . implode( ' AND ', $where ),
				array_merge( array( $id ), $args )
			)
		);
	}

	/** Adiciona "blocker bloqueia blocked". Impede auto-referência e ciclos. */
	public function add_dependency( int $blocker, int $blocked, string $type = 'finish_to_start' ) {
		if ( ! in_array( $type, array( 'finish_to_start', 'start_to_start' ), true ) ) {
			$type = 'finish_to_start';
		}
		if ( $blocker === $blocked ) {
			return new \WP_Error( 'ct_dep_self', 'Uma tarefa não pode depender dela mesma.', array( 'status' => 422 ) );
		}
		if ( $this->reaches( $blocker, $blocked ) ) {
			return new \WP_Error( 'ct_dep_cycle', 'Essa dependência criaria um ciclo.', array( 'status' => 422 ) );
		}
		$db = $this->db();
		$db->query( $db->prepare( 'INSERT IGNORE INTO ' . $this->t( 'dependencias' ) . ' (blocker_task_id, blocked_task_id, dependency_type) VALUES (%d, %d, %s)', $blocker, $blocked, $type ) ); // phpcs:ignore WordPress.DB
		return true;
	}

	public function remove_dependency( int $blocker, int $blocked ): void {
		$this->db()->delete( $this->t( 'dependencias' ), array( 'blocker_task_id' => $blocker, 'blocked_task_id' => $blocked ), array( '%d', '%d' ) );
	}

	/** true se, a partir de $start, subindo pelos bloqueadores, chegamos em $target. */
	private function reaches( int $start, int $target ): bool {
		$seen  = array();
		$queue = array( $start );
		while ( $queue ) {
			$cur = array_shift( $queue );
			if ( $cur === $target ) {
				return true;
			}
			if ( isset( $seen[ $cur ] ) ) {
				continue;
			}
			$seen[ $cur ] = true;
			foreach ( $this->rows( 'SELECT blocker_task_id FROM ' . $this->t( 'dependencias' ) . ' WHERE blocked_task_id = %d', array( $cur ) ) as $r ) {
				$queue[] = (int) $r['blocker_task_id'];
			}
		}
		return false;
	}

	/* --------------- Agendamento: cascata e grafo (Gantt) --------------- */

	/**
	 * Arestas entre as tarefas informadas (ambas as pontas dentro do conjunto).
	 *
	 * @param int[] $ids
	 * @return array<int, array{blocker:int, blocked:int, type:string}>
	 */
	public function edges_among( array $ids ): array {
		if ( ! $ids ) {
			return array();
		}
		$in = $this->in_ints( $ids );
		return array_map(
			static fn( $r ) => array( 'blocker' => (int) $r['blocker_task_id'], 'blocked' => (int) $r['blocked_task_id'], 'type' => $r['dependency_type'] ),
			$this->rows( 'SELECT blocker_task_id, blocked_task_id, dependency_type FROM ' . $this->t( 'dependencias' ) . " WHERE blocker_task_id IN ($in) AND blocked_task_id IN ($in)", array_merge( $ids, $ids ) )
		);
	}

	/** Subgrafo a jusante (todas as dependentes, diretas e indiretas) de $id. */
	private function downstream( int $id ): array {
		$seen     = array( $id => true );
		$frontier = array( $id );
		$edges    = array();
		while ( $frontier && count( $seen ) < 2000 ) {
			$next = array();
			foreach ( $this->rows( 'SELECT blocker_task_id, blocked_task_id, dependency_type FROM ' . $this->t( 'dependencias' ) . ' WHERE blocker_task_id IN (' . $this->in_ints( $frontier ) . ')', $frontier ) as $r ) {
				$edges[] = array( 'blocker' => (int) $r['blocker_task_id'], 'blocked' => (int) $r['blocked_task_id'], 'type' => $r['dependency_type'] );
				if ( ! isset( $seen[ (int) $r['blocked_task_id'] ] ) ) {
					$seen[ (int) $r['blocked_task_id'] ] = true;
					$next[]                              = (int) $r['blocked_task_id'];
				}
			}
			$frontier = $next;
		}
		$ids   = array_keys( $seen );
		$tasks = array();
		foreach ( $this->rows( 'SELECT id, code, title, status, start_date, due_date FROM ' . $this->t( 'tarefas' ) . ' WHERE id IN (' . $this->in_ints( $ids ) . ')', $ids ) as $r ) {
			$tasks[ (int) $r['id'] ] = array(
				'code' => $r['code'], 'title' => $r['title'], 'status' => $r['status'],
				'start' => $r['start_date'] ? substr( $r['start_date'], 0, 10 ) : null, 'due' => $r['due_date'] ? substr( $r['due_date'], 0, 10 ) : null,
				'start_raw' => $r['start_date'], 'due_raw' => $r['due_date'],
			);
		}
		return array( $tasks, $edges );
	}

	/**
	 * Reagendamento automático: depois que as datas de $id mudaram, empurra as dependentes (duração preservada).
	 *
	 * @return array<int, array{id:int,code:string,title:string,start:?string,due:?string}> tarefas que foram movidas
	 */
	public function cascade( int $id ): array {
		[ $tasks, $edges ] = $this->downstream( $id );
		$plan              = Scheduler::cascade_plan( $tasks, $edges, $id );
		$moved             = array();
		foreach ( $plan as $tid => $new ) {
			$orig = $tasks[ $tid ];
			$time = static fn( ?string $raw ): string => ( $raw && strlen( $raw ) >= 19 ) ? substr( $raw, 10 ) : ' 00:00:00';
			$set  = array( 'due_date' => $new['due'] . $time( $orig['due_raw'] ) );
			if ( $orig['start'] ) { // só mexe no início se a tarefa já tinha um
				$set['start_date'] = $new['start'] . $time( $orig['start_raw'] );
			}
			$this->db()->update( $this->t( 'tarefas' ), $set, array( 'id' => $tid ), array_fill( 0, count( $set ), '%s' ), array( '%d' ) );
			$moved[] = array( 'id' => $tid, 'code' => $orig['code'], 'title' => $orig['title'], 'start' => $orig['start'] ? $new['start'] : null, 'due' => $new['due'], 'from_due' => $orig['due'] );
		}
		return $moved;
	}
}
