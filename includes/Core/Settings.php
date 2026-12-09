<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's settings: one option, extended by modules through filters.
 *
 * Core owns only the keys every module needs. A module that adds a key contributes its default
 * through `plugixa_video_settings_defaults` and its sanitizer through Settings::add_sanitizer();
 * keys no current module claims are kept as stored, so removing a module never erases its settings.
 */
final class Settings {

	public const OPTION = 'plugixa_video_settings';

	/**
	 * How wide the player and views render inside the theme: the full width of its container
	 * (alignfull), the theme's wide width (alignwide), or its content width.
	 */
	public const LAYOUT_WIDTHS = array( 'full', 'wide', 'content' );

	/**
	 * How the views look: following the theme's page colour, or always light or dark.
	 */
	public const APPEARANCES = array( 'auto', 'light', 'dark' );

	/**
	 * The player's colour until the owner picks one. player.css holds the same value.
	 */
	public const DEFAULT_BRAND = '#e11d48';

	/**
	 * Each module's sanitizer for the keys it owns, by owner.
	 *
	 * A registry Core calls directly, not a filter: the raw input is handed only to the plugin's
	 * own sanitizers, never to whatever else attaches to a public hook.
	 *
	 * @var array<string, callable(array<string, mixed>, array<string, mixed>): array<string, mixed>>
	 */
	private static array $sanitizers = array();

	/**
	 * Register the sanitizer for the keys a module owns. It receives the sanitized settings so far
	 * and the raw input, and returns the settings with its own keys added. Registering the same
	 * owner again replaces its sanitizer.
	 *
	 * @param string                                                                     $owner     The owning module.
	 * @param callable(array<string, mixed>, array<string, mixed>): array<string, mixed> $sanitizer
	 */
	public static function add_sanitizer( string $owner, callable $sanitizer ): void {
		self::$sanitizers[ $owner ] = $sanitizer;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		/**
		 * Filter the plugin's default settings.
		 *
		 * @param array<string, mixed> $defaults Defaults keyed by setting.
		 */
		return (array) apply_filters(
			'plugixa_video_settings_defaults',
			array(
				'resume_playback'    => true,
				'layout_width'       => 'full',
				'brand_color'        => self::DEFAULT_BRAND,
				'appearance'         => 'auto',
				'video_layout'       => 'standard',
				'design'             => array(
					'preset'    => 'theme',
					'overrides' => array(),
				),
				'browse_page'        => 0,
				'library_page'       => 0,
				Uninstaller::SETTING => false,
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		return array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) );
	}

	public static function get( string $key, mixed $default = null ): mixed {
		return self::all()[ $key ] ?? $default;
	}

	/**
	 * @param array<string, mixed> $input Raw input, merged over what is stored.
	 * @return array<string, mixed> What was saved.
	 */
	public static function save( array $input ): array {
		$settings = self::keep_unclaimed( self::sanitize( array_merge( self::all(), $input ) ) );

		update_option( self::OPTION, $settings );

		/**
		 * Fires after the settings were saved.
		 *
		 * @param array<string, mixed> $settings The saved settings.
		 */
		do_action( 'plugixa_video_settings_saved', $settings );

		return $settings;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$width    = sanitize_key( (string) ( $input['layout_width'] ?? 'full' ) );
		$look     = sanitize_key( (string) ( $input['appearance'] ?? 'auto' ) );

		$clean = array(
			'appearance'         => in_array( $look, self::APPEARANCES, true ) ? $look : 'auto',
			'resume_playback'    => true === rest_sanitize_boolean( $input['resume_playback'] ?? true ),
			'layout_width'       => in_array( $width, self::LAYOUT_WIDTHS, true ) ? $width : 'full',
			'brand_color'        => strtolower( (string) ( sanitize_hex_color( (string) ( $input['brand_color'] ?? '' ) ) ?: self::DEFAULT_BRAND ) ),
			'browse_page'        => self::page_id( $input['browse_page'] ?? 0 ),
			'library_page'       => self::page_id( $input['library_page'] ?? 0 ),
			Uninstaller::SETTING => true === rest_sanitize_boolean( $input[ Uninstaller::SETTING ] ?? false ),
		);

		foreach ( self::$sanitizers as $sanitizer ) {
			$clean = (array) $sanitizer( $clean, $input );
		}

		return $clean;
	}

	/**
	 * The permalink of an assigned page (spec §5: "page assignment"), or '' when none is set.
	 *
	 * @param string $key browse_page|library_page.
	 */
	public static function page_url( string $key ): string {
		$id  = (int) self::get( $key, 0 );
		$url = $id > 0 ? get_permalink( $id ) : false;

		return is_string( $url ) ? $url : '';
	}

	/**
	 * A published page id, or 0.
	 */
	private static function page_id( mixed $value ): int {
		$id = absint( $value );

		return $id > 0 && 'page' === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * @param array<string, mixed> $clean
	 * @return array<string, mixed>
	 */
	private static function keep_unclaimed( array $clean ): array {
		foreach ( (array) get_option( self::OPTION, array() ) as $key => $value ) {
			if ( ! array_key_exists( $key, $clean ) ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}
}
