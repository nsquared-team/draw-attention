<?php
/**
 * Starts WordPress's own test library with the built plugin loaded, as wp-admin loads it.
 */

$da_library = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', __DIR__ . '/vendor/yoast/phpunit-polyfills' );
define( 'DA_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/plugins/draw-attention' );

require_once $da_library . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		// PHP looks a bare include up in the working folder first, so start somewhere else.
		chdir( '/' );
		require DA_PLUGIN_DIR . '/draw-attention.php';
		// The plugin loads this only inside wp-admin.
		require_once DA_PLUGIN_DIR . '/admin/class-drawattention-admin.php';
		add_action( 'plugins_loaded', array( 'DrawAttention_Admin', 'get_instance' ) );
	}
);

require $da_library . '/includes/bootstrap.php';
require __DIR__ . '/class-da-testcase.php';

// Show deprecations too, whatever the site's debug setting says.
error_reporting( -1 );
