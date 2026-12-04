<?php
namespace ChronoTask\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Armazenamento seguro de anexos FORA da raiz pública.
 *
 * Ordem de resolução do diretório (primeiro que funcionar vence):
 *   1. constante CHRONOTASK_VAULT_PATH (wp-config.php)
 *   2. option `chronotask_vault_path`  (configurável nas Configurações)
 *   3. dirname( ABSPATH ) . '/chronotask-vault/'   <- padrão recomendado
 *   4. WP_CONTENT_DIR . '/chronotask-vault-<sufixo aleatório>/'  <- fallback (DENTRO da web root)
 *
 * Cada candidato é validado contra open_basedir ANTES de qualquer mkdir()/is_writable(),
 * para não gerar warnings quando o servidor restringe o acesso acima de ABSPATH.
 *
 * O fallback (4) fica dentro da web root; por isso é protegido por .htaccess
 * (Apache 2.2/2.4), web.config (IIS), index.php silencioso, nomes de arquivo
 * aleatórios de 256 bits sem extensão e uma sondagem HTTP que reporta se o
 * diretório está de fato exposto (ex.: Nginx ignora .htaccess).
 *
 * Esta classe NÃO autentica ninguém: quem chama (AttachmentsController) deve
 * validar login, workspace/cliente e visibilidade ANTES de chamar stream().
 */
final class SecureStorage {

	public const OPT_CUSTOM_PATH = 'chronotask_vault_path';
	public const OPT_RESOLVED    = 'chronotask_vault_resolved';
	public const OPT_SUFFIX      = 'chronotask_vault_suffix';
	public const OPT_MAX_MB      = 'chronotask_max_upload_mb';

	public const DEFAULT_MAX_MB = 50;

	private const HTACCESS = "# ChronoTask vault — acesso web proibido\n"
		. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n"
		. "Options -Indexes\n";

	/** Marca o diretório como criado/adotado pelo ChronoTask (só apagamos/escrevemos em diretórios nossos). */
	private const MARKER = '.chronotask-vault';

	private const INDEX_PHP = "<?php\n// Silence is golden.\n";

	private const WEB_CONFIG = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer>"
		. "<authorization><remove users=\"*\" roles=\"\" verbs=\"\" /><add accessType=\"Deny\" users=\"*\" /></authorization>"
		. "</system.webServer></configuration>\n";

	/** Tipos que o navegador pode exibir inline; o resto sempre baixa como attachment. */
	private const INLINE_MIMES = array(
		'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf',
		'video/mp4', 'text/plain',
	);

	/** Extensões aceitas (filtrável em `chronotask_allowed_extensions`). */
	private const ALLOWED_EXTENSIONS = array(
		'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'pdf', 'fig', 'mp4', 'mov', 'zip',
		'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'md', 'psd', 'ai',
	);

	/* ------------------------------------------------------------------ *
	 * Resolução e criação do diretório
	 * ------------------------------------------------------------------ */

	/**
	 * Resolve, cria e protege o vault. Chamado na ativação e pela tela de saúde.
	 *
	 * @return array{path:string,source:string,ok:bool,web_exposed:bool,web_probe:string,attempts:array,warnings:string[],checked_at:int}
	 */
	public static function bootstrap(): array {
		$attempts = array();
		$chosen   = null;

		foreach ( self::candidates() as $cand ) {
			$check = self::try_candidate( $cand['path'] );
			$attempts[] = array(
				'source' => $cand['source'],
				'path'   => $cand['path'],
				'ok'     => $check['ok'],
				'reason' => $check['reason'],
			);
			if ( $check['ok'] ) {
				$chosen = $cand;
				break;
			}
		}

		$warnings = array();
		if ( ! $chosen ) {
			$result = array(
				'path'        => '',
				'source'      => 'none',
				'ok'          => false,
				'web_exposed' => true,
				'web_probe'   => 'n/a',
				'attempts'    => $attempts,
				'warnings'    => array( 'Nenhum diretório de armazenamento pôde ser criado. Defina CHRONOTASK_VAULT_PATH ou um caminho nas Configurações.' ),
				'checked_at'  => time(),
			);
			update_option( self::OPT_RESOLVED, $result, false );
			return $result;
		}

		$path        = $chosen['path'];
		$web_exposed = self::is_inside_web_root( $path );
		$probe       = 'n/a';

		if ( 'fallback' === $chosen['source'] ) {
			$warnings[] = 'Usando diretório de fallback dentro de wp-content (o servidor restringe o acesso acima de ABSPATH). '
				. 'Proteção via .htaccess/web.config; em Nginx adicione uma regra "location ~ /chronotask-vault-.* { deny all; }" '
				. 'ou defina CHRONOTASK_VAULT_PATH para um diretório fora da web root.';
		} elseif ( $web_exposed ) {
			$warnings[] = 'O diretório configurado está dentro da web root. Prefira um caminho fora de public_html/www.';
		}

		if ( $web_exposed ) {
			$probe = self::probe_web_exposure( $path );
			if ( 'exposed' === $probe ) {
				$warnings[] = 'ALERTA: a sondagem HTTP conseguiu ler arquivos do vault. Bloqueie o diretório no servidor imediatamente.';
			}
		}

		$result = array(
			'path'        => $path,
			'source'      => $chosen['source'],
			'ok'          => 'exposed' !== $probe,
			'web_exposed' => $web_exposed,
			'web_probe'   => $probe, // protected | exposed | unknown | n/a
			'attempts'    => $attempts,
			'warnings'    => $warnings,
			'checked_at'  => time(),
		);
		update_option( self::OPT_RESOLVED, $result, false );
		return $result;
	}

	/** Caminho resolvido (com cache em option). Retorna '' se não houver vault utilizável. */
	public static function path(): string {
		$resolved = get_option( self::OPT_RESOLVED );
		if ( is_array( $resolved ) && ! empty( $resolved['path'] ) && is_dir( $resolved['path'] ) && self::open_basedir_allows( $resolved['path'] ) ) {
			return $resolved['path'];
		}
		$resolved = self::bootstrap();
		return (string) $resolved['path'];
	}

	/** Dados para a tela de saúde das Configurações. */
	public static function status(): array {
		$resolved = get_option( self::OPT_RESOLVED );
		return is_array( $resolved ) ? $resolved : self::bootstrap();
	}

	/** @return array<int, array{source:string,path:string}> */
	private static function candidates(): array {
		$list = array();

		if ( defined( 'CHRONOTASK_VAULT_PATH' ) && is_string( CHRONOTASK_VAULT_PATH ) && '' !== CHRONOTASK_VAULT_PATH ) {
			$list[] = array( 'source' => 'constant', 'path' => self::normalize( CHRONOTASK_VAULT_PATH ) );
		}

		$custom = get_option( self::OPT_CUSTOM_PATH );
		if ( is_string( $custom ) && '' !== trim( $custom ) ) {
			$list[] = array( 'source' => 'option', 'path' => self::normalize( $custom ) );
		}

		$list[] = array( 'source' => 'default', 'path' => self::normalize( dirname( rtrim( ABSPATH, '/\\' ) ) . '/chronotask-vault' ) );

		$suffix = get_option( self::OPT_SUFFIX );
		if ( ! is_string( $suffix ) || ! preg_match( '/^[a-f0-9]{16}$/', $suffix ) ) {
			$suffix = bin2hex( random_bytes( 8 ) );
			update_option( self::OPT_SUFFIX, $suffix, false );
		}
		$list[] = array( 'source' => 'fallback', 'path' => self::normalize( WP_CONTENT_DIR . '/chronotask-vault-' . $suffix ) );

		return $list;
	}

	/** @return array{ok:bool,reason:string} */
	private static function try_candidate( string $path ): array {
		if ( ! self::open_basedir_allows( $path ) ) {
			return array( 'ok' => false, 'reason' => 'bloqueado por open_basedir' );
		}
		if ( is_dir( $path ) && ! self::is_ours( $path ) && self::has_entries( $path ) ) {
			return array( 'ok' => false, 'reason' => 'diretório existente, não vazio e não criado pelo ChronoTask (recusado por segurança)' );
		}
		if ( ! self::ensure_dir( $path ) ) {
			return array( 'ok' => false, 'reason' => 'não foi possível criar/gravar o diretório (permissões)' );
		}
		return array( 'ok' => true, 'reason' => 'ok' );
	}

	/** Cria (0750) e protege o diretório. Idempotente. */
	private static function ensure_dir( string $dir ): bool {
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0750, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false;
		}
		if ( ! is_writable( $dir ) ) {
			return false;
		}
		self::write_guard_files( $dir );

		// Prova de escrita real (cobre FS somente leitura / quotas).
		$probe = $dir . '/.write-test-' . bin2hex( random_bytes( 4 ) );
		if ( false === @file_put_contents( $probe, 'ok' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false;
		}
		@unlink( $probe ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return true;
	}

	/** Diretório nosso: tem o marcador, ou o .htaccess de uma instalação anterior do ChronoTask. */
	private static function is_ours( string $dir ): bool {
		if ( file_exists( $dir . '/' . self::MARKER ) ) {
			return true;
		}
		$ht = $dir . '/.htaccess';
		return is_file( $ht ) && false !== strpos( (string) @file_get_contents( $ht, false, null, 0, 512 ), 'ChronoTask vault' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	private static function has_entries( string $dir ): bool {
		foreach ( (array) @scandir( $dir ) as $e ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( '.' !== $e && '..' !== $e ) {
				return true;
			}
		}
		return false;
	}

	private static function write_guard_files( string $dir ): void {
		$files = array(
			'.htaccess'  => self::HTACCESS,
			'index.php'  => self::INDEX_PHP,
			'web.config' => self::WEB_CONFIG,
		);
		$files[ self::MARKER ] = 'ChronoTask vault — não apague este arquivo (ele autoriza a limpeza segura na desinstalação).' . "\n";
		foreach ( $files as $name => $content ) {
			$file = $dir . '/' . $name;
			if ( ! file_exists( $file ) ) {
				@file_put_contents( $file, $content ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
	}

	/* ------------------------------------------------------------------ *
	 * open_basedir / web root
	 * ------------------------------------------------------------------ */

	/** true se $path está dentro de algum diretório permitido por open_basedir (ou se não há restrição). */
	public static function open_basedir_allows( string $path ): bool {
		$setting = (string) ini_get( 'open_basedir' );
		if ( '' === trim( $setting ) ) {
			return true;
		}
		$target = self::resolve_existing_prefix( $path );
		foreach ( explode( PATH_SEPARATOR, $setting ) as $allowed ) {
			$allowed = trim( $allowed );
			if ( '' === $allowed ) {
				continue;
			}
			$real = realpath( $allowed );
			$base = self::normalize( false !== $real ? $real : $allowed );
			if ( self::is_within( $target, $base ) ) {
				return true;
			}
		}
		return false;
	}

	/** Resolve symlinks do trecho existente do caminho e anexa o restante (que ainda não existe). */
	private static function resolve_existing_prefix( string $path ): string {
		$path = self::normalize( $path );
		$tail = array();
		$cur  = $path;
		// realpath()/file_exists() sob open_basedir podem emitir warning; usamos @ de propósito.
		while ( '' !== $cur && '/' !== $cur && false === @realpath( $cur ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			array_unshift( $tail, basename( $cur ) );
			$parent = dirname( $cur );
			if ( $parent === $cur ) {
				break;
			}
			$cur = $parent;
		}
		$real = @realpath( $cur ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$base = false !== $real ? self::normalize( $real ) : $cur;
		return $tail ? rtrim( $base, '/' ) . '/' . implode( '/', $tail ) : $base;
	}

	public static function is_inside_web_root( string $path ): bool {
		$roots = array( self::normalize( rtrim( ABSPATH, '/\\' ) ) );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$roots[] = self::normalize( $_SERVER['DOCUMENT_ROOT'] ); // phpcs:ignore WordPress.Security
		}
		$target = self::resolve_existing_prefix( $path );
		foreach ( $roots as $root ) {
			if ( self::is_within( $target, $root ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sonda HTTP: grava um arquivo-isca no vault e tenta lê-lo pela URL pública.
	 * Só faz sentido para diretórios dentro de WP_CONTENT_DIR (mapeáveis para content_url()).
	 *
	 * @return string protected|exposed|unknown
	 */
	private static function probe_web_exposure( string $path ): string {
		if ( ! function_exists( 'wp_remote_get' ) || ! defined( 'WP_CONTENT_DIR' ) ) {
			return 'unknown';
		}
		$content = self::normalize( WP_CONTENT_DIR );
		if ( ! self::is_within( self::normalize( $path ), $content ) ) {
			return 'unknown';
		}
		$relative = ltrim( substr( self::normalize( $path ), strlen( $content ) ), '/' );
		$name     = '.probe-' . bin2hex( random_bytes( 6 ) ) . '.txt';
		if ( false === @file_put_contents( $path . '/' . $name, 'chronotask-probe' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return 'unknown';
		}
		$url      = content_url( $relative . '/' . $name );
		$response = wp_remote_get( $url, array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => false ) );
		@unlink( $path . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		if ( is_wp_error( $response ) ) {
			return 'unknown';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( 200 === $code && false !== strpos( $body, 'chronotask-probe' ) ) {
			return 'exposed';
		}
		return in_array( $code, array( 401, 403, 404 ), true ) ? 'protected' : 'unknown';
	}

	/* ------------------------------------------------------------------ *
	 * Upload / download
	 * ------------------------------------------------------------------ */

	public static function max_bytes(): int {
		$mb = (int) get_option( self::OPT_MAX_MB, self::DEFAULT_MAX_MB );
		$mb = max( 1, min( 50, $mb ?: self::DEFAULT_MAX_MB ) ); // teto rígido de 50MB (spec)
		return $mb * 1024 * 1024;
	}

	/**
	 * Move um arquivo enviado para o vault com nome anonimizado.
	 *
	 * @param string $tmp_path      Caminho temporário (ex.: $_FILES['x']['tmp_name']).
	 * @param string $original_name Nome original (vira apenas metadado no banco).
	 * @param int    $task_id       ID da tarefa à qual o hash fica vinculado.
	 * @return array{stored_hash:string,original_name:string,mime_type:string,file_size:int}|\WP_Error
	 */
	public static function store( string $tmp_path, string $original_name, int $task_id ) {
		$vault = self::path();
		if ( '' === $vault ) {
			return new \WP_Error( 'ct_vault_unavailable', 'Armazenamento seguro indisponível.', array( 'status' => 500 ) );
		}
		if ( ! is_file( $tmp_path ) ) {
			return new \WP_Error( 'ct_upload_missing', 'Arquivo temporário não encontrado.', array( 'status' => 400 ) );
		}

		$size = (int) filesize( $tmp_path );
		if ( $size <= 0 || $size > self::max_bytes() ) {
			return new \WP_Error( 'ct_upload_size', 'Tamanho de arquivo inválido ou acima do limite.', array( 'status' => 413 ) );
		}

		$clean_name = self::clean_original_name( $original_name );
		$ext        = strtolower( pathinfo( $clean_name, PATHINFO_EXTENSION ) );
		$allowed    = (array) apply_filters( 'chronotask_allowed_extensions', self::ALLOWED_EXTENSIONS );
		if ( ! in_array( $ext, $allowed, true ) ) {
			return new \WP_Error( 'ct_upload_type', 'Tipo de arquivo não permitido.', array( 'status' => 415 ) );
		}

		$mime = 'application/octet-stream';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$detected = finfo_file( $finfo, $tmp_path );
				finfo_close( $finfo );
				if ( is_string( $detected ) && preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $detected ) ) {
					$mime = strtolower( $detected );
				}
			}
		}

		// Hash aleatório de 256 bits, amarrado ao ID da tarefa e ao salt do site.
		$hash = hash_hmac( 'sha256', $task_id . '|' . bin2hex( random_bytes( 32 ) ) . '|' . microtime( true ), wp_salt( 'auth' ) );
		$dest = self::file_path( $hash );
		$dir  = dirname( $dest );

		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0750, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new \WP_Error( 'ct_upload_dir', 'Não foi possível criar o subdiretório do vault.', array( 'status' => 500 ) );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', self::INDEX_PHP ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$moved = is_uploaded_file( $tmp_path )
			? @move_uploaded_file( $tmp_path, $dest ) // phpcs:ignore WordPress.PHP.NoSilencedErrors
			: @rename( $tmp_path, $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $moved && ! is_uploaded_file( $tmp_path ) ) {
			$moved = @copy( $tmp_path, $dest ) && @unlink( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		if ( ! $moved ) {
			return new \WP_Error( 'ct_upload_move', 'Falha ao gravar o arquivo no vault.', array( 'status' => 500 ) );
		}
		@chmod( $dest, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		return array(
			'stored_hash'   => $hash,
			'original_name' => $clean_name,
			'mime_type'     => $mime,
			'file_size'     => $size,
		);
	}

	/**
	 * Envia o arquivo ao navegador em streaming (suporta Range para vídeo).
	 * O chamador DEVE ter validado autenticação e permissão antes.
	 *
	 * @param int $cache_seconds >0 permite cache privado (ex.: avatares); 0 = sem cache.
	 * @return true|\WP_Error  Em sucesso o conteúdo já foi enviado; chame exit em seguida.
	 */
	public static function stream( string $hash, string $original_name, string $mime, bool $inline = false, int $cache_seconds = 0 ) {
		if ( ! self::is_valid_hash( $hash ) ) {
			return new \WP_Error( 'ct_bad_hash', 'Identificador inválido.', array( 'status' => 400 ) );
		}
		$file = self::file_path( $hash );
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return new \WP_Error( 'ct_not_found', 'Arquivo não encontrado.', array( 'status' => 404 ) );
		}

		$size  = (int) filesize( $file );
		$start = 0;
		$end   = $size - 1;
		$code  = 200;

		if ( ! empty( $_SERVER['HTTP_RANGE'] ) && preg_match( '/^bytes=(\d*)-(\d*)$/', (string) $_SERVER['HTTP_RANGE'], $m ) ) { // phpcs:ignore WordPress.Security
			if ( '' !== $m[1] ) {
				$start = (int) $m[1];
				$end   = '' !== $m[2] ? min( (int) $m[2], $size - 1 ) : $size - 1;
			} elseif ( '' !== $m[2] ) {
				$start = max( 0, $size - (int) $m[2] );
			}
			if ( $start > $end || $start >= $size ) {
				return new \WP_Error( 'ct_range', 'Intervalo inválido.', array( 'status' => 416 ) );
			}
			$code = 206;
		}

		$safe_inline = $inline && in_array( strtolower( $mime ), self::INLINE_MIMES, true );
		$name        = self::clean_original_name( $original_name );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		if ( $cache_seconds > 0 ) {
			header( 'Cache-Control: private, max-age=' . $cache_seconds ); // só cache do navegador do usuário (nunca proxies)
		} else {
			nocache_headers();
		}
		status_header( $code );
		header( 'Content-Type: ' . ( $safe_inline ? $mime : 'application/octet-stream' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		header( sprintf(
			"Content-Disposition: %s; filename=\"%s\"; filename*=UTF-8''%s",
			$safe_inline ? 'inline' : 'attachment',
			addcslashes( preg_replace( '/[^\x20-\x7E]/', '_', $name ), '"\\' ),
			rawurlencode( $name )
		) );
		if ( 206 === $code ) {
			header( "Content-Range: bytes {$start}-{$end}/{$size}" );
		}

		$fh = fopen( $file, 'rb' );
		if ( ! $fh ) {
			return new \WP_Error( 'ct_read', 'Falha ao ler o arquivo.', array( 'status' => 500 ) );
		}
		fseek( $fh, $start );
		$remaining = $end - $start + 1;
		while ( $remaining > 0 && ! feof( $fh ) ) {
			$chunk = fread( $fh, min( 8192 * 8, $remaining ) );
			if ( false === $chunk ) {
				break;
			}
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput
			$remaining -= strlen( $chunk );
			flush();
		}
		fclose( $fh );
		return true;
	}

	public static function delete( string $hash ): bool {
		if ( ! self::is_valid_hash( $hash ) ) {
			return false;
		}
		$file = self::file_path( $hash );
		return is_file( $file ) && @unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	public static function exists( string $hash ): bool {
		return self::is_valid_hash( $hash ) && is_file( self::file_path( $hash ) );
	}

	/**
	 * Remove SOMENTE o que o ChronoTask criou no vault: arquivos-hash (64 hex) em subpastas de 2 hex e os
	 * arquivos de proteção. Nunca apaga recursivamente, nunca segue links simbólicos e ignora qualquer coisa
	 * estranha (se o administrador apontou o vault para uma pasta errada, nada de terceiros é tocado).
	 */
	public static function purge(): void {
		$resolved = get_option( self::OPT_RESOLVED );
		$path     = is_array( $resolved ) ? (string) ( $resolved['path'] ?? '' ) : '';
		if ( '' === $path || ! is_dir( $path ) || is_link( $path ) || ! self::is_ours( $path ) ) {
			return;
		}
		foreach ( (array) scandir( $path ) as $entry ) {
			$full = $path . '/' . $entry;
			if ( is_link( $full ) ) {
				continue;
			}
			if ( is_dir( $full ) && preg_match( '/^[a-f0-9]{2}$/', $entry ) ) {
				foreach ( (array) scandir( $full ) as $f ) {
					if ( ( preg_match( '/^[a-f0-9]{64}$/', $f ) || 'index.php' === $f ) && is_file( $full . '/' . $f ) && ! is_link( $full . '/' . $f ) ) {
						@unlink( $full . '/' . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
					}
				}
				@rmdir( $full ); // só remove se ficou vazia // phpcs:ignore WordPress.PHP.NoSilencedErrors
			} elseif ( in_array( $entry, array( '.htaccess', 'index.php', 'web.config', self::MARKER ), true ) && is_file( $full ) ) {
				@unlink( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
		@rmdir( $path ); // só remove se ficou vazio // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */

	public static function is_valid_hash( string $hash ): bool {
		return (bool) preg_match( '/^[a-f0-9]{64}$/', $hash );
	}

	/** vault/ab/cd/<hash> — sharding evita diretórios com milhares de arquivos. */
	private static function file_path( string $hash ): string {
		return self::path() . '/' . substr( $hash, 0, 2 ) . '/' . $hash;
	}

	private static function clean_original_name( string $name ): string {
		$name = wp_basename( str_replace( "\0", '', $name ) );
		$name = preg_replace( '/[\x00-\x1F\x7F]/u', '', $name ) ?? '';
		$name = trim( $name );
		if ( '' === $name || '.' === $name[0] ) {
			$name = 'arquivo' . ( '' !== $name ? $name : '' );
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 200 ) : substr( $name, 0, 200 );
	}

	private static function normalize( string $path ): string {
		$path = str_replace( '\\', '/', $path );
		$path = preg_replace( '#/+#', '/', $path ) ?? $path;
		return '/' === $path ? $path : rtrim( $path, '/' );
	}

	private static function is_within( string $path, string $base ): bool {
		$path = self::normalize( $path );
		$base = self::normalize( $base );
		return $path === $base || 0 === strpos( $path . '/', rtrim( $base, '/' ) . '/' );
	}
}
