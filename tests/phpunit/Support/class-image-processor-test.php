<?php
/**
 * Tests for Image_Processor.
 *
 * @package PhotoCompetitionManager\Tests\Support
 */

namespace PhotoCompetitionManager\Tests\Support;

use PhotoCompetitionManager\Support\Image_Processor;
use WP_UnitTestCase;

class Image_Processor_Test extends WP_UnitTestCase {

	use \PhotoCompetitionManager\Tests\Temp_Uploads;

	/**
	 * Image processor instance.
	 *
	 * @var Image_Processor
	 */
	private $processor;

	/**
	 * Folders process() wrote to, removed in tearDown.
	 *
	 * @var string[]
	 */
	private $directories = array();

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->processor = new Image_Processor();
		$this->accept_temp_files_as_uploads();
	}

	/**
	 * Delete the originals and thumbnails process() leaves under uploads, so the
	 * next run gets the same filenames instead of suffixed ones.
	 */
	public function tearDown(): void {
		$this->remove_added_uploads();

		foreach ( $this->directories as $directory ) {
			// rmdir() empties the folder, and delete_folders() removes it.
			$this->rmdir( $directory );
			$this->delete_folders( $directory );
		}

		parent::tearDown();
	}

	public function test_validate_rejects_missing_file(): void {
		$file = array(
			'name'     => 'test.jpg',
			'tmp_name' => '',
			'error'    => UPLOAD_ERR_OK,
			'size'     => 1024,
		);

		$result = $this->processor->validate( $file, array() );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_upload', $result->get_error_code() );
	}

	public function test_validate_rejects_upload_error(): void {
		$file = array(
			'name'     => 'test.jpg',
			'tmp_name' => '/tmp/test.jpg',
			'error'    => UPLOAD_ERR_PARTIAL,
			'size'     => 1024,
		);

		$result = $this->processor->validate( $file, array() );

		$this->assertWPError( $result );
		$this->assertEquals( 'upload_error', $result->get_error_code() );
	}

	public function test_validate_treats_a_file_over_phps_upload_limit_as_too_large(): void {
		foreach ( array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ) as $error ) {
			$file = array(
				'name'     => 'test.jpg',
				'tmp_name' => '',
				'error'    => $error,
				'size'     => 0,
			);

			$result = $this->processor->validate( $file, array() );

			$this->assertSame( 'file_too_large', $result->get_error_code() );
		}
	}

	public function test_validate_rejects_oversized_file(): void {
		$tmp_file = $this->create_test_image();

		$file = array(
			'name'     => 'test.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => 10 * 1024 * 1024, // 10 MB.
		);

		$constraints = array(
			'max_file_size_mb' => 5,
			'max_width'        => 1920,
			'max_height'       => 1920,
			'allowed_formats'  => array( 'jpg', 'jpeg' ),
		);

		$result = $this->processor->validate( $file, $constraints );

		$this->assertWPError( $result );
		$this->assertEquals( 'file_too_large', $result->get_error_code() );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
	}

	public function test_validate_refuses_a_file_over_a_server_limit_below_the_competitions(): void {
		$tmp_file     = $this->create_test_image();
		$server_limit = static function () {
			return 2 * MB_IN_BYTES;
		};
		$file         = array(
			'name'     => 'test.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => 3 * MB_IN_BYTES,
		);

		add_filter( 'photo_competition_manager_server_upload_limit', $server_limit );
		$result = $this->processor->validate( $file, array( 'max_file_size_mb' => 5 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'file_too_large', $result->get_error_code() );
		$this->assertSame( 'File size exceeds maximum of 2 MB.', $result->get_error_message() );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
	}

	public function test_validate_rejects_invalid_format(): void {
		$tmp_file = $this->create_test_image( 800, 600, 'png' );

		$file = array(
			'name'     => 'test.png',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => 1024,
		);

		$constraints = array(
			'max_file_size_mb' => 5,
			'max_width'        => 1920,
			'max_height'       => 1920,
			'allowed_formats'  => array( 'jpg', 'jpeg' ),
		);

		$result = $this->processor->validate( $file, $constraints );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_format', $result->get_error_code() );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
	}

	public function test_validate_accepts_oversized_dimensions(): void {
		$tmp_file = $this->create_test_image( 2000, 2000 );

		$file = array(
			'name'     => 'test.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => 1024,
		);

		$constraints = array(
			'max_file_size_mb' => 5,
			'max_width'        => 1920,
			'max_height'       => 1920,
			'allowed_formats'  => array( 'jpg', 'jpeg' ),
		);

		$result = $this->processor->validate( $file, $constraints );

		// Oversized images are now accepted and will be resized during processing.
		$this->assertTrue( $result );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
	}

	public function test_validate_refuses_a_file_that_was_not_uploaded_over_http(): void {
		$this->refuse_temp_files_as_uploads();
		$tmp_file = $this->create_test_image( 800, 600 );

		$result = $this->processor->validate(
			array(
				'name'     => 'test.jpg',
				'tmp_name' => $tmp_file,
				'error'    => UPLOAD_ERR_OK,
				'size'     => 1024,
			),
			array(
				'max_file_size_mb' => 5,
				'allowed_formats'  => array( 'jpg', 'jpeg' ),
			)
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );

		$this->assertWPError( $result );
		$this->assertSame( 'security_check_failed', $result->get_error_code() );
	}

	public function test_validate_accepts_valid_image(): void {
		$tmp_file = $this->create_test_image( 1920, 1080 );

		$file = array(
			'name'     => 'test.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => 1024,
		);

		$constraints = array(
			'max_file_size_mb' => 5,
			'max_width'        => 1920,
			'max_height'       => 1920,
			'allowed_formats'  => array( 'jpg', 'jpeg' ),
		);

		$result = $this->processor->validate( $file, $constraints );

		$this->assertTrue( $result );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
	}

	/**
	 * Thumbnail suffix is inserted before the file extension.
	 */
	public function test_get_thumbnail_filename_appends_suffix_before_extension(): void {
		$this->assertEquals( 'photo-thumb.jpg', Image_Processor::get_thumbnail_filename( 'photo.jpg' ) );
	}

	/**
	 * Generated slideshow filenames derive the expected thumbnail name.
	 */
	public function test_get_thumbnail_filename_handles_generated_names(): void {
		$this->assertEquals(
			'john-doe-colour-1-thumb.jpg',
			Image_Processor::get_thumbnail_filename( 'john-doe-colour-1.jpg' )
		);
	}

	/**
	 * Only the final extension is treated as the extension.
	 */
	public function test_get_thumbnail_filename_handles_multiple_dots(): void {
		$this->assertEquals(
			'my.photo.final-thumb.png',
			Image_Processor::get_thumbnail_filename( 'my.photo.final.png' )
		);
	}

	/**
	 * The extension is lowercased, so uppercase names don't collide with the main image.
	 */
	public function test_get_thumbnail_filename_lowercases_extension(): void {
		$this->assertEquals( 'Photo-thumb.jpg', Image_Processor::get_thumbnail_filename( 'Photo.JPG' ) );
		$this->assertEquals( 'photo-thumb.jpeg', Image_Processor::get_thumbnail_filename( 'photo.jpeg' ) );
	}

	/**
	 * Filenames without an extension still receive the suffix.
	 */
	public function test_get_thumbnail_filename_handles_missing_extension(): void {
		$this->assertEquals( 'photo-thumb', Image_Processor::get_thumbnail_filename( 'photo' ) );
	}

	public function test_a_failed_process_leaves_no_original_behind(): void {
		$tmp_file = $this->create_test_image();
		$file     = array(
			'name'     => 'test.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => filesize( $tmp_file ),
		);

		// A file where the folder should be, so the original saves but the resized image can't.
		$not_a_directory = wp_tempnam( 'not-a-directory' );

		// The image editor warns when the save fails, and the test is about what process() returns.
		set_error_handler( '__return_true' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_error_handler
		$result = $this->processor->process( $file, $not_a_directory, 'john-doe-colour.jpg', 'John Doe', array(), array() );
		restore_error_handler();

		$this->assertWPError( $result );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
					'title'       => 'John Doe',
				)
			)
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
		wp_delete_file( $not_a_directory );
	}

	public function test_process_resizes_oversized_images(): void {
		$tmp_file = $this->create_test_image( 2000, 2000 );

		$file = array(
			'name'     => 'test.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => 1024,
		);

		$constraints = array(
			'max_file_size_mb' => 5,
			'max_width'        => 1920,
			'max_height'       => 1920,
			'allowed_formats'  => array( 'jpg', 'jpeg' ),
		);

		$directory = trailingslashit( get_temp_dir() ) . uniqid( 'image-processor-test-' );
		wp_mkdir_p( $directory );
		$this->directories[] = $directory;

		$result = $this->processor->process( $file, $directory, 'john-doe-colour-1.jpg', 'John Doe', array(), $constraints );

		// Should succeed and return array with filename and attachment_id.
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'filename', $result );
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertEquals( 'john-doe-colour-1.jpg', $result['filename'] );
		$this->assertIsInt( $result['attachment_id'] );
		$this->assertFileExists( trailingslashit( $directory ) . 'john-doe-colour-1-thumb.jpg' );

		// Verify the processed image exists and is resized.
		$image_path = trailingslashit( $directory ) . $result['filename'];

		$this->assertFileExists( $image_path );

		// Check that the image was resized to max dimensions.
		$image_info = getimagesize( $image_path );
		$this->assertLessThanOrEqual( 1920, $image_info[0] ); // width
		$this->assertLessThanOrEqual( 1920, $image_info[1] ); // height

		// Clean up.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink
		unlink( $tmp_file );
	}

	public function test_processed_entry_has_no_author_metadata(): void {
		$this->require_imagick_editor();
		$result    = $this->process_fixture( 'with-author.jpg' );
		$directory = $this->directories[ count( $this->directories ) - 1 ];

		$this->assert_has_no_author_metadata( trailingslashit( $directory ) . $result['filename'] );
		$this->assert_has_no_author_metadata( trailingslashit( $directory ) . Image_Processor::get_thumbnail_filename( $result['filename'] ) );
	}

	/**
	 * PHP names an uploaded file like /tmp/phpAbC123, with no extension, and
	 * the processor is given that path as it is.
	 */
	public function test_an_upload_whose_temp_file_has_no_extension_is_processed(): void {
		$tmp_file = trailingslashit( get_temp_dir() ) . uniqid( 'php' );
		copy( dirname( __DIR__ ) . '/fixtures/images/with-author.jpg', $tmp_file );
		$directory = trailingslashit( get_temp_dir() ) . uniqid( 'image-processor-test-' );
		wp_mkdir_p( $directory );
		$this->directories[] = $directory;

		$result = $this->processor->process(
			array(
				'name'     => 'with-author.jpg',
				'tmp_name' => $tmp_file,
				'error'    => UPLOAD_ERR_OK,
				'size'     => filesize( $tmp_file ),
			),
			$directory,
			'jane-murphy-colour-1.jpg',
			'Jane Murphy',
			array(),
			array()
		);
		wp_delete_file( $tmp_file );

		$this->assertIsArray( $result );
		$this->assertFileExists( trailingslashit( $directory ) . $result['filename'] );
	}

	/**
	 * A host without Imagick still takes entries. GD writes no metadata, so
	 * there's nothing to strip and nothing here checks for it.
	 */
	public function test_a_host_with_only_gd_still_processes_an_entry(): void {
		$only_gd = static function () {
			return array( 'WP_Image_Editor_GD' );
		};
		add_filter( 'wp_image_editors', $only_gd, 99 );
		$result = $this->process_fixture( 'with-author.jpg' );
		remove_filter( 'wp_image_editors', $only_gd, 99 );

		$directory = trailingslashit( $this->directories[ count( $this->directories ) - 1 ] );
		$this->assertFileExists( $directory . $result['filename'] );
		$this->assertFileExists( $directory . Image_Processor::get_thumbnail_filename( $result['filename'] ) );
	}

	/**
	 * An image missing some of the profiles used to make Imagick throw, failing the upload.
	 */
	public function test_an_image_with_only_some_profiles_still_uploads_without_the_author(): void {
		$this->require_imagick_editor();
		$result    = $this->process_fixture( 'exif-only.jpg' );
		$directory = $this->directories[ count( $this->directories ) - 1 ];

		$this->assert_has_no_author_metadata( trailingslashit( $directory ) . $result['filename'] );
	}

	public function test_processed_entry_keeps_its_colour_profile(): void {
		$this->require_imagick_editor();
		$result    = $this->process_fixture( 'with-author.jpg' );
		$directory = $this->directories[ count( $this->directories ) - 1 ];

		foreach ( array( $result['filename'], Image_Processor::get_thumbnail_filename( $result['filename'] ) ) as $name ) {
			$image = new \Imagick( trailingslashit( $directory ) . $name );
			$this->assertContains( 'icc', $image->getImageProfiles( '*', false ), $name );
		}
	}

	/**
	 * The stripping editor drops EXIF, so the rotation has to be applied before it does.
	 */
	public function test_processed_entry_is_turned_upright_and_keeps_no_orientation_tag(): void {
		$this->require_imagick_editor();
		// The fixture is 640x480 with Orientation 6, so it displays as 480x640.
		$result    = $this->process_fixture( 'orientation-6.jpg' );
		$directory = $this->directories[ count( $this->directories ) - 1 ];

		foreach ( array( $result['filename'], Image_Processor::get_thumbnail_filename( $result['filename'] ) ) as $name ) {
			$path = trailingslashit( $directory ) . $name;
			$size = getimagesize( $path );
			$this->assertGreaterThan( $size[0], $size[1], $name . ' should be portrait.' );

			$exif = @exif_read_data( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$this->assertTrue( ! is_array( $exif ) || ! isset( $exif['Orientation'] ) || 1 === (int) $exif['Orientation'], $name );
		}
	}

	public function test_original_keeps_author_metadata(): void {
		$this->require_imagick_editor();
		$result = $this->process_fixture( 'with-author.jpg' );

		$original = get_attached_file( $result['attachment_id'] );
		$this->assertFileExists( $original );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( 'Jane Murphy', (string) file_get_contents( $original ) );
	}

	/**
	 * Skip unless WordPress will use Imagick, the editor that keeps metadata on save.
	 * The tests container installs the JPEG coder for it; see the Makefile.
	 */
	private function require_imagick_editor(): void {
		$editor = wp_get_image_editor( dirname( __DIR__ ) . '/fixtures/images/with-author.jpg' );
		if ( is_wp_error( $editor ) || ! $editor instanceof \WP_Image_Editor_Imagick ) {
			$this->markTestSkipped( 'Needs the Imagick image editor with JPEG support.' );
		}
	}

	/**
	 * Assert an image file carries no EXIF artist or copyright, no IPTC byline and no trace of the name.
	 *
	 * @param string $path Image file.
	 */
	private function assert_has_no_author_metadata( string $path ): void {
		$this->assertFileExists( $path );

		$exif = @exif_read_data( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$exif = is_array( $exif ) ? $exif : array();
		$this->assertArrayNotHasKey( 'Artist', $exif, basename( $path ) );
		$this->assertArrayNotHasKey( 'Copyright', $exif, basename( $path ) );

		getimagesize( $path, $info );
		$iptc = isset( $info['APP13'] ) ? iptcparse( $info['APP13'] ) : array();
		$this->assertArrayNotHasKey( '2#080', is_array( $iptc ) ? $iptc : array(), basename( $path ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringNotContainsString( 'Jane Murphy', (string) file_get_contents( $path ), basename( $path ) );
	}

	/**
	 * Process a copy of an image from tests/phpunit/fixtures/images.
	 *
	 * @param string $fixture Fixture file name.
	 * @return array<string, mixed> The process() result.
	 */
	private function process_fixture( string $fixture ): array {
		$temp     = wp_tempnam( 'fixture' );
		$tmp_file = $temp . '.jpg';
		copy( dirname( __DIR__ ) . '/fixtures/images/' . $fixture, $tmp_file );

		$directory = trailingslashit( get_temp_dir() ) . uniqid( 'image-processor-test-' );
		wp_mkdir_p( $directory );
		$this->directories[] = $directory;

		$file   = array(
			'name'     => $fixture,
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => filesize( $tmp_file ),
		);
		$result = $this->processor->process( $file, $directory, 'jane-murphy-colour-1.jpg', 'Jane Murphy', array(), array() );
		wp_delete_file( $tmp_file );
		wp_delete_file( $temp );

		$this->assertIsArray( $result );
		return $result;
	}

	/**
	 * Create a test image file.
	 *
	 * @param int    $width  Image width.
	 * @param int    $height Image height.
	 * @param string $format Image format (jpg, png, gif).
	 * @return string Path to created file.
	 */
	private function create_test_image( int $width = 800, int $height = 600, string $format = 'jpg' ): string {
		$image = imagecreatetruecolor( $width, $height );

		// Fill with a color.
		$bg_color = imagecolorallocate( $image, 100, 150, 200 );
		imagefill( $image, 0, 0, $bg_color );

		$extension = strtolower( $format );
		$tmp_file  = tempnam( sys_get_temp_dir(), 'test_image_' ) . '.' . $extension;

		switch ( $extension ) {
			case 'png':
				imagepng( $image, $tmp_file );
				break;
			case 'gif':
				imagegif( $image, $tmp_file );
				break;
			case 'jpg':
			case 'jpeg':
			default:
				imagejpeg( $image, $tmp_file, 90 );
				break;
		}

		imagedestroy( $image );

		return $tmp_file;
	}
}
