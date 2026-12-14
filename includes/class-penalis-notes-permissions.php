<?php
/**
 * Authorization policy for Penalis Notes.
 *
 * Senator Penalis (Administrators & Editors via `edit_others_posts`) may
 * view, create, edit, move, and delete shared team notes. Private notes are
 * strictly isolated to their author.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authorization policy for Penalis Notes.
 */
class Penalis_Notes_Permissions {

	/**
	 * Whether a user is allowed to use Penalis Notes.
	 *
	 * @param int|null $user_id Optional user ID; defaults to current user.
	 */
	public static function can_use_notes( ?int $user_id = null ): bool {
		if ( null === $user_id ) {
			return is_user_logged_in() && current_user_can( 'edit_others_posts' );
		}

		$user = get_user_by( 'id', $user_id );
		return $user instanceof WP_User && $user->has_cap( 'edit_others_posts' );
	}

	/**
	 * Whether the current user can manage plugin settings.
	 */
	public static function can_manage_settings(): bool {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Whether a user may view a note (public notes or own private notes).
	 *
	 * @param array<string, mixed> $note    Note row.
	 * @param int|null             $user_id Optional user ID; defaults to current user.
	 */
	public static function can_view_note( array $note, ?int $user_id = null ): bool {
		$uid = null !== $user_id ? $user_id : get_current_user_id();
		if ( $uid <= 0 || ! self::can_use_notes( $uid ) ) {
			return false;
		}

		if ( empty( $note['is_private'] ) ) {
			return true;
		}

		return (int) ( $note['user_id'] ?? 0 ) === $uid;
	}

	/**
	 * Whether a user may edit, move, toggle privacy, or delete a note.
	 *
	 * All Senators can modify public team notes; private notes can only be
	 * modified by their author.
	 *
	 * @param array<string, mixed> $note    Note row.
	 * @param int|null             $user_id Optional user ID; defaults to current user.
	 */
	public static function can_modify_note( array $note, ?int $user_id = null ): bool {
		return self::can_view_note( $note, $user_id );
	}
}
