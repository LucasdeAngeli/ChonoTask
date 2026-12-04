<?php
/** Endurecimento: IP do cliente atrás de proxy só com cabeçalho declarado (constante) e validado. Uso: php tests/hardening-test.php [proxy] */
define( 'ABSPATH', __DIR__ . '/' );
function wp_salt( $s = '' ) { return 'x'; }
require __DIR__ . '/../chronotask/includes/Core/Helper.php';
use ChronoTask\Core\Helper as H;
$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
if ( ( $argv[1] ?? '' ) === 'proxy' ) {
	define( 'CHRONOTASK_TRUSTED_PROXY_HEADER', 'HTTP_X_FORWARDED_FOR' );
	$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, 10.0.0.1';
	$check( 'com a constante, usa o 1º IP do cabeçalho confiável', '203.0.113.7' === H::client_ip() );
	$_SERVER['HTTP_X_FORWARDED_FOR'] = 'não-é-ip, 1.2.3.4';
	$check( 'cabeçalho com lixo é ignorado (volta ao REMOTE_ADDR)', '10.0.0.1' === H::client_ip() );
	$_SERVER['HTTP_X_FORWARDED_FOR'] = '2001:db8::1';
	$check( 'aceita IPv6', '2001:db8::1' === H::client_ip() );
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	$check( 'sem o cabeçalho, volta ao REMOTE_ADDR', '10.0.0.1' === H::client_ip() );
} else {
	$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.8';
	$check( 'SEM a constante, cabeçalhos de proxy NUNCA são confiados (anti-forja)', '10.0.0.1' === H::client_ip() );
	$check( 'ip_hash é estável e não revela o IP', H::ip_hash() === H::ip_hash() && ! str_contains( H::ip_hash(), '10.0.0.1' ) && 64 === strlen( H::ip_hash() ) );
	$out = (string) shell_exec( 'php ' . escapeshellarg( __FILE__ ) . ' proxy' ); echo $out;
	$fail += substr_count( $out, 'FAIL' );
}
echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
