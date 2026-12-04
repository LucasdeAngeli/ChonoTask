<?php
/** Avatares locais: iniciais, cor determinística e SVG seguro. */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../chronotask/includes/Core/Avatar.php';
use ChronoTask\Core\Avatar as A;
$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
$check( 'iniciais de duas palavras', 'AS' === A::initials( 'Ana Souza' ) );
$check( 'várias palavras: primeiro + último nome', 'ML' === A::initials( 'Maria da Conceição Lima' ) );
$check( 'nome único e acentos', 'É' === A::initials( 'éder' ) );
$check( 'símbolos/HTML são descartados', 'B' === A::initials( '<b>"x"</b>' ) || 'BX' === A::initials( '<b>"x"</b>' ) || preg_match( '/^[\p{L}\p{N}?]+$/u', A::initials( '<script>alert(1)</script>' ) ) === 1 );
$check( 'vazio => "?"', '?' === A::initials( '   ' ) && '?' === A::initials( '!!!' ) );
$check( 'cor determinística por usuário', A::color( 7 ) === A::color( 7 ) && A::color( 1 ) !== A::color( 2 ) );
$svg = A::initials_svg( 'Ana "<Souza>"', 3 );
$check( 'SVG não contém markup injetado', ! str_contains( $svg, '<Souza' ) && ! str_contains( $svg, 'script' ) && str_contains( $svg, '>AS<' ) );
$xml = simplexml_load_string( $svg );
$check( 'SVG é XML válido', false !== $xml );
$check( 'cor do SVG vem da paleta', preg_match( '/fill="(#[0-9a-f]{6})"/i', $svg, $m ) && $m[1] === A::color( 3 ) );
echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
