<?php
namespace ChronoTask\Api;

use ChronoTask\Core\ReportBuilder;
use ChronoTask\Database\BaseRepository;
use ChronoTask\Database\ReportsRepository;
use ChronoTask\Database\TimeLogRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/** Relatórios consolidados (Gestor/Administrador). Valores em R$ só com ct_view_rates. */
class ReportsController extends RestController {

	public function register_routes(): void {
		register_rest_route( self::NS, '/reports', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'index' ),
			'permission_callback' => $this->can( PermissionManager::CAP_VIEW_ALL ),
		) );
	}

	public function index( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$tz    = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $tz );
		$to    = BaseRepository::sanitize_datetime( (string) $req->get_param( 'to' ) );
		$from  = BaseRepository::sanitize_datetime( (string) $req->get_param( 'from' ) );
		$to    = $to ? substr( $to, 0, 10 ) : $today->format( 'Y-m-d' );
		$from  = $from ? substr( $from, 0, 10 ) : $today->modify( '-29 day' )->format( 'Y-m-d' );
		if ( $from > $to ) {
			return $this->fail( 'ct_invalid_range', 'A data inicial deve ser anterior à final.', 422 );
		}
		$span = ( new \DateTimeImmutable( $from, $tz ) )->diff( new \DateTimeImmutable( $to, $tz ) )->days + 1;
		if ( $span > 366 ) {
			return $this->fail( 'ct_invalid_range', 'O período máximo é de 1 ano.', 422 );
		}
		$cliente = absint( $req->get_param( 'cliente_id' ) );

		$days = array();
		for ( $i = 0; $i < $span; $i++ ) {
			$days[] = ( new \DateTimeImmutable( $from, $tz ) )->modify( "+$i day" )->format( 'Y-m-d' );
		}
		[ $from_utc ] = TimeLogRepository::day_bounds_utc( $from );
		[ , $to_utc ] = TimeLogRepository::day_bounds_utc( $to );

		$repo = new ReportsRepository();
		$done = $repo->done_tasks( $from_utc, $to_utc, $cliente );
		$report = ReportBuilder::build( array(
			'days'         => $days,
			'tz'           => $tz,
			'with_money'   => PermissionManager::can( PermissionManager::CAP_VIEW_RATES ),
			'done'         => $done,
			'assignees'    => $repo->assignees_of( array_map( static fn( $t ) => (int) $t['id'], $done ) ),
			'time'         => $repo->time_rows( $from_utc, $to_utc, $cliente ),
			'clientes'     => $repo->clientes_map(),
			'users'        => array(),
			'budgets'      => $repo->budgets( $cliente ),
			'overdue_open' => $repo->overdue_open( $today->format( 'Y-m-d' ), $cliente ),
			'db_offset'    => $repo->db_offset(),
		) );
		foreach ( $report['by_user'] as &$u ) { // nomes só na borda (o builder não conhece o WP)
			$wp = get_userdata( (int) $u['id'] );
			$u['name'] = $wp ? $wp->display_name : 'Usuário removido';
		}
		unset( $u );
		return $this->ok( array( 'period' => array( 'from' => $from, 'to' => $to, 'days' => $span ) ) + $report );
	}
}
