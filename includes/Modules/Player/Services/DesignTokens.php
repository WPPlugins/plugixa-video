<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The look of the public player and views, as CSS custom properties.
 *
 * A look is a preset plus the owner's overrides. Every value is checked against a short list of
 * forms and rebuilt from what matched, so nothing the owner, a preset file or an import supplies
 * can reach the stylesheet as raw CSS.
 *
 * A value is one of: a colour (#hex or rgb()), `theme:<slug>` for a colour of the active theme's
 * palette (so it follows Global Styles and style variations), a pixel length, or a font choice.
 */
final class DesignTokens {

	public const DEFAULT_PRESET = 'theme';

	/** A colour that needs readable text calculated on top of it: no transparency. */
	private const SOLID = 'solid';

	private const COLOR = 'color';

	private const FONT = 'font';

	/** Token => array( kind, minimum px, maximum px ) for lengths. */
	private const LENGTHS = array(
		'radius'    => array( 0, 40 ),
		'radius-sm' => array( 0, 24 ),
		'gap'       => array( 4, 48 ),
	);

	private const SCHEME_TOKENS = array( 'page', 'text', 'surface', 'surface-strong', 'line', 'muted', 'panel', 'panel-text' );

	private const FONTS = array(
		'inherit' => 'inherit',
		'system'  => "system-ui,-apple-system,'Segoe UI',Roboto,sans-serif",
		'serif'   => "Georgia,'Times New Roman',serif",
	);

	/**
	 * Every token an owner or preset may set, with the kind of value it takes.
	 *
	 * @return array<string, string>
	 */
	public static function tokens(): array {
		$tokens = array(
			'brand'           => self::SOLID,
			'player-bg'       => self::COLOR,
			'player-text'     => self::COLOR,
			'progress'        => self::COLOR,
			'progress-buffer' => self::COLOR,
			'font'            => self::FONT,
		);

		foreach ( self::SCHEME_TOKENS as $token ) {
			$tokens[ 'light-' . $token ] = self::COLOR;
			$tokens[ 'dark-' . $token ]  = self::COLOR;
		}

		foreach ( array_keys( self::LENGTHS ) as $token ) {
			$tokens[ $token ] = 'length';
		}

		return $tokens;
	}

	/**
	 * The presets on offer, each with a label, an optional appearance and its tokens.
	 *
	 * @return array<string, array{label: string, description: string, appearance: string, tokens: array<string, string>}>
	 */
	public static function presets(): array {
		$presets = array(
			self::DEFAULT_PRESET => array(
				'label'       => __( 'Follow my theme', 'plugixa-video' ),
				'description' => __( 'Uses your theme\'s fonts and page colours.', 'plugixa-video' ),
				'appearance'  => 'auto',
				'tokens'      => array(),
			),
		);

		$labels = array(
			'cinema' => array( __( 'Cinema', 'plugixa-video' ), __( 'Dark and immersive, for films and series.', 'plugixa-video' ) ),
			'studio' => array( __( 'Studio', 'plugixa-video' ), __( 'Clean and light, for tutorials and business video.', 'plugixa-video' ) ),
			'spotlight' => array( __( 'Spotlight', 'plugixa-video' ), __( 'Charcoal with square edges, for shows and channels.', 'plugixa-video' ) ),
			'creator' => array( __( 'Creator', 'plugixa-video' ), __( 'Near-black and violet, for creators and communities.', 'plugixa-video' ) ),
		);

		foreach ( $labels as $id => list( $label, $description ) ) {
			$file = wp_json_file_decode( PLUGIXA_VIDEO_PATH . 'assets/design/presets/' . $id . '.json', array( 'associative' => true ) );

			if ( is_array( $file ) ) {
				$presets[ $id ] = array(
					'label'       => $label,
					'description' => $description,
					'appearance'  => (string) ( $file['appearance'] ?? 'auto' ),
					'tokens'      => (array) ( $file['tokens'] ?? array() ),
				);
			}
		}

		/**
		 * Filter the design presets. Values pass the same checks as the owner's own.
		 *
		 * @param array<string, array<string, mixed>> $presets Presets keyed by id.
		 */
		return (array) apply_filters( 'plugixa_video_design_presets', $presets );
	}

	/**
	 * The rule for the saved look, or '' when it is the look the stylesheet already has.
	 *
	 * @param array<string, mixed>|null $design A design to print instead of the saved one (preview).
	 */
	public static function css( ?array $design = null ): string {
		$values = self::declarations( self::resolve( $design ?? (array) Settings::get( 'design', array() ) ) );

		if ( array() === $values ) {
			return '';
		}

		// `body` outranks the stylesheet's `.plvx-root`, whatever order the two files load in.
		// `.plvx-template` is the page around the blocks, which paints a forced look's page colour.
		return 'body .plvx-root,body .plvx-template,body.plvx-page-dark{' . implode( ';', $values ) . '}';
	}

	/**
	 * The plugin's colours in its own blocks' colour pickers, beside the theme's. Scoped to these
	 * blocks: every other block's picker stays as the theme made it. A block's palette replaces the
	 * theme's inside that block, so the theme's colours are carried along.
	 *
	 * @param \WP_Theme_JSON_Data $data The theme layer.
	 * @param string[]            $blocks Block names.
	 */
	public static function add_block_palette( \WP_Theme_JSON_Data $data, array $blocks ): \WP_Theme_JSON_Data {
		$raw   = $data->get_data();
		$theme = (array) ( $raw['settings']['color']['palette'] ?? array() );

		// Core wraps origins once it has processed a palette.
		$theme = isset( $theme['theme'] ) ? (array) $theme['theme'] : $theme;

		$own = array();
		foreach ( self::palette_tokens() as $slug => list( $name, $color ) ) {
			$own[] = array(
				'slug'  => $slug,
				'name'  => $name,
				'color' => $color,
			);
		}

		$settings = array();
		foreach ( $blocks as $block ) {
			$settings[ $block ] = array( 'color' => array( 'palette' => array_merge( $own, array_values( $theme ) ) ) );
		}

		return $data->update_with(
			array(
				'version'  => 3,
				'settings' => array( 'blocks' => $settings ),
			)
		);
	}

	/**
	 * The brand colour as a real value: a palette entry has to be a colour a picker can draw.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function palette_tokens(): array {
		$design = self::resolve( (array) Settings::get( 'design', array() ) );
		$brand  = self::to_hex_safely( (string) ( $design['brand'] ?? Settings::DEFAULT_BRAND ) );

		return array(
			'plvx-brand' => array( __( 'Video brand', 'plugixa-video' ), '' !== $brand ? $brand : Settings::DEFAULT_BRAND ),
		);
	}

	/**
	 * This runs while theme.json is being read, so it must not ask for the theme's palette: that would
	 * re-enter the filter. A brand set to a theme colour simply offers the default here.
	 */
	private static function to_hex_safely( string $value ): string {
		return str_starts_with( $value, 'theme:' ) ? '' : (string) sanitize_hex_color( $value );
	}

	/**
	 * Register each preset as a block style, so one block can look different from the rest of the
	 * site from the editor's own Styles panel.
	 *
	 * @param string[] $blocks Block names.
	 */
	public static function register_block_styles( array $blocks ): void {
		foreach ( self::presets() as $id => $preset ) {
			if ( self::DEFAULT_PRESET !== $id ) {
				register_block_style(
					$blocks,
					array(
						'name'  => (string) $id,
						'label' => (string) $preset['label'],
					)
				);
			}
		}
	}

	/**
	 * For a block using a preset as its style: load that preset's rule and say which appearance it
	 * wants. '' when the block follows the site.
	 *
	 * @param string $class_name The block's `className` attribute.
	 */
	public static function block_appearance( string $class_name ): string {
		if ( 1 !== preg_match( '/(?:^|\s)is-style-([a-z0-9-]+)/', $class_name, $match ) ) {
			return '';
		}

		$preset = self::presets()[ $match[1] ] ?? null;

		if ( null === $preset || self::DEFAULT_PRESET === $match[1] ) {
			return '';
		}

		$rules = self::declarations( self::clean_tokens( (array) $preset['tokens'] ) );

		if ( array() !== $rules ) {
			$handle = PublicAssets::HANDLE . '-style-' . $match[1];

			if ( ! wp_style_is( $handle, 'registered' ) ) {
				wp_register_style( $handle, false, array(), PLUGIXA_VIDEO_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters -- src-less handle that only carries wp_add_inline_style().
				// Two classes outrank the site-wide `body .plvx-root`.
				wp_add_inline_style( $handle, sprintf( '.is-style-%1$s .plvx-root,.is-style-%1$s.plvx-root{%2$s}', $match[1], implode( ';', $rules ) ) );
			}

			wp_enqueue_style( $handle );
		}

		return (string) $preset['appearance'];
	}

	/**
	 * The look of this page: the site's setting, unless something more specific wants otherwise.
	 */
	public static function page_appearance(): string {
		/**
		 * Filter the appearance of the current page: auto, light or dark.
		 *
		 * @param string $appearance The site's setting.
		 */
		$look = (string) apply_filters( 'plugixa_video_page_appearance', (string) Settings::get( 'appearance', 'auto' ) );

		return in_array( $look, Settings::APPEARANCES, true ) ? $look : 'auto';
	}

	/**
	 * Clean a design for saving: known preset, known tokens, valid values. Anything else is dropped.
	 *
	 * @param mixed $input Raw design.
	 * @return array{preset: string, overrides: array<string, string>}
	 */
	public static function sanitize( mixed $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$preset = sanitize_key( (string) ( $input['preset'] ?? '' ) );

		return array(
			'preset'    => isset( self::presets()[ $preset ] ) ? $preset : self::DEFAULT_PRESET,
			'overrides' => self::clean_tokens( (array) ( $input['overrides'] ?? array() ) ),
		);
	}

	/**
	 * Keep only known tokens with valid values.
	 *
	 * @param array<mixed> $tokens
	 * @return array<string, string>
	 */
	public static function clean_tokens( array $tokens ): array {
		$clean = array();
		$known = self::tokens();

		foreach ( $tokens as $token => $value ) {
			if ( ! is_string( $token ) || ! isset( $known[ $token ] ) || ! is_scalar( $value ) ) {
				continue;
			}

			$value = self::clean_value( $token, $known[ $token ], trim( (string) $value ) );

			if ( '' !== $value ) {
				$clean[ $token ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * What decides each token, strongest first: an override, the owner's brand colour, the preset.
	 *
	 * @param array<string, mixed> $design
	 * @return array<string, string>
	 */
	private static function resolve( array $design ): array {
		// A preview passes the colour it has not saved yet.
		$brand  = strtolower( (string) ( ( $design['brand_color'] ?? '' ) ?: Settings::get( 'brand_color', Settings::DEFAULT_BRAND ) ) );
		$design = self::sanitize( $design );
		$preset = self::presets()[ $design['preset'] ] ?? array();
		$tokens = array_merge( self::clean_tokens( (array) ( $preset['tokens'] ?? array() ) ), $design['overrides'] );

		if ( ! isset( $design['overrides']['brand'] ) && Settings::DEFAULT_BRAND !== $brand && null !== sanitize_hex_color( $brand ) ) {
			$tokens['brand'] = $brand;
		}

		return $tokens;
	}

	/**
	 * @param array<string, string> $tokens
	 * @return string[]
	 */
	private static function declarations( array $tokens ): array {
		$out = array();

		foreach ( $tokens as $token => $value ) {
			$css = self::to_css( $token, $value );

			if ( '' === $css ) {
				continue;
			}

			$out[] = '--plvx-' . $token . ':' . $css;

			if ( 'brand' === $token ) {
				// Text on the colour is only knowable when the colour is. A theme colour resolves here.
				$hex = self::to_hex( $value );
				if ( '' !== $hex ) {
					$out[] = '--plvx-on-brand:' . Branding::text_on( $hex );
				}
			}
		}

		return $out;
	}

	private static function to_css( string $token, string $value ): string {
		if ( 'font' === $token ) {
			if ( isset( self::FONTS[ $value ] ) ) {
				return self::FONTS[ $value ];
			}

			$slug = substr( $value, 6 );

			return in_array( $slug, array_column( self::theme_fonts(), 'slug' ), true ) ? 'var(--wp--preset--font-family--' . $slug . ')' : '';
		}

		if ( isset( self::LENGTHS[ $token ] ) ) {
			return $value . 'px';
		}

		if ( ! str_starts_with( $value, 'theme:' ) ) {
			return $value;
		}

		// A colour the current theme no longer has: fall back to the stylesheet's own value.
		$slug = substr( $value, 6 );

		return isset( self::theme_colors()[ $slug ] ) ? 'var(--wp--preset--color--' . $slug . ')' : '';
	}

	private static function to_hex( string $value ): string {
		if ( str_starts_with( $value, 'theme:' ) ) {
			$value = self::theme_colors()[ substr( $value, 6 ) ] ?? '';
		}

		return (string) sanitize_hex_color( $value );
	}

	private static function clean_value( string $token, string $kind, string $value ): string {
		if ( isset( self::LENGTHS[ $token ] ) ) {
			if ( ! is_numeric( $value ) ) {
				return '';
			}

			list( $min, $max ) = self::LENGTHS[ $token ];

			return (string) max( $min, min( $max, (int) $value ) );
		}

		if ( self::FONT === $kind ) {
			return isset( self::FONTS[ $value ] ) || self::is_theme_value( $value ) ? $value : '';
		}

		if ( self::is_theme_value( $value ) ) {
			return $value;
		}

		$hex = sanitize_hex_color( $value );
		if ( null !== $hex && '' !== $hex ) {
			return strtolower( $hex );
		}

		if ( self::COLOR === $kind && 1 === preg_match( '/^rgba?\(\s*\d{1,3}(\s*,\s*|\s+)\d{1,3}(\s*,\s*|\s+)\d{1,3}(\s*[,\/]\s*(0|1|0?\.\d+))?\s*\)$/', $value ) ) {
			return $value;
		}

		return '';
	}

	private static function is_theme_value( string $value ): bool {
		return 1 === preg_match( '/^theme:[a-z0-9-]+$/', $value );
	}

	/**
	 * The active theme's colours the site actually prints variables for: slug => colour.
	 *
	 * @return array<string, string>
	 */
	public static function theme_colors(): array {
		$palette = (array) wp_get_global_settings( array( 'color', 'palette' ) );
		$colors  = array();

		$origins = array( 'theme', 'custom' );
		if ( wp_get_global_settings( array( 'color', 'defaultPalette' ) ) ) {
			array_unshift( $origins, 'default' );
		}

		foreach ( $origins as $origin ) {
			foreach ( (array) ( $palette[ $origin ] ?? array() ) as $color ) {
				if ( isset( $color['slug'], $color['color'] ) ) {
					$colors[ (string) $color['slug'] ] = (string) $color['color'];
				}
			}
		}

		return $colors;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function theme_fonts(): array {
		$families = (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) );

		return array_merge( (array) ( $families['theme'] ?? array() ), (array) ( $families['custom'] ?? array() ) );
	}
}
