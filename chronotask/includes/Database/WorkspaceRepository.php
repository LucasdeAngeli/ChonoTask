<?php
namespace ChronoTask\Database;

use ChronoTask\Core\Helper;

defined( 'ABSPATH' ) || exit;

class WorkspaceRepository extends BaseRepository {

	public const META_CLIENT_IDS = 'chronotask_client_ids'; // usuários do perfil Cliente => clientes que podem ver

	public function default_workspace(): ?array {
		return $this->row( 'SELECT id, name, slug, daily_goal_minutes, weekly_goal_minutes FROM ' . $this->t( 'workspaces' ) . ' ORDER BY id ASC LIMIT 1' );
	}

	/** @return int[]|null null = sem restrição; array = somente esses clientes (perfil Cliente) */
	public function client_scope( int $user_id, bool $is_client ): ?array {
		if ( ! $is_client ) {
			return null;
		}
		$ids = get_user_meta( $user_id, self::META_CLIENT_IDS, true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
	}

	/** Árvore Cliente → Pastas com contagem de tarefas abertas. */
	public function tree( int $workspace_id, ?array $client_scope ): array {
		if ( array() === $client_scope ) {
			return array();
		}
		$args = array( $workspace_id );
		$sql  = 'SELECT id, name, code, color_hex FROM ' . $this->t( 'clientes' ) . " WHERE workspace_id = %d AND status = 'active'";
		if ( null !== $client_scope ) {
			$sql   .= ' AND id IN (' . $this->in_ints( $client_scope ) . ')';
			$args = array_merge( $args, $client_scope );
		}
		$clientes = $this->rows( $sql . ' ORDER BY name ASC', $args );
		if ( ! $clientes ) {
			return array();
		}
		$ids   = array_map( 'intval', array_column( $clientes, 'id' ) );
		$extra = null !== $client_scope ? ' AND p.is_client_visible = 1' : '';
		$pastas = $this->rows(
			'SELECT p.id, p.cliente_id, p.name, p.icon, p.color_hex, p.campaign_status, p.is_favorite,
				(SELECT COUNT(*) FROM ' . $this->t( 'tarefas' ) . " t WHERE t.pasta_id = p.id AND t.status <> 'done' AND t.is_archived = 0) AS open_count
			 FROM " . $this->t( 'pastas' ) . ' p WHERE p.cliente_id IN (' . $this->in_ints( $ids ) . ")$extra ORDER BY p.position ASC, p.name ASC",
			$ids
		);
		$fases = array();
		if ( $pastas ) {
			$pids = array_map( 'intval', array_column( $pastas, 'id' ) );
			foreach ( $this->rows( 'SELECT id, pasta_id, name FROM ' . $this->t( 'fases' ) . ' WHERE pasta_id IN (' . $this->in_ints( $pids ) . ') ORDER BY position ASC, id ASC', $pids ) as $f ) {
				$fases[ (int) $f['pasta_id'] ][] = array( 'id' => (int) $f['id'], 'name' => $f['name'] );
			}
		}
		$by_client = array();
		foreach ( $pastas as $p ) {
			$by_client[ (int) $p['cliente_id'] ][] = array(
				'fases'      => $fases[ (int) $p['id'] ] ?? array(),
				'id'         => (int) $p['id'],
				'name'       => $p['name'],
				'icon'       => $p['icon'],
				'color'      => $p['color_hex'],
				'status'     => $p['campaign_status'],
				'favorite'   => (bool) $p['is_favorite'],
				'open_count' => (int) $p['open_count'],
			);
		}
		return array_map(
			static fn( $c ) => array(
				'id'     => (int) $c['id'],
				'name'   => $c['name'],
				'code'   => $c['code'],
				'color'  => $c['color_hex'],
				'pastas' => $by_client[ (int) $c['id'] ] ?? array(),
			),
			$clientes
		);
	}

	public function create_cliente( int $workspace_id, string $name, string $code, string $color ): int {
		$this->db()->insert(
			$this->t( 'clientes' ),
			array( 'workspace_id' => $workspace_id, 'name' => $name, 'code' => $code, 'color_hex' => $color ),
			array( '%d', '%s', '%s', '%s' )
		);
		return (int) $this->db()->insert_id;
	}

	public function find_cliente( int $id ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'clientes' ) . ' WHERE id = %d', array( $id ) );
	}

	public function create_pasta( int $cliente_id, string $name, string $color ): int {
		$this->db()->insert(
			$this->t( 'pastas' ),
			array( 'cliente_id' => $cliente_id, 'name' => $name, 'slug' => sanitize_title( $name ), 'color_hex' => $color ),
			array( '%d', '%s', '%s', '%s' )
		);
		return (int) $this->db()->insert_id;
	}

	/** Pasta + cliente (usado para derivar workspace_id/cliente_id das tarefas). */
	public function find_pasta( int $id ): ?array {
		return $this->row(
			'SELECT p.*, c.workspace_id, c.code AS cliente_code, c.name AS cliente_name, c.color_hex AS cliente_color
			 FROM ' . $this->t( 'pastas' ) . ' p JOIN ' . $this->t( 'clientes' ) . ' c ON c.id = p.cliente_id WHERE p.id = %d',
			array( $id )
		);
	}

	public function tags( int $workspace_id ): array {
		return array_map(
			static fn( $t ) => array( 'id' => (int) $t['id'], 'name' => $t['name'], 'color' => $t['color_hex'] ),
			$this->rows( 'SELECT id, name, color_hex FROM ' . $this->t( 'tags' ) . ' WHERE workspace_id = %d ORDER BY name ASC', array( $workspace_id ) )
		);
	}

	/** Usuários atribuíveis (nunca devolvido a perfil Cliente — LGPD). */
	public function team(): array {
		$out = array();
		foreach ( get_users( array( 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
			if ( user_can( $u->ID, 'ct_access' ) && ! user_can( $u->ID, 'ct_client_portal' ) ) {
				$out[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name, 'avatar' => \ChronoTask\Core\Avatar::url( (int) $u->ID ) );
			}
		}
		return $out;
	}

	/* ---------------------- Configurações (escrita) ---------------------- */

	public function update_workspace( int $id, array $d ): void {
		$this->db()->update( $this->t( 'workspaces' ), $d, array( 'id' => $id ), array_fill( 0, count( $d ), '%s' ), array( '%d' ) );
	}

	/** Todos os clientes (inclui arquivados) com pastas completas, para a tela de Configurações. */
	public function admin_tree( int $workspace_id ): array {
		$clientes = $this->rows( 'SELECT id, name, code, color_hex, status FROM ' . $this->t( 'clientes' ) . ' WHERE workspace_id = %d ORDER BY status ASC, name ASC', array( $workspace_id ) );
		$pastas   = $clientes ? $this->rows(
			'SELECT id, cliente_id, name, color_hex, campaign_status, budget_minutes, is_client_visible FROM ' . $this->t( 'pastas' ) . ' WHERE cliente_id IN (' . $this->in_ints( array_map( 'intval', array_column( $clientes, 'id' ) ) ) . ') ORDER BY position ASC, name ASC',
			array_map( 'intval', array_column( $clientes, 'id' ) )
		) : array();
		$by = array();
		foreach ( $pastas as $p ) {
			$by[ (int) $p['cliente_id'] ][] = array(
				'id' => (int) $p['id'], 'name' => $p['name'], 'color' => $p['color_hex'], 'campaign_status' => $p['campaign_status'],
				'budget_minutes' => (int) $p['budget_minutes'], 'is_client_visible' => (bool) $p['is_client_visible'],
			);
		}
		return array_map( static fn( $c ) => array( 'id' => (int) $c['id'], 'name' => $c['name'], 'code' => $c['code'], 'color' => $c['color_hex'], 'status' => $c['status'], 'pastas' => $by[ (int) $c['id'] ] ?? array() ), $clientes );
	}

	/** @param array<string,mixed> $d colunas já validadas */
	public function update_cliente( int $id, array $d ): void {
		$this->update_row( 'clientes', $id, $d, array( 'name' => '%s', 'code' => '%s', 'color_hex' => '%s', 'status' => '%s' ) );
	}

	public function update_pasta( int $id, array $d ): void {
		$this->update_row( 'pastas', $id, $d, array( 'name' => '%s', 'color_hex' => '%s', 'campaign_status' => '%s', 'budget_minutes' => '%d', 'is_client_visible' => '%d', 'is_favorite' => '%d' ) );
	}

	private function update_row( string $table, int $id, array $d, array $allowed ): void {
		$d = array_intersect_key( $d, $allowed );
		if ( $d ) {
			$this->db()->update( $this->t( $table ), $d, array( 'id' => $id ), array_map( static fn( $k ) => $allowed[ $k ], array_keys( $d ) ), array( '%d' ) );
		}
	}

	/* ------------------------------ Tags -------------------------------- */

	public function find_tag( int $id ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'tags' ) . ' WHERE id = %d', array( $id ) );
	}

	public function tag_by_name( int $workspace_id, string $name ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'tags' ) . ' WHERE workspace_id = %d AND name = %s', array( $workspace_id, $name ) );
	}

	public function create_tag( int $workspace_id, string $name, string $color ): int {
		$this->db()->insert( $this->t( 'tags' ), array( 'workspace_id' => $workspace_id, 'name' => $name, 'color_hex' => $color ), array( '%d', '%s', '%s' ) );
		return (int) $this->db()->insert_id;
	}

	public function update_tag( int $id, string $name, string $color ): void {
		$this->db()->update( $this->t( 'tags' ), array( 'name' => $name, 'color_hex' => $color ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) );
	}

	public function delete_tag( int $id ): void {
		$this->db()->delete( $this->t( 'tarefa_tags' ), array( 'tag_id' => $id ), array( '%d' ) );
		$this->db()->delete( $this->t( 'tags' ), array( 'id' => $id ), array( '%d' ) );
	}

	/** Tags com número de tarefas que as usam. */
	public function tags_with_usage( int $workspace_id ): array {
		return array_map(
			static fn( $t ) => array( 'id' => (int) $t['id'], 'name' => $t['name'], 'color' => $t['color_hex'], 'uses' => (int) $t['uses'] ),
			$this->rows(
				'SELECT g.id, g.name, g.color_hex, (SELECT COUNT(*) FROM ' . $this->t( 'tarefa_tags' ) . ' tt WHERE tt.tag_id = g.id) AS uses FROM ' . $this->t( 'tags' ) . ' g WHERE g.workspace_id = %d ORDER BY g.name ASC',
				array( $workspace_id )
			)
		);
	}

	/* ------------------------------ Fases (Gantt) ------------------------------ */

	public function find_fase( int $id ): ?array {
		return $this->row( 'SELECT * FROM ' . $this->t( 'fases' ) . ' WHERE id = %d', array( $id ) );
	}

	public function fases_of( int $pasta_id ): array {
		return array_map(
			static fn( $f ) => array( 'id' => (int) $f['id'], 'name' => $f['name'], 'position' => (int) $f['position'] ),
			$this->rows( 'SELECT id, name, position FROM ' . $this->t( 'fases' ) . ' WHERE pasta_id = %d ORDER BY position ASC, id ASC', array( $pasta_id ) )
		);
	}

	public function create_fase( int $pasta_id, string $name ): int {
		$pos = (int) $this->var( 'SELECT COALESCE(MAX(position), 0) + 1 FROM ' . $this->t( 'fases' ) . ' WHERE pasta_id = %d', array( $pasta_id ) );
		$this->db()->insert( $this->t( 'fases' ), array( 'pasta_id' => $pasta_id, 'name' => $name, 'position' => $pos ), array( '%d', '%s', '%d' ) );
		return (int) $this->db()->insert_id;
	}

	public function update_fase( int $id, string $name, ?int $position ): void {
		$d = array( 'name' => $name );
		$f = array( '%s' );
		if ( null !== $position ) {
			$d['position'] = $position;
			$f[]           = '%d';
		}
		$this->db()->update( $this->t( 'fases' ), $d, array( 'id' => $id ), $f, array( '%d' ) );
	}

	/** Remove a fase; as tarefas ficam "sem fase". */
	public function delete_fase( int $id ): void {
		$this->db()->update( $this->t( 'tarefas' ), array( 'fase_id' => null ), array( 'fase_id' => $id ), array( '%d' ), array( '%d' ) );
		$this->db()->delete( $this->t( 'fases' ), array( 'id' => $id ), array( '%d' ) );
	}
}
