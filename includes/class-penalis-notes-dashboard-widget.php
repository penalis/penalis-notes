<?php
/**
 * WordPress Dashboard widget — Penalis Notes active notes overview.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress Dashboard widget — Penalis Notes active notes overview.
 */
class Penalis_Notes_Dashboard_Widget {

	/**
	 * Register WP Dashboard hooks.
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Register the widget for Senator Penalis (Administrators & Editors).
	 */
	public function add_widget(): void {
		if ( ! Penalis_Notes_Permissions::can_use_notes() || ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'penalis_notes_active_widget',
			'Penalis Notes — Active Notes',
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue compact scoped CSS on `/wp-admin/index.php` only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_styles( string $hook ): void {
		if ( 'index.php' !== $hook || ! Penalis_Notes_Permissions::can_use_notes() || ! function_exists( 'wp_add_inline_style' ) ) {
			return;
		}

		wp_add_inline_style(
			'dashboard',
			'.pn-dw-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:14px;}' .
			'.pn-dw-kpi{display:flex;flex-direction:column;gap:2px;padding:10px;border:1px solid #dcdcde;border-radius:6px;background:#f6f7f7;text-decoration:none;color:#1d2327;}' .
			'.pn-dw-kpi:hover{border-color:#7c3aed;background:#faf5ff;color:#1d2327;}' .
			'.pn-dw-kpi--important{border-color:#fca5a5;background:#fef2f2;}' .
			'.pn-dw-kpi__label{font-size:11px;font-weight:600;color:#646970;text-transform:uppercase;letter-spacing:.02em;}' .
			'.pn-dw-kpi__val{font-size:19px;font-weight:700;line-height:1.2;color:#1d2327;}' .
			'.pn-dw-kpi--important .pn-dw-kpi__val{color:#b91c1c;}' .
			'.pn-dw-head{margin:0 0 8px;font-size:12px;font-weight:600;color:#1d2327;}' .
			'.pn-dw-list{margin:0;padding:0;list-style:none;border-top:1px solid #f0f0f1;}' .
			'.pn-dw-item{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #f0f0f1;font-size:12px;}' .
			'.pn-dw-item:last-child{border-bottom:0;}' .
			'.pn-dw-item__main{min-width:0;display:flex;flex-direction:column;gap:3px;flex:1;}' .
			'.pn-dw-item__text{color:#1d2327;line-height:1.4;word-break:break-word;}' .
			'.pn-dw-item__meta{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:11px;color:#646970;}' .
			'.pn-dw-dot{display:inline-block;width:8px;height:8px;border-radius:99px;flex-shrink:0;}' .
			'.pn-dw-dot--note{background:#eab308;}' .
			'.pn-dw-dot--important{background:#dc2626;}' .
			'.pn-dw-dot--info{background:#7c3aed;}' .
			'.pn-dw-dot--idea{background:#0f766e;}' .
			'.pn-dw-pill{font-size:10px;font-weight:600;padding:1px 6px;border-radius:99px;background:#f3f4f6;color:#374151;}' .
			'.pn-dw-link{flex-shrink:0;font-size:11.5px;font-weight:500;color:#7c3aed;text-decoration:none;white-space:nowrap;}' .
			'.pn-dw-link:hover{text-decoration:underline;color:#5b21b6;}' .
			'.pn-dw-empty{margin:4px 0 0;padding:10px 12px;border-radius:6px;background:#f6f7f7;border:1px solid #dcdcde;color:#50575e;font-size:12.5px;}' .
			'.pn-dw-foot{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px;padding-top:10px;border-top:1px solid #f0f0f1;font-size:12px;}' .
			'.pn-dw-foot a{text-decoration:none;font-weight:500;color:#7c3aed;}' .
			'.pn-dw-foot a:hover{text-decoration:underline;}'
		);
	}

	/**
	 * Render the dashboard widget body.
	 */
	public function render(): void {
		$user_id  = get_current_user_id();
		$summary  = Penalis_Notes_Repository::get_summary( $user_id );
		$recent   = Penalis_Notes_Repository::get_recent( $user_id, 5 );
		$types    = Penalis_Notes_Settings::get_note_types();
		$all_url  = admin_url( 'tools.php?page=' . Penalis_Notes_Admin::PAGE_SLUG );
		$imp_url  = add_query_arg( 'note_type', 'important', $all_url );
		$priv_url = add_query_arg( 'visibility', 'private', $all_url );
		$set_url  = admin_url( 'options-general.php?page=' . Penalis_Notes_Admin::SETTINGS_PAGE_SLUG );
		?>
		<div class="pn-dw-grid">
			<a class="pn-dw-kpi" href="<?php echo esc_url( $all_url ); ?>">
				<span class="pn-dw-kpi__label">Total Active</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( (string) $summary['total'] ); ?></span>
			</a>
			<a class="pn-dw-kpi pn-dw-kpi--important" href="<?php echo esc_url( $imp_url ); ?>">
				<span class="pn-dw-kpi__label">Important</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( (string) $summary['important'] ); ?></span>
			</a>
			<a class="pn-dw-kpi" href="<?php echo esc_url( $priv_url ); ?>">
				<span class="pn-dw-kpi__label">My Private</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( (string) $summary['private_mine'] ); ?></span>
			</a>
		</div>

		<p class="pn-dw-head">Recent Notes</p>

		<?php if ( empty( $recent ) ) : ?>
			<p class="pn-dw-empty">No active sticky notes yet. Add a note from the Admin Bar or the floating button at the bottom right.</p>
		<?php else : ?>
			<ul class="pn-dw-list">
				<?php foreach ( $recent as $note ) : ?>
					<?php
					$type_key   = $note['note_type'];
					$type_label = $types[ $type_key ]['label'] ?? 'Note';
					$excerpt    = wp_html_excerpt( preg_replace( '/\s+/', ' ', $note['content'] ), 95, '...' );
					$page_label = '' !== $note['page_title'] ? $note['page_title'] : $note['page_url'];
					$date_label = mysql2date( 'd/m/Y H:i', $note['updated_at'] );
					?>
					<li class="pn-dw-item">
						<div class="pn-dw-item__main">
							<div class="pn-dw-item__text"><?php echo esc_html( $excerpt ); ?></div>
							<div class="pn-dw-item__meta">
								<span class="pn-dw-dot pn-dw-dot--<?php echo esc_attr( $type_key ); ?>" aria-hidden="true"></span>
								<span><?php echo esc_html( $type_label ); ?></span>
								<?php if ( ! empty( $note['is_private'] ) ) : ?>
									<span class="pn-dw-pill">Private</span>
								<?php endif; ?>
								<span>• <?php echo esc_html( $note['author_name'] ); ?></span>
								<span>• <?php echo esc_html( $date_label ); ?></span>
							</div>
						</div>
						<a class="pn-dw-link" href="<?php echo esc_url( $note['admin_url'] ); ?>" title="<?php echo esc_attr( $page_label ); ?>">
							Open &#8599;
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<div class="pn-dw-foot">
			<a href="<?php echo esc_url( $all_url ); ?>">All Notes</a>
			<?php if ( Penalis_Notes_Permissions::can_manage_settings() ) : ?>
				<a href="<?php echo esc_url( $set_url ); ?>">Settings</a>
			<?php endif; ?>
		</div>
		<?php
	}
}
