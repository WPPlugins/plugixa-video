<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Admin;

use PlugixaVideo\Core\Activator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells an administrator that a database update failed, with the reason and a "Try again" button.
 *
 * Shown only while Activator::FAILURE_OPTION exists, only to those who can activate plugins, and
 * only on the dashboard, the plugins screen and the plugin's own pages — never as a site-wide nag.
 */
final class MigrationNotice {

	public const ACTION = 'plugixa_video_retry_migration';

	public function register_hooks(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'retry' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! $this->on_relevant_screen() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show after our own redirect.
		$result = isset( $_GET['plvx_migration'] ) ? sanitize_key( wp_unslash( $_GET['plvx_migration'] ) ) : '';
		if ( 'done' === $result ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Plugixa Video finished updating its database.', 'plugixa-video' ) );

			return;
		}

		$failure = get_option( Activator::FAILURE_OPTION );
		if ( ! is_array( $failure ) || empty( $failure['modules'] ) ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'Plugixa Video could not finish updating its database.', 'plugixa-video' ); ?></strong>
				<?php esc_html_e( 'The parts listed below may not work until it does. It tries again by itself every hour.', 'plugixa-video' ); ?></p>
			<ul>
				<?php foreach ( (array) $failure['modules'] as $module => $reason ) : ?>
					<?php // Decoded first: a reason thrown already escaped (Schema::delta) must not show its entities. ?>
					<li><code><?php echo esc_html( (string) $module ); ?></code> — <?php echo esc_html( wp_specialchars_decode( (string) $reason, ENT_QUOTES ) ); ?></li>
				<?php endforeach; ?>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Try again', 'plugixa-video' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	public function retry(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'plugixa-video' ), 403 );
		}

		check_admin_referer( self::ACTION );

		$failures = Activator::migrate();
		if ( ! $failures ) {
			update_option( Activator::FLUSH_OPTION, 1 );
		}

		$back = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'plvx_migration', $failures ? 'failed' : 'done', $back ? $back : admin_url( 'plugins.php' ) ) );
		exit;
	}

	private function on_relevant_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}

		return in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || str_contains( (string) $screen->id, 'plugixa-video' );
	}
}
