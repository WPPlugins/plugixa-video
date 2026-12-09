<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Elementor;

use Elementor\Controls_Manager;
use PlugixaVideo\Modules\Player\Services\Shortcode;
use PlugixaVideo\Modules\Videos\PostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The player, one chosen video.
 */
final class VideoWidget extends ViewWidget {

	protected function tag(): string {
		return Shortcode::TAG;
	}

	protected function record_type(): string {
		return PostType::NAME;
	}

	protected function view(): array {
		return array(
			'title'   => __( 'Plugixa Video', 'plugixa-video' ),
			'label'   => __( 'Video', 'plugixa-video' ),
			'preview' => __( 'Choose the video to show.', 'plugixa-video' ),
			'icon'    => '',
		);
	}

	public function get_icon(): string {
		return 'eicon-youtube';
	}

	protected function add_view_controls(): void {
		$this->add_record_controls( $this->view()['label'] );

		$this->add_control(
			'autoplay',
			array(
				'label'        => __( 'Autoplay', 'plugixa-video' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => __( 'Browsers usually refuse autoplay until the viewer has interacted with your site.', 'plugixa-video' ),
			)
		);
	}

	protected function shortcode( int $id ): string {
		$autoplay = 'yes' === ( $this->get_settings_for_display()['autoplay'] ?? '' ) ? 'true' : 'false';

		return sprintf( '[%s id="%d" autoplay="%s" width="content"]', self::tag(), $id, $autoplay );
	}
}
