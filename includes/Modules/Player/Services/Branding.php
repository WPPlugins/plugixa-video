<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Readable text on the site's brand colour. DesignTokens prints the colour itself.
 *
 * The owner picks any colour, so the text and icons drawn on it cannot stay white: on yellow they
 * would disappear. `--plvx-on-brand` carries whichever of white or near-black reads better.
 */
final class Branding {

	private const LIGHT = '#ffffff';

	private const DARK = '#111111';

	/**
	 * White or near-black, whichever has the higher WCAG contrast on the colour.
	 *
	 * @param string $hex A valid #rgb or #rrggbb colour.
	 */
	public static function text_on( string $hex ): string {
		$background = self::luminance( $hex );

		$on_light = ( self::luminance( self::LIGHT ) + 0.05 ) / ( $background + 0.05 );
		$on_dark  = ( $background + 0.05 ) / ( self::luminance( self::DARK ) + 0.05 );

		return $on_light >= $on_dark ? self::LIGHT : self::DARK;
	}

	/**
	 * WCAG relative luminance, 0 (black) to 1 (white).
	 */
	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$linear = static function ( string $pair ): float {
			$value = hexdec( $pair ) / 255;

			return $value <= 0.03928 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
		};

		return 0.2126 * $linear( substr( $hex, 0, 2 ) ) + 0.7152 * $linear( substr( $hex, 2, 2 ) ) + 0.0722 * $linear( substr( $hex, 4, 2 ) );
	}
}
