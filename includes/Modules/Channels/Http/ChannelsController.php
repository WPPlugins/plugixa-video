<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Channels\Http;

use PlugixaVideo\Core\Filters\FilterCompiler;
use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Modules\Channels\Services\ChannelService;
use PlugixaVideo\Modules\Channels\Repositories\SubscriptionRepository;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `/channels`, `/channels/{id}`, `/channels/{id}/subscribe` and `/feed`.
 */
final class ChannelsController extends RestController {

	/** @var string */
	protected $rest_base = 'channels';

	public function __construct(
		private readonly ChannelService $channels,
		private readonly SubscriptionRepository $subscriptions,
		private readonly VideoService $videos,
		private readonly FilterCompiler $compiler
	) {}

	protected function entity_type(): string {
		return 'channel';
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
							'context' => array(
								'type' => 'string',
								'enum' => array( 'view', 'edit' ),
							),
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

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/subscribe',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'subscribe' ),
					'permission_callback' => array( $this, 'can_subscribe' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unsubscribe' ),
					'permission_callback' => array( $this, 'can_subscribe' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/feed',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'feed' ),
					'permission_callback' => array( $this, 'signed_in' ),
					'args'                => $this->get_collection_params(),
				),
			)
		);
	}

	public function can_list( WP_REST_Request $request ): bool|WP_Error {
		return 'edit' === $request['context'] ? $this->can_read( $request ) : true;
	}

	public function can_show( WP_REST_Request $request ): bool|WP_Error {
		$post = $this->channels->find( (int) $request['id'] );

		if ( null !== $post && 'publish' !== $post->post_status ) {
			return current_user_can( 'edit_post', $post->ID ) ? true : $this->not_found();
		}

		return true;
	}

	public function can_create( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_create( $request );

		return true === $allowed && ! current_user_can( 'edit_' . ChannelService::PLURAL ) ? $this->forbidden() : $allowed;
	}

	public function can_edit( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_edit( $request );

		return true === $allowed && ! current_user_can( 'edit_post', (int) $request['id'] ) ? $this->forbidden() : $allowed;
	}

	public function can_delete( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::can_delete( $request );

		return true === $allowed && ! current_user_can( 'delete_post', (int) $request['id'] ) ? $this->forbidden() : $allowed;
	}

	public function signed_in(): bool|WP_Error {
		return is_user_logged_in()
			? true
			: $this->fail( 'plugixa_video_login_required', __( 'Sign in first.', 'plugixa-video' ), 401 );
	}

	public function can_subscribe( WP_REST_Request $request ): bool|WP_Error {
		$signed_in = $this->signed_in();
		if ( true !== $signed_in ) {
			return $signed_in;
		}

		$post = $this->channels->find( (int) $request['id'] );

		return null !== $post && 'publish' === $post->post_status ? true : $this->not_found();
	}

	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$where = $this->compiled_filters( $this->compiler, $request, 'channel' );
		if ( $where instanceof WP_Error ) {
			return $where;
		}

		$edit   = 'edit' === $request['context'];
		$author = $edit && ! current_user_can( 'edit_others_' . ChannelService::PLURAL ) ? get_current_user_id() : 0;
		$result = $this->channels->query( $this->list_args( $request ), $edit ? array( 'publish', 'pending', 'draft', 'private' ) : array( 'publish' ), $author, array(), $where );
		$viewer = get_current_user_id();
		$this->channels->prime( $result['items'], $viewer );

		return $this->ok(
			array_map( fn( $post ) => $edit ? $this->channels->admin( $post ) : $this->channels->card( $post, $viewer ), $result['items'] ),
			array(
				'total' => $result['total'],
				'pages' => $result['pages'],
			)
		);
	}

	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->channels->find( (int) $request['id'] );
		if ( null === $post ) {
			return $this->not_found();
		}

		return $this->ok(
			'edit' === $request['context'] && current_user_can( 'edit_post', $post->ID )
				? $this->channels->admin( $post )
				: $this->channels->card( $post, get_current_user_id() )
		);
	}

	public function store( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$input = (array) $request->get_json_params();

		// Only editors may create a channel on someone else's behalf.
		if ( ! current_user_can( 'edit_others_' . ChannelService::PLURAL ) ) {
			unset( $input['author'] );
		}

		$post = $this->channels->create( $input );

		return $post instanceof WP_Error ? $post : $this->ok( $this->channels->admin( $post ), array(), 201 );
	}

	public function patch( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->channels->find( (int) $request['id'] );
		if ( null === $post ) {
			return $this->not_found();
		}

		$post = $this->channels->update( $post, (array) $request->get_json_params() );

		return $post instanceof WP_Error ? $post : $this->ok( $this->channels->admin( $post ) );
	}

	public function destroy( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = $this->channels->find( (int) $request['id'] );
		if ( null === $post ) {
			return $this->not_found();
		}

		return $this->channels->delete( $post )
			? $this->ok( array( 'id' => $post->ID ) )
			: $this->fail( 'plugixa_video_delete_failed', __( 'The channel could not be deleted.', 'plugixa-video' ), 500 );
	}

	public function subscribe( WP_REST_Request $request ): WP_REST_Response {
		$this->subscriptions->subscribe( get_current_user_id(), (int) $request['id'] );

		return $this->subscription_state( (int) $request['id'] );
	}

	public function unsubscribe( WP_REST_Request $request ): WP_REST_Response {
		$this->subscriptions->unsubscribe( get_current_user_id(), (int) $request['id'] );

		return $this->subscription_state( (int) $request['id'] );
	}

	/**
	 * New videos from the channels the member follows, newest first (spec §3.3).
	 */
	public function feed( WP_REST_Request $request ): WP_REST_Response {
		$channels = $this->subscriptions->channels_for( get_current_user_id() );

		if ( ! $channels ) {
			return $this->ok(
				array(),
				array(
					'total' => 0,
					'pages' => 0,
				)
			);
		}

		$args          = $this->list_args( $request );
		$args['order'] = 'DESC';
		$result        = $this->videos->query( $args, array( 'publish' ), array( 'channel' => $channels ) );
		$this->videos->prime( $result['items'] );

		return $this->ok(
			array_map( array( $this->videos, 'card' ), $result['items'] ),
			array(
				'total' => $result['total'],
				'pages' => $result['pages'],
			)
		);
	}

	private function subscription_state( int $channel_id ): WP_REST_Response {
		return $this->ok(
			array(
				'subscribed'  => $this->subscriptions->is_subscribed( get_current_user_id(), $channel_id ),
				'subscribers' => $this->subscriptions->count( $channel_id ),
			)
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	protected function record_for( WP_REST_Request $request ): ?array {
		$post = $this->channels->find( (int) $request['id'] );

		return null === $post ? null : array(
			'id'     => $post->ID,
			'author' => (int) $post->post_author,
		);
	}
}
