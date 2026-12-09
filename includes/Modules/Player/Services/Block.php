<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Plugin;
use PlugixaVideo\Core\Security\Markup;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\VideoService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Plugixa Video" block: pick a video in the editor, rendered on the server by the same code as
 * `[plvx_video]`. The editor script is plain, readable JavaScript (assets/blocks/video.js) with no
 * build step, using only the editor packages WordPress already loads.
 */
final class Block {

	public const NAME = 'plugixa-video/video';

	/**
	 * What every block offers beyond its own settings, in the sidebar and under Styles > Blocks.
	 */
	private const STYLE_SUPPORTS = array(
		'align'                => array( 'wide', 'full' ),
		'html'                 => false,
		'color'                => array(
			'text'       => true,
			'background' => true,
			'link'       => true,
		),
		'spacing'              => array(
			'margin'  => true,
			'padding' => true,
		),
		'__experimentalBorder' => array(
			'color'  => true,
			'radius' => true,
			'style'  => true,
			'width'  => true,
		),
		'shadow'               => true,
	);

	public static function register(): void {
		wp_register_script(
			'plugixa-video-block',
			PLUGIXA_VIDEO_URL . 'assets/blocks/video.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-api-fetch', 'wp-i18n' ),
			self::script_version( 'video.js' ),
			true
		);

		wp_add_inline_script(
			'plugixa-video-block',
			'window.PlugixaVideoBlock = ' . wp_json_encode( array( 'namespace' => Plugin::REST_NAMESPACE ) ) . ';',
			'before'
		);

		wp_set_script_translations( 'plugixa-video-block', 'plugixa-video' );

		register_block_type(
			self::NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Plugixa Video', 'plugixa-video' ),
				'category'        => 'media',
				'icon'            => 'video-alt3',
				'editor_script'   => 'plugixa-video-block',
				'uses_context'    => array( 'postId', 'postType' ),
				'attributes'      => array(
					'id'       => array(
						'type'    => 'number',
						'default' => 0,
					),
					'autoplay' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'supports'        => array_merge(
					self::STYLE_SUPPORTS,
					array( 'color' => array( 'background' => false, 'text' => false ) ) // The player's own colours are design tokens.
				),
				'render_callback' => array( self::class, 'render' ),
			)
		);

		self::register_composable();
	}

	/**
	 * Parts of a page a site owner places in a template: video details, up next and a video grid.
	 */
	private static function register_composable(): void {
		wp_register_script(
			'plugixa-video-composable-blocks',
			PLUGIXA_VIDEO_URL . 'assets/blocks/composable.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			self::script_version( 'composable.js' ),
			true
		);
		wp_set_script_translations( 'plugixa-video-composable-blocks', 'plugixa-video' );

		$blocks = array(
			'video-details' => array( self::class, 'render_details' ),
			'up-next'       => array( self::class, 'render_up_next' ),
			'video-grid'    => array( self::class, 'render_grid' ),
			'video-hero'    => array( self::class, 'render_hero' ),
			'video-genres'  => array( self::class, 'render_genres' ),
			'channel-rail'  => array( self::class, 'render_rail' ),
		);

		foreach ( $blocks as $folder => $callback ) {
			register_block_type( PLUGIXA_VIDEO_PATH . 'includes/Modules/Player/Blocks/' . $folder, array( 'render_callback' => $callback ) );
		}
	}

	/**
	 * The video a template block belongs to: the page's, when it is a video.
	 */
	private static function context_video( ?\WP_Block $block ): int {
		$id = absint( $block->context['postId'] ?? 0 );

		if ( 0 === $id && is_singular( PostType::NAME ) ) {
			$id = (int) get_queried_object_id();
		}

		return $id > 0 && PostType::NAME === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * A view inside the block's wrapper, which carries its colours, spacing and alignment.
	 *
	 * @param array<string, mixed> $attributes
	 * @param array<string, mixed> $options
	 */
	private static function wrapped_view( string $view, int $id, array $attributes, array $options, string $inner = '' ): string {
		$views = Plugin::instance()->container()->get( Views::class );
		$align = (string) ( $attributes['align'] ?? '' );

		$html = sprintf(
			'<div %s>%s%s</div>',
			get_block_wrapper_attributes(),
			$views->mount( $view, $id, 'full' === $align || 'wide' === $align ? $align : 'content', $options, DesignTokens::block_appearance( (string) ( $attributes['className'] ?? '' ) ) ),
			$inner
		);

		return wp_kses( $html, Markup::view_tags() );
	}

	/**
	 * Nothing is shown of a video the viewer may not open, or one behind a password.
	 */
	private static function viewable_video( int $id ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post instanceof \WP_Post || VideoService::locked( $post ) ) {
			return null;
		}

		return in_array( $post->post_status, PostType::WATCHABLE, true ) || current_user_can( 'edit_post', $post->ID ) ? $post : null;
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_details( array $attributes, string $content = '', ?\WP_Block $block = null ): string {
		unset( $content );

		$post = self::viewable_video( self::context_video( $block ) );

		if ( null === $post ) {
			return '';
		}

		$show_description = false !== ( $attributes['showDescription'] ?? true );

		// Printed server-side so it reads without scripts; the view moves it into place.
		$description = '';
		if ( $show_description ) {
			$text = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter.

			$description = '' !== trim( wp_strip_all_tags( $text ) ) ? '<div class="plvx-watch-content">' . wp_kses_post( $text ) . '</div>' : '';
		}

		return self::wrapped_view(
			'video-details',
			$post->ID,
			$attributes,
			array(
				'title'       => false !== ( $attributes['showTitle'] ?? true ),
				'channel'     => false !== ( $attributes['showChannel'] ?? true ),
				'actions'     => false !== ( $attributes['showActions'] ?? true ),
				'description' => $show_description,
			),
			$description
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_up_next( array $attributes, string $content = '', ?\WP_Block $block = null ): string {
		unset( $content );

		$post = self::viewable_video( self::context_video( $block ) );

		if ( null === $post ) {
			return '';
		}

		return self::wrapped_view(
			'up-next',
			$post->ID,
			$attributes,
			array(
				'layout'   => 'grid' === ( $attributes['layout'] ?? 'list' ) ? 'grid' : 'list',
				'count'    => max( 1, min( 12, absint( $attributes['count'] ?? 12 ) ) ),
				'autoplay' => false !== ( $attributes['autoplay'] ?? true ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_grid( array $attributes ): string {
		$orderby = (string) ( $attributes['orderby'] ?? 'date' );
		$options = array(
			'orderby'  => in_array( $orderby, array( 'date', 'views', 'title' ), true ) ? $orderby : 'date',
			'category' => absint( $attributes['category'] ?? 0 ),
			'tag'      => absint( $attributes['tag'] ?? 0 ),
			'channel'  => absint( $attributes['channel'] ?? 0 ),
			'count'    => max( 1, min( 48, absint( $attributes['count'] ?? 12 ) ) ),
			'columns'  => min( 6, absint( $attributes['columns'] ?? 0 ) ),
			'pager'    => false !== ( $attributes['pager'] ?? true ),
			'compact'  => ! empty( $attributes['compact'] ),
			'source'   => 'continue' === ( $attributes['source'] ?? '' ) ? 'continue' : 'all',
			'layout'   => 'row' === ( $attributes['layout'] ?? '' ) ? 'row' : 'grid',
			'shape'    => 'poster' === ( $attributes['shape'] ?? '' ) ? 'poster' : 'landscape',
			'ranked'   => ! empty( $attributes['ranked'] ),
			'heading'  => sanitize_text_field( (string) ( $attributes['heading'] ?? '' ) ),
		);

		if ( 'current' === ( $attributes['source'] ?? 'all' ) ) {
			$options = array_merge( $options, self::current_scope() );
		}

		return self::wrapped_view( 'grid', 0, $attributes, $options );
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_hero( array $attributes ): string {
		$orderby = (string) ( $attributes['orderby'] ?? 'date' );

		return self::wrapped_view(
			'hero',
			0,
			$attributes,
			array(
				'orderby'  => in_array( $orderby, array( 'date', 'views', 'title' ), true ) ? $orderby : 'date',
				'category' => absint( $attributes['category'] ?? 0 ),
				'count'    => max( 1, min( 8, absint( $attributes['count'] ?? 5 ) ) ),
				'layout'   => in_array( $attributes['layout'] ?? '', array( 'arrows', 'feature' ), true ) ? $attributes['layout'] : 'thumbs',
				'seconds'  => min( 30, absint( $attributes['seconds'] ?? 7 ) ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_genres( array $attributes ): string {
		return self::wrapped_view(
			'genres',
			0,
			$attributes,
			array(
				'heading' => sanitize_text_field( (string) ( $attributes['heading'] ?? '' ) ),
				'count'   => max( 1, min( 24, absint( $attributes['count'] ?? 8 ) ) ),
				'shape'   => 'poster' === ( $attributes['shape'] ?? '' ) ? 'poster' : 'landscape',
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_rail( array $attributes ): string {
		return self::wrapped_view(
			'channel-rail',
			0,
			$attributes,
			array(
				'heading' => sanitize_text_field( (string) ( $attributes['heading'] ?? '' ) ),
				'count'   => max( 1, min( 30, absint( $attributes['count'] ?? 12 ) ) ),
			)
		);
	}

	/**
	 * The category, tag or channel the page is showing.
	 *
	 * @return array<string, int>
	 */
	private static function current_scope(): array {
		if ( is_tax( 'plvx_category' ) ) {
			return array( 'category' => (int) get_queried_object_id() );
		}

		if ( is_tax( 'plvx_tag' ) ) {
			return array( 'tag' => (int) get_queried_object_id() );
		}

		if ( is_singular( 'plvx_channel' ) ) {
			return array( 'channel' => (int) get_queried_object_id() );
		}

		return array();
	}

	/**
	 * One block per public view, for the apps that are running. A page keeps its block when an app is
	 * switched off: an unregistered block simply prints nothing until the app is back.
	 *
	 * @param array<string, bool> $apps Module id => running.
	 */
	public static function register_views( array $apps ): void {
		$views = array_filter( self::views(), static fn( array $view ): bool => $apps[ $view['app'] ] ?? true );

		wp_register_script(
			'plugixa-video-view-blocks',
			PLUGIXA_VIDEO_URL . 'assets/blocks/views.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ),
			self::script_version( 'views.js' ),
			true
		);

		wp_add_inline_script(
			'plugixa-video-view-blocks',
			'window.PlugixaVideoViewBlocks = ' . wp_json_encode(
				array(
					'namespace' => Plugin::REST_NAMESPACE,
					'views'     => array_values(
						array_map(
							static fn( array $view ): array => array(
								'name'    => self::view_name( $view['tag'] ),
								'route'   => $view['route'],
								'label'   => $view['label'],
								'preview' => $view['preview'],
								'shape'   => $view['shape'] ?? '',
							),
							$views
						)
					),
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( 'plugixa-video-view-blocks', 'plugixa-video' );

		foreach ( $views as $view ) {
			register_block_type(
				self::view_name( $view['tag'] ),
				array(
					'api_version'     => 3,
					'title'           => $view['title'],
					'description'     => $view['description'],
					'category'        => 'media',
					'icon'            => $view['icon'],
					'editor_script'   => 'plugixa-video-view-blocks',
					'attributes'      => array(
						'id' => array(
							'type'    => 'number',
							'default' => 0,
						),
					),
					'uses_context'    => array( 'postId' ),
					'supports'        => array(
						'align' => array( 'wide', 'full' ),
						'html'  => false,
					),
					'render_callback' => static fn( array $attributes, string $content, \WP_Block $block ): string => self::render_view( $view, $attributes, $block ),
				)
			);
		}
	}

	private static function view_name( string $tag ): string {
		return 'plugixa-video/' . str_replace( 'plvx_', '', $tag );
	}

	/**
	 * @param array<string, string> $view
	 * @param array<string, mixed>  $attributes
	 */
	private static function render_view( array $view, array $attributes, ?\WP_Block $block = null ): string {
		$id = absint( $attributes['id'] ?? 0 );

		// In a template, a block of one record (a channel…) shows the page's own record.
		if ( 0 === $id && '' !== $view['route'] ) {
			$page = absint( $block->context['postId'] ?? 0 );

			// The tag is the post type's name. The route is not: the channel list is `channels`.
			if ( $page > 0 && $view['tag'] === get_post_type( $page ) ) {
				$id = $page;
			}
		}

		// A view of one record has nothing to show until it is chosen.
		if ( '' !== $view['route'] && 0 === $id ) {
			return '';
		}

		$align = (string) ( $attributes['align'] ?? '' );

		return wp_kses(
			do_shortcode( sprintf( '[%s id="%d" width="%s"]', $view['tag'], $id, 'full' === $align || 'wide' === $align ? $align : '' ) ),
			Markup::view_tags()
		);
	}

	/**
	 * What the editor offers. `route` is the REST list to pick one record from, empty when there is
	 * nothing to pick. `preview` is the editor's text: these views are filled by the public app, which
	 * does not run in the editor.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function views(): array {
		$views = array(
			array(
				'tag'         => 'plvx_browse',
				'app'         => 'videos',
				'route'       => '',
				'icon'        => 'search',
				'title'       => __( 'Video browse page', 'plugixa-video' ),
				'description' => __( 'Search, filters and rows of videos by category.', 'plugixa-video' ),
				'label'       => '',
				'preview'     => __( 'Visitors will search and browse your videos here.', 'plugixa-video' ),
			),
			array(
				'tag'         => 'plvx_library',
				'app'         => 'library',
				'route'       => '',
				'icon'        => 'heart',
				'title'       => __( 'Member video library', 'plugixa-video' ),
				'description' => __( 'Continue watching, favorites, history and playlists of the signed-in member.', 'plugixa-video' ),
				'label'       => '',
				'preview'     => __( 'Members will find their favorites, playlists and history here.', 'plugixa-video' ),
			),
			array(
				'tag'         => 'plvx_channels',
				'app'         => 'channels',
				'route'       => '',
				'icon'        => 'groups',
				'title'       => __( 'Video channels', 'plugixa-video' ),
				'description' => __( 'A grid of all channels.', 'plugixa-video' ),
				'label'       => '',
				'preview'     => __( 'Visitors will see all your channels here.', 'plugixa-video' ),
			),
			array(
				'tag'         => 'plvx_channel',
				'app'         => 'channels',
				'route'       => 'channels',
				'icon'        => 'admin-users',
				'title'       => __( 'Video channel', 'plugixa-video' ),
				'description' => __( 'One channel and its videos.', 'plugixa-video' ),
				'label'       => __( 'Channel', 'plugixa-video' ),
				'preview'     => __( 'Choose the channel to show.', 'plugixa-video' ),
			),
			array(
				'tag'         => 'plvx_playlist',
				'app'         => 'playlists',
				'route'       => 'playlists',
				'icon'        => 'list-view',
				'title'       => __( 'Video playlist', 'plugixa-video' ),
				'description' => __( 'One playlist, in its own order.', 'plugixa-video' ),
				'label'       => __( 'Playlist', 'plugixa-video' ),
				'preview'     => __( 'Choose the playlist to show.', 'plugixa-video' ),
			),
		);

		/**
		 * Filter the view blocks, in the shape above: an add-on's own view joins them.
		 *
		 * @param array<int, array<string, string>> $views
		 */
		return (array) apply_filters( 'plugixa_video_view_blocks', $views );
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render( array $attributes, string $content = '', ?\WP_Block $block = null ): string {
		unset( $content );

		// Chosen by hand, or in a template the page's own video.
		$id = absint( $attributes['id'] ?? 0 ) ?: self::context_video( $block );

		if ( 0 === $id ) {
			return '';
		}

		// The block's own alignment wins; with none chosen, the site's layout setting applies.
		$align = (string) ( $attributes['align'] ?? '' );
		$width = 'full' === $align || 'wide' === $align ? $align : '';

		$player = do_shortcode(
			sprintf( '[%s id="%d" autoplay="%s" width="%s"]', Shortcode::TAG, $id, empty( $attributes['autoplay'] ) ? 'false' : 'true', $width )
		);

		if ( '' === $player ) {
			return '';
		}

		DesignTokens::block_appearance( (string) ( $attributes['className'] ?? '' ) );

		return wp_kses( sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $player ), Markup::view_tags() );
	}

	/**
	 * The plain editor scripts have no build hash in their name: the file time makes an edited
	 * file reach the browser without waiting for a version bump.
	 */
	private static function script_version( string $file ): string {
		$time = filemtime( PLUGIXA_VIDEO_PATH . 'assets/blocks/' . $file );

		return PLUGIXA_VIDEO_VERSION . ( false !== $time ? '.' . $time : '' );
	}
}
