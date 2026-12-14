<?php
/**
 * Uploaded photos for tests that go through the Entries module with real files.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

/**
 * Write images to temp files, as they are or in the shape of a $_FILES entry,
 * and remove them afterwards.
 */
trait Photo_Uploads {

	use Temp_Uploads;

	/**
	 * A solid-colour JPEG in the shape of a $_FILES entry.
	 *
	 * @param int[] $rgb    Fill colour, so each upload is a different picture.
	 * @param int   $width  Width in pixels.
	 * @param int   $height Height in pixels.
	 * @return array<string, mixed>
	 */
	private function photo( array $rgb, int $width = 64, int $height = 48 ): array {
		return $this->upload_array( $this->image_file( $rgb, $width, $height ) );
	}

	/**
	 * Write a solid-colour image to a temp file, removed by remove_tmp_files().
	 *
	 * Like PHP's own upload temp files, its name says nothing about the type.
	 *
	 * @param int[]  $rgb    Fill colour.
	 * @param int    $width  Width in pixels.
	 * @param int    $height Height in pixels.
	 * @param string $format jpg or png.
	 * @return string Path of the file.
	 */
	private function image_file( array $rgb, int $width = 64, int $height = 48, string $format = 'jpg' ): string {
		$image = imagecreatetruecolor( $width, $height );
		imagefill( $image, 0, 0, imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] ) );

		$tmp_file          = wp_tempnam( 'photo' );
		$this->tmp_files[] = $tmp_file;
		if ( 'png' === $format ) {
			imagepng( $image, $tmp_file );
		} else {
			imagejpeg( $image, $tmp_file, 90 );
		}

		return $tmp_file;
	}

	/**
	 * A file in the shape of a $_FILES entry.
	 *
	 * Upload code refuses it unless the test calls accept_temp_files_as_uploads().
	 *
	 * @param string $tmp_file Path of the uploaded file.
	 * @return array<string, mixed>
	 */
	private function upload_array( string $tmp_file ): array {
		return array(
			'name'     => 'photo.jpg',
			'tmp_name' => $tmp_file,
			'error'    => UPLOAD_ERR_OK,
			'size'     => filesize( $tmp_file ),
		);
	}
}
