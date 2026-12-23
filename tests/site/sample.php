<?php
/**
 * The one sample site every Draw Attention test starts from.
 *
 * PHPUnit, the browser tests and the update test all build their image here, so a
 * new kind of hotspot is added once.
 */

/**
 * The shared awkward values, with "@repeat:text:times" spelled out.
 *
 * @param string $kind text, html or hostile.
 * @return array<string, string>
 */
function da_test_values( $kind ) {
	$values = json_decode( file_get_contents( dirname( __DIR__ ) . '/values/awkward.json' ), true )[ $kind ];
	foreach ( $values as $name => $value ) {
		if ( preg_match( '/^@repeat:(.*):(\d+)$/s', $value, $parts ) ) {
			$values[ $name ] = trim( str_repeat( $parts[1], (int) $parts[2] ) );
		}
	}
	return $values;
}

/**
 * One hotspot of each shape, one link, on an 800 by 600 picture.
 *
 * @return array<int, array<string, string>>
 */
function da_test_hotspots() {
	return array(
		array(
			'title'       => 'Kitchen',
			'description' => '<p>Where the <strong>bread</strong> is made.</p>',
			'coordinates' => '100,100,250,100,250,250,100,250',
			'shape'       => 'polygon',
			'action'      => '',
		),
		array(
			'title'       => 'Garden',
			'description' => '<p>Open in summer.</p>',
			'coordinates' => '350,100,500,100,500,250,350,250',
			'shape'       => 'rect',
			'action'      => '',
		),
		array(
			'title'       => 'Fountain',
			'description' => '<p>Built in 1901.</p>',
			'coordinates' => '650,175,75',
			'shape'       => 'circle',
			'action'      => '',
		),
		array(
			'title'          => 'Tickets',
			'coordinates'    => '100,350,250,350,250,500,100,500',
			'shape'          => 'polygon',
			'action'         => 'url',
			'action-url-url' => '#tickets',
		),
	);
}

/**
 * Store the sample picture as an attachment.
 *
 * @param int $parent_id Post the picture belongs to.
 * @param int $width     Picture width in pixels.
 * @param int $height    Picture height in pixels.
 * @return int Attachment ID.
 */
function da_test_picture( $parent_id = 0, $width = 800, $height = 600 ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$picture = imagecreatetruecolor( $width, $height );
	imagefill( $picture, 0, 0, imagecolorallocate( $picture, 235, 240, 245 ) );
	$line = imagecolorallocate( $picture, 120, 140, 160 );
	for ( $x = 0; $x < $width; $x += 50 ) {
		imageline( $picture, $x, 0, $x, $height, $line );
	}
	for ( $y = 0; $y < $height; $y += 50 ) {
		imageline( $picture, 0, $y, $width, $y, $line );
	}
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . wp_unique_filename( $uploads['path'], 'da-sample-map.png' );
	imagepng( $picture, $file );

	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => 'Sample map',
			'post_status'    => 'inherit',
		),
		$file,
		$parent_id
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, '_wp_attachment_image_alt', 'Floor plan of the house' );
	return $id;
}

/**
 * Every setting an image can hold in the free plugin, with the hotspots above.
 *
 * @return array<string, mixed>
 */
function da_test_settings() {
	return array(
		'_da_hotspots'               => da_test_hotspots(),
		'_da_map_more_info'          => '<p>Pick a room to read about it.</p>',
		'_da_map_highlight_color'    => '#ffffff',
		'_da_map_highlight_opacity'  => '0.7',
		'_da_map_border_color'       => '#235b6e',
		'_da_map_border_opacity'     => '0.8',
		'_da_map_border_width'       => '2',
		'_da_map_title_color'        => '#000000',
		'_da_map_text_color'         => '#000000',
		'_da_map_background_color'   => '#ffffff',
		'_da_image_background_color' => '#efefef',
	);
}

/**
 * Create an interactive image as a customer would have it.
 *
 * @param array $change 'post' and 'meta' replace the defaults, 'picture' is an array of
 *                      width and height, or false for no picture.
 * @return int Post ID.
 */
function da_test_image( $change = array() ) {
	$id = wp_insert_post(
		array_merge(
			array(
				'post_type'   => 'da_image',
				'post_title'  => 'Floor plan',
				'post_status' => 'publish',
			),
			isset( $change['post'] ) ? $change['post'] : array()
		)
	);
	foreach ( array_merge( da_test_settings(), isset( $change['meta'] ) ? $change['meta'] : array() ) as $key => $value ) {
		if ( null !== $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
	}
	$picture = isset( $change['picture'] ) ? $change['picture'] : array( 800, 600 );
	if ( $picture ) {
		set_post_thumbnail( $id, da_test_picture( $id, $picture[0], $picture[1] ) );
	}
	return $id;
}
