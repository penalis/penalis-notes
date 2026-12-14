<?php
/**
 * Activation and schema upgrade handler for Penalis Notes.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation and schema upgrade handler for Penalis Notes.
 */
class Penalis_Notes_Activator {

	public const DB_VERSION = '1.0.0';

	/**
	 * Run on plugin activation or schema upgrade.
	 */
	public static function activate(): void {
		self::create_table();
		self::ensure_default_settings();
		update_option( 'penalis_notes_db_version', self::DB_VERSION, false );
	}

	/**
	 * Upgrade database schema and defaults when plugin version advances.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( 'penalis_notes_db_version', '0' );
		if ( version_compare( $installed, self::DB_VERSION, '<' ) ) {
			self::activate();
		}
	}

	/**
	 * Create the {prefix}penalis_notes table if it does not exist.
	 */
	public static function create_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'penalis_notes';
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Idempotent custom table DDL with trusted $wpdb->prefix and charset collate.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS {$table_name} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				author_name varchar(191) NOT NULL DEFAULT '',
				page_url varchar(512) NOT NULL,
				page_title varchar(255) NOT NULL DEFAULT '',
				pos_x float NOT NULL DEFAULT 0,
				pos_y float NOT NULL DEFAULT 0,
				content text NOT NULL,
				note_type varchar(20) NOT NULL DEFAULT 'note',
				is_private tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY page_url (page_url(191)),
				KEY user_id (user_id),
				KEY note_type (note_type),
				KEY created_at (created_at)
			) {$charset_collate}"
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	/**
	 * Seed default plugin settings if not already stored.
	 */
	private static function ensure_default_settings(): void {
		if ( false === get_option( 'penalis_notes_settings' ) ) {
			add_option( 'penalis_notes_settings', Penalis_Notes_Settings::defaults() );
		}
	}
}
