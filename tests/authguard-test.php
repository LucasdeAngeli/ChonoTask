<?php
/** Testa a máquina de estados do AuthGuard com um $wpdb falso em memória e relógio controlado. */
namespace ChronoTask\Security { function time(): int { return $GLOBALS['__now']; } }

namespace {
	define( 'ABSPATH', __DIR__ . '/' ); define( 'ARRAY_A', 'ARRAY_A' );
	$GLOBALS['__now'] = 1_800_000_000;
	function wp_salt( $s = '' ) { return 'salt'; }
	class WP_Error { public $code; function __construct( $c = '', $m = '' ) { $this->code = $c; } }
	class wpdb {
		public $prefix = 'wp_'; public $rows = array(); public $logs = array();
		function prepare( $q, ...$a ) { return array( $q, $a ); }
		function get_row( $p, $o = null ) { [ , $a ] = $p; foreach ( $this->rows as $r ) { if ( $r['identifier_hash'] === $a[0] && $r['ip_hash'] === $a[1] ) { return $r; } } return null; }
		function insert( $t, $d, $f = null ) { if ( str_contains( $t, 'login_attempts' ) ) { $this->rows[] = $d + array( 'locked_until' => null ); } else { $this->logs[] = $d; } return 1; }
		function update( $t, $d, $w, $f = null, $wf = null ) { foreach ( $this->rows as &$r ) { if ( $r['identifier_hash'] === $w['identifier_hash'] && $r['ip_hash'] === $w['ip_hash'] ) { $r = $d + $r; } } return 1; }
		function delete( $t, $w, $f = null ) { $this->rows = array_values( array_filter( $this->rows, fn( $r ) => ! ( $r['identifier_hash'] === $w['identifier_hash'] && $r['ip_hash'] === $w['ip_hash'] ) ) ); return 1; }
		function get_var( $p ) { [ , $a ] = $p; $max = null; foreach ( $this->rows as $r ) { if ( $r['locked_until'] && strtotime( $r['locked_until'] . ' UTC' ) > $GLOBALS['__now'] && ( $r['identifier_hash'] === $a[0] || $r['ip_hash'] === $a[1] ) ) { $max = max( $max, $r['locked_until'] ); } } return $max; }
	}
	$GLOBALS['wpdb'] = new wpdb();
	$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
	foreach ( array( 'Core/Helper', 'Database/Schema', 'Database/BaseRepository', 'Database/AuditRepository', 'Security/AuthGuard' ) as $f ) { require __DIR__ . "/../chronotask/includes/$f.php"; }
	function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ); }
	function wp_json_encode( $v ) { return json_encode( $v ); }

	$g = new ChronoTask\Security\AuthGuard(); $fail = 0;
	$check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
	$wait  = fn() => $g->seconds_locked( 'Maria' );
	$tick  = function ( int $s ) { $GLOBALS['__now'] += $s; };

	$g->record_failure( 'Maria' ); $g->record_failure( 'maria ' );
	$check( '2 falhas: ainda liberado', 0 === $wait() );
	$g->record_failure( 'MARIA' );
	$check( '3ª falha: bloqueio de ~10 min', $wait() > 590 && $wait() <= 600 );
	$check( 'authenticate devolve erro enquanto bloqueado', $g->block_if_locked( null, 'maria' ) instanceof WP_Error );
	$check( 'bloqueio vale p/ outro usuário no mesmo IP', $g->seconds_locked( 'outra-pessoa' ) > 0 );
	$tick( 601 );
	$check( 'após 10 min: liberado', 0 === $wait() );
	$g->record_failure( 'Maria' );
	$check( 'reincidência imediata: bloqueio rígido de ~60 min', $wait() > 3590 && $wait() <= 3600 );
	$tick( 3601 );
	$check( 'após 60 min: liberado', 0 === $wait() );
	$g->record_success( 'Maria' );
	$check( 'sucesso zera o contador', 0 === count( $GLOBALS['wpdb']->rows ) );
	$g->record_failure( 'Maria' );
	$check( 'após sucesso volta a contar do zero (1 falha não bloqueia)', 0 === $wait() );
	$check( 'bloqueios registrados no log de auditoria', 2 === count( $GLOBALS['wpdb']->logs ) );
	echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
}
