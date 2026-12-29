<?php
/**
 * Class EWWWIO_Pel_Tests
 *
 * @link https://ewww.io
 * @package Ewww_Image_Optimizer
 */

use lsolesen\pel\PelEntryAscii;
use lsolesen\pel\PelEntryShort;
use lsolesen\pel\PelExif;
use lsolesen\pel\PelIfd;
use lsolesen\pel\PelTag;
use lsolesen\pel\PelTiff;

/**
 * Tests for the code that reads and writes EXIF with PEL.
 */
class EWWWIO_Pel_Tests extends WP_UnitTestCase {

	/**
	 * Files to delete after each test.
	 *
	 * @var array $files
	 */
	protected $files = array();

	/**
	 * Installs the tools.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		// JPG level 10 turns on JPG handling and makes install_tools() include jpegtran.
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_jpg_level', 10 );
		ewwwio()->local->install_tools();
	}

	/**
	 * Creates the ewwwio_images table.
	 */
	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		ewww_image_optimizer_install_table();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
	}

	/**
	 * Writes a JPG of random 20px blocks, optionally with EXIF Make and Orientation.
	 *
	 * @param int $width Image width.
	 * @param int $height Image height.
	 * @param int $orientation EXIF orientation, 0 for no EXIF at all.
	 * @return string The file path.
	 */
	protected function make_jpg( $width, $height, $orientation ) {
		$wp_upload_dir = wp_upload_dir();
		$dir           = trailingslashit( $wp_upload_dir['basedir'] ) . 'testing/';
		wp_mkdir_p( $dir );
		$file = $dir . wp_unique_filename( $dir, 'pel-test.jpg' );

		$image = imagecreatetruecolor( $width, $height );
		for ( $x = 0; $x < $width; $x += 20 ) {
			for ( $y = 0; $y < $height; $y += 20 ) {
				$color = imagecolorallocate( $image, wp_rand( 0, 255 ), wp_rand( 0, 255 ), wp_rand( 0, 255 ) );
				imagefilledrectangle( $image, $x, $y, $x + 19, $y + 19, $color );
			}
		}
		imagejpeg( $image, $file, 90 );
		$this->files[] = $file;

		if ( $orientation ) {
			$jpeg = ewww_image_optimizer_pel_jpeg( $file );
			$exif = new PelExif();
			$tiff = new PelTiff();
			$ifd0 = new PelIfd( PelIfd::IFD0 );
			$ifd0->addEntry( new PelEntryAscii( PelTag::MAKE, 'EWWW Test' ) );
			$ifd0->addEntry( new PelEntryShort( PelTag::ORIENTATION, $orientation ) );
			$tiff->setIfd( $ifd0 );
			$exif->setTiff( $tiff );
			$jpeg->setExif( $exif );
			$jpeg->saveFile( $file );
		}
		return $file;
	}

	/**
	 * Reads one IFD0 entry from a JPG.
	 *
	 * @param string $file The JPG.
	 * @param int    $tag The PelTag constant.
	 * @return mixed The entry value, or null.
	 */
	protected function exif_value( $file, $tag ) {
		$exif = ewww_image_optimizer_pel_jpeg( $file )->getExif();
		if ( ! $exif ) {
			return null;
		}
		$entry = $exif->getTiff()->getIfd()->getEntry( $tag );
		return $entry ? $entry->getValue() : null;
	}

	/**
	 * Forces the GD path for metadata copying by hiding Imagick from the plugin.
	 *
	 * @param bool $hide True to hide Imagick, false to restore detection.
	 */
	protected function hide_imagick( $hide ) {
		foreach ( array( 'imagick_info' => $hide ? array( 'hidden' ) : array(), 'imagick_support' => false ) as $name => $value ) {
			$property = new ReflectionProperty( 'EWWW\Base', $name );
			$property->setValue( ewwwio(), $value );
		}
	}

	/**
	 * Autorotate turns the pixels and resets the Orientation tag to 1.
	 */
	public function test_autorotate_resets_orientation() {
		if ( ! ewwwio()->local->get_path( 'jpegtran' ) ) {
			$this->markTestSkipped( 'jpegtran is not available.' );
		}
		$file = $this->make_jpg( 320, 240, 6 );
		ewww_image_optimizer_autorotate( $file );
		list( $width, $height ) = getimagesize( $file );
		$this->assertSame( array( 240, 320 ), array( $width, $height ) );
		$this->assertSame( 1, $this->exif_value( $file, PelTag::ORIENTATION ) );
		$this->assertSame( 'EWWW Test', $this->exif_value( $file, PelTag::MAKE ) );
	}

	/**
	 * With GD doing the resize, PEL copies the EXIF to the new file.
	 */
	public function test_gd_resize_keeps_exif() {
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_metadata_remove', false );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherwidth', 600 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherheight', 600 );
		$this->hide_imagick( true );
		$file   = $this->make_jpg( 1200, 900, 1 );
		$result = ewww_image_optimizer_resize_upload( $file );
		$this->hide_imagick( false );
		$this->assertSame( array( 600, 450 ), $result );
		$this->assertSame( 'EWWW Test', $this->exif_value( $file, PelTag::MAKE ) );
	}

	/**
	 * A JPG with no EXIF goes through the GD path without errors.
	 */
	public function test_gd_resize_without_exif() {
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_metadata_remove', false );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherwidth', 600 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherheight', 600 );
		$this->hide_imagick( true );
		$file   = $this->make_jpg( 1200, 900, 0 );
		$result = ewww_image_optimizer_resize_upload( $file );
		$this->hide_imagick( false );
		$this->assertSame( array( 600, 450 ), $result );
		$this->assertNull( $this->exif_value( $file, PelTag::MAKE ) );
	}

	/**
	 * Drops the table, resets options, removes test files.
	 */
	public function tear_down() {
		global $wpdb;
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( "DROP TABLE IF EXISTS $wpdb->ewwwio_images" );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		delete_option( 'ewww_image_optimizer_version' );
		delete_site_option( 'ewww_image_optimizer_version' );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherwidth', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_maxotherheight', 0 );
		ewww_image_optimizer_set_option( 'ewww_image_optimizer_metadata_remove', true );
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		parent::tear_down();
	}

	/**
	 * Removes the tools.
	 */
	public static function tear_down_after_class() {
		ewww_image_optimizer_remove_binaries();
		parent::tear_down_after_class();
	}
}
