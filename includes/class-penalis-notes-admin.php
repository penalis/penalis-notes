<?php
/**
 * Admin management & settings pages for Penalis Notes.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin management & settings pages for Penalis Notes.
 */
class Penalis_Notes_Admin {

	public const PAGE_SLUG          = 'penalis-notes';
	public const SETTINGS_PAGE_SLUG = 'penalis-notes-settings';

	/**
	 * Register WordPress hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_pages' ) );
		add_filter( 'plugin_action_links_' . PENALIS_NOTES_BASENAME, array( $this, 'add_action_links' ) );
	}

	/**
	 * Register submenu pages under Tools and Settings.
	 */
	public function register_pages(): void {
		add_submenu_page(
			'tools.php',
			'Penalis Notes',
			'Penalis Notes',
			'edit_others_posts',
			self::PAGE_SLUG,
			array( $this, 'render_all_notes_page' )
		);

		add_submenu_page(
			'options-general.php',
			'Penalis Notes Settings',
			'Penalis Notes',
			'manage_options',
			self::SETTINGS_PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Add quick links on the Plugins list table.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public function add_action_links( array $links ): array {
		$custom = array(
			'<a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ) . '">All Notes</a>',
		);

		if ( Penalis_Notes_Permissions::can_manage_settings() ) {
			$custom[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SETTINGS_PAGE_SLUG ) ) . '">Settings</a>';
		}

		return array_merge( $custom, $links );
	}

	/**
	 * Render the "All Notes" screen (or Settings tab when `?tab=settings`).
	 */
	public function render_all_notes_page(): void {
		if ( ! Penalis_Notes_Permissions::can_use_notes() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'penalis-notes' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation tab.
		$requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'notes';
		$active_tab    = ( 'settings' === $requested_tab && Penalis_Notes_Permissions::can_manage_settings() ) ? 'settings' : 'notes';

		$this->render_shell( $active_tab );
	}

	/**
	 * Render the "Settings" screen accessed from Settings -> Penalis Notes.
	 */
	public function render_settings_page(): void {
		if ( ! Penalis_Notes_Permissions::can_manage_settings() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'penalis-notes' ) );
		}

		$this->render_shell( 'settings' );
	}

	/**
	 * Render shared tabbed admin page header and mount container for JS.
	 *
	 * @param string $active_tab Active tab slug (`notes` or `settings`).
	 */
	private function render_shell( string $active_tab ): void {
		$notes_url    = admin_url( 'tools.php?page=' . self::PAGE_SLUG );
		$settings_url = admin_url( 'options-general.php?page=' . self::SETTINGS_PAGE_SLUG );
		?>
		<div class="wrap pn-admin-wrap">
			<div class="pn-admin-header">
				<div>
					<h1 class="pn-admin-title">Penalis Notes</h1>
					<p class="pn-admin-subtitle">Internal collaboration sticky notes for the Penalis team across <code>wp-admin</code> pages.</p>
				</div>
				<span class="pn-admin-version">v<?php echo esc_html( PENALIS_NOTES_VERSION ); ?></span>
			</div>

			<nav class="nav-tab-wrapper pn-nav-tabs" aria-label="Penalis Notes Navigation">
				<a href="<?php echo esc_url( $notes_url ); ?>" class="nav-tab <?php echo 'notes' === $active_tab ? 'nav-tab-active' : ''; ?>">
					All Notes
				</a>
				<?php if ( Penalis_Notes_Permissions::can_manage_settings() ) : ?>
					<a href="<?php echo esc_url( $settings_url ); ?>" class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>">
						Settings
					</a>
				<?php endif; ?>
			</nav>

			<div id="penalis-notes-admin-app" data-tab="<?php echo esc_attr( $active_tab ); ?>">
				<div class="pn-admin-loading">Loading notes...</div>
			</div>
		</div>
		<?php
	}
}
