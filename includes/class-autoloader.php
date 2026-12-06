<?php
/**
 * PSR-4 style autoloader for EditGate classes.
 *
 * @package EditGate
 */

namespace EditGate;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	/**
	 * Registers the autoloader with SPL.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Loads an EditGate namespaced class.
	 *
	 * Examples:
	 * - EditGate\Core\Policy_Resolver   -> includes/Core/class-policy-resolver.php
	 *
	 * @param string $class Fully-qualified class name.
	 * @return void
	 */
	public static function autoload( $class ) {
		$prefix = 'EditGate\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$file     = 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';

		$folder = 'includes/';
		$subpath = empty( $parts ) ? '' : implode( '/', $parts ) . '/';
		$path    = EDITGATE_DIR . $folder . $subpath . $file;

		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
}
