<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Security\Markup;
use PlugixaVideo\Modules\Player\Strings;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\VideoService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `[plvx_video id="123"]` — the player.
 *
 * Renders only public data (title, poster) server-side, inside a box with a fixed aspect ratio so
 * nothing shifts when the player mounts. The playable URL is fetched by the browser from
 * `/videos/{id}/source`, which applies the access check — so a cached page never leaks a restricted URL.
 */
final class Shortcode {

	public const TAG = 'plvx_video';

	/** @var array<int, bool> Players already on this page, by video. */
	private static array $rendered = array();

	public function __construct( private readonly VideoService $videos ) {}

	/**
	 * Whether this request already printed a player for the video.
	 */
	public static function has_rendered( int $video_id ): bool {
		return isset( self::$rendered[ $video_id ] );
	}

	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function render( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'       => '0',
				'autoplay' => 'false',
				'width'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$post = $this->videos->find( absint( $atts['id'] ) );

		// Unpublished or missing videos render nothing for the public, rather than a broken box.
		if ( null === $post || ( ! in_array( $post->post_status, PostType::WATCHABLE, true ) && ! current_user_can( 'edit_post', $post->ID ) ) ) {
			return '';
		}

		if ( VideoService::locked( $post ) ) {
			return wp_kses( get_the_password_form( $post ), Markup::password_form_tags() );
		}

		PublicAssets::enqueue();

		self::$rendered[ $post->ID ] = true;

		$card   =$this->videos->card( $post );
		$poster = '' !== $card['poster']
			? sprintf(
				'<img class="plvx-poster" src="%1$s"%2$s%3$s alt="" decoding="async" fetchpriority="high">',
				esc_url( $card['poster'] ),
				'' !== $card['poster_srcset'] ? ' srcset="' . esc_attr( $card['poster_srcset'] ) . '" sizes="100vw"' : '',
				$card['poster_width'] > 0 ? sprintf( ' width="%d" height="%d"', $card['poster_width'], $card['poster_height'] ) : ''
			)
			: '';

		/**
		 * Filter markup placed over the player, beside the stage the script replaces.
		 *
		 * @param string $overlay  HTML; passed through wp_kses_post().
		 * @param int    $video_id The video.
		 */
		$overlay = (string) apply_filters( 'plugixa_video_player_overlay', '', $post->ID );

		return sprintf(
			'<div class="plvx-root plvx-player %6$s" data-plvx-video="%1$d" data-plvx-autoplay="%2$s"><div class="plvx-stage" role="region" aria-label="%3$s">%4$s<span class="plvx-sr-only">%5$s</span></div>%7$s</div>',
			$post->ID,
			esc_attr( 'true' === $atts['autoplay'] ? '1' : '0' ),
			esc_attr( $card['title'] ),
			wp_kses( $poster, Markup::image_tags() ),
			esc_html( Strings::all()['loading_page'] ),
			esc_attr( Layout::align_class( (string) $atts['width'] ) ),
			wp_kses_post( $overlay )
		);
	}
}
