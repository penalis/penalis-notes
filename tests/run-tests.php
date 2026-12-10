<?php
/**
 * Plain-PHP unit tests for Penalis Notes core domain, sanitization, and policy rules.
 *
 * Run via: `php tests/run-tests.php`
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/../' );

// Minimal WordPress function stubs for standalone execution.
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		$key = strtolower( $key );
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		$filtered = strip_tags( $str );
		$filtered = preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
		return trim( (string) $filtered );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( string $str ): string {
		$filtered = strip_tags( $str );
		return trim( $filtered );
	}
}

if ( ! function_exists( 'rest_sanitize_boolean' ) ) {
	function rest_sanitize_boolean( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			$lower = strtolower( trim( $value ) );
			return in_array( $lower, array( '1', 'true', 'yes', 'on' ), true );
		}
		return ! empty( $value );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return 'http://localhost:2121/wp-admin/' . ltrim( $path, '/' );
	}
}

$GLOBALS['pn_test_options'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, $default = false ) {
		return $GLOBALS['pn_test_options'][ $option ] ?? $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, $value ): bool {
		$GLOBALS['pn_test_options'][ $option ] = $value;
		return true;
	}
}

class WP_User {
	public int $ID;
	/** @var array<string, bool> */
	public array $caps;
	public function __construct( int $id, array $caps = array() ) {
		$this->ID   = $id;
		$this->caps = $caps;
	}
	public function has_cap( string $cap ): bool {
		return ! empty( $this->caps[ $cap ] );
	}
}

$GLOBALS['pn_test_users'] = array(
	1 => new WP_User( 1, array( 'edit_others_posts' => true, 'manage_options' => true ) ), // Admin
	2 => new WP_User( 2, array( 'edit_others_posts' => true ) ),                             // Editor (Senator)
	3 => new WP_User( 3, array( 'edit_posts' => true ) ),                                    // Author (non-Senator)
);
$GLOBALS['pn_test_current_user_id'] = 1;

if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( string $field, $value ) {
		if ( 'id' === $field ) {
			return $GLOBALS['pn_test_users'][ (int) $value ] ?? false;
		}
		return false;
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return (int) $GLOBALS['pn_test_current_user_id'];
	}
}
if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in(): bool {
		return $GLOBALS['pn_test_current_user_id'] > 0;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( string $cap ): bool {
		$u = get_user_by( 'id', get_current_user_id() );
		return $u instanceof WP_User && $u->has_cap( $cap );
	}
}

require_once __DIR__ . '/../includes/class-penalis-notes-settings.php';
require_once __DIR__ . '/../includes/class-penalis-notes-permissions.php';
require_once __DIR__ . '/../includes/class-penalis-notes-repository.php';

$passed = 0;
$failed = 0;

function assert_true( bool $condition, string $message ): void {
	global $passed, $failed;
	if ( $condition ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

function assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		assert_true(
			false,
			sprintf( '%s (expected %s, got %s)', $message, var_export( $expected, true ), var_export( $actual, true ) )
		);
		return;
	}
	assert_true( true, $message );
}

// 1. Admin path normalization & open-redirect protection
assert_same( '/wp-admin/index.php', Penalis_Notes_Repository::normalize_admin_path( '/wp-admin/' ), 'Normalizes /wp-admin/ to index.php' );
assert_same( '/wp-admin/index.php', Penalis_Notes_Repository::normalize_admin_path( '' ), 'Empty path falls back to index.php' );
assert_same( '/wp-admin/edit.php?post_status=pending&post_type=post', Penalis_Notes_Repository::normalize_admin_path( '/wp-admin/edit.php?post_status=pending&post_type=post' ), 'Preserves admin query string' );
assert_same( '/wp-admin/admin.php?page=penalis-platform', Penalis_Notes_Repository::normalize_admin_path( 'http://localhost:2121/wp-admin/admin.php?page=penalis-platform' ), 'Extracts relative admin path from same-host URL' );
assert_same( '/wp-admin/index.php', Penalis_Notes_Repository::normalize_admin_path( 'https://evil.example/wp-admin/index.php' ), 'Rejects external host URL' );
assert_same( '/wp-admin/index.php', Penalis_Notes_Repository::normalize_admin_path( '//evil.example/wp-admin/index.php' ), 'Rejects protocol-relative URL' );
assert_same( '/wp-admin/index.php', Penalis_Notes_Repository::normalize_admin_path( 'http://user@localhost:2121/wp-admin/index.php' ), 'Rejects URL with @ credential' );
assert_same( '/wp-admin/index.php', Penalis_Notes_Repository::normalize_admin_path( '\\wp-admin\\index.php' ), 'Rejects backslashes' );
assert_same( 'http://localhost:2121/wp-admin/tools.php?page=penalis-notes', Penalis_Notes_Repository::build_admin_url( '/wp-admin/tools.php?page=penalis-notes' ), 'Builds safe full admin URL' );

// 2. Content & note type sanitization
assert_same( "Halo tim\nCek artikel ini", Penalis_Notes_Repository::sanitize_content( "  <b>Halo</b> tim\nCek artikel ini  " ), 'Strips HTML tags while preserving newlines' );
assert_same( 'important', Penalis_Notes_Repository::sanitize_note_type( 'important' ), 'Accepts valid note type' );
assert_same( 'note', Penalis_Notes_Repository::sanitize_note_type( 'unknown_type' ), 'Falls back invalid note type to note' );

// 3. Settings sanitization
$clean_settings = Penalis_Notes_Settings::sanitize(
	array(
		'control_mode'             => 'fab',
		'notes_visible_default'    => '0',
		'important_always_visible' => '1',
		'default_privacy'          => 'private',
		'delete_on_uninstall'      => 'true',
	)
);
assert_same( 'fab', $clean_settings['control_mode'], 'Saves valid control_mode' );
assert_same( false, $clean_settings['notes_visible_default'], 'Coerces boolean false' );
assert_same( true, $clean_settings['important_always_visible'], 'Coerces boolean true' );
assert_same( 'private', $clean_settings['default_privacy'], 'Saves valid default_privacy' );
assert_same( true, $clean_settings['delete_on_uninstall'], 'Coerces delete_on_uninstall' );

$invalid_settings = Penalis_Notes_Settings::sanitize(
	array(
		'control_mode'    => 'invalid_mode',
		'default_privacy' => 'invalid_privacy',
	)
);
assert_same( 'both', $invalid_settings['control_mode'], 'Invalid control_mode falls back to both' );
assert_same( 'public', $invalid_settings['default_privacy'], 'Invalid default_privacy falls back to public' );
assert_same( 4, count( Penalis_Notes_Settings::get_note_types() ), 'Four Indonesian note types registered' );

// 4. Permissions & team collaboration policy
$public_note  = array( 'id' => 10, 'user_id' => 1, 'is_private' => false );
$private_note = array( 'id' => 11, 'user_id' => 1, 'is_private' => true );

assert_true( Penalis_Notes_Permissions::can_use_notes( 1 ), 'Admin can use notes' );
assert_true( Penalis_Notes_Permissions::can_use_notes( 2 ), 'Editor (Senator) can use notes' );
assert_true( ! Penalis_Notes_Permissions::can_use_notes( 3 ), 'Author (non-Senator) cannot use notes' );

assert_true( Penalis_Notes_Permissions::can_view_note( $public_note, 2 ), 'Senator 2 can view public team note' );
assert_true( Penalis_Notes_Permissions::can_modify_note( $public_note, 2 ), 'Senator 2 can edit/move/delete public team note' );
assert_true( Penalis_Notes_Permissions::can_view_note( $private_note, 1 ), 'Owner Senator 1 can view own private note' );
assert_true( Penalis_Notes_Permissions::can_modify_note( $private_note, 1 ), 'Owner Senator 1 can modify own private note' );
assert_true( ! Penalis_Notes_Permissions::can_view_note( $private_note, 2 ), 'Senator 2 cannot view Senator 1 private note' );
assert_true( ! Penalis_Notes_Permissions::can_modify_note( $private_note, 2 ), 'Senator 2 cannot modify Senator 1 private note' );
assert_true( ! Penalis_Notes_Permissions::can_view_note( $public_note, 3 ), 'Non-Senator cannot view any note' );

fwrite( STDOUT, sprintf( "Penalis Notes tests: %d passed, %d failed\n", $passed, $failed ) );
exit( $failed > 0 ? 1 : 0 );
