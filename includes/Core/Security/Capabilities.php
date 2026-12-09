<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's back-office capabilities.
 *
 * Five granular capabilities are granted to roles; MANAGE ("may open the admin app at all") is
 * DERIVED at runtime for anyone holding any of them, so it never drifts out of sync. Administrators
 * (`manage_options`) hold everything.
 *
 * These gate the admin application and its write routes. Whether a VIEWER may watch a video is a
 * different question, answered only by `AccessService` through `plugixa_video_user_can_view`.
 */
final class Capabilities {

	public const MANAGE          = 'plugixa_video_manage';
	public const VIEW            = 'plugixa_video_view';
	public const CREATE          = 'plugixa_video_create';
	public const EDIT            = 'plugixa_video_edit';
	public const DELETE          = 'plugixa_video_delete';
	public const MANAGE_SETTINGS = 'plugixa_video_manage_settings';

	public const ACTION_CAPS = array(
		'read'   => self::VIEW,
		'create' => self::CREATE,
		'edit'   => self::EDIT,
		'delete' => self::DELETE,
	);

	public const GRANTABLE = array(
		self::VIEW,
		self::CREATE,
		self::EDIT,
		self::DELETE,
		self::MANAGE_SETTINGS,
	);

	public const ALL = array(
		self::MANAGE,
		self::VIEW,
		self::CREATE,
		self::EDIT,
		self::DELETE,
		self::MANAGE_SETTINGS,
	);

	public static function register_hooks(): void {
		add_filter( 'user_has_cap', array( self::class, 'has_cap' ), 10, 1 );
	}

	/**
	 * @param array<string, bool> $allcaps The user's capabilities.
	 * @return array<string, bool>
	 */
	public static function has_cap( array $allcaps ): array {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::ALL as $cap ) {
				$allcaps[ $cap ] = true;
			}

			return $allcaps;
		}

		if ( ! empty( $allcaps[ self::MANAGE ] ) ) {
			return $allcaps;
		}

		foreach ( self::GRANTABLE as $cap ) {
			if ( ! empty( $allcaps[ $cap ] ) ) {
				$allcaps[ self::MANAGE ] = true;
				break;
			}
		}

		return $allcaps;
	}

	/**
	 * May the user perform `$action` on `$entity_type`? The single seam role rules hook into.
	 *
	 * @param string                    $action      read|create|edit|delete.
	 * @param string                    $entity_type Entity slug (video, channel, …).
	 * @param array<string, mixed>|null $record      The targeted record, when there is one.
	 * @param int|null                  $user_id     Defaults to the current user.
	 */
	public static function user_can( string $action, string $entity_type, ?array $record = null, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		$allowed = user_can( $user_id, self::ACTION_CAPS[ $action ] ?? self::MANAGE );

		/**
		 * Filter whether a user may perform a back-office action on an entity.
		 *
		 * @param bool                      $allowed     Capability verdict.
		 * @param string                    $action      read|create|edit|delete.
		 * @param string                    $entity_type Entity slug.
		 * @param array<string, mixed>|null $record      Targeted record, if any.
		 * @param int                       $user_id     User being checked.
		 */
		return (bool) apply_filters( 'plugixa_video_user_can', $allowed, $action, $entity_type, $record, $user_id );
	}

	/**
	 * `user_can()` for a check whose base capability is not one of the four verbs (Manage settings).
	 *
	 * WHY NOT `current_user_can( self::MANAGE_SETTINGS )`: a rule a site adds for its roles is
	 * applied ONLY through the `plugixa_video_user_can` filter, and a bare capability check never
	 * runs it. CapabilityCallTest fails on any bare check of a plugin capability.
	 *
	 * @param string                    $capability  The capability that is the default answer.
	 * @param string                    $action      read|create|edit|delete.
	 * @param string                    $entity_type Entity slug.
	 * @param array<string, mixed>|null $record      The record, when acting on one.
	 */
	public static function allows( string $capability, string $action, string $entity_type, ?array $record = null ): bool {
		$user_id = get_current_user_id();

		/** This filter is documented in Capabilities::user_can(). */
		return (bool) apply_filters( 'plugixa_video_user_can', user_can( $user_id, $capability ), $action, $entity_type, $record, $user_id );
	}

	/**
	 * May the current user change the plugin's settings?
	 */
	public static function can_manage_settings(): bool {
		return self::allows( self::MANAGE_SETTINGS, 'edit', 'settings' );
	}

	/**
	 * The permission map handed to the admin application.
	 *
	 * @return array<string, bool>
	 */
	public static function map(): array {
		$map = array(
			'manage'          => current_user_can( self::MANAGE ),
			'view'            => current_user_can( self::VIEW ),
			'create'          => current_user_can( self::CREATE ),
			'edit'            => current_user_can( self::EDIT ),
			'delete'          => current_user_can( self::DELETE ),
			'manage_settings' => current_user_can( self::MANAGE_SETTINGS ),
			// WordPress's own: the App Manager and the uninstall switch are site-administrator only.
			'manage_options'  => current_user_can( 'manage_options' ),
		);

		/**
		 * Filter the capability map handed to the admin application.
		 *
		 * @param array<string, bool> $map Permission flags.
		 */
		return (array) apply_filters( 'plugixa_video_capabilities', $map );
	}

	/**
	 * @param array<string, string[]> $caps cap => roles.
	 */
	public static function grant( array $caps ): void {
		foreach ( $caps as $cap => $roles ) {
			foreach ( $roles as $role_name ) {
				get_role( $role_name )?->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove every capability this plugin granted, from every role and user. Uninstall only.
	 */
	public static function revoke_all(): void {
		$users = new \WP_User_Query(
			array(
				'capability__in' => self::ALL,
				'fields'         => 'ID',
				'number'         => -1,
			)
		);

		foreach ( (array) $users->get_results() as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( false === $user ) {
				continue;
			}

			foreach ( array_keys( (array) $user->caps ) as $cap ) {
				if ( self::is_ours( (string) $cap ) ) {
					$user->remove_cap( (string) $cap );
				}
			}
		}

		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array_keys( $role->capabilities ) as $cap ) {
				if ( self::is_ours( (string) $cap ) ) {
					$role->remove_cap( (string) $cap );
				}
			}
		}
	}

	/**
	 * The plugin's own capabilities: `plugixa_video_*`, and the post-type primitives such as
	 * `edit_plvx_videos` / `delete_others_plvx_channels` (PostCaps).
	 */
	private static function is_ours( string $cap ): bool {
		return str_starts_with( $cap, 'plugixa_video_' ) || 1 === preg_match( '/^[a-z_]+_plvx_[a-z]+$/', $cap );
	}
}
