<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allow-lists for HTML the plugin prints but did not build on the same line: a filter's result, a
 * rendered shortcode, a block template. Each echo calls wp_kses() itself with one of these, so
 * nothing reaches the page on the strength of "it was escaped earlier".
 */
final class Markup {

	/**
	 * A view's loading placeholder (an add-on may supply one): empty boxes, no data, no links.
	 */
	public static function skeleton( string $html ): string {
		$box = array(
			'class'       => true,
			'aria-hidden' => true,
		);

		return wp_kses(
			$html,
			array(
				'i'    => $box,
				'div'  => $box,
				'span' => $box,
			)
		);
	}

	/**
	 * A poster `<img>` and nothing else.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function image_tags(): array {
		return array( 'img' => self::view_tags()['img'] );
	}

	/**
	 * WordPress's post password form (themes and plugins may change it through `the_password_form`):
	 * the form, its text and its fields, nothing that runs.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function password_form_tags(): array {
		$common = array(
			'class' => true,
			'id'    => true,
		);

		return array(
			'form'   => $common + array(
				'action' => true,
				'method' => true,
			),
			'p'      => $common,
			'div'    => $common,
			'span'   => $common,
			'strong' => $common,
			'label'  => $common + array( 'for' => true ),
			'input'  => $common + array(
				'type'         => true,
				'name'         => true,
				'value'        => true,
				'size'         => true,
				'autocomplete' => true,
				'required'     => true,
				'spellcheck'   => true,
			),
			'button' => $common + array(
				'type'  => true,
				'name'  => true,
				'value' => true,
			),
		);
	}

	/**
	 * The plugin's own rendered markup (players, views, block templates) as a widget or a template
	 * prints it, for `wp_kses()` called on the echo line itself. Post HTML (which keeps data-* and
	 * aria-label) plus the loading-state aria attributes and what the poster image carries.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function view_tags(): array {
		$tags = wp_kses_allowed_html( 'post' );

		// Core's global list has only a few aria-* names; the views' loading states use these.
		foreach ( $tags as $name => $attributes ) {
			$tags[ $name ] = (array) $attributes + array(
				'aria-busy' => true,
				'aria-live' => true,
				'role'      => true,
			);
		}

		$tags['img'] = ( $tags['img'] ?? array() ) + array(
			'srcset'        => true,
			'sizes'         => true,
			'decoding'      => true,
			'loading'       => true,
			'fetchpriority' => true,
		);

		// A view may hold a password-protected video's form (the player shortcode prints it), and a
		// block or template passes that through here again: core's post list has no `input`.
		foreach ( self::password_form_tags() as $name => $attributes ) {
			$tags[ $name ] = (array) ( $tags[ $name ] ?? array() ) + $attributes;
		}

		return $tags;
	}
}
