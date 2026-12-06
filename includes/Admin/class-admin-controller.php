<?php
/**
 * WordPress Admin Dashboard for EditGate.
 *
 * Registers the menus, assets and form handlers. The screens themselves are rendered by
 * Admin_Pages (Overview, Protected pages, Role guardrails, Snapshots, Settings, and the
 * Network Admin screen).
 *
 * @package EditGate
 */

namespace EditGate\Admin;

use EditGate\Core\Policy_Resolver;
use EditGate\Core\Presets;
use EditGate\Settings;

defined( 'ABSPATH' ) || exit;

final class Admin_Controller {

	/**
	 * Registers admin menu, assets, and form/AJAX handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		if ( is_multisite() ) {
			add_action( 'network_admin_menu', array( $this, 'register_network_menu' ) );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EDITGATE_FILE ), array( $this, 'action_links' ) );
		add_filter( 'network_admin_plugin_action_links_' . plugin_basename( EDITGATE_FILE ), array( $this, 'network_action_links' ) );

		add_action( 'admin_post_editgate_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_editgate_toggle_page_protect', array( $this, 'handle_toggle_page_protect' ) );
		add_action( 'admin_post_editgate_restore_snapshot', array( $this, 'handle_restore_snapshot' ) );
		add_action( 'admin_post_editgate_bulk_protect', array( $this, 'handle_bulk_protect' ) );
		add_action( 'wp_ajax_editgate_lens_toggle', array( $this, 'handle_lens_toggle' ) );

	}

	/**
	 * Adds top-level EditGate menu item.
	 *
	 * @return void
	 */
	public function register_menu() {
		$title = 'EditGate';

		add_menu_page(
			$title,
			$title,
			'manage_options',
			'editgate',
			array( $this, 'render_page' ),
			'dashicons-lock',
			59
		);
	}

	/**
	 * Adds the EditGate screen to Network Admin (an overview of every site).
	 *
	 * @return void
	 */
	public function register_network_menu() {
		add_menu_page(
			'EditGate',
			'EditGate',
			'manage_network_options',
			'editgate',
			array( $this, 'render_network_page' ),
			'dashicons-lock',
			59
		);
	}

	/**
	 * Renders the Network Admin screen: a per-site overview.
	 *
	 * @return void
	 */
	public function render_network_page() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'editgate' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'sites';
		( new Admin_Pages() )->render_network( $tab );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=editgate' ) ) . '">' . esc_html__( 'Settings', 'editgate' ) . '</a>' );
		return $links;
	}

	/**
	 * Adds a Settings link on the Network Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function network_action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( network_admin_url( 'admin.php?page=editgate' ) ) . '">' . esc_html__( 'Settings', 'editgate' ) . '</a>' );
		return $links;
	}


	/**
	 * Enqueues admin assets only on EditGate screens.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_editgate' !== $hook && 'toplevel_page_editgate-network' !== $hook ) {
			return;
		}
		$css = 'assets/css/admin.css';
		$js  = 'assets/js/admin.js';
		wp_enqueue_style( 'editgate-admin', EDITGATE_URL . $css, array(), EDITGATE_VERSION . '.' . filemtime( EDITGATE_DIR . $css ) );
		wp_enqueue_script( 'editgate-admin', EDITGATE_URL . $js, array(), EDITGATE_VERSION . '.' . filemtime( EDITGATE_DIR . $js ), true );
		wp_localize_script(
			'editgate-admin',
			'EditGateAdmin',
			array(
				'presets'   => Presets::all(),
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'lensNonce' => wp_create_nonce( 'editgate_lens' ),
				'i18n'      => array(
					'saved'  => __( 'Saved', 'editgate' ),
					'failed' => __( 'Could not save. Try again.', 'editgate' ),
				),
			)
		);
	}

	/**
	 * Handles saving main settings (role guardrails and general settings).
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		check_admin_referer( 'editgate_save_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'editgate' ) );
		}

		$current = Settings::get_all();
		// Every value of the form is plain text, a number or a checkbox: sanitize all of them on arrival.
		// Settings::save() then validates each field against its own type.
		$posted  = isset( $_POST['editgate'] ) && is_array( $_POST['editgate'] ) ? map_deep( wp_unslash( $_POST['editgate'] ), 'sanitize_text_field' ) : array();
		$tab     = isset( $_POST['editgate_tab'] ) ? sanitize_key( (string) wp_unslash( $_POST['editgate_tab'] ) ) : 'roles';

		if ( 'roles' === $tab ) {
			$posted_roles = isset( $posted['roles'] ) && is_array( $posted['roles'] ) ? $posted['roles'] : array();
			$current['roles'] = $posted_roles;
		} elseif ( 'settings' === $tab ) {
			$current['enabled']                  = ! empty( $posted['enabled'] );
			$current['delete_data_on_uninstall'] = ! empty( $posted['delete_data_on_uninstall'] );
			if ( isset( $posted['snapshot_retention_count'] ) ) {
				$current['snapshot_retention_count'] = (int) $posted['snapshot_retention_count'];
			}
		}

		Settings::save( $current );

		$redirect = array(
			'page'    => 'editgate',
			'tab'     => $tab,
			'updated' => '1',
		);
		if ( 'roles' === $tab && ! empty( $_POST['editgate_role'] ) ) {
			$redirect['role'] = sanitize_key( (string) wp_unslash( $_POST['editgate_role'] ) );
		}
		wp_safe_redirect( add_query_arg( $redirect, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handles activating or deactivating Default-Locked Page Protection on a specific page.
	 *
	 * @return void
	 */
	public function handle_toggle_page_protect() {
		check_admin_referer( 'editgate_toggle_page_protect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'editgate' ) );
		}

		$post_id     = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			wp_die( esc_html__( 'Invalid page.', 'editgate' ) );
		}
		$enable      = ! empty( $_POST['enable'] );
		$client_role = isset( $_POST['client_role'] ) ? sanitize_key( (string) wp_unslash( $_POST['client_role'] ) ) : 'editor';

		$policy                = Settings::get_page_policy( $post_id );
		$policy['enabled']     = $enable;
		$policy['client_role'] = $client_role ? $client_role : 'editor';

		$res = Settings::save_page_policy( $post_id, $policy );
		$arg = is_wp_error( $res ) ? array( 'error' => rawurlencode( $res->get_error_message() ) ) : array( 'updated' => '1' );

		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'editgate', 'tab' => 'pages' ), $arg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handles 1-click snapshot restore.
	 *
	 * @return void
	 */
	public function handle_restore_snapshot() {
		check_admin_referer( 'editgate_restore_snapshot' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'editgate' ) );
		}

		$snapshot_id = isset( $_POST['snapshot_id'] ) ? (int) $_POST['snapshot_id'] : 0;
		$res         = new \WP_Error( 'editgate_snapshot_missing', __( 'Snapshot not found.', 'editgate' ) );
		if ( $snapshot_id > 0 && class_exists( 'EditGate\\Snapshot_Manager' ) ) {
			$res = \EditGate\Snapshot_Manager::restore( $snapshot_id );
		}

		$args = array(
			'page' => 'editgate',
			'tab'  => 'snapshots',
		);
		if ( is_wp_error( $res ) ) {
			$args['error'] = rawurlencode( $res->get_error_message() );
		} else {
			$args['restored'] = '1';
			$args['snap_post'] = $res;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}


	/**
	 * Protects several Elementor pages at once for one client role.
	 *
	 * @return void
	 */
	public function handle_bulk_protect() {
		check_admin_referer( 'editgate_bulk_protect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'editgate' ) );
		}

		$ids   = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ? array_map( 'intval', wp_unslash( $_POST['post_ids'] ) ) : array();
		$role  = isset( $_POST['client_role'] ) ? sanitize_key( (string) wp_unslash( $_POST['client_role'] ) ) : 'editor';
		$roles = wp_roles()->get_names();
		if ( 'administrator' === $role || ! isset( $roles[ $role ] ) ) {
			$role = 'editor';
		}

		$done  = 0;
		$error = '';
		foreach ( array_unique( array_filter( $ids ) ) as $post_id ) {
			if ( ! get_post( $post_id ) ) {
				continue;
			}
			$policy                = Settings::get_page_policy( $post_id );
			$policy['enabled']     = true;
			$policy['client_role'] = $role;
			$res                   = Settings::save_page_policy( $post_id, $policy );
			if ( is_wp_error( $res ) ) {
				$error = $res->get_error_message();
				break;
			}
			++$done;
		}

		$args = array(
			'page'      => 'editgate',
			'tab'       => 'pages',
			'protected' => $done,
		);
		if ( '' !== $error ) {
			$args['error'] = rawurlencode( $error );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}


	/**
	 * Saves one guardrail switch from the Client lens (AJAX).
	 *
	 * @return void
	 */
	public function handle_lens_toggle() {
		check_ajax_referer( 'editgate_lens', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'editgate' ) ), 403 );
		}

		$role  = isset( $_POST['role'] ) ? sanitize_key( (string) wp_unslash( $_POST['role'] ) ) : '';
		$field = isset( $_POST['field'] ) ? sanitize_key( (string) wp_unslash( $_POST['field'] ) ) : '';
		$value = isset( $_POST['value'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['value'] ) );

		$fields = array_flip( array( 'enabled', 'hide_style_tab', 'hide_advanced_tab', 'hide_site_settings', 'lock_page_layout', 'enforce_save_guard' ) );
		$names = wp_roles()->get_names();
		unset( $names['administrator'] );

		if ( ! isset( $fields[ $field ] ) || ! isset( $names[ $role ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown role or guardrail.', 'editgate' ) ), 400 );
		}

		$current = Settings::get_all();
		$rule    = isset( $current['roles'][ $role ] ) && is_array( $current['roles'][ $role ] )
			? $current['roles'][ $role ]
			: array_merge( Settings::default_role_rule(), array( 'enabled' => false ) );

		$rule[ $field ] = $value;
		if ( 'enabled' !== $field ) {
			$rule['preset'] = 'custom';
		}
		$current['roles'][ $role ] = $rule;
		Settings::save( $current );

		wp_send_json_success(
			array(
				'role'  => $role,
				'field' => $field,
				'value' => $value,
			)
		);
	}

	/**
	 * Renders the EditGate admin screen (see Admin_Pages).
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'editgate' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'overview';
		( new Admin_Pages() )->render_site( $tab );
	}
}
