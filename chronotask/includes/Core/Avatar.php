<?php
namespace ChronoTask\Core;

use ChronoTask\Security\PermissionManager;
use ChronoTask\Security\SecureStorage;

defined( 'ABSPATH' ) || exit;

/**
 * Avatares 100% locais (sem Gravatar => nenhum hash de e-mail sai do site, LGPD).
 *  - padrão: iniciais sobre uma cor determinística, como data-URI SVG;
 *  - opcional: foto enviada pelo usuário, reprocessada para 256x256 JPEG (remove EXIF) e guardada no vault,
 *    servida por /chronotask/avatar/{id} (exige login e permissão — nunca por URL pública).
 */
class Avatar {

	public const META_HASH = 'chronotask_avatar_hash';
	public const META_VER  = 'chronotask_avatar_ver';
	public const MAX_BYTES = 2097152; // 2 MB

	/** Cores escuras o bastante para texto branco (contraste >= 4.5:1). */
	private const PALETTE = array( '#4648d4', '#006c49', '#00628d', '#b3261e', '#8a4b00', '#6b3fa0', '#0f6b6b', '#a3365d' );

	public static function initials( string $name ): string {
		$words = preg_split( '/\s+/u', trim( $name ) ) ?: array();
		$out   = '';
		$words = array_values( array_filter( $words ) );
		$pick  = count( $words ) > 1 ? array( $words[0], $words[ count( $words ) - 1 ] ) : $words; // primeiro + último nome
		foreach ( $pick as $w ) {
			$ch = preg_replace( '/[^\p{L}\p{N}]/u', '', $w ) ?? '';
			if ( '' !== $ch ) {
				$out .= mb_strtoupper( mb_substr( $ch, 0, 1 ) );
			}
		}
		return '' !== $out ? $out : '?';
	}

	public static function color( int $user_id ): string {
		return self::PALETTE[ $user_id % count( self::PALETTE ) ];
	}

	/** SVG de iniciais (só letras/números e uma cor da paleta: sem dados arbitrários no markup). */
	public static function initials_svg( string $name, int $user_id ): string {
		$text = htmlspecialchars( self::initials( $name ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="' . self::color( $user_id ) . '"/>'
			. '<text x="32" y="32" dy=".35em" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-size="26" font-weight="700" fill="#fff">' . $text . '</text></svg>';
	}

	public static function url( int $user_id ): string {
		if ( get_user_meta( $user_id, self::META_HASH, true ) ) {
			return Router::url( 'avatar/' . $user_id ) . '?v=' . (int) get_user_meta( $user_id, self::META_VER, true );
		}
		$user = get_userdata( $user_id );
		return 'data:image/svg+xml;base64,' . base64_encode( self::initials_svg( $user ? $user->display_name : '?', $user_id ) );
	}

	/** Serve a foto (rota autenticada). Termina a requisição. */
	public static function serve( int $target_id ): void {
		$viewer = get_current_user_id();
		$hash   = (string) get_user_meta( $target_id, self::META_HASH, true );
		$allowed = $viewer && ( $viewer === $target_id || ( PermissionManager::can( PermissionManager::CAP_ACCESS ) && ! PermissionManager::is_client() ) );
		if ( ! $allowed ) {
			status_header( 403 );
			exit;
		}
		if ( '' === $hash || is_wp_error( SecureStorage::stream( $hash, 'avatar.jpg', 'image/jpeg', true, 3600 ) ) ) {
			status_header( 404 );
		}
		exit;
	}

	/**
	 * Processa e guarda a foto enviada.
	 *
	 * @param array $file Entrada de $_FILES.
	 * @return true|\WP_Error
	 */
	public static function save_upload( int $user_id, array $file ) {
		$tmp = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) || (int) ( $file['error'] ?? 0 ) !== UPLOAD_ERR_OK ) {
			return new \WP_Error( 'ct_avatar_upload', 'Falha no envio da imagem.', array( 'status' => 400 ) );
		}
		if ( (int) $file['size'] > self::MAX_BYTES ) {
			return new \WP_Error( 'ct_avatar_size', 'A imagem deve ter até 2 MB.', array( 'status' => 413 ) );
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return new \WP_Error( 'ct_avatar_type', 'Use uma imagem JPG, PNG ou WebP.', array( 'status' => 415 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return new \WP_Error( 'ct_avatar_process', 'Não foi possível processar a imagem.', array( 'status' => 422 ) );
		}
		$editor->resize( 256, 256, true ); // recorte quadrado
		$editor->set_quality( 85 );
		$out = wp_tempnam( 'ct-avatar' );
		$saved = $editor->save( $out . '.jpg', 'image/jpeg' ); // reencodar descarta EXIF/metadados
		@unlink( $out ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return new \WP_Error( 'ct_avatar_process', 'Não foi possível processar a imagem.', array( 'status' => 422 ) );
		}
		$stored = SecureStorage::store( $saved['path'], 'avatar.jpg', $user_id );
		if ( is_wp_error( $stored ) ) {
			@unlink( $saved['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return $stored;
		}
		self::remove( $user_id );
		update_user_meta( $user_id, self::META_HASH, $stored['stored_hash'] );
		update_user_meta( $user_id, self::META_VER, time() );
		return true;
	}

	public static function remove( int $user_id ): void {
		$old = (string) get_user_meta( $user_id, self::META_HASH, true );
		if ( '' !== $old ) {
			SecureStorage::delete( $old );
		}
		delete_user_meta( $user_id, self::META_HASH );
		delete_user_meta( $user_id, self::META_VER );
	}
}
