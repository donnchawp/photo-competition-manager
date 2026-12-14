<?php
/**
 * An entry's image and thumbnail on disk.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Support\Image_Processor;

/**
 * Write an entry's files where the plugin looks for them, and remove them
 * afterwards. Entry files live at
 * uploads/competitions/<competition slug>/<category>/<filename>, with the
 * thumbnail beside the image.
 */
trait Entry_Files {

	/**
	 * Files write_entry_files() wrote.
	 *
	 * @var string[]
	 */
	private $written_entry_files = array();

	/**
	 * Folders write_entry_files() made, deepest first.
	 *
	 * @var string[]
	 */
	private $entry_folders = array();

	/**
	 * Path of an entry's image, or of its thumbnail, read through its stored row.
	 *
	 * @param int  $entry_id  Entry ID.
	 * @param bool $thumbnail The thumbnail's path instead.
	 * @return string
	 */
	private function entry_path( int $entry_id, bool $thumbnail = false ): string {
		$entry       = ( new Images_Repository() )->find( $entry_id );
		$competition = ( new Competitions_Repository() )->find( (int) $entry->competition_id );
		$filename    = $thumbnail ? Image_Processor::get_thumbnail_filename( $entry->filename ) : $entry->filename;

		return trailingslashit( wp_upload_dir()['basedir'] ) . 'competitions/' . $competition->slug . '/' . $entry->category . '/' . $filename;
	}

	/**
	 * Write an entry's image and thumbnail, removed by remove_entry_files().
	 *
	 * The contents are not a picture: the plugin only checks the files exist.
	 *
	 * @param int $entry_id Entry ID.
	 * @return string[] The image's path, then the thumbnail's.
	 */
	private function write_entry_files( int $entry_id ): array {
		$image  = $this->entry_path( $entry_id );
		$folder = dirname( $image );
		$files  = array( $image, $folder . '/' . Image_Processor::get_thumbnail_filename( basename( $image ) ) );

		$made = array();
		for ( $missing = $folder; ! is_dir( $missing ); $missing = dirname( $missing ) ) {
			$made[] = $missing;
		}
		$this->assertTrue( wp_mkdir_p( $folder ), "Couldn't make {$folder}." );
		$this->entry_folders = array_merge( $made, $this->entry_folders );

		foreach ( $files as $file ) {
			$this->written_entry_files[] = $file;
			$this->assertNotFalse( file_put_contents( $file, 'img' ), "Couldn't write {$file}." ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return $files;
	}

	/**
	 * Remove the files and folders write_entry_files() made.
	 */
	private function remove_entry_files(): void {
		array_map( 'wp_delete_file', $this->written_entry_files );
		foreach ( $this->entry_folders as $folder ) {
			if ( is_dir( $folder ) && array() === array_diff( scandir( $folder ), array( '.', '..' ) ) ) {
				rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
		$this->written_entry_files = array();
		$this->entry_folders       = array();
	}
}
