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
 * Complete looks for a video site: colours, video page layout and a home page, chosen together.
 *
 * Everything a style makes stays ordinary: the home page is a page of blocks and the colours are a
 * preset, so the owner can change any of it afterwards.
 */
final class SiteStyles {

	/** The page a style built, so applying another style updates it instead of adding pages. */
	public const PAGE_OPTION = 'plugixa_video_home_page';

	public const HOME_TEMPLATE = 'plvx-video-home';

	/**
	 * @return array<string, array{label: string, description: string, preset: string, layout: string, swatch: array<int, string>, content: string}>
	 */
	public static function all(): array {
		$styles = array(
			'marquee'   => array(
				'label'       => __( 'Marquee', 'plugixa-video' ),
				'description' => __( 'Black, with a poster hero, a Top 10 and rows of posters. For films and series.', 'plugixa-video' ),
				'preset'      => 'cinema',
				'layout'      => 'theatre',
				'swatch'      => array( '#000000', '#e50914' ),
				'content'     => self::marquee(),
			),
			'spotlight' => array(
				'label'       => __( 'Spotlight', 'plugixa-video' ),
				'description' => __( 'Charcoal, with a full banner and rows of wide videos. For shows and channels.', 'plugixa-video' ),
				'preset'      => 'spotlight',
				'layout'      => 'standard',
				'swatch'      => array( '#161616', '#f43f3f' ),
				'content'     => self::spotlight(),
			),
			'gallery'   => array(
				'label'       => __( 'Gallery', 'plugixa-video' ),
				'description' => __( 'Light and open, with a rounded feature and tidy grids. For courses, talks and brands.', 'plugixa-video' ),
				'preset'      => 'studio',
				'layout'      => 'focus',
				'swatch'      => array( '#ffffff', '#2563eb' ),
				'content'     => self::gallery(),
			),
			'creator'   => array(
				'label'       => __( 'Creator', 'plugixa-video' ),
				'description' => __( 'Near-black and violet, with a channel sidebar and category tiles. For creators and communities.', 'plugixa-video' ),
				'preset'      => 'creator',
				'layout'      => 'standard',
				'swatch'      => array( '#0e0e10', '#8b5cf6' ),
				'content'     => self::creator(),
			),
		);

		/**
		 * Filter the complete site styles offered on the Appearance screen.
		 *
		 * @param array<string, array<string, mixed>> $styles Styles keyed by id.
		 */
		return (array) apply_filters( 'plugixa_video_site_styles', $styles );
	}

	/**
	 * Apply a style: save its look, then create or update its home page.
	 *
	 * @return int The page's id, or 0 when the style is unknown or the page could not be saved.
	 */
	public static function apply( string $id ): int {
		$style = self::all()[ $id ] ?? null;

		if ( null === $style ) {
			return 0;
		}

		$preset = DesignTokens::presets()[ $style['preset'] ] ?? null;

		Settings::save(
			array(
				'design'       => array(
					'preset'    => $style['preset'],
					'overrides' => array(),
				),
				'appearance'   => (string) ( $preset['appearance'] ?? 'auto' ),
				'brand_color'  => Settings::DEFAULT_BRAND,
				'video_layout' => $style['layout'],
			)
		);

		$page = self::home_page();

		// A template saved under another theme: wp_update_post() would write the page, then refuse it.
		if ( 0 !== $page ) {
			delete_post_meta( $page, '_wp_page_template' );
		}

		$data = array(
			'post_content' => $style['content'],
			'post_type'    => 'page',
			'post_status'  => 'publish',
		);

		// An update keeps the earlier page in its revisions.
		$saved = 0 !== $page
			? wp_update_post( array_merge( $data, array( 'ID' => $page ) ), true )
			: wp_insert_post( array_merge( $data, array( 'post_title' => __( 'Videos', 'plugixa-video' ) ) ), true );

		if ( is_wp_error( $saved ) || 0 === (int) $saved ) {
			return 0;
		}

		if ( wp_is_block_theme() ) {
			update_post_meta( (int) $saved, '_wp_page_template', self::HOME_TEMPLATE );
		}

		update_option( self::PAGE_OPTION, (int) $saved, false );

		return (int) $saved;
	}

	/**
	 * Show the style's home page as the site's front page. The owner asks for this separately.
	 */
	public static function make_front_page( int $page ): void {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
	}

	/**
	 * The page an earlier style built, if it still exists.
	 */
	public static function home_page(): int {
		$page = (int) get_option( self::PAGE_OPTION, 0 );

		return $page > 0 && 'page' === get_post_type( $page ) && 'trash' !== get_post_status( $page ) ? $page : 0;
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	private static function grid( array $attributes ): string {
		return '<!-- wp:plugixa-video/video-grid ' . wp_json_encode( array_merge( array( 'align' => 'full' ), $attributes ), JSON_UNESCAPED_UNICODE ) . ' /-->';
	}

	private static function continue_row( string $shape = 'landscape' ): string {
		return self::grid(
			array(
				'source' => 'continue',
				'layout' => 'row',
				'shape'  => $shape,
			)
		);
	}

	private static function marquee(): string {
		return '<!-- wp:plugixa-video/video-hero {"align":"full","orderby":"views","layout":"thumbs"} /-->'
			. self::continue_row()
			. self::grid(
				array(
					'orderby' => 'views',
					'count'   => 10,
					'layout'  => 'row',
					'shape'   => 'poster',
					'ranked'  => true,
					'heading' => __( 'Top 10', 'plugixa-video' ),
				)
			)
			. self::grid(
				array(
					'orderby' => 'date',
					'layout'  => 'row',
					'shape'   => 'poster',
					'heading' => __( 'New releases', 'plugixa-video' ),
				)
			)
			. '<!-- wp:plugixa-video/video-genres {"align":"full"} /-->'
			. self::grid(
				array(
					'orderby' => 'title',
					'layout'  => 'row',
					'heading' => __( 'All videos', 'plugixa-video' ),
				)
			);
	}

	private static function spotlight(): string {
		return '<!-- wp:plugixa-video/video-hero {"align":"full","orderby":"date","layout":"arrows"} /-->'
			. self::continue_row()
			. self::grid(
				array(
					'orderby' => 'views',
					'layout'  => 'row',
					'heading' => __( 'All-time favourites', 'plugixa-video' ),
				)
			)
			. self::grid(
				array(
					'orderby' => 'date',
					'layout'  => 'row',
					'heading' => __( 'Just added', 'plugixa-video' ),
				)
			)
			. '<!-- wp:plugixa-video/video-genres {"align":"full"} /-->';
	}

	private static function creator(): string {
		return '<!-- wp:group {"align":"full","className":"plvx-layout-rail","layout":{"type":"default"}} --><div class="wp-block-group alignfull plvx-layout-rail">'
			. '<!-- wp:group {"className":"plvx-layout-rail-side","layout":{"type":"default"}} --><div class="wp-block-group plvx-layout-rail-side"><!-- wp:plugixa-video/channel-rail /--></div><!-- /wp:group -->'
			. '<!-- wp:group {"className":"plvx-layout-rail-main","layout":{"type":"default"}} --><div class="wp-block-group plvx-layout-rail-main">'
			. '<!-- wp:plugixa-video/video-hero {"align":"wide","orderby":"views","count":5,"layout":"feature","seconds":0} /-->'
			. self::grid(
				array(
					'align'   => 'wide',
					'orderby' => 'views',
					'count'   => 8,
					'columns' => 4,
					'pager'   => false,
					'heading' => __( 'Popular videos', 'plugixa-video' ),
				)
			)
			. '<!-- wp:plugixa-video/video-genres {"align":"wide","shape":"poster","count":12} /-->'
			. self::grid(
				array(
					'align'   => 'wide',
					'orderby' => 'date',
					'columns' => 4,
					'heading' => __( 'Recently added', 'plugixa-video' ),
				)
			)
			. '</div><!-- /wp:group --></div><!-- /wp:group -->';
	}

	private static function gallery(): string {
		return '<!-- wp:plugixa-video/video-hero {"align":"wide","orderby":"date","count":3,"layout":"arrows","seconds":0} /-->'
			. '<!-- wp:plugixa-video/video-genres {"align":"wide"} /-->'
			. self::grid(
				array(
					'align'   => 'wide',
					'orderby' => 'date',
					'columns' => 3,
					'heading' => __( 'Latest', 'plugixa-video' ),
				)
			);
	}
}
