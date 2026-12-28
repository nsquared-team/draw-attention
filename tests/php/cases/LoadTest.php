<?php
/**
 * The plugin's files load cleanly, whatever folder PHP runs in.
 */
class LoadTest extends DA_TestCase {

	/**
	 * Start PHP afresh and load the whole plugin, reporting what it says.
	 *
	 * @param string $folder Folder to start in.
	 * @return string[] The PHP messages it caused, or the decoy it loaded.
	 */
	private function load_plugin_from( $folder ) {
		$code    = '
			define( "WP_ADMIN", true );
			$_SERVER["HTTP_HOST"] = "localhost";
			require ' . var_export( ABSPATH . 'wp-load.php', true ) . ';
			// WordPress hides deprecations unless the site is in debug mode.
			error_reporting( -1 );
			DA_Test_Messages::take();
			require_once ' . var_export( DA_PLUGIN_DIR . '/draw-attention.php', true ) . ';
			DrawAttention::get_instance();
			DrawAttention_Admin::get_instance();
			do_action( "init" );
			foreach ( new RegexIterator( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ' . var_export( DA_PLUGIN_DIR . '/public/includes/lib/CMB2/includes', true ) . ' ) ), "/\.php$/" ) as $file ) {
				$classes[] = class_exists( basename( $file, ".php" ) );
			}
			if ( count( array_filter( $classes ) ) < 20 ) {
				die( "CMB2 loaded too few classes to prove anything." );
			}
			echo "RESULT", wp_json_encode( DA_Test_Messages::take() );
		';
		$pipes   = array();
		$process = proc_open(
			array( PHP_BINARY, '-r', $code ),
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes,
			$folder
		);
		$output  = stream_get_contents( $pipes[1] );
		$errors  = stream_get_contents( $pipes[2] );
		proc_close( $process );
		$this->assertStringContainsString( 'RESULT', $output, "The plugin did not finish loading: $output $errors" );
		return json_decode( explode( 'RESULT', $output )[1], true );
	}

	public function test_loading_every_class_causes_no_php_message() {
		$this->assertSame( array(), $this->load_plugin_from( '/' ), 'Loading the plugin causes PHP messages.' );
	}

	/**
	 * A theme or plugin with a file of the same name must not be loaded in our place.
	 */
	public function test_files_of_the_same_name_elsewhere_are_never_loaded() {
		$folder = get_temp_dir() . 'da-decoys-' . wp_generate_password( 8, false );
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( DA_PLUGIN_DIR . '/public/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$name = substr( $file, strlen( DA_PLUGIN_DIR . '/public' ) );
			if ( '.php' !== substr( $name, -4 ) || false !== strpos( $name, '/lib/' ) ) {
				continue;
			}
			wp_mkdir_p( dirname( $folder . $name ) );
			file_put_contents( $folder . $name, '<?php die( "RESULT" . wp_json_encode( array( ' . var_export( $name, true ) . ' ) ) );' );
		}
		$this->assertFileExists( $folder . '/includes/cpt.php' );
		$this->assertSame( array(), $this->load_plugin_from( $folder ), 'The plugin loaded another folder\'s file instead of its own.' );
	}

	/**
	 * PHP before 7.2 has no spl_object_id(), and WordPress still runs there.
	 */
	public function test_cmb2_adds_each_hook_once_on_old_php_too() {
		$class = file_get_contents( DA_PLUGIN_DIR . '/public/includes/lib/CMB2/includes/CMB2_Hookup_Base.php' );
		// In a namespace of its own the class asks this function, not PHP's.
		eval(
			'namespace DA_Old_PHP;
			function function_exists( $name ) { return "spl_object_id" !== $name; }'
			. substr( $class, strlen( '<?php' ) ) .
			'class Hookup extends CMB2_Hookup_Base {
				public function __construct() {}
				public function universal_hooks() {}
			}'
		);
		$hookup = new DA_Old_PHP\Hookup();
		$count  = 0;
		$one    = $this->counter( $count );
		$other  = $this->counter( $count );
		$hookup->once( 'da_test_hook', $one );
		$hookup->once( 'da_test_hook', $one );
		$hookup->once( 'da_test_hook', $other );
		do_action( 'da_test_hook' );
		$this->assertSame( 2, $count );
	}

	private function counter( &$count ) {
		return function () use ( &$count ) {
			++$count;
		};
	}
}
