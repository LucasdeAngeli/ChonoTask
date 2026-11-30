<?php
namespace ChronoTask\Database;

defined( 'ABSPATH' ) || exit;

/** Base fina sobre $wpdb: tudo que recebe entrada externa passa por prepare()/formatos. */
abstract class BaseRepository {

	protected function db(): \wpdb {
		global $wpdb;
		return $wpdb;
	}

	protected function t( string $name ): string {
		return Schema::table( $name );
	}

	protected function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Placeholders para IN(): ids inteiros => "%d,%d,%d".
	 *
	 * @param int[] $ids
	 */
	protected function in_ints( array $ids ): string {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * @param string $sql Query com placeholders.
	 * @param array  $args
	 * @return array<int, array<string,mixed>>
	 */
	protected function rows( string $sql, array $args = array() ): array {
		$db  = $this->db();
		$sql = $args ? $db->prepare( $sql, ...$args ) : $sql; // phpcs:ignore WordPress.DB
		return (array) $db->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	protected function row( string $sql, array $args = array() ): ?array {
		$rows = $this->rows( $sql, $args );
		return $rows[0] ?? null;
	}

	protected function var( string $sql, array $args = array() ) {
		$db  = $this->db();
		$sql = $args ? $db->prepare( $sql, ...$args ) : $sql; // phpcs:ignore WordPress.DB
		return $db->get_var( $sql ); // phpcs:ignore WordPress.DB
	}

	/** Aceita 'YYYY-MM-DD' ou 'YYYY-MM-DD HH:MM[:SS]'; devolve datetime MySQL ou null. */
	public static function sanitize_datetime( $value ): ?string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		$value = trim( str_replace( 'T', ' ', $value ) );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return sprintf( '%s-%s-%s %02d:%02d:%02d', $m[1], $m[2], $m[3], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0 );
	}
}
