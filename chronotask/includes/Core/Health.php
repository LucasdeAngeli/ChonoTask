<?php
namespace ChronoTask\Core;

use ChronoTask\Database\Schema;
use ChronoTask\Security\PermissionManager;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/**
 * Diagnóstico de instalação. `collect()` lê o ambiente real; `evaluate()` (puro, testável) transforma
 * o ambiente em verificações { id, label, status: ok|warn|error, detail, hint }.
 */
class Health {

	public static function collect(): array {
		global $wpdb;
		$vault = SecureStorage::status();
		$path  = (string) ( $vault['path'] ?? '' );
		$missing = array();
		foreach ( Schema::TABLES as $t ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Schema::table( $t ) ) ) ) !== Schema::table( $t ) ) { // phpcs:ignore WordPress.DB
				$missing[] = $t;
			}
		}
		$rules = get_option( 'rewrite_rules' );
		return array(
			'php_version'   => PHP_VERSION,
			'wp_version'    => get_bloginfo( 'version' ),
			'ext_fileinfo'  => function_exists( 'finfo_open' ),
			'ext_mbstring'  => function_exists( 'mb_substr' ),
			'image_editor'  => function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'methods' => array( 'resize', 'save' ) ) ),
			'file_uploads'  => (bool) ini_get( 'file_uploads' ),
			'upload_max'    => (int) wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) ),
			'post_max'      => (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ),
			'plugin_max'    => SecureStorage::max_bytes(),
			'permalinks'    => '' !== (string) get_option( 'permalink_structure' ),
			'rewrite_ok'    => is_array( $rules ) && isset( $rules[ '^' . Router::SLUG . '(?:/(.*))?$' ] ),
			'https'         => is_ssl() && 0 === strpos( home_url(), 'https://' ),
			'tz_set'        => '' !== (string) get_option( 'timezone_string' ) || 0.0 !== (float) get_option( 'gmt_offset' ),
			'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'cron'          => array(
				Notifier::HOOK_SCAN => (bool) wp_next_scheduled( Notifier::HOOK_SCAN ),
				Notifier::HOOK_DIGEST => (bool) wp_next_scheduled( Notifier::HOOK_DIGEST ),
				'chronotask_daily_cleanup' => (bool) wp_next_scheduled( 'chronotask_daily_cleanup' ),
			),
			'vault'         => $vault,
			'vault_free'    => ( '' !== $path && is_dir( $path ) ) ? ( @disk_free_space( $path ) ?: null ) : null, // phpcs:ignore WordPress.PHP.NoSilencedErrors
			'vault_world'   => ( '' !== $path && is_dir( $path ) ) ? ( ( @fileperms( $path ) & 0007 ) !== 0 ) : null, // phpcs:ignore WordPress.PHP.NoSilencedErrors
			'db_pending'    => Schema::needs_migration(),
			'tables_missing' => $missing,
			'roles_ok'      => get_option( PermissionManager::OPT_ROLES_VERSION ) === PermissionManager::ROLES_VERSION,
			'debug_display' => defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ),
			'open_basedir'  => (string) ini_get( 'open_basedir' ),
		);
	}

	private static function c( string $id, string $label, string $status, string $detail, string $hint = '' ): array {
		return array( 'id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail, 'hint' => $hint );
	}

	private static function mb( int $bytes ): string {
		return round( $bytes / 1048576 ) . ' MB';
	}

	/** @return array<int, array{id:string,label:string,status:string,detail:string,hint:string}> */
	public static function evaluate( array $e ): array {
		$out = array();

		$out[] = version_compare( $e['php_version'], '8.0', '>=' )
			? self::c( 'php', 'Versão do PHP', 'ok', $e['php_version'] )
			: self::c( 'php', 'Versão do PHP', 'error', $e['php_version'], 'O ChronoTask exige PHP 8.0 ou superior. Troque a versão no painel da hospedagem.' );
		$out[] = version_compare( $e['wp_version'], '6.0', '>=' )
			? self::c( 'wp', 'Versão do WordPress', 'ok', $e['wp_version'] )
			: self::c( 'wp', 'Versão do WordPress', 'error', $e['wp_version'], 'Atualize o WordPress para 6.0 ou superior.' );

		$exts = array();
		foreach ( array( 'fileinfo' => $e['ext_fileinfo'], 'mbstring' => $e['ext_mbstring'] ) as $name => $ok ) {
			if ( ! $ok ) {
				$exts[] = $name;
			}
		}
		$out[] = $exts
			? self::c( 'ext', 'Extensões PHP', 'error', 'Faltam: ' . implode( ', ', $exts ), 'Ative as extensões no painel da hospedagem (Selecionar versão do PHP → Extensões).' )
			: self::c( 'ext', 'Extensões PHP', 'ok', 'fileinfo e mbstring ativas' );
		$out[] = $e['image_editor']
			? self::c( 'image', 'Processamento de imagens (foto de perfil)', 'ok', 'GD ou Imagick disponível' )
			: self::c( 'image', 'Processamento de imagens (foto de perfil)', 'warn', 'Nem GD nem Imagick', 'Sem eles a foto de perfil não funciona (as iniciais continuam). Ative a extensão gd.' );

		if ( ! $e['file_uploads'] ) {
			$out[] = self::c( 'uploads', 'Upload de arquivos', 'error', 'file_uploads desligado no PHP', 'Anexos não funcionarão. Ative file_uploads.' );
		} else {
			$limit = min( $e['upload_max'], $e['post_max'] );
			$out[] = $limit >= $e['plugin_max']
				? self::c( 'uploads', 'Limite de upload', 'ok', 'PHP aceita ' . self::mb( $limit ) . ' (plugin: ' . self::mb( $e['plugin_max'] ) . ')' )
				: self::c( 'uploads', 'Limite de upload', 'warn', 'PHP aceita só ' . self::mb( $limit ) . ' (plugin: ' . self::mb( $e['plugin_max'] ) . ')', 'Arquivos maiores que o limite do PHP falham. Aumente upload_max_filesize e post_max_size (php.ini/.user.ini) ou reduza o limite em Armazenamento.' );
		}

		$out[] = ! $e['permalinks']
			? self::c( 'permalinks', 'Links permanentes', 'error', 'Estrutura "Simples" ativa', 'A rota /chronotask/ exige links permanentes. Vá em Configurações → Links permanentes e escolha qualquer opção diferente de "Simples".' )
			: ( $e['rewrite_ok']
				? self::c( 'permalinks', 'Links permanentes e rota /chronotask/', 'ok', 'Regra de rewrite registrada' )
				: self::c( 'permalinks', 'Links permanentes e rota /chronotask/', 'warn', 'Regra ainda não gravada', 'Abra Configurações → Links permanentes e clique em Salvar (sem mudar nada) para regravar as regras.' ) );

		$out[] = $e['https']
			? self::c( 'https', 'HTTPS', 'ok', 'Site servido por HTTPS' )
			: self::c( 'https', 'HTTPS', 'warn', 'O site não usa HTTPS', 'Senhas e sessões trafegariam sem criptografia. Ative o certificado SSL e atualize os endereços do site.' );
		$out[] = $e['tz_set']
			? self::c( 'tz', 'Fuso horário', 'ok', 'Configurado' )
			: self::c( 'tz', 'Fuso horário', 'warn', 'O site está em UTC', 'Prazos, "hoje" e o resumo das 07h usam o fuso do site. Configure em Configurações → Geral (ex.: America/Sao_Paulo).' );

		$missing_cron = array_keys( array_filter( $e['cron'], static fn( $ok ) => ! $ok ) );
		if ( $missing_cron ) {
			$out[] = self::c( 'cron', 'Tarefas agendadas (cron)', 'error', 'Eventos ausentes: ' . count( $missing_cron ), 'Desative e reative o plugin para reagendar os eventos.' );
		} elseif ( $e['cron_disabled'] ) {
			$out[] = self::c( 'cron', 'Tarefas agendadas (cron)', 'ok', 'Eventos agendados; WP-Cron desligado (use um cron do servidor)', 'Confirme que o cron do servidor chama wp-cron.php a cada 5–15 minutos.' );
		} else {
			$out[] = self::c( 'cron', 'Tarefas agendadas (cron)', 'warn', 'Eventos agendados, mas dependem de visitas ao site', 'Em sites com pouco acesso, avisos de prazo e o resumo das 07h atrasam. Ideal: define( \'DISABLE_WP_CRON\', true ) e um cron de servidor chamando wp-cron.php a cada 5–15 minutos (veja docs/INSTALL.md).' );
		}

		$v = (array) $e['vault'];
		if ( empty( $v['path'] ) ) {
			$out[] = self::c( 'vault', 'Armazenamento de anexos', 'error', 'Nenhum diretório utilizável', 'Defina CHRONOTASK_VAULT_PATH no wp-config.php ou um caminho em Armazenamento.' );
		} elseif ( 'exposed' === ( $v['web_probe'] ?? '' ) ) {
			$out[] = self::c( 'vault', 'Armazenamento de anexos', 'error', 'O diretório está ACESSÍVEL pela web', 'Bloqueie o acesso no servidor agora ou mova o vault para fora da raiz pública.' );
		} elseif ( 'fallback' === ( $v['source'] ?? '' ) ) {
			$out[] = self::c( 'vault', 'Armazenamento de anexos', 'warn', 'Usando o diretório de fallback dentro de wp-content', 'Funciona (arquivos têm nomes aleatórios e .htaccess), mas o ideal é um diretório FORA da raiz pública. Em Nginx, bloqueie /chronotask-vault-* no servidor.' );
		} elseif ( ! empty( $v['web_exposed'] ) ) {
			$out[] = self::c( 'vault', 'Armazenamento de anexos', 'warn', 'Dentro da raiz pública, protegido por .htaccess', 'Prefira um caminho fora de public_html/www.' );
		} else {
			$out[] = self::c( 'vault', 'Armazenamento de anexos', 'ok', 'Fora da raiz pública' );
		}
		if ( null !== $e['vault_world'] && $e['vault_world'] ) {
			$out[] = self::c( 'vault_perms', 'Permissões do vault', 'warn', 'Diretório legível por "outros" usuários do servidor', 'Em hospedagem compartilhada, ajuste para 0750 (chmod 750).' );
		}
		if ( null !== $e['vault_free'] ) {
			$out[] = $e['vault_free'] < 200 * 1048576
				? self::c( 'disk', 'Espaço em disco do vault', 'warn', self::mb( (int) $e['vault_free'] ) . ' livres', 'Pouco espaço para anexos. Libere espaço ou aumente o plano.' )
				: self::c( 'disk', 'Espaço em disco do vault', 'ok', self::mb( (int) $e['vault_free'] ) . ' livres' );
		}

		$out[] = ( $e['db_pending'] || $e['tables_missing'] )
			? self::c( 'db', 'Banco de dados', 'error', $e['tables_missing'] ? 'Tabelas ausentes: ' . implode( ', ', $e['tables_missing'] ) : 'Migração pendente', 'Desative e reative o plugin para criar/atualizar as tabelas.' )
			: self::c( 'db', 'Banco de dados', 'ok', 'Todas as tabelas presentes e atualizadas' );
		$out[] = $e['roles_ok']
			? self::c( 'roles', 'Papéis e permissões', 'ok', 'Atualizados' )
			: self::c( 'roles', 'Papéis e permissões', 'warn', 'Versão desatualizada', 'Recarregue qualquer página do site; eles são recriados automaticamente.' );
		if ( $e['debug_display'] ) {
			$out[] = self::c( 'debug', 'Modo de depuração', 'warn', 'WP_DEBUG exibindo erros na tela', 'Em produção, use WP_DEBUG_DISPLAY false. Mensagens de erro podem revelar caminhos do servidor.' );
		}
		if ( '' !== $e['open_basedir'] ) {
			$out[] = self::c( 'basedir', 'open_basedir', 'ok', 'Ativo (tratado automaticamente pelo vault)' );
		}
		return $out;
	}

	public static function summary( array $checks ): array {
		$n = array( 'ok' => 0, 'warn' => 0, 'error' => 0 );
		foreach ( $checks as $c ) {
			$n[ $c['status'] ]++;
		}
		return $n;
	}
}
