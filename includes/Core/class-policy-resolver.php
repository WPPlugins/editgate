<?php
/**
 * Resolves the effective EditGate policy for a given user and post.
 *
 * Precedence: Global Defaults -> Role Rules (strictest wins) -> Page Policy.
 * Administrators are never restricted.
 *
 * @package EditGate
 */

namespace EditGate\Core;

use EditGate\Settings;

defined( 'ABSPATH' ) || exit;

final class Policy_Resolver {


	/**
	 * Resolves the effective guardrail policy for a user + post.
	 *
	 * @param int        $user_id      WordPress user ID.
	 * @param int        $post_id      Post ID being edited (0 for global context).
	 * @param array|null $settings     Optional injected settings (for unit tests).
	 * @param array|null $page_policy  Optional injected page policy (for unit tests).
	 * @param array|null $user_context Optional injected user context: ['is_admin' => bool, 'roles' => string[]].
	 * @return array
	 */
	public static function resolve( $user_id, $post_id = 0, $settings = null, $page_policy = null, $user_context = null ) {
		$settings = is_array( $settings ) ? $settings : Settings::get_all();

		if ( empty( $settings['enabled'] ) ) {
			return self::unrestricted_policy( true );
		}

		$ctx      = is_array( $user_context ) ? $user_context : self::read_user_context( $user_id );
		$is_admin = ! empty( $ctx['is_admin'] );
		$pp       = is_array( $page_policy ) ? $page_policy : ( $post_id > 0 ? Settings::get_page_policy( $post_id ) : Settings::default_page_policy() );

		// Administrators are never restricted.
		if ( $is_admin ) {
			return array_merge( self::unrestricted_policy( true ), array( 'page_policy' => $pp ) );
		}

		$roles            = isset( $ctx['roles'] ) && is_array( $ctx['roles'] ) ? $ctx['roles'] : array();
		$configured_roles = isset( $settings['roles'] ) && is_array( $settings['roles'] ) ? $settings['roles'] : array();

		// Merge matching role rules (strictest boolean wins).
		$matched   = false;
		$effective = self::empty_restricted_policy();
		foreach ( $roles as $role_slug ) {
			if ( isset( $configured_roles[ $role_slug ] ) && ! empty( $configured_roles[ $role_slug ]['enabled'] ) ) {
				$matched   = true;
				$effective = self::merge_strictest( $effective, $configured_roles[ $role_slug ] );
			}
		}

		// Page-level handoff policy (any number of pages).
		$page_policy_applies = ! empty( $pp['enabled'] ) && ( empty( $pp['client_role'] ) || in_array( $pp['client_role'], $roles, true ) );
		if ( $page_policy_applies ) {
			$matched = true;
		}

		if ( ! $matched ) {
			return self::unrestricted_policy( false );
		}

		$effective['restricted']         = true;
		$effective['is_admin']           = false;
		$effective['roles']              = $roles;
		$effective['page_policy_active'] = $page_policy_applies;
		$effective['page_policy']        = $pp;

		return $effective;
	}


	/**
	 * Merges two role rules using strictest-wins semantics.
	 *
	 * @param array $base     Current merged rule.
	 * @param array $incoming Additional role rule.
	 * @return array
	 */
	private static function merge_strictest( array $base, array $incoming ) {
		$bool_keys = array(
			'hide_advanced_tab',
			'hide_style_tab',
			'hide_site_settings',
			'lock_page_layout',
			'hide_pro_upsells',
			'enforce_save_guard',
			'block_media_global_meta',
		);

		foreach ( $bool_keys as $key ) {
			$base[ $key ] = ! empty( $base[ $key ] ) || ! empty( $incoming[ $key ] );
		}

		return $base;
	}

	/**
	 * Reads WordPress user roles and admin status.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array
	 */
	private static function read_user_context( $user_id ) {
		$user = function_exists( 'get_userdata' ) ? get_userdata( (int) $user_id ) : null;
		if ( ! $user ) {
			return array(
				'is_admin' => false,
				'roles'    => array(),
			);
		}

		$is_admin = function_exists( 'user_can' ) && user_can( $user, 'manage_options' );
		return array(
			'is_admin' => $is_admin,
			'roles'    => is_array( $user->roles ) ? array_values( $user->roles ) : array(),
		);
	}


	/**
	 * Base unrestricted policy.
	 *
	 * @param bool   $is_admin     Whether user is admin.
	 * @return array
	 */
	private static function unrestricted_policy( $is_admin ) {
		return array_merge(
			self::empty_restricted_policy(),
			array(
				'restricted'         => false,
				'is_admin'           => $is_admin,
				'roles'              => array(),
				'page_policy_active' => false,
				'page_policy'        => Settings::default_page_policy(),
			)
		);
	}

	/**
	 * Empty restricted policy baseline.
	 *
	 * @return array
	 */
	private static function empty_restricted_policy() {
		return array(
			'hide_advanced_tab'        => false,
			'hide_style_tab'           => false,
			'hide_site_settings'       => false,
			'lock_page_layout'         => false,
			'hide_pro_upsells'         => false,
			'enforce_save_guard'       => true,
			'block_media_global_meta'  => false,
		);
	}
}
