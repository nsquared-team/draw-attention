<?php
/**
 * Only the people who should can read or change an interactive image.
 */
class AccessTest extends DA_TestCase {

	const ROLES = array( 'visitor', 'subscriber', 'contributor', 'author', 'editor', 'administrator' );
	/** Functions that read only the address of a page, and where that page is tested. */
	const READ_AN_ADDRESS = array(
		'admin_init'                             => 'DataTest',
		'load_from_hotspots_json'                => 'DataTest',
		'display_third_party_js_conflict_notice' => 'ConflictTest',
		'disable_third_party_js'                 => 'ConflictTest',
		'shortcode_template.php'                 => 'RenderTest',
		'redirect_pro_link'                      => 'Not tested: it opens our website.',
	);
	const STATUSES        = array( 'publish', 'draft', 'pending', 'private', 'future', 'password' );

	/** What came back for each request, for the message of a failure. */
	private $answers = array();

	/**
	 * Send requests to fresh WordPresses, eight at a time.
	 *
	 * @param string   $handler  Name in handlers.php.
	 * @param string[] $requests Requests as request.php takes them.
	 * @return array<string, string> done or refused, by request.
	 */
	private function send( $handler, $requests ) {
		$results = array();
		while ( $requests ) {
			$running = array();
			foreach ( array_chunk( $requests, (int) ceil( count( $requests ) / 8 ) ) as $share ) {
				$pipes     = array();
				$process   = proc_open( array_merge( array( PHP_BINARY, dirname( __DIR__ ) . '/request.php', $handler ), $share ), array( 1 => array( 'pipe', 'w' ) ), $pipes );
				$running[] = array( $process, $pipes[1] );
			}
			foreach ( $running as list( $process, $pipe ) ) {
				$output = stream_get_contents( $pipe );
				proc_close( $process );
				$this->assertSame( 1, preg_match( '/^RESULT /m', $output ), "$handler gave no result: $output" );
				preg_match_all( '/^RESULT (.*)$/m', $output, $lines );
				foreach ( $lines[1] as $line ) {
					list( $request, $worked )  = json_decode( $line, true );
					$this->answers[ $request ] = $line;
					$results[ $request ]       = $worked ? 'done' : 'refused';
				}
			}
			$requests = array_values( array_diff( $requests, array_keys( $results ) ) );
		}
		return $results;
	}

	public function handlers() {
		foreach ( require dirname( __DIR__ ) . '/handlers.php' as $name => $handler ) {
			yield $name => array( $name, $handler['allowed'] );
		}
	}

	/**
	 * @dataProvider handlers
	 */
	public function test_a_request_works_only_for_the_right_person_with_the_right_nonce( $name, $allowed ) {
		$expected = array();
		foreach ( self::ROLES as $role ) {
			foreach ( self::STATUSES as $status ) {
				foreach ( array( 'right', 'wrong', 'missing' ) as $nonce ) {
					$expected[ "$role/$status/$nonce" ] = 'right' === $nonce && in_array( $role, $allowed, true ) ? 'done' : 'refused';
				}
			}
		}
		$actual = $this->send( $name, array_keys( $expected ) );
		$wrong  = array_diff_assoc( $actual, $expected );
		$this->assertSame( array(), $wrong, "These role/post status/nonce requests to $name went the wrong way.\n" . implode( "\n", array_intersect_key( $this->answers, $wrong ) ) );
		$this->assertCount( count( $expected ), $actual );
	}

	/**
	 * Fails when the plugin gains a way in that handlers.php does not list.
	 */
	public function test_every_handler_in_the_plugin_is_in_the_list() {
		$listed = require dirname( __DIR__ ) . '/handlers.php';
		$reads  = array_merge( ...array_column( $listed, 'reads' ) );

		$found = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $callbacks ) {
			if ( ! preg_match( '/^(wp_ajax_|admin_post_)/', $hook ) ) {
				continue;
			}
			foreach ( array_merge( ...array_values( $callbacks->callbacks ) ) as $callback ) {
				if ( $this->is_ours( $callback['function'] ) ) {
					$found[ str_replace( '_nopriv_', '_', $hook ) ] = true;
				}
			}
		}
		$this->assertNotEmpty( $found );
		$this->assertSame( array(), array_values( array_diff( array_keys( $found ), array_keys( $listed ) ) ), 'These actions have no access test. Add them to tests/php/handlers.php.' );

		foreach ( rest_get_server()->get_routes() as $route => $endpoints ) {
			foreach ( $endpoints as $endpoint ) {
				$this->assertFalse( isset( $endpoint['callback'] ) && $this->is_ours( $endpoint['callback'] ), "The REST route $route has no access test." );
			}
		}

		$this->assertSame( array(), array_values( array_diff( $this->functions_that_read_a_request(), $reads, array_keys( self::READ_AN_ADDRESS ) ) ), 'These functions read a request and have no access test. Add them to tests/php/handlers.php.' );
	}

	/**
	 * Whether a callback is defined in the plugin.
	 */
	private function is_ours( $callback ) {
		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$callback = explode( '::', $callback );
		}
		if ( ! is_callable( $callback ) ) {
			return false;
		}
		$function = is_array( $callback ) ? new ReflectionMethod( $callback[0], $callback[1] ) : new ReflectionFunction( Closure::fromCallable( $callback ) );
		return 0 === strpos( (string) $function->getFileName(), realpath( DA_PLUGIN_DIR ) );
	}

	/**
	 * The plugin's own functions that read a request. The CMB2 library is left
	 * out: it saves through the Update button, which the list holds. So is options.php, a
	 * leftover page that nothing opens.
	 */
	private function functions_that_read_a_request() {
		$found = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( DA_PLUGIN_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( '.php' !== substr( $file, -4 ) || false !== stripos( $file, '/lib/cmb2/' ) || '/views/options.php' === substr( $file, -18 ) ) {
				continue;
			}
			$function = basename( $file );
			$tokens   = token_get_all( file_get_contents( $file ) );
			foreach ( $tokens as $i => $token ) {
				if ( T_FUNCTION === $token[0] && isset( $tokens[ $i + 2 ] ) && T_STRING === $tokens[ $i + 2 ][0] ) {
					$function = $tokens[ $i + 2 ][1];
				} elseif ( T_VARIABLE === $token[0] && in_array( $token[1], array( '$_POST', '$_FILES', '$_GET', '$_REQUEST' ), true ) ) {
					$found[] = $function;
				}
			}
		}
		$this->assertNotEmpty( $found );
		return array_unique( $found );
	}

	/**
	 * Fields count only from someone who may delete others' posts, as in the plugin's other
	 * forms. A site's own role can edit others' posts without that.
	 */
	public function test_the_fields_need_more_than_the_right_to_edit() {
		$this->act_as( 'administrator' );
		$id     = da_test_image();
		$fields = $this->edit_form( $id );
		$before = $this->stored( $id )['_da_map_more_info'];

		$fields['_da_map_more_info'] = 'Changed';
		foreach ( array( 'author', 'editor' ) as $role ) {
			$this->act_as( $role );
			wp_get_current_user()->add_cap( 'edit_others_posts' );
			$this->assertTrue( current_user_can( 'edit_post', $id ) );
			$_POST = wp_slash( $fields );
			foreach ( CMB2_Boxes::get_all() as $box ) {
				$_POST[ $box->nonce() ] = wp_create_nonce( $box->nonce() );
			}
			wp_update_post( array( 'ID' => $id ) );
			$this->assertSame( 'editor' === $role ? 'Changed' : $before, $this->stored( $id )['_da_map_more_info'], "Fields sent by the $role role." );
		}
	}
}
