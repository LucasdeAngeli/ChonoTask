<?php
/** Regras de papéis da Equipe: sem escalada de privilégio, sem auto-bloqueio, preserva outros papéis. */
namespace { 
	define( 'ABSPATH', __DIR__ . '/' );
	class WP_Error { public $code; function __construct( $c = '', $m = '' ) { $this->code = $c; } function get_error_code() { return $this->code; } }
	class WP_User { public $roles; public $ID; public $admin;
		function __construct( $id, $roles, $admin = false ) { $this->ID = $id; $this->roles = $roles; $this->admin = $admin; }
		function add_role( $r ) { $this->roles[] = $r; } function remove_role( $r ) { $this->roles = array_values( array_diff( $this->roles, array( $r ) ) ); } }
	$GLOBALS['users'] = array( 1 => new WP_User( 1, array( 'administrator' ), true ), 2 => new WP_User( 2, array( 'subscriber' ) ), 3 => new WP_User( 3, array( 'ct_cliente', 'subscriber' ) ), 4 => new WP_User( 4, array( 'ct_gestor' ) ) );
	function get_userdata( $id ) { return $GLOBALS['users'][ $id ] ?? false; }
	function user_can( $u, $cap ) { return 'manage_options' === $cap && $u->admin; }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	require __DIR__ . '/../chronotask/includes/Security/PermissionManager.php';
	use ChronoTask\Security\PermissionManager as P;
	$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };

	$r = P::set_user_role( 2, 'colaborador', 1 );
	$check( 'usuário comum vira colaborador e mantém o papel original', true === $r && $GLOBALS['users'][2]->roles === array( 'subscriber', 'ct_colaborador' ) );
	$r = P::set_user_role( 3, 'gestor', 1 );
	$check( 'troca de papel remove o anterior (cliente -> gestor)', true === $r && $GLOBALS['users'][3]->roles === array( 'subscriber', 'ct_gestor' ) );
	$r = P::set_user_role( 4, 'none', 1 );
	$check( '"none" remove o acesso ao ChronoTask', true === $r && $GLOBALS['users'][4]->roles === array() );
	$r = P::set_user_role( 1, 'cliente', 4 );
	$check( 'administrador do WP não pode ser rebaixado', is_wp_error( $r ) && 'ct_admin_locked' === $r->get_error_code() && $GLOBALS['users'][1]->roles === array( 'administrator' ) );
	$r = P::set_user_role( 2, 'colaborador', 2 );
	$check( 'ninguém altera o próprio papel (auto-bloqueio)', is_wp_error( $r ) && 'ct_self_change' === $r->get_error_code() );
	$r = P::set_user_role( 2, 'administrator', 1 );
	$check( 'papel arbitrário (administrator) é rejeitado: sem escalada', is_wp_error( $r ) && 'ct_invalid_role' === $r->get_error_code() && ! in_array( 'administrator', $GLOBALS['users'][2]->roles, true ) );
	$r = P::set_user_role( 99, 'gestor', 1 );
	$check( 'usuário inexistente => 404', is_wp_error( $r ) && 'ct_not_found' === $r->get_error_code() );
	$check( 'role_of: admin / colaborador / none', 'admin' === P::role_of( $GLOBALS['users'][1] ) && 'colaborador' === P::role_of( $GLOBALS['users'][2] ) && 'none' === P::role_of( $GLOBALS['users'][4] ) );
	echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
}
