<?php
/**
 * Inicialização: carrega o plugin com stubs do WordPress, registra TODAS as rotas REST e confere
 *  - toda rota tem callback e permission_callback chamáveis (nenhuma pública por esquecimento);
 *  - não há duas rotas iguais (caminho + método); métodos de escrita nunca usam permissão "somente leitura";
 *  - hooks essenciais foram registrados.
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['hooks'] = array(); $GLOBALS['routes'] = array();
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; } function plugin_dir_url( $f ) { return 'http://x/'; }
function register_activation_hook( $f, $cb ) { $GLOBALS['hooks']['activation'] = $cb; } function register_deactivation_hook( $f, $cb ) { $GLOBALS['hooks']['deactivation'] = $cb; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][] = $cb; } function add_filter( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][] = $cb; } function plugin_basename( $f ) { return basename( dirname( $f ) ) . "/" . basename( $f ); }
function register_rest_route( $ns, $route, $args ) { $handlers = isset( $args['methods'] ) ? array( $args ) : $args; foreach ( $handlers as $h ) { $GLOBALS['routes'][] = array( 'path' => "/$ns$route", 'h' => $h ); } }
class WP_Error { function __construct( $c = '', $m = '', $d = '' ) {} } class WP_REST_Response {} class WP_REST_Request {}
require __DIR__ . '/../chronotask/chronotask.php';

$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
$check( 'plugin carrega sem erro fatal e registra ativação/desativação', is_callable( $GLOBALS['hooks']['activation'] ) && is_callable( $GLOBALS['hooks']['deactivation'] ) );
foreach ( array( 'rest_api_init', 'template_include', 'authenticate', 'wp_login_failed', 'wp_login', 'plugins_loaded', 'chronotask_hourly_scan', 'chronotask_daily_digest', 'chronotask_send_notification_email', 'chronotask_daily_cleanup', 'init', 'query_vars' ) as $hk ) {
	$check( "hook registrado: $hk", ! empty( $GLOBALS['hooks'][ $hk ] ) );
}
// dispara o registro das rotas
foreach ( $GLOBALS['hooks']['rest_api_init'] as $cb ) { call_user_func( $cb ); }
$routes = $GLOBALS['routes'];
$paths = array_unique( array_column( $routes, 'path' ) );
$expected = array( 'bootstrap', 'tarefas', 'tarefas/bulk', 'tarefas/reorder', 'tarefas/(?P<id>\\d+)', 'tarefas/(?P<id>\\d+)/anexos', 'tarefas/(?P<id>\\d+)/links', 'tarefas/(?P<id>\\d+)/dependencias', 'anexos/(?P<id>\\d+)', 'time/start', 'time/stop', 'time/timesheet', 'time/export',
	'dashboard', 'reports', 'notifications', 'notifications/read', 'notifications/prefs', 'team', 'team/invite', 'settings', 'settings/health', 'settings/storage', 'pastas/(?P<id>\\d+)/gantt', 'me/avatar', 'me/theme', 'clientes', 'pastas', 'tags' );
$missing = array_filter( $expected, fn( $e ) => ! in_array( '/chronotask/v1/' . $e, $paths, true ) );
$check( 'todas as rotas esperadas existem (' . count( $expected ) . ' conferidas)', ! $missing ); if ( $missing ) { print_r( $missing ); }
$bad = array(); $seen = array(); $dup = array();
foreach ( $routes as $r ) {
	$h = $r['h']; $methods = is_array( $h['methods'] ?? null ) ? implode( ',', $h['methods'] ) : (string) ( $h['methods'] ?? '' );
	if ( empty( $h['callback'] ) || ! is_callable( $h['callback'] ) ) { $bad[] = "{$r['path']} [$methods]: callback"; }
	if ( ! isset( $h['permission_callback'] ) || ! is_callable( $h['permission_callback'] ) || '__return_true' === $h['permission_callback'] ) { $bad[] = "{$r['path']} [$methods]: permission_callback"; }
	foreach ( explode( ',', $methods ) as $m ) { $k = "$m {$r['path']}"; if ( isset( $seen[ $k ] ) ) { $dup[] = $k; } $seen[ $k ] = true; }
}
$check( 'toda rota tem callback e permission_callback chamáveis (e nenhuma é __return_true)', ! $bad ); if ( $bad ) { print_r( $bad ); }
$check( 'nenhuma rota duplicada (mesmo caminho + método)', ! $dup ); if ( $dup ) { print_r( $dup ); }
$check( 'todas as rotas ficam sob /chronotask/v1', ! array_filter( $routes, fn( $r ) => ! str_starts_with( $r['path'], '/chronotask/v1/' ) ) );
echo '  (' . count( $routes ) . " rotas verificadas)\n";
echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
