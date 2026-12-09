<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation. Never touches data — that is the Uninstaller's decision.
 */
final class Deactivator {

	/** Every hook the plugin schedules, WP-cron or Action Scheduler, starts with this. */
	public const HOOK_PREFIX = 'plugixa_video_';

	/** The Action Scheduler group of the plugin's background jobs. */
	public const JOB_GROUP = 'plugixa-video';

	public static function deactivate(): void {
		/**
		 * Fires on deactivation so modules can unschedule their own jobs.
		 */
		do_action( 'plugixa_video_deactivated' );

		self::clear_schedules();

		flush_rewrite_rules( false );
	}

	/**
	 * Unschedule every job of the plugin: WP-cron events and queued background jobs. By prefix, so a
	 * module needs no listener of its own. A job left queued after deactivation would run later with
	 * no callback, or against a deleted video.
	 */
	public static function clear_schedules(): void {
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, self::HOOK_PREFIX ) ) {
					wp_clear_scheduled_hook( (string) $hook );
				}
			}
		}

		if ( function_exists( 'as_unschedule_all_actions' ) && class_exists( '\ActionScheduler' ) && \ActionScheduler::is_initialized() ) {
			as_unschedule_all_actions( '', array(), self::JOB_GROUP );

			return;
		}

		// Not booted (an uninstall request): remove the pending rows of this plugin's hooks directly.
		global $wpdb;
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checking whether Action Scheduler's table exists; nothing to cache.
		if ( $actions !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions ) ) ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- deleting this plugin's own pending jobs from Action Scheduler's table, which has no API before it boots.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE hook LIKE %s AND status = %s', $actions, $wpdb->esc_like( self::HOOK_PREFIX ) . '%', 'pending' ) );
	}
}
