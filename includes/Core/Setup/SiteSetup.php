<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Setup;

use PlugixaVideo\Core\Admin\Admin;
use PlugixaVideo\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the first-run wizard does: report what this server can do, and create the public pages.
 *
 * Nothing here runs by itself. The pages and the menu change only when the owner confirms, and
 * running it again reuses what exists, so it can never leave duplicate pages or menu items.
 */
final class SiteSetup {

	/** Set once the owner finished or skipped the wizard. */
	public const DONE_OPTION = 'plugixa_video_setup_done';

	/** Asks the next admin request to open the wizard, once, after activation. */
	public const REDIRECT_OPTION = 'plugixa_video_setup_redirect';

	/** Set while the owner has put the getting-started checklist away. */
	public const CHECKLIST_HIDDEN_OPTION = 'plugixa_video_checklist_hidden';

	/** The block template for pages holding a view: no page title, full width. */
	private const PAGE_TEMPLATE = 'plvx-full-width';

	/**
	 * Called on activation. A site that already has videos does not need a tour.
	 */
	public static function request_redirect(): void {
		if ( self::wizard_is_due() ) {
			update_option( self::REDIRECT_OPTION, 1, false );
		}
	}

	/**
	 * Where the licensing opt-in goes once answered, either way. Its screen replaces the page the
	 * activation redirect opened, so without this the wizard would never be seen.
	 *
	 * Asked several times per answer, also while the opt-in is only being drawn, so it must not
	 * use anything up.
	 */
	public static function after_opt_in_url( string $url ): string {
		return self::wizard_is_due() ? admin_url( 'admin.php?page=' . Admin::SLUG . '#/setup' ) : $url;
	}

	private static function wizard_is_due(): bool {
		if ( get_option( self::DONE_OPTION ) ) {
			return false;
		}

		return ! get_posts(
			array(
				'post_type'   => 'plvx_video',
				'post_status' => array( 'publish', 'plvx_unlisted', 'future', 'pending', 'draft', 'private' ),
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$status = array(
			'done'     => (bool) get_option( self::DONE_OPTION ),
			'pages'    => array_map(
				fn( array $page ): array => array(
					'key'   => $page['key'],
					'title' => $page['title'],
					'url'   => $this->find_page( $page ) > 0 ? (string) get_permalink( $this->find_page( $page ) ) : '',
				),
				$this->pages()
			),
			'can_menu' => current_user_can( 'edit_theme_options' ),
		);

		/**
		 * Filter what the setup wizard is told: an add-on with a step of its own adds what it needs.
		 *
		 * @param array<string, mixed> $status
		 */
		return (array) apply_filters( 'plugixa_video_setup_status', $status );
	}

	/**
	 * Create the missing pages, assign them, and optionally add them to the site's menu.
	 *
	 * @return array{pages: array<string, array{title:string, url:string}>, menu: string} `menu` is
	 *         `added`, `automatic` (the theme lists pages by itself) or `manual` (the owner must do it).
	 */
	public function create_pages( bool $add_to_menu ): array {
		$assigned = array();
		$result   = array();

		foreach ( $this->pages() as $page ) {
			$id = $this->find_page( $page );

			if ( 0 === $id ) {
				$id = $this->insert_page( $page );
			}

			if ( $id > 0 ) {
				$assigned[ $page['key'] ] = $id;
				$result[ $page['key'] ]   = array(
					'title' => get_the_title( $id ),
					'url'   => (string) get_permalink( $id ),
				);
			}
		}

		if ( $assigned ) {
			Settings::save( $assigned );
		}

		return array(
			'pages' => $result,
			'menu'  => $add_to_menu && current_user_can( 'edit_theme_options' ) ? $this->add_to_menu( array_values( $assigned ) ) : 'manual',
		);
	}

	public function finish(): void {
		update_option( self::DONE_OPTION, 1 );
	}

	/**
	 * The getting-started steps. Each is read from the site as it is now, never ticked by hand, so a
	 * step done another way counts and a deleted video undoes one.
	 *
	 * @return array{hidden:bool, steps: array<int, array{key:string, done:bool}>, draft_id:int, watch_url:string}
	 */
	public function checklist(): array {
		$draft     = $this->video_ids( array( 'draft', 'pending', 'private', 'future' ) );
		$published = $this->video_ids( array( 'publish' ) );
		$watched   = $this->video_ids(
			array( 'publish' ),
			array(
				array(
					'key'     => '_plvx_views',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			)
		);
		$missing   = array_filter( $this->pages(), fn( array $page ): bool => 0 === $this->find_page( $page ) );

		return array(
			'hidden'    => (bool) get_option( self::CHECKLIST_HIDDEN_OPTION ),
			'steps'     => array(
				array(
					'key'  => 'add_video',
					'done' => $draft || $published,
				),
				array(
					'key'  => 'publish_video',
					'done' => (bool) $published,
				),
				array(
					'key'  => 'pages',
					'done' => ! $missing,
				),
				array(
					'key'  => 'watch',
					'done' => (bool) $watched,
				),
			),
			'draft_id'  => $draft ? $draft[0] : 0,
			'watch_url' => $published ? (string) get_permalink( $published[0] ) : '',
		);
	}

	public function hide_checklist( bool $hidden ): void {
		update_option( self::CHECKLIST_HIDDEN_OPTION, $hidden ? 1 : 0 );
	}

	/**
	 * The newest video in these statuses, if any: one is all the checklist needs.
	 *
	 * @param string[]                         $statuses
	 * @param array<int, array<string, mixed>> $meta_query
	 * @return int[]
	 */
	private function video_ids( array $statuses, array $meta_query = array() ): array {
		return get_posts(
			array(
				'post_type'   => 'plvx_video',
				'post_status' => $statuses,
				'numberposts' => 1,
				'fields'      => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one row, on a screen only settings staff open.
				'meta_query'  => $meta_query,
			)
		);
	}

	/**
	 * @return array<int, array{key:string, title:string, shortcode:string}>
	 */
	private function pages(): array {
		/**
		 * The public pages the wizard offers. A module adds its own while it is switched on.
		 *
		 * @param array<int, array{key:string, title:string, shortcode:string}> $pages `key` is the setting holding the page id.
		 */
		return (array) apply_filters(
			'plugixa_video_setup_pages',
			array(
				array(
					'key'       => 'browse_page',
					'title'     => __( 'Videos', 'plugixa-video' ),
					'shortcode' => 'plvx_browse',
				),
			)
		);
	}

	/**
	 * The page already doing this job: the assigned one, or any published page holding the shortcode.
	 *
	 * @param array{key:string, title:string, shortcode:string} $page
	 */
	private function find_page( array $page ): int {
		global $wpdb;

		$assigned = (int) Settings::get( $page['key'], 0 );
		if ( $assigned > 0 && 'publish' === get_post_status( $assigned ) ) {
			return $assigned;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off search of page content during setup.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT ID FROM %i WHERE post_type = %s AND post_status = %s AND post_content LIKE %s ORDER BY ID ASC LIMIT 1',
				$wpdb->posts,
				'page',
				'publish',
				'%' . $wpdb->esc_like( '[' . $page['shortcode'] ) . '%'
			)
		);
	}

	/**
	 * @param array{key:string, title:string, shortcode:string} $page
	 */
	private function insert_page( array $page ): int {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $page['title'],
				'post_content' => "<!-- wp:shortcode -->\n[" . $page['shortcode'] . "]\n<!-- /wp:shortcode -->",
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return 0;
		}

		if ( wp_is_block_theme() ) {
			update_post_meta( $id, '_wp_page_template', self::PAGE_TEMPLATE );
		}

		return $id;
	}

	/**
	 * @param int[] $page_ids
	 */
	private function add_to_menu( array $page_ids ): string {
		return wp_is_block_theme() ? $this->add_to_navigation_block( $page_ids ) : $this->add_to_classic_menu( $page_ids );
	}

	/**
	 * @param int[] $page_ids
	 */
	private function add_to_navigation_block( array $page_ids ): string {
		$navigation = get_posts(
			array(
				'post_type'   => 'wp_navigation',
				'post_status' => 'publish',
				'numberposts' => 1,
			)
		);

		// With no saved navigation, the block lists the site's pages by itself.
		if ( ! $navigation ) {
			return 'automatic';
		}

		$content = $navigation[0]->post_content;
		if ( str_contains( $content, '<!-- wp:page-list' ) ) {
			return 'automatic';
		}

		foreach ( $page_ids as $id ) {
			if ( 1 !== preg_match( '/<!-- wp:navigation-link [^>]*"id":' . $id . '\b/', $content ) ) {
				$content .= "\n" . get_comment_delimited_block_content(
					'core/navigation-link',
					array(
						'label' => get_the_title( $id ),
						'type'  => 'page',
						'id'    => $id,
						'url'   => get_permalink( $id ),
						'kind'  => 'post-type',
					),
					''
				);
			}
		}

		wp_update_post(
			array(
				'ID'           => $navigation[0]->ID,
				'post_content' => wp_slash( $content ),
			)
		);

		return 'added';
	}

	/**
	 * @param int[] $page_ids
	 */
	private function add_to_classic_menu( array $page_ids ): string {
		$locations = array_filter( (array) get_nav_menu_locations() );
		$menu      = (int) reset( $locations );

		// A menu is never created or assigned to a location for the owner: that changes how their site looks.
		if ( $menu <= 0 ) {
			return 'manual';
		}

		$present = array_map( static fn( $item ): int => (int) $item->object_id, (array) wp_get_nav_menu_items( $menu ) );

		foreach ( array_diff( $page_ids, $present ) as $id ) {
			wp_update_nav_menu_item(
				$menu,
				0,
				array(
					'menu-item-title'     => get_the_title( $id ),
					'menu-item-object'    => 'page',
					'menu-item-object-id' => $id,
					'menu-item-type'      => 'post_type',
					'menu-item-status'    => 'publish',
				)
			);
		}

		return 'added';
	}
}
