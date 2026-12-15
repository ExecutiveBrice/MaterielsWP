<?php

declare(strict_types=1);

namespace MaterielsWP\Security;

defined( 'ABSPATH' ) || exit;

final class Access {
	public const MATERIALS_USER  = 'materiels_wp_user';
	public const MATERIALS_ADMIN = 'materiels_wp_admin';
	public const WORDPRESS_ADMIN = 'manage_options';

	private const LEGACY_USER  = 'materiels_wp_board_member';
	private const LEGACY_ADMIN = 'materiels_wp_logistics';

	public const VIEW                  = 'materiels_wp_view';
	public const MANAGE_EVENTS         = 'materiels_wp_manage_events';
	public const MANAGE_STOCK          = 'materiels_wp_manage_stock';
	public const BORROW                = 'materiels_wp_borrow';
	public const MANAGE_LOAN           = 'materiels_wp_manage_loan';
	public const LIST_BORROWERS        = 'materiels_wp_list_board_members';
	public const CHANGE_OUT_OF_SERVICE = 'materiels_wp_change_out_of_service';

	public static function map_capability( array $required, string $action, int $user_id, array $args ): array {
		$actions = array( self::VIEW, self::MANAGE_EVENTS, self::MANAGE_STOCK, self::BORROW, self::MANAGE_LOAN, self::LIST_BORROWERS, self::CHANGE_OUT_OF_SERVICE );
		if ( ! in_array( $action, $actions, true ) ) {
			return $required;
		}

		$user = get_userdata( $user_id );
		$role = $user ? self::effective_role( $user ) : '';
		$admin = self::MATERIALS_ADMIN === $role;

		$allowed = match ( $action ) {
			self::VIEW => '' !== $role,
			self::MANAGE_EVENTS, self::MANAGE_STOCK, self::LIST_BORROWERS, self::CHANGE_OUT_OF_SERVICE => $admin,
			self::BORROW, self::MANAGE_LOAN => '' !== $role && self::can_access_loan( $action, $user_id, $args[0] ?? null, $admin ),
		};

		return $allowed ? array( 'exist' ) : array( 'do_not_allow' );
	}

	public static function assigned_role( \WP_User $user ): string {
		if ( ! empty( $user->allcaps[ self::MATERIALS_ADMIN ] ) || ! empty( $user->allcaps[ self::LEGACY_ADMIN ] ) ) {
			return self::MATERIALS_ADMIN;
		}
		if ( ! empty( $user->allcaps[ self::MATERIALS_USER ] ) || ! empty( $user->allcaps[ self::LEGACY_USER ] ) ) {
			return self::MATERIALS_USER;
		}
		return '';
	}

	public static function assign_role( \WP_User $user, string $role ): bool {
		$caps = $user->caps;
		unset( $caps[ self::MATERIALS_ADMIN ], $caps[ self::MATERIALS_USER ], $caps[ self::LEGACY_ADMIN ], $caps[ self::LEGACY_USER ] );
		if ( '' !== $role ) {
			$caps[ $role ] = true;
		}
		return $caps == $user->caps || false !== update_user_meta( $user->ID, $user->cap_key, $caps, $user->caps );
	}

	public static function borrowers(): array {
		$users = get_users(
			array(
				'capability__in' => array( self::MATERIALS_ADMIN, self::MATERIALS_USER, self::LEGACY_ADMIN, self::LEGACY_USER, self::WORDPRESS_ADMIN ),
				'orderby'        => 'display_name',
			)
		);

		// In multisite, a super admin may have access without any matching site capability.
		$current = wp_get_current_user();
		if ( $current->exists() && ! in_array( $current->ID, wp_list_pluck( $users, 'ID' ), true ) ) {
			$users[] = $current;
		}

		$borrowers = array();
		foreach ( $users as $user ) {
			if ( '' !== self::effective_role( $user ) ) {
				$borrowers[] = array( 'id' => (int) $user->ID, 'name' => $user->display_name );
			}
		}
		return $borrowers;
	}

	private static function effective_role( \WP_User $user ): string {
		return user_can( $user, self::WORDPRESS_ADMIN ) ? self::MATERIALS_ADMIN : self::assigned_role( $user );
	}

	private static function can_access_loan( string $action, int $user_id, mixed $borrower_id, bool $admin ): bool {
		if ( ! is_int( $borrower_id ) || $borrower_id <= 0 || ( $user_id !== $borrower_id && ! $admin ) ) {
			return false;
		}
		if ( self::MANAGE_LOAN === $action || $user_id === $borrower_id ) {
			return true;
		}

		$borrower = get_userdata( $borrower_id );
		return $borrower && '' !== self::effective_role( $borrower );
	}
}
