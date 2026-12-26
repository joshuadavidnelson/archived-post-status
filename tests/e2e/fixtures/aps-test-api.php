<?php
/**
 * E2E mu-plugin fixture: seeding and inspection routes under `aps-test/v1`, for
 * administrators only.
 *
 * Always on: the routes do nothing until called.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_api_can_manage() {
	return current_user_can( 'manage_options' );
}

/**
 * A post's archive-relevant state.
 *
 * @param int $post_id Post ID.
 * @return array<string, mixed>|WP_Error
 */
function aps_test_api_describe_post( $post_id ) {
	$post = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error( 'aps_test_no_post', "No post {$post_id}.", array( 'status' => 404 ) );
	}

	return array(
		'id'             => $post->ID,
		'post_status'    => $post->post_status,
		'comment_status' => $post->comment_status,
		'ping_status'    => $post->ping_status,
		'post_title'     => $post->post_title,
		'post_password'  => $post->post_password,
		'link'           => get_permalink( $post ),
		'meta'           => array(
			'previous_status' => get_post_meta( $post_id, '_aps_archive_meta_status', true ),
			'archive_date'    => (int) get_post_meta( $post_id, '_aps_archive_meta_time', true ),
			'archive_user'    => (int) get_post_meta( $post_id, '_aps_archive_meta_user', true ),
			'comment_status'  => get_post_meta( $post_id, '_aps_archive_meta_comment_status', true ),
			'ping_status'     => get_post_meta( $post_id, '_aps_archive_meta_ping_status', true ),
		),
	);
}

add_action(
	'rest_api_init',
	function () {
		$id_args = array(
			'id' => array(
				'required'          => true,
				'validate_callback' => static function ( $value ) {
					return is_numeric( $value );
				},
			),
		);

		register_rest_route(
			'aps-test/v1',
			'/archive/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'aps_test_api_can_manage',
				'args'                => $id_args,
				'callback'            => static function ( WP_REST_Request $request ) {
					$post_id = (int) $request['id'];
					$result  = aps_archive_post( $post_id );

					if ( ! $result ) {
						return new WP_Error(
							'aps_test_archive_failed',
							"aps_archive_post() returned falsey for {$post_id}.",
							array( 'status' => 409 )
						);
					}

					return rest_ensure_response( aps_test_api_describe_post( $post_id ) );
				},
			)
		);

		register_rest_route(
			'aps-test/v1',
			'/unarchive/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'aps_test_api_can_manage',
				'args'                => $id_args,
				'callback'            => static function ( WP_REST_Request $request ) {
					$post_id = (int) $request['id'];
					$result  = aps_unarchive_post( $post_id );

					if ( ! $result ) {
						return new WP_Error(
							'aps_test_unarchive_failed',
							"aps_unarchive_post() returned falsey for {$post_id}.",
							array( 'status' => 409 )
						);
					}

					return rest_ensure_response( aps_test_api_describe_post( $post_id ) );
				},
			)
		);

		register_rest_route(
			'aps-test/v1',
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => 'aps_test_api_can_manage',
				'args'                => $id_args,
				'callback'            => static function ( WP_REST_Request $request ) {
					return rest_ensure_response( aps_test_api_describe_post( (int) $request['id'] ) );
				},
			)
		);

		/* Bare status write that bypasses the plugin API. */
		register_rest_route(
			'aps-test/v1',
			'/post/(?P<id>\d+)/raw-status',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'aps_test_api_can_manage',
				'args'                => $id_args,
				'callback'            => static function ( WP_REST_Request $request ) {
					$post_id = (int) $request['id'];

					wp_update_post(
						array(
							'ID'             => $post_id,
							'post_status'    => (string) $request->get_param( 'post_status' ),
							'comment_status' => (string) $request->get_param( 'comment_status' ),
							'ping_status'    => (string) $request->get_param( 'ping_status' ),
						)
					);

					clean_post_cache( $post_id );

					return rest_ensure_response( aps_test_api_describe_post( $post_id ) );
				},
			)
		);

		/* `_edit_lock` is protected, so core's REST API cannot set it. */
		register_rest_route(
			'aps-test/v1',
			'/post/(?P<id>\d+)/lock',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'aps_test_api_can_manage',
				'args'                => $id_args,
				'callback'            => static function ( WP_REST_Request $request ) {
					$post_id = (int) $request['id'];
					$user_id = (int) $request->get_param( 'user_id' );

					if ( $user_id ) {
						update_post_meta( $post_id, '_edit_lock', time() . ':' . $user_id );
					} else {
						delete_post_meta( $post_id, '_edit_lock' );
					}

					return rest_ensure_response(
						array(
							'id'         => $post_id,
							'_edit_lock' => get_post_meta( $post_id, '_edit_lock', true ),
						)
					);
				},
			)
		);

		/* Explicit archive dates keep sort assertions deterministic. */
		register_rest_route(
			'aps-test/v1',
			'/post/(?P<id>\d+)/archive-meta',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'aps_test_api_can_manage',
				'args'                => $id_args,
				'callback'            => static function ( WP_REST_Request $request ) {
					$post_id = (int) $request['id'];

					if ( null !== $request->get_param( 'archive_date' ) ) {
						update_post_meta( $post_id, '_aps_archive_meta_time', (int) $request->get_param( 'archive_date' ) );
					}

					if ( null !== $request->get_param( 'archive_user' ) ) {
						update_post_meta( $post_id, '_aps_archive_meta_user', (int) $request->get_param( 'archive_user' ) );
					}

					return rest_ensure_response( aps_test_api_describe_post( $post_id ) );
				},
			)
		);

		/*
		 * Direct option write, to exercise the cache flush in
		 * Settings\HookAdapter.
		 */
		register_rest_route(
			'aps-test/v1',
			'/settings',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'aps_test_api_can_manage',
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( $request->get_param( 'reset' ) ) {
						delete_option( 'aps_settings' );
					} else {
						update_option(
							'aps_settings',
							array( 'is_read_only' => (bool) $request->get_param( 'is_read_only' ) )
						);
					}

					return rest_ensure_response(
						array(
							'aps_settings'  => get_option( 'aps_settings', array() ),
							'is_read_only' => aps_is_read_only(),
						)
					);
				},
			)
		);

		register_rest_route(
			'aps-test/v1',
			'/strings',
			array(
				'methods'             => 'GET',
				'permission_callback' => 'aps_test_api_can_manage',
				'callback'            => static function () {
					$notices      = new \ArchivedPostStatus\Admin\NoticeBuilder();
					$locked       = \ArchivedPostStatus\Admin\NoticeQueryArg::Locked->value;
					$denied       = \ArchivedPostStatus\Admin\NoticeQueryArg::Denied->value;
					$not_found    = \ArchivedPostStatus\Admin\NoticeQueryArg::NotFound->value;
					$wrong_status = \ArchivedPostStatus\Admin\NoticeQueryArg::WrongStatus->value;

					return rest_ensure_response(
						array(
							'read_only_message'        => \ArchivedPostStatus\Admin\PostEditorGuard::read_only_message(),
							'archive_row_action'       => \ArchivedPostStatus\Admin\RowActionPolicy::archive_label(),
							'unarchive_row_action'     => \ArchivedPostStatus\Admin\RowActionPolicy::unarchive_label(),
							'archived_column_label'    => \ArchivedPostStatus\Admin\ArchiveColumnCellRenderer::column_label(),
							'system_attribution'       => \ArchivedPostStatus\Admin\ArchiveColumnCellRenderer::system_attribution_label(),
							'unknown_attribution'      => \ArchivedPostStatus\Admin\ArchiveColumnCellRenderer::unknown_attribution_label(),
							'attribution_template'     => \ArchivedPostStatus\Admin\ArchiveColumnCellRenderer::attribution_template(),
							'undo_label'               => \ArchivedPostStatus\Admin\NoticeBuilder::undo_label(),
							'archived_notice_one'      => $notices->build_archive_notice( 1, array(), 'post' ),
							'archived_notice_many'     => $notices->build_archive_notice( 2, array(), 'post' ),
							'unarchived_notice_one'    => $notices->build_unarchive_notice( 1, array() ),
							'unarchived_notice_many'   => $notices->build_unarchive_notice( 2, array() ),
							'skipped_locked_one'       => $notices->build_skipped_notice( 1, array( $locked => 1 ) ),
							'skipped_denied_one'       => $notices->build_skipped_notice( 1, array( $denied => 1 ) ),
							'skipped_wrong_status_one' => $notices->build_skipped_notice( 1, array( $wrong_status => 1 ) ),
							'skipped_mixed_three'      => $notices->build_skipped_notice(
								3,
								array(
									$locked    => 1,
									$denied    => 1,
									$not_found => 1,
								)
							),
						)
					);
				},
			)
		);
	}
);
