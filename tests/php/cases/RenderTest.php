<?php
/**
 * What the plugin prints for a visitor's page.
 */
class RenderTest extends DA_TestCase {

	private function hotspots( $change ) {
		return array( 'meta' => array( '_da_hotspots' => array( array_merge( da_test_hotspots()[0], $change ) ) ) );
	}

	private function page() {
		return $this->read_html( do_shortcode( '[drawattention]' ) );
	}

	private function attribute( $page, $path, $name ) {
		$element = $page->query( $path )->item( 0 );
		$this->assertNotNull( $element, "The page has no $path." );
		return $element->getAttribute( $name );
	}

	public function test_every_hotspot_reaches_the_page_with_its_shape_text_and_link() {
		da_test_image();
		$page     = $this->page();
		$hotspots = da_test_hotspots();
		$areas    = $page->query( '//map/area' );
		$this->assertSame( 4, $areas->length );
		foreach ( $hotspots as $i => $hotspot ) {
			$area = $areas->item( $i );
			$this->assertSame( $hotspot['coordinates'], $area->getAttribute( 'coords' ) );
			$this->assertSame( $hotspot['title'], $area->getAttribute( 'title' ) );
			$this->assertSame( $hotspot['title'], $area->getAttribute( 'alt' ) );
			$this->assertSame( 'circle' === $hotspot['shape'] ? 'circle' : 'polygon', $area->getAttribute( 'shape' ) );
			if ( 'url' === $hotspot['action'] ) {
				$this->assertSame( '#tickets', $area->getAttribute( 'href' ) );
				$this->assertSame( 'url-area', $area->getAttribute( 'class' ) );
				continue;
			}
			$info = $page->query( '//*[@id="' . substr( $area->getAttribute( 'href' ), 1 ) . '"]' )->item( 0 );
			$this->assertNotNull( $info, "{$hotspot['title']} has no More Info." );
			$this->assertStringContainsString( wp_strip_all_tags( $hotspot['description'] ), $info->textContent );
		}
		$this->assertSame( 3, $page->query( '//*[contains(@class,"hotspot-info")]' )->length );
	}

	/**
	 * Images made before the plugin had shapes.
	 */
	public function test_a_hotspot_stored_without_a_shape_is_a_polygon() {
		$old = da_test_hotspots()[0];
		unset( $old['shape'] );
		da_test_image( array( 'meta' => array( '_da_hotspots' => array( $old ) ) ) );
		$this->assertSame( 'polygon', $this->attribute( $this->page(), '//area', 'shape' ) );

		$shapes = array();
		add_filter(
			'da_render_hotspots',
			function ( $hotspots ) use ( &$shapes ) {
				$shapes = array_column( $hotspots, 'shape' );
				return $hotspots;
			}
		);
		$this->page();
		$this->assertSame( array( 'polygon' ), $shapes, 'A hotspot without a shape reaches the page without one.' );
	}

	public function test_a_link_opens_in_a_new_window_only_when_asked() {
		$link = array(
			'action'         => 'url',
			'action-url-url' => 'https://example.com/?a=1&b=2',
		);
		da_test_image( $this->hotspots( $link ) );
		$page = $this->page();
		$this->assertSame( 'https://example.com/?a=1&b=2', $this->attribute( $page, '//area', 'href' ) );
		$this->assertSame( '', $this->attribute( $page, '//area', 'target' ) );
		$this->assertStringContainsString( 'links-only', $this->attribute( $page, '//div', 'class' ) );
		$this->assertSame( 0, $page->query( '//*[contains(@class,"hotspots-placeholder")]' )->length );

		da_test_image( $this->hotspots( $link + array( 'action-url-open-in-window' => 'on' ) ) );
		$this->assertSame( '_new', $this->attribute( $this->page(), '//area', 'target' ) );
	}

	public function test_the_detail_image_shows_from_the_library_or_from_an_address() {
		$picture = da_test_picture();
		da_test_image(
			$this->hotspots(
				array(
					'detail_image_id' => $picture,
					'detail_image'    => 'https://example.com/a.png',
				)
			)
		);
		$this->assertStringContainsString( 'da-sample-map', $this->attribute( $this->page(), '//*[@class="hotspot-thumb"]/img', 'src' ) );

		wp_delete_attachment( $picture, true );
		$this->assertSame( 'https://example.com/a.png', $this->attribute( $this->page(), '//*[@class="hotspot-thumb"]/img', 'src' ) );

		da_test_image( $this->hotspots( array( 'detail_image' => 'https://example.com/b.png' ) ) );
		$this->assertSame( 'https://example.com/b.png', $this->attribute( $this->page(), '//*[@class="hotspot-thumb"]/img', 'src' ) );
	}

	public function test_shortcodes_and_video_addresses_work_in_more_info() {
		add_shortcode(
			'da_hours',
			function () {
				return 'Open 9 to 5';
			}
		);
		add_filter(
			'pre_oembed_result',
			function () {
				return '<iframe src="https://example.com/video"></iframe>';
			}
		);
		$change         = $this->hotspots( array( 'description' => "[da_hours]\n\nhttps://www.youtube.com/watch?v=abc\n\nBye" ) );
		$change['meta'] = $change['meta'] + array( '_da_map_more_info' => 'Hours: [da_hours]' );
		da_test_image( $change );
		$page = $this->page();
		$this->assertStringContainsString( 'Open 9 to 5', $page->query( '//*[contains(@class,"hotspot-info")]' )->item( 0 )->textContent );
		$this->assertSame( 1, $page->query( '//*[contains(@class,"hotspot-info")]//iframe' )->length );
		$this->assertStringContainsString( 'Hours: Open 9 to 5', $page->query( '//*[contains(@class,"hotspot-initial")]' )->item( 0 )->textContent );
	}

	public function test_the_image_settings_reach_the_styles() {
		$settings = array(
			'_da_map_highlight_color'    => '#112233',
			'_da_map_highlight_opacity'  => '0.36',
			'_da_map_border_color'       => '#445566',
			'_da_map_border_opacity'     => '0.51',
			'_da_map_border_width'       => '7',
			'_da_map_title_color'        => '#778899',
			'_da_map_text_color'         => '#aabbcc',
			'_da_map_background_color'   => '#ddeeff',
			'_da_image_background_color' => '#010203',
		);
		$id       = da_test_image( array( 'meta' => $settings ) );
		$styles   = preg_replace( '/\s+/', ' ', $this->page()->query( '//style' )->item( 0 )->textContent );
		foreach (
			array(
				"#hotspot-$id .hotspot-default.hotspot-active { fill: #112233; fill-opacity: 0.36; stroke: #445566; stroke-opacity: 0.51; }",
				"#hotspot-$id .hotspot-default { stroke-width: 7; fill: #ffffff; fill-opacity: 0;",
				"#hotspot-$id .leaflet-container { background: #010203 }",
				"#hotspot-$id .hotspots-placeholder { background: #ddeeff; border: 0 #ddeeff solid; color: #aabbcc; }",
				"#hotspot-$id .hotspot-title { color: #778899; }",
			) as $rule
		) {
			$this->assertStringContainsString( $rule, $styles );
		}
	}

	public function test_the_picture_carries_its_size_and_alt_text() {
		// WordPress keeps smaller copies of a picture this big, and hotspots fit only the full one.
		da_test_image( array( 'picture' => array( 1600, 1200 ) ) );
		$this->assertSame( '1600', $this->attribute( $this->page(), '//img', 'width' ), 'The page shows a smaller copy.' );

		$id   = da_test_image( array( 'picture' => array( 640, 480 ) ) );
		$page = $this->page();
		$this->assertSame( '640', $this->attribute( $page, '//img', 'width' ) );
		$this->assertSame( '480', $this->attribute( $page, '//img', 'height' ) );
		$this->assertSame( 'Floor plan of the house', $this->attribute( $page, '//img', 'alt' ) );

		delete_post_meta( get_post_thumbnail_id( $id ), '_wp_attachment_image_alt' );
		$this->assertSame( 'Floor plan', $this->attribute( $this->page(), '//img', 'alt' ) );
	}

	/**
	 * Hotspots are placed on the picture's real pixels, so nothing may swap or delay it.
	 */
	public function test_the_picture_is_kept_from_lazy_loaders_and_resizers() {
		$id   = da_test_image();
		$page = $this->page();
		$this->assertSame( 'eager', $this->attribute( $page, '//img', 'loading' ) );
		$this->assertSame( '1', $this->attribute( $page, '//img', 'data-no-lazy' ) );
		$this->assertStringContainsString( 'skip-lazy', $this->attribute( $page, '//img', 'class' ) );

		$ours = wp_get_attachment_url( get_post_thumbnail_id( $id ) );
		$this->assertTrue( apply_filters( 'jetpack_photon_skip_image', false, $ours, '' ) );
		$this->assertFalse( apply_filters( 'jetpack_photon_skip_image', false, 'https://example.com/other.png', '' ) );
	}

	/**
	 * A visitor never reads that an image is not finished. Its editor does.
	 */
	public function test_an_image_without_hotspots_says_so_to_its_editor_and_not_to_visitors() {
		da_test_image( array( 'meta' => array( '_da_hotspots' => array() ) ) );
		$this->assertStringNotContainsString( '<img', do_shortcode( '[drawattention]' ) );
		$this->assertStringNotContainsString( 'define some clickable areas', do_shortcode( '[drawattention]' ) );
		$this->act_as( 'editor' );
		$this->assertStringContainsString( 'define some clickable areas', do_shortcode( '[drawattention]' ) );
	}

	/**
	 * Feed readers and page builders' own editors run no script, so they get a plain picture.
	 */
	public function test_feeds_and_page_builders_get_a_plain_picture() {
		da_test_image();
		$plain = function ( $where ) {
			$page = $this->page();
			$this->assertSame( 1, $page->query( '//img' )->length, $where );
			$this->assertSame( 0, $page->query( '//map | //style | //script' )->length, "$where gets more than a picture." );
		};
		$this->go_to( get_feed_link() );
		$plain( 'A feed' );
		$this->go_to( home_url() );
		foreach ( array( array( 'fl_builder' => '1' ), array( 'elementor-preview' => '5' ), array( 'action' => 'elementor' ) ) as $address ) {
			$_GET = $address;
			$plain( key( $address ) );
		}
		$_GET = array();
		$this->assertSame( 1, $this->page()->query( '//map' )->length );
	}

	/**
	 * A theme can hold its own copy of the image's page.
	 */
	public function test_a_theme_can_replace_the_page_template() {
		$own = function () {
			return '/theme/single-da_image.php';
		};
		add_filter( 'drawattention_locate_template', $own );
		$this->assertSame( '/theme/single-da_image.php', DrawAttention::locate_template( 'single-da_image.php' ) );
		remove_filter( 'drawattention_locate_template', $own );
		$this->assertFileExists( DrawAttention::locate_template( 'single-da_image.php' ) );
		$this->go_to( home_url() );
		$this->assertSame( 'theme.php', apply_filters( 'template_include', 'theme.php' ) );
	}

	/**
	 * A page once ran far too many queries.
	 */
	public function test_more_hotspots_cost_no_more_database_queries() {
		$queries_for = function ( $hotspots ) {
			da_test_image( array( 'meta' => array( '_da_hotspots' => $hotspots ) ) );
			wp_cache_flush();
			$before = get_num_queries();
			do_shortcode( '[drawattention]' );
			return get_num_queries() - $before;
		};
		$one         = $queries_for( array( da_test_hotspots()[0] ) );
		$this->assertLessThanOrEqual( 12, $one, 'One image needs too many queries.' );
		$this->assertSame( $one, $queries_for( array_fill( 0, 40, da_test_hotspots()[0] ) ) );
	}
}
