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
	 * No test passes while the plugin causes a PHP warning, notice or deprecation.
	 */
	protected function assert_post_conditions() {
		parent::assert_post_conditions();
		$this->assertSame( array(), DA_Test_Messages::take(), 'Draw Attention caused PHP messages.' );
	}
}
