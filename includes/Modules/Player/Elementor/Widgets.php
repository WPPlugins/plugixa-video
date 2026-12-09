<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Offers the player and the views in Elementor. The hooks only fire when Elementor is active, and
 * the widget classes, which need Elementor's, are only loaded from them.
 */
final class Widgets {

	public const CATEGORY = 'plugixa-video';

	/**
	 * @param array<string, bool> $apps Module id => running. A switched-off app's widget is not offered.
	 */
	public static function register( array $apps ): void {
		add_action(
			'elementor/elements/categories_registered',
			static function ( $manager ): void {
				$manager->add_category( self::CATEGORY, array( 'title' => __( 'Plugixa Video', 'plugixa-video' ) ) );
			}
		);

		add_action(
			'elementor/widgets/register',
			static function ( $manager ) use ( $apps ): void {
				$widgets = array(
					VideoWidget::class    => 'videos',
					BrowseWidget::class   => 'videos',
					LibraryWidget::class  => 'library',
					ChannelsWidget::class => 'channels',
					ChannelWidget::class  => 'channels',
					PlaylistWidget::class => 'playlists',
				);

				/**
				 * Filter the Elementor widgets: class name => the app that must be running.
				 *
				 * @param array<class-string, string> $widgets
				 */
				$widgets = (array) apply_filters( 'plugixa_video_elementor_widgets', $widgets );

				foreach ( $widgets as $class => $app ) {
					if ( $apps[ $app ] ?? true ) {
						$manager->register( new $class() );
					}
				}
			}
		);
	}
}
