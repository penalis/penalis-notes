<?php
/**
 * Plugin Name:       Penalis Notes
 * Plugin URI:        https://github.com/penalis/penalis-notes
 * Description:       Internal sticky notes collaboration plugin for the Penalis team (Administrators & Editors) across wp-admin.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Penalis
 * Author URI:        https://penalis.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       penalis-notes
 * Domain Path:       /languages
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			echo '<div class="notice notice-error"><p>'
				. esc_html__( 'Penalis Notes requires PHP 8.1 or higher. Please upgrade your PHP version.', 'penalis-notes' )
				. '</p></div>';
		}
	);
	return;
}

define( 'PENALIS_NOTES_VERSION', '1.0.0' );
define( 'PENALIS_NOTES_FILE', __FILE__ );
define( 'PENALIS_NOTES_DIR', plugin_dir_path( __FILE__ ) );
define( 'PENALIS_NOTES_URL', plugin_dir_url( __FILE__ ) );
define( 'PENALIS_NOTES_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Penalis_Notes_';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$slug = strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) );
		$file = PENALIS_NOTES_DIR . 'includes/class-penalis-notes-' . $slug . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook(
	PENALIS_NOTES_FILE,
	array( Penalis_Notes_Activator::class, 'activate' )
);

add_action(
	'admin_init',
	array( Penalis_Notes_Activator::class, 'maybe_upgrade' )
);

add_action(
	'rest_api_init',
	static function (): void {
		( new Penalis_Notes_REST() )->register_routes();
	}
);

add_action(
	'delete_user',
	static function ( int $user_id ): void {
		$user = get_user_by( 'id', $user_id );
		if ( $user instanceof WP_User ) {
			Penalis_Notes_Repository::preserve_author_name( $user_id, $user->display_name );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new Penalis_Notes_Admin() )->register();
		( new Penalis_Notes_Loader() )->register();
		( new Penalis_Notes_Dashboard_Widget() )->register();
	}
);
