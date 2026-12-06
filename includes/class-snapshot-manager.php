<?php
/**
 * Automatic Pre-Save Snapshots & 1-Click Rollback.
 *
 * @package EditGate
 */

namespace EditGate;

defined( 'ABSPATH' ) || exit;

final class Snapshot_Manager {

	/**
	 * Captures a JSON snapshot of `_elementor_data` before a restricted user saves.
	 *
	 * @param int    $post_id  Post ID.
	 * @param int    $user_id  User ID.
	 * @param mixed  $raw_data Raw JSON string or array.
	 * @param string $label    Human label.
	 * @return int|false Inserted snapshot ID or false.
	 */
	public static function capture( $post_id, $user_id, $raw_data, $label = '' ) {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}

		$json = is_string( $raw_data ) ? $raw_data : wp_json_encode( $raw_data );
		if ( ! is_string( $json ) || '' === trim( $json ) ) {
			return false;
		}

		$table = $wpdb->prefix . 'editgate_snapshots';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'post_id'    => (int) $post_id,
				'user_id'    => (int) $user_id,
				'label'      => sanitize_text_field( $label ),
				'data_json'  => $json,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s' )
		);

		return $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Counts snapshots for existing pages, most recently captured page first.
	 *
	 * @return array<int,int>
	 */
	public static function page_counts() {
		global $wpdb;
		$table = $wpdb->prefix . 'editgate_snapshots';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, read for one admin screen.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT snapshots.post_id, COUNT(*) AS total FROM %i AS snapshots INNER JOIN %i AS posts ON posts.ID = snapshots.post_id GROUP BY snapshots.post_id ORDER BY MAX(snapshots.id) DESC',
				$table,
				$wpdb->posts
			),
			ARRAY_A
		);
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['post_id'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Lists recent snapshots (optionally filtered by post_id).
	 *
	 * @param int  $post_id      Post ID (0 for all).
	 * @param int  $limit        Max rows.
	 * @param bool $include_data Include Elementor data when listing a single page.
	 * @param int  $offset       Rows to skip for a single page.
	 * @return array
	 */
	public static function list_recent( $post_id = 0, $limit = 30, $include_data = false, $offset = 0 ) {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}

		$table = $wpdb->prefix . 'editgate_snapshots';
		$limit = max( 1, min( 200, (int) $limit ) );

		if ( $post_id > 0 ) {
			$offset = max( 0, (int) $offset );
			if ( $include_data ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare( 'SELECT id, post_id, user_id, label, created_at, data_json FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, (int) $post_id, $limit, $offset ),
					ARRAY_A
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare( 'SELECT id, post_id, user_id, label, created_at FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, (int) $post_id, $limit, $offset ),
					ARRAY_A
				);
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT s.id, s.post_id, s.user_id, s.label, s.created_at FROM %i AS s INNER JOIN %i AS p ON p.ID = s.post_id ORDER BY s.id DESC LIMIT %d',
					$table,
					$wpdb->posts,
					$limit
				),
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Restores a snapshot back into `_elementor_data` and clears Elementor CSS cache.
	 *
	 * @param int $snapshot_id Snapshot ID.
	 * @return int|\WP_Error ID of the restored page, or an error.
	 */
	public static function restore( $snapshot_id ) {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return new \WP_Error( 'editgate_no_db', __( 'Database unavailable.', 'editgate' ) );
		}

		$row = self::get( $snapshot_id );
		if ( ! $row ) {
			return new \WP_Error( 'editgate_snapshot_missing', __( 'Snapshot not found.', 'editgate' ) );
		}

		$post_id = (int) $row['post_id'];
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'editgate_snapshot_post_missing', __( 'The page for this snapshot no longer exists.', 'editgate' ) );
		}
		$json = (string) $row['data_json'];
		if ( ! is_array( json_decode( $json, true ) ) ) {
			return new \WP_Error( 'editgate_snapshot_invalid', __( 'This snapshot could not be read.', 'editgate' ) );
		}

		$live = get_post_meta( $post_id, '_elementor_data', true );
		if ( $json !== $live ) {
			$backup = self::capture( $post_id, get_current_user_id(), '' === $live ? '[]' : $live, __( 'Before snapshot restore', 'editgate' ) );
			if ( ! $backup ) {
				return new \WP_Error( 'editgate_snapshot_backup_failed', __( 'The live page could not be backed up. Restore was cancelled.', 'editgate' ) );
			}

			$saved = \EditGate\Guard\Save_Guard::without_guard(
				static function () use ( $post_id, $json, $live ) {
					return update_post_meta( $post_id, '_elementor_data', wp_slash( $json ), $live );
				}
			);
			if ( ! $saved && $json !== get_post_meta( $post_id, '_elementor_data', true ) ) {
				return new \WP_Error( 'editgate_snapshot_restore_failed', __( 'The snapshot could not be restored.', 'editgate' ) );
			}
		}

		// Clear Elementor's generated CSS cache so restored layout renders immediately.
		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}


		return $post_id;
	}

	/**
	 * Gets a snapshot and its saved Elementor data.
	 *
	 * @param int $snapshot_id Snapshot ID.
	 * @return array|null
	 */
	public static function get( $snapshot_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'editgate_snapshots';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $snapshot_id ),
			ARRAY_A
		);
	}

	/**
	 * Prunes old snapshots keeping the latest N snapshots per post.
	 *
	 * @param int $keep_per_post Max snapshots to retain per post.
	 * @return void
	 */
	public static function prune( $keep_per_post = 5 ) {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$keep  = max( 1, (int) $keep_per_post );
		$table = $wpdb->prefix . 'editgate_snapshots';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i', $table ) );
		if ( ! is_array( $post_ids ) ) {
			return;
		}

		foreach ( $post_ids as $pid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cutoff_id = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT 1 OFFSET %d',
					$table,
					(int) $pid,
					$keep
				)
			);
			if ( $cutoff_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						'DELETE FROM %i WHERE post_id = %d AND id <= %d',
						$table,
						(int) $pid,
						(int) $cutoff_id
					)
				);
			}
		}
	}
}
