<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\VideoService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Video data inside core blocks: a Heading showing the title, a Paragraph the view count, a Button
 * linking to the channel. Public fields only; a password-protected video gives nothing away.
 */
final class VideoBindings {

	public const SOURCE = 'plugixa-video/video';

	public function __construct( private readonly VideoService $videos ) {}

	public function register(): void {
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'Video', 'plugixa-video' ),
				'get_value_callback' => array( $this, 'value' ),
				'uses_context'       => array( 'postId' ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $args  The binding's arguments; `key` names the field.
	 * @param \WP_Block            $block The block being rendered.
	 */
	public function value( array $args, \WP_Block $block ): ?string {
		$id   = absint( $block->context['postId'] ?? 0 ) ?: (int) get_queried_object_id();
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post instanceof \WP_Post || PostType::NAME !== $post->post_type || VideoService::locked( $post ) ) {
			return null;
		}

		if ( ! in_array( $post->post_status, PostType::WATCHABLE, true ) && ! current_user_can( 'edit_post', $post->ID ) ) {
			return null;
		}

		return self::field( (string) ( $args['key'] ?? '' ), $this->videos->card( $post ) );
	}

	/**
	 * @param array<string, mixed> $card What every public list already shows of a video.
	 */
	public static function field( string $key, array $card ): ?string {
		$fields = array(
			'title'     => $card['title'] ?? null,
			'views'     => isset( $card['views'] ) ? number_format_i18n( (int) $card['views'] ) : null,
			'duration'  => $card['duration_label'] ?? ( isset( $card['duration'] ) ? self::clock( (int) $card['duration'] ) : null ),
			'date'      => isset( $card['date'] ) ? date_i18n( (string) get_option( 'date_format' ), (int) strtotime( (string) $card['date'] ) ) : null,
			'channel'   => $card['channel'] ?? ( $card['channel_title'] ?? null ),
			'permalink' => $card['permalink'] ?? null,
			'poster'    => $card['poster'] ?? null,
		);

		/**
		 * Filter the fields a block can bind to.
		 *
		 * @param array<string, mixed> $fields Field => value.
		 * @param array<string, mixed> $card   The video's public card.
		 */
		$fields = (array) apply_filters( 'plugixa_video_binding_fields', $fields, $card );
		$value  = $fields[ $key ] ?? null;

		return null === $value ? null : (string) $value;
	}

	private static function clock( int $seconds ): string {
		return $seconds >= 3600 ? gmdate( 'G:i:s', $seconds ) : gmdate( 'i:s', $seconds );
	}
}
