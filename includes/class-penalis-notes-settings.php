<?php
/**
 * Settings and note type definitions for Penalis Notes.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and note type definitions for Penalis Notes.
 */
class Penalis_Notes_Settings {

	public const OPTION_KEY = 'penalis_notes_settings';

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'control_mode'             => 'both',
			'notes_visible_default'    => true,
			'important_always_visible' => true,
			'default_privacy'          => 'public',
			'delete_on_uninstall'      => false,
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::get_all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Sanitize and validate incoming settings payload.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$current = self::get_all();

		$control_mode = isset( $input['control_mode'] ) ? sanitize_key( (string) $input['control_mode'] ) : $current['control_mode'];
		if ( ! in_array( $control_mode, array( 'both', 'fab', 'admin_bar' ), true ) ) {
			$control_mode = 'both';
		}

		$default_privacy = isset( $input['default_privacy'] ) ? sanitize_key( (string) $input['default_privacy'] ) : $current['default_privacy'];
		if ( ! in_array( $default_privacy, array( 'public', 'private' ), true ) ) {
			$default_privacy = 'public';
		}

		return array(
			'control_mode'             => $control_mode,
			'notes_visible_default'    => array_key_exists( 'notes_visible_default', $input )
				? rest_sanitize_boolean( $input['notes_visible_default'] )
				: (bool) $current['notes_visible_default'],
			'important_always_visible' => array_key_exists( 'important_always_visible', $input )
				? rest_sanitize_boolean( $input['important_always_visible'] )
				: (bool) $current['important_always_visible'],
			'default_privacy'          => $default_privacy,
			'delete_on_uninstall'      => array_key_exists( 'delete_on_uninstall', $input )
				? rest_sanitize_boolean( $input['delete_on_uninstall'] )
				: (bool) $current['delete_on_uninstall'],
		);
	}

	/**
	 * Save sanitized settings.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$clean = self::sanitize( $input );
		update_option( self::OPTION_KEY, $clean );
		return $clean;
	}

	/**
	 * Allowed sticky note types/colors with English labels.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_note_types(): array {
		return array(
			'note'      => array(
				'key'   => 'note',
				'label' => 'Note',
				'color' => 'Yellow',
			),
			'important' => array(
				'key'   => 'important',
				'label' => 'Important',
				'color' => 'Red',
			),
			'info'      => array(
				'key'   => 'info',
				'label' => 'Info',
				'color' => 'Purple',
			),
			'idea'      => array(
				'key'   => 'idea',
				'label' => 'Idea',
				'color' => 'Green',
			),
		);
	}
}
