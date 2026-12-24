<?php
/**
 * Stored data outlives the plugin's own features: the backup copy, color schemes, switching
 * the plugin off, and a first visit.
 */
class DataTest extends DA_TestCase {

	private function open_edit_screen( $id ) {
		$_GET = array(
			'post'   => $id,
			'action' => 'edit',
		);
		set_current_screen( 'da_image' );
	}

	public function test_the_backup_copy_restores_lost_hotspots() {
		$this->act_as( 'administrator' );
		$id     = da_test_image();
		$fields = $this->edit_form( $id );
		$this->save_form( $id, $fields );
		$saved = $this->stored( $id )['_da_hotspots'];

		// WordPress reads back nothing when a move between servers breaks the stored value.
		update_post_meta( $id, '_da_hotspots', '' );
		$this->open_edit_screen( $id );

		$restored = $this->stored( $id )['_da_hotspots'];
		$this->assertCount( 4, $restored );
		foreach ( $saved as $i => $hotspot ) {
			$this->assertSame( array_filter( $hotspot ), array_filter( $restored[ $i ] ) );
		}
	}

	public function test_opening_the_edit_screen_changes_nothing() {
		$id     = da_test_image( array( 'meta' => array( '_da_hotspots_json' => '[{"title":"Old backup"}]' ) ) );
		$before = $this->stored( $id );
		$this->open_edit_screen( $id );
		$this->assertSame( $before, $this->stored( $id ) );
	}

	public function test_a_color_scheme_changes_colors_and_nothing_else() {
		$id     = da_test_image();
		$before = $this->stored( $id );
		$colors = array(
			'_da_map_highlight_color'   => '#cccccc',
			'_da_map_highlight_opacity' => '0.8',
			'_da_map_border_color'      => '#ffffff',
			'_da_map_border_opacity'    => '0.8',
			'_da_map_border_width'      => '1',
			'_da_map_title_color'       => '#ffffff',
			'_da_map_text_color'        => '#ffffff',
			'_da_map_background_color'  => '#000000',
		);
		DrawAttention_Themes::apply_theme( $id, 'dark' );
		$this->assertEquals( array_merge( $before, $colors ), $this->stored( $id ) );

		$dark = $this->stored( $id );
		DrawAttention_Themes::apply_theme( $id, 'no such scheme' );
		$this->assertSame( $dark, $this->stored( $id ) );
	}

	public function test_a_save_without_the_edit_screen_keeps_the_hotspots() {
		$this->act_as( 'administrator' );
		$id     = da_test_image();
		$before = $this->stored( $id );
		set_current_screen( 'edit-da_image' );
		$_POST = array( 'action' => 'inline-save' );
		cmb2_bootstrap();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Renamed in the list',
			)
		);
		$this->assertSame( $before, $this->stored( $id ) );
	}

	/**
	 * The details request changes a title, a text and nothing about the drawn areas.
	 */
	public function test_the_details_request_keeps_the_hotspots() {
		$this->act_as( 'editor' );
		$id       = da_test_image();
		$before   = $this->stored( $id );
		$_POST    = wp_slash(
			array(
				'_pid'            => $id,
				'_title'          => 'Say "hello" & <b>smile</b>',
				'_content'        => '<strong onclick="x()">Open</strong> daily',
				'_da_coordinates' => '1,2,3,4',
				'ajaxnonce'       => wp_create_nonce( "update-hotspot_$id" ),
			)
		);
		$_REQUEST = $_POST;
		do_action( 'wp_ajax_hotspot_update_custom_fields' );
		$this->assertSame( 'Say "hello" & smile', html_entity_decode( get_post( $id )->post_title ) );
		$this->assertSame( '<strong>Open</strong> daily', get_post( $id )->post_content );
		$this->assertSame( array( '_da_coordinates' => '1,2,3,4' ) + $before, $this->stored( $id ) );
	}

	public function test_an_import_brings_in_every_image_of_the_code_as_a_new_one() {
		$this->act_as( 'administrator' );
		$tool  = DrawAttention::get_instance()->import_export;
		$first = da_test_image();
		$other = da_test_image( array( 'post' => array( 'post_title' => 'Second floor' ) ) );
		$page  = self::factory()->post->create();
		$code  = $tool->get_export_array( array( $first, $other, $page ) );
		$this->assertCount( 2, $code, 'Only interactive images belong in an export.' );

		$_POST  = wp_slash(
			array(
				'action'      => 'import',
				'import_code' => wp_json_encode( $code ),
				'_wpnonce'    => wp_create_nonce( 'da_import_nonce' ),
			)
		);
		$result = $tool->process_import();
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array( 'Floor plan', 'Second floor' ), array_column( $result['imported'], 'post_title' ) );
		$this->assertSame( array(), array_intersect( array( $first, $other ), array_column( $result['imported'], 'ID' ) ) );
	}

	public function test_import_code_that_is_not_ours_stores_nothing() {
		$this->act_as( 'administrator' );
		$before = wp_count_posts( 'da_image' );
		$_POST  = array(
			'action'      => 'import',
			'import_code' => 'not an export',
			'_wpnonce'    => wp_create_nonce( 'da_import_nonce' ),
		);
		$this->assertFalse( DrawAttention::get_instance()->import_export->process_import() );
		$this->assertEquals( $before, wp_count_posts( 'da_image' ) );
	}

	/**
	 * "Draw Attention" in the menu opens the image, and makes the first one.
	 */
	public function test_the_menu_opens_the_newest_image_and_makes_only_the_first() {
		$this->act_as( 'editor' );
		$GLOBALS['pagenow'] = 'edit.php';
		$_GET               = array( 'post_type' => 'da_image' );
		$address            = null;
		add_filter(
			'wp_redirect',
			function ( $location ) use ( &$address ) {
				$address = $location;
				// The plugin stops PHP once WordPress has redirected.
				throw new RuntimeException( 'redirected' );
			}
		);
		$visit = function () {
			try {
				DrawAttention_Admin::get_instance()->admin_init();
			} catch ( RuntimeException $redirected ) {
				return;
			}
		};

		$visit();
		$images = get_posts( 'post_type=da_image&post_status=any&fields=ids' );
		$this->assertCount( 1, $images );
		$this->assertStringContainsString( "post={$images[0]}&", $address );
		$this->assertSame( '#3CA2A2', get_post_meta( $images[0], '_da_map_highlight_color', true ) );

		$newest = da_test_image();
		$before = $this->stored( $newest );
		$visit();
		$this->assertStringContainsString( "post=$newest&", $address );
		$this->assertCount( 2, get_posts( 'post_type=da_image&post_status=any&fields=ids' ) );
		$this->assertSame( $before, $this->stored( $newest ) );
	}
}
