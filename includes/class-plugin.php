<?php
/**
 * Main EditGate plugin orchestrator.
 *
 * Zero-frontend footprint: only boots in wp-admin, Elementor editor/AJAX/REST save contexts, or WP-CLI.
 *
 * @package EditGate
 */

namespace EditGate;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boots plugin components only when in admin, Elementor editor, AJAX, or REST save context.
	 *
	 * @return void
	 */
	public function boot() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The preview handler validates the request.
		if ( ! is_admin() && isset( $_GET['editgate_snapshot_preview'] ) && class_exists( __NAMESPACE__ . '\\Snapshot_Preview' ) ) {
			add_action( 'template_redirect', array( Snapshot_Preview::class, 'prepare' ), 0 );
		}

		if ( ! $this->should_boot() ) {
			return;
		}

		// Ensure tables exist if upgraded in place.
		if ( get_option( 'editgate_db_version' ) !== EDITGATE_DB_VERSION ) {
			Installer::maybe_create_tables();
			update_option( 'editgate_db_version', EDITGATE_DB_VERSION, false );
		}

		if ( ! wp_next_scheduled( 'editgate_prune_storage' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'editgate_prune_storage' );
		}

		add_action(
			'editgate_prune_storage',
			static function () {
				$settings = Settings::get_all();
				if ( class_exists( __NAMESPACE__ . '\\Snapshot_Manager' ) ) {
					Snapshot_Manager::prune( (int) $settings['snapshot_retention_count'] );
				}
			}
		);

		// Admin UI.
		if ( is_admin() ) {
			( new Admin\Admin_Controller() )->register();
		}

		// Elementor Editor & Server-Side Save Guard (only when Elementor is active).
		if ( did_action( 'elementor/loaded' ) || class_exists( '\\Elementor\\Plugin' ) ) {
			( new Editor\Editor_Loader() )->register();
			( new Guard\Save_Guard() )->register();
		}

	}

	/**
	 * Determines whether EditGate should boot on the current request.
	 * Never boots on normal public frontend page loads.
	 *
	 * @return bool
	 */
	private function should_boot() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return true;
		}

		// REST_REQUEST is only defined after plugins_loaded, so detect REST requests from the URL.
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || self::is_rest_url() ) {
			return true;
		}

		// Elementor editor preview iframe requests carry ?elementor-preview=<id>.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['elementor-preview'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Detects a REST API request early (before WordPress defines REST_REQUEST).
	 *
	 * @return bool
	 */
	private static function is_rest_url() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['rest_route'] ) ) {
			return true;
		}
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! function_exists( 'rest_get_url_prefix' ) ) {
			return false;
		}
		$uri    = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		return false !== strpos( $uri, $prefix );
	}

}
