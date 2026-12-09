<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playlists\Http;

use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Modules\Playlists\Repositories\ItemRepository;
use PlugixaVideo\Modules\Playlists\Services\PlaylistService;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `/playlists` and `/playlists/{id}/items`.
 *
 * Any signed-in member may create playlists; the owner (or a catalogue editor) manages one. Reads
 * follow visibility: a private playlist is a 404 for everyone else, not a 403 — its existence is
 * private too.
 */
final class PlaylistsController extends RestController {

	/** @var string */
	protected $rest_base = 'playlists';

	public function __construct(
		private readonly PlaylistService $playlists,
		private readonly ItemRepository $items,
		private readonly VideoService $videos
	) {}

	protected function entity_type(): string {
		return 'playlist';
	}

	public function register_routes(): void {
		$id = '/' . $this->rest_base . '/(?P<id>\d+)';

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
							'scope'  => array(
								'type'    => 'string',
								'enum'    => array( 'mine', 'public', 'featured' ),
								'default' => 'public',
							),
							'author' => array( 'type' => 'integer' ),
						)
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'store' ),
					'permission_callback' => array( $this, 'signed_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$id,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_view' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'patch' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'destroy' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$id . '/items',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'video_id' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'reorder' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'video_ids' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$id . '/items/(?P<video_id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	public function signed_in(): bool|WP_Error {
		return is_user_logged_in() ? true : $this->fail( 'plugixa_video_login_required', __( 'Sign in first.', 'plugixa-video' ), 401 );
	}

	public function can_list( WP_REST_Request $request ): bool|WP_Error {
		return 'mine' === $request['scope'] ? $this->signed_in() : true;
	}

	public function can_view( WP_REST_Request $request ): bool|WP_Error {
		$playlist = $this->playlists->find( (int) $request['id'] );

		return null !== $playlist && $this->playlists->can_view( get_current_user_id(), $playlist ) ? true : $this->not_found();
	}

	public function can_manage( WP_REST_Request $request ): bool|WP_Error {
		$signed_in = $this->signed_in();
		if ( true !== $signed_in ) {
			return $signed_in;
		}

		$playlist = $this->playlists->find( (int) $request['id'] );
		if ( null === $playlist || ! $this->playlists->can_view( get_current_user_id(), $playlist ) ) {
			return $this->not_found();
		}

		return $this->playlists->can_manage( get_current_user_id(), $playlist ) ? true : $this->forbidden();
	}

	public function index( WP_REST_Request $request ): WP_REST_Response {
		$args   = $this->list_args( $request );
		$result = $this->playlists->query( (string) $request['scope'], get_current_user_id(), $args['per_page'], $args['page'], (int) $request['author'] );
		$this->playlists->prime( $result['items'] );

		return $this->ok(
			array_map( array( $this->playlists, 'card' ), $result['items'] ),
			array(
				'total' => $result['total'],
				'pages' => $result['pages'],
			)
		);
	}

	public function show( WP_REST_Request $request ): WP_REST_Response {
		return $this->ok( $this->playlists->detail( $this->playlist( $request ), get_current_user_id() ) );
	}

	public function store( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$input    = (array) $request->get_json_params();
		$playlist = $this->playlists->create( get_current_user_id(), $input );

		if ( $playlist instanceof WP_Error ) {
			return $playlist;
		}

		// Convenience for "save to a new playlist": create it with its first video in one request.
		$first = absint( $input['video_id'] ?? 0 );
		if ( $first > 0 && $this->addable( $first ) ) {
			$this->items->add( $playlist->ID, $first );
		}

		return $this->ok( $this->playlists->detail( $playlist, get_current_user_id() ), array(), 201 );
	}

	public function patch( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$playlist = $this->playlists->update( $this->playlist( $request ), get_current_user_id(), (array) $request->get_json_params() );

		return $playlist instanceof WP_Error ? $playlist : $this->ok( $this->playlists->detail( $playlist, get_current_user_id() ) );
	}

	public function destroy( WP_REST_Request $request ): WP_REST_Response {
		$playlist = $this->playlist( $request );
		$this->playlists->delete( $playlist );

		return $this->ok( array( 'id' => $playlist->ID ) );
	}

	public function add_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$video_id = (int) $request['video_id'];

		if ( ! $this->addable( $video_id ) ) {
			return $this->not_found();
		}

		if ( ! $this->items->add( (int) $request['id'], $video_id ) ) {
			return $this->fail( 'plugixa_video_limit', __( 'This playlist is full.', 'plugixa-video' ), 422 );
		}

		return $this->items_state( $request );
	}

	public function remove_item( WP_REST_Request $request ): WP_REST_Response {
		$this->items->remove( (int) $request['id'], (int) $request['video_id'] );

		return $this->items_state( $request );
	}

	public function reorder( WP_REST_Request $request ): WP_REST_Response {
		$this->items->reorder( (int) $request['id'], (array) $request['video_ids'] );

		return $this->items_state( $request );
	}

	/**
	 * Only videos the member could find publicly can be added — a playlist must not become a way to
	 * learn that a draft exists.
	 */
	private function addable( int $video_id ): bool {
		$video = $this->videos->find( $video_id );

		return null !== $video && ( in_array( $video->post_status, array( 'publish', 'future' ), true ) || current_user_can( 'edit_post', $video_id ) );
	}

	private function items_state( WP_REST_Request $request ): WP_REST_Response {
		return $this->ok( array( 'video_ids' => $this->items->video_ids( (int) $request['id'] ) ) );
	}

	private function playlist( WP_REST_Request $request ): WP_Post {
		// Permission callbacks already proved it exists.
		return $this->playlists->find( (int) $request['id'] ) ?? new WP_Post( (object) array() );
	}
}
