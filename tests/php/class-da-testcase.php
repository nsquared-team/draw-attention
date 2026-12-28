<?php
/**
 * What every Draw Attention PHP test shares.
 */
abstract class DA_TestCase extends WP_UnitTestCase {

	/**
	 * Forget messages an earlier test or request left behind.
	 */
	public function set_up() {
		parent::set_up();
		DA_Test_Messages::take();
	}

	/**
	 * Undo what the test did to the sent form and the uploads, too.
	 */
	public function tear_down() {
		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * No test passes while the plugin causes a PHP warning, notice or deprecation.
	 */
	protected function assert_post_conditions() {
		parent::assert_post_conditions();
		$this->assertSame( array(), DA_Test_Messages::take(), 'Draw Attention caused PHP messages.' );
	}

	/**
	 * Continue as a new user with this role, or as a visitor.
	 *
	 * @param string $role Role, or visitor.
	 */
	protected function act_as( $role ) {
		wp_set_current_user( 'visitor' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * What WordPress does before it shows any wp-admin page, but for the header it sends.
	 */
	protected function open_wp_admin() {
		set_current_screen( 'dashboard' );
		remove_action( 'admin_init', 'wp_admin_headers' );
		do_action( 'admin_init' );
	}

	/**
	 * What a function prints.
	 *
	 * @param callable $callback Function.
	 * @return string
	 */
	protected function printed_by( $callback ) {
		ob_start();
		$callback();
		return ob_get_clean();
	}

	/**
	 * A page as a browser reads it.
	 *
	 * @param string $html Markup.
	 * @return DOMXPath
	 */
	protected function read_html( $html ) {
		$document = new DOMDocument();
		$errors   = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $errors );
		return new DOMXPath( $document );
	}

	/**
	 * The fields of an image's edit screen, filled in as the screen shows them.
	 *
	 * @param int $id Image.
	 * @return array Fields as the browser would send them.
	 */
	protected function edit_form( $id ) {
		set_current_screen( 'da_image' );
		$_REQUEST['post'] = $id;
		cmb2_bootstrap();
		$html = '';
		foreach ( CMB2_Boxes::get_all() as $box ) {
			$html .= $this->printed_by(
				function () use ( $box, $id ) {
					$box->show_form( $id, 'post' );
				}
			);
		}
		return $this->fields_in( $html );
	}

	/**
	 * What a browser sends for the form in this markup.
	 *
	 * @param string $html Markup.
	 * @return array
	 */
	protected function fields_in( $html ) {
		$sent = array();
		// A browser reads tags inside a textarea as text.
		$html = preg_replace_callback(
			'#(<textarea[^>]*>)(.*?)(</textarea>)#s',
			function ( $parts ) {
				return $parts[1] . str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $parts[2] ) . $parts[3];
			},
			$html
		);
		$page = $this->read_html( $html );
		foreach ( $page->query( '//input[@name] | //textarea[@name] | //select[@name]' ) as $field ) {
			$value = $field->getAttribute( 'value' );
			$type  = $field->getAttribute( 'type' );
			if ( 'textarea' === $field->nodeName ) {
				$value = preg_replace( '/^\n/', '', $field->textContent );
			} elseif ( 'select' === $field->nodeName ) {
				$chosen = $page->query( './/option[@selected]', $field )->item( 0 );
				$value  = $chosen ? $chosen->getAttribute( 'value' ) : '';
			} elseif ( in_array( $type, array( 'submit', 'button' ), true ) ) {
				continue;
			} elseif ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) {
				continue;
			}
			$sent[] = rawurlencode( $field->getAttribute( 'name' ) ) . '=' . rawurlencode( $value );
		}
		parse_str( implode( '&', $sent ), $fields );
		return $fields;
	}

	/**
	 * Press Update on the edit screen.
	 *
	 * @param int   $id     Image.
	 * @param array $fields Fields as edit_form() gives them, changed as the test needs.
	 */
	protected function save_form( $id, $fields ) {
		unset( $_REQUEST['post'] );
		$_POST = wp_slash(
			array_merge(
				array(
					'post_ID'    => $id,
					'post_type'  => 'da_image',
					'post_title' => get_post( $id )->post_title,
				),
				$fields
			)
		);
		edit_post();
		$_POST = array();
	}

	/**
	 * Everything the plugin stores for an image.
	 *
	 * @param int $id Image.
	 * @return array
	 */
	protected function stored( $id ) {
		wp_cache_flush();
		$stored = array();
		foreach ( get_post_meta( $id ) as $key => $values ) {
			if ( 0 === strpos( $key, '_da_' ) ) {
				$stored[ $key ] = maybe_unserialize( $values[0] );
			}
		}
		ksort( $stored );
		return $stored;
	}

	/**
	 * What markup means to a browser: spelling, spacing and order inside a tag left out.
	 *
	 * @param mixed $html Text, or an array of it.
	 * @return mixed
	 */
	protected function meaning( $html ) {
		if ( is_array( $html ) ) {
			return array_map( array( $this, 'meaning' ), $html );
		}
		$page = $this->read_html( str_replace( "\r\n", "\n", (string) $html ) );
		foreach ( $page->query( '//*[@*]' ) as $element ) {
			$attributes = array();
			foreach ( iterator_to_array( $element->attributes ) as $attribute ) {
				$attributes[ $attribute->name ] = $attribute->value;
				$element->removeAttribute( $attribute->name );
			}
			ksort( $attributes );
			foreach ( $attributes as $name => $value ) {
				$element->setAttribute( $name, $value );
			}
		}
		return $page->document->saveXML( $page->document->getElementsByTagName( 'body' )->item( 0 ) );
	}
}
