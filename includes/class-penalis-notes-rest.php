<?php
/**
 * REST API controller for Penalis Notes (`penalis-notes/v1`).
 *
 * @package PenalisNotes
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API controller for Penalis Notes (`penalis-notes/v1`).
 */
class Penalis_Notes_REST {

	public const REST_NS = 'penalis-notes/v1';

	/**
	 * Register REST API routes and no-cache response headers.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NS,
			'/notes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_notes_by_page' ),
					'permission_callback' => array( $this, 'check_use_permission' ),
					'args'                => array(
						'page_url' => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_note' ),
					'permission_callback' => array( $this, 'check_use_permission' ),
					'args'                => array(
						'page_url'   => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page_title' => array(
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'pos_x'      => array(
							'default'           => 50,
							'sanitize_callback' => array( $this, 'sanitize_float' ),
						),
						'pos_y'      => array(
							'default'           => 80,
							'sanitize_callback' => array( $this, 'sanitize_float' ),
						),
						'content'    => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'note_type'  => array(
							'default'           => 'note',
							'sanitize_callback' => 'sanitize_key',
						),
						'is_private' => array(
							'default'           => false,
							'sanitize_callback' => 'rest_sanitize_boolean',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/notes/all',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_all_notes' ),
				'permission_callback' => array( $this, 'check_use_permission' ),
				'args'                => array(
					'page'       => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page'   => array(
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'search'     => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'note_type'  => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'visibility' => array(
						'default'           => 'all',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/notes/bulk-delete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk_delete_notes' ),
				'permission_callback' => array( $this, 'check_use_permission' ),
				'args'                => array(
					'ids' => array(
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_id_list' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/notes/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_note' ),
					'permission_callback' => array( $this, 'check_modify_permission' ),
					'args'                => array(
						'id'         => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'content'    => array(
							'required'          => false,
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'note_type'  => array(
							'required'          => false,
							'sanitize_callback' => 'sanitize_key',
						),
						'is_private' => array(
							'required'          => false,
							'sanitize_callback' => 'rest_sanitize_boolean',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_note' ),
					'permission_callback' => array( $this, 'check_modify_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/notes/(?P<id>\d+)/position',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'update_note_position' ),
				'permission_callback' => array( $this, 'check_modify_permission' ),
				'args'                => array(
					'id'    => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'pos_x' => array(
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_float' ),
					),
					'pos_y' => array(
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_float' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/user/visibility',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_user_visibility' ),
				'permission_callback' => array( $this, 'check_use_permission' ),
				'args'                => array(
					'visible' => array(
						'required'          => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NS,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);

		add_filter( 'rest_post_dispatch', array( $this, 'add_no_cache_headers' ), 10, 3 );
	}

	/**
	 * Emit strict no-cache headers for all Penalis Notes REST endpoints.
	 *
	 * @param WP_REST_Response $response Response object.
	 * @param WP_REST_Server   $server   REST server.
	 * @param WP_REST_Request  $request  Current request.
	 * @return WP_REST_Response
	 */
	public function add_no_cache_headers( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . self::REST_NS ) ) {
			$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
		}
		return $response;
	}

	/**
	 * Permission callback for Senator actions.
	 */
	public function check_use_permission(): bool {
		return Penalis_Notes_Permissions::can_use_notes();
	}

	/**
	 * Permission callback for modifying an existing note.
	 *
	/**
	 * Permission callback for viewing, editing, moving, or deleting a specific note.
	 * Notes private to another user return 404 to prevent existence leakage.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return bool|WP_Error
	 */
	public function check_modify_permission( WP_REST_Request $request ) {
		if ( ! Penalis_Notes_Permissions::can_use_notes() ) {
			return false;
		}

		$note = Penalis_Notes_Repository::find( absint( $request->get_param( 'id' ) ) );
		if ( ! $note || ! Penalis_Notes_Permissions::can_view_note( $note ) ) {
			return new WP_Error(
				'penalis_notes_not_found',
				'Note not found.',
				array( 'status' => 404 )
			);
		}

		return Penalis_Notes_Permissions::can_modify_note( $note );
	}

	/**
	 * Permission callback for Administrator-only settings routes.
	 */
	public function check_admin_permission(): bool {
		return Penalis_Notes_Permissions::can_manage_settings();
	}

	/**
	 * GET /notes?page_url=...
	 *
	 * @param WP_REST_Request $request Current REST request.
	 */
	public function get_notes_by_page( WP_REST_Request $request ): WP_REST_Response {
		$notes = Penalis_Notes_Repository::get_by_page(
			(string) $request->get_param( 'page_url' ),
			get_current_user_id()
		);

		return rest_ensure_response( $notes );
	}

	/**
	 * POST /notes
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_note( WP_REST_Request $request ) {
		Penalis_Notes_Activator::maybe_upgrade();

		$content = trim( (string) $request->get_param( 'content' ) );
		if ( '' === $content ) {
			return new WP_Error(
				'penalis_notes_empty_content',
				'Note content cannot be empty.',
				array( 'status' => 400 )
			);
		}

		$user = wp_get_current_user();
		$note = Penalis_Notes_Repository::create(
			array(
				'user_id'     => $user->ID,
				'author_name' => $user->display_name,
				'page_url'    => $request->get_param( 'page_url' ),
				'page_title'  => $request->get_param( 'page_title' ),
				'pos_x'       => $request->get_param( 'pos_x' ),
				'pos_y'       => $request->get_param( 'pos_y' ),
				'content'     => $content,
				'note_type'   => $request->get_param( 'note_type' ),
				'is_private'  => $request->get_param( 'is_private' ),
			)
		);

		if ( ! $note ) {
			return new WP_Error(
				'penalis_notes_create_failed',
				'Failed to save note.',
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( $note, 201 );
	}

	/**
	 * PUT /notes/{id}
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_note( WP_REST_Request $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$payload = array();

		if ( $request->has_param( 'content' ) ) {
			$content = trim( (string) $request->get_param( 'content' ) );
			if ( '' === $content ) {
				return new WP_Error(
					'penalis_notes_empty_content',
					'Note content cannot be empty.',
					array( 'status' => 400 )
				);
			}
			$payload['content'] = $content;
		}

		if ( $request->has_param( 'note_type' ) ) {
			$payload['note_type'] = $request->get_param( 'note_type' );
		}

		if ( $request->has_param( 'is_private' ) ) {
			$payload['is_private'] = $request->get_param( 'is_private' );
		}

		if ( empty( $payload ) ) {
			return new WP_Error(
				'penalis_notes_no_changes',
				'No changes submitted.',
				array( 'status' => 400 )
			);
		}

		$updated = Penalis_Notes_Repository::update( $id, $payload );
		if ( ! $updated ) {
			return new WP_Error(
				'penalis_notes_update_failed',
				'Failed to update note.',
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $updated );
	}

	/**
	 * PATCH /notes/{id}/position
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_note_position( WP_REST_Request $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$updated = Penalis_Notes_Repository::update_position(
			$id,
			(float) $request->get_param( 'pos_x' ),
			(float) $request->get_param( 'pos_y' )
		);

		if ( ! $updated ) {
			return new WP_Error(
				'penalis_notes_position_failed',
				'Failed to save note position.',
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $updated );
	}

	/**
	 * DELETE /notes/{id}
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_note( WP_REST_Request $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$deleted = Penalis_Notes_Repository::delete( $id );

		if ( ! $deleted ) {
			return new WP_Error(
				'penalis_notes_delete_failed',
				'Failed to delete note.',
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * POST /notes/bulk-delete
	 *
	 * @param WP_REST_Request $request Current REST request.
	 */
	public function bulk_delete_notes( WP_REST_Request $request ): WP_REST_Response {
		$ids     = (array) $request->get_param( 'ids' );
		$deleted = Penalis_Notes_Repository::bulk_delete( $ids, get_current_user_id() );

		return rest_ensure_response(
			array(
				'deleted' => $deleted,
			)
		);
	}

	/**
	 * GET /notes/all
	 *
	 * @param WP_REST_Request $request Current REST request.
	 */
	public function get_all_notes( WP_REST_Request $request ): WP_REST_Response {
		$user_id = get_current_user_id();
		$list    = Penalis_Notes_Repository::get_all(
			$user_id,
			array(
				'page'       => $request->get_param( 'page' ),
				'per_page'   => $request->get_param( 'per_page' ),
				'search'     => $request->get_param( 'search' ),
				'note_type'  => $request->get_param( 'note_type' ),
				'visibility' => $request->get_param( 'visibility' ),
			)
		);

		$list['summary'] = Penalis_Notes_Repository::get_summary( $user_id );

		return rest_ensure_response( $list );
	}

	/**
	 * POST /user/visibility
	 *
	 * @param WP_REST_Request $request Current REST request.
	 */
	public function set_user_visibility( WP_REST_Request $request ): WP_REST_Response {
		$visible = rest_sanitize_boolean( $request->get_param( 'visible' ) );
		update_user_meta( get_current_user_id(), 'penalis_notes_visible', $visible ? '1' : '0' );

		return rest_ensure_response(
			array(
				'visible' => $visible,
			)
		);
	}

	/**
	 * GET /settings
	 */
	public function get_settings(): WP_REST_Response {
		return rest_ensure_response( Penalis_Notes_Settings::get_all() );
	}

	/**
	 * POST /settings
	 *
	 * @param WP_REST_Request $request Current REST request.
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || empty( $params ) ) {
			$params = $request->get_body_params();
		}

		$updated = Penalis_Notes_Settings::update( is_array( $params ) ? $params : array() );

		return rest_ensure_response( $updated );
	}

	/**
	 * Sanitize float parameters.
	 *
	 * @param mixed $value Raw input.
	 */
	public function sanitize_float( $value ): float {
		return (float) $value;
	}

	/**
	 * Sanitize array of positive integer IDs.
	 *
	 * @param mixed $value Raw input.
	 * @return array<int, int>
	 */
	public function sanitize_id_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}
}
