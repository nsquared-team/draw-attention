<?php
/**
 * A visitor sees an image only once it is published, wherever the site shows it.
 */
class VisibilityTest extends DA_TestCase {

	/**
	 * The ways a page can show an image.
	 */
	private function ways_to_show( $id ) {
		return array(
			'shortcode'      => function () {
				return do_shortcode( '[drawattention]' );
			},
			'block'          => function () {
				return do_blocks( '<!-- wp:draw-attention/image /-->' );
			},
			'Beaver Builder' => function () use ( $id ) {
				$settings = (object) array( 'da_img' => $id );
				return $this->printed_by(
					function () use ( $settings ) {
						include DA_PLUGIN_DIR . '/public/includes/bb/da/includes/frontend.php';
					}
				);
			},
			'own page'       => function () use ( $id ) {
				$this->go_to( add_query_arg( 'p', $id, home_url( '/?post_type=da_image' ) ) );
				if ( ! have_posts() ) {
					return '';
				}
				$template = apply_filters( 'template_include', 'theme.php' );
				$this->assertSame( realpath( DA_PLUGIN_DIR . '/public/views/single-da_image.php' ), realpath( $template ) );
				return $this->printed_by(
					function () use ( $template ) {
						include $template;
					}
				);
			},
			'feed'           => function () {
				$post = self::factory()->post->create( array( 'post_content' => '[drawattention]' ) );
				$this->go_to( get_feed_link() );
				$GLOBALS['post'] = get_post( $post );
				setup_postdata( $GLOBALS['post'] );
				return apply_filters( 'the_content_feed', get_the_content_feed( 'rss2' ) );
			},
		);
	}

	public function statuses() {
		$hidden = array( 'draft', 'pending', 'private', 'future', 'password' );
		foreach ( array_merge( array( 'publish' ), $hidden ) as $status ) {
			foreach ( array( 'visitor', 'subscriber', 'contributor', 'author', 'editor', 'administrator' ) as $role ) {
				$sees = 'publish' === $status || ( 'password' !== $status && in_array( $role, array( 'editor', 'administrator' ), true ) );
				yield "$status image, $role" => array( $status, $role, $sees );
			}
		}
	}

	/**
	 * @dataProvider statuses
	 */
	public function test_who_sees_an_image( $status, $role, $sees ) {
		$id = da_test_image(
			array(
				'post' => array(
					'post_status'   => 'password' === $status ? 'publish' : $status,
					'post_password' => 'password' === $status ? 'secret' : '',
					'post_date'     => 'future' === $status ? gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) : '',
				),
			)
		);
		$this->act_as( $role );
		$expected = array();
		$actual   = array();
		foreach ( $this->ways_to_show( $id ) as $way => $show ) {
			$html = $show();
			wp_reset_postdata();
			$expected[ $way ] = $sees;
			$actual[ $way ]   = false !== strpos( $html, 'da-sample-map' );
			if ( ! $sees ) {
				$this->assertStringNotContainsString( 'bread', $html, "The $way gives away a hotspot's text." );
			}
		}
		$this->assertSame( $expected, $actual, "Whether a $role sees a $status image is wrong." );
	}

	public function test_a_password_form_stands_in_for_a_protected_image() {
		da_test_image( array( 'post' => array( 'post_password' => 'secret' ) ) );
		$this->assertStringContainsString( 'post-password-form', do_shortcode( '[drawattention]' ) );
	}

	/**
	 * Images shown before drafts were hidden keep showing until the owner changes them.
	 */
	public function test_an_unpublished_image_from_before_2_1_12_keeps_showing() {
		$id = da_test_image( array( 'post' => array( 'post_status' => 'draft' ) ) );
		delete_option( 'da_legacy_visible_images' );
		DrawAttention::get_instance()->record_legacy_visible_images();
		$this->assertStringContainsString( 'da-sample-map', do_shortcode( '[drawattention]' ) );

		// The record is made once: a draft made later stays hidden.
		$later = da_test_image( array( 'post' => array( 'post_status' => 'draft' ) ) );
		DrawAttention::get_instance()->record_legacy_visible_images();
		$this->assertSame( '', do_shortcode( '[drawattention]' ) );
		wp_delete_post( $later, true );

		wp_publish_post( $id );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( '', do_shortcode( '[drawattention]' ) );
	}

	public function test_a_private_image_never_joins_the_ones_that_keep_showing() {
		da_test_image( array( 'post' => array( 'post_status' => 'private' ) ) );
		delete_option( 'da_legacy_visible_images' );
		DrawAttention::get_instance()->record_legacy_visible_images();
		$this->assertSame( array(), get_option( 'da_legacy_visible_images' ) );
	}

	/**
	 * Images are not offered through the REST API or a site search.
	 */
	public function test_images_are_not_listed_elsewhere() {
		$type = get_post_type_object( 'da_image' );
		$this->assertFalse( $type->show_in_rest );
		$this->assertTrue( $type->exclude_from_search );
	}

	/**
	 * The menu shows its pages only to those who may use them.
	 */
	public function test_the_menu_pages_need_an_editor() {
		global $submenu;
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		foreach ( array( 'author', 'editor' ) as $role ) {
			$submenu = array();
			$this->act_as( $role );
			do_action( 'admin_menu' );
			$shown = array_column( $submenu['edit.php?post_type=da_image'] ?? array(), 2 );
			sort( $shown );
			$this->assertSame( 'editor' === $role ? array( 'da_upgrade_to_pro', 'edit.php?post_type=da_image', 'import_export' ) : array(), $shown, "The menu for the $role role is wrong." );
		}
	}
}
