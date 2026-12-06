<?php
/**
 * Plugin Name:       EditGate – Client Guardrails for Elementor
 * Plugin URI:        https://persjay.com/plugins/editgate/
 * Description:       Client-safe guardrails for Elementor: hide risky editor tabs, lock finished pages and undo unauthorized layout changes on save.
 * Version:           1.0.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * Author:            Jaypee Peros
 * Author URI:        https://persjay.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       editgate
 * Elementor tested up to: 4.4
 * Elementor Pro tested up to: 4.4
 *
 * @package EditGate
 */

defined( 'ABSPATH' ) || exit;

// During activation WordPress can load both editions in the same request.
if ( defined( 'EDITGATE_FILE' ) ) {
	register_activation_hook(
		__FILE__,
		static function () {
			wp_die( esc_html__( 'Deactivate the other edition of EditGate before activating this one.', 'editgate' ) );
		}
	);
	return;
}

define( 'EDITGATE_VERSION', '1.0.3' );
define( 'EDITGATE_DB_VERSION', '1' );
define( 'EDITGATE_FILE', __FILE__ );
define( 'EDITGATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'EDITGATE_URL', plugin_dir_url( __FILE__ ) );

require_once EDITGATE_DIR . 'includes/class-autoloader.php';
EditGate\Autoloader::register();

register_activation_hook( EDITGATE_FILE, array( 'EditGate\\Installer', 'activate' ) );
register_deactivation_hook( EDITGATE_FILE, array( 'EditGate\\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		EditGate\Plugin::instance()->boot();
	},
	20
);
