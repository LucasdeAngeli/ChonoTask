<?php
/** Anexos: links seguros, quem pode baixar (Cliente nunca) e que o hash do vault não vaza na API. */
namespace { 
	define( 'ABSPATH', __DIR__ . '/' ); define( 'ARRAY_A', 'ARRAY_A' );
	$GLOBALS['caps'] = array(); $GLOBALS['uid'] = 0;
	function user_can( $u, $cap ) { return in_array( $cap, $GLOBALS['caps'][ is_object( $u ) ? $u->ID : $u ] ?? array(), true ); }
	function current_user_can( $cap ) { return user_can( $GLOBALS['uid'], $cap ); }
	function get_userdata( $id ) { $u = new stdClass; $u->ID = $id; $u->display_name = 'Ana'; return $u; }
	class wpdb { public $prefix = 'wp_'; public $rows = array();
		function prepare( $q, ...$a ) { return array( $q, $a ); } function get_results( $p, $o = null ) { return $this->rows; } }
	$GLOBALS['wpdb'] = new wpdb();
	foreach ( array( 'Core/Helper', 'Database/Schema', 'Database/BaseRepository', 'Security/PermissionManager', 'Security/SecureStorage', 'Database/AttachmentRepository' ) as $f ) { require __DIR__ . "/../chronotask/includes/$f.php"; }
	use ChronoTask\Core\Helper as H; use ChronoTask\Security\PermissionManager as P; use ChronoTask\Database\AttachmentRepository as A;
	$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };

	$check( 'aceita https e http', 'https://drive.exemplo.com/a?b=1#c' === H::safe_url( 'https://drive.exemplo.com/a?b=1#c' ) && 'http://x.com' === H::safe_url( ' http://x.com ' ) );
	$check( 'rejeita javascript:, data:, file:, ftp:', null === H::safe_url( 'javascript:alert(1)' ) && null === H::safe_url( 'data:text/html,<b>' ) && null === H::safe_url( 'file:///etc/passwd' ) && null === H::safe_url( 'ftp://x.com/a' ) );
	$check( 'rejeita credenciais embutidas (phishing banco.com@evil.com)', null === H::safe_url( 'https://banco.com@evil.com/login' ) && null === H::safe_url( 'https://u:p@x.com' ) );
	$check( 'rejeita espaços, quebras de linha e controle', null === H::safe_url( 'https://x.com/a b' ) && null === H::safe_url( "https://x.com/a\nSet-Cookie:x" ) && null === H::safe_url( "https://x.com/\x00" ) );
	$check( 'rejeita sem host, vazio e gigante', null === H::safe_url( 'https://' ) && null === H::safe_url( '' ) && null === H::safe_url( 'https://x.com/' . str_repeat( 'a', 2000 ) ) );
	$check( 'rejeita esquema disfarçado em maiúsculas inválidas (JaVaScRiPt:)', null === H::safe_url( 'JaVaScRiPt:alert(1)' ) );

	$GLOBALS['caps'] = array(
		1 => array( 'ct_access', 'ct_view_all_tasks', 'ct_manage_tasks' ),   // Gestor/colaborador
		2 => array( 'ct_access', 'ct_client_portal' ),                        // Cliente
		3 => array(),                                                         // sem acesso
	);
	$GLOBALS['uid'] = 1; $check( 'equipe pode acessar anexos', true === P::can_access_attachments() );
	$GLOBALS['uid'] = 2; $check( 'Cliente NUNCA acessa anexos (mesmo com ct_access)', false === P::can_access_attachments() );
	$GLOBALS['uid'] = 3; $check( 'sem ct_access também não', false === P::can_access_attachments() );
	$check( 'consulta por ID de usuário também respeita (Cliente = false)', false === P::can_access_attachments( 2 ) && true === P::can_access_attachments( 1 ) );

	$GLOBALS['wpdb']->rows = array(
		array( 'id' => 1, 'tarefa_id' => 9, 'uploaded_by' => 1, 'attachment_type' => 'file', 'original_name' => 'briefing.pdf', 'stored_hash' => str_repeat( 'a', 64 ), 'mime_type' => 'application/pdf', 'file_size' => 1024, 'external_url' => null, 'created_at' => '2026-12-01 10:00:00' ),
		array( 'id' => 2, 'tarefa_id' => 9, 'uploaded_by' => 1, 'attachment_type' => 'link', 'original_name' => 'Figma', 'stored_hash' => null, 'mime_type' => null, 'file_size' => 0, 'external_url' => 'https://figma.com/x', 'created_at' => '2026-12-01 10:05:00' ),
	);
	$list = ( new A() )->for_task( 9 );
	$json = json_encode( $list );
	$check( 'listagem NUNCA expõe o hash/caminho do vault', ! str_contains( $json, 'stored_hash' ) && ! str_contains( $json, str_repeat( 'a', 64 ) ) );
	$check( 'arquivo não tem URL; link tem', null === $list[0]['url'] && 'https://figma.com/x' === $list[1]['url'] );
	$check( 'metadados exibidos: nome original, tamanho, autor', 'briefing.pdf' === $list[0]['name'] && 1024 === $list[0]['size'] && 'Ana' === $list[0]['user'] );
	echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
}
