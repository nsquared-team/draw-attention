<?php
/**
 * What an owner types stays as typed, however often it is saved or moved.
 */
class RoundTripTest extends DA_TestCase {

	public function set_up() {
		parent::set_up();
		$this->act_as( 'administrator' );
	}

	/**
	 * Every shared value.
	 */
	public function values() {
		foreach ( array( 'text', 'html' ) as $kind ) {
			foreach ( da_test_values( $kind ) as $name => $value ) {
				yield "$kind: $name" => array( $kind, $value );
			}
		}
	}

	/**
	 * Text a save keeps and a copy to another site loses today. The fix moves it to "text".
	 */
	public function values_only_a_save_keeps() {
		foreach ( da_test_values( 'text a copy loses' ) as $name => $value ) {
			yield $name => array( 'text', $value );
		}
	}

	/**
	 * @dataProvider values
	 * @dataProvider values_only_a_save_keeps
	 */
	public function test_text_stays_as_typed_when_saved_twice( $kind, $value ) {
		$id     = da_test_image();
		$fields = $this->edit_form( $id );
		if ( 'text' === $kind ) {
			$fields['_da_hotspots'][0]['title'] = $value;
		}
		$fields['_da_hotspots'][0]['description'] = $value;
		$fields['_da_map_more_info']              = $value;
		$this->save_form( $id, $fields );
		$once = $this->stored( $id );

		$hotspot = $once['_da_hotspots'][0];
		$this->assertSame( $this->meaning( $value ), $this->meaning( $hotspot['description'] ?? '' ), 'The Description changed.' );
		$this->assertSame( $this->meaning( $value ), $this->meaning( $once['_da_map_more_info'] ?? '' ), 'The Default More Info changed.' );
		if ( 'text' === $kind ) {
			$this->assertSame( $this->meaning( trim( $value ) ), $this->meaning( $hotspot['title'] ?? '' ), 'The Title changed.' );
		}

		$this->save_form( $id, $this->edit_form( $id ) );
		$twice = $this->stored( $id );
		// The backup copy has a test of its own, in DataTest.
		unset( $once['_da_hotspots_json'], $twice['_da_hotspots_json'] );
		$this->assertSame( $this->meaning( $once ), $this->meaning( $twice ), 'The second save changed what the first one stored.' );
	}

	/**
	 * Only one save: a second one loses it today. The fix moves it to the shared values.
	 */
	public function test_a_backslash_stays_as_typed() {
		$id                                       = da_test_image();
		$value                                    = '<p>Look in C:\\Temp</p>';
		$fields                                   = $this->edit_form( $id );
		$fields['_da_hotspots'][0]['description'] = $value;
		$fields['_da_map_more_info']              = $value;
		$this->save_form( $id, $fields );
		$stored = $this->stored( $id );
		$this->assertSame( $value, $stored['_da_hotspots'][0]['description'], 'The Description changed.' );
		$this->assertSame( $value, $stored['_da_map_more_info'], 'The Default More Info changed.' );
	}

	/**
	 * A setting for every field, unlike the sample and the defaults.
	 */
	public function test_every_setting_survives_a_save() {
		$id     = da_test_image();
		$fields = $this->edit_form( $id );
		$change = array(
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
		foreach ( $change as $name => $value ) {
			$this->assertArrayHasKey( $name, $fields, 'The edit screen lost a setting.' );
		}
		$more_info = array(
			'title'           => 'Library',
			'coordinates'     => '1,2,3,4,5,6',
			'shape'           => 'circle',
			'action'          => '',
			'description'     => 'Quiet, please.',
			'detail_image'    => 'https://example.com/books.png',
			'detail_image_id' => '12',
		);
		$link      = array(
			'title'                     => 'Shop',
			'coordinates'               => '7,8,9,10,11,12',
			'shape'                     => 'rect',
			'action'                    => 'url',
			'action-url-url'            => 'https://example.com/shop?a=1&b=2#top',
			'action-url-open-in-window' => 'on',
		);
		foreach ( array_keys( $more_info + $link ) as $name ) {
			if ( 'action-url-open-in-window' !== $name ) {
				$this->assertArrayHasKey( $name, $fields['_da_hotspots'][0], 'The edit screen lost a hotspot field.' );
			}
		}
		$this->save_form( $id, array_merge( $fields, $change, array( '_da_hotspots' => array( $more_info, $link ) ) ) );
		$stored = $this->stored( $id );
		unset( $stored['_da_hotspots_json'] );
		$this->assertEquals( $change, array_intersect_key( $stored, $change ) );
		$this->assertCount( 2, $stored['_da_hotspots'] );
		$this->assertEquals( $more_info, array_intersect_key( $stored['_da_hotspots'][0], $more_info ) + array( 'action' => '' ) );
		$this->assertEquals( $link, array_intersect_key( $stored['_da_hotspots'][1], $link ) );

		$this->save_form( $id, $this->edit_form( $id ) );
		$again = $this->stored( $id );
		unset( $again['_da_hotspots_json'] );
		$this->assertSame( $this->meaning( $stored ), $this->meaning( $again ), 'The second save changed a setting.' );
	}

	/**
	 * An owner moves a hotspot up and saves. Each keeps its own text and shape.
	 */
	public function test_hotspots_keep_their_own_text_when_reordered_or_removed() {
		$id     = da_test_image();
		$before = $this->stored( $id )['_da_hotspots'];
		$fields = $this->edit_form( $id );

		$fields['_da_hotspots'] = array_reverse( $fields['_da_hotspots'] );
		unset( $fields['_da_hotspots'][1] );
		$this->save_form( $id, $fields );

		$after = $this->stored( $id )['_da_hotspots'];
		$this->assertSame( array( 'Tickets', 'Garden', 'Kitchen' ), array_column( $after, 'title' ) );
		$this->assertSame( array( $before[3]['coordinates'], $before[1]['coordinates'], $before[0]['coordinates'] ), array_column( $after, 'coordinates' ) );
		$this->assertSame( $before[0]['description'], $after[2]['description'] );
		$this->assertSame( '#tickets', $after[0]['action-url-url'] );
	}

	/**
	 * @dataProvider values
	 */
	public function test_a_copy_on_another_site_is_the_same( $kind, $value ) {
		$id                                       = da_test_image();
		$fields                                   = $this->edit_form( $id );
		$fields['_da_hotspots'][0]['description'] = $value;
		$fields['_da_map_more_info']              = $value;
		if ( 'text' === $kind ) {
			$fields['_da_hotspots'][0]['title'] = $value;
			$fields['post_title']               = $value;
		}
		$this->save_form( $id, $fields );

		$copy = $this->copy_through_the_forms( $id );
		$this->assertNotSame( $id, $copy );
		$this->assertSame( $this->meaning( get_post( $id )->post_title ), $this->meaning( get_post( $copy )->post_title ) );
		$original = $this->stored( $id );
		$copied   = $this->stored( $copy );
		unset( $original['_da_hotspots_json'], $copied['_da_hotspots_json'] );
		$this->assertSame( $this->meaning( $original ), $this->meaning( $copied ) );
	}

	/**
	 * Export an image, paste the code in the Import box and press Import.
	 *
	 * @return int The new image.
	 */
	private function copy_through_the_forms( $id ) {
		$screen = array( DrawAttention::get_instance()->import_export, 'output_import_export_page' );
		$_POST  = array(
			'action'     => 'export',
			'export_ids' => array( (string) $id ),
			'_wpnonce'   => wp_create_nonce( 'da_export_nonce' ),
		);
		preg_match_all( '#<textarea[^>]*>(.*?)</textarea>#s', $this->printed_by( $screen ), $boxes );
		$code  = html_entity_decode( end( $boxes[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$_POST = wp_slash(
			array(
				'action'      => 'import',
				'import_code' => $code,
				'_wpnonce'    => wp_create_nonce( 'da_import_nonce' ),
			)
		);
		$page  = $this->printed_by( $screen );
		$this->assertSame( 1, preg_match( '/post\.php\?post=(\d+)/', $page, $match ), 'Nothing was imported.' );
		return (int) $match[1];
	}
}
