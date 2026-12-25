<?php
/**
 * Class EWWWIO_Resize_Dimensions_Tests
 *
 * @link https://ewww.io
 * @package Ewww_Image_Optimizer
 */

/**
 * Tests for updating img width/height in post content after resizing an existing image.
 */
class EWWWIO_Resize_Dimensions_Tests extends WP_UnitTestCase {

	/**
	 * The location of the generated 1200x900 JPG.
	 *
	 * @var string $test_jpg
	 */
	public static $test_jpg = '';

	/**
	 * Installs the tools and builds a 1200x900 JPG of random 20px blocks, so the resized copy is smaller on disk.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		$wp_upload_dir   = wp_upload_dir();
		$temp_upload_dir = trailingslashit( $wp_upload_dir['basedir'] ) . 'testing/';
		wp_mkdir_p( $temp_upload_dir );
		self::$test_jpg = $temp_upload_dir . 'dimensions-1200x900-source.jpg';

		$image = imagecreatetruecolor( 1200, 900 );
		for ( $x = 0; $x < 1200; $x += 20 ) {
			for ( $y = 0; $y < 900; $y += 20 ) {
				$color = imagecolorallocate( $image, wp_rand( 0, 255 ), wp_rand( 0, 255 ), wp_rand( 0, 255 ) );
				imagefilledrectangle( $image, $x, $y, $x + 19, $y + 19, $color );
			}
		}
		imagejpeg( $image, self::$test_jpg, 90 );
		imagedestroy( $image );

		// JPG level 10 turns on JPG handling and makes install_tools() include jpegtran.
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_jpg_level', 10 );
		ewwwio()->local->install_tools();
	}

	/**
	 * Creates the ewwwio_images table and keeps resizing off while the attachment is created.
	 */
	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		ewww_image_optimizer_install_table();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'ewww_image_optimizer_background_optimization', '__return_false' );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediawidth', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediaheight', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherwidth', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherheight', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_preserve_originals', false );
	}

	/**
	 * Uploads the 1200x900 image without resizing it.
	 *
	 * @return int The attachment ID.
	 */
	protected function create_attachment() {
		$id   = self::factory()->attachment->create_upload_object( self::$test_jpg );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertSame( 1200, (int) $meta['width'] );
		$this->assertSame( 900, (int) $meta['height'] );
		return $id;
	}

	/**
	 * Turns on resizing existing images to a 600x600 box, then runs it on the attachment.
	 *
	 * @param int $id The attachment ID.
	 */
	protected function resize_existing( $id ) {
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediawidth', 600 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediaheight', 600 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_resize_existing', true );
		// The upload flags itself as new for the rest of the request; a later request starts clean.
		$GLOBALS['ewww_new_image'] = false;
		$meta                      = ewww_image_optimizer_resize_from_meta_data( wp_get_attachment_metadata( $id ), $id );
		$this->assertSame( 600, (int) $meta['width'] );
		$this->assertSame( 450, (int) $meta['height'] );
	}

	/**
	 * Creates a post with the given content, stored as is.
	 *
	 * @param string $content Post content.
	 * @return int The post ID.
	 */
	protected function create_post( $content ) {
		global $wpdb;
		$post_id = self::factory()->post->create();
		// Written directly, since WordPress 7.2 reformats tags in content saved through wp_insert_post().
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
		return $post_id;
	}

	/**
	 * Reads post content straight from the database.
	 *
	 * @param int $post_id The post ID.
	 * @return string The post content.
	 */
	protected function content( $post_id ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM $wpdb->posts WHERE ID = %d", $post_id ) );
	}

	/**
	 * An img showing the image at its old full size gets the new size.
	 */
	public function test_matching_img_updated() {
		$id   = $this->create_attachment();
		$url  = wp_get_attachment_url( $id );
		$post = $this->create_post( '<p>Intro</p><img src="' . $url . '" width="1200" height="900" alt="x" />' );
		$this->resize_existing( $id );
		$this->assertSame( '<p>Intro</p><img src="' . $url . '" width="600" height="450" alt="x" />', $this->content( $post ) );
	}

	/**
	 * Author-sized and attribute-free tags of the same image stay as they are, in the same post.
	 */
	public function test_author_sized_and_bare_untouched() {
		$id      = $this->create_attachment();
		$url     = wp_get_attachment_url( $id );
		$content = '<img src="' . $url . '" width="300" height="225" /><img src="' . $url . '" /><img src="' . $url . '" width="1200" height="900" />';
		$post    = $this->create_post( $content );
		$this->resize_existing( $id );
		$this->assertSame( '<img src="' . $url . '" width="300" height="225" /><img src="' . $url . '" /><img src="' . $url . '" width="600" height="450" />', $this->content( $post ) );
	}

	/**
	 * A different image at the same size stays as it is.
	 */
	public function test_other_image_untouched() {
		$id      = $this->create_attachment();
		$content = '<img src="https://example.com/wp-content/uploads/other.jpg" width="1200" height="900" />';
		$post    = $this->create_post( $content );
		$this->resize_existing( $id );
		$this->assertSame( $content, $this->content( $post ) );
	}

	/**
	 * Image blocks that store the old full size get the new size in their attributes and img.
	 * A block sized by the author, one for another attachment, or one whose img is not changed stays as it is.
	 */
	public function test_image_blocks() {
		$id     = $this->create_attachment();
		$url    = wp_get_attachment_url( $id );
		$img    = '<img src="' . $url . '" width="1200" height="900" />';
		$new    = '<img src="' . $url . '" width="600" height="450" />';
		$px     = '<!-- wp:image {"id":' . $id . ',"width":"1200px","height":"900px","sizeSlug":"full"} --><figure class="wp-block-image size-full is-resized">' . $img . '</figure><!-- /wp:image -->';
		$number = '<!-- wp:image {"id":' . $id . ',"width":1200} --><figure class="wp-block-image is-resized">' . $img . '</figure><!-- /wp:image -->';
		$author = '<!-- wp:image {"id":' . $id . ',"width":"400px"} --><figure class="wp-block-image is-resized">' . $img . '</figure><!-- /wp:image -->';
		$other  = '<!-- wp:image {"id":' . ( $id + 1000 ) . ',"width":"1200px","height":"900px"} --><figure class="wp-block-image is-resized">' . $img . '</figure><!-- /wp:image -->';
		$plain  = '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image">' . $img . '</figure><!-- /wp:image -->';
		$empty  = '<!-- wp:image {"id":' . ( $id + 1000 ) . ',"sizeSlug":"full"} /-->';
		// The img here no longer shows the old size, so its block keeps the old size too.
		$apart  = '<!-- wp:image {"id":' . $id . ',"width":"1200px","height":"900px"} --><figure class="wp-block-image is-resized"><img src="' . $url . '" width="800" height="600" /></figure><!-- /wp:image -->';
		$post   = $this->create_post( $px . $number . $author . $other . $plain . $empty . $px . $apart );
		$this->resize_existing( $id );
		$expected = str_replace( array( '"1200px","height":"900px"', $img ), array( '"600px","height":"450px"', $new ), $px ) .
			str_replace( array( '"width":1200', $img ), array( '"width":600', $new ), $number ) .
			$author .
			$other .
			str_replace( $img, $new, $plain ) .
			$empty .
			str_replace( array( '"1200px","height":"900px"', $img ), array( '"600px","height":"450px"', $new ), $px ) .
			$apart;
		$this->assertSame( $expected, $this->content( $post ) );
	}

	/**
	 * With WPML language domains, img tags on a language domain get the new size too.
	 */
	public function test_wpml_language_domain_updated() {
		$id      = $this->create_attachment();
		$url     = wp_get_attachment_url( $id );
		$host    = wp_parse_url( $url, PHP_URL_HOST );
		$fr_url  = str_replace( $host, 'fr.' . $host, $url );
		$de_url  = str_replace( $host, 'de.' . $host, $url );
		$fr_post = $this->create_post( '<img src="' . $fr_url . '" width="1200" height="900" />' );
		// Not one of the language domains, so it stays as it is.
		$de_post = $this->create_post( '<img src="' . $de_url . '" width="1200" height="900" />' );
		$wpml    = function ( $value, $key ) use ( $host ) {
			if ( 'language_negotiation_type' === $key ) {
				return 2;
			}
			if ( 'language_domains' === $key ) {
				return array( 'fr' => 'fr.' . $host );
			}
			return $value;
		};
		add_filter( 'wpml_setting', $wpml, 10, 2 );
		$this->resize_existing( $id );
		remove_filter( 'wpml_setting', $wpml, 10 );
		$this->assertSame( '<img src="' . $fr_url . '" width="600" height="450" />', $this->content( $fr_post ) );
		$this->assertSame( '<img src="' . $de_url . '" width="1200" height="900" />', $this->content( $de_post ) );
	}

	/**
	 * With preserve originals on, the full-size URL still serves the original, so nothing changes.
	 */
	public function test_preserve_originals_skips() {
		$id      = $this->create_attachment();
		$content = '<img src="' . wp_get_attachment_url( $id ) . '" width="1200" height="900" />';
		$post    = $this->create_post( $content );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_preserve_originals', true );
		$this->resize_existing( $id );
		$this->assertSame( $content, $this->content( $post ) );
	}

	/**
	 * The filter turns the update off.
	 */
	public function test_filter_disables() {
		$id      = $this->create_attachment();
		$content = '<img src="' . wp_get_attachment_url( $id ) . '" width="1200" height="900" />';
		$post    = $this->create_post( $content );
		add_filter( 'ewww_image_optimizer_update_dimension_refs', '__return_false' );
		$this->resize_existing( $id );
		remove_filter( 'ewww_image_optimizer_update_dimension_refs', '__return_false' );
		$this->assertSame( $content, $this->content( $post ) );
	}

	/**
	 * A new upload has no post content pointing at it yet, so resizing it leaves content alone.
	 */
	public function test_new_image_skips() {
		global $ewww_image;
		$id      = $this->create_attachment();
		$file    = get_attached_file( $id );
		$content = '<img src="' . wp_get_attachment_url( $id ) . '" width="1200" height="900" />';
		$post    = $this->create_post( $content );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediawidth', 600 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediaheight', 600 );
		$ewww_image         = new EWWW_Image( $id, 'media', $file );
		$ewww_image->resize = 'full';
		$ewww_image->new    = true;
		$this->assertSame( array( 600, 450 ), ewww_image_optimizer_resize_upload( $file ) );
		$this->assertSame( $content, $this->content( $post ) );
	}

	/**
	 * Drops the ewwwio_images table and the resize options.
	 */
	public function tear_down() {
		global $wpdb;
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( "DROP TABLE IF EXISTS $wpdb->ewwwio_images" );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		remove_filter( 'ewww_image_optimizer_background_optimization', '__return_false' );
		delete_option( 'ewww_image_optimizer_version' );
		delete_site_option( 'ewww_image_optimizer_version' );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_resize_existing', false );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediawidth', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxmediaheight', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_preserve_originals', false );
		parent::tear_down();
	}

	/**
	 * Removes the generated image and the installed tools.
	 */
	public static function tear_down_after_class() {
		if ( ewwwio_is_file( self::$test_jpg ) ) {
			wp_delete_file( self::$test_jpg );
		}
		ewww_image_optimizer_remove_binaries();
		parent::tear_down_after_class();
	}
}
