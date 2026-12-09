<?php
/**
 * Keep the Freemius pricing and checkout screen out of wp-admin.
 *
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\App;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NO FREEMIUS PRICING PAGE INSIDE WP-ADMIN.
 *
 * The SDK's own Upgrade page runs its pricing app, and that app loads Google Analytics. WordPress.org
 * does not allow analytics on admin screens, even behind an opt-in (plugixa-car-wash review, Nov 2026).
 * With a pricing URL and a checkout URL set, the SDK registers its "Upgrade" menu item and plugin-row
 * link as plain links to the plans page on plugixa.com instead, and never renders the pricing screen.
 * The admin app's own plans link goes to the same page.
 *
 * A link a site manager clicks, never a request the plugin makes.
 */
final class FreemiusPricing {

	/**
	 * @param object $fs The plugin's Freemius instance.
	 */
	public static function register( object $fs ): void {
		$fs->add_filter( 'pricing_url', array( self::class, 'url' ) );
		$fs->add_filter( 'checkout_url', array( self::class, 'url' ) );
	}

	/**
	 * The plans page, whatever URL the SDK built.
	 */
	public static function url(): string {
		return Edition::PRICING_URL;
	}
}
