<?php
/**
 * Activation, deactivation, database schema, and uninstall routines.
 *
 * @package EditGate
 */

namespace EditGate;

defined( 'ABSPATH' ) || exit;

final class Installer {

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::maybe_create_tables();
		Settings::ensure_defaults();
		update_option( 'editgate_db_version', EDITGATE_DB_VERSION, false );
	}

	/**
	 * Runs on plugin deactivation (preserves data).
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'editgate_prune_storage' );
	}

	/**
	 * Creates the custom snapshot table when needed.
	 *
	 * @return void
	 */
	public static function maybe_create_tables() {
		global $wpdb;

		if ( ! isset( $wpdb ) ) {
			return;
		}

		$charset_collate = $wpdb->get_charset_collate();
		$snapshots_table = $wpdb->prefix . 'editgate_snapshots';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql_snapshots = "CREATE TABLE {$snapshots_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			label varchar(190) NOT NULL DEFAULT '',
			data_json longtext NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_created (post_id, created_at)
		) {$charset_collate};";


		dbDelta( $sql_snapshots );
	}

	/**
	 * Removes plugin tables and options on full uninstall when opt-in delete is enabled.
	 * On Multisite every site is cleaned, each according to its own opt-in.
	 *
	 * @return void
	 */
	public static function uninstall() {
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
			$any = false;
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				$any = self::uninstall_site() || $any;
				restore_current_blog();
			}
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Cleans one site's EditGate data if that site opted in.
	 *
	 * @return bool Whether data was deleted.
	 */
	private static function uninstall_site() {
		$settings = get_option( Settings::OPTION_KEY, array() );
		if ( empty( $settings['delete_data_on_uninstall'] ) ) {
			return false;
		}

		global $wpdb;

		delete_option( Settings::OPTION_KEY );
		delete_option( 'editgate_db_version' );
		wp_clear_scheduled_hook( 'editgate_prune_storage' );

		if ( isset( $wpdb ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}editgate_snapshots" );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s OR meta_key LIKE %s", '_editgate_page_policy', $wpdb->esc_like( '_editgate_conflict_draft_' ) . '%' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_editgate_' ) . '%', $wpdb->esc_like( '_transient_timeout_editgate_' ) . '%' ) );
			// phpcs:enable
		}
		return true;
	}
}
