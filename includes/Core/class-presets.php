<?php
/**
 * 1-click role guardrail presets for agencies.
 *
 * @package EditGate
 */

namespace EditGate\Core;

defined( 'ABSPATH' ) || exit;

final class Presets {

	/**
	 * Returns all built-in presets.
	 *
	 * @return array<string, array>
	 */
	public static function all() {
		return array(
			'strict_client'     => array(
				'label'       => __( 'Strict Client', 'editgate' ),
				'description' => __( 'Hides the Advanced & Style tabs and locks Site Settings and the page layout.', 'editgate' ),
				'rules'       => array(
					'enabled'                 => true,
					'preset'                  => 'strict_client',
					'hide_advanced_tab'       => true,
					'hide_style_tab'          => true,
					'hide_site_settings'      => true,
					'lock_page_layout'        => true,
					'hide_pro_upsells'        => true,
					'enforce_save_guard'      => true,
					'block_media_global_meta' => true,
				),
			),
			'copywriter'        => array(
				'label'       => __( 'Copywriter', 'editgate' ),
				'description' => __( 'Focused on safe copy & image updates. Hides the Advanced tab and locks Site Settings and the page layout.', 'editgate' ),
				'rules'       => array(
					'enabled'                 => true,
					'preset'                  => 'copywriter',
					'hide_advanced_tab'       => true,
					'hide_style_tab'          => false,
					'hide_site_settings'      => true,
					'lock_page_layout'        => true,
					'hide_pro_upsells'        => true,
					'enforce_save_guard'      => true,
					'block_media_global_meta' => true,
				),
			),
			'marketing_manager' => array(
				'label'       => __( 'Marketing Manager', 'editgate' ),
				'description' => __( 'Can adjust styles on the Style tab, while Advanced layout controls and Site Settings stay locked.', 'editgate' ),
				'rules'       => array(
					'enabled'                 => true,
					'preset'                  => 'marketing_manager',
					'hide_advanced_tab'       => true,
					'hide_style_tab'          => false,
					'hide_site_settings'      => true,
					'lock_page_layout'        => true,
					'hide_pro_upsells'        => true,
					'enforce_save_guard'      => true,
					'block_media_global_meta' => false,
				),
			),
			'junior_designer'   => array(
				'label'       => __( 'Junior Designer', 'editgate' ),
				'description' => __( 'Access to spacing and styling; Site Settings remain protected.', 'editgate' ),
				'rules'       => array(
					'enabled'                 => true,
					'preset'                  => 'junior_designer',
					'hide_advanced_tab'       => false,
					'hide_style_tab'          => false,
					'hide_site_settings'      => true,
					'lock_page_layout'        => false,
					'hide_pro_upsells'        => false,
					'enforce_save_guard'      => true,
					'block_media_global_meta' => false,
				),
			),
		);
	}

	/**
	 * Fetches a single preset's rules array.
	 *
	 * @param string $key Preset key.
	 * @return array|null
	 */
	public static function get_rules( $key ) {
		$all = self::all();
		return isset( $all[ $key ]['rules'] ) ? $all[ $key ]['rules'] : null;
	}
}
