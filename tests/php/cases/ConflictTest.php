<?php
/**
 * Draw Attention keeps working beside the plugins that once broke it.
 */
class ConflictTest extends DA_TestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once dirname( __DIR__ ) . '/stand-ins.php';
	}

	public function set_up() {
		parent::set_up();
		$this->act_as( 'administrator' );
	}

	private function enqueue_on_the_image_screen( $callback = null ) {
		$GLOBALS['post'] = get_post( da_test_image() );
		set_current_screen( 'da_image' );
		if ( $callback ) {
			add_action( 'admin_enqueue_scripts', $callback );
		}
		do_action( 'admin_enqueue_scripts', 'post.php' );
	}

	public function test_responsive_image_maps_leaves_our_image_alone() {
		add_action( 'wp_enqueue_scripts', 'pn_rim_enqueue_scripts' );
		add_action( 'wp_head', 'pn_rim_header_scripts' );
		da_disable_rim_plugin();
		set_current_screen( 'front' );
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_script_is( 'jQuery.rwd_image_maps', 'enqueued' ), 'Responsive Image Maps still loads its script beside ours.' );
		$this->assertFalse( has_action( 'wp_head', 'pn_rim_header_scripts' ), 'Responsive Image Maps still takes over our image.' );
		$this->assertNotFalse( has_action( 'init', 'da_disable_rim_plugin' ) );
	}

	public function test_wp_mapit_brings_no_second_leaflet_to_our_editor() {
		$this->enqueue_on_the_image_screen( 'wp_mapit_init' );
		$this->assertFalse( wp_script_is( 'wp-mapit-leaflet-js', 'enqueued' ) );
	}

	public function test_wp_mapit_keeps_its_leaflet_on_its_own_screens() {
		$GLOBALS['post'] = self::factory()->post->create_and_get();
		set_current_screen( 'post' );
		add_action( 'admin_enqueue_scripts', 'wp_mapit_init' );
		do_action( 'admin_enqueue_scripts', 'post.php' );
		$this->assertTrue( wp_script_is( 'wp-mapit-leaflet-js', 'enqueued' ) );
	}

	public function test_mainwp_keeps_script_versions_on() {
		update_option(
			'mainwp_security',
			array(
				'scripts_version' => true,
				'styles_version'  => true,
				'php_reporting'   => true,
			)
		);
		DrawAttention_Admin::get_instance()->fix_mainwp_conflict();
		$this->assertSame(
			array(
				'scripts_version' => false,
				'styles_version'  => false,
				'php_reporting'   => true,
			),
			get_option( 'mainwp_security' )
		);
	}

	/**
	 * MainWP stores no option until it connects. Writing into nothing stopped wp-admin.
	 */
	public function test_mainwp_without_settings_is_left_alone() {
		foreach ( array( false, '' ) as $nothing ) {
			update_option( 'mainwp_security', $nothing );
			DrawAttention_Admin::get_instance()->fix_mainwp_conflict();
			$this->assertSame( $nothing, get_option( 'mainwp_security' ), 'MainWP without settings was written to.' );
		}
	}

	/**
	 * Conditional Featured Image leaves false where WordPress's picture box was, and
	 * WordPress then draws an empty box over ours.
	 */
	public function test_conditional_featured_image_leaves_no_broken_box() {
		global $wp_meta_boxes, $drag_drop_featured_image_map;
		$wp_meta_boxes['da_image']['side']['low']['postimagediv'] = false;
		set_current_screen( 'da_image' );
		$drag_drop_featured_image_map->toggle_meta_box_functionality();
		$this->assertArrayNotHasKey( 'postimagediv', $wp_meta_boxes['da_image']['side']['low'] ?? array(), 'An empty picture box covers ours.' );
		$this->assertArrayHasKey( 'drag_to_upload', $wp_meta_boxes['da_image']['side']['default'] );
	}

	public function test_wpml_shows_the_image_of_the_visitors_language() {
		$french = da_test_image( array( 'post' => array( 'post_title' => 'Plan' ) ) );
		da_test_image();
		add_filter(
			'da_test_translation',
			function () use ( $french ) {
				return $french;
			}
		);
		$this->assertStringContainsString( "id=\"hotspot-$french\"", do_shortcode( '[drawattention]' ) );
	}

	/**
	 * Beaver Builder's module and its list of images.
	 */
	public function test_beaver_builder_offers_the_image() {
		$id     = da_test_image( array( 'post' => array( 'post_title' => 'Ground floor' ) ) );
		$select = $this->printed_by(
			function () {
				do_action( 'fl_builder_control_select-img', 'da_img', '', array() );
			}
		);
		$option = $this->read_html( $select )->query( '//select[@name="da_img"]/option' )->item( 0 );
		$this->assertNotNull( $option, 'Beaver Builder offers no Draw Attention image.' );
		$this->assertSame( (string) $id, $option->getAttribute( 'value' ) );
		$this->assertSame( 'Ground floor', $option->textContent );
	}

	public function test_bigcommerce_products_show_in_more_info() {
		$product = self::factory()->post->create();
		$plain   = da_test_hotspots()[0];
		da_test_image(
			array(
				'meta' => array(
					'_da_hotspots' => array(
						array(
							'action'                        => 'bigcommerce',
							'action-bigcommerce-product-id' => $product,
						) + $plain,
						array(
							'action'                        => 'bigcommerce',
							'action-bigcommerce-product-id' => 999999,
						) + $plain,
						$plain,
					),
				),
			)
		);
		$page  = $this->read_html( do_shortcode( '[drawattention]' ) );
		$infos = $page->query( '//*[contains(@class,"hotspot-info")]' );
		$this->assertSame( 3, $infos->length );
		$this->assertSame( "https://example.com/product-$product.png", $page->query( './/img', $infos->item( 0 ) )->item( 0 )->getAttribute( 'src' ) );
		$this->assertSame( '', trim( $infos->item( 1 )->textContent ), 'A deleted product shows nothing.' );
		$this->assertStringContainsString( 'Kitchen', $infos->item( 2 )->textContent );

		$fields = apply_filters( 'da_hotspot_area_group_details', array( 'fields' => array( array( 'fields' => array( 'action' => array( 'options' => array() ) ) ) ) ) );
		$this->assertSame( array( 'bigcommerce', 'url' ), array_keys( $fields['fields'][0]['fields']['action']['options'] ) );
	}

	/**
	 * The switch that turns other plugins' scripts off on our screen, for a stuck owner.
	 */
	public function test_other_scripts_stop_on_our_screen_only_when_switched_off() {
		$other = function () {
			wp_enqueue_script( 'another-plugin', 'https://example.com/a.js', array(), '1', false );
		};
		$this->enqueue_on_the_image_screen( $other );
		$this->assertTrue( wp_script_is( 'another-plugin', 'enqueued' ) );

		$_GET['da_disable_third_party_js'] = '1';
		$notice                            = $this->printed_by( array( DrawAttention_Admin::get_instance(), 'display_third_party_js_conflict_notice' ) );
		$this->assertStringContainsString( '3rd party scripts disabled', $notice );
		$_GET = array();
		wp_dequeue_script( 'another-plugin' );
		$this->enqueue_on_the_image_screen( $other );
		$this->assertFalse( wp_script_is( 'another-plugin', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'dgd_uploaderScript', 'enqueued' ) );

		$_GET['da_enable_third_party_js'] = '1';
		DrawAttention_Admin::get_instance()->display_third_party_js_conflict_notice();
		$_GET = array();
		$this->enqueue_on_the_image_screen( $other );
		$this->assertTrue( wp_script_is( 'another-plugin', 'enqueued' ) );
	}

	public function test_yoast_adds_no_box_to_an_image() {
		add_meta_box( 'wpseo_meta', 'Yoast SEO', '__return_true', 'da_image', 'normal' );
		DrawAttention_Admin::get_instance()->remove_wp_seo_meta_box();
		$this->assertEmpty( $GLOBALS['wp_meta_boxes']['da_image']['normal']['default']['wpseo_meta'] );
	}

	/**
	 * CMB2 comes with many plugins. Ours must load its files from our folder on our screen.
	 */
	public function test_cmb2_loads_our_copy_on_our_screen() {
		set_current_screen( 'da_image' );
		$this->assertStringContainsString( '/draw-attention/public/includes/lib/CMB2/', apply_filters( 'cmb2_meta_box_url', 'https://example.com/other/CMB2/' ) );
		set_current_screen( 'page' );
		$this->assertSame( 'https://example.com/other/CMB2/', apply_filters( 'cmb2_meta_box_url', 'https://example.com/other/CMB2/' ) );
	}
}
