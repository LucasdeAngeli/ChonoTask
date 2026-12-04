<?php
namespace ChronoTask\Api;

use ChronoTask\Core\Notifier;
use ChronoTask\Database\NotificationRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/** Sino do header: lista, contagem, marcar como lidas e preferências (somente equipe; Cliente não tem notificações). */
class NotificationsController extends RestController {

	public function register_routes(): void {
		$perm = static function () {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'ct_unauthenticated', 'Autenticação necessária.', array( 'status' => 401 ) );
			}
			return PermissionManager::can_access_attachments() ?: new \WP_Error( 'ct_forbidden', 'Sem permissão.', array( 'status' => 403 ) );
		};
		register_rest_route( self::NS, '/notifications', array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/notifications/read', array( 'methods' => 'POST', 'callback' => array( $this, 'read' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/notifications/prefs', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_prefs' ), 'permission_callback' => $perm ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'set_prefs' ), 'permission_callback' => $perm ),
		) );
	}

	public function index( \WP_REST_Request $req ): \WP_REST_Response {
		$repo = new NotificationRepository();
		$uid  = $this->user_id();
		$out  = array( 'unread' => $repo->unread_count( $uid ) );
		if ( ! $req->get_param( 'count' ) ) { // polling leve: ?count=1 devolve só o contador
			$out['items'] = $repo->list( $uid, 30 );
		}
		return $this->ok( $out );
	}

	/** Body: { "ids": [1,2] } ou { "all": true }. Só afeta notificações do próprio usuário. */
	public function read( \WP_REST_Request $req ): \WP_REST_Response {
		$b    = $this->body( $req );
		$repo = new NotificationRepository();
		$repo->mark_read( $this->user_id(), ! empty( $b['all'] ) ? null : array_map( 'absint', (array) ( $b['ids'] ?? array() ) ) );
		return $this->ok( array( 'unread' => $repo->unread_count( $this->user_id() ) ) );
	}

	public function get_prefs(): \WP_REST_Response {
		return $this->ok( Notifier::prefs( $this->user_id() ) );
	}

	public function set_prefs( \WP_REST_Request $req ): \WP_REST_Response {
		return $this->ok( Notifier::save_prefs( $this->user_id(), $this->body( $req ) ) );
	}
}
