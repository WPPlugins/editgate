<?php
/**
 * Server-Side Save Guard & Document Reconciliation Engine.
 *
 * Intercepts Elementor's actual persistence write paths (manual update, draft, autosave, and REST)
 * via update_post_metadata on `_elementor_data` (avoiding the action-only `elementor/document/before_save` trap),
 * reconciles incoming changes against the resolved policy, reverts only unauthorized deltas, and
 * records snapshots.
 *
 * @package EditGate
 */

namespace EditGate\Guard;

use EditGate\Core\Policy_Resolver;
use EditGate\Settings;

defined( 'ABSPATH' ) || exit;

final class Save_Guard {


	/**
	 * Setting keys considered part of the Advanced tab in Elementor Classic.
	 */
	const ADVANCED_TAB_PREFIXES = array(
		'_margin',
		'_padding',
		'_z_index',
		'z_index',
		'_element_id',
		'_css_classes',
		'_attributes',
		'_cssid',
		'attributes',
		'custom_css',
		'motion_fx_',
		'_animation',
		'sticky',
		'hide_desktop',
		'hide_tablet',
		'hide_mobile',
		'_position',
		'_offset_',
		'_transform_',
		'_background_',
		'_border_',
		'_mask_',
	);

	/**
	 * Style-tab setting key patterns.
	 */
	const STYLE_TAB_PATTERNS = array(
		'color',
		'typography_',
		'background_',
		'border_',
		'box_shadow',
		'text_shadow',
		'opacity',
		'css_filters',
		'width',
		'height',
		'space_between',
		'icon_size',
	);

	/**
	 * Node-level keys of Elementor V4 atomic elements that sit beside `settings`:
	 * local styles (Style tab) and interactions (animations).
	 */
	const ATOMIC_NODE_KEYS = array( 'styles', 'interactions' );



	/**
	 * Re-entrancy guard when Save_Guard writes reconciled data itself.
	 *
	 * @var bool
	 */
	private static $bypass_meta_hook = false;

	/**
	 * Last reconciliation report keyed by post_id (attached to Elementor AJAX response / admin notices).
	 *
	 * @var array<int, array>
	 */
	private static $last_reports = array();

	/**
	 * Page-layout reverts made in this request, keyed by post_id (merged into the save report).
	 *
	 * @var array<int, array>
	 */
	private static $layout_reverts = array();

	/**
	 * Registers WordPress & Elementor write-path hooks.
	 *
	 * @return void
	 */
	public function register() {
		// Primary write-path interceptor: catches manual save, draft, autosave, and REST persistence.
		add_filter( 'update_post_metadata', array( $this, 'intercept_elementor_data_update' ), 10, 5 );

		// Brand-new meta rows (first save of a page / autosave revision) go through add_metadata instead.
		add_filter( 'add_post_metadata', array( $this, 'intercept_elementor_data_add' ), 10, 5 );

		// Site Settings (Elementor Kit) server-side lock for restricted roles with "Hide Site Settings".
		add_filter( 'update_post_metadata', array( $this, 'guard_kit_meta' ), 9, 4 );
		add_filter( 'add_post_metadata', array( $this, 'guard_kit_meta' ), 9, 4 );

		// "Lock page layout": keep the page template and Hide Title for restricted roles.
		add_filter( 'elementor/document/save/data', array( $this, 'guard_page_layout' ), 9, 2 );
		add_filter( 'update_post_metadata', array( $this, 'guard_page_template_meta' ), 9, 4 );
		add_filter( 'add_post_metadata', array( $this, 'guard_page_template_meta' ), 9, 4 );


		// Store reconciliation feedback for the editor to fetch after saving.
		add_action( 'elementor/document/after_save', array( $this, 'on_after_save' ), 10, 2 );
	}

	/**
	 * Returns the last reconciliation report for a post in this request.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function get_last_report( $post_id ) {
		return isset( self::$last_reports[ (int) $post_id ] ) ? self::$last_reports[ (int) $post_id ] : null;
	}

	/**
	 * Runs a callback with the Save Guard disabled (trusted admin writes such as snapshot restore).
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function without_guard( callable $callback ) {
		$prev                   = self::$bypass_meta_hook;
		self::$bypass_meta_hook = true;
		try {
			return $callback();
		} finally {
			self::$bypass_meta_hook = $prev;
		}
	}

	/**
	 * Blocks restricted users from writing Elementor Site Settings (the active Kit) when Site Settings are hidden.
	 *
	 * @param null|bool $check     Short-circuit value.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @return null|bool
	 */
	public function guard_kit_meta( $check, $object_id, $meta_key, $meta_value ) {
		if ( null !== $check || self::$bypass_meta_hook ) {
			return $check;
		}
		if ( ! in_array( $meta_key, array( '_elementor_page_settings', '_elementor_data' ), true ) ) {
			return $check;
		}
		$kit_id = (int) get_option( 'elementor_active_kit', 0 );
		$post_id = (int) $object_id;
		$parent  = function_exists( 'wp_is_post_revision' ) ? (int) wp_is_post_revision( $post_id ) : 0;
		if ( $kit_id <= 0 || ( $post_id !== $kit_id && $parent !== $kit_id ) ) {
			return $check;
		}
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return $check;
		}
		$policy = Policy_Resolver::resolve( $user_id, 0 );
		if ( ! empty( $policy['restricted'] ) && ! empty( $policy['hide_site_settings'] ) ) {
			self::$last_reports[ $post_id ] = array(
				'reverted'       => array(
					array(
						'element_id' => 'kit',
						'field'      => $meta_key,
						'reason'     => 'site_settings_locked',
					),
				),
				'sanitized'      => false,
				'accepted_count' => 0,
				'conflict'       => false,
			);
			return false;
		}
		return $check;
	}

	/**
	 * Whether "Lock page layout" applies to this post for the current user.
	 *
	 * Pages that have never been built with Elementor are left alone, so a client can still
	 * create a new page and get Elementor's default layout.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function page_layout_locked( $post_id ) {
		$post_id = (int) $post_id;
		$user_id = get_current_user_id();
		if ( $post_id <= 0 || $user_id <= 0 ) {
			return false;
		}
		if ( $post_id === (int) get_option( 'elementor_active_kit', 0 ) ) {
			return false;
		}
		$status = get_post_status( $post_id );
		if ( ! $status || 'auto-draft' === $status ) {
			return false;
		}
		if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) || '' === (string) get_post_meta( $post_id, '_elementor_data', true ) ) {
			return false;
		}
		$policy = Policy_Resolver::resolve( $user_id, $post_id );
		return ! empty( $policy['restricted'] ) && ! empty( $policy['lock_page_layout'] );
	}

	/**
	 * Current page template, with an empty value read as 'default'.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function current_page_template( $post_id ) {
		$template = (string) get_post_meta( (int) $post_id, '_wp_page_template', true );
		return '' === $template ? 'default' : $template;
	}

	/**
	 * Records a page-layout revert for the editor's save feedback.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $field   Field that was kept.
	 * @return void
	 */
	private static function record_layout_revert( $post_id, $field ) {
		$post_id = (int) $post_id;
		if ( ! isset( self::$layout_reverts[ $post_id ] ) ) {
			self::$layout_reverts[ $post_id ] = array();
		}
		foreach ( self::$layout_reverts[ $post_id ] as $row ) {
			if ( $row['field'] === $field ) {
				return;
			}
		}
		self::$layout_reverts[ $post_id ][] = array(
			'element_id' => 'document',
			'field'      => $field,
			'reason'     => 'page_layout_locked',
		);
	}

	/**
	 * Keeps the page template and Hide Title in Elementor's Page Settings save for restricted roles
	 * with "Lock page layout" on. The rest of Page Settings (title, status, image...) saves normally.
	 *
	 * @param array  $data     Document save data.
	 * @param object $document Elementor document.
	 * @return array
	 */
	public function guard_page_layout( $data, $document ) {
		if ( self::$bypass_meta_hook || ! is_array( $data ) || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return $data;
		}
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return $data;
		}
		$post_id = (int) $document->get_main_id();
		if ( ! self::page_layout_locked( $post_id ) ) {
			return $data;
		}

		$current = self::current_page_template( $post_id );
		if ( array_key_exists( 'template', $data['settings'] ) ) {
			if ( (string) $data['settings']['template'] !== $current ) {
				$data['settings']['template'] = $current;
				self::record_layout_revert( $post_id, 'template' );
			}
		} elseif ( 'default' !== $current ) {
			$data['settings']['template'] = $current;
		}

		$saved    = get_post_meta( $post_id, '_elementor_page_settings', true );
		$old_hide = is_array( $saved ) && isset( $saved['hide_title'] ) ? (string) $saved['hide_title'] : '';
		$new_hide = isset( $data['settings']['hide_title'] ) ? (string) $data['settings']['hide_title'] : '';
		if ( $new_hide !== $old_hide ) {
			if ( '' === $old_hide ) {
				unset( $data['settings']['hide_title'] );
			} else {
				$data['settings']['hide_title'] = $old_hide;
			}
			self::record_layout_revert( $post_id, 'hide_title' );
		}

		return $data;
	}

	/**
	 * Blocks page template changes from any other path (REST API, Quick Edit, block editor)
	 * on Elementor pages for restricted roles with "Lock page layout" on.
	 *
	 * @param null|bool $check      Short-circuit value.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @return null|bool
	 */
	public function guard_page_template_meta( $check, $object_id, $meta_key, $meta_value ) {
		if ( null !== $check || self::$bypass_meta_hook || '_wp_page_template' !== $meta_key ) {
			return $check;
		}
		$post_id = (int) $object_id;
		if ( ! metadata_exists( 'post', $post_id, '_wp_page_template' ) || ! self::page_layout_locked( $post_id ) ) {
			return $check;
		}
		$new = is_scalar( $meta_value ) ? (string) $meta_value : '';
		$new = '' === $new ? 'default' : $new;
		if ( $new === self::current_page_template( $post_id ) ) {
			return $check;
		}
		self::record_layout_revert( $post_id, 'template' );
		return false;
	}

	/**
	 * Same as intercept_elementor_data_update() for brand-new meta rows.
	 *
	 * @param null|bool $check      Short-circuit value.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @param bool      $unique     Unique flag.
	 * @return null|bool
	 */
	public function intercept_elementor_data_add( $check, $object_id, $meta_key, $meta_value, $unique ) {
		if ( null !== $check || self::$bypass_meta_hook || '_elementor_data' !== $meta_key ) {
			return $check;
		}
		$result = $this->intercept_elementor_data_update( $check, $object_id, $meta_key, $meta_value, '' );
		// update_post_meta() inside the handler already wrote the reconciled row; tell add_metadata it is handled.
		return $result;
	}

	/**
	 * Intercepts updates to `_elementor_data` post meta and reconciles unauthorized changes.
	 *
	 * @param null|bool $check      Whether to allow updating metadata.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value New meta value (JSON string).
	 * @param mixed     $prev_value Previous value if specified.
	 * @return null|bool
	 */
	public function intercept_elementor_data_update( $check, $object_id, $meta_key, $meta_value, $prev_value ) {
		if ( self::$bypass_meta_hook || '_elementor_data' !== $meta_key ) {
			return $check;
		}

		if ( null !== $check ) {
			return $check;
		}

		$post_id = (int) $object_id;
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return $check;
		}

		// Autosaves and revisions are judged against the parent page's policy and saved layout.
		$source_id = $post_id;
		$parent_id = function_exists( 'wp_is_post_revision' ) ? (int) wp_is_post_revision( $post_id ) : 0;
		if ( $parent_id > 0 ) {
			$source_id = $parent_id;
		}

		$policy = Policy_Resolver::resolve( $user_id, $source_id );


		if ( empty( $policy['restricted'] ) ) {
			return $check;
		}
		// A protected handoff page is always guarded, even if the role rule turned the general Save Guard off.
		if ( empty( $policy['enforce_save_guard'] ) && empty( $policy['page_policy_active'] ) ) {
			return $check;
		}

		$old_raw = get_post_meta( $source_id, '_elementor_data', true );
		$old_arr = is_string( $old_raw ) && '' !== $old_raw ? json_decode( $old_raw, true ) : ( is_array( $old_raw ) ? $old_raw : array() );

		// WordPress has already unslashed $meta_value before this filter runs; unslashing again would
		// strip the backslashes of JSON escapes (\" inside HTML) and make the guard silently bail out.
		$new_arr = is_string( $meta_value ) ? json_decode( $meta_value, true ) : ( is_array( $meta_value ) ? $meta_value : null );

		if ( ! is_array( $new_arr ) ) {
			// Unreadable payload for a guarded user: refuse rather than let an unchecked layout through.
			self::$last_reports[ $post_id ] = array(
				'reverted'       => array(
					array(
						'element_id' => 'document',
						'field'      => 'save',
						'reason'     => 'unreadable_payload_blocked',
					),
				),
				'sanitized'      => false,
				'accepted_count' => 0,
				'conflict'       => false,
			);
			return false;
		}
		if ( ! is_array( $old_arr ) || empty( $old_arr ) ) {
			// Nothing saved yet, so there is no agency layout to protect.
			return $check;
		}

		// Nothing changed (e.g. Elementor copying the saved layout into a revision): let it through untouched.
		if ( $old_arr === $new_arr ) {
			return $check;
		}

		// Base revision the editor was opened with (stale-session check). This runs inside Elementor's
		// own save request, which Elementor has already checked with its nonce and capability checks.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$client_base_rev = isset( $_POST['editgate_base_revision'] ) ? (int) $_POST['editgate_base_revision'] : 0;

		$result = self::reconcile(
			$old_arr,
			$new_arr,
			$policy,
			array(
				'post_id'              => $post_id,
				'user_id'              => $user_id,
				'client_base_revision' => $client_base_rev,
			)
		);

		self::$last_reports[ $post_id ]   = $result;
		self::$last_reports[ $source_id ] = $result;


		// On stale base revision conflict, preserve the saved revision and store client draft separately.
		if ( ! empty( $result['conflict'] ) ) {
			update_post_meta( $post_id, '_editgate_conflict_draft_' . $user_id, wp_slash( wp_json_encode( $new_arr ) ) );
			return false;
		}

		// Only consume history for a main document save that will change the stored layout.
		if ( 0 === $parent_id && $result['elements'] !== $old_arr && class_exists( 'EditGate\\Snapshot_Manager' ) ) {
			\EditGate\Snapshot_Manager::capture( $post_id, $user_id, $old_raw, __( 'Pre-client save snapshot', 'editgate' ) );
		}
		// The reconciled tree is authoritative even when no change produced a report entry.
		if ( $result['elements'] === $new_arr ) {
			return $check;
		}

		// Persist the reconciled tree cleanly without recursing.
		self::without_guard(
			static function () use ( $post_id, $result ) {
				update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $result['elements'] ) ) );
			}
		);

		// Returning true tells WordPress the meta update has already been handled.
		return true;
	}



	/**
	 * Stores last reconciliation report in transient for immediate editor toast feedback after save.
	 *
	 * @param object $document Elementor document.
	 * @param array  $data     Saved data.
	 * @return void
	 */
	public function on_after_save( $document, $data ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return;
		}
		$post_id = (int) $document->get_main_id();
		$user_id = get_current_user_id();
		$report  = self::get_last_report( $post_id );

		if ( ! empty( self::$layout_reverts[ $post_id ] ) ) {
			if ( ! is_array( $report ) ) {
				$report = array(
					'reverted'       => array(),
					'sanitized'      => false,
					'accepted_count' => 0,
					'conflict'       => false,
				);
			}
			$report['reverted'] = array_merge( isset( $report['reverted'] ) && is_array( $report['reverted'] ) ? $report['reverted'] : array(), self::$layout_reverts[ $post_id ] );
			self::$last_reports[ $post_id ] = $report;
		}

		if ( $report && $user_id > 0 ) {
			set_transient( 'editgate_last_save_' . $post_id . '_' . $user_id, $report, 120 );
		}
	}

	/**
	 * Pure-PHP document reconciliation engine (fully unit-testable without WordPress DB).
	 *
	 * @param array $old_tree Existing saved Elementor element tree.
	 * @param array $new_tree Incoming Elementor element tree from client.
	 * @param array $policy   Effective policy from Policy_Resolver::resolve().
	 * @param array $context  Optional context: post_id, user_id, client_base_revision.
	 * @return array{elements: array, reverted: array, sanitized: bool, accepted_count: int, conflict: bool}
	 */
	public static function reconcile( array $old_tree, array $new_tree, array $policy, array $context = array() ) {
		$reverted       = array();
		$sanitized      = false;
		$accepted_count = 0;

		if ( empty( $policy['restricted'] ) ) {
			return array(
				'elements'       => $new_tree,
				'reverted'       => array(),
				'sanitized'      => false,
				'accepted_count' => 1,
				'conflict'       => false,
			);
		}

		$page_policy        = isset( $policy['page_policy'] ) && is_array( $policy['page_policy'] ) ? $policy['page_policy'] : array();
		$page_policy_active = ! empty( $policy['page_policy_active'] ) && ! empty( $page_policy['enabled'] );
		$default_locked     = $page_policy_active && ! empty( $page_policy['default_locked'] );

		// Concurrency check: reject stale client saves if an agency updated the page policy since client opened editor.
		$client_rev = isset( $context['client_base_revision'] ) ? (int) $context['client_base_revision'] : 0;
		$server_rev = isset( $page_policy['base_revision'] ) ? (int) $page_policy['base_revision'] : 0;
		if ( $client_rev > 0 && $server_rev > 0 && $client_rev < $server_rev ) {
			return array(
				'elements'       => $old_tree,
				'reverted'       => array(
					array(
						'element_id' => 'document',
						'field'      => 'base_revision',
						'reason'     => 'stale_revision_conflict',
					),
				),
				'sanitized'      => false,
				'accepted_count' => 0,
				'conflict'       => true,
			);
		}

		$old_index = array();
		self::index_tree( $old_tree, $old_index, 'root' );

		$new_index = array();
		self::index_tree( $new_tree, $new_index, 'root' );

		// Mode A: Page is Default-Locked (Blueprint handoff model: start from saved tree, apply only permitted exceptions).
		if ( $default_locked ) {
			$reconciled = self::reconcile_default_locked_tree(
				$old_tree,
				$new_index,
				$policy,
				$page_policy_active ? $page_policy : array(),
				$reverted,
				$sanitized,
				$accepted_count
			);

			return array(
				'elements'       => $reconciled,
				'reverted'       => $reverted,
				'sanitized'      => $sanitized,
				'accepted_count' => $accepted_count,
				'conflict'       => false,
			);
		}

		// Mode B: Open page with role guardrails (hidden tabs, Site Settings, page layout).
		$reconciled = self::reconcile_open_tree(
			$old_tree,
			$new_tree,
			$old_index,
			$policy,
			'root',
			$reverted,
			$sanitized,
			$accepted_count
		);


		return array(
			'elements'       => $reconciled,
			'reverted'       => $reverted,
			'sanitized'      => $sanitized,
			'accepted_count' => $accepted_count,
			'conflict'       => false,
		);
	}

	/**
	 * Reconciles a Default-Locked Page (only the content fields the admin marked editable may change).
	 *
	 * @param array $old_nodes      Saved nodes at this level.
	 * @param array $new_index      Incoming nodes indexed by ID.
	 * @param array $policy         Effective policy.
	 * @param array $page_policy    Page handoff policy.
	 * @param array $reverted       Collected reverted violations (by ref).
	 * @param bool  $sanitized      Whether paste sanitization ran (by ref).
	 * @param int   $accepted_count Count of accepted changes (by ref).
	 * @return array
	 */
	private static function reconcile_default_locked_tree(
		array $old_nodes,
		array $new_index,
		array $policy,
		array $page_policy,
		array &$reverted,
		&$sanitized,
		&$accepted_count
	) {
		$editable_fields  = isset( $page_policy['editable_fields'] ) && is_array( $page_policy['editable_fields'] ) ? $page_policy['editable_fields'] : array();

		$result = array();

		foreach ( $old_nodes as $old_node ) {
			if ( ! is_array( $old_node ) || empty( $old_node['id'] ) ) {
				$result[] = $old_node;
				continue;
			}

			$id           = (string) $old_node['id'];
			$incoming     = isset( $new_index[ $id ]['node'] ) ? $new_index[ $id ]['node'] : null;
			$updated_node = $old_node;

			if ( null === $incoming ) {
				// Client tried to delete a protected element.
				$reverted[] = array(
					'element_id' => $id,
					'field'      => 'structure',
					'reason'     => 'protected_element_delete_blocked',
				);
				$result[]   = $updated_node;
				continue;
			}

			$old_settings = isset( $old_node['settings'] ) && is_array( $old_node['settings'] ) ? $old_node['settings'] : array();
			$new_settings = isset( $incoming['settings'] ) && is_array( $incoming['settings'] ) ? $incoming['settings'] : array();


			// 3. Apply explicit editable field exceptions only (field exception never grants move/delete of parent).
			$allowed_fields = isset( $editable_fields[ $id ]['fields'] ) && is_array( $editable_fields[ $id ]['fields'] )
				? $editable_fields[ $id ]['fields']
				: array();

			$merged_settings = $old_settings;

			foreach ( $new_settings as $key => $val ) {
				if ( 0 === strpos( (string) $key, '_eg_' ) ) {
					continue;
				}
				$old_val = array_key_exists( $key, $old_settings ) ? $old_settings[ $key ] : null;
				if ( $old_val === $val ) {
					continue;
				}

				if ( in_array( $key, $allowed_fields, true ) ) {
					$merged_settings[ $key ] = $val;
					++$accepted_count;
				} else {
					$reverted[] = array(
						'element_id' => $id,
						'field'      => $key,
						'reason'     => 'field_not_in_allowlist',
					);
				}
			}


			$updated_node['settings'] = $merged_settings;

			// Atomic local styles and interactions are layout, never client content: keep the saved ones.
			foreach ( self::ATOMIC_NODE_KEYS as $part ) {
				if ( ! self::same_part( $old_node, $incoming, $part ) ) {
					$reverted[] = array(
						'element_id' => $id,
						'field'      => $part,
						'reason'     => 'field_not_in_allowlist',
					);
				}
			}

			// Recurse into saved children (locked tree structure cannot add/reorder/delete children).
			if ( ! empty( $old_node['elements'] ) && is_array( $old_node['elements'] ) ) {
				$updated_node['elements'] = self::reconcile_default_locked_tree(
					$old_node['elements'],
					$new_index,
					$policy,
					$page_policy,
					$reverted,
					$sanitized,
					$accepted_count
				);
			}

			$result[] = $updated_node;
		}

		return $result;
	}

	/**
	 * Reconciles an open page against the role guardrails.
	 *
	 * @param array  $old_siblings   Saved sibling nodes at this level.
	 * @param array  $new_siblings   Incoming sibling nodes at this level.
	 * @param array  $old_index      Full saved tree index.
	 * @param array  $policy         Effective policy.
	 * @param string $parent_id      Parent ID.
	 * @param array  $reverted       Violations list (by ref).
	 * @param bool   $sanitized      Sanitized flag (by ref).
	 * @param int    $accepted_count Accepted change count (by ref).
	 * @return array
	 */
	private static function reconcile_open_tree(
		array $old_siblings,
		array $new_siblings,
		array $old_index,
		array $policy,
		$parent_id,
		array &$reverted,
		&$sanitized,
		&$accepted_count
	) {

		// Index incoming siblings by ID for lookup.
		$incoming_by_id = array();
		foreach ( $new_siblings as $idx => $node ) {
			if ( is_array( $node ) && ! empty( $node['id'] ) ) {
				$incoming_by_id[ (string) $node['id'] ] = array(
					'node'  => $node,
					'index' => $idx,
				);
			}
		}


		$out = array();

		foreach ( $new_siblings as $new_node ) {
			if ( ! is_array( $new_node ) || empty( $new_node['id'] ) ) {
				$out[] = $new_node;
				continue;
			}

			$id       = (string) $new_node['id'];
			$old_info = isset( $old_index[ $id ] ) ? $old_index[ $id ] : null;
			$old_node = $old_info ? $old_info['node'] : null;

			$old_settings = $old_node && isset( $old_node['settings'] ) && is_array( $old_node['settings'] ) ? $old_node['settings'] : array();
			$new_settings = isset( $new_node['settings'] ) && is_array( $new_node['settings'] ) ? $new_node['settings'] : array();

			// Prevent non-admins from tampering with _eg_* lock metadata.
			$new_settings = self::restore_lock_meta( $old_settings, $new_settings, $id, $reverted );


			// Validate settings against the role's tab guardrails.
			$validated = self::validate_element_settings(
				$old_settings,
				$new_settings,
				$policy,
				$id,
				$reverted,
				$sanitized,
				$accepted_count
			);

			$new_node['settings'] = $validated;

			// Elementor V4 atomic elements: local styles, applied classes and interactions.
			$new_node = self::guard_atomic_node( $old_node, $new_node, $policy, $id, $reverted );

			// Reconcile children.
			$old_children = $old_node && isset( $old_node['elements'] ) && is_array( $old_node['elements'] ) ? $old_node['elements'] : array();
			$new_children = isset( $new_node['elements'] ) && is_array( $new_node['elements'] ) ? $new_node['elements'] : array();

				$new_node['elements'] = self::reconcile_open_tree(
					$old_children,
					$new_children,
					$old_index,
					$policy,
					$id,
					$reverted,
					$sanitized,
					$accepted_count
				);

			$out[] = $new_node;
		}


		return $out;
	}

	/**
	 * Validates an element's settings against the role's tab guardrails.
	 *
	 * @param array  $old_settings   Previous settings.
	 * @param array  $new_settings   Incoming settings.
	 * @param array  $policy         Effective policy.
	 * @param string $element_id     Element ID.
	 * @param array  $reverted       Violations list (by ref).
	 * @param bool   $sanitized      Sanitized flag (by ref).
	 * @param int    $accepted_count Accepted changes counter (by ref).
	 * @return array
	 */
	private static function validate_element_settings(
		array $old_settings,
		array $new_settings,
		array $policy,
		$element_id,
		array &$reverted,
		&$sanitized,
		&$accepted_count
	) {
		$hide_advanced = ! empty( $policy['hide_advanced_tab'] );
		$hide_style    = ! empty( $policy['hide_style_tab'] );

		foreach ( $new_settings as $key => $val ) {
			if ( 0 === strpos( (string) $key, '_eg_' ) || '__globals__' === $key ) {
				continue;
			}

			$had_old = array_key_exists( $key, $old_settings );
			if ( $had_old && $old_settings[ $key ] === $val ) {
				continue;
			}

			$blocked_reason = self::blocked_reason( (string) $key, $hide_advanced, $hide_style );

			if ( '' !== $blocked_reason ) {
				if ( $had_old ) {
					$new_settings[ $key ] = $old_settings[ $key ];
				} else {
					unset( $new_settings[ $key ] );
				}
				$reverted[] = array(
					'element_id' => $element_id,
					'field'      => $key,
					'reason'     => $blocked_reason,
				);
				continue;
			}


			++$accepted_count;
		}

		// Keys the client removed (control reset to default) are also changes to blocked controls.
		foreach ( $old_settings as $key => $old_val ) {
			$key = (string) $key;
			if ( array_key_exists( $key, $new_settings ) || 0 === strpos( $key, '_eg_' ) || '__globals__' === $key ) {
				continue;
			}
			$blocked_reason = self::blocked_reason( $key, $hide_advanced, $hide_style );
			if ( '' !== $blocked_reason ) {
				$new_settings[ $key ] = $old_val;
				$reverted[]           = array(
					'element_id' => $element_id,
					'field'      => $key,
					'reason'     => $blocked_reason,
				);
			}
		}

		// Global color / font bindings (__globals__) follow the same tab locks as the values they style.
		$new_settings = self::guard_globals( $old_settings, $new_settings, $hide_advanced, $hide_style, $element_id, $reverted );


		return $new_settings;
	}

	/**
	 * Returns why a setting key is locked for this policy, or '' when it may change.
	 *
	 * @param string   $key             Setting key.
	 * @param bool     $hide_advanced   Advanced tab locked.
	 * @param bool     $hide_style      Style tab locked.
	 * @return string
	 */
	private static function blocked_reason( $key, $hide_advanced, $hide_style ) {
		if ( $hide_advanced && self::matches_prefix_list( $key, self::ADVANCED_TAB_PREFIXES ) ) {
			return 'advanced_tab_locked';
		}
		if ( $hide_style && self::is_style_key( $key ) ) {
			return 'style_tab_locked';
		}
		return '';
	}

	/**
	 * Applies tab locks to the `__globals__` map (global color and typography bindings).
	 *
	 * @param array    $old_settings    Saved settings.
	 * @param array    $new_settings    Incoming settings.
	 * @param bool     $hide_advanced   Advanced tab locked.
	 * @param bool     $hide_style      Style tab locked.
	 * @param string   $element_id      Element ID.
	 * @param array    $reverted        Violations list (by ref).
	 * @return array
	 */
	private static function guard_globals( array $old_settings, array $new_settings, $hide_advanced, $hide_style, $element_id, array &$reverted ) {
		$old_g = isset( $old_settings['__globals__'] ) && is_array( $old_settings['__globals__'] ) ? $old_settings['__globals__'] : array();
		$new_g = isset( $new_settings['__globals__'] ) && is_array( $new_settings['__globals__'] ) ? $new_settings['__globals__'] : array();
		if ( $old_g === $new_g ) {
			return $new_settings;
		}

		$changed = false;
		foreach ( array_unique( array_merge( array_keys( $old_g ), array_keys( $new_g ) ) ) as $gkey ) {
			$gkey   = (string) $gkey;
			$o      = array_key_exists( $gkey, $old_g ) ? $old_g[ $gkey ] : null;
			$n      = array_key_exists( $gkey, $new_g ) ? $new_g[ $gkey ] : null;
			if ( $o === $n ) {
				continue;
			}
			$reason = self::blocked_reason( $gkey, $hide_advanced, $hide_style );
			if ( '' === $reason ) {
				continue;
			}
			if ( null === $o ) {
				unset( $new_g[ $gkey ] );
			} else {
				$new_g[ $gkey ] = $o;
			}
			$changed    = true;
			$reverted[] = array(
				'element_id' => $element_id,
				'field'      => '__globals__.' . $gkey,
				'reason'     => $reason,
			);
		}

		if ( $changed ) {
			if ( empty( $new_g ) && ! isset( $old_settings['__globals__'] ) ) {
				unset( $new_settings['__globals__'] );
			} else {
				$new_settings['__globals__'] = $new_g;
			}
		}
		return $new_settings;
	}





	/**
	 * Is a node-level part (e.g. atomic `styles`) unchanged? Missing and empty count as the same.
	 *
	 * @param array|null $old_node Saved node.
	 * @param array|null $new_node Incoming node.
	 * @param string     $part     Node key.
	 * @return bool
	 */
	private static function same_part( $old_node, $new_node, $part ) {
		$o = is_array( $old_node ) && isset( $old_node[ $part ] ) ? $old_node[ $part ] : array();
		$n = is_array( $new_node ) && isset( $new_node[ $part ] ) ? $new_node[ $part ] : array();
		if ( empty( $o ) && empty( $n ) ) {
			return true;
		}
		return $o == $n; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- JSON object key order may differ.
	}

	/**
	 * Puts a node-level part back to its saved value (or removes it when it was not saved).
	 *
	 * @param array      $new_node Incoming node (by ref).
	 * @param array|null $old_node Saved node.
	 * @param string     $part     Node key.
	 * @return void
	 */
	private static function restore_part( array &$new_node, $old_node, $part ) {
		if ( is_array( $old_node ) && array_key_exists( $part, $old_node ) ) {
			$new_node[ $part ] = $old_node[ $part ];
		} else {
			$new_node[ $part ] = array();
		}
	}

	/**
	 * Guards an Elementor V4 atomic element: its local `styles` and applied `classes` follow the
	 * Style tab lock, its `interactions` follow the Advanced tab lock. Classic elements have none
	 * of these and pass through unchanged.
	 *
	 * @param array|null $old_node   Saved node (null for a new element).
	 * @param array      $new_node   Incoming node.
	 * @param array      $policy     Effective policy.
	 * @param string     $element_id Element ID.
	 * @param array      $reverted   Violations list (by ref).
	 * @return array
	 */
	private static function guard_atomic_node( $old_node, array $new_node, array $policy, $element_id, array &$reverted ) {
		$hide_style  = ! empty( $policy['hide_style_tab'] );
		$hide_motion = ! empty( $policy['hide_advanced_tab'] );

		if ( ! self::same_part( $old_node, $new_node, 'styles' ) ) {
			if ( $hide_style ) {
				self::restore_part( $new_node, $old_node, 'styles' );
				$reverted[] = array(
					'element_id' => $element_id,
					'field'      => 'styles',
					'reason'     => 'style_tab_locked',
				);
			}
		}

		// Applied classes (local + global) are picked on the Style tab.
		if ( $hide_style && isset( $new_node['settings'] ) && is_array( $new_node['settings'] ) ) {
			$old_settings = is_array( $old_node ) && isset( $old_node['settings'] ) && is_array( $old_node['settings'] ) ? $old_node['settings'] : array();
			$o            = array_key_exists( 'classes', $old_settings ) ? $old_settings['classes'] : null;
			$n            = array_key_exists( 'classes', $new_node['settings'] ) ? $new_node['settings']['classes'] : null;
			if ( $o != $n ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
				if ( null === $o ) {
					unset( $new_node['settings']['classes'] );
				} else {
					$new_node['settings']['classes'] = $o;
				}
				$reverted[] = array(
					'element_id' => $element_id,
					'field'      => 'classes',
					'reason'     => 'style_tab_locked',
				);
			}
		}

		if ( $hide_motion && ! self::same_part( $old_node, $new_node, 'interactions' ) ) {
			self::restore_part( $new_node, $old_node, 'interactions' );
			$reverted[] = array(
				'element_id' => $element_id,
				'field'      => 'interactions',
				'reason'     => 'advanced_tab_locked',
			);
		}

		return $new_node;
	}


	/**
	 * Restores any `_eg_*` lock metadata if a restricted user attempted to alter or remove it.
	 *
	 * @param array  $old_settings Saved settings.
	 * @param array  $new_settings Incoming settings.
	 * @param string $element_id   Element ID.
	 * @param array  $reverted     Violations list (by ref).
	 * @return array
	 */
	private static function restore_lock_meta( array $old_settings, array $new_settings, $element_id, array &$reverted ) {
		foreach ( $new_settings as $k => $v ) {
			if ( 0 === strpos( (string) $k, '_eg_' ) ) {
				if ( ! array_key_exists( $k, $old_settings ) || $old_settings[ $k ] !== $v ) {
					unset( $new_settings[ $k ] );
					$reverted[] = array(
						'element_id' => $element_id,
						'field'      => $k,
						'reason'     => 'lock_metadata_tampering_blocked',
					);
				}
			}
		}
		foreach ( $old_settings as $k => $v ) {
			if ( 0 === strpos( (string) $k, '_eg_' ) ) {
				if ( ! array_key_exists( $k, $new_settings ) || $new_settings[ $k ] !== $v ) {
					$new_settings[ $k ] = $v;
				}
			}
		}
		return $new_settings;
	}

	/**
	 * Indexes an Elementor tree by element ID.
	 *
	 * @param array  $nodes     Nodes array.
	 * @param array  $index     Output map (by ref).
	 * @param string $parent_id Parent ID.
	 * @return void
	 */
	private static function index_tree( array $nodes, array &$index, $parent_id ) {
		foreach ( $nodes as $pos => $node ) {
			if ( ! is_array( $node ) || empty( $node['id'] ) ) {
				continue;
			}
			$id           = (string) $node['id'];
			$index[ $id ] = array(
				'node'      => $node,
				'parent_id' => $parent_id,
				'position'  => $pos,
			);
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				self::index_tree( $node['elements'], $index, $id );
			}
		}
	}

	/**
	 * Checks whether a key matches any exact name or prefix in a list.
	 *
	 * @param string   $key      Setting key.
	 * @param string[] $prefixes Prefix/name list.
	 * @return bool
	 */
	private static function matches_prefix_list( $key, array $prefixes ) {
		foreach ( $prefixes as $prefix ) {
			if ( $key === $prefix || 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks whether a setting key belongs to Style controls.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	private static function is_style_key( $key ) {
		foreach ( self::STYLE_TAB_PATTERNS as $pattern ) {
			if ( false !== strpos( $key, $pattern ) ) {
				return true;
			}
		}
		return false;
	}
}
