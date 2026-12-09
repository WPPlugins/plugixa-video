<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Http;

use PlugixaVideo\Core\Filters\FilterCompiler;
use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Core\Http\TypedInput;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\RemoteDetails;
use PlugixaVideo\Modules\Videos\Services\RemotePoster;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `/videos` and `/videos/{id}`.
 *
 * Reads are public for published (and scheduled, "coming soon") videos and return the CARD shape —
 * never the source URL. `context=edit` switches to the admin shape and every status, requires the
 * back-office read capability, and limits Creators to their own videos.
 *
 * Writes need the plugin capability AND WordPress's per-post `edit_post`/`delete_post`, which the
 * `plvx_video` capability type maps to own-vs-others — the record-level rule for Creators.
 */
final class VideosController extends RestController {

	/** @var string */
	protected $rest_base = 'videos';

	public function __construct(
		private readonly VideoService $videos,
		private readonly FilterCompiler $compiler,
		private readonly RemoteDetails $remote
	) {}

	protected function entity_type(): string {
		return 'video';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_list' ),
					'args'                => array_merge(
						$this->get_collection_params(),
						array(
							'context'  => array(
								'type' => 'string',
								'enum' => array( 'view', 'edit' ),
							),
							'access'   => array(
								'type' => 'string',
								'enum' => PostType::access_modes(),
							),
							'type'     => array(
								'type' => 'string',
								'enum' => PostType::types(),
							),
							'duration' => array(
								'type' => 'string',
								'enum' => array_keys( VideoService::DURATIONS ),
							),
							'orderby'  => array(
								'type' => 'string',
								'enum' => array( 'date', 'views', 'title' ),
							),
							'category' => array( 'type' => 'integer' ),
							'tag'      => array( 'type' => 'integer' ),
							'channel'  => array( 'type' => 'integer' ),
							'include'  => array(
								'type'  => 'array',
								'items' => array( 'type' => 'integer' ),
							),
							'upcoming' => array( 'type' => 'boolean' ),
						)
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'store' ),
					'permission_callback' => array( $this, 'can_create' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/remote-details',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'remote_details' ),
				'permission_callback' => array( $this, 'can_fetch_remote' ),
				'args'                => array(
					'url'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'poster' => array( 'type' => 'boolean' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_show' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'patch' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'destroy' ),
					'permission_callback' => array( $this, 'can_delete' ),
				),
			)
		);
	}

	public function can_list( WP_REST_Request $request ): bool|WP_Error {
		return $this->is_edit_context( $request ) ? $this->can_read( $request ) : true;
	}

	public function can_show( WP_REST_Request $request ): bool|WP_Error {
		$post = $this->videos->find( (int) $request['id'] );

		if ( $this->is_edit_context( $request ) ) {
			$allowed = $this->can_read( $request );
			if ( true !== $allowed ) {
				return $allowed;
			}

			return null === $post || current_user_can( 'edit_post', $post->ID ) ? true : $this->forbidden();
		}

		// Drafts and private videos do not exist for the public; their editors may see them.
		if ( null !== $post && ! VideoService::reachable( $post, get_current_user_id() ) ) {
			return $this->not_found();
		}

		return true;
	}

	public function can_create( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_create( $request );

		if ( true === $allowed && ! current_user_can( 'edit_' . PostType::PLURAL ) ) {
			return $this->forbidden();
		}

		return $allowed;
	}

	/**
	 * Anyone who may add a video may look a link up.
	 */
	public function can_fetch_remote( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_create( $request );

		return true === $allowed && ! current_user_can( 'edit_' . PostType::PLURAL ) ? $this->forbidden() : $allowed;
	}

	public function can_edit( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_edit( $request );

		if ( true === $allowed && ! current_user_can( 'edit_post', (int) $request['id'] ) ) {
			return $this->forbidden();
		}

		return $allowed;
	}

	public function can_delete( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_delete( $request );

		return true === $allowed && ! current_user_can( 'delete_post', (int) $request['id'] ) ? $this->forbidden() : $allowed;
	}

	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$edit  = $this->is_edit_context( $request );
		$where = $this->compiled_filters( $this->compiler, $request, 'video' );

		if ( $where instanceof WP_Error ) {
			return $where;
		}

		$statuses = $edit ? VideoService::STATUSES : ( $request['upcoming'] ? array( 'publish', 'future' ) : array( 'publish' ) );

		$filters = array(
			'access'   => (string) $request['access'],
			'type'     => (string) $request['type'],
			'duration' => (string) $request['duration'],
			'orderby'  => (string) ( $request['orderby'] ?? 'date' ),
			'category' => (int) $request['category'],
			'tag'      => (int) $request['tag'],
			'channel'  => (int) $request['channel'],
			'include'  => (array) ( $request['include'] ?? array() ),
			'where'    => $where,
		);

		/**
		 * The list parameters an add-on reads, and their types (Core\Http\TypedInput).
		 *
		 * @param array<string, string|callable> $types parameter => type.
		 */
		$params = TypedInput::clean( (array) $request->get_params(), (array) apply_filters( 'plugixa_video_list_params', array() ) );

		/**
		 * Filter a video list's filters from the add-on parameters declared above, already cleaned.
		 *
		 * @param array<string, mixed> $filters
		 * @param array<string, mixed> $params
		 */
		$filters = (array) apply_filters( 'plugixa_video_list_filters', $filters, $params );

		// Creators see their own videos in the back office; editors and administrators see all.
		if ( $edit && ! current_user_can( 'edit_others_' . PostType::PLURAL ) ) {
			$filters['author'] = get_current_user_id();
		}

		$result = $this->videos->query( $this->list_args( $request ), $statuses, $filters );
		$this->videos->prime( $result['items'] );

		$items = array_map(
			fn( $post ) => $edit ? $this->videos->admin( $post ) : $this->videos->card( $post ),
			$result['items']
		);

		return $this->ok(
			$items,
			array(
				'total' => $result['total'],
				'pages' => $result['pages'],
			)
		);
	}

	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->videos->find( (int) $request['id'] );
		if ( null === $post ) {
			return $this->not_found();
		}

		return $this->ok( $this->is_edit_context( $request ) ? $this->videos->admin( $post ) : $this->videos->card( $post ) );
	}

	public function store( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->videos->create( (array) $request->get_json_params() );

		return $post instanceof WP_Error ? $post : $this->ok( $this->videos->admin( $post ), array(), 201 );
	}

	/**
	 * Details of one YouTube or Vimeo link, and with `poster` its thumbnail copied to the media
	 * library (unattached: the video may not exist yet).
	 */
	public function remote_details( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$details = $this->remote->lookup( (string) $request['url'] );
		if ( $details instanceof WP_Error ) {
			return $details;
		}

		$details['poster_id']  = 0;
		$details['poster_url'] = '';

		// Copying the thumbnail adds a file to the Media Library: the plugin's own right to create
		// videos (also asked by this route's permission callback) and WordPress's right to upload.
		if ( $request['poster'] && '' !== $details['thumbnail'] && Capabilities::user_can( 'create', 'video' ) && current_user_can( 'upload_files' ) ) {
			$poster = RemotePoster::sideload( $details['thumbnail'], 0, $details['title'] );
			if ( is_int( $poster ) ) {
				$details['poster_id']  = $poster;
				$details['poster_url'] = (string) wp_get_attachment_image_url( $poster, 'large' );
			}
		}

		return $this->ok( $details );
	}

	public function patch( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->videos->find( (int) $request['id'] );
		if ( null === $post ) {
			return $this->not_found();
		}

		$post = $this->videos->update( $post, (array) $request->get_json_params() );

		return $post instanceof WP_Error ? $post : $this->ok( $this->videos->admin( $post ) );
	}

	public function destroy( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->videos->find( (int) $request['id'] );
		if ( null === $post ) {
			return $this->not_found();
		}

		return $this->videos->delete( $post )
			? $this->ok( array( 'id' => $post->ID ) )
			: $this->fail( 'plugixa_video_delete_failed', __( 'The video could not be deleted.', 'plugixa-video' ), 500 );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	protected function record_for( WP_REST_Request $request ): ?array {
		$post = $this->videos->find( (int) $request['id'] );

		return null === $post ? null : array(
			'id'     => $post->ID,
			'author' => (int) $post->post_author,
		);
	}

	private function is_edit_context( WP_REST_Request $request ): bool {
		return 'edit' === $request->get_param( 'context' );
	}
}
