<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Services;

use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Core\Files\AttachmentRef;
use PlugixaVideo\Core\Filters\PostQuery;
use PlugixaVideo\Core\Http\TypedInput;
use PlugixaVideo\Core\Security\PostCaps;
use PlugixaVideo\Modules\Catalog\Module as Catalog;
use PlugixaVideo\Modules\Videos\PostType;
use WP_Error;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, validates and writes videos.
 *
 * TWO SHAPES, AND THE DIFFERENCE IS THE SECURITY BOUNDARY. `admin()` carries the source URL and
 * is only ever returned to back-office users. `card()` is what the public list and detail routes
 * return: it never contains the URL, which is handed out by `/videos/{id}/source` only after the
 * access check.
 *
 * Add-ons store their own fields on a video through four filters, all keyed by field name:
 * `plugixa_video_sanitize_video` (validate and clean), `plugixa_video_video_meta` (what to store),
 * `plugixa_video_admin_video` and `plugixa_video_card` (what to read back). A field nobody handles
 * is left as stored.
 */
final class VideoService {

	/** Statuses the back office reads; `future` is a scheduled release (spec §3.6). */
	public const STATUSES = array( 'publish', PostType::UNLISTED, 'future', 'pending', 'draft', 'private' );

	/** Statuses a writer may set. `future` is not one: it follows from a release date ahead. */
	private const WRITABLE_STATUSES = array( 'publish', PostType::UNLISTED, 'pending', 'draft', 'private' );

	/** Duration filter buckets, in seconds: [min, max). */
	public const DURATIONS = array(
		'short'  => array( 0, 240 ),
		'medium' => array( 240, 1200 ),
		'long'   => array( 1200, PHP_INT_MAX ),
	);

	public function find( int $id ): ?WP_Post {
		$post = get_post( $id );

		return $post instanceof WP_Post && PostType::NAME === $post->post_type ? $post : null;
	}

	/**
	 * @param array{per_page:int, page:int, search:string, order:string} $args
	 * @param string[]                                                    $statuses
	 * @param array<string, mixed>                                        $filters  access, category, tag, channel,
	 *                                                                              type, duration, orderby,
	 *                                                                              include, exclude, author,
	 *                                                                              where (compiled drawer filters),
	 *                                                                              and add-on filters.
	 * @return array{items: WP_Post[], total: int, pages: int}
	 */
	public function query( array $args, array $statuses, array $filters = array() ): array {
		$query_args = array(
			'post_type'      => PostType::NAME,
			'post_status'    => $statuses,
			'posts_per_page' => $args['per_page'],
			'paged'          => $args['page'],
			'orderby'        => 'date',
			'order'          => $args['order'],
			's'              => $args['search'],
			'no_found_rows'  => false,
		);

		$meta = array();

		foreach (
			array(
				'access'  => PostType::META_ACCESS,
				'type'    => PostType::META_TYPE,
				'channel' => PostType::META_CHANNEL,
			) as $filter => $key
		) {
			$value = $filters[ $filter ] ?? '';
			if ( '' !== $value && null !== $value && 0 !== $value ) {
				$meta[] = array(
					'key'     => $key,
					'value'   => is_array( $value ) ? array_map( 'strval', $value ) : (string) $value,
					'compare' => is_array( $value ) ? 'IN' : '=',
				);
			}
		}

		$duration = (string) ( $filters['duration'] ?? '' );
		if ( isset( self::DURATIONS[ $duration ] ) ) {
			list( $min, $max ) = self::DURATIONS[ $duration ];
			$meta[]            = array(
				'key'     => PostType::META_DURATION,
				'value'   => array( $min, min( $max, 2147483647 ) ),
				'type'    => 'NUMERIC',
				'compare' => 'BETWEEN',
			);
		}

		if ( $meta ) {
			$query_args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- list filters on indexed meta_key, paginated.
		}

		$tax = array();
		foreach ( array( 'category' => Catalog::CATEGORY, 'tag' => Catalog::TAG ) as $filter => $taxonomy ) {
			$term = absint( $filters[ $filter ] ?? 0 );
			if ( $term > 0 ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'terms'    => array( $term ),
				);
			}
		}
		if ( $tax ) {
			$query_args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- list filter, paginated.
		}

		$orderby = (string) ( $filters['orderby'] ?? 'date' );
		if ( 'views' === $orderby ) {
			// A plain meta_key sort is an INNER JOIN and drops never-viewed videos.
			$query_args = PostQuery::sort_by_meta( $query_args, PostType::META_VIEWS, (string) $args['order'] );
		} elseif ( 'title' === $orderby ) {
			$query_args['orderby'] = 'title';
		}

		if ( ! empty( $filters['include'] ) ) {
			$query_args['post__in'] = array_map( 'absint', (array) $filters['include'] );
			$query_args['orderby']  = 'post__in';
		}

		if ( ! empty( $filters['exclude'] ) ) {
			$query_args['post__not_in'] = array_map( 'absint', (array) $filters['exclude'] ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- excludes the current video from short lists.
		}

		if ( ! empty( $filters['author'] ) ) {
			$query_args['author'] = absint( $filters['author'] );
		}

		/**
		 * Filter the WP_Query arguments of a video list, for an add-on's own list filters.
		 *
		 * @param array<string, mixed> $query_args
		 * @param array<string, mixed> $filters
		 */
		$query_args = (array) apply_filters( 'plugixa_video_video_query', $query_args, $filters );

		$query = new WP_Query( PostQuery::apply( $query_args, 'video', (string) ( $filters['where'] ?? '' ), $args['search'] ) );

		return array(
			'items' => $query->posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * The public shape. Never contains the source URL.
	 *
	 * @return array<string, mixed>
	 */
	public function card( WP_Post $post ): array {
		$id      = $post->ID;
		$locked  = self::locked( $post );
		$channel = (int) get_post_meta( $id, PostType::META_CHANNEL, true );

		$image = $locked ? array() : $this->poster_image( $id );

		$card = array(
			'id'          => $id,
			'title'       => Posts::plain_title( $post ),
			'excerpt'     => $locked ? '' : self::excerpt( $post ),
			'source'      => $this->meta_string( $id, PostType::META_SOURCE, 'mp4' ),
			'type'        => $this->type( $id ),
			'poster'      => $locked ? '' : $this->poster_url( $id ),
			'poster_srcset' => $image['srcset'] ?? '',
			'poster_width'  => $image['width'] ?? 0,
			'poster_height' => $image['height'] ?? 0,
			'duration'    => (int) get_post_meta( $id, PostType::META_DURATION, true ),
			'access'      => $this->access( $id ),
			'channel_id'  => $channel,
			'channel'     => $channel > 0 ? Posts::plain_title( $channel ) : '',
			'views'       => (int) get_post_meta( $id, PostType::META_VIEWS, true ),
			'likes'       => (int) get_post_meta( $id, '_plvx_likes', true ),
			'categories'  => $this->term_ids( $id, Catalog::CATEGORY ),
			'permalink'   => get_permalink( $post ),
			'date'        => get_post_time( 'c', true, $post ),
			'status'      => $post->post_status,
			'coming_soon' => 'future' === $post->post_status,
		);

		/**
		 * Filter the public shape of a video. Never add anything a visitor may not see.
		 *
		 * @param array<string, mixed> $card
		 * @param WP_Post              $post
		 */
		return (array) apply_filters( 'plugixa_video_card', $card, $post );
	}

	/**
	 * The back-office shape: the card plus everything needed to edit it.
	 *
	 * @return array<string, mixed>
	 */
	public function admin( WP_Post $post ): array {
		$id = $post->ID;

		$admin = array_merge(
			$this->card( $post ),
			array(
				'description'  => $post->post_content,
				'url'          => $this->meta_string( $id, PostType::META_URL, '' ),
				'poster_id'    => (int) get_post_meta( $id, PostType::META_POSTER, true ),
				'tags'         => $this->term_ids( $id, Catalog::TAG ),
				'comments'     => 'open' === $post->comment_status,
				// Local site time, the form's datetime-local value.
				'release_date' => get_post_time( 'Y-m-d\TH:i', false, $post ),
				'author'       => (int) $post->post_author,
				'modified'     => get_post_modified_time( 'c', true, $post ),
				'password'     => $post->post_password,
			)
		);

		/**
		 * Filter the back-office shape of a video: add-ons add the fields they store.
		 *
		 * @param array<string, mixed> $admin
		 * @param WP_Post              $post
		 */
		return (array) apply_filters( 'plugixa_video_admin_video', $admin, $post );
	}

	/**
	 * Load what a page of video cards reads (posts, meta, terms, poster images, channels) in a few
	 * queries, before the cards are built: every list calls this first, so a list costs the same
	 * whatever its length.
	 *
	 * @param array<int, WP_Post|int> $videos
	 */
	public function prime( array $videos ): void {
		$ids = array_values( array_unique( array_filter( array_map( static fn( $v ): int => $v instanceof WP_Post ? $v->ID : absint( $v ), $videos ) ) ) );
		if ( ! $ids ) {
			return;
		}

		_prime_post_caches( $ids, true, false );

		// One meta query for the whole page; the posters and channels are read from its result.
		$meta    = (array) update_meta_cache( 'post', $ids );
		$related = array();
		foreach ( $meta as $fields ) {
			$related[] = (int) ( $fields[ PostType::META_POSTER ][0] ?? 0 );
			$related[] = (int) ( $fields[ PostType::META_CHANNEL ][0] ?? 0 );
		}
		$related = array_values( array_unique( array_filter( $related ) ) );
		if ( $related ) {
			_prime_post_caches( $related, false, true );
		}

		/**
		 * Fires after a page of videos was primed: an add-on primes what its card fields read.
		 *
		 * @param int[] $ids
		 */
		do_action( 'plugixa_video_prime_videos', $ids );
	}

	/**
	 * May `$viewer` see `$video` listed inside a container (a playlist, a series)?
	 *
	 * The ONE rule for every list of videos that hangs off another record. Owning or managing the
	 * container gives no right over the videos in it: a member's playlist can hold somebody else's
	 * video that later went draft or private, and a series can hold another author's draft episode.
	 * Covers and counts go through this too, so a hidden video's poster never reaches a public card.
	 */
	public function listable_to( WP_Post $video, int $viewer ): bool {
		// Whoever may edit the video sees it, drafts included; that is a right on the video itself.
		if ( $viewer > 0 && user_can( $viewer, 'edit_post', $video->ID ) ) {
			return true;
		}

		/*
		 * Everyone else: published, or scheduled ("coming soon"). Unlisted stays out, because
		 * listing it would hand its link to every viewer of the playlist. A password video is
		 * listed, and card() shows it locked (no poster, no excerpt).
		 */
		return in_array( $video->post_status, array( 'publish', 'future' ), true );
	}

	/**
	 * May this viewer reach the video by its id (a page, a record route)?
	 *
	 * Published, scheduled and unlisted videos are reachable by anybody who has the address. A draft,
	 * a pending or a private video only by whoever may edit it. The one rule every route with a video
	 * id in its URL asks in its permission callback (RecordScopeTest walks them all).
	 */
	public static function reachable( ?WP_Post $video, int $viewer ): bool {
		if ( null === $video ) {
			return false;
		}

		return in_array( $video->post_status, array( 'publish', 'future', PostType::UNLISTED ), true )
			|| ( $viewer > 0 && user_can( $viewer, 'edit_post', $video->ID ) );
	}

	/**
	 * Whether this viewer still has to enter the video's password. Whoever may edit it never does.
	 */
	public static function locked( WP_Post $post ): bool {
		return post_password_required( $post ) && ! current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * A plain-text excerpt WITHOUT get_the_excerpt(): generating one runs `the_content`, and on a
	 * single video page that filter renders the player, which builds this card — infinite recursion.
	 */
	public static function excerpt( WP_Post $post ): string {
		$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );

		return wp_trim_words( wp_strip_all_tags( $text ), 30 );
	}

	/**
	 * The video's access mode as stored. Only a video with no mode at all is open to everyone: a
	 * mode this build does not serve is returned as it is, so it stays closed (AccessService).
	 */
	public function access( int $video_id ): string {
		$stored = $this->meta_string( $video_id, PostType::META_ACCESS, '' );

		if ( '' === $stored ) {
			return 'free';
		}

		$mode = sanitize_key( $stored );

		return '' !== $mode ? $mode : 'restricted';
	}

	public function type( int $video_id ): string {
		$type = $this->meta_string( $video_id, PostType::META_TYPE, 'video' );

		return in_array( $type, PostType::types(), true ) ? $type : 'video';
	}

	public function poster_url( int $video_id ): string {
		$poster = (int) get_post_meta( $video_id, PostType::META_POSTER, true );
		$url    = $poster > 0 ? wp_get_attachment_image_url( $poster, 'large' ) : false;

		return is_string( $url ) ? $url : '';
	}

	/**
	 * The sizes a browser can choose from, and the shape of the poster.
	 *
	 * @return array{srcset:string, width:int, height:int}
	 */
	private function poster_image( int $video_id ): array {
		$poster = (int) get_post_meta( $video_id, PostType::META_POSTER, true );

		if ( $poster <= 0 ) {
			return array( 'srcset' => '', 'width' => 0, 'height' => 0 );
		}

		$image  = wp_get_attachment_image_src( $poster, 'large' );
		$srcset = wp_get_attachment_image_srcset( $poster, 'large' );

		return array(
			'srcset' => is_string( $srcset ) ? $srcset : '',
			'width'  => is_array( $image ) ? (int) $image[1] : 0,
			'height' => is_array( $image ) ? (int) $image[2] : 0,
		);
	}

	/**
	 * @return int[]
	 */
	public function term_ids( int $video_id, string $taxonomy ): array {
		// get_the_terms() reads the object term cache that prime() fills; wp_get_object_terms() never does.
		$terms = get_the_terms( $video_id, $taxonomy );

		return is_array( $terms ) ? array_map( static fn( \WP_Term $term ): int => (int) $term->term_id, $terms ) : array();
	}

	/**
	 * Count a play. Not deduplicated: popularity is a ranking signal, not an audited figure.
	 *
	 * One atomic UPDATE, so plays that start at the same moment are all counted. Reading the number
	 * and writing it back would lose them.
	 */
	public function count_view( int $video_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic increment the meta API cannot do; the cache is cleared below.
		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = CAST( meta_value AS UNSIGNED ) + 1 WHERE post_id = %d AND meta_key = %s', $wpdb->postmeta, $video_id, PostType::META_VIEWS ) );

		if ( 0 === $updated ) {
			add_post_meta( $video_id, PostType::META_VIEWS, 1, true );
		}

		wp_cache_delete( $video_id, 'post_meta' );

		DailyStats::add( $video_id, 'views' );
	}

	/**
	 * @param array<string, mixed> $input
	 */
	public function create( array $input ): WP_Post|WP_Error {
		$clean = $this->sanitize( $input );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}

		$id = wp_insert_post(
			$this->post_fields( $clean ) + array(
				'post_author'    => get_current_user_id(),
				'comment_status' => get_option( 'default_comment_status', 'open' ),
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$this->write_meta( $id, $clean );

		return $this->find( $id ) ?? new WP_Error( 'plugixa_video_not_found', __( 'Not found.', 'plugixa-video' ), array( 'status' => 404 ) );
	}

	/**
	 * @param array<string, mixed> $input Partial input; missing keys keep their stored value.
	 */
	public function update( WP_Post $post, array $input ): WP_Post|WP_Error {
		$current = $this->admin( $post );

		// A scheduled video is edited as "publish": the release date decides whether it stays future.
		if ( 'future' === $current['status'] ) {
			$current['status'] = 'publish';
		}

		$clean = $this->sanitize( array_merge( $current, $input ), $current['access'], $post->ID );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}

		// A review gates the FIRST publication only: editing an approved item keeps it live.
		if ( in_array( $post->post_status, PostType::WATCHABLE, true ) && 'pending' === $clean['status'] ) {
			// Hiding a live video needs no approval; making one public still does.
			$hide            = PostType::UNLISTED === ( $input['status'] ?? '' ) || '' !== (string) ( $clean['password'] ?? $post->post_password );
			$clean['status'] = $hide ? PostType::UNLISTED : $post->post_status;
		}

		$result = wp_update_post( $this->post_fields( $clean ) + array( 'ID' => $post->ID ), true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->write_meta( $post->ID, $clean );

		return $this->find( $post->ID ) ?? $post;
	}

	public function delete( WP_Post $post ): bool {
		return false !== wp_trash_post( $post->ID );
	}

	/**
	 * @param array<string, mixed> $clean
	 * @return array<string, mixed>
	 */
	private function post_fields( array $clean ): array {
		$fields = array(
			'post_type'    => PostType::NAME,
			'post_title'   => $clean['title'],
			'post_content' => $clean['description'],
			'post_status'  => $clean['status'],
		);

		// Left out, the stored value stays: a password or a sort order set by an add-on survives a
		// build without it.
		if ( isset( $clean['password'] ) ) {
			$fields['post_password'] = wp_slash( (string) $clean['password'] );
		}
		if ( isset( $clean['menu_order'] ) ) {
			$fields['menu_order'] = (int) $clean['menu_order'];
		}

		if ( null !== $clean['comments'] ) {
			$fields['comment_status'] = $clean['comments'] ? 'open' : 'closed';
		}

		if ( '' !== $clean['release_date'] ) {
			// WordPress itself turns "publish" with a date ahead into "future" and publishes it on time.
			$fields['post_date']     = $clean['release_date'];
			$fields['post_date_gmt'] = get_gmt_from_date( $clean['release_date'] );
			$fields['edit_date']     = true;
		}

		return $fields;
	}

	/**
	 * Validate enums first (a wrong value is a 422, not a silent default), then sanitize.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|WP_Error
	 */
	private function sanitize( array $input, string $stored_access = '', int $video_id = 0 ): array|WP_Error {
		$title  = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		$source = (string) ( $input['source'] ?? 'mp4' );
		$access = (string) ( $input['access'] ?? 'free' );
		$status = (string) ( $input['status'] ?? 'draft' );
		$type   = (string) ( $input['type'] ?? 'video' );
		$url    = trim( (string) ( $input['url'] ?? '' ) );

		if ( '' === $title ) {
			return $this->invalid( 'title', __( 'A title is required.', 'plugixa-video' ) );
		}

		if ( ! in_array( $source, PostType::SOURCES, true ) ) {
			return $this->invalid( 'source', __( 'Unknown video source.', 'plugixa-video' ) );
		}

		// A mode no longer offered may be kept, never chosen: a closed video stays closed, not free.
		if ( ! in_array( $access, PostType::access_modes(), true ) && $access !== $stored_access ) {
			return $this->invalid( 'access', __( 'Unknown access mode.', 'plugixa-video' ) );
		}

		if ( ! in_array( $status, self::WRITABLE_STATUSES, true ) ) {
			return $this->invalid( 'status', __( 'Unknown status.', 'plugixa-video' ) );
		}

		// A stored type no longer offered already reads as 'video' (type()), so only a new choice lands here.
		if ( ! in_array( $type, PostType::types(), true ) ) {
			return $this->invalid( 'type', __( 'Unknown content type.', 'plugixa-video' ) );
		}

		$url = esc_url_raw( $url, array( 'https', 'http' ) );
		if ( '' === $url && in_array( $status, PostType::WATCHABLE, true ) ) {
			return $this->invalid( 'url', __( 'Add a video file or a link before publishing.', 'plugixa-video' ) );
		}

		$channel = absint( $input['channel_id'] ?? 0 );
		if ( $channel > 0 && 'plvx_channel' !== get_post_type( $channel ) ) {
			return $this->invalid( 'channel_id', __( 'Unknown channel.', 'plugixa-video' ) );
		}

		// Someone else's channel may not be chosen: the video would appear on it. One it is already
		// in stays allowed, so an editor's choice survives the author's next save.
		if ( ! self::may_reference( $channel, PostType::META_CHANNEL, $video_id ) ) {
			return $this->invalid( 'channel_id', __( 'You cannot add videos to this channel.', 'plugixa-video' ), 403 );
		}

		$release = (string) ( $input['release_date'] ?? '' );
		$release = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $release ) ? str_replace( 'T', ' ', substr( $release, 0, 16 ) ) . ':00' : '';

		$clean = array(
			'title'        => $title,
			'description'  => wp_kses_post( (string) ( $input['description'] ?? '' ) ),
			'status'       => PostCaps::publish_status( $status, PostType::PLURAL ),
			'release_date' => $release,
			'source'       => $source,
			'url'          => $url,
			'type'         => $type,
			'poster_id'    => AttachmentRef::image( $input['poster_id'] ?? 0 ),
			'duration'     => absint( $input['duration'] ?? 0 ),
			'access'       => $access,
			'channel_id'   => $channel,
			'categories'   => $this->existing_terms( $input['categories'] ?? array(), Catalog::CATEGORY ),
			'tags'         => $this->existing_terms( $input['tags'] ?? array(), Catalog::TAG ),
			// Null: not sent, so a new video follows the site's discussion setting.
			'comments'     => array_key_exists( 'comments', $input ) ? true === rest_sanitize_boolean( $input['comments'] ) : null,
		);

		// The post password, only when sent: '' clears it, a value sets it (WordPress's own lock).
		$clean += TypedInput::clean( $input, array( 'password' => 'secret' ) );

		/**
		 * The fields an add-on reads from a video save, and their types (Core\Http\TypedInput):
		 * only these, cleaned, are handed to `plugixa_video_sanitize_video`.
		 *
		 * @param array<string, string|callable> $types field => type.
		 */
		$fields = TypedInput::clean( $input, (array) apply_filters( 'plugixa_video_input_fields', array() ) );

		/**
		 * Validate an add-on's own fields. Return the fields to merge into the clean record, or a
		 * WP_Error (status 422, `field` in its data) to refuse the write.
		 *
		 * @param array<string, mixed> $extra  Fields validated by add-ons so far.
		 * @param array<string, mixed> $fields The declared add-on fields, already cleaned by type
		 *                                     (stored values merged in on update).
		 * @param array<string, mixed> $clean  The record cleaned so far.
		 * @param int                  $video_id The video being updated, 0 while creating.
		 */
		$extra = apply_filters( 'plugixa_video_sanitize_video', array(), $fields, $clean, $video_id );

		if ( $extra instanceof WP_Error ) {
			return $extra;
		}

		return array_merge( $clean, (array) $extra );
	}

	/**
	 * Keep only ids of terms that exist in the taxonomy.
	 *
	 * @return int[]
	 */
	private function existing_terms( mixed $ids, string $taxonomy ): array {
		$clean = array();

		foreach ( (array) $ids as $id ) {
			$term = get_term( absint( $id ), $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$clean[] = $term->term_id;
			}
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $clean
	 */
	private function write_meta( int $id, array $clean ): void {
		$meta = array(
			PostType::META_SOURCE     => $clean['source'],
			PostType::META_URL        => $clean['url'],
			PostType::META_POSTER     => $clean['poster_id'],
			PostType::META_DURATION   => $clean['duration'],
			PostType::META_ACCESS     => $clean['access'],
			PostType::META_CHANNEL    => $clean['channel_id'],
			PostType::META_TYPE       => $clean['type'],
		);

		/**
		 * Filter the meta written for a video: add-ons add the keys of their own fields.
		 *
		 * @param array<string, mixed> $meta  meta key => value.
		 * @param array<string, mixed> $clean The cleaned record.
		 * @param int                  $id
		 */
		$meta = (array) apply_filters( 'plugixa_video_video_meta', $meta, $clean, $id );

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		wp_set_object_terms( $id, $clean['categories'], Catalog::CATEGORY );
		wp_set_object_terms( $id, $clean['tags'], Catalog::TAG );

		if ( $clean['poster_id'] > 0 ) {
			set_post_thumbnail( $id, $clean['poster_id'] );
		} else {
			delete_post_thumbnail( $id );
		}

		/**
		 * Fires after a video was written through the API — caches listen.
		 *
		 * @param int $id Video post ID.
		 */
		do_action( 'plugixa_video_video_saved', $id );
	}

	private function meta_string( int $id, string $key, string $fallback ): string {
		$value = get_post_meta( $id, $key, true );

		return is_string( $value ) && '' !== $value ? $value : $fallback;
	}

	/**
	 * Whether the current user may point a video at this record (a channel, a series…): one they can
	 * edit, or the one the video already points at.
	 *
	 * @param int    $target   The record chosen; 0 for none.
	 * @param string $meta_key Where the video stores it.
	 * @param int    $video_id The video being updated, 0 while creating.
	 */
	public static function may_reference( int $target, string $meta_key, int $video_id ): bool {
		if ( 0 === $target || current_user_can( 'edit_post', $target ) ) {
			return true;
		}

		return $video_id > 0 && $target === (int) get_post_meta( $video_id, $meta_key, true );
	}

	private function invalid( string $field, string $message, int $status = 422 ): WP_Error {
		return new WP_Error(
			'plugixa_video_invalid',
			$message,
			array(
				'status' => $status,
				'field'  => $field,
			)
		);
	}
}
