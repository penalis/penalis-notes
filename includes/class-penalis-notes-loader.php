<?php
/**
 * Admin asset loader and WP Admin Bar controls for Penalis Notes.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin asset loader and WP Admin Bar controls for Penalis Notes.
 */
class Penalis_Notes_Loader {

	/**
	 * Register WordPress hooks.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 100 );
	}

	/**
	 * Enqueue sticky notes and management page assets inside wp-admin.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( ! Penalis_Notes_Permissions::can_use_notes() || self::is_block_editor_screen( $hook ) ) {
			return;
		}

		$settings = Penalis_Notes_Settings::get_all();
		$visible  = self::is_user_notes_visible( get_current_user_id(), $settings );

		wp_enqueue_style(
			'penalis-notes-css',
			PENALIS_NOTES_URL . 'assets/css/notes.css',
			array( 'dashicons' ),
			PENALIS_NOTES_VERSION
		);

		wp_enqueue_script(
			'penalis-notes-js',
			PENALIS_NOTES_URL . 'assets/js/notes.js',
			array(),
			PENALIS_NOTES_VERSION,
			true
		);

		wp_localize_script(
			'penalis-notes-js',
			'penalisNotesData',
			array(
				'restUrl'         => esc_url_raw( rest_url( Penalis_Notes_REST::REST_NS ) ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'currentPage'     => self::get_current_admin_path(),
				'currentUserId'   => get_current_user_id(),
				'currentUserName' => wp_get_current_user()->display_name,
				'visible'         => $visible,
				'settings'        => array(
					'controlMode'            => $settings['control_mode'],
					'importantAlwaysVisible' => (bool) $settings['important_always_visible'],
					'defaultPrivacy'         => $settings['default_privacy'],
				),
				'allNotesUrl'     => esc_url_raw( admin_url( 'tools.php?page=' . Penalis_Notes_Admin::PAGE_SLUG ) ),
				'noteTypes'       => Penalis_Notes_Settings::get_note_types(),
			)
		);

		if ( self::is_management_screen( $hook ) ) {
			wp_enqueue_style(
				'penalis-notes-admin-page-css',
				PENALIS_NOTES_URL . 'assets/css/admin-page.css',
				array(),
				PENALIS_NOTES_VERSION
			);

			wp_enqueue_script(
				'penalis-notes-admin-page-js',
				PENALIS_NOTES_URL . 'assets/js/admin-page.js',
				array(),
				PENALIS_NOTES_VERSION,
				true
			);

			wp_localize_script(
				'penalis-notes-admin-page-js',
				'penalisNotesAdminData',
				array(
					'restUrl'   => esc_url_raw( rest_url( Penalis_Notes_REST::REST_NS ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'isAdmin'   => Penalis_Notes_Permissions::can_manage_settings(),
					'noteTypes' => Penalis_Notes_Settings::get_note_types(),
					'settings'  => $settings,
				)
			);
		}
	}

	/**
	 * Add Penalis Notes controls to the WP Admin Bar when enabled.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_admin_bar_menu( $wp_admin_bar ): void {
		if ( ! is_admin() || ! Penalis_Notes_Permissions::can_use_notes() || self::is_block_editor_screen() ) {
			return;
		}

		$settings = Penalis_Notes_Settings::get_all();
		if ( 'fab' === $settings['control_mode'] ) {
			return;
		}

		$visible      = self::is_user_notes_visible( get_current_user_id(), $settings );
		$toggle_label = $visible ? 'Hide Notes' : 'Show Notes';

		$wp_admin_bar->add_node(
			array(
				'id'    => 'penalis-notes',
				'title' => '<span class="ab-icon dashicons dashicons-sticky" aria-hidden="true"></span>'
					. '<span class="ab-label">Notes</span>'
					. '<span id="pn-ab-count" class="pn-ab-count" hidden>0</span>',
				'href'  => '#',
				'meta'  => array(
					'aria-haspopup' => 'true',
				),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'penalis-notes-add',
				'parent' => 'penalis-notes',
				'title'  => '+ Add Note',
				'href'   => '#',
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'penalis-notes-toggle',
				'parent' => 'penalis-notes',
				'title'  => '<span id="pn-ab-toggle-label">' . esc_html( $toggle_label ) . '</span>',
				'href'   => '#',
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'penalis-notes-all',
				'parent' => 'penalis-notes',
				'title'  => 'All Notes',
				'href'   => admin_url( 'tools.php?page=' . Penalis_Notes_Admin::PAGE_SLUG ),
			)
		);
	}

	/**
	 * Determine whether the current screen is the Block Editor.
	 *
	 * @param string $hook Optional admin page hook suffix.
	 */
	private static function is_block_editor_screen( string $hook = '' ): bool {
		if ( '' !== $hook && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return false;
		}

		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();
		return $screen instanceof WP_Screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
	}

	/**
	 * Determine whether the current admin page belongs to Penalis Notes management/settings.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	private static function is_management_screen( string $hook ): bool {
		return false !== strpos( $hook, Penalis_Notes_Admin::PAGE_SLUG );
	}

	/**
	 * Resolve user-level visibility preference, falling back to global default.
	 *
	 * @param int                  $user_id  User ID.
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	private static function is_user_notes_visible( int $user_id, array $settings ): bool {
		$meta = get_user_meta( $user_id, 'penalis_notes_visible', true );
		if ( '' === $meta ) {
			return ! empty( $settings['notes_visible_default'] );
		}
		return '1' === (string) $meta || true === $meta;
	}

	/**
	 * Normalize current REQUEST_URI into a relative `/wp-admin/...` path.
	 */
	private static function get_current_admin_path(): string {
		$raw = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return Penalis_Notes_Repository::normalize_admin_path( $raw );
	}
}
