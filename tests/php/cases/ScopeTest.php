<?php
/**
 * The plugin's files load where its images are, and nowhere else.
 */
class ScopeTest extends DA_TestCase {

	/** The scripts and styles WordPress started with, the block's among them. */
	private $from_the_start;

	public function set_up() {
		parent::set_up();
		$this->act_as( 'administrator' );
		$this->from_the_start = array( wp_scripts(), wp_styles() );
		$this->start_afresh();
	}

	private function start_afresh() {
		$GLOBALS['wp_scripts'] = new WP_Scripts();
		$GLOBALS['wp_styles']  = new WP_Styles();
	}

	public function tear_down() {
		list( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] ) = $this->from_the_start;
		parent::tear_down();
	}

	/**
	 * The plugin's scripts and styles that a page would load.
	 */
	private function our_files() {
		$files = array();
		foreach ( array( wp_scripts(), wp_styles() ) as $queue ) {
			$queue->all_deps( $queue->queue );
			foreach ( $queue->to_do as $handle ) {
				$source = (string) $queue->registered[ $handle ]->src;
				if ( false !== strpos( $source, '/plugins/draw-attention/' ) ) {
					$files[] = basename( $source );
				}
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * Open an admin screen the way WordPress does.
	 *
	 * @return string What the plugins print at its foot.
	 */
	private function open_admin_screen( $screen, $hook, $post_type ) {
		$GLOBALS['pagenow'] = $hook;
		$GLOBALS['post']    = self::factory()->post->create_and_get( array( 'post_type' => $post_type ) );
		set_current_screen( $screen );
		// WordPress knows some scripts only when it starts on an admin screen.
		$this->start_afresh();
		if ( 'da_image' === $post_type ) {
			cmb2_bootstrap();
			// CMB2 asks for this once per PHP process, and an earlier test may have used that up.
			add_action( 'admin_footer', array( 'CMB2_JS', 'enqueue' ), 8 );
		}
		do_action( 'admin_enqueue_scripts', $hook );
		return $this->printed_by(
			function () use ( $post_type ) {
				do_action( 'add_meta_boxes', $post_type, $GLOBALS['post'] );
				do_action( 'admin_footer', '' );
			}
		);
	}

	public function other_screens() {
		return array(
			'dashboard'      => array( 'dashboard', 'index.php', 'post' ),
			'posts'          => array( 'edit-post', 'edit.php', 'post' ),
			'a post'         => array( 'post', 'post.php', 'post' ),
			'a new page'     => array( 'page', 'post-new.php', 'page' ),
			'media'          => array( 'upload', 'upload.php', 'attachment' ),
			'plugins'        => array( 'plugins', 'plugins.php', 'post' ),
			'widgets'        => array( 'widgets', 'widgets.php', 'post' ),
			'menus'          => array( 'nav-menus', 'nav-menus.php', 'post' ),
			'users'          => array( 'users', 'users.php', 'post' ),
			'settings'       => array( 'options-general', 'options-general.php', 'post' ),
			'another plugin' => array( 'toplevel_page_other', 'toplevel_page_other', 'post' ),
		);
	}

	/**
	 * @dataProvider other_screens
	 */
	public function test_other_admin_screens_load_nothing_of_ours( $screen, $hook, $post_type ) {
		$printed = $this->open_admin_screen( $screen, $hook, $post_type );
		$this->assertSame( array(), $this->our_files(), 'Our files load on another screen.' );
		$this->assertStringNotContainsString( '_news_letter_modal', $printed, 'Our newsletter box shows on another screen.' );
		foreach ( $GLOBALS['wp_meta_boxes'][ $screen ] ?? array() as $context ) {
			foreach ( array_merge( ...array_values( $context ) ) as $id => $box ) {
				$this->assertDoesNotMatchRegularExpression( '/^(da_|DrawAttention|drag_to_upload)/', $id );
			}
		}
	}

	public function test_the_image_screen_loads_what_the_editor_needs() {
		$printed = $this->open_admin_screen( 'da_image', 'post.php', 'da_image' );
		$files   = $this->our_files();
		foreach ( array( 'leaflet.js', 'leaflet.draw.js', 'admin.js', 'admin.css', 'drag-drop-uploader.js', 'drag-drop-uploader.css', 'custom-meta-box-styles.css', 'news-letter.js' ) as $file ) {
			$this->assertContains( $file, $files );
		}
		$this->assertSame( 1, substr_count( $printed, "id='_news_letter_modal'" ) );
		$boxes = array();
		foreach ( $GLOBALS['wp_meta_boxes']['da_image'] as $context ) {
			$boxes = array_merge( $boxes, array_keys( array_filter( array_merge( ...array_values( $context ) ) ) ) );
		}
		foreach ( array( 'drag_to_upload', 'da_shortcode', 'da_theme_pack', 'DrawAttention_Newsletter' ) as $box ) {
			$this->assertContains( $box, $boxes );
		}
		$this->assertNotContains( 'postimagediv', $boxes, 'WordPress\'s own picture box is back beside ours.' );
	}

	/**
	 * Every file the plugin asks a browser for is in the plugin.
	 */
	public function test_every_file_we_load_exists() {
		$this->open_admin_screen( 'da_image', 'post.php', 'da_image' );
		do_action( 'wp_enqueue_scripts' );
		$checked = array();
		$queues  = array_merge( $this->from_the_start, array( wp_scripts(), wp_styles() ) );
		foreach ( array_merge( ...array_map( 'array_values', array_column( $queues, 'registered' ) ) ) as $file ) {
			$place = strpos( (string) $file->src, '/plugins/draw-attention/' );
			if ( $place ) {
				$this->assertFileExists( WP_PLUGIN_DIR . substr( $file->src, $place + 8 ) );
				$checked[] = basename( $file->src );
			}
		}
		$this->assertGreaterThan( 10, count( $checked ) );
		$this->assertContains( 'draw-attention-block.js', $checked );
	}

	public function test_a_page_loads_our_files_only_with_an_image_on_it() {
		da_test_image();
		set_current_screen( 'front' );
		do_action( 'wp_enqueue_scripts' );
		$this->assertSame( array(), $this->our_files() );

		do_shortcode( '[drawattention]' );
		$this->assertSame( array( 'leaflet.js', 'leaflet.responsive.popup-min.js', 'public.css', 'public.js' ), $this->our_files() );
	}

	public function test_a_site_can_ask_for_our_files_on_every_page() {
		set_current_screen( 'front' );
		add_filter( 'da_enqueue_scripts_everywhere', '__return_true' );
		do_action( 'wp_enqueue_scripts' );
		$this->assertContains( 'public.js', $this->our_files() );
	}

	/**
	 * WordPress 6.9.1 started to complain when a script waits for one that is not there.
	 */
	public function test_only_our_own_missing_script_notice_is_silenced() {
		$notice = 'The script with the handle "%s" was enqueued with dependencies that are not registered: cmb2-scripts.';
		$ours   = sprintf( $notice, DrawAttention::get_instance()->get_plugin_slug() . '-admin-script' );
		$filter = array( DrawAttention_Admin::get_instance(), 'suppress_cmb2_dep_notice' );
		$this->open_admin_screen( 'da_image', 'post.php', 'da_image' );
		$this->assertNotFalse( has_filter( 'doing_it_wrong_trigger_error', $filter ) );
		$this->assertTrue( $filter( true, 'WP_Scripts::add', sprintf( $notice, 'other' ) ) );
		$this->assertTrue( $filter( true, 'other_function', $ours ) );
		$this->assertFalse( $filter( true, 'WP_Scripts::add', $ours ), 'WordPress complains about our own script.' );
	}

	public function test_images_open_in_the_classic_editor() {
		$this->assertFalse( apply_filters( 'gutenberg_can_edit_post_type', true, 'da_image' ) );
		$this->assertTrue( apply_filters( 'gutenberg_can_edit_post_type', true, 'post' ) );
		$this->assertFalse( use_block_editor_for_post_type( 'da_image' ) );
	}
}
