<?php
/**
 * Database repository and URL normalization for Penalis Notes.
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database repository and URL normalization for Penalis Notes.
 */
class Penalis_Notes_Repository {

	public const MAX_CONTENT_LENGTH = 4000;

	/**
	 * Resolve the custom table name.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'penalis_notes';
	}

	/**
	 * Normalize an incoming admin URL/path into a safe relative `/wp-admin/...` path.
	 *
	 * Rejects external hosts, protocol-relative URLs, credentials (`@`), and
	 * non-admin paths, normalizing `/wp-admin/` to `/wp-admin/index.php`.
	 *
	 * @param string $raw Raw admin path or URL.
	 */
	public static function normalize_admin_path( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw || false !== strpos( $raw, '@' ) || false !== strpos( $raw, '\\' ) ) {
			return '/wp-admin/index.php';
		}

		// Reject explicit schemes or protocol-relative URLs unless same-host admin URL.
		if ( preg_match( '#^([a-z][a-z0-9+.-]*:|//)#i', $raw ) ) {
			$parsed_input = wp_parse_url( $raw );
			$parsed_admin = wp_parse_url( admin_url() );
			if (
				! is_array( $parsed_input ) ||
				! is_array( $parsed_admin ) ||
				empty( $parsed_input['host'] ) ||
				strtolower( (string) $parsed_input['host'] ) !== strtolower( (string) ( $parsed_admin['host'] ?? '' ) )
			) {
				return '/wp-admin/index.php';
			}
			$path  = (string) ( $parsed_input['path'] ?? '' );
			$query = isset( $parsed_input['query'] ) && '' !== $parsed_input['query'] ? '?' . $parsed_input['query'] : '';
		} else {
			$parsed = wp_parse_url( $raw );
			if ( ! is_array( $parsed ) ) {
				return '/wp-admin/index.php';
			}
			$path  = (string) ( $parsed['path'] ?? '' );
			$query = isset( $parsed['query'] ) && '' !== $parsed['query'] ? '?' . $parsed['query'] : '';
		}

		$admin_pos = strpos( $path, '/wp-admin/' );
		if ( false !== $admin_pos ) {
			$path = substr( $path, $admin_pos );
		} else {
			$path = '/wp-admin/' . ltrim( $path, '/' );
		}

		if ( '/wp-admin/' === $path || '/wp-admin' === $path ) {
			$path = '/wp-admin/index.php';
		}

		$clean = sanitize_text_field( $path . $query );
		if ( 0 !== strpos( $clean, '/wp-admin/' ) ) {
			return '/wp-admin/index.php';
		}

		return substr( $clean, 0, 512 );
	}

	/**
	 * Build a guaranteed same-site wp-admin URL from a stored relative path.
	 *
	 * @param string $page_url Stored admin path or URL.
	 */
	public static function build_admin_url( string $page_url ): string {
		$normalized = self::normalize_admin_path( $page_url );
		$relative   = preg_replace( '#^/wp-admin/#', '', $normalized );
		$url        = admin_url( (string) $relative );

		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( admin_url(), PHP_URL_HOST ) ) {
			return admin_url( 'index.php' );
		}

		return $url;
	}

	/**
	 * Fetch all notes visible to `$user_id` for a specific admin path.
	 *
	 * @param string $page_url Admin path or URL.
	 * @param int    $user_id  Current user ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_by_page( string $page_url, int $user_id ): array {
		global $wpdb;

		$table      = self::table_name();
		$normalized = self::normalize_admin_path( $page_url );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table query.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT n.*, COALESCE(NULLIF(u.display_name, ''), NULLIF(n.author_name, ''), 'Senator') AS author_name
				 FROM {$table} n
				 LEFT JOIN {$wpdb->users} u ON n.user_id = u.ID
				 WHERE n.page_url = %s AND (n.is_private = 0 OR n.user_id = %d)
				 ORDER BY n.created_at ASC, n.id ASC",
				$normalized,
				$user_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'format_row' ), $rows );
	}

	/**
	 * Fetch paginated notes visible to `$user_id` with search and filters.
	 *
	 * @param int                  $user_id Current user ID.
	 * @param array<string, mixed> $args    Query arguments (`page`, `per_page`, `search`, `note_type`, `visibility`).
	 * @return array<string, mixed>
	 */
	public static function get_all( int $user_id, array $args = array() ): array {
		global $wpdb;

		$table    = self::table_name();
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( '(n.is_private = 0 OR n.user_id = %d)' );
		$params = array( $user_id );

		$visibility = isset( $args['visibility'] ) ? sanitize_key( (string) $args['visibility'] ) : 'all';
		if ( 'public' === $visibility ) {
			$where[] = 'n.is_private = 0';
		} elseif ( 'private' === $visibility ) {
			$where[]  = 'n.is_private = 1 AND n.user_id = %d';
			$params[] = $user_id;
		}

		$note_type = isset( $args['note_type'] ) ? sanitize_key( (string) $args['note_type'] ) : '';
		if ( '' !== $note_type && array_key_exists( $note_type, Penalis_Notes_Settings::get_note_types() ) ) {
			$where[]  = 'n.note_type = %s';
			$params[] = $note_type;
		}

		$search = isset( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(n.content LIKE %s OR n.page_title LIKE %s OR n.page_url LIKE %s OR u.display_name LIKE %s OR n.author_name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dynamic $where_sql built from placeholder fragments paired 1:1 with $params.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				 FROM {$table} n
				 LEFT JOIN {$wpdb->users} u ON n.user_id = u.ID
				 WHERE {$where_sql}",
				...$params
			)
		);

		$query_params = array_merge( $params, array( $per_page, $offset ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT n.*, COALESCE(NULLIF(u.display_name, ''), NULLIF(n.author_name, ''), 'Senator') AS author_name
				 FROM {$table} n
				 LEFT JOIN {$wpdb->users} u ON n.user_id = u.ID
				 WHERE {$where_sql}
				 ORDER BY n.updated_at DESC, n.id DESC
				 LIMIT %d OFFSET %d",
				...$query_params
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$items       = is_array( $rows ) ? array_map( array( __CLASS__, 'format_row' ), $rows ) : array();
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );

		return array(
			'items'       => $items,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $total_pages,
		);
	}

	/**
	 * Summary counts of active notes visible to `$user_id`.
	 *
	 * @param int $user_id Current user ID.
	 * @return array<string, int>
	 */
	public static function get_summary( int $user_id ): array {
		global $wpdb;

		$table = self::table_name();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table summary query.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					COALESCE(SUM(CASE WHEN note_type = 'important' THEN 1 ELSE 0 END), 0) AS important,
					COALESCE(SUM(CASE WHEN is_private = 1 AND user_id = %d THEN 1 ELSE 0 END), 0) AS private_mine,
					COALESCE(SUM(CASE WHEN is_private = 0 THEN 1 ELSE 0 END), 0) AS public_count
				 FROM {$table}
				 WHERE (is_private = 0 OR user_id = %d)",
				$user_id,
				$user_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'total'        => (int) ( $row['total'] ?? 0 ),
			'important'    => (int) ( $row['important'] ?? 0 ),
			'private_mine' => (int) ( $row['private_mine'] ?? 0 ),
			'public'       => (int) ( $row['public_count'] ?? 0 ),
		);
	}

	/**
	 * Fetch recent active notes visible to `$user_id` for the WP Dashboard widget.
	 *
	 * @param int $user_id Current user ID.
	 * @param int $limit   Maximum number of notes to return.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_recent( int $user_id, int $limit = 5 ): array {
		global $wpdb;

		$table = self::table_name();
		$limit = min( 20, max( 1, $limit ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table recent feed query.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT n.*, COALESCE(NULLIF(u.display_name, ''), NULLIF(n.author_name, ''), 'Senator') AS author_name
				 FROM {$table} n
				 LEFT JOIN {$wpdb->users} u ON n.user_id = u.ID
				 WHERE (n.is_private = 0 OR n.user_id = %d)
				 ORDER BY n.updated_at DESC, n.id DESC
				 LIMIT %d",
				$user_id,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'format_row' ), $rows );
	}

	/**
	 * Find a single note by ID.
	 *
	 * @param int $id Note ID.
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;

		$table = self::table_name();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table lookup by primary key.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT n.*, COALESCE(NULLIF(u.display_name, ''), NULLIF(n.author_name, ''), 'Senator') AS author_name
				 FROM {$table} n
				 LEFT JOIN {$wpdb->users} u ON n.user_id = u.ID
				 WHERE n.id = %d",
				$id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $row ) ? self::format_row( $row ) : null;
	}

	/**
	 * Create a new sticky note.
	 *
	 * @param array<string, mixed> $data Note payload.
	 * @return array<string, mixed>|null
	 */
	public static function create( array $data ): ?array {
		global $wpdb;

		$content = self::sanitize_content( (string) ( $data['content'] ?? '' ) );
		if ( '' === trim( $content ) ) {
			return null;
		}

		$user_id     = absint( $data['user_id'] ?? 0 );
		$author_name = sanitize_text_field( (string) ( $data['author_name'] ?? '' ) );
		if ( '' === $author_name && $user_id > 0 ) {
			$user        = get_user_by( 'id', $user_id );
			$author_name = $user instanceof WP_User ? $user->display_name : '';
		}

		$note_type = self::sanitize_note_type( (string) ( $data['note_type'] ?? 'note' ) );
		$pos_x     = self::clamp_pos_x( (float) ( $data['pos_x'] ?? 50 ) );
		$pos_y     = self::clamp_pos_y( (float) ( $data['pos_y'] ?? 80 ) );
		$now       = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom notes table insert.
		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'user_id'     => $user_id,
				'author_name' => substr( $author_name, 0, 191 ),
				'page_url'    => self::normalize_admin_path( (string) ( $data['page_url'] ?? '' ) ),
				'page_title'  => substr( sanitize_text_field( (string) ( $data['page_title'] ?? '' ) ), 0, 255 ),
				'pos_x'       => $pos_x,
				'pos_y'       => $pos_y,
				'content'     => $content,
				'note_type'   => $note_type,
				'is_private'  => ! empty( $data['is_private'] ) ? 1 : 0,
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%d', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return null;
		}

		return self::find( (int) $wpdb->insert_id );
	}

	/**
	 * Update content, type, and/or privacy on an existing note.
	 *
	 * @param int                  $id   Note ID.
	 * @param array<string, mixed> $data Fields to update.
	 * @return array<string, mixed>|null
	 */
	public static function update( int $id, array $data ): ?array {
		global $wpdb;

		$fields  = array( 'updated_at' => current_time( 'mysql' ) );
		$formats = array( '%s' );

		if ( array_key_exists( 'content', $data ) ) {
			$content = self::sanitize_content( (string) $data['content'] );
			if ( '' === trim( $content ) ) {
				return null;
			}
			$fields['content'] = $content;
			$formats[]         = '%s';
		}

		if ( array_key_exists( 'note_type', $data ) && null !== $data['note_type'] ) {
			$fields['note_type'] = self::sanitize_note_type( (string) $data['note_type'] );
			$formats[]           = '%s';
		}

		if ( array_key_exists( 'is_private', $data ) && null !== $data['is_private'] ) {
			$fields['is_private'] = ! empty( $data['is_private'] ) ? 1 : 0;
			$formats[]            = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table update.
		$updated = $wpdb->update(
			self::table_name(),
			$fields,
			array( 'id' => $id ),
			$formats,
			array( '%d' )
		);

		if ( false === $updated ) {
			return null;
		}

		return self::find( $id );
	}

	/**
	 * Update sticky note position coordinates.
	 *
	 * @param int   $id    Note ID.
	 * @param float $pos_x Horizontal percentage position.
	 * @param float $pos_y Vertical pixel offset.
	 * @return array<string, mixed>|null
	 */
	public static function update_position( int $id, float $pos_x, float $pos_y ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table position update.
		$updated = $wpdb->update(
			self::table_name(),
			array(
				'pos_x'      => self::clamp_pos_x( $pos_x ),
				'pos_y'      => self::clamp_pos_y( $pos_y ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%f', '%f', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return null;
		}

		return self::find( $id );
	}

	/**
	 * Delete a single note by ID.
	 *
	 * @param int $id Note ID.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			self::table_name(),
			array( 'id' => $id ),
			array( '%d' )
		);

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Delete multiple notes after verifying per-note modification permission.
	 *
	 * @param array<int, mixed> $ids     Requested note IDs.
	 * @param int               $user_id Acting user ID.
	 * @return int Number of deleted notes.
	 */
	public static function bulk_delete( array $ids, int $user_id ): int {
		$deleted_count = 0;
		$unique_ids    = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		foreach ( $unique_ids as $note_id ) {
			$note = self::find( $note_id );
			if ( ! $note || ! Penalis_Notes_Permissions::can_modify_note( $note, $user_id ) ) {
				continue;
			}
			if ( self::delete( $note_id ) ) {
				++$deleted_count;
			}
		}

		return $deleted_count;
	}

	/**
	 * Preserve display_name snapshot when a WordPress user is deleted.
	 *
	 * @param int    $user_id      Deleted user ID.
	 * @param string $display_name User display name snapshot.
	 */
	public static function preserve_author_name( int $user_id, string $display_name ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom notes table snapshot update on user deletion.
		$wpdb->update(
			self::table_name(),
			array( 'author_name' => substr( sanitize_text_field( $display_name ), 0, 191 ) ),
			array( 'user_id' => $user_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Sanitize plain-text note content with newline preservation.
	 *
	 * @param string $content Raw note content.
	 */
	public static function sanitize_content( string $content ): string {
		$clean = sanitize_textarea_field( $content );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $clean, 0, self::MAX_CONTENT_LENGTH, 'UTF-8' );
		}
		return substr( $clean, 0, self::MAX_CONTENT_LENGTH );
	}

	/**
	 * Validate note_type against allowed types.
	 *
	 * @param string $note_type Raw note type key.
	 */
	public static function sanitize_note_type( string $note_type ): string {
		$key     = sanitize_key( $note_type );
		$allowed = array_keys( Penalis_Notes_Settings::get_note_types() );
		return in_array( $key, $allowed, true ) ? $key : 'note';
	}

	/**
	 * Clamp horizontal percentage to [0, 100].
	 *
	 * @param float $pos_x Horizontal percentage position.
	 */
	private static function clamp_pos_x( float $pos_x ): float {
		return max( 0.0, min( 100.0, $pos_x ) );
	}

	/**
	 * Clamp vertical pixel offset to >= 0.
	 *
	 * @param float $pos_y Vertical pixel offset.
	 */
	private static function clamp_pos_y( float $pos_y ): float {
		return max( 0.0, $pos_y );
	}

	/**
	 * Cast and normalize a database row for API/UI consumption.
	 *
	 * @param array<string, mixed> $row Raw DB row.
	 * @return array<string, mixed>
	 */
	private static function format_row( array $row ): array {
		$page_url = self::normalize_admin_path( (string) ( $row['page_url'] ?? '' ) );

		return array(
			'id'          => (int) $row['id'],
			'user_id'     => (int) $row['user_id'],
			'author_name' => sanitize_text_field( (string) ( $row['author_name'] ?? 'Senator' ) ),
			'page_url'    => $page_url,
			'admin_url'   => self::build_admin_url( $page_url ),
			'page_title'  => sanitize_text_field( (string) ( $row['page_title'] ?? '' ) ),
			'pos_x'       => (float) ( $row['pos_x'] ?? 0 ),
			'pos_y'       => (float) ( $row['pos_y'] ?? 0 ),
			'content'     => (string) ( $row['content'] ?? '' ),
			'note_type'   => self::sanitize_note_type( (string) ( $row['note_type'] ?? 'note' ) ),
			'is_private'  => ! empty( $row['is_private'] ),
			'created_at'  => (string) ( $row['created_at'] ?? '' ),
			'updated_at'  => (string) ( $row['updated_at'] ?? '' ),
		);
	}
}
