<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one place a URL is trusted because of where it points.
 *
 * Comparing only the host (what `wp_validate_redirect()` does too) lets `http://` through, and any
 * port, and a user name in front of the host. Both questions the plugin asks go through here:
 *
 * - same_site(): "a page on this site", matching home_url() in scheme, host, port and path;
 * - on_host():   "a file on this known service" (a thumbnail CDN, the Bunny pull zone), https,
 *                the exact host, its default port, no credentials.
 *
 * Each returns the URL REBUILT from the parts it checked, or null. SiteUrlTest fails on any other
 * host comparison in the plugin.
 */
final class SiteUrl {

	/**
	 * @param string $url As it was given.
	 * @return string The checked URL, or home_url( '/' ).
	 */
	public static function same_site( string $url ): string {
		return self::check( $url ) ?? home_url( '/' );
	}

	/**
	 * The checked page of this site, query and fragment dropped, or null.
	 */
	public static function check( string $url ): ?string {
		$given = self::parse( $url );
		$home  = wp_parse_url( home_url( '/' ) );

		if ( null === $given || ! is_array( $home ) ) {
			return null;
		}

		if (
			strtolower( (string) ( $home['scheme'] ?? '' ) ) !== $given['scheme']
			|| strtolower( (string) ( $home['host'] ?? '' ) ) !== $given['host']
			|| self::port( $given ) !== self::port( $home )
		) {
			return null;
		}

		$path = $given['path'];
		$base = rtrim( (string) ( $home['path'] ?? '' ), '/' ) . '/';

		// "/shop" is the site at "/shop/"; "/shopping" is not; "/shop/../x" is not under it at all.
		if ( ( $path . '/' !== $base && ! str_starts_with( $path, $base ) ) || self::climbs( $path ) ) {
			return null;
		}

		$port = isset( $home['port'] ) ? ':' . (int) $home['port'] : '';

		return esc_url_raw( $given['scheme'] . '://' . $given['host'] . $port . $path );
	}

	/**
	 * An https URL on one of `$hosts` (exact, lower-case), on the default port, with no credentials.
	 * Returned rebuilt with its path and query, or null.
	 *
	 * @param string[] $hosts
	 */
	public static function on_host( string $url, array $hosts ): ?string {
		$given = self::parse( $url );
		$hosts = array_filter( array_map( 'strtolower', $hosts ) );

		if (
			null === $given
			|| 'https' !== $given['scheme']
			|| ! in_array( $given['host'], $hosts, true )
			|| 443 !== self::port( $given )
			|| self::climbs( $given['path'] )
		) {
			return null;
		}

		$query = '' !== $given['query'] ? '?' . $given['query'] : '';

		return esc_url_raw( 'https://' . $given['host'] . $given['path'] . $query, array( 'https' ) );
	}

	/**
	 * @return array{scheme:string, host:string, port:int|null, path:string, query:string}|null
	 */
	private static function parse( string $url ): ?array {
		$url = trim( $url );

		// A backslash is a slash to a browser and not to wp_parse_url(), and a control character
		// can split what the two of them think the host is. Neither belongs in an address.
		if ( '' === $url || preg_match( '/[\\\\\x00-\x20]/', $url ) ) {
			return null;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || '' === (string) ( $parts['host'] ?? '' ) ) {
			return null;
		}

		$path = (string) ( $parts['path'] ?? '' );

		return array(
			'scheme' => strtolower( (string) ( $parts['scheme'] ?? '' ) ),
			'host'   => strtolower( (string) $parts['host'] ),
			'port'   => isset( $parts['port'] ) ? (int) $parts['port'] : null,
			'path'   => '' === $path ? '/' : $path,
			'query'  => (string) ( $parts['query'] ?? '' ),
		);
	}

	private static function climbs( string $path ): bool {
		return 1 === preg_match( '#(^|/)\.\.?(/|$)#', $path );
	}

	/**
	 * The port, with the scheme's default filled in, so `https://site/` and `https://site:443/` agree.
	 *
	 * @param array<string, mixed> $parts
	 */
	private static function port( array $parts ): int {
		if ( isset( $parts['port'] ) ) {
			return (int) $parts['port'];
		}

		return 'http' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) ? 80 : 443;
	}
}
