<?php
/**
 * Central settings, role rules, and per-page policy persistence.
 *
 * @package EditGate
 */

namespace EditGate;

defined( 'ABSPATH' ) || exit;

final class Settings {

	/**
	 * Main option key (autoload = false so frontend stays zero-overhead).
	 */
	const OPTION_KEY = 'editgate_settings';

	/**
	 * Per-page policy post meta key.
	 */
	const PAGE_POLICY_META = '_editgate_page_policy';


	/**
	 * Returns default settings structure.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'                  => true,
			'delete_data_on_uninstall' => false,
			'snapshot_retention_count' => 5,
			'roles'                    => array(
				'editor' => self::default_role_rule(),
			),
		);
	}

	/**
	 * Default single role rule schema.
	 *
	 * @return array
	 */
	public static function default_role_rule() {
		return array(
			'enabled'                 => true,
			'preset'                  => 'strict_client',
			'hide_advanced_tab'       => true,
			'hide_style_tab'          => false,
			'hide_site_settings'      => true,
			'lock_page_layout'        => true,
			'hide_pro_upsells'        => true,
			'enforce_save_guard'      => true,
			'block_media_global_meta' => true,
		);
	}

	/**
	 * Ensures default options exist without autoloading on the frontend.
	 *
	 * @return void
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', false );
		}
	}

	/**
	 * Retrieves all plugin settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved    = get_option( self::OPTION_KEY, array() );
		$defaults = self::defaults();

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}


		$merged = array_replace_recursive( $defaults, $saved );

		// Preserve explicit role array keys so removed roles stay removed.
		if ( isset( $saved['roles'] ) && is_array( $saved['roles'] ) ) {
			$merged['roles'] = array();
			foreach ( $saved['roles'] as $role_slug => $rule ) {
				$merged['roles'][ sanitize_key( $role_slug ) ] = array_replace( self::default_role_rule(), is_array( $rule ) ? $rule : array() );
			}
		}


		return $merged;
	}

	/**
	 * Saves sanitized settings.
	 *
	 * @param array $raw Raw settings input.
	 * @return bool
	 */
	public static function save( array $raw ) {
		$clean = self::sanitize( $raw );
		return update_option( self::OPTION_KEY, $clean, false );
	}

	/**
	 * Sanitizes plugin settings array.
	 *
	 * @param array $raw Raw input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$defaults = self::defaults();
		$clean    = array(
			'customized'               => true,
			'enabled'                  => ! empty( $raw['enabled'] ),
			'delete_data_on_uninstall' => ! empty( $raw['delete_data_on_uninstall'] ),
			'snapshot_retention_count' => isset( $raw['snapshot_retention_count'] ) ? max( 1, min( 100, (int) $raw['snapshot_retention_count'] ) ) : $defaults['snapshot_retention_count'],
			'roles'                    => array(),
		);


		if ( isset( $raw['roles'] ) && is_array( $raw['roles'] ) ) {
			foreach ( $raw['roles'] as $role_slug => $rule ) {
				$slug = sanitize_key( $role_slug );
				if ( '' === $slug || 'administrator' === $slug || ! is_array( $rule ) ) {
					continue;
				}
				$clean['roles'][ $slug ] = array(
					'enabled'                 => ! empty( $rule['enabled'] ),
					'preset'                  => isset( $rule['preset'] ) ? sanitize_key( $rule['preset'] ) : 'custom',
					'hide_advanced_tab'       => ! empty( $rule['hide_advanced_tab'] ),
					'hide_style_tab'          => ! empty( $rule['hide_style_tab'] ),
					'hide_site_settings'      => ! empty( $rule['hide_site_settings'] ),
					'lock_page_layout'        => ! empty( $rule['lock_page_layout'] ),
					'hide_pro_upsells'        => ! empty( $rule['hide_pro_upsells'] ),
					'enforce_save_guard'      => ! empty( $rule['enforce_save_guard'] ),
					'block_media_global_meta' => ! empty( $rule['block_media_global_meta'] ),
				);
			}
		}


		return $clean;
	}



	/**
	 * Retrieves a per-page policy.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_page_policy( $post_id ) {
		$policy = get_post_meta( (int) $post_id, self::PAGE_POLICY_META, true );
		if ( ! is_array( $policy ) ) {
			return self::default_page_policy();
		}
		// Only the keys this edition knows about (older data may hold more).
		return array_intersect_key( array_replace_recursive( self::default_page_policy(), $policy ), self::default_page_policy() );
	}

	/**
	 * Default per-page policy schema (default-locked page + content fields the client may edit).
	 *
	 * @return array
	 */
	public static function default_page_policy() {
		return array(
			'version'          => 1,
			'enabled'          => false,
			'client_role'      => 'editor',
			'default_locked'   => true,
			'editable_fields'  => array(), // element_id => array( 'fields' => array(...), 'label' => '...' )
			'base_revision'    => 0,
		);
	}

	/**
	 * Saves a per-page policy.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $policy  Policy payload.
	 * @param mixed $previous Previously reviewed raw meta value, when saving a bulk change.
	 * @return true|\WP_Error
	 */
	public static function save_page_policy( $post_id, array $policy, $previous = null ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return new \WP_Error( 'editgate_bad_post', __( 'Invalid page.', 'editgate' ) );
		}
		$merged = self::sanitize_page_policy( array_replace( self::default_page_policy(), $policy ) );

		$stored = null === $previous ? get_post_meta( $post_id, self::PAGE_POLICY_META, true ) : $previous;
		$merged['base_revision'] = max( time(), (int) ( $stored['base_revision'] ?? 0 ) + 1 );
		$saved = '' === $previous
			? add_post_meta( $post_id, self::PAGE_POLICY_META, wp_slash( $merged ), true )
			: update_post_meta( $post_id, self::PAGE_POLICY_META, wp_slash( $merged ), $previous );
		if ( false === $saved && $merged !== get_post_meta( $post_id, self::PAGE_POLICY_META, true ) ) {
			return new \WP_Error( 'editgate_policy_save', __( 'Could not save the page policy.', 'editgate' ) );
		}
		return true;
	}

	/**
	 * Sanitizes a per-page handoff policy.
	 *
	 * @param array $raw Raw policy.
	 * @return array
	 */
	public static function sanitize_page_policy( array $raw ) {
		$id_key = static function ( $id ) {
			return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id );
		};

		$editable = array();
		if ( isset( $raw['editable_fields'] ) && is_array( $raw['editable_fields'] ) ) {
			foreach ( $raw['editable_fields'] as $el_id => $cfg ) {
				$el_id = $id_key( $el_id );
				if ( '' === $el_id || ! is_array( $cfg ) ) {
					continue;
				}
				$fields = array();
				foreach ( isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : array() as $f ) {
					$f = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $f );
					if ( '' !== $f && 0 !== strpos( $f, '_eg_' ) ) {
						$fields[] = $f;
					}
				}
				if ( empty( $fields ) ) {
					continue;
				}
				$editable[ $el_id ] = array(
					'fields' => array_values( array_unique( $fields ) ),
					'label'  => isset( $cfg['label'] ) ? sanitize_text_field( (string) $cfg['label'] ) : '',
				);
			}
		}


		return array(
			'version'          => 1,
			'enabled'          => ! empty( $raw['enabled'] ),
			'client_role'      => isset( $raw['client_role'] ) ? sanitize_key( (string) $raw['client_role'] ) : 'editor',
			'default_locked'   => ! isset( $raw['default_locked'] ) || ! empty( $raw['default_locked'] ),
			'editable_fields'  => $editable,
			'base_revision'    => isset( $raw['base_revision'] ) ? (int) $raw['base_revision'] : 0,
		);
	}


	/**
	 * Returns all post IDs that currently have an active protected page policy.
	 *
	 * @return int[]
	 */
	public static function get_protected_page_ids() {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::PAGE_POLICY_META
			)
		);

		$ids = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$val = maybe_unserialize( $row->meta_value );
				if ( is_array( $val ) && ! empty( $val['enabled'] ) ) {
					$ids[] = (int) $row->post_id;
				}
			}
		}
		return $ids;
	}


}
