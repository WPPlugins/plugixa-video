<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Elementor;

use Elementor\Controls_Manager;
use Elementor\Plugin as Elementor;
use Elementor\Widget_Base;
use PlugixaVideo\Core\Security\Markup;
use PlugixaVideo\Modules\Player\Services\Block;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One public view as an Elementor widget, printed by the same shortcode as the block. Loaded only
 * when Elementor asks for its widgets, so it is never read on a site without Elementor.
 *
 * Each view is its own small subclass because Elementor rebuilds a widget from its class name alone.
 */
abstract class ViewWidget extends Widget_Base {

	/**
	 * How many records the picker lists, newest first. Beyond that, the ID field finds the rest.
	 */
	private const PICKER_LIMIT = 500;

	/**
	 * The shortcode this widget prints.
	 */
	abstract protected function tag(): string;

	/**
	 * The post type to pick one record of; empty when there is nothing to pick.
	 */
	protected function record_type(): string {
		return '';
	}

	/**
	 * @return array<string, string> What Block::views() says about this view.
	 */
	protected function view(): array {
		foreach ( Block::views() as $view ) {
			if ( $view['tag'] === $this->tag() ) {
				return $view;
			}
		}

		return array(
			'title'   => '',
			'label'   => '',
			'preview' => '',
			'icon'    => '',
		);
	}

	public function get_name(): string {
		return 'plugixa_video_' . str_replace( 'plvx_', '', $this->tag() );
	}

	public function get_title(): string {
		return $this->view()['title'];
	}

	public function get_categories(): array {
		return array( Widgets::CATEGORY );
	}

	public function get_keywords(): array {
		return array( 'video', 'plugixa' );
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'content',
			array(
				'label' => $this->get_title(),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_view_controls();

		$this->end_controls_section();
	}

	protected function add_view_controls(): void {
		if ( '' !== $this->record_type() ) {
			$this->add_record_controls( $this->view()['label'] );
		} else {
			$this->add_control(
				'about',
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html( $this->view()['preview'] ),
					'content_classes' => 'elementor-descriptor',
				)
			);
		}
	}

	protected function add_record_controls( string $label ): void {
		$this->add_control(
			'record',
			array(
				'label'       => $label,
				'type'        => Controls_Manager::SELECT2,
				'label_block' => true,
				'options'     => $this->records(),
			)
		);

		$this->add_control(
			'record_id',
			array(
				'label'       => __( 'Not in the list? Enter its ID', 'plugixa-video' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'description' => __( 'The list shows the newest 500. An ID here wins over the list.', 'plugixa-video' ),
			)
		);
	}

	/**
	 * @return array<int, string> Post ID => title.
	 */
	private function records(): array {
		$posts = get_posts(
			array(
				'post_type'        => $this->record_type(),
				'post_status'      => array( 'publish', 'plvx_unlisted', 'private' ),
				'numberposts'      => self::PICKER_LIMIT,
				'suppress_filters' => false,
			)
		);

		$records = array();
		foreach ( $posts as $post ) {
			$records[ $post->ID ] = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
		}

		return $records;
	}

	protected function chosen_id(): int {
		$settings = $this->get_settings_for_display();

		return absint( $settings['record_id'] ?? 0 ) ?: absint( $settings['record'] ?? 0 );
	}

	protected function render(): void {
		$id      = $this->chosen_id();
		$missing = '' !== $this->record_type() && 0 === $id;

		// The public app does not run in the editor, so its preview is a labelled box.
		if ( Elementor::$instance->editor->is_edit_mode() ) {
			$this->placeholder( $missing ? $this->view()['preview'] : $this->preview_text( $id ) );
			return;
		}

		if ( ! $missing ) {
			echo wp_kses( do_shortcode( $this->shortcode( $id ) ), Markup::view_tags() );
		}
	}

	protected function preview_text( int $id ): string {
		return 0 === $id ? $this->view()['preview'] : get_the_title( $id );
	}

	/**
	 * Always the column's width: the site's full-width setting would break out of an Elementor column.
	 */
	protected function shortcode( int $id ): string {
		return sprintf( '[%s id="%d" width="content"]', $this->tag(), $id );
	}

	private function placeholder( string $text ): void {
		printf(
			'<div style="padding:32px 16px;border:1px dashed currentColor;border-radius:8px;text-align:center;opacity:.8"><strong>%s</strong><br>%s</div>',
			esc_html( $this->get_title() ),
			esc_html( $text )
		);
	}
}
