<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Security\Markup;
use PlugixaVideo\Core\Settings;
use PlugixaVideo\Modules\Player\Strings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The browsing views (spec §5.1 key screens), each a shortcode that prints an empty, sized mount
 * point the public app fills from `plvx/v1`:
 *
 *   [plvx_browse]                 search, filters and category rows
 *   [plvx_channels]               channel grid
 *   [plvx_channel id="12"]        one channel (also shown automatically on its own page)
 *   [plvx_playlist id="34"]       one playlist
 *   [plvx_library]                the member's account area
 *
 * Every view takes `width="full|wide|content"` to override the site's layout setting.
 *
 * Nothing user-specific is rendered server-side, so every page stays cacheable.
 */
final class Views {

	public const SHORTCODES = array(
		'plvx_browse'   => 'browse',
		'plvx_channels' => 'channels',
		'plvx_channel'  => 'channel',
		'plvx_playlist' => 'playlist',
		'plvx_library'  => 'library',
	);

	/**
	 * Every view shortcode, with those add-ons bring.
	 *
	 * @return array<string, string> tag => view.
	 */
	public static function shortcodes(): array {
		/**
		 * Filter the view shortcodes: tag => view name (the public app must know the view).
		 *
		 * @param array<string, string> $shortcodes
		 */
		return (array) apply_filters( 'plugixa_video_shortcodes', self::SHORTCODES );
	}

	public function register(): void {
		foreach ( self::shortcodes() as $tag => $view ) {
			add_shortcode(
				$tag,
				function ( array|string $atts = array() ) use ( $tag, $view ): string {
					$atts = shortcode_atts(
						array(
							'id'    => '0',
							'width' => '',
						),
						is_array( $atts ) ? $atts : array(),
						$tag
					);

					return wp_kses( $this->mount( $view, absint( $atts['id'] ), (string) $atts['width'] ), Markup::view_tags() );
				}
			);
		}
	}

	/**
	 * @param string               $width      full|wide|content; '' follows the site setting.
	 * @param array<string, mixed> $options    A block's settings for the public app.
	 * @param string               $appearance auto|light|dark to differ from the site; '' follows it.
	 */
	public function mount( string $view, int $id = 0, string $width = '', array $options = array(), string $appearance = '' ): string {
		PublicAssets::enqueue();

		$appearance = '' !== $appearance ? $appearance : DesignTokens::page_appearance();

		return sprintf(
			'<div class="plvx-root plvx-view %4$s" data-plvx-view="%1$s" data-plvx-id="%2$d" data-plvx-appearance="%5$s"%7$s><div class="plvx-skeleton plvx-skeleton--%1$s" aria-busy="true"><span class="plvx-sr-only">%3$s</span>%6$s</div></div>',
			esc_attr( $view ),
			$id,
			esc_html( Strings::all()['loading_page'] ),
			esc_attr( Layout::align_class( $width ) ),
			esc_attr( $appearance ),
			self::skeleton_blocks( $view ), // Fixed markup, no data.
			array() !== $options ? ' data-plvx-options="' . esc_attr( (string) wp_json_encode( $options ) ) . '"' : ''
		);
	}

	/**
	 * Placeholders shaped like the view that replaces them, so the page below does not jump.
	 */
	private static function skeleton_blocks( string $view ): string {
		$cards = str_repeat( '<i class="plvx-sk-card"></i>', 4 );

		/**
		 * Filter the placeholder of an add-on's view ('' keeps the default).
		 *
		 * @param string $html
		 * @param string $view
		 */
		$custom = Markup::skeleton( (string) apply_filters( 'plugixa_video_view_skeleton', '', $view ) );
		if ( '' !== $custom ) {
			return $custom;
		}

		switch ( $view ) {
			case 'hero':
				return '<i class="plvx-sk-hero"></i>';
			case 'browse':
				return '<i class="plvx-sk-bar"></i><i class="plvx-sk-hero"></i><div class="plvx-sk-cards">' . $cards . '</div>';
			case 'channel':
				return '<i class="plvx-sk-banner"></i><i class="plvx-sk-line"></i><div class="plvx-sk-cards">' . $cards . '</div>';
			case 'watch':
			case 'video-details':
				return '<i class="plvx-sk-line"></i><i class="plvx-sk-bar"></i><i class="plvx-sk-line"></i>';
			default:
				return '<div class="plvx-sk-cards">' . $cards . '</div>';
		}
	}
}
