<?php
/**
 * Class EWWWIO_HTML_Tag_Tests
 *
 * @link https://ewww.io
 * @package Ewww_Image_Optimizer
 */

/**
 * HTML_Tag parsing test cases.
 */
class EWWWIO_HTML_Tag_Tests extends WP_UnitTestCase {

	/**
	 * Load the HTML_Tag class if the plugin has not done so yet.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		if ( ! class_exists( '\EWWW\HTML_Tag' ) ) {
			require_once EWWW_IMAGE_OPTIMIZER_PLUGIN_PATH . 'classes/class-html-tag.php';
		}
	}

	/**
	 * Quoted attributes are found (control case).
	 */
	function test_get_quoted_attribute() {
		$tag = new EWWW\HTML_Tag( '<iframe title="t" src="https://example.com/v">' );
		$this->assertEquals( 'https://example.com/v', $tag->get_attribute( 'src' ) );
		$this->assertEquals( 't', $tag->get_attribute( 'title' ) );
	}

	/**
	 * Unquoted attributes after a quoted one are found.
	 */
	function test_get_unquoted_attribute() {
		$tag = new EWWW\HTML_Tag( '<iframe title="t" src=https://example.com/v>' );
		$this->assertEquals( 'https://example.com/v', $tag->get_attribute( 'src' ) );
		$this->assertEquals( 't', $tag->get_attribute( 'title' ) );

		$tag = new EWWW\HTML_Tag( '<img src="/a.jpg" width=100 height=50 loading=lazy>' );
		$this->assertEquals( '/a.jpg', $tag->get_attribute( 'src' ) );
		$this->assertEquals( '100', $tag->get_attribute( 'width' ) );
		$this->assertEquals( '50', $tag->get_attribute( 'height' ) );
		$this->assertEquals( 'lazy', $tag->get_attribute( 'loading' ) );
	}

	/**
	 * Unquoted attributes before any quoted one are found, and do not wipe the quoted ones.
	 */
	function test_get_leading_unquoted_attribute() {
		$tag = new EWWW\HTML_Tag( '<img width=100 src="/a.jpg">' );
		$this->assertEquals( '100', $tag->get_attribute( 'width' ) );
		$this->assertEquals( '/a.jpg', $tag->get_attribute( 'src' ) );
	}

	/**
	 * Setting an unquoted attribute replaces it instead of adding a second copy.
	 */
	function test_set_unquoted_attribute() {
		$tag = new EWWW\HTML_Tag( '<img src="/a.jpg" width=100>' );
		$tag->set_attribute( 'width', '200' );
		$this->assertEquals( '<img src="/a.jpg" width="200">', $tag->html );
	}

	/**
	 * Removing an unquoted attribute takes it out of the tag.
	 */
	function test_remove_unquoted_attribute() {
		$tag = new EWWW\HTML_Tag( '<iframe title="t" src=https://example.com/v>' );
		$tag->remove_attribute( 'src' );
		$this->assertEquals( '<iframe title="t">', $tag->html );
		$this->assertEquals( '', $tag->get_attribute( 'src' ) );
	}
}
