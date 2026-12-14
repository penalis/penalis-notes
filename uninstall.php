<?php
/**
 * Uninstall handler for Penalis Notes.
 *
 * Non-destructive by default. Data is removed only when `delete_on_uninstall`
 * is explicitly enabled in `penalis_notes_settings`.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$penalis_notes_settings = get_option( 'penalis_notes_settings', array() );
if ( ! is_array( $penalis_notes_settings ) || empty( $penalis_notes_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$penalis_notes_table_name = $wpdb->prefix . 'penalis_notes';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$penalis_notes_table_name}" );

delete_option( 'penalis_notes_settings' );
delete_option( 'penalis_notes_db_version' );
delete_metadata( 'user', 0, 'penalis_notes_visible', '', true );
