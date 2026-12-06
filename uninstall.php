<?php
/**
 * Uninstall handler for EditGate.
 *
 * @package EditGate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-installer.php';

EditGate\Installer::uninstall();
