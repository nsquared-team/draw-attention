<?php
/**
 * Every way a request can make Draw Attention read or change something.
 *
 * AccessTest sends each one as every role, for every post status, with a right, wrong
 * and missing nonce. It also searches the plugin for handlers this list lacks, so a new
 * one fails until it is added here.
 *
 *  - allowed: roles that may do it, with the right nonce.
 *  - reads:   the plugin functions that read the request. The search looks for these.
 *  - nonce:   the action the nonce is made for, and the field it is sent in.
 *  - send:    the rest of the request.
 *  - run:     what WordPress does with it. AJAX handlers run their own action.
 *  - worked:  whether the request did what it asks for.
 */

$da_editors   = array( 'editor', 'administrator' );
$da_draw_page = function () {
	DrawAttention::get_instance()->import_export->output_import_export_page();
};

return array(
	'wp_ajax_dgd_set_featured_image'       => array(
		'allowed' => $da_editors,
		'reads'   => array( 'ajax_set_featured_image' ),
		'nonce'   => array( 'dgd_set_featured_image_nonce', 'nonce' ),
		'send'    => function ( $id, $new_picture ) {
			return array(
				'postID'       => $id,
				'attachmentID' => $new_picture,
			);
		},
		'worked'  => function ( $id, $new_picture ) {
			return get_post_thumbnail_id( $id ) === $new_picture;
		},
	),
	'wp_ajax_dgd_get_featured_image'       => array(
		'allowed' => $da_editors,
		'reads'   => array( 'ajax_get_featured_image' ),
		'nonce'   => array( 'dgd_set_featured_image_nonce', 'nonce' ),
		'send'    => function ( $id ) {
			return array( 'post_id' => $id );
		},
		'worked'  => function ( $id, $new_picture, $answer ) {
			return false !== strpos( $answer['body'], 'old-picture.png' );
		},
	),
	'wp_ajax_dgd_upload_featured_image'    => array(
		'allowed' => $da_editors,
		'reads'   => array( 'ajax_upload_image_file' ),
		'nonce'   => array( 'photo-upload', '_ajax_nonce' ),
		'send'    => function ( $id ) {
			// The plugin moves the file away, so each request brings its own. It lands in a
			// folder outside the site, where the plugin can also read it back by its address.
			$folder = get_temp_dir() . 'da-uploads';
			add_filter(
				'upload_dir',
				function ( $uploads ) use ( $folder ) {
					return array_merge( $uploads, array_fill_keys( array( 'path', 'url', 'basedir', 'baseurl' ), $folder ), array( 'subdir' => '' ) );
				}
			);
			wp_mkdir_p( $folder );
			$sent = wp_tempnam( 'da-sent' );
			copy( ABSPATH . 'wp-includes/images/media/default.png', $sent );
			$_FILES['async-upload'] = array(
				'name'     => 'sent-picture.png',
				'type'     => 'image/png',
				'tmp_name' => $sent,
				'error'    => 0,
				'size'     => filesize( $sent ),
			);
			return array(
				'postID' => $id,
				'action' => 'dgd_upload_featured_image',
			);
		},
		'worked'  => function ( $id ) {
			return false !== strpos( (string) get_attached_file( get_post_thumbnail_id( $id ) ), 'sent-picture' );
		},
	),
	'wp_ajax_hotspot_update_custom_fields' => array(
		'allowed' => $da_editors,
		'reads'   => array( 'update_hotspot_area_details' ),
		'nonce'   => array( 'update-hotspot_%d', 'ajaxnonce' ),
		'send'    => function ( $id ) {
			return array(
				'_pid'            => $id,
				'_title'          => 'Changed',
				'_da_coordinates' => '1,2,3',
			);
		},
		'worked'  => function ( $id ) {
			return 'Changed' === get_post( $id )->post_title;
		},
	),
	'the import form'                      => array(
		'allowed' => $da_editors,
		'reads'   => array( 'is_action', 'process_import' ),
		'nonce'   => array( 'da_import_nonce', '_wpnonce' ),
		'send'    => function () {
			return array(
				'action'      => 'import',
				'import_code' => wp_json_encode(
					array(
						array(
							'post' => array(
								'ID'         => 1,
								'post_type'  => 'da_image',
								'post_title' => 'Brought in',
							),
						),
					)
				),
			);
		},
		'run'     => $da_draw_page,
		'worked'  => function () {
			return (bool) get_posts(
				array(
					'post_type'   => 'da_image',
					'post_status' => 'any',
					'title'       => 'Brought in',
				)
			);
		},
	),
	'the export form'                      => array(
		'allowed' => $da_editors,
		'reads'   => array( 'is_action', 'output_import_export_page', 'get_export_json' ),
		'nonce'   => array( 'da_export_nonce', '_wpnonce' ),
		'send'    => function ( $id ) {
			return array(
				'action'     => 'export',
				'export_ids' => array( $id ),
			);
		},
		'run'     => $da_draw_page,
		'worked'  => function ( $id, $new_picture, $answer ) {
			return false !== strpos( $answer['body'], 'Kitchen' );
		},
	),
	'the edit screen\'s Update button'     => array(
		'allowed' => $da_editors,
		'reads'   => array( 'hotspot_area_group_details_metabox' ),
		'nonce'   => array( 'nonce_CMB2phpfield_group', 'nonce_CMB2phpfield_group' ),
		'send'    => function () {
			return array( '_da_hotspots' => array( array( 'title' => 'Changed' ) ) );
		},
		'run'     => function ( $id ) {
			set_current_screen( 'da_image' );
			cmb2_bootstrap();
			wp_update_post( array( 'ID' => $id ) );
		},
		'worked'  => function ( $id ) {
			return 'Changed' === get_post_meta( $id, '_da_hotspots', true )[0]['title'];
		},
	),
	'the link that hides an old image'     => array(
		'allowed' => $da_editors,
		'reads'   => array( 'display_legacy_visible_notice' ),
		'nonce'   => array( 'da_hide_legacy_image_%d', '_wpnonce' ),
		'send'    => function ( $id ) {
			update_option( 'da_legacy_visible_images', array( $id ) );
			return array(
				'post'                 => $id,
				'da_hide_legacy_image' => 1,
			);
		},
		'run'     => function () {
			set_current_screen( 'da_image' );
			DrawAttention_Admin::get_instance()->display_legacy_visible_notice();
		},
		'worked'  => function () {
			return array() === get_option( 'da_legacy_visible_images' );
		},
	),
);
