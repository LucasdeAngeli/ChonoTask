<?php
namespace ChronoTask\Api;

use ChronoTask\Core\Avatar;
use ChronoTask\Core\Helper;
use ChronoTask\Database\AuditRepository;
use ChronoTask\Database\WorkspaceRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

class WorkspaceController extends RestController {

	public function register_routes(): void {
		register_rest_route( self::NS, '/bootstrap', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'bootstrap' ),
			'permission_callback' => $this->can( PermissionManager::CAP_ACCESS ),
		) );
		register_rest_route( self::NS, '/clientes', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'create_cliente' ),
			'permission_callback' => $this->can( PermissionManager::CAP_MANAGE_WS ),
		) );
		register_rest_route( self::NS, '/pastas', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'create_pasta' ),
			'permission_callback' => $this->can( PermissionManager::CAP_MANAGE_WS ),
		) );
		register_rest_route( self::NS, '/me/avatar', array(
			array( 'methods' => 'POST', 'callback' => array( $this, 'upload_avatar' ), 'permission_callback' => $this->can( PermissionManager::CAP_ACCESS ) ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'remove_avatar' ), 'permission_callback' => $this->can( PermissionManager::CAP_ACCESS ) ),
		) );
		register_rest_route( self::NS, '/me/theme', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'set_theme' ),
			'permission_callback' => $this->can( PermissionManager::CAP_ACCESS ),
		) );
	}

	public function bootstrap(): \WP_REST_Response|\WP_Error {
		$repo = new WorkspaceRepository();
		$ws   = $repo->default_workspace();
		if ( ! $ws ) {
			return $this->fail( 'ct_no_workspace', 'Nenhum workspace configurado.', 500 );
		}
		$is_client = PermissionManager::is_client();
		$scope     = $repo->client_scope( $this->user_id(), $is_client );

		return $this->ok( array(
			'workspace' => array(
				'id'                 => (int) $ws['id'],
				'name'               => $ws['name'],
				'daily_goal_minutes' => (int) $ws['daily_goal_minutes'],
			),
			'tree' => $repo->tree( (int) $ws['id'], $scope ),
			'tags' => $is_client ? array() : $repo->tags( (int) $ws['id'] ),
			'team' => $is_client ? array() : $repo->team(), // perfil Cliente nunca recebe dados da equipe
		) );
	}

	public function create_cliente( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'ws_write', 30 ) ) {
			return $err;
		}
		$b    = $this->body( $req );
		$name = trim( sanitize_text_field( (string) ( $b['name'] ?? '' ) ) );
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $b['code'] ?? '' ) ) ?? '' );
		if ( '' === $name || mb_strlen( $name ) > 150 ) {
			return $this->fail( 'ct_invalid', 'Nome do cliente inválido.', 422 );
		}
		if ( '' === $code ) { // deriva as iniciais: "Acqua Brasil" => "AB"
			foreach ( preg_split( '/\s+/', $name ) as $w ) {
				$code .= strtoupper( mb_substr( $w, 0, 1 ) );
			}
			$code = substr( preg_replace( '/[^A-Z0-9]/', '', $code ), 0, 4 ) ?: 'CT';
		}
		$code = substr( $code, 0, 8 );

		$repo = new WorkspaceRepository();
		$ws   = $repo->default_workspace();
		$id   = $repo->create_cliente( (int) $ws['id'], $name, $code, Helper::hex_color( $b['color'] ?? '' ) );
		( new AuditRepository() )->log( (int) $ws['id'], null, $this->user_id(), 'cliente_created', array( 'id' => $id, 'name' => $name ) );
		return $this->ok( array( 'id' => $id, 'code' => $code ), 201 );
	}

	public function create_pasta( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'ws_write', 30 ) ) {
			return $err;
		}
		$b    = $this->body( $req );
		$name = trim( sanitize_text_field( (string) ( $b['name'] ?? '' ) ) );
		$repo = new WorkspaceRepository();
		$cli  = $repo->find_cliente( (int) ( $b['cliente_id'] ?? 0 ) );
		if ( '' === $name || mb_strlen( $name ) > 150 || ! $cli ) {
			return $this->fail( 'ct_invalid', 'Dados da pasta inválidos.', 422 );
		}
		$id = $repo->create_pasta( (int) $cli['id'], $name, Helper::hex_color( $b['color'] ?? '', $cli['color_hex'] ) );
		( new AuditRepository() )->log( (int) $cli['workspace_id'], null, $this->user_id(), 'pasta_created', array( 'id' => $id, 'name' => $name ) );
		return $this->ok( array( 'id' => $id ), 201 );
	}

	public function upload_avatar( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( $err = $this->throttle( 'avatar', 10 ) ) {
			return $err;
		}
		$files = $req->get_file_params();
		$res   = Avatar::save_upload( $this->user_id(), (array) ( $files['avatar'] ?? array() ) );
		return is_wp_error( $res ) ? $res : $this->ok( array( 'avatar' => Avatar::url( $this->user_id() ) ) );
	}

	public function remove_avatar(): \WP_REST_Response {
		Avatar::remove( $this->user_id() );
		return $this->ok( array( 'avatar' => Avatar::url( $this->user_id() ) ) );
	}

	public function set_theme( \WP_REST_Request $req ): \WP_REST_Response {
		$theme = 'dark' === ( $this->body( $req )['theme'] ?? '' ) ? 'dark' : 'light';
		update_user_meta( $this->user_id(), 'chronotask_theme', $theme );
		return $this->ok( array( 'theme' => $theme ) );
	}
}
