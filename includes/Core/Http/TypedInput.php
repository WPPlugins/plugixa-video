<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request data handed to a hook is cleaned FIRST, by the type its owner declared.
 *
 * Add-ons used to receive the raw request (or the whole WP_REST_Request) in a filter and sanitise
 * their own fields inside it. WordPress.org flags that shape whatever the listener does: the hook
 * is public, so anything hooked there sees what the client sent. Now an add-on declares each field
 * it reads and its type, and only those fields, cleaned, reach the hook.
 */
final class TypedInput {

	/**
	 * Types: 'int', 'int[]', 'text', 'textarea', 'url', 'secret' (a password kept as typed, control
	 * characters and invalid UTF-8 removed, 100 characters), or a callable that sanitises the value.
	 *
	 * @param array<string, mixed>                  $raw   As the client sent it.
	 * @param array<string, string|callable(mixed): mixed> $types field => type.
	 * @return array<string, mixed> Only the declared fields that were sent, cleaned.
	 */
	public static function clean( array $raw, array $types ): array {
		$clean = array();

		foreach ( $types as $field => $type ) {
			if ( ! is_string( $field ) || ! array_key_exists( $field, $raw ) ) {
				continue;
			}
			$clean[ $field ] = self::one( $raw[ $field ], $type );
		}

		return $clean;
	}

	private static function one( mixed $value, mixed $type ): mixed {
		if ( is_callable( $type ) ) {
			return $type( $value );
		}

		$scalar = is_scalar( $value ) ? (string) $value : '';

		return match ( $type ) {
			'int'      => absint( $scalar ),
			'int[]'    => array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : array() ) ) ),
			'textarea' => sanitize_textarea_field( $scalar ),
			'url'      => esc_url_raw( $scalar, array( 'https', 'http' ) ),
			'secret'   => mb_substr( trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_check_invalid_utf8( $scalar ) ) ), 0, 100 ),
			default    => sanitize_text_field( $scalar ),
		};
	}
}
