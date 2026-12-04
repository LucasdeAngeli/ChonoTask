<?php
/** Regras de papéis da Equipe: sem escalada de privilégio, sem auto-bloqueio, preserva outros papéis. */
namespace { 
	define( 'ABSPATH', __DIR__ . '/' );
	class WP_Error { public $code; function __construct( $c = '', $m = '' ) { $this->code = $c; } function get_error_code() { return $this->code; } }
	class WP_User { public $roles; public $ID; public $admin; public $display_name = 'Fulano'; public $user_email = 'f@x.com'; public $user_login = 'fulano';
		function __construct( $id, $roles, $admin = false ) { $this->ID = $id; $this->roles = $roles; $this->admin = $admin; }
		function add_role( $r ) { $this->roles[] = $r; } function remove_role( $r ) { $this->roles = array_values( array_diff( $this->roles, array( $r ) ) ); } }
	$GLOBALS['users'] = array( 1 => new WP_User( 1, array( 'administrator' ), true ), 2 => new WP_User( 2, array( 'subscriber' ) ), 3 => new WP_User( 3, array( 'ct_cliente', 'subscriber' ) ), 4 => new WP_User( 4, array( 'ct_gestor' ) ) );
	function get_userdata( $id ) { return $GLOBALS['users'][ $id ] ?? false; }
	function user_can( $u, $cap ) {
		$u = is_int( $u ) ? get_userdata( $u ) : $u; if ( ! $u ) { return false; }
		if ( $u->admin ) { return true; } // administrador: todas as caps
		return 'ct_manage_members' === $cap && in_array( 'ct_gestor', $u->roles, true );
	}
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	require __DIR__ . '/../chronotask/includes/Security/PermissionManager.php';
	use ChronoTask\Security\PermissionManager as P;
	$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };

	$GLOBALS['users'][4] = new WP_User( 4, array( 'ct_gestor' ) ); $GLOBALS['users'][5] = new WP_User( 5, array( 'ct_gestor' ) );
	$r = P::set_user_role( 2, 'colaborador', 1 );
	$check( 'usuário comum vira colaborador e mantém o papel original', true === $r && $GLOBALS['users'][2]->roles === array( 'subscriber', 'ct_colaborador' ) );
	$r = P::set_user_role( 3, 'gestor', 1 );
	$check( 'troca de papel remove o anterior (cliente -> gestor)', true === $r && $GLOBALS['users'][3]->roles === array( 'subscriber', 'ct_gestor' ) );
	$r = P::set_user_role( 5, 'none', 1 );
	$check( '"none" remove o acesso ao ChronoTask', true === $r && $GLOBALS['users'][5]->roles === array() );
	$GLOBALS['users'][5] = new WP_User( 5, array( 'ct_gestor' ) );
	$r = P::set_user_role( 1, 'cliente', 4 );
	$check( 'administrador do WP não pode ser rebaixado', is_wp_error( $r ) && 'ct_admin_locked' === $r->get_error_code() && $GLOBALS['users'][1]->roles === array( 'administrator' ) );
	$r = P::set_user_role( 2, 'colaborador', 2 );
	$check( 'ninguém sem poder altera o próprio papel (barrado)', is_wp_error( $r ) && $GLOBALS['users'][2]->roles === array( 'subscriber', 'ct_colaborador' ) );
	$r = P::set_user_role( 2, 'administrator', 1 );
	$check( 'papel arbitrário (administrator) é rejeitado: sem escalada', is_wp_error( $r ) && 'ct_invalid_role' === $r->get_error_code() && ! in_array( 'administrator', $GLOBALS['users'][2]->roles, true ) );
	$r = P::set_user_role( 99, 'gestor', 1 );
	$check( 'usuário inexistente => 404', is_wp_error( $r ) && 'ct_not_found' === $r->get_error_code() );
	$check( 'role_of: admin / colaborador / none', 'admin' === P::role_of( $GLOBALS['users'][1] ) && 'colaborador' === P::role_of( $GLOBALS['users'][2] ) && 'gestor' === P::role_of( $GLOBALS['users'][4] ) );

	// --- Gestão por perfil: Gestor (ct_manage_members) ---
	$r = P::set_user_role( 2, 'cliente', 4 );
	$check( 'Gestor pode mudar Colaborador -> Cliente', true === $r );
	$r = P::set_user_role( 2, 'gestor', 4 );
	$check( 'Gestor NÃO pode promover a Gestor', is_wp_error( $r ) && 'ct_forbidden_role' === $r->get_error_code() );
	$r = P::set_user_role( 5, 'none', 4 );
	$check( 'Gestor NÃO pode mexer em outro Gestor', is_wp_error( $r ) && 'ct_forbidden_role' === $r->get_error_code() && 'gestor' === P::role_of( $GLOBALS['users'][5] ) );
	$check( 'can_assign: colaborador comum não gerencia ninguém', false === P::can_assign( 2, 'none', 'colaborador' ) );

	// --- Convites ---
	$GLOBALS['mail'] = array(); $GLOBALS['meta'] = array(); $GLOBALS['next_id'] = 100; $GLOBALS['users'][8] = new WP_User( 8, array( 'subscriber' ) ); $GLOBALS['emails'] = array( 'exists@x.com' => 8, 'member@x.com' => 5 );
	function sanitize_user( $u, $strict = false ) { return preg_replace( '/[^a-z0-9._-]/i', '', $u ); }
	function username_exists( $l ) { return in_array( $l, array( 'ana', 'ana2' ), true ) || ( $GLOBALS['logins'][ $l ] ?? false ); }
	function sanitize_email( $e ) { return trim( $e ); } function is_email( $e ) { return (bool) preg_match( '/^[^@\s]+@[^@\s]+\.[a-z]+$/i', $e ); }
	function sanitize_text_field( $t ) { return trim( strip_tags( $t ) ); }
	function get_user_by( $f, $v ) { $id = $GLOBALS['emails'][ $v ] ?? null; return $id ? get_userdata( $id ) : false; }
	function wp_generate_password( $n = 12, $a = true, $b = false ) { return 'SENHA-SECRETA-' . $n; }
	function wp_insert_user( $d ) { $id = ++$GLOBALS['next_id']; $u = new WP_User( $id, array( $d['role'] ) ); $u->user_login = $d['user_login']; $u->user_email = $d['user_email']; $u->display_name = $d['display_name']; $GLOBALS['users'][ $id ] = $u; $GLOBALS['logins'][ $d['user_login'] ] = true; $GLOBALS['emails'][ $d['user_email'] ] = $id; return $id; }
	function update_user_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = $v; } function get_user_meta( $id, $k, $s = false ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; }
	function get_password_reset_key( $u ) { return 'CHAVE123'; } function network_site_url( $p, $s ) { return 'https://site.test/' . $p; }
	function wp_mail( $to, $subj, $body ) { $GLOBALS['mail'][] = compact( 'to', 'subj', 'body' ); return true; }
	function get_bloginfo( $k ) { return 'Agência'; } function wp_specialchars_decode( $s, $q = 0 ) { return $s; }
	function absint( $n ) { return abs( (int) $n ); }
	class ChronoTask_RouterStub {} 
	if ( ! class_exists( 'ChronoTask\\Core\\Router' ) ) { eval( 'namespace ChronoTask\\Core; class Router { static function url( $p = "" ) { return "https://site.test/chronotask/"; } }' ); }
	if ( ! class_exists( 'ChronoTask\\Database\\WorkspaceRepository' ) ) { eval( 'namespace ChronoTask\\Database; class WorkspaceRepository { const META_CLIENT_IDS = "chronotask_client_ids"; function find_cliente( $id ) { return $id === 5 ? array( "id" => 5 ) : null; } }' ); }
	require __DIR__ . '/../chronotask/includes/Security/InviteService.php';
	use ChronoTask\Security\InviteService as I;

	$check( 'login único a partir do e-mail (ana, ana2 ocupados => ana3)', 'ana3' === I::login_from_email( 'ana@x.com' ) );
	$r = I::invite( 'Maria', 'maria@x.com', 'colaborador', array(), 4 );
	$check( 'Gestor convida Colaborador: usuário criado com papel ct_colaborador', is_array( $r ) && $r['created'] && $r['mail_sent'] && 'ct_colaborador' === $GLOBALS['users'][ $r['user_id'] ]->roles[0] );
	$mail = $GLOBALS['mail'][0];
	$check( 'e-mail leva link de definição de senha, NUNCA a senha', str_contains( $mail['body'], 'action=rp&key=CHAVE123&login=maria' ) && ! str_contains( $mail['body'], 'SENHA-SECRETA' ) );
	$check( 'convite fica marcado como pendente (meta invited_at)', ! empty( $GLOBALS['meta'][ $r['user_id'] ]['chronotask_invited_at'] ) );
	$r = I::invite( 'Chefe', 'chefe@x.com', 'gestor', array(), 4 );
	$check( 'Gestor NÃO consegue convidar Gestor', is_wp_error( $r ) && 'ct_forbidden_role' === $r->get_error_code() );
	$r = I::invite( 'Alguém', 'exists@x.com', 'colaborador', array(), 4 );
	$check( 'Gestor NÃO libera acesso a e-mail já existente no site', is_wp_error( $r ) && 'ct_email_taken' === $r->get_error_code() );
	$r = I::invite( 'Alguém', 'exists@x.com', 'colaborador', array(), 1 );
	$check( 'Administrador libera acesso a usuário existente (sem recriar)', is_array( $r ) && ! $r['created'] && 8 === $r['user_id'] );
	$r = I::invite( 'Membro', 'member@x.com', 'cliente', array(), 1 );
	$check( 'quem já é do ChronoTask => 409', is_wp_error( $r ) && 'ct_already_member' === $r->get_error_code() );
	$r = I::invite( 'X', 'nao-e-email', 'colaborador', array(), 1 );
	$check( 'e-mail inválido => 422', is_wp_error( $r ) && 'ct_invalid_email' === $r->get_error_code() );
	$r = I::invite( 'Cli', 'cli@x.com', 'cliente', array( 5, 99 ), 4 );
	$check( 'Cliente convidado só recebe vínculos com clientes que existem', is_array( $r ) && array( 5 ) === $GLOBALS['meta'][ $r['user_id'] ]['chronotask_client_ids'] );
	$pend = I::resend( 2, 1 );
	$check( 'reenviar só vale para convites pendentes', is_wp_error( $pend ) && 'ct_not_pending' === $pend->get_error_code() );
	echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
}
