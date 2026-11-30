<?php
/**
 * Teste de integração do SecureStorage com stubs mínimos do WordPress.
 * Uso: php [-d open_basedir=...] tests/vault-test.php <cenario> <raiz-temporaria>
 * Cenários: default | constant | option | blocked-parent | foreign-dir | purge | stream-child (interno)
 */
$scenario = $argv[1] ?? 'default';
$root     = rtrim( $argv[2] ?? sys_get_temp_dir() . '/ct-test', '/' );

@mkdir( "$root/site/public_html/wp-content", 0777, true );
define( 'ABSPATH', "$root/site/public_html/" );
define( 'WP_CONTENT_DIR', "$root/site/public_html/wp-content" );

$GLOBALS['__opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__opts'][ $k ] = $v; return true; }
function apply_filters( $t, $v ) { return $v; }
function wp_salt( $s = '' ) { return 'test-salt'; }
function wp_basename( $p ) { return basename( $p ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function content_url( $p = '' ) { return 'http://localhost/wp-content/' . $p; }
function wp_remote_get( $u, $a = array() ) { return new WP_Error( 'x' ); } // sem rede: sondagem => unknown
function nocache_headers() {}
function status_header( $c ) {}
class WP_Error { public $code; function __construct( $c = '' ) { $this->code = $c; } function get_error_code() { return $this->code; } }

require __DIR__ . '/../chronotask/includes/Security/SecureStorage.php';
use ChronoTask\Security\SecureStorage as S;

$fail = 0;
function check( string $label, bool $cond ) { global $fail; echo ( $cond ? '  OK   ' : '  FAIL ' ) . $label . "\n"; if ( ! $cond ) { $fail++; } }

switch ( $scenario ) {
	case 'constant':
		define( 'CHRONOTASK_VAULT_PATH', "$root/custom-vault" );
		break;
	case 'option':
		update_option( S::OPT_CUSTOM_PATH, "$root/opt-vault/" );
		break;
	case 'blocked-parent':
		// Um ARQUIVO no lugar do diretório: mkdir falha até para root.
		file_put_contents( "$root/site/chronotask-vault", 'ocupado' );
		break;
	case 'foreign-dir':
		// Diretório de terceiros (com arquivos): NUNCA deve ser adotado como vault.
		mkdir( "$root/foreign", 0777, true ); file_put_contents( "$root/foreign/wp-config.php", '<?php // segredo' ); file_put_contents( "$root/foreign/.htaccess", 'Options -Indexes' );
		update_option( S::OPT_CUSTOM_PATH, "$root/foreign" );
		break;
	case 'purge':
		break;
	case 'stream-child':
		define( 'CHRONOTASK_VAULT_PATH', $argv[4] );
		$hash = $argv[3];
		$res  = S::stream( $hash, 'briefing final.pdf', 'application/pdf', true );
		exit( true === $res ? 0 : 1 );
}

$st = S::bootstrap();
echo "[$scenario] open_basedir=" . ( ini_get( 'open_basedir' ) ?: '(nenhum)' ) . "\n";
echo "  path={$st['path']} source={$st['source']} exposed=" . var_export( $st['web_exposed'], true ) . " probe={$st['web_probe']}\n";
foreach ( $st['attempts'] as $a ) { echo "    tentativa {$a['source']}: {$a['reason']}\n"; }

check( 'vault ok', $st['ok'] );
check( 'diretório existe', is_dir( $st['path'] ) );
check( '.htaccess Deny from all', str_contains( (string) @file_get_contents( $st['path'] . '/.htaccess' ), 'Deny from all' ) );
check( 'index.php silencioso', str_contains( (string) @file_get_contents( $st['path'] . '/index.php' ), 'Silence is golden' ) );
check( 'web.config presente', is_file( $st['path'] . '/web.config' ) );
check( 'sem arquivos-isca restantes', ! glob( $st['path'] . '/.write-test-*' ) );

$restricted = (bool) ini_get( 'open_basedir' );
$expect     = array( 'default' => 'default', 'constant' => 'constant', 'option' => 'option', 'blocked-parent' => 'fallback', 'purge' => 'default', 'foreign-dir' => 'default' );

if ( $restricted ) {
	check( 'open_basedir restrito => cai no fallback', 'fallback' === $st['source'] );
	check( 'fallback marcado como dentro da web root', $st['web_exposed'] );
	check( 'aviso de fallback emitido', (bool) $st['warnings'] );
	check( 'tentativa "default" registrada como bloqueada por open_basedir',
		(bool) array_filter( $st['attempts'], fn( $a ) => 'default' === $a['source'] && str_contains( $a['reason'], 'open_basedir' ) ) );
} else {
	check( "fonte esperada = {$expect[$scenario]}", $st['source'] === $expect[ $scenario ] );
	if ( 'default' === $scenario ) {
		check( 'padrão fica FORA da web root', ! $st['web_exposed'] && ! str_starts_with( $st['path'], ABSPATH ) );
	}
}

if ( 'foreign-dir' === $scenario ) {
	check( 'diretório de terceiros recusado por segurança (tentativa registrada)', (bool) array_filter( $st['attempts'], fn( $a ) => 'option' === $a['source'] && ! $a['ok'] && str_contains( $a['reason'], 'não criado pelo ChronoTask' ) ) );
	check( 'arquivos de terceiros intactos e nenhum guard criado lá', is_file( "$root/foreign/wp-config.php" ) && 'Options -Indexes' === file_get_contents( "$root/foreign/.htaccess" ) && ! is_file( "$root/foreign/.chronotask-vault" ) );
}
if ( 'purge' === $scenario ) {
	$tmp = "$root/site/public_html/up.pdf"; file_put_contents( $tmp, '%PDF-1.4 x' );
	$r = S::store( $tmp, 'a.pdf', 1 ); $shard = $st['path'] . '/' . substr( $r['stored_hash'], 0, 2 );
	file_put_contents( $st['path'] . '/importante.txt', 'não é do ChronoTask' ); file_put_contents( $shard . '/tambem-nao.txt', 'não é do ChronoTask' ); mkdir( $st['path'] . '/pasta-estranha' ); file_put_contents( $st['path'] . '/pasta-estranha/x', 'x' );
	S::purge();
	check( 'purge apaga o arquivo-hash e os guard files do ChronoTask', ! file_exists( $shard . '/' . $r['stored_hash'] ) && ! file_exists( $st['path'] . '/.htaccess' ) && ! file_exists( $st['path'] . '/.chronotask-vault' ) );
	check( 'purge NÃO apaga arquivos nem pastas de terceiros', is_file( $st['path'] . '/importante.txt' ) && is_file( $shard . '/tambem-nao.txt' ) && is_file( $st['path'] . '/pasta-estranha/x' ) );
	check( 'a pasta com conteúdo de terceiros não é removida', is_dir( $st['path'] ) );
	// diretório sem marcador nem .htaccess nosso: purge não faz nada
	@mkdir( "$root/alheio", 0777, true ); file_put_contents( "$root/alheio/.htaccess", 'Options -Indexes' ); file_put_contents( "$root/alheio/a.txt", 'a' );
	update_option( S::OPT_RESOLVED, array( 'path' => "$root/alheio" ) ); S::purge();
	check( 'purge ignora diretório que não é do ChronoTask', is_file( "$root/alheio/a.txt" ) && is_file( "$root/alheio/.htaccess" ) );
}

if ( in_array( $scenario, array( 'default', 'constant' ), true ) ) {
	$tmp = "$root/site/public_html/upload.pdf"; file_put_contents( $tmp, "%PDF-1.4\nconteudo secreto" );
	$r = S::store( $tmp, '../../../briefing final.pdf', 42 );
	check( 'store() retorna metadados', is_array( $r ) );
	if ( is_array( $r ) ) {
		check( 'hash de 64 hex', S::is_valid_hash( $r['stored_hash'] ) );
		check( 'nome original sanitizado (sem path traversal)', 'briefing final.pdf' === $r['original_name'] );
		check( 'arquivo existe no vault', S::exists( $r['stored_hash'] ) );
		check( 'mime detectado = application/pdf', 'application/pdf' === $r['mime_type'] );
		$cmd = sprintf( 'php %s stream-child %s %s %s', escapeshellarg( __FILE__ ), escapeshellarg( $root ), $r['stored_hash'], escapeshellarg( $st['path'] ) );
		$out = (string) shell_exec( $cmd . ' 2>/dev/null' );
		check( 'stream() devolve o conteúdo integral', $out === "%PDF-1.4\nconteudo secreto" );
		$out = (string) shell_exec( 'HTTP_RANGE=bytes=9-12 ' . $cmd . ' 2>/dev/null' );
		check( 'stream() respeita Range (bytes=9-12 => "cont")', 'cont' === $out );
		check( 'delete() remove', S::delete( $r['stored_hash'] ) && ! S::exists( $r['stored_hash'] ) );
	}
	$bad = "$root/site/public_html/evil.php"; file_put_contents( $bad, '<?php echo 1;' );
	$r2 = S::store( $bad, 'evil.php', 42 );
	check( 'extensão .php rejeitada', is_wp_error( $r2 ) && 'ct_upload_type' === $r2->get_error_code() );
	check( 'hash inválido rejeitado no stream', is_wp_error( S::stream( '../../etc/passwd', 'x', 'x' ) ) );
}

echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n";
exit( $fail ? 1 : 0 );
