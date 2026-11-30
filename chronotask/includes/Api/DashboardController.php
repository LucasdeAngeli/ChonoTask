<?php
namespace ChronoTask\Api;

use ChronoTask\Database\DashboardRepository;
use ChronoTask\Database\TimeLogRepository;
use ChronoTask\Database\WorkspaceRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

class DashboardController extends RestController {

	public const OPT_TASK_GOAL = 'chronotask_daily_task_goal';

	public function register_routes(): void {
		register_rest_route( self::NS, '/dashboard', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'index' ),
			'permission_callback' => $this->can( PermissionManager::CAP_MANAGE_TASKS ),
		) );
	}

	public function index( \WP_REST_Request $req ): \WP_REST_Response {
		$uid   = $this->user_id();
		$repo  = new DashboardRepository();
		$tz    = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $tz );
		$t     = $today->format( 'Y-m-d' );
		$y     = $today->modify( '-1 day' )->format( 'Y-m-d' );

		$month = (string) $req->get_param( 'month' );
		if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
			$month = $today->format( 'Y-m' );
		}

		[ $t0, $t1 ] = TimeLogRepository::day_bounds_utc( $t );
		[ $y0 ]      = TimeLogRepository::day_bounds_utc( $y );
		$ws          = ( new WorkspaceRepository() )->default_workspace();

		return $this->ok( array(
			'today'       => $t,
			'week_number' => (int) $today->format( 'W' ),
			'kpis'        => array(
				'done_today'     => $repo->done_between( $uid, $t0, $t1 ),
				'done_yesterday' => $repo->done_between( $uid, $y0, $t0 ),
				'task_goal'      => (int) get_option( self::OPT_TASK_GOAL, 5 ),
				'logged_seconds' => $repo->logged_seconds_between( $uid, $t0, $t1 ),
				'goal_minutes'   => (int) ( $ws['daily_goal_minutes'] ?? 480 ),
				'overdue'        => $repo->overdue( $uid, $t ),
				'due_soon'       => $repo->due_between( $uid, $t, $today->modify( '+2 day' )->format( 'Y-m-d' ) ), // hoje + 48h
			),
			'distribution' => $repo->distribution( $uid ),
			'agenda'       => $repo->agenda( $uid, $t ),
			'projects'     => $repo->projects( $uid, $t ),
			'calendar'     => array( 'month' => $month, 'days' => $repo->calendar( $uid, $month ) ),
		) );
	}
}
