<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Core\Modules\ModuleRegistry;
use PlugixaVideo\Core\Security\Markup;
use PlugixaVideo\Core\Settings;
use PlugixaVideo\Modules\Channels\Services\ChannelService;
use PlugixaVideo\Modules\Player\Elementor\Widgets;
use PlugixaVideo\Modules\Player\Http\DesignController;
use PlugixaVideo\Modules\Player\Services\Block;
use PlugixaVideo\Modules\Player\Services\DesignPreview;
use PlugixaVideo\Modules\Player\Services\DesignTokens;
use PlugixaVideo\Modules\Player\Services\Embed;
use PlugixaVideo\Modules\Player\Services\Shortcode;
use PlugixaVideo\Modules\Player\Services\SiteStyles;
use PlugixaVideo\Modules\Player\Services\Templates;
use PlugixaVideo\Modules\Player\Services\VideoBindings;
use PlugixaVideo\Modules\Player\Services\VideoSeo;
use PlugixaVideo\Modules\Player\Services\Views;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\VideoService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public side: the `[plvx_video]` player, the browsing views, the block and oEmbed — and the
 * player and views on the plugin's own single pages.
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'player';
	}

	/**
	 * The App Manager card. Core: it cannot be switched off.
	 */
	public function app(): array {
		return array(
			'order'     => 50,
			'category'  => 'core',
			'core'      => true,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_player',
			'desc_key'  => 'app_player_desc',
			'icon'      => 'play',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		return array();
	}

	public function labels(): array {
		return array(
			'label' => __( 'Player and site pages', 'plugixa-video' ),
			'desc'  => __( 'The player, the shortcodes, the block and the browsing pages on your site.', 'plugixa-video' ),
		);
	}

	public function blocker( Container $container ): ?string {
		unset( $container );

		return null;
	}

	public function migrate(): void {
		// No tables.
	}

	public function capabilities(): array {
		return array();
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		$container->get( DesignController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		$shortcode = $container->get( Shortcode::class );
		$views     = $container->get( Views::class );

		add_action( 'init', array( $shortcode, 'register' ) );
		add_action( 'init', array( $views, 'register' ) );
		add_action( 'init', array( Block::class, 'register' ) );
		add_action( 'init', static fn() => Block::register_views( $container->get( ModuleRegistry::class )->enabledMap() ) );

		// Which apps are running, so the views never call the routes of one that is switched off.
		add_filter(
			'plugixa_video_player_config',
			static function ( array $config ) use ( $container ): array {
				$config['apps'] = $container->get( ModuleRegistry::class )->enabledMap();

				return $config;
			}
		);
		Settings::add_sanitizer(
			'player-design',
			static function ( array $clean, array $input ): array {
				$clean['design'] = DesignTokens::sanitize( $input['design'] ?? array() );

				return $clean;
			}
		);
		add_filter(
			'plugixa_video_settings_choices',
			static function ( array $choices ): array {
				$choices['design_presets']      = DesignTokens::presets();
				$choices['design_tokens']       = DesignTokens::tokens();
				$choices['design_theme_colors'] = DesignTokens::theme_colors();
				$choices['design_templates']    = Templates::screen_data();
				$choices['site_styles']         = array_map(
					static fn( array $style ): array => array_intersect_key( $style, array_flip( array( 'label', 'description', 'swatch', 'preset' ) ) ),
					SiteStyles::all()
				);
				$choices['site_style_page']     = array(
					'id'    => SiteStyles::home_page(),
					'front' => SiteStyles::home_page() > 0 && SiteStyles::home_page() === (int) get_option( 'page_on_front' ) && 'page' === get_option( 'show_on_front' ),
					'can_front' => current_user_can( 'manage_options' ),
				);
				$choices['design_preview']      = array(
					'nonce' => wp_create_nonce( DesignPreview::NONCE ),
					'param' => DesignPreview::PARAM,
					'pages' => self::preview_pages(),
				);

				return $choices;
			}
		);
		add_filter( 'wp_headers', array( DesignPreview::class, 'headers' ) );
		add_filter( 'body_class', array( Templates::class, 'body_class' ) );
		add_filter( 'template_include', array( Templates::class, 'classic_template' ) );
		add_action( 'enqueue_block_assets', array( Templates::class, 'editor_layout_css' ) );
		add_filter(
			'wp_theme_json_data_theme',
			static fn( \WP_Theme_JSON_Data $data ): \WP_Theme_JSON_Data => DesignTokens::add_block_palette( $data, array( Block::NAME, 'plugixa-video/video-details', 'plugixa-video/up-next', 'plugixa-video/video-grid' ) )
		);
		add_action( 'init', array( $container->get( VideoBindings::class ), 'register' ) );
		Settings::add_sanitizer(
			'player-layout',
			static function ( array $clean, array $input ): array {
				$layout                = sanitize_key( (string) ( $input['video_layout'] ?? 'standard' ) );
				$clean['video_layout'] = isset( Templates::video_layouts()[ $layout ] ) ? $layout : 'standard';

				return $clean;
			}
		);
		add_action( 'init', array( Templates::class, 'register' ) );
		add_action( 'init', array( Templates::class, 'register_patterns' ) );
		add_action(
			'init',
			static fn() => DesignTokens::register_block_styles( array( Block::NAME, 'plugixa-video/video-details', 'plugixa-video/up-next', 'plugixa-video/video-grid' ) ),
			20
		);
		Templates::hide_theme_featured_image();

		Widgets::register( $container->get( ModuleRegistry::class )->enabledMap() );

		$container->get( Embed::class )->register();
		$container->get( VideoSeo::class )->register();

		// Single pages need no shortcode: video → player + watch panel; others → their view.
		add_filter(
			'the_content',
			static function ( string $content ) use ( $shortcode, $views ): string {
				// Re-entrancy guard: anything inside the render that runs `the_content` (an excerpt,
				// a nested block) must not render the player again.
				static $rendering = false;

				if ( $rendering || ! in_the_loop() || ! is_main_query() ) {
					return $content;
				}

				$rendering = true;
				try {
					return self::single_page( $content, $shortcode, $views );
				} finally {
					$rendering = false;
				}
			},
			5
		);
	}

	/**
	 * Real pages to look at in the Appearance screen.
	 *
	 * @return array<int, array{label: string, url: string}>
	 */
	private static function preview_pages(): array {
		$pages = array();

		$videos = get_posts(
			array(
				'post_type'      => PostType::NAME,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'has_password'   => false,
			)
		);
		if ( array() !== $videos ) {
			$pages[] = array(
				'label' => __( 'Video page', 'plugixa-video' ),
				'url'   => (string) get_permalink( $videos[0] ),
			);
		}

		if ( 0 !== SiteStyles::home_page() ) {
			array_unshift(
				$pages,
				array(
					'label' => __( 'Home page', 'plugixa-video' ),
					'url'   => (string) get_permalink( SiteStyles::home_page() ),
				)
			);
		}

		$browse = Settings::page_url( 'browse_page' );
		if ( '' !== $browse ) {
			$pages[] = array(
				'label' => __( 'Browse page', 'plugixa-video' ),
				'url'   => $browse,
			);
		}

		return $pages;
	}

	/**
	 * Single pages need no shortcode: video → player + watch panel; a channel, or an add-on's own
	 * record, → its view.
	 */
	private static function single_page( string $content, Shortcode $shortcode, Views $views ): string {
		if ( is_singular( PostType::NAME ) ) {
			// WordPress has already replaced the content with its password form: that is the whole page.
			$post = get_post();
			if ( $post instanceof \WP_Post && VideoService::locked( $post ) ) {
				return $content;
			}

			// The template's own blocks place the video (also found when one sits in a template part
			// or pattern and has already rendered): core/post-content there is only the description.
			if ( Templates::template_places_video() || Shortcode::has_rendered( (int) get_the_ID() ) ) {
				return $content;
			}

			// The watch view moves this into its main column. Without scripts it simply stays below.
			$description = '' !== trim( wp_strip_all_tags( $content ) ) ? '<div class="plvx-watch-content">' . wp_kses_post( $content ) . '</div>' : '';

			return wp_kses(
				$shortcode->render( array( 'id' => (string) get_the_ID() ) ) . $views->mount( 'watch', (int) get_the_ID() ) . $description,
				Markup::view_tags()
			);
		}

		foreach ( Templates::single_views() as $post_type => $view ) {
			if ( is_singular( $post_type ) ) {
				return Templates::template_places_view( $view ) ? $content : wp_kses( $views->mount( $view, (int) get_the_ID() ), Markup::view_tags() );
			}
		}

		return $content;
	}
}
