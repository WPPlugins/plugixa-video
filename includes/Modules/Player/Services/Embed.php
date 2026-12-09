<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Security\Markup;
use PlugixaVideo\Modules\Videos\PostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * oEmbed (spec §3.1): pasting a video's URL into another WordPress site embeds the player.
 *
 * WordPress already answers oEmbed for public post types (/wp-json/oembed/1.0/embed) with an iframe
 * of `<permalink>/embed/`. That page shows an excerpt; for videos it shows the player instead. The
 * access check is unchanged — the player inside the iframe still asks `/source`.
 */
final class Embed {

	public function __construct( private readonly Shortcode $shortcode ) {}

	public function register(): void {
		add_filter( 'the_excerpt_embed', array( $this, 'player' ) );

		// The embed template has its own footer; it prints classic scripts but not script modules.
		add_action(
			'embed_footer',
			static function (): void {
				$modules = wp_script_modules();
				foreach ( array( 'print_import_map', 'print_enqueued_script_modules' ) as $method ) {
					if ( method_exists( $modules, $method ) ) {
						$modules->$method();
					}
				}
			},
			25
		);
	}

	public function player( string $excerpt ): string {
		if ( PostType::NAME !== get_post_type() ) {
			return $excerpt;
		}

		return wp_kses( $this->shortcode->render( array( 'id' => (string) get_the_ID() ) ), Markup::view_tags() );
	}
}
