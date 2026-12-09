<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Settings;
use PlugixaVideo\Modules\Channels\Services\ChannelService;
use PlugixaVideo\Modules\Videos\PostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block templates for block themes, built from real blocks so a site owner can rearrange them.
 *
 * A theme's generic single template is written for blog posts — title, byline, "More posts" — and
 * wraps everything in its reading width. These keep the theme's header and footer.
 *
 * Registered with `register_block_template()`, they are the LOWEST priority source: a theme that
 * ships `single-plvx_video.html`, or a site owner who edits the template in the Site Editor, wins.
 * An edit belongs to the theme it was made under. The markup lives in templates/block and
 * templates/layouts. Classic themes: the content filter renders the player and the channel views,
 * and classic_template() gives category and tag pages the same taxonomy.html content.
 */
final class Templates {

	/** The blocks that replace what the content filter would otherwise inject on a video page. */
	private const VIDEO_BLOCKS = array( Block::NAME, 'plugixa-video/video-details', 'plugixa-video/up-next' );

	public static function register(): void {
		if ( ! wp_is_block_theme() ) {
			return;
		}

		// Every title starts with "Video:" so the plugin's templates stand out in "All templates".
		$templates = array(
			'single-' . PostType::NAME          => array( __( 'Video: Video page', 'plugixa-video' ), __( 'A video page: the player, its details and comments.', 'plugixa-video' ), self::video_markup(), array() ),
			'single-' . ChannelService::NAME    => array( __( 'Video: Channel page', 'plugixa-video' ), __( 'A channel page.', 'plugixa-video' ), self::file( 'block/single-plvx_channel' ), array() ),
			'taxonomy-plvx_category'             => array( __( 'Video: Category', 'plugixa-video' ), __( 'The videos of one category.', 'plugixa-video' ), self::file( 'block/taxonomy' ), array() ),
			'taxonomy-plvx_tag'                  => array( __( 'Video: Tag', 'plugixa-video' ), __( 'The videos of one tag.', 'plugixa-video' ), self::file( 'block/taxonomy' ), array() ),
			// A page that opens with a hero: no gap between the header and the hero.
			SiteStyles::HOME_TEMPLATE           => array( __( 'Video: Home page', 'plugixa-video' ), __( 'No page title and no space above the content, for a home page that opens with a video hero.', 'plugixa-video' ), self::file( 'block/page-video-home' ), array( 'page' ) ),
			// Selectable for any page ("Template" in the page settings): for [plvx_browse], [plvx_library]…
			'plvx-full-width'                    => array( __( 'Video: Full-width page', 'plugixa-video' ), __( 'No page title, content across the full width — for pages showing Plugixa Video views.', 'plugixa-video' ), self::file( 'block/page-full-width' ), array( 'page' ) ),
		);

		/**
		 * Filter the block templates the plugin registers: slug => [title, description, markup, post types].
		 *
		 * @param array<string, array{0:string, 1:string, 2:string, 3:string[]}> $templates
		 */
		$templates = (array) apply_filters( 'plugixa_video_block_templates', $templates );

		foreach ( $templates as $slug => list( $title, $description, $content, $post_types ) ) {
			if ( '' === $content ) {
				continue;
			}

			$args = array(
				'title'       => $title,
				'description' => $description,
				'content'     => $content,
			);

			if ( array() !== $post_types ) {
				$args['post_types'] = $post_types;
			}

			register_block_template( 'plugixa-video//' . $slug, $args );
		}
	}

	/**
	 * A template shipped in templates/ (block markup), or '' when it is missing.
	 *
	 * The same files serve block themes and the classic fallback, and a theme developer can copy one
	 * into their theme to start an override.
	 */
	public static function file( string $name, string $root = '' ): string {
		static $cache = array();

		$path = ( '' !== $root ? $root : PLUGIXA_VIDEO_PATH . 'templates/' ) . $name . '.html';

		if ( ! isset( $cache[ $path ] ) ) {
			$cache[ $path ] = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file shipped with the plugin.
		}

		return $cache[ $path ];
	}

	/**
	 * Post types whose single page shows one of the plugin's views, and that view.
	 *
	 * @return array<string, string> post type => view.
	 */
	public static function single_views(): array {
		/**
		 * Filter the post types whose single page mounts a view (the channel page mounts `channel`).
		 *
		 * @param array<string, string> $views post type => view name.
		 */
		return (array) apply_filters( 'plugixa_video_single_views', array( ChannelService::NAME => 'channel' ) );
	}

	/**
	 * Classic themes: a video category or tag page gets the video grid instead of the theme's blog list.
	 *
	 * Block themes are left to the templates above. A theme can ship its own page as
	 * `plugixa-video/taxonomy-{taxonomy}.php` or `plugixa-video/taxonomy.php`; that file wins.
	 */
	public static function classic_template( string $template ): string {
		if ( wp_is_block_theme() || ! is_tax( array( 'plvx_category', 'plvx_tag' ) ) ) {
			return $template;
		}

		$taxonomy = (string) get_query_var( 'taxonomy' );
		$theme    = locate_template( array( 'plugixa-video/taxonomy-' . sanitize_key( $taxonomy ) . '.php', 'plugixa-video/taxonomy.php' ) );

		// Stylesheets before wp_head, so the grid does not appear unstyled first.
		PublicAssets::enqueue();

		return '' !== $theme ? $theme : PLUGIXA_VIDEO_PATH . 'templates/classic/taxonomy.php';
	}

	/**
	 * What the classic taxonomy page shows between the theme's header and footer: the block
	 * template's own content (title, description, grid), so both theme kinds share one file.
	 */
	public static function classic_taxonomy_content(): string {
		return self::inner_content( self::file( 'block/taxonomy' ) );
	}

	/**
	 * A template's content without the theme's header and footer parts and without the `<main>`
	 * wrapper, which a classic theme already prints.
	 */
	private static function inner_content( string $markup ): string {
		$html = '';

		foreach ( parse_blocks( $markup ) as $block ) {
			if ( 'core/group' === $block['blockName'] && str_contains( (string) ( $block['attrs']['className'] ?? '' ), 'plvx-template' ) ) {
				foreach ( $block['innerBlocks'] as $inner ) {
					$html .= render_block( $inner );
				}
			}
		}

		return $html;
	}

	/**
	 * The layouts a video page can use, for the setting and for the pattern picker.
	 *
	 * @return array<string, array{title: string, description: string, content: string}>
	 */
	public static function video_layouts(): array {
		return array(
			'standard' => array(
				'title'       => __( 'Standard', 'plugixa-video' ),
				'description' => __( 'The player and details, with the next videos at the side.', 'plugixa-video' ),
				'content'     => self::file( 'layouts/standard' ),
			),
			'theatre'  => array(
				'title'       => __( 'Theatre', 'plugixa-video' ),
				'description' => __( 'The player across the whole page, everything else below.', 'plugixa-video' ),
				'content'     => self::file( 'layouts/theatre' ),
			),
			'focus'    => array(
				'title'       => __( 'Focus', 'plugixa-video' ),
				'description' => __( 'Only this video: no next videos and nothing starts on its own.', 'plugixa-video' ),
				'content'     => self::file( 'layouts/focus' ),
			),
		);
	}

	/**
	 * Patterns: the same layouts, offered by the Site Editor when a template is replaced, plus
	 * ready-made sections for ordinary pages.
	 */
	public static function register_patterns(): void {
		register_block_pattern_category( 'plugixa-video', array( 'label' => __( 'Video', 'plugixa-video' ) ) );

		foreach ( self::video_layouts() as $id => $layout ) {
			register_block_pattern(
				'plugixa-video/video-page-' . $id,
				array(
					'title'         => $layout['title'],
					'description'   => $layout['description'],
					'categories'    => array( 'plugixa-video' ),
					'templateTypes' => array( 'single-' . PostType::NAME ),
					'content'       => self::page( $layout['content'] ),
				)
			);
		}

		$sections = array(
			'latest'  => array( __( 'Latest videos', 'plugixa-video' ), '{"orderby":"date","count":8,"pager":false,"align":"wide"}' ),
			'popular' => array( __( 'Most viewed videos', 'plugixa-video' ), '{"orderby":"views","count":8,"pager":false,"align":"wide"}' ),
		);

		foreach ( $sections as $id => list( $title, $attributes ) ) {
			register_block_pattern(
				'plugixa-video/section-' . $id,
				array(
					'title'      => $title,
					'categories' => array( 'plugixa-video' ),
					'content'    => sprintf(
						'<!-- wp:heading {"align":"wide"} --><h2 class="wp-block-heading alignwide">%s</h2><!-- /wp:heading --><!-- wp:plugixa-video/video-grid %s /-->',
						esc_html( $title ),
						$attributes
					),
				)
			);
		}

		foreach ( SiteStyles::all() as $id => $style ) {
			register_block_pattern(
				'plugixa-video/home-' . $id,
				array(
					/* translators: %s: style name */
					'title'       => sprintf( __( 'Video home: %s', 'plugixa-video' ), $style['label'] ),
					'description' => $style['description'],
					'categories'  => array( 'plugixa-video' ),
					'content'     => $style['content'],
				)
			);
		}

		register_block_pattern(
			'plugixa-video/video-home',
			array(
				'title'      => __( 'Video home page', 'plugixa-video' ),
				'categories' => array( 'plugixa-video' ),
				'content'    => sprintf(
					'<!-- wp:heading {"align":"wide"} --><h2 class="wp-block-heading alignwide">%1$s</h2><!-- /wp:heading --><!-- wp:plugixa-video/video-grid {"orderby":"views","count":4,"pager":false,"align":"wide"} /--><!-- wp:heading {"align":"wide"} --><h2 class="wp-block-heading alignwide">%2$s</h2><!-- /wp:heading --><!-- wp:plugixa-video/video-grid {"orderby":"date","align":"wide"} /-->',
					esc_html__( 'Most viewed', 'plugixa-video' ),
					esc_html__( 'Latest', 'plugixa-video' )
				),
			)
		);
	}

	/**
	 * Whether the page's template already places the video itself, so the content filter must not.
	 */
	public static function template_places_video(): bool {
		global $_wp_current_template_content;

		if ( ! is_string( $_wp_current_template_content ) || '' === $_wp_current_template_content ) {
			return false;
		}

		foreach ( self::VIDEO_BLOCKS as $block ) {
			if ( has_block( $block, $_wp_current_template_content ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The same question for a channel page, or an add-on's own page, and its block.
	 */
	public static function template_places_view( string $view ): bool {
		global $_wp_current_template_content;

		return is_string( $_wp_current_template_content ) && has_block( 'plugixa-video/' . $view, $_wp_current_template_content );
	}

	/**
	 * Stop a theme printing the featured image above the plugin's own single pages.
	 *
	 * Classic themes print it before the content, so the player sat a whole screen down under a copy
	 * of its own poster, and a password-protected video's poster showed. Only from `wp_head` on, so
	 * SEO plugins still read it for og:image, and only for the page's own item, so a theme's related
	 * posts keep their thumbnails.
	 */
	public static function hide_theme_featured_image(): void {
		add_filter(
			'has_post_thumbnail',
			static fn( bool $has, mixed $post = null ): bool => $has && ! self::is_own_single_item( $post ),
			10,
			2
		);
		add_filter(
			'post_thumbnail_html',
			static fn( string $html, int $post_id ): string => self::is_own_single_item( $post_id ) ? '' : $html,
			10,
			2
		);
	}

	/**
	 * @param mixed $post What WordPress passes as the post: an id, a post object, or null for the current one.
	 */
	private static function is_own_single_item( mixed $post ): bool {
		if ( ! did_action( 'wp_head' ) || ! is_singular( array_merge( array( PostType::NAME ), array_keys( self::single_views() ) ) ) ) {
			return false;
		}

		$item = get_post( $post instanceof \WP_Post || is_numeric( $post ) ? $post : null );

		return $item instanceof \WP_Post && (int) $item->ID === (int) get_queried_object_id();
	}

	/**
	 * The row of a video template edited in the Site Editor for this theme, or 0.
	 */
	public static function customised_video_template(): int {
		$template = get_block_template( get_stylesheet() . '//single-' . PostType::NAME );

		return $template instanceof \WP_Block_Template && 'custom' === $template->source ? (int) $template->wp_id : 0;
	}

	/**
	 * What the Appearance screen needs to know about templates.
	 *
	 * @return array<string, mixed>
	 */
	public static function screen_data(): array {
		$block = wp_is_block_theme();

		return array(
			'block_theme' => $block,
			'customised'  => $block && 0 !== self::customised_video_template(),
			'editor_url'  => $block ? admin_url( 'site-editor.php?p=' . rawurlencode( '/wp_template/' . get_stylesheet() . '//single-' . PostType::NAME ) . '&canvas=edit' ) : '',
			'layouts'     => array_map(
				static fn( array $layout ): array => array(
					'title'       => $layout['title'],
					'description' => $layout['description'],
				),
				self::video_layouts()
			),
		);
	}

	/**
	 * Add what the page's CSS needs: a forced look paints the whole template, not just each view, or
	 * the theme's page colour shows in stripes between dark blocks.
	 *
	 * @param string[] $classes
	 * @return string[]
	 */
	public static function body_class( array $classes ): array {
		$look = DesignTokens::page_appearance();

		if ( 'auto' !== $look ) {
			$classes[] = 'plvx-page-' . $look;
		}

		// A classic theme has no plugin template to paint, so its own page takes the look instead.
		if ( ! wp_is_block_theme() ) {
			$home = SiteStyles::home_page();

			if ( 0 !== $home && is_page( $home ) ) {
				$classes[] = 'plvx-classic-page';
				$classes[] = 'plvx-classic-home';
			} elseif ( is_singular( array_merge( array( PostType::NAME ), array_keys( self::single_views() ) ) ) || is_tax( array( 'plvx_category', 'plvx_tag' ) ) ) {
				$classes[] = 'plvx-classic-page';
			}
		}

		return $classes;
	}

	/**
	 * The Standard layout's two columns in the editor too, which does not load the public stylesheet.
	 */
	public static function editor_layout_css(): void {
		if ( ! is_admin() ) {
			return;
		}

		wp_register_style( 'plugixa-video-editor-layout', false, array(), PLUGIXA_VIDEO_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters -- src-less handle that only carries wp_add_inline_style().
		wp_enqueue_style( 'plugixa-video-editor-layout' );
		wp_add_inline_style( 'plugixa-video-editor-layout', '.plvx-layout-columns{display:grid!important;gap:24px;grid-template-columns:minmax(0,1fr) 380px;align-items:start}.plvx-layout-columns>*{min-width:0;margin-block:0!important}' );
	}

	private static function video_markup(): string {
		$layouts = self::video_layouts();
		$preview = DesignPreview::layout();
		$chosen  = '' !== $preview ? $preview : (string) Settings::get( 'video_layout', 'standard' );

		return self::page( ( $layouts[ $chosen ] ?? $layouts['standard'] )['content'] );
	}

	/**
	 * The theme's header and footer around the content: the same frame as the files in
	 * templates/block, for the video layouts, which are picked at run time.
	 */
	public static function page( string $content ): string {
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
			. '<!-- wp:group {"tagName":"main","className":"plvx-template","style":{"spacing":{"margin":{"top":"0"},"padding":{"top":"1.5rem","bottom":"3rem"}}},"layout":{"type":"constrained"}} -->'
			. '<main class="wp-block-group plvx-template" style="margin-top:0;padding-top:1.5rem;padding-bottom:3rem">'
			. $content
			. '</main><!-- /wp:group -->'
			. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}
}
