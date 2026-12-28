<?php
/**
 * Sends requests from handlers.php to a freshly started WordPress and prints what came of
 * each, on a line that starts with RESULT.
 *
 * Some handlers end with die(), which ends this script too. AccessTest then starts it again
 * with the requests that are left.
 *
 * What a request stores is undone, because its database transaction never commits.
 *
 * Usage: php request.php <handler> <role>/<post status>/<nonce: right, wrong or missing>...
 */

$da_requests = array_slice( $argv, 2 );
$da_name     = $argv[1];
$da_is_ajax  = 0 === strpos( $da_name, 'wp_ajax_' );

define( 'WP_ADMIN', true );
define( 'DOING_AJAX', $da_is_ajax );
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/wp-admin/';

// WordPress takes hooks set before it starts. This one switches the plugin on.
$wp_filter = array(
	'pre_option_active_plugins' => array(
		10 => array(
			array(
				'function'      => function () {
					return array( 'draw-attention/draw-attention.php' );
				},
				'accepted_args' => 0,
			),
		),
	),
);
require dirname( __DIR__, 3 ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$da_handler = ( require __DIR__ . '/handlers.php' )[ $da_name ];
$da_code    = 200;
$da_body    = '';
$da_running = null;

// A refusal ends the request, not this script.
$da_refuse = function () {
	return function ( $message, $title = '', $args = array() ) {
		status_header( empty( $args['response'] ) ? 200 : $args['response'] );
		throw new RuntimeException( 'wp_die' );
	};
};
add_filter( 'wp_die_handler', $da_refuse );
add_filter( 'wp_die_ajax_handler', $da_refuse );
add_filter(
	'status_header',
	function ( $header, $code ) use ( &$da_code ) {
		$da_code = $code;
		return $header;
	},
	10,
	2
);
$da_hooks = $wp_filter;

/**
 * Store an image with a status, then send one request to the plugin as one role.
 */
function da_send_request( $role, $status, $nonce ) {
	global $wpdb, $da_name, $da_handler, $da_is_ajax, $da_code, $da_body, $da_running;

	// Another WordPress that starts meanwhile stores its schedule. At the default level the
	// database then cancels this transaction.
	$wpdb->query( 'SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED' );
	$wpdb->query( 'START TRANSACTION' );
	// Requests start side by side, but store one after the other, so none waits on another's rows.
	$wpdb->query( "SELECT option_id FROM $wpdb->options WHERE option_name = 'siteurl' FOR UPDATE" );
	wp_set_current_user( 1 );
	$id = da_test_image(
		array(
			'post'    => array(
				'post_status'   => 'password' === $status ? 'publish' : $status,
				'post_password' => 'password' === $status ? 'secret' : '',
				'post_date'     => 'future' === $status ? gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) : '',
			),
			'picture' => false,
		)
	);
	set_post_thumbnail( $id, wp_insert_attachment( array( 'post_mime_type' => 'image/png' ), 'old-picture.png' ) );
	$new_picture = wp_insert_attachment( array( 'post_mime_type' => 'image/png' ), 'new-picture.png' );

	$user = 0;
	if ( 'visitor' !== $role ) {
		$user = wp_insert_user(
			array(
				'user_login' => "da-$role",
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);
	}
	wp_set_current_user( $user );

	$_POST = $da_handler['send']( $id, $new_picture );
	if ( 'missing' !== $nonce ) {
		$_POST[ $da_handler['nonce'][1] ] = 'right' === $nonce ? wp_create_nonce( sprintf( $da_handler['nonce'][0], $id ) ) : 'wrong';
	}
	$_POST    = wp_slash( $_POST );
	$_GET     = $_POST;
	$_REQUEST = $_POST;

	$da_code    = 200;
	$da_body    = '';
	$da_running = array( "$role/$status/$nonce", $id, $new_picture );
	ob_start(
		function ( $output ) use ( &$da_body ) {
			$da_body .= $output;
			return '';
		}
	);

	// A forged request may cause a PHP warning. An honest one may not.
	error_reporting( in_array( $role, $da_handler['allowed'], true ) && 'right' === $nonce ? -1 : 0 );
	try {
		if ( $da_is_ajax ) {
			do_action( $user ? $da_name : str_replace( 'wp_ajax_', 'wp_ajax_nopriv_', $da_name ) );
		} else {
			$da_handler['run']( $id );
		}
	} catch ( RuntimeException $refusal ) {
		if ( 'wp_die' !== $refusal->getMessage() ) {
			throw $refusal;
		}
	}
}

/**
 * Print what came of the running request and undo it.
 */
function da_print_result() {
	global $wpdb, $wp_filter, $da_hooks, $da_handler, $da_code, $da_body, $da_running;
	if ( ! $da_running ) {
		return;
	}
	list( $request, $id, $new_picture ) = $da_running;
	while ( ob_get_level() ) {
		ob_end_flush();
	}
	wp_cache_flush();
	if ( ! empty( $GLOBALS['EZSQL_ERROR'] ) ) {
		// Without a RESULT the test fails and shows this.
		echo "\nThe database failed: ", wp_json_encode( $GLOBALS['EZSQL_ERROR'] ), "\n";
		exit( 1 );
	}
	$answer = array(
		'code' => $da_code,
		'body' => $da_body,
	);
	echo "\nRESULT ", wp_json_encode( array( $request, $da_handler['worked']( $id, $new_picture, $answer ), $answer, error_get_last() ), JSON_PARTIAL_OUTPUT_ON_ERROR ), "\n";

	$wpdb->query( 'ROLLBACK' );
	wp_cache_flush();
	$wp_filter  = $da_hooks;
	$da_running = null;
}
register_shutdown_function( 'da_print_result' );

foreach ( $da_requests as $da_request ) {
	da_send_request( ...explode( '/', $da_request ) );
	da_print_result();
}
