<?php
/** Diagnóstico: cada problema de ambiente vira o aviso certo (puro, sem WordPress). */
define( 'ABSPATH', __DIR__ . '/' );
foreach ( array( 'Database/Schema', 'Security/PermissionManager', 'Security/SecureStorage', 'Core/Router', 'Core/Notifier', 'Core/Health' ) as $f ) { if ( is_readable( __DIR__ . "/../chronotask/includes/$f.php" ) ) { try { require_once __DIR__ . "/../chronotask/includes/$f.php"; } catch ( Throwable $e ) {} } }
use ChronoTask\Core\Health as H;
$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
$good = array( 'php_version' => '8.2.0', 'wp_version' => '6.5', 'ext_fileinfo' => true, 'ext_mbstring' => true, 'image_editor' => true, 'file_uploads' => true, 'upload_max' => 64 << 20, 'post_max' => 64 << 20, 'plugin_max' => 50 << 20,
	'permalinks' => true, 'rewrite_ok' => true, 'https' => true, 'tz_set' => true, 'cron_disabled' => true, 'cron' => array( 'a' => true, 'b' => true ), 'vault' => array( 'path' => '/srv/vault', 'source' => 'default', 'web_exposed' => false, 'web_probe' => 'n/a' ),
	'vault_free' => 5 << 30, 'vault_world' => false, 'db_pending' => false, 'tables_missing' => array(), 'roles_ok' => true, 'debug_display' => false, 'open_basedir' => '' );
$det = fn( array $c, string $id ) => ( array_values( array_filter( $c, fn( $x ) => $x['id'] === $id ) )[0] ?? array( 'detail' => '' ) )['detail'];
$st = fn( array $c, string $id ) => ( array_values( array_filter( $c, fn( $x ) => $x['id'] === $id ) )[0] ?? array( 'status' => 'ausente' ) )['status'];
$all = H::evaluate( $good );
$check( 'ambiente ideal: tudo ok, nenhum aviso ou erro', array( 'ok' => count( $all ), 'warn' => 0, 'error' => 0 ) === H::summary( $all ) );
$t = fn( array $over ) => H::evaluate( array_replace( $good, $over ) );
$check( 'PHP 7.4 => erro', 'error' === $st( $t( array( 'php_version' => '7.4.33' ) ), 'php' ) );
$check( 'extensão fileinfo ausente => erro com o nome da extensão', 'error' === $st( $t( array( 'ext_fileinfo' => false ) ), 'ext' ) && str_contains( $t( array( 'ext_fileinfo' => false ) )[2]['detail'], 'fileinfo' ) );
$check( 'sem GD/Imagick => só aviso (iniciais continuam)', 'warn' === $st( $t( array( 'image_editor' => false ) ), 'image' ) );
$check( 'limite de upload do PHP menor que o do plugin => aviso citando os dois valores', 'warn' === $st( $t( array( 'upload_max' => 2 << 20 ) ), 'uploads' ) && str_contains( $det( $t( array( 'upload_max' => 2 << 20 ) ), 'uploads' ), '2 MB' ) && str_contains( $det( $t( array( 'upload_max' => 2 << 20 ) ), 'uploads' ), '50 MB' ) );
$check( 'post_max_size menor também limita (vale o menor dos dois)', 'warn' === $st( $t( array( 'post_max' => 8 << 20 ) ), 'uploads' ) );
$check( 'links permanentes "Simples" => erro; regra ausente => aviso', 'error' === $st( $t( array( 'permalinks' => false ) ), 'permalinks' ) && 'warn' === $st( $t( array( 'rewrite_ok' => false ) ), 'permalinks' ) );
$check( 'sem HTTPS => aviso; fuso em UTC => aviso', 'warn' === $st( $t( array( 'https' => false ) ), 'https' ) && 'warn' === $st( $t( array( 'tz_set' => false ) ), 'tz' ) );
$check( 'cron: WP-Cron ligado => aviso de dependência de visitas; eventos ausentes => erro', 'warn' === $st( $t( array( 'cron_disabled' => false ) ), 'cron' ) && 'error' === $st( $t( array( 'cron' => array( 'a' => true, 'b' => false ) ) ), 'cron' ) );
$check( 'vault exposto na web => erro; fallback => aviso; na raiz pública protegido => aviso', 'error' === $st( $t( array( 'vault' => array( 'path' => '/x', 'web_probe' => 'exposed' ) ) ), 'vault' ) && 'warn' === $st( $t( array( 'vault' => array( 'path' => '/x', 'source' => 'fallback' ) ) ), 'vault' ) && 'warn' === $st( $t( array( 'vault' => array( 'path' => '/x', 'source' => 'option', 'web_exposed' => true ) ) ), 'vault' ) );
$check( 'sem vault utilizável => erro', 'error' === $st( $t( array( 'vault' => array( 'path' => '' ) ) ), 'vault' ) );
$check( 'vault legível por outros => aviso; pouco espaço => aviso', 'warn' === $st( $t( array( 'vault_world' => true ) ), 'vault_perms' ) && 'warn' === $st( $t( array( 'vault_free' => 50 << 20 ) ), 'disk' ) );
$check( 'tabela ausente => erro listando a tabela; migração pendente => erro', 'error' === $st( $t( array( 'tables_missing' => array( 'tarefas' ) ) ), 'db' ) && str_contains( $det( $t( array( 'tables_missing' => array( 'tarefas' ) ) ), 'db' ), 'tarefas' ) && 'error' === $st( $t( array( 'db_pending' => true ) ), 'db' ) );
$check( 'WP_DEBUG exibindo erros => aviso (só aparece quando ligado)', 'warn' === $st( $t( array( 'debug_display' => true ) ), 'debug' ) && 'ausente' === $st( $all, 'debug' ) );
echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
