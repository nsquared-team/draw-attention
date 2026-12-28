<?php
/**
 * Nothing typed on the edit screen can run as a script in a visitor's browser.
 */
class InjectionTest extends DA_TestCase {

	/**
	 * Fail when markup holds anything a browser would run.
	 */
	private function assert_nothing_runs( $html, $where ) {
		$page = $this->read_html( $html );
		foreach ( $page->query( '//script' ) as $script ) {
			$this->assertSame( 'application/json', $script->getAttribute( 'type' ), "$where prints a script: {$script->textContent}" );
			$this->assertNotNull( json_decode( $script->textContent ), "$where breaks out of its data." );
		}
		foreach ( $page->query( '//@*' ) as $attribute ) {
			$this->assertDoesNotMatchRegularExpression( '/^on/i', $attribute->name, "$where prints {$attribute->name}=\"{$attribute->value}\"" );
			if ( in_array( $attribute->name, array( 'href', 'src', 'action', 'formaction', 'data', 'xlink:href' ), true ) ) {
				$this->assertDoesNotMatchRegularExpression( '/^\s*javascript:/i', $attribute->value, "$where prints a script address." );
			}
		}
	}

	public function hostile_values() {
		foreach ( da_test_values( 'hostile' ) as $name => $value ) {
			yield $name => array( $value );
		}
	}

	/**
	 * An editor on a site that filters HTML, as every network site does, fills every field
	 * of the edit screen with it.
	 *
	 * @dataProvider hostile_values
	 */
	public function test_no_field_of_the_edit_screen_can_run_a_script( $value ) {
		add_filter(
			'map_meta_cap',
			function ( $caps, $cap ) {
				return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
		$this->act_as( 'editor' );
		kses_init();
		$id    = da_test_image();
		$blank = $this->edit_form( $id );

		// The form saves for this editor, so what follows tests what was stored.
		$marked                             = $blank;
		$marked['_da_hotspots'][0]['title'] = 'Saved by the editor';
		$this->save_form( $id, $marked );
		$this->assertStringContainsString( 'Saved by the editor', $this->quietly_shown() );

		$names = array_merge( array( 'post_title' ), array_filter( array_keys( $blank ), array( $this, 'is_setting' ) ) );
		foreach ( $names as $name ) {
			$this->save_form( $id, array( $name => $value ) + $blank );
			$this->assert_nothing_runs( $this->quietly_shown(), $name );
		}
		foreach ( array_merge( array_keys( $blank['_da_hotspots'][0] ), array( 'action-url-open-in-window' ) ) as $name ) {
			$fields = $blank;
			// Once as text and once as a link, because the two print different fields.
			$fields['_da_hotspots'][0][ $name ] = $value;
			$fields['_da_hotspots'][3][ $name ] = $value;
			$this->save_form( $id, array( 'post_title' => 'Floor plan' ) + $fields );
			$this->assert_nothing_runs( $this->quietly_shown(), "hotspot $name" );
		}
	}

	/**
	 * The page, without the PHP messages of a field that cleaning left empty. This class is
	 * about scripts only.
	 */
	private function quietly_shown() {
		$level = error_reporting( 0 );
		try {
			$html = do_shortcode( '[drawattention]' );
		} finally {
			error_reporting( $level );
		}
		$this->assertStringContainsString( 'hotspots-image-container', $html, 'The page shows no image.' );
		return $html;
	}

	private function is_setting( $name ) {
		return 0 === strpos( $name, '_da_map' ) || 0 === strpos( $name, '_da_image' );
	}

	/**
	 * What the page prints beside the edit screen's fields.
	 *
	 * @dataProvider hostile_values
	 */
	public function test_the_picture_and_the_shortcode_cannot_run_a_script( $value ) {
		$id = da_test_image();
		update_post_meta( get_post_thumbnail_id( $id ), '_wp_attachment_image_alt', wp_slash( $value ) );
		$page = do_shortcode( '[drawattention]' );
		$this->assert_nothing_runs( $page, 'the alt text' );
		$picture = $this->read_html( $page )->query( '//img[@usemap]' )->item( 0 );
		$this->assertNotNull( $picture, 'The alt text broke the picture.' );
		$this->assertSame( html_entity_decode( $value ), $picture->getAttribute( 'alt' ), 'The alt text is not printed as typed.' );
		$attribute = esc_attr( str_replace( array( '[', ']' ), '', $value ) );
		$this->assert_nothing_runs( do_shortcode( "[drawattention ID=\"$attribute\" layout=\"$attribute\"]" ), 'the shortcode' );
	}
}
