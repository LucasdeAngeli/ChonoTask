<?php
/** Notificações: preferências (opt-in de e-mail), faixas de prazo, regras de quem recebe e texto do resumo. */
namespace { 
	define( 'ABSPATH', __DIR__ . '/' );
	$GLOBALS['meta'] = array(); $GLOBALS['caps'] = array(); $GLOBALS['created'] = array(); $GLOBALS['sched'] = array();
	function get_user_meta( $id, $k, $s = false ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; }
	function update_user_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = $v; }
	function user_can( $u, $cap ) { return in_array( $cap, $GLOBALS['caps'][ is_object( $u ) ? $u->ID : $u ] ?? array(), true ); }
	function current_user_can( $cap ) { return false; }
	function wp_schedule_single_event( $t, $hook, $args ) { $GLOBALS['sched'][] = array( $hook, $args ); return true; }
	function wp_timezone() { return new DateTimeZone( 'America/Sao_Paulo' ); }
	class NotifRepoStub { function create( $ws, $uid, $type, $task, $actor, $snip = '', $meta = array(), $dedupe = null ) { $GLOBALS['created'][] = compact( 'uid', 'type', 'task', 'actor', 'snip', 'meta', 'dedupe' ); return count( $GLOBALS['created'] ); } }
	// substitui o repositório real pelo stub (mesmo nome no namespace do Notifier)
	eval( 'namespace ChronoTask\\Database; class NotificationRepository extends \\NotifRepoStub {}' );
	require __DIR__ . '/../chronotask/includes/Core/Scheduler.php';
	require __DIR__ . '/../chronotask/includes/Security/PermissionManager.php';
	eval( 'namespace ChronoTask\\Core; class Router { static function url( $p = "" ) { return "https://s.test/chronotask/"; } }' );
	require __DIR__ . '/../chronotask/includes/Core/Notifier.php';
	use ChronoTask\Core\Notifier as N;
	$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };

	$d = N::default_prefs();
	$check( 'padrão: sino ligado, e-mail DESLIGADO (opt-in)', $d['app']['mention'] && $d['app']['assigned'] && $d['app']['deadline'] && ! $d['email']['mention'] && ! $d['email']['assigned'] && ! $d['email']['digest'] );
	$n = N::normalize_prefs( array( 'app' => array( 'deadline' => 0, 'hack' => true ), 'email' => array( 'digest' => 'sim' ), 'admin' => array( 'x' => 1 ) ) );
	$check( 'normaliza: converte para booleano, ignora chaves desconhecidas', false === $n['app']['deadline'] && true === $n['email']['digest'] && ! isset( $n['app']['hack'] ) && ! isset( $n['admin'] ) );
	$check( 'entrada inválida volta aos padrões', N::normalize_prefs( 'lixo' ) === N::default_prefs() && N::normalize_prefs( null ) === N::default_prefs() );

	$today = '2026-12-01';
	$check( 'prazo: ontem = atrasada, hoje = hoje, amanhã = amanhã', 'overdue' === N::classify_deadline( '2026-11-30 00:00:00', $today ) && 'today' === N::classify_deadline( '2026-12-01', $today ) && 'tomorrow' === N::classify_deadline( '2026-12-02 00:00:00', $today ) );
	$check( 'prazo: depois de amanhã e sem prazo não notificam', null === N::classify_deadline( '2026-12-03', $today ) && null === N::classify_deadline( null, $today ) );
	$check( 'prazo cruza o fim do mês (31/12 -> 01/01 = amanhã)', 'tomorrow' === N::classify_deadline( '2027-01-01', '2026-12-31' ) );

	$GLOBALS['caps'] = array( 1 => array( 'ct_access' ), 2 => array( 'ct_access' ), 3 => array( 'ct_access', 'ct_client_portal' ), 4 => array() );
	$id = N::notify( 1, 2, 'mention', 9, 1, 'oi' );
	$check( 'colega recebe a notificação no sino', $id > 0 && 'mention' === $GLOBALS['created'][0]['type'] );
	$check( 'ninguém é notificado das próprias ações', 0 === N::notify( 1, 1, 'assigned', 9, 1 ) );
	$check( 'perfil Cliente nunca recebe notificações', 0 === N::notify( 1, 3, 'mention', 9, 1 ) );
	$check( 'quem não tem acesso ao ChronoTask não recebe', 0 === N::notify( 1, 4, 'mention', 9, 1 ) );
	N::save_prefs( 2, array( 'app' => array( 'assigned' => false ) ) );
	$check( 'preferência desligada impede a criação', 0 === N::notify( 1, 2, 'assigned', 9, 1 ) );
	$check( 'sem opt-in de e-mail, nenhum e-mail é agendado', array() === $GLOBALS['sched'] );
	N::save_prefs( 2, array( 'app' => array( 'mention' => true ), 'email' => array( 'mention' => true ) ) );
	N::notify( 1, 2, 'mention', 9, 1, 'oi' );
	$check( 'com opt-in, o e-mail da menção é agendado no cron (fora da requisição)', 1 === count( $GLOBALS['sched'] ) && 'chronotask_send_notification_email' === $GLOBALS['sched'][0][0] );
	N::notify( 1, 2, 'deadline', 9, 0, '', array( 'bucket' => 'today' ), 'dl:9:today:2026-12-01' );
	$check( 'prazo vai só para o sino/resumo (sem e-mail imediato)', 1 === count( $GLOBALS['sched'] ) && 'dl:9:today:2026-12-01' === end( $GLOBALS['created'] )['dedupe'] );
	N::mentioned( 1, 9, array( 2, 2, 1 ), 1, "  texto   com\n quebras  " );
	$m = array_values( array_filter( $GLOBALS['created'], fn( $c ) => 'oi' !== $c['snip'] && 'mention' === $c['type'] ) );
	$check( 'menção: sem duplicar destinatário, sem notificar o autor, trecho compactado', 1 === count( $m ) && 'texto com quebras' === $m[0]['snip'] );

	$body = N::build_digest( 'Ana', array( array( 'code' => '#A-1', 'title' => 'Velha' ) ), array( array( 'code' => '#A-2', 'title' => 'Hoje' ) ), array( array( 'code' => '#A-3', 'title' => 'T', 'text' => 'Bruno mencionou você' ) ), 'https://s.test/chronotask/' );
	$check( 'resumo: seções de atrasadas, hoje e não lidas', str_contains( $body, 'ATRASADAS (1)' ) && str_contains( $body, 'VENCEM HOJE (1)' ) && str_contains( $body, 'NÃO LIDAS (1)' ) && str_contains( $body, '#A-3 — Bruno mencionou você' ) );
	$empty = N::build_digest( 'Ana', array(), array(), array(), 'u' );
	$check( 'resumo vazio não cria seções e traz o aviso de descadastro', ! str_contains( $empty, 'ATRASADAS' ) && str_contains( $empty, 'Preferências' ) );
	echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
}
