<?php
/**
 * Elementor Editor Asset Loader & AJAX Bridge.
 *
 * Enqueues EditGate guardrails strictly inside the Elementor editor and preview iframe.
 * Zero assets are ever loaded on the public frontend.
 *
 * @package EditGate
 */

namespace EditGate\Editor;

use EditGate\Core\Policy_Resolver;
use EditGate\Settings;

defined( 'ABSPATH' ) || exit;

final class Editor_Loader {

	/**
	 * Registers Elementor editor hooks and AJAX handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_editor_styles' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_editor_scripts' ) );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_preview_styles' ) );


		// Editor AJAX actions.
		add_action( 'wp_ajax_editgate_save_page_policy', array( $this, 'ajax_save_page_policy' ) );
		add_action( 'wp_ajax_editgate_get_save_report', array( $this, 'ajax_get_save_report' ) );
	}


	/**
	 * Asset version: the plugin version plus the file's modified time, so browsers fetch a fresh copy
	 * whenever a file changes (also between builds that keep the same plugin version).
	 *
	 * @param string $relative Path inside the plugin folder.
	 * @return string
	 */
	private static function asset_version( $relative ) {
		$file = EDITGATE_DIR . $relative;
		return file_exists( $file ) ? EDITGATE_VERSION . '.' . filemtime( $file ) : EDITGATE_VERSION;
	}

	/**
	 * Enqueues editor panel guardrail stylesheet.
	 *
	 * @return void
	 */
	public function enqueue_editor_styles() {
		wp_enqueue_style(
			'editgate-editor',
			EDITGATE_URL . 'assets/css/editor-guardrails.css',
			array(),
			self::asset_version( 'assets/css/editor-guardrails.css' )
		);
	}

	/**
	 * Enqueues lightweight preview-iframe styles (padlock indicators only).
	 *
	 * @return void
	 */
	public function enqueue_preview_styles() {
		wp_enqueue_style(
			'editgate-preview',
			EDITGATE_URL . 'assets/css/editor-guardrails.css',
			array(),
			self::asset_version( 'assets/css/editor-guardrails.css' )
		);
	}

	/**
	 * Enqueues decoupled core + V3 Classic + V4 Atomic editor scripts with resolved policy config.
	 *
	 * @return void
	 */
	public function enqueue_editor_scripts() {
		$post_id = $this->detect_editor_post_id();
		$user_id = get_current_user_id();
		$policy  = Policy_Resolver::resolve( $user_id, $post_id );

		wp_enqueue_script(
			'editgate-editor-core',
			EDITGATE_URL . 'assets/js/editor-core.js',
			array( 'jquery' ),
			self::asset_version( 'assets/js/editor-core.js' ),
			true
		);

		wp_enqueue_script(
			'editgate-adapter-v3',
			EDITGATE_URL . 'assets/js/adapter-v3.js',
			array( 'editgate-editor-core', 'elementor-editor' ),
			self::asset_version( 'assets/js/adapter-v3.js' ),
			true
		);

		wp_enqueue_script(
			'editgate-adapter-v4',
			EDITGATE_URL . 'assets/js/adapter-v4.js',
			array( 'editgate-editor-core' ),
			self::asset_version( 'assets/js/adapter-v4.js' ),
			true
		);

		wp_localize_script(
			'editgate-editor-core',
			'EditGateConfig',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'editgate_editor' ),
				'postId'       => $post_id,
				'policy'       => $policy,
				'baseRevision' => isset( $policy['page_policy']['base_revision'] ) ? (int) $policy['page_policy']['base_revision'] : 0,
				'isAdmin'      => current_user_can( 'manage_options' ),
				'strings'      => array(
					'lockedTitle'     => __( 'Protected by EditGate', 'editgate' ),
					'mediaAltWarning' => __( 'Note: Editing alt text in the Media Library updates it globally across the site.', 'editgate' ),
					'revertedPrefix'  => __( 'Protected changes reverted on save:', 'editgate' ),
					'conflictNotice'  => __( 'This page was updated by your agency while you were editing. Your draft was saved separately — please reload.', 'editgate' ),
					'allowEdit'       => __( 'Let Client Edit Content', 'editgate' ),
					'disallowEdit'    => __( 'Stop Client Content Edits', 'editgate' ),
					'allowEditDone'   => __( 'The client can now edit this element\'s content fields.', 'editgate' ),
					'disallowDone'    => __( 'This element is fully locked for the client again.', 'editgate' ),
					'policySaveError' => __( 'Could not save the page protection settings.', 'editgate' ),
				),
			)
		);
	}

	/**
	 * AJAX: Admin saves per-page handoff policy from inside the editor.
	 *
	 * @return void
	 */
	public function ajax_save_page_policy() {
		check_ajax_referer( 'editgate_editor', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Administrators only.', 'editgate' ) ), 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit this page.', 'editgate' ) ), 403 );
		}
		// The policy arrives as a JSON string. Every value of the decoded array is sanitized field by
		// field in Settings::sanitize_page_policy() straight away, before anything else reads it.
		$json = isset( $_POST['policy'] ) && is_string( $_POST['policy'] ) ? wp_unslash( $_POST['policy'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON: decoded and sanitized on the next line.
		$raw  = '' !== $json ? json_decode( $json, true ) : null;
		$raw  = is_array( $raw ) ? Settings::sanitize_page_policy( $raw ) : null;

		if ( $post_id <= 0 || null === $raw ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page policy payload.', 'editgate' ) ), 400 );
		}

		$saved = Settings::save_page_policy( $post_id, $raw );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 403 );
		}

		wp_send_json_success(
			array(
				'policy' => Settings::get_page_policy( $post_id ),
			)
		);
	}


	/**
	 * AJAX: Fetches the last Save_Guard reconciliation report so the editor can notify the client.
	 *
	 * @return void
	 */
	public function ajax_get_save_report() {
		check_ajax_referer( 'editgate_editor', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit this page.', 'editgate' ) ), 403 );
		}
		$user_id = get_current_user_id();
		$key     = 'editgate_last_save_' . $post_id . '_' . $user_id;
		$report  = get_transient( $key );

		if ( false !== $report ) {
			delete_transient( $key );
		}

		wp_send_json_success( array( 'report' => $report ? $report : null ) );
	}

	/**
	 * Detects the current post ID being edited in Elementor.
	 *
	 * @return int
	 */
	private function detect_editor_post_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return (int) $_GET['post'];
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['elementor-preview'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return (int) $_GET['elementor-preview'];
		}
		return get_the_ID() ? (int) get_the_ID() : 0;
	}
}
