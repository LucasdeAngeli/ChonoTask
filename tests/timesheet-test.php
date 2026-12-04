<?php
/** Lógica do Timesheet: fuso, limites do dia, ajuste de célula (aumenta/diminui/zera) e CSV seguro. */
namespace { 
	define( 'ABSPATH', __DIR__ . '/' ); define( 'ARRAY_A', 'ARRAY_A' ); define( 'DAY_IN_SECONDS', 86400 );
	function wp_timezone() { return new DateTimeZone( 'America/Sao_Paulo' ); } // UTC-3
	function wp_salt( $s = '' ) { return 's'; }
	function get_user_meta( $u, $k, $single ) { return '120.5'; }
	class wpdb {
		public $prefix = 'wp_'; public $sessions = array(); public $ops = array(); public $insert_id = 0;
		function prepare( $q, ...$a ) { return array( $q, $a ); }
		function get_results( $p, $o = null ) { return $this->sessions; }
		function insert( $t, $d, $f = null ) { $this->ops[] = array( 'insert', $d ); $this->insert_id++; return 1; }
		function update( $t, $d, $w, $f = null, $wf = null ) { $this->ops[] = array( 'update', $w['id'], $d ); return 1; }
		function delete( $t, $w, $f = null ) { $this->ops[] = array( 'delete', $w['id'] ); return 1; }
	}
	$GLOBALS['wpdb'] = new wpdb();
	foreach ( array( 'Core/Helper', 'Database/Schema', 'Database/BaseRepository', 'Database/TimeLogRepository' ) as $f ) { require __DIR__ . "/../chronotask/includes/$f.php"; }
	$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };

	use ChronoTask\Database\TimeLogRepository as R;

	// --- Fuso ---
	[ $from, $to ] = R::day_bounds_utc( '2026-11-30' );
	$check( 'dia local 30/11 em UTC-3 começa às 03:00 UTC', '2026-11-30 03:00:00' === $from && '2026-12-01 03:00:00' === $to );
	$check( 'meio-dia local vira 15:00 UTC', '2026-11-30 15:00:00' === R::local_noon_utc( '2026-11-30' ) );

	// --- set_day_total ---
	$repo = new R(); $db = $GLOBALS['wpdb'];
	$s = fn( $id, $start, $dur ) => array( 'id' => $id, 'started_at' => $start, 'duration_seconds' => $dur );
	$db->sessions = array( $s( 3, '2026-11-30 17:00:00', 1800 ), $s( 2, '2026-11-30 14:00:00', 3600 ), $s( 1, '2026-11-30 10:00:00', 3600 ) ); // total 2h30 (mais recente primeiro)

	$db->ops = array(); $before = $repo->set_day_total( 1, 9, 5, '2026-11-30', 240, true ); // 2h30 -> 4h
	$check( 'aumentar: cria 1 apontamento manual com a diferença (1h30)', 9000 === $before && 1 === count( $db->ops ) && 'insert' === $db->ops[0][0] && 5400 === $db->ops[0][1]['duration_seconds'] );
	$check( 'apontamento manual cai ao meio-dia local (15:00 UTC)', '2026-11-30 15:00:00' === $db->ops[0][1]['started_at'] );

	$db->ops = array(); $repo->set_day_total( 1, 9, 5, '2026-11-30', 100, true ); // 2h30 -> 1h40: remove 50min da mais recente (30min apaga, 20min encurta a próxima)
	$check( 'diminuir: apaga a sessão mais recente inteira', array( 'delete', 3 ) === $db->ops[0] );
	$check( 'diminuir: encurta a seguinte em 20 min (3600s -> 2400s)', 'update' === $db->ops[1][0] && 2 === $db->ops[1][1] && 2400 === $db->ops[1][2]['duration_seconds'] );
	$check( 'diminuir: ended_at acompanha a nova duração', '2026-11-30 14:40:00' === $db->ops[1][2]['ended_at'] );

	$db->ops = array(); $repo->set_day_total( 1, 9, 5, '2026-11-30', 0, true );
	$check( 'zerar: apaga todas as sessões do dia', 3 === count( $db->ops ) && array( 'delete', 1 ) === $db->ops[2] );

	$db->ops = array(); $repo->set_day_total( 1, 9, 5, '2026-11-30', 150, true );
	$check( 'mesmo valor: nenhuma operação', 0 === count( $db->ops ) );

	$db->ops = array(); $repo->set_day_total( 1, 9, 5, '2026-11-30', 300, true );
	$check( 'taxa do usuário é gravada como snapshot no apontamento (120.50)', '120.50' === $db->ops[0][1]['hourly_rate'] );

	// --- CSV: injeção de fórmula e escape ---
	require __DIR__ . '/../chronotask/includes/Security/PermissionManager.php';
	require __DIR__ . '/../chronotask/includes/Api/RestController.php';
	class WP_REST_Response {} class WP_Error {} class WP_REST_Request {}
	require __DIR__ . '/../chronotask/includes/Database/AuditRepository.php';
	require __DIR__ . '/../chronotask/includes/Database/TaskRepository.php';
	require __DIR__ . '/../chronotask/includes/Database/WorkspaceRepository.php';
	require __DIR__ . '/../chronotask/includes/Api/TimeLogsController.php';
	$ctl = new ReflectionClass( ChronoTask\Api\TimeLogsController::class );
	$m = $ctl->getMethod( 'csv_cell' ); $m->setAccessible( true ); $o = $ctl->newInstanceWithoutConstructor();
	$check( 'CSV: "=SOMA(A1)" é neutralizado com apóstrofo', "'=SOMA(A1)" === $m->invoke( $o, '=SOMA(A1)' ) );
	$check( 'CSV: "@cmd" e "-1+1" também', "'@cmd" === $m->invoke( $o, '@cmd' ) && "'-1+1" === $m->invoke( $o, '-1+1' ) );
	$check( 'CSV: ponto e vírgula e aspas são escapados', '"a;b ""x"""' === $m->invoke( $o, 'a;b "x"' ) );
	$check( 'CSV: texto simples passa intacto', 'Reunião' === $m->invoke( $o, 'Reunião' ) );

	// --- semana começa na segunda (inclusive se a data for domingo) ---
	$w = $ctl->getMethod( 'week_start' ); $w->setAccessible( true );
	$check( 'semana de domingo 29/11/2026 começa na segunda 23/11', '2026-11-23' === $w->invoke( $o, '2026-11-29' )->format( 'Y-m-d' ) );
	$check( 'semana de quarta 25/11/2026 começa na segunda 23/11', '2026-11-23' === $w->invoke( $o, '2026-11-25' )->format( 'Y-m-d' ) );
	echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
}
