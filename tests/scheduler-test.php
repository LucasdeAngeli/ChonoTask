<?php
/** Cascata de dependências (reagendamento automático) e caminho crítico — lógica pura. */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../chronotask/includes/Core/Scheduler.php';
use ChronoTask\Core\Scheduler as S;
$fail = 0; $check = function ( $l, $c ) use ( &$fail ) { echo ( $c ? '  OK   ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) { $fail++; } };
$d = fn( $n ) => sprintf( '2026-12-%02d', $n );
$t = fn( $a, $b, $st = 'todo' ) => array( 'start' => $a ? $d( $a ) : null, 'due' => $b ? $d( $b ) : null, 'status' => $st );
$fs = fn( $a, $b ) => array( 'blocker' => $a, 'blocked' => $b, 'type' => 'finish_to_start' );

// A(1-5) -> B(6-8) -> C(9-10); A é movida para 3-8
$tasks = array( 1 => $t( 3, 8 ), 2 => $t( 6, 8 ), 3 => $t( 9, 10 ) ); $edges = array( $fs( 1, 2 ), $fs( 2, 3 ) );
$p = S::cascade_plan( $tasks, $edges, 1 );
$check( 'FS: B empurrada para 9–11 (mantém 3 dias de duração)', $p[2] === array( 'start' => $d( 9 ), 'due' => $d( 11 ) ) );
$check( 'FS: a cascata continua em C => 12–13', $p[3] === array( 'start' => $d( 12 ), 'due' => $d( 13 ) ) );
$check( 'a tarefa movida não aparece no plano', ! isset( $p[1] ) );

$tasks[1] = $t( 1, 3 );
$check( 'adiantar a bloqueadora NÃO puxa as dependentes (só empurra)', array() === S::cascade_plan( $tasks, $edges, 1 ) );

$tasks = array( 1 => $t( 4, 8 ), 2 => $t( 1, 3 ) );
$p = S::cascade_plan( $tasks, array( array( 'blocker' => 1, 'blocked' => 2, 'type' => 'start_to_start' ) ), 1 );
$check( 'SS: dependente passa a começar no mesmo dia da bloqueadora (4–6)', $p[2] === array( 'start' => $d( 4 ), 'due' => $d( 6 ) ) );

$tasks = array( 1 => $t( 3, 8 ), 2 => $t( 6, 8, 'done' ), 3 => $t( null, null ) );
$p = S::cascade_plan( $tasks, array( $fs( 1, 2 ), $fs( 1, 3 ) ), 1 );
$check( 'tarefa concluída e tarefa sem datas não são movidas', array() === $p );

$tasks = array( 1 => $t( 1, 5 ), 2 => $t( 1, 12 ), 3 => $t( 6, 7 ) ); // duas bloqueadoras: vale a mais tardia
$p = S::cascade_plan( $tasks, array( $fs( 1, 3 ), $fs( 2, 3 ) ), 2 );
$check( 'duas bloqueadoras: respeita a mais tardia (início em 13)', $p[3]['start'] === $d( 13 ) && $p[3]['due'] === $d( 14 ) );

$tasks = array( 1 => $t( null, 5 ), 2 => $t( null, 5 ) ); // só prazo = 1 dia; marco
$p = S::cascade_plan( $tasks, array( $fs( 1, 2 ) ), 1 );
$check( 'sem data de início, a tarefa conta como 1 dia (marco empurrado para 6)', $p[2] === array( 'start' => $d( 6 ), 'due' => $d( 6 ) ) );

$tasks = array( 1 => $t( 1, 5 ), 2 => $t( 6, 8 ), 3 => $t( 9, 10 ), 4 => $t( 1, 3 ), 5 => $t( 2, 2 ) );
$edges = array( $fs( 1, 2 ), $fs( 2, 3 ), $fs( 4, 3 ) );
$crit  = S::critical_ids( $tasks, $edges );
$check( 'caminho crítico: A→B→C (sem folga); D tem folga; E isolada fica de fora', $crit === array( 1, 2, 3 ) );
$tasks[2] = $t( 6, 8, 'done' );
$check( 'tarefas concluídas saem do caminho crítico', ! in_array( 2, S::critical_ids( $tasks, $edges ), true ) );
$check( 'sem dependências => nenhum caminho crítico', array() === S::critical_ids( $tasks, array() ) );
$check( 'datas: add_days e diff_days cruzam mês e ano', '2027-01-02' === S::add_days( '2026-12-30', 3 ) && 3 === S::diff_days( '2026-12-30', '2027-01-02' ) && -3 === S::diff_days( '2027-01-02', '2026-12-30' ) );
echo $fail ? "  => $fail FALHA(S)\n" : "  => tudo certo\n"; exit( $fail ? 1 : 0 );
