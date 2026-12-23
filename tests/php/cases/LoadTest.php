<?php
/**
 * The plugin's files load cleanly, whatever folder PHP runs in.
 */
class LoadTest extends DA_TestCase {

	/**
	 * Start PHP afresh and load the whole plugin, reporting what it says.
	 *
	 * @param string $folder Folder to start in.
	 * @return string[] Messages, and the class files that were loaded.
	 */
	private function load_plugin_from( $folder ) {
		$code = '
			define( "WP_ADMIN", true );
			$_SERVER["HTTP_HOST"] = "localhost";
			require ' . var_export( ABSPATH . 'wp-load.php', true ) . ';
			DA_Test_Messages::take();
			require_once ' . var_export( DA_PLUGIN_DIR . '/draw-attention.php', true ) . ';
			DrawAttention::get_instance();
			DrawAttention_Admin::get_instance();
			foreach ( new RegexIterator( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ' . var_export( DA_PLUGIN_DIR . '/public/includes/lib/CMB2/includes', true ) . ' ) ), "/\.php$/" ) as $file ) {
				class_exists( basename( $file, ".php" ) );
			}
			do_action( "init" );
			echo "RESULT", wp_json_encode( array( "messages" => DA_Test_Messages::take(), "decoys" => isset( $GLOBALS["da_decoys"] ) ? $GLOBALS["da_decoys"] : array() ) );
		';
		$pipes   = array();
		$process = proc_open( array( PHP_BINARY, '-d', 'error_reporting=-1', '-r', $code ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, $folder );
		$output  = stream_get_contents( $pipes[1] );
		$errors  = stream_get_contents( $pipes[2] );
		proc_close( $process );
		$this->assertStringContainsString( 'RESULT', $output, "The plugin did not finish loading: $output $errors" );
		return json_decode( explode( 'RESULT', $output )[1], true );
	}

	public function test_loading_every_class_causes_no_php_message() {
		$this->assertSame( array(), $this->load_plugin_from( '/' )['messages'], 'Loading the plugin causes PHP messages.' );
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
			file_put_contents( $folder . $name, '<?php $GLOBALS["da_decoys"][] = ' . var_export( $name, true ) . ';' );
		}
		$this->assertFileExists( $folder . '/includes/cpt.php' );
		$this->assertSame( array(), $this->load_plugin_from( $folder )['decoys'], 'The plugin loaded another folder\'s file instead of its own.' );
	}
}
