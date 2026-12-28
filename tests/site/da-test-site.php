<?php
/**
 * Plugin Name: Draw Attention test site
 * Description: Turns a throwaway WordPress into the site the tests drive. Never install it on a real site: it logs anyone in.
 *
 * It does this:
 *  - collects every PHP message Draw Attention causes, so a test can fail on it;
 *  - lets the browser tests build and clear the sample site over HTTP;
 *  - logs in whoever an address names, and causes a PHP warning when an address asks for one;
 *  - serves a page with nothing on it but the plugin's output, for screenshots.
 */

require_once WP_CONTENT_DIR . '/da-tests/site/sample.php';

/**
 * PHP messages caused by Draw Attention, across requests.
 */
class DA_Test_Messages {
	/**
	 * Where the messages wait for the test that asks for them.
	 *
	 * @return string
	 */
	private static function file() {
		return WP_CONTENT_DIR . '/uploads/da-php-messages.log';
	}

	/**
	 * Keep a message when Draw Attention caused it.
	 *
	 * The culprit is the nearest file outside WordPress itself, so a warning raised
	 * inside a core function counts when the plugin called it wrongly.
	 *
	 * @param int    $level   PHP error level.
	 * @param string $message Message.
	 * @param string $file    File that raised it.
	 * @param int    $line    Line that raised it.
	 * @return bool False, so PHP still logs it.
	 */
	public static function collect( $level, $message, $file = '', $line = 0 ) {
		if ( ! ( error_reporting() & $level ) ) {
			return false;
		}
		$frames = __FILE__ === $file ? array() : array( compact( 'file', 'line' ) );
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			if ( isset( $frame['file'] ) && __FILE__ !== $frame['file'] ) {
				$frames[] = $frame;
			}
		}
		foreach ( $frames as $frame ) {
			$path = wp_normalize_path( $frame['file'] );
			if ( false !== strpos( $path, '/wp-includes/' ) || false !== strpos( $path, '/wp-admin/' ) ) {
				continue;
			}
			if ( false !== strpos( $path, '/plugins/draw-attention/' ) ) {
				self::add( $message . ' in ' . substr( $path, strpos( $path, '/plugins/draw-attention/' ) + 9 ) . ':' . $frame['line'] );
			}
			break;
		}
		return false;
	}

	/**
	 * Keep a fatal error, which no error handler sees.
	 */
	public static function collect_fatal() {
		$error = error_get_last();
		if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) && false !== strpos( $error['message'] . $error['file'], '/draw-attention/' ) ) {
			self::add( 'Fatal: ' . $error['message'] );
		}
	}

	/**
	 * Store one message.
	 *
	 * @param string $message Message.
	 */
	private static function add( $message ) {
		file_put_contents( self::file(), wp_json_encode( $message ) . "\n", FILE_APPEND | LOCK_EX );
	}

	/**
	 * Hand over the messages collected so far and start again.
	 *
	 * @return string[]
	 */
	public static function take() {
		$file = self::file();
		if ( ! file_exists( $file ) ) {
			return array();
		}
		$messages = array_map( 'json_decode', file( $file, FILE_IGNORE_NEW_LINES ) );
		unlink( $file );
		return array_values( array_unique( $messages ) );
	}
}
set_error_handler( array( 'DA_Test_Messages', 'collect' ) );
register_shutdown_function( array( 'DA_Test_Messages', 'collect_fatal' ) );

/**
 * What the browser tests may ask of the site.
 */
add_action(
	'rest_api_init',
	function () {
		$routes = array(
			'messages' => function () {
				return DA_Test_Messages::take();
			},
			'beside'   => function ( $request ) {
				return do_shortcode( $request['content'] ) !== $request['content'];
			},
			'reset'    => function () {
				$posts = get_posts(
					array(
						'post_type'   => array( 'da_image', 'page', 'post', 'attachment' ),
						'post_status' => array( 'any', 'trash', 'auto-draft' ),
						'numberposts' => -1,
						'fields'      => 'ids',
					)
				);
				foreach ( $posts as $id ) {
					'attachment' === get_post_type( $id ) ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true );
				}
				update_option( 'da_legacy_visible_images', array() );
				DA_Test_Messages::take();
				return true;
			},
			'image'    => function ( $request ) {
				$id = da_test_image( $request->get_json_params() );
				return array(
					'id'   => $id,
					'edit' => admin_url( "post.php?post=$id&action=edit" ),
					'view' => get_permalink( $id ),
				);
			},
			'page'     => function ( $request ) {
				// Typed by the administrator, whose HTML WordPress keeps, or by a contributor.
				$author = $request['by'] ? get_user_by( 'login', $request['by'] ) : get_user_by( 'login', 'admin' );
				wp_set_current_user(
					$author ? $author->ID : wp_insert_user(
						array(
							'user_login' => $request['by'],
							'user_pass'  => wp_generate_password(),
							'role'       => $request['by'],
						)
					)
				);
				kses_init();
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => 'page',
							'post_status'  => 'publish',
							'post_title'   => 'Visit us',
							'post_content' => $request['content'],
							'post_author'  => get_current_user_id(),
						)
					)
				);
				return array(
					'id'   => $id,
					'url'  => get_permalink( $id ),
					'bare' => add_query_arg( 'da_bare', 1, get_permalink( $id ) ),
				);
			},
			'meta'     => function ( $request ) {
				$meta = array_map(
					function ( $values ) {
						return maybe_unserialize( $values[0] );
					},
					get_post_meta( (int) $request['id'] )
				);
				// JavaScript would sort hotspots by their keys, and their order is what counts.
				$meta['_da_hotspots'] = array_values( (array) $meta['_da_hotspots'] );
				return $meta;
			},
		);
		foreach ( $routes as $name => $callback ) {
			register_rest_route(
				'da-test/v1',
				"/$name",
				array(
					'methods'             => 'POST',
					'callback'            => $callback,
					'permission_callback' => '__return_true',
				)
			);
		}
	}
);

/**
 * Log in as the named user and go to the given address.
 */
add_action(
	'init',
	function () {
		if ( empty( $_GET['da_login'] ) ) {
			return;
		}
		wp_set_auth_cookie( get_user_by( 'login', sanitize_user( wp_unslash( $_GET['da_login'] ) ) )->ID );
		wp_safe_redirect( isset( $_GET['to'] ) ? wp_unslash( $_GET['to'] ) : admin_url() );
		exit;
	}
);

/**
 * A warning in the middle of the plugin's work, to prove that a test sees it.
 */
add_filter(
	'da_render_hotspots',
	function ( $hotspots ) {
		if ( isset( $_GET['da_warning'] ) ) {
			trigger_error( 'planted', E_USER_WARNING );
		}
		return $hotspots;
	}
);

/**
 * A page with no theme, so a screenshot shows only what the plugin draws.
 */
add_filter(
	'template_include',
	function ( $template ) {
		return isset( $_GET['da_bare'] ) ? WP_CONTENT_DIR . '/da-tests/site/bare.php' : $template;
	},
	99
);
add_filter(
	'show_admin_bar',
	function ( $show ) {
		return isset( $_GET['da_bare'] ) ? false : $show;
	}
);
