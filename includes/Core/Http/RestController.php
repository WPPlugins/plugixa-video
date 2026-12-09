<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Http;

use PlugixaVideo\Core\Filters\FilterCompiler;
use PlugixaVideo\Core\Plugin;
use PlugixaVideo\Core\Security\Capabilities;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base for every `plvx/v1` controller.
 *
 * Responses use one envelope — `{success, data, meta?}` — which the admin's API client unwraps.
 * Authentication is the core `wp_rest` cookie nonce (X-WP-Nonce), verified by WordPress itself.
 */
abstract class RestController extends WP_REST_Controller {

	/** @var string */
	protected $namespace = Plugin::REST_NAMESPACE;

	/**
	 * Entity slug used in capability checks and output filtering.
	 */
	abstract protected function entity_type(): string;

	public function can_read( WP_REST_Request $request ): bool|WP_Error {
		unset( $request );

		return Capabilities::user_can( 'read', $this->entity_type() ) ? true : $this->forbidden();
	}

	public function can_create( WP_REST_Request $request ): bool|WP_Error {
		unset( $request );

		return Capabilities::user_can( 'create', $this->entity_type() ) ? true : $this->forbidden();
	}

	public function can_edit( WP_REST_Request $request ): bool|WP_Error {
		return Capabilities::user_can( 'edit', $this->entity_type(), $this->record_for( $request ) ) ? true : $this->forbidden();
	}

	public function can_delete( WP_REST_Request $request ): bool|WP_Error {
		return Capabilities::user_can( 'delete', $this->entity_type(), $this->record_for( $request ) ) ? true : $this->forbidden();
	}

	/**
	 * The record a write targets, so record-level rules (`plugixa_video_user_can`) can see it.
	 *
	 * @return array<string, mixed>|null
	 */
	protected function record_for( WP_REST_Request $request ): ?array {
		unset( $request );

		return null;
	}

	/**
	 * @param array<string, mixed> $meta
	 */
	protected function ok( mixed $data, array $meta = array(), int $status = 200 ): WP_REST_Response {
		/**
		 * Filter a successful payload before it is sent.
		 *
		 * @param mixed  $data        Response data.
		 * @param string $entity_type Entity slug.
		 */
		$data = apply_filters( 'plugixa_video_filter_output', $data, $this->entity_type() );

		$body = array(
			'success' => true,
			'data'    => $data,
		);

		if ( $meta ) {
			$body['meta'] = $meta;
		}

		return new WP_REST_Response( $body, $status );
	}

	/**
	 * @param array<string, mixed> $data Extra error data merged beside `status`.
	 */
	protected function fail( string $code, string $message, int $status = 400, array $data = array() ): WP_Error {
		return new WP_Error( $code, $message, array_merge( $data, array( 'status' => $status ) ) );
	}

	protected function forbidden(): WP_Error {
		return $this->fail(
			'plugixa_video_forbidden',
			__( 'You are not allowed to do that.', 'plugixa-video' ),
			rest_authorization_required_code()
		);
	}

	protected function not_found(): WP_Error {
		return $this->fail( 'plugixa_video_not_found', __( 'Not found.', 'plugixa-video' ), 404 );
	}

	/**
	 * Clamped paging arguments shared by every list route.
	 *
	 * @return array{per_page:int, page:int, search:string, order:string}
	 */
	protected function list_args( WP_REST_Request $request ): array {
		return array(
			'per_page' => max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?? 20 ) ) ),
			'page'     => max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) ),
			'search'   => sanitize_text_field( (string) ( $request->get_param( 'search' ) ?? '' ) ),
			'order'    => 'asc' === strtolower( (string) $request->get_param( 'order' ) ) ? 'ASC' : 'DESC',
		);
	}

	/**
	 * The request's `field__op=value` filters compiled to SQL — back-office lists only. Public lists
	 * never take them: filtering by a hidden field would reveal its values by inference.
	 */
	protected function compiled_filters( FilterCompiler $compiler, WP_REST_Request $request, string $entity_type ): string|WP_Error {
		if ( 'edit' !== $request->get_param( 'context' ) ) {
			return '';
		}

		$filters = $compiler->parse( $request->get_query_params(), $entity_type );

		return $filters instanceof WP_Error ? $filters : $compiler->compile( $filters );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function get_collection_params(): array {
		return array(
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 20,
				'minimum' => 1,
				'maximum' => 100,
			),
			'search'   => array( 'type' => 'string' ),
			'order'    => array(
				'type' => 'string',
				'enum' => array( 'asc', 'desc' ),
			),
		);
	}
}
