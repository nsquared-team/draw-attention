<?php
/**
 * The parts of other plugins that Draw Attention looks for. The nightly run uses the real
 * plugins where they are free. These cover the paid ones, and every pull request.
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
namespace MainWP\Child {
	/** MainWP Child: strips the version from script addresses when its option says so. */
	class MainWP_Security {
		public static $updates = array();

		public static function update_security_option( $name, $value ) {
			$options          = get_option( 'mainwp_security' );
			$options[ $name ] = $value;
			update_option( 'mainwp_security', $options );
		}
	}
}

namespace BigCommerce\Post_Types\Product {
	/** A product. */
	class Product {
		public $id;

		public function __construct( $id ) {
			$this->id = $id;
		}
	}
}

namespace BigCommerce\Templates {
	/** A product's picture. */
	class Product_Featured_Image {
		const PRODUCT = 'product';

		public $data;

		public static function factory( $data ) {
			$template       = new static();
			$template->data = $data;
			return $template;
		}

		public function render() {
			return '<img src="https://example.com/product-' . $this->data[ self::PRODUCT ]->id . '.png">';
		}
	}

	/** The window that shows a product. */
	class Quick_View_Image extends Product_Featured_Image {
		const IMAGE      = 'image';
		const ATTRIBUTES = 'attributes';

		public function get_data() {
			return array( 'quick_view' => '<div class="bc-quick-view">' . $this->data[ self::IMAGE ] . '</div>' );
		}
	}
}

namespace {
	/** Responsive Image Maps: takes over every image map on a page. */
	function pn_rim_enqueue_scripts() {
		wp_enqueue_script( 'jQuery.rwd_image_maps', 'https://example.com/rwd.js', array(), '1', false );
	}

	function pn_rim_header_scripts() {
		echo '<script>jQuery("img[usemap]").rwdImageMaps();</script>';
	}

	/** WP MapIt: brings a second Leaflet to every admin screen. */
	function wp_mapit_init() {
		wp_enqueue_script( 'wp-mapit-leaflet-js', 'https://example.com/leaflet.js', array(), '1', false );
	}

	/** WPML: gives each language its own copy of an image. */
	function icl_object_id( $id, $type, $return_original ) {
		return apply_filters( 'da_test_translation', $id, $type, $return_original );
	}
}
