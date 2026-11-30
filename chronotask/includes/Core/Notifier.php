<?php
namespace ChronoTask\Core;

use ChronoTask\Database\NotificationRepository;
use ChronoTask\Security\PermissionManager;

defined( 'ABSPATH' ) || exit;

/**
 * Notificações: sino (in-app) e e-mail opcional.
 *  - tipos: mention (menção em comentário), assigned (atribuição), deadline (prazo crítico: atrasada/hoje/amanhã);
 *  - preferências por usuário (user meta), com e-mail DESLIGADO por padrão (opt-in, LGPD);
 *  - e-mail imediato só para menção/atribuição (enviado pelo cron, fora da requisição); prazos vão no resumo diário;
 *  - nunca notifica a si mesmo, nem perfil Cliente, nem pessoas sem acesso ao ChronoTask.
 */
class Notifier {

	public const META_PREFS        = 'chronotask_notif_prefs';
	public const META_LAST_DIGEST  = 'chronotask_last_digest';
	public const HOOK_EMAIL        = 'chronotask_send_notification_email';
	public const HOOK_SCAN         = 'chronotask_hourly_scan';
	public const HOOK_DIGEST       = 'chronotask_daily_digest';

	public static function default_prefs(): array {
		return array(
			'app'   => array( 'mention' => true, 'assigned' => true, 'deadline' => true ),
			'email' => array( 'mention' => false, 'assigned' => false, 'digest' => false ),
		);
	}

	/** Mescla com os padrões e aceita só chaves conhecidas com valores booleanos. */
	public static function normalize_prefs( $in ): array {
		$out = self::default_prefs();
		if ( is_array( $in ) ) {
			foreach ( $out as $channel => $keys ) {
				foreach ( array_keys( $keys ) as $k ) {
					if ( isset( $in[ $channel ] ) && is_array( $in[ $channel ] ) && array_key_exists( $k, $in[ $channel ] ) ) {
						$out[ $channel ][ $k ] = (bool) $in[ $channel ][ $k ];
					}
				}
			}
		}
		return $out;
	}

	public static function prefs( int $user_id ): array {
		return self::normalize_prefs( get_user_meta( $user_id, self::META_PREFS, true ) );
	}

	public static function save_prefs( int $user_id, $in ): array {
		$p = self::normalize_prefs( $in );
		update_user_meta( $user_id, self::META_PREFS, $p );
		return $p;
	}

	/** 'overdue' | 'today' | 'tomorrow' | null (datas Y-m-d no fuso do site). */
	public static function classify_deadline( ?string $due, string $today ): ?string {
		if ( ! $due ) {
			return null;
		}
		$due = substr( $due, 0, 10 );
		if ( $due < $today ) {
			return 'overdue';
		}
		if ( $due === $today ) {
			return 'today';
		}
		return $due === Scheduler::add_days( $today, 1 ) ? 'tomorrow' : null;
	}

	private static function recipient_ok( int $user_id ): bool {
		return $user_id > 0 && PermissionManager::can_access_attachments( $user_id ); // = ct_access e não-Cliente (equipe)
	}

	/**
	 * @return int id criado (0 = ignorado: própria pessoa, sem acesso, preferência desligada ou duplicado)
	 */
	public static function notify( int $workspace_id, int $user_id, string $type, int $task_id, int $actor_id, string $snippet = '', array $meta = array(), ?string $dedupe = null ): int {
		if ( $user_id === $actor_id || ! self::recipient_ok( $user_id ) ) {
			return 0;
		}
		$prefs = self::prefs( $user_id );
		if ( empty( $prefs['app'][ $type ] ) ) {
			return 0;
		}
		$id = ( new NotificationRepository() )->create( $workspace_id, $user_id, $type, $task_id, $actor_id, $snippet, $meta, $dedupe );
		if ( $id && in_array( $type, array( 'mention', 'assigned' ), true ) && ! empty( $prefs['email'][ $type ] ) ) {
			wp_schedule_single_event( time(), self::HOOK_EMAIL, array( $id ) ); // fora da requisição (cron)
		}
		return $id;
	}

	/** @param int[] $user_ids */
	public static function assigned( int $workspace_id, int $task_id, array $user_ids, int $actor_id ): void {
		foreach ( array_unique( array_map( 'intval', $user_ids ) ) as $uid ) {
			self::notify( $workspace_id, $uid, 'assigned', $task_id, $actor_id );
		}
	}

	/** @param int[] $user_ids */
	public static function mentioned( int $workspace_id, int $task_id, array $user_ids, int $actor_id, string $content ): void {
		$snippet = mb_substr( trim( preg_replace( '/\s+/', ' ', $content ) ?? '' ), 0, 140 );
		foreach ( array_unique( array_map( 'intval', $user_ids ) ) as $uid ) {
			self::notify( $workspace_id, $uid, 'mention', $task_id, $actor_id, $snippet );
		}
	}

	/** Cron horário: gera avisos de prazo (atrasada / vence hoje / vence amanhã), uma vez por tarefa+prazo+faixa. */
	public static function scan_deadlines(): void {
		$tz    = wp_timezone();
		$today = ( new \DateTimeImmutable( 'today', $tz ) )->format( 'Y-m-d' );
		foreach ( ( new NotificationRepository() )->deadline_candidates( Scheduler::add_days( $today, 1 ) ) as $c ) {
			$bucket = self::classify_deadline( $c['due'], $today );
			if ( $bucket ) {
				self::notify( $c['workspace_id'], $c['user_id'], 'deadline', $c['task_id'], 0, '', array( 'bucket' => $bucket ), "dl:{$c['task_id']}:{$bucket}:{$c['due']}" );
			}
		}
		( new NotificationRepository() )->prune();
	}

	/* ------------------------------ E-mail ------------------------------ */

	private static function link( int $task_id ): string {
		return Router::url( '' ) . '?tarefa=' . $task_id;
	}

	private static function subject( string $text ): string {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return preg_replace( '/[\r\n]+/', ' ', "[{$site}] {$text}" ) ?? $text;
	}

	/** Envio imediato (menção/atribuição) agendado por notify(). */
	public static function send_email( int $notification_id ): void {
		$repo = new NotificationRepository();
		$n    = $repo->find( $notification_id );
		if ( ! $n || $n['emailed_at'] ) {
			return;
		}
		$user = get_userdata( (int) $n['user_id'] );
		$prefs = $user ? self::prefs( (int) $user->ID ) : null;
		if ( ! $user || empty( $prefs['email'][ $n['type'] ] ) ) {
			return;
		}
		$actor = $n['actor_id'] ? get_userdata( (int) $n['actor_id'] ) : null;
		$who   = $actor ? $actor->display_name : 'Alguém';
		if ( 'mention' === $n['type'] ) {
			$subject = "{$who} mencionou você em {$n['code']}";
			$lines   = array( "{$who} mencionou você na tarefa {$n['code']} — {$n['title']}:", '', '"' . $n['snippet'] . '"' );
		} else {
			$subject = "{$who} atribuiu {$n['code']} a você";
			$lines   = array( "{$who} atribuiu a tarefa {$n['code']} — {$n['title']} a você." );
		}
		$lines[] = '';
		$lines[] = 'Abrir: ' . self::link( (int) $n['tarefa_id'] );
		$lines[] = '';
		$lines[] = 'Você recebe este e-mail porque ativou as notificações por e-mail no ChronoTask (sino > Preferências).';
		if ( wp_mail( $user->user_email, self::subject( $subject ), implode( "\n", $lines ) ) ) {
			$repo->mark_emailed( $notification_id );
		}
	}

	/**
	 * Texto do resumo diário (puro).
	 *
	 * @param array<int,array{code:string,title:string}> $overdue
	 * @param array<int,array{code:string,title:string}> $today
	 * @param array<int,array{code:string,title:string,text:string}> $unread
	 */
	public static function build_digest( string $name, array $overdue, array $today, array $unread, string $url ): string {
		$list = static fn( array $items ): array => array_map( static fn( $t ) => "  • {$t['code']} — {$t['title']}", $items );
		$out  = array( "Bom dia, {$name}! Seu resumo de hoje no ChronoTask:", '' );
		if ( $overdue ) {
			$out[] = sprintf( 'ATRASADAS (%d)', count( $overdue ) );
			array_push( $out, ...$list( $overdue ) );
			$out[] = '';
		}
		if ( $today ) {
			$out[] = sprintf( 'VENCEM HOJE (%d)', count( $today ) );
			array_push( $out, ...$list( $today ) );
			$out[] = '';
		}
		if ( $unread ) {
			$out[] = sprintf( 'NOTIFICAÇÕES NÃO LIDAS (%d)', count( $unread ) );
			array_push( $out, ...array_map( static fn( $n ) => "  • {$n['code']} — {$n['text']}", $unread ) );
			$out[] = '';
		}
		$out[] = 'Abrir: ' . $url;
		$out[] = '';
		$out[] = 'Para parar de receber este resumo: sino > Preferências.';
		return implode( "\n", $out );
	}

	/** Cron diário (~07:00 locais): resumo para quem ativou. Não envia se não houver nada a dizer. */
	public static function send_digests(): void {
		$repo  = new NotificationRepository();
		$today = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' );
		foreach ( get_users( array( 'number' => 500, 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $u ) {
			$prefs = self::prefs( (int) $u->ID );
			if ( empty( $prefs['email']['digest'] ) || ! self::recipient_ok( (int) $u->ID ) || get_user_meta( $u->ID, self::META_LAST_DIGEST, true ) === $today ) {
				continue;
			}
			$overdue = $due_today = array();
			foreach ( $repo->digest_tasks( (int) $u->ID, $today ) as $t ) {
				if ( substr( $t['due_date'], 0, 10 ) < $today ) { $overdue[] = array( 'code' => $t['code'], 'title' => $t['title'] ); } else { $due_today[] = array( 'code' => $t['code'], 'title' => $t['title'] ); }
			}
			$unread = array();
			foreach ( $repo->list( (int) $u->ID, 20 ) as $n ) {
				if ( ! $n['read'] && 'deadline' !== $n['type'] ) {
					$unread[] = array( 'code' => $n['task_code'], 'title' => $n['task_title'], 'text' => 'mention' === $n['type'] ? ( $n['actor'] ?? 'Alguém' ) . ' mencionou você' : ( $n['actor'] ?? 'Alguém' ) . ' atribuiu a você' );
				}
			}
			if ( ! $overdue && ! $due_today && ! $unread ) {
				continue;
			}
			if ( wp_mail( $u->user_email, self::subject( 'Seu resumo de hoje' ), self::build_digest( $u->display_name, $overdue, $due_today, $unread, Router::url( '' ) ) ) ) {
				update_user_meta( $u->ID, self::META_LAST_DIGEST, $today ); // só marca como enviado se o e-mail saiu (senão tenta de novo)
			}
		}
	}
}
