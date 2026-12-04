<?php
/** Agregações dos Relatórios: no prazo x atrasadas, ciclo, séries por dia (fuso), valores e bloqueio de R$. */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../chronotask/includes/Core/ReportBuilder.php';
use ChronoTask\Core\ReportBuilder as R;
$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
$tz = new DateTimeZone( 'America/Sao_Paulo' ); // UTC-3
$days = array( '2026-11-29', '2026-11-30', '2026-12-01' );
$in = array(
	'days' => $days, 'tz' => $tz, 'with_money' => true, 'db_offset' => 0, 'overdue_open' => 4,
	'clientes' => array( 1 => array( 'name' => 'Acqua', 'color' => '#111111' ), 2 => array( 'name' => 'Beta', 'color' => '#222222' ) ), 'users' => array( 7 => 'Ana', 8 => 'Bruno' ),
	'done' => array(
		// concluída em 30/11 às 01:00 local (= 04:00 UTC): prazo 30/11 => NO PRAZO
		array( 'id' => 10, 'cliente_id' => 1, 'due_date' => '2026-11-30 00:00:00', 'created_at' => '2026-11-27 04:00:00', 'completed_at' => '2026-11-30 04:00:00' ),
		// concluída em 29/11 às 22:00 local (= 01:00 UTC de 30/11): dia LOCAL é 29/11, prazo 28/11 => ATRASADA
		array( 'id' => 11, 'cliente_id' => 1, 'due_date' => '2026-11-28 00:00:00', 'created_at' => '2026-11-25 01:00:00', 'completed_at' => '2026-11-30 01:00:00' ),
		// sem prazo: não entra no % de pontualidade
		array( 'id' => 12, 'cliente_id' => 2, 'due_date' => null, 'created_at' => '2026-11-30 00:00:00', 'completed_at' => '2026-12-01 12:00:00' ),
	),
	'assignees' => array( 10 => array( 7 ), 11 => array( 7, 8 ), 12 => array( 8 ) ),
	'time' => array(
		array( 'user_id' => 7, 'cliente_id' => 1, 'started_at' => '2026-11-30 12:00:00', 'duration_seconds' => 7200, 'is_billable' => 1, 'hourly_rate' => '100.00' ),
		array( 'user_id' => 7, 'cliente_id' => 1, 'started_at' => '2026-11-30 15:00:00', 'duration_seconds' => 3600, 'is_billable' => 0, 'hourly_rate' => '100.00' ),
		array( 'user_id' => 8, 'cliente_id' => 2, 'started_at' => '2026-12-01 03:30:00', 'duration_seconds' => 3600, 'is_billable' => 1, 'hourly_rate' => '50.00' ), // 00:30 local de 01/12
		array( 'user_id' => 8, 'cliente_id' => 2, 'started_at' => '2026-12-01 02:00:00', 'duration_seconds' => 1800, 'is_billable' => 1, 'hourly_rate' => '50.00' ), // 23:00 local de 30/11
	),
	'budgets' => array( array( 'id' => 5, 'name' => 'Site', 'cliente' => 'Acqua', 'budget_minutes' => 600, 'logged' => 39600 ), array( 'id' => 6, 'name' => 'Social', 'cliente' => 'Beta', 'budget_minutes' => 600, 'logged' => 3600 ) ),
);
$r = R::build( $in ); $s = $r['summary'];
$check( 'concluídas = 3', 3 === $s['completed'] );
$check( 'pontualidade usa o dia LOCAL: 1 no prazo, 1 atrasada => 50%', 1 === $s['on_time'] && 1 === $s['late'] && 50 === $s['on_time_pct'] );
$check( 'tarefa sem prazo não entra no % de pontualidade', 2 === $s['on_time'] + $s['late'] );
$check( 'ciclo médio em dias (3 + 5,0 + 1,5 = 3,2)', 3.2 === $s['avg_cycle_days'] || abs( $s['avg_cycle_days'] - 3.2 ) < 0.11 );
$check( 'atrasadas abertas vêm do repositório', 4 === $s['overdue_open'] );
$check( 'horas totais = 4h30 (16200s) e faturáveis = 3h30 (12600s) => 78%', 16200 === $s['seconds'] && 12600 === $s['billable_seconds'] && 78 === $s['billable_pct'] );
$check( 'valor faturável = 2h×100 + 1,5h×50 = R$ 275,00', 275.0 === $s['amount'] );
$check( 'R$/hora efetiva = 275 / 4,5h = 61,11', 61.11 === $s['effective_rate'] );
$byday = array_column( $r['series'], null, 'date' );
$check( 'série de concluídas por dia local: 29/11=1 (tarefa 11), 30/11=1, 01/12=1', 1 === $byday['2026-11-29']['completed'] && 1 === $byday['2026-11-30']['completed'] && 1 === $byday['2026-12-01']['completed'] );
$check( 'horas por dia respeitam o fuso: 23:00 local de 30/11 vai para 30/11', 3600 + 7200 + 1800 === $byday['2026-11-30']['seconds'] && 3600 === $byday['2026-12-01']['seconds'] );
$c = array_column( $r['by_cliente'], null, 'id' );
$check( 'por cliente: Acqua tem 2 concluídas e 50% no prazo; Beta sem prazos => null', 2 === $c[1]['completed'] && 50 === $c[1]['on_time_pct'] && null === $c[2]['on_time_pct'] );
$check( 'por cliente: valor e aproveitamento (Acqua R$200, 67% faturável)', 200.0 === $c[1]['amount'] && 67 === $c[1]['billable_pct'] );
$u = array_column( $r['by_user'], null, 'id' );
$check( 'por colaborador: tarefa com 2 responsáveis conta para ambos', 2 === $u[7]['completed'] && 2 === $u[8]['completed'] );
$check( 'orçamento: Site 110% (acima do orçado) vem primeiro', 110 === $r['budgets'][0]['pct'] && 'Site' === $r['budgets'][0]['name'] && 10 === $r['budgets'][1]['pct'] );

$in['with_money'] = false; $n = R::build( $in );
$check( 'sem ct_view_rates NENHUM valor monetário sai do builder', null === $n['summary']['amount'] && null === $n['summary']['effective_rate'] && null === $n['by_cliente'][0]['amount'] && null === $n['by_user'][0]['amount'] );
$in['db_offset'] = -10800; $o = R::build( $in );  // MySQL em UTC-3: created_at "UTC" correto = +3h
$check( 'offset do MySQL corrige o ciclo (created_at no fuso do banco)', $o['summary']['avg_cycle_days'] !== $r['summary']['avg_cycle_days'] );
$e = R::build( array( 'days' => $days, 'tz' => $tz, 'with_money' => true, 'db_offset' => 0, 'overdue_open' => 0, 'clientes' => array(), 'users' => array(), 'done' => array(), 'assignees' => array(), 'time' => array(), 'budgets' => array() ) );
$check( 'período vazio: zeros e nulls, sem divisão por zero', 0 === $e['summary']['completed'] && null === $e['summary']['on_time_pct'] && null === $e['summary']['avg_cycle_days'] && null === $e['summary']['billable_pct'] && 3 === count( $e['series'] ) );
echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
