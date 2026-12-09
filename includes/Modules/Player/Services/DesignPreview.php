<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The real page inside the Appearance screen's frame.
 *
 * Only for staff who may change settings, with a nonce in the address, so nobody can be sent a link
 * that changes what a page looks like. The script only accepts messages from this same site.
 */
final class DesignPreview {

	public const PARAM = 'plvx_preview';

	public const NONCE = 'plugixa_video_design_preview';

	public static function active(): bool {
		$nonce = isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ self::PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this value IS the nonce, checked on the next line.

		return '' !== $nonce && false !== wp_verify_nonce( $nonce, self::NONCE ) && Capabilities::can_manage_settings();
	}

	/**
	 * The preview's address carries a nonce: no link on the page may pass it on in a Referer.
	 *
	 * @param array<string, string> $headers The headers WordPress is about to send.
	 * @return array<string, string>
	 */
	public static function headers( array $headers ): array {
		if ( self::active() ) {
			$headers['Referrer-Policy'] = 'no-referrer';
		}

		return $headers;
	}

	/**
	 * A layout to try without saving it.
	 */
	public static function layout(): string {
		if ( ! self::active() ) {
			return '';
		}

		return isset( $_GET['plvx_layout'] ) ? sanitize_key( wp_unslash( (string) $_GET['plvx_layout'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- active() checked the nonce.
	}

	/**
	 * Attach the listener to the page's scripts.
	 *
	 * @param string $handle A script handle that is on the page.
	 */
	public static function print_listener( string $handle ): void {
		if ( ! self::active() ) {
			return;
		}

		wp_add_inline_script(
			$handle,
			<<<'JS'
window.addEventListener('message', function (event) {
	if (event.origin !== window.location.origin || !event.data || event.data.type !== 'plvx:design') return;
	var style = document.getElementById('plvx-design-preview');
	if (!style) {
		style = document.createElement('style');
		style.id = 'plvx-design-preview';
		document.head.appendChild(style);
	}
	style.textContent = String(event.data.css || '');
	var look = event.data.appearance;
	document.querySelectorAll('.plvx-view').forEach(function (view) {
		view.setAttribute('data-plvx-appearance', look);
		if (look !== 'auto') view.setAttribute('data-plvx-scheme', look);
	});
	document.body.classList.toggle('plvx-page-dark', look === 'dark');
	document.body.classList.toggle('plvx-page-light', look === 'light');
});
JS
		);
	}
}
