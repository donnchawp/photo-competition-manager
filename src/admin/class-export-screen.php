<?php
/**
 * Admin interface for exporting data.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Entries;
use WP_Error;
use function PhotoCompetitionManager\Support\sanitize_csv_row;

/**
 * Export screen.
 *
 * @since 0.1.0
 */
class Export_Screen {

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions_repository;

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes_repository;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images_repository;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members_repository;

	/**
	 * Entries module.
	 *
	 * @var Entries
	 */
	private $entries;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->competitions_repository = new Competitions_Repository();
		$this->votes_repository        = new Votes_Repository();
		$this->images_repository       = new Images_Repository();
		$this->members_repository      = new Members_Repository();
		$this->entries                 = new Entries( $this->competitions_repository, $this->images_repository, $this->members_repository );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

	/**
	 * Render the export page.
	 *
	 * @return void
	 */
	public function render(): void {
		$labels = new Competition_Labels();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export Data', 'photo-competition-manager' ); ?></h1>
			<?php settings_errors( 'photo_competition_export' ); ?>

			<div class="card">
				<h2><?php esc_html_e( 'Export Votes', 'photo-competition-manager' ); ?></h2>
				<p><?php esc_html_e( 'Export the votes for a competition to a CSV file.', 'photo-competition-manager' ); ?></p>
				<form method="post">
					<input type="hidden" name="action" value="export_votes" />
					<?php wp_nonce_field( 'photo_competition_export_votes', 'photo_competition_export_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="competition_id"><?php esc_html_e( 'Competition', 'photo-competition-manager' ); ?></label>
							</th>
							<td>
								<select name="competition_id" id="competition_id" required>
									<?php
									$competitions = $this->competitions_repository->all( 100, true );
									foreach ( $competitions as $competition ) {
										printf(
											'<option value="%d">%s</option>',
											(int) $competition->id,
											esc_html( $labels->title_for_everyone( $competition ) )
										);
									}
									?>
								</select>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Export Votes', 'photo-competition-manager' ) ); ?>
				</form>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'Export Uploading Users', 'photo-competition-manager' ); ?></h2>
				<p><?php esc_html_e( 'Export the list of users who uploaded images to a competition, with their image IDs.', 'photo-competition-manager' ); ?></p>
				<form method="post">
					<input type="hidden" name="action" value="export_uploading_users" />
					<?php wp_nonce_field( 'photo_competition_export_uploading_users', 'photo_competition_export_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="uploaders_competition_id"><?php esc_html_e( 'Competition', 'photo-competition-manager' ); ?></label>
							</th>
							<td>
								<select name="competition_id" id="uploaders_competition_id" required>
									<?php
									$competitions = $this->competitions_repository->all( 100, true );
									foreach ( $competitions as $competition ) {
										printf(
											'<option value="%d">%s</option>',
											(int) $competition->id,
											esc_html( $labels->title_for_everyone( $competition ) )
										);
									}
									?>
								</select>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Export Uploading Users', 'photo-competition-manager' ) ); ?>
				</form>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'Export Original Images', 'photo-competition-manager' ); ?></h2>
				<p><?php esc_html_e( 'Download original images from the media library as a ZIP file. Original images can be deleted after export to save space.', 'photo-competition-manager' ); ?></p>
				<form method="post">
					<input type="hidden" name="action" value="export_originals" />
					<?php wp_nonce_field( 'photo_competition_export_originals', 'photo_competition_export_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="originals_competition_id"><?php esc_html_e( 'Competition', 'photo-competition-manager' ); ?></label>
							</th>
							<td>
								<select name="competition_id" id="originals_competition_id" required>
									<?php
									$competitions = $this->competitions_repository->all( 100, true );
									foreach ( $competitions as $competition ) {
										printf(
											'<option value="%d">%s</option>',
											(int) $competition->id,
											esc_html( $labels->title_for_everyone( $competition ) )
										);
									}
									?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="delete_after_export">
									<?php esc_html_e( 'Delete After Export', 'photo-competition-manager' ); ?>
								</label>
							</th>
							<td>
								<label>
									<input type="checkbox" name="delete_after_export" id="delete_after_export" value="1" />
									<?php esc_html_e( 'Delete original images from media library after export (keeps thumbnails and slideshow images)', 'photo-competition-manager' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Export Original Images', 'photo-competition-manager' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle export actions.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['action'] ) || ! isset( $_POST['photo_competition_export_nonce'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			return;
		}

		$action = sanitize_key( $_POST['action'] );

		if ( 'export_votes' === $action ) {
			check_admin_referer( 'photo_competition_export_votes', 'photo_competition_export_nonce' );
			$this->export_votes();
		}

		if ( 'export_uploading_users' === $action ) {
			check_admin_referer( 'photo_competition_export_uploading_users', 'photo_competition_export_nonce' );
			$this->export_uploading_users();
		}

		if ( 'export_originals' === $action ) {
			check_admin_referer( 'photo_competition_export_originals', 'photo_competition_export_nonce' );
			$this->export_original_images();
		}
	}

	/**
	 * Export votes for a competition to a CSV file, separated by category.
	 *
	 * The rows come from votes_csv_rows().
	 *
	 * @return void
	 */
	private function export_votes(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$competition_id = isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0;
		if ( ! $competition_id ) {
			return;
		}

		$export = $this->votes_export( $competition_id );
		if ( null === $export ) {
			add_settings_error( 'photo_competition_export', 'no_votes', __( 'That competition has no votes to export.', 'photo-competition-manager' ), 'warning' );
			return;
		}

		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename=' . $export['filename'] );

		$output = fopen( 'php://output', 'w' );
		foreach ( $export['rows'] as $row ) {
			fputcsv( $output, sanitize_csv_row( $row ) );
		}

		// phpcs:ignore
		fclose( $output );
		exit;
	}

	/**
	 * A competition's votes CSV, archived or not.
	 *
	 * @since 0.8.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return array{filename: string, rows: array<int, array<int, int|string>>}|null Null when it has no votes that count.
	 */
	public function votes_export( int $competition_id ): ?array {
		// Votes on a disqualified entry don't count, and a substitute or an entry left out of the run has none.
		$competition = $this->competitions_repository->find( $competition_id, true );
		$judged      = $competition ? ( new Competition_Workflow( $this->competitions_repository, $this->images_repository ) )->judged_entries( $competition ) : array();
		$rows        = $this->votes_csv_rows( $this->votes_repository->get_votes_by_competition( $competition_id ), $judged );
		if ( ! $rows ) {
			return null;
		}

		return array(
			'filename' => $this->export_filename( 'votes', $competition_id, 'csv' ),
			'rows'     => $rows,
		);
	}

	/**
	 * The votes CSV's rows, one section per category.
	 *
	 * Columns are aligned across all categories using the entries' random_number: a member's one
	 * number, or in an interclub competition each image's number within its category. A number
	 * with more than one image in a category gets a column per image (Image #7a, Image #7b),
	 * in image ID order, and each category's header names the file in those columns, as the
	 * originals ZIP does. If a column has no entry in a category, it shows 0 for all voters.
	 * Votes for entries that no longer exist are left out.
	 *
	 * @since 0.4.0
	 *
	 * @param object[] $votes  The competition's votes.
	 * @param object[] $images The competition's entries.
	 * @return array<int, array<int, int|string>> Rows, not yet made safe for a spreadsheet.
	 */
	public function votes_csv_rows( array $votes, array $images ): array {
		// Each image is filed under its category and number, in image ID order. A member enters
		// every image under their one number, so a number can hold more than one image in a category.
		usort( $images, static fn( $a, $b ) => (int) $a->id <=> (int) $b->id );
		$members          = $this->members_repository->find_many( array_column( $images, 'member_id' ) );
		$image_ids_by_cat = array(); // category => random_number => image IDs.
		$filename_by_id   = array(); // image_id => filename, for the images still entered.
		$widths           = array(); // random_number => columns: its most images in one category.
		foreach ( $images as $image ) {
			$random_number = (int) $image->random_number;

			$image_ids_by_cat[ $image->category ][ $random_number ][] = (int) $image->id;
			$filename_by_id[ (int) $image->id ]                       = Entries::readable_filename( $image, $members[ (int) $image->member_id ] ?? null );
			$widths[ $random_number ]                                 = max( $widths[ $random_number ] ?? 0, count( $image_ids_by_cat[ $image->category ][ $random_number ] ) );
		}
		ksort( $widths, SORT_NUMERIC );

		// A number with more than one image in a category gets a column per image in every
		// category, so the columns line up: Image #7, or Image #7a and Image #7b. A split column's
		// header names its file in each category, since voting shows both images as #7.
		$columns = array();
		foreach ( $widths as $random_number => $width ) {
			for ( $slot = 0; $slot < $width; $slot++ ) {
				$columns[] = array(
					'number' => $random_number,
					'slot'   => $slot,
					'suffix' => $width > 1 ? chr( ord( 'a' ) + $slot ) : '',
				);
			}
		}

		// Group votes by category, then by voter, then by image_id.
		// Skip votes for images that no longer exist.
		$votes_by_category = array();
		$voter_labels      = array();
		$labels            = $this->votes_repository->voter_labels( $votes );
		foreach ( $votes as $key => $vote ) {
			$image_id = (int) $vote->image_id;

			// Skip votes for deleted/non-existent images.
			if ( ! isset( $filename_by_id[ $image_id ] ) ) {
				continue;
			}

			$category = $vote->category;
			// A judge's vote is keyed by judge ID, so judges never share a column.
			$voter                  = empty( $vote->judge_id ) ? $labels[ $key ] : 'judge:' . (int) $vote->judge_id;
			$voter_labels[ $voter ] = $labels[ $key ];

			if ( ! isset( $votes_by_category[ $category ] ) ) {
				$votes_by_category[ $category ] = array();
			}
			if ( ! isset( $votes_by_category[ $category ][ $voter ] ) ) {
				$votes_by_category[ $category ][ $voter ] = array();
			}

			// Store vote keyed by image_id.
			$votes_by_category[ $category ][ $voter ][ $image_id ] = $vote->score;
		}

		// Each category is a separate section.
		$rows = array();
		foreach ( $votes_by_category as $category => $votes_by_voter ) {
			// Category header.
			$rows[] = array( 'Category: ' . $category );

			// The same columns in every category.
			$header = array( 'Voter' );
			foreach ( $columns as $column ) {
				$label    = 'Image #' . $column['number'] . $column['suffix'];
				$image_id = $image_ids_by_cat[ $category ][ $column['number'] ][ $column['slot'] ] ?? null;
				$filename = null === $image_id ? '' : $filename_by_id[ $image_id ];
				$header[] = '' !== $column['suffix'] && '' !== $filename ? $label . ' (' . $filename . ')' : $label;
			}
			$rows[] = $header;

			// Rows for this category, with votes in random_number order.
			ksort( $votes_by_voter ); // Sort voters alphabetically.
			foreach ( $votes_by_voter as $voter => $voter_votes ) {
				$row = array( $voter_labels[ $voter ] ?? $voter );
				foreach ( $columns as $column ) {
					$image_id = $image_ids_by_cat[ $category ][ $column['number'] ][ $column['slot'] ] ?? null;

					if ( null === $image_id ) {
						// Member didn't upload to this category - show 0.
						$row[] = 0;
					} elseif ( isset( $voter_votes[ $image_id ] ) ) {
						// Voter voted for this image.
						$row[] = (int) $voter_votes[ $image_id ];
					} else {
						// Image exists but voter didn't vote for it.
						$row[] = '';
					}
				}
				$rows[] = $row;
			}

			// Blank line between categories.
			$rows[] = array( '' );
		}

		return $rows;
	}

	/**
	 * Export the list of users who uploaded images to a CSV file, separated by category.
	 *
	 * @return void
	 */
	private function export_uploading_users(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$competition_id = isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0;
		if ( ! $competition_id ) {
			return;
		}

		$images = $this->images_repository->find_uploads( $competition_id );
		if ( empty( $images ) ) {
			return;
		}

		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename=' . $this->export_filename( 'uploading-users', $competition_id, 'csv' ) );

		$output = fopen( 'php://output', 'w' );

		// Group images by category.
		$images_by_category = array();
		foreach ( $images as $image ) {
			$category = $image->category;
			if ( ! isset( $images_by_category[ $category ] ) ) {
				$images_by_category[ $category ] = array();
			}
			$images_by_category[ $category ][] = $image;
		}

		$members = $this->members_repository->find_many( array_column( $images, 'member_id' ) );

		// Write each category as a separate section.
		foreach ( $images_by_category as $category => $category_images ) {
			// Write category header.
			fputcsv( $output, sanitize_csv_row( array( 'Category: ' . $category ) ) );
			fputcsv( $output, sanitize_csv_row( array( 'ID', 'Name', 'Email' ) ) );

			// Build user list for this category.
			$users = array();
			foreach ( $category_images as $image ) {
				$member  = $members[ (int) $image->member_id ] ?? null;
				$users[] = array(
					'random_number' => $image->random_number,
					'name'          => $member ? $member->name : '',
					'email'         => $member ? $member->email : '',
				);
			}

			// Sort by random number.
			usort(
				$users,
				function ( $a, $b ) {
					return $a['random_number'] - $b['random_number'];
				}
			);

			foreach ( $users as $user ) {
				fputcsv(
					$output,
					sanitize_csv_row(
						array(
							$user['random_number'],
							$user['name'],
							$user['email'],
						)
					)
				);
			}

			// Add blank line between categories.
			fputcsv( $output, array( '' ) );
		}

		// phpcs:ignore
		fclose( $output );
		exit;
	}

	/**
	 * Export original images to a ZIP file.
	 *
	 * @return void
	 */
	private function export_original_images(): void {
		// Nonce is verified in handle_actions() before this method is called.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$competition_id = isset( $_POST['competition_id'] ) ? absint( $_POST['competition_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$delete_after_export = isset( $_POST['delete_after_export'] ) && '1' === $_POST['delete_after_export'];

		if ( ! $competition_id ) {
			return;
		}

		// Once the download starts, a refusal can't be shown.
		if ( $delete_after_export ) {
			$allowed = $this->entries->can_discard_originals( Actor::admin(), $competition_id );
			if ( is_wp_error( $allowed ) ) {
				wp_die( esc_html( $allowed->get_error_message() ) );
			}
		}

		$originals = $this->entries->originals( $competition_id );
		if ( empty( $originals ) ) {
			wp_die( esc_html__( 'No original images found for this competition.', 'photo-competition-manager' ) );
		}

		$zip_path = $this->build_originals_zip( $competition_id, $originals );
		if ( is_wp_error( $zip_path ) ) {
			wp_die( esc_html( $zip_path->get_error_message() ) );
		}

		// Send the ZIP file to the browser.
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename=' . $this->export_filename( 'originals', $competition_id, 'zip' ) );
		header( 'Content-Length: ' . filesize( $zip_path ) );

		// Streamed, since a ZIP of full-size originals can be bigger than PHP's memory limit.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		$sent = readfile( $zip_path );

		// Originals WordPress won't delete keep their IDs and are logged, so a retry picks them up.
		if ( $delete_after_export && false !== $sent ) {
			// Only the ones in the ZIP: an entry may have been added since.
			$this->entries->discard_originals( Actor::admin(), $competition_id, array_keys( $originals ) );
		}

		exit;
	}

	/**
	 * The name an export downloads as: the prefix and the competition's slug, archived or not.
	 *
	 * @since 0.7.0
	 * @since 0.8.0 Names every export, not only the originals ZIP.
	 *
	 * @param string $prefix         What the file holds, e.g. 'votes'.
	 * @param int    $competition_id Competition ID, used when the competition is gone.
	 * @param string $extension      File extension.
	 * @return string File name.
	 */
	private function export_filename( string $prefix, int $competition_id, string $extension ): string {
		$competition = $this->competitions_repository->find( $competition_id, true );

		return $prefix . '-' . ( $competition ? $competition->slug : $competition_id ) . '.' . $extension;
	}

	/**
	 * Build a ZIP of a competition's originals at the size they were uploaded.
	 *
	 * @since 0.4.0
	 * @since 0.7.0 Takes each original's name in the ZIP with its path.
	 *
	 * @param int                                           $competition_id Competition ID, which starts the temporary file's name.
	 * @param array<int, array{path: string, name: string}> $originals      The originals, from Entries::originals().
	 * @return string|WP_Error Path of the ZIP file, deleted when the request ends.
	 */
	public function build_originals_zip( int $competition_id, array $originals ) {
		// Outside uploads, which the web server may serve, and under a random name.
		$zip_path = wp_tempnam( $this->export_filename( 'originals', $competition_id, 'zip' ) );

		// However the request ends: after the download, a cancelled one, a timeout or a fatal error.
		add_action(
			'shutdown',
			static function () use ( $zip_path ) {
				wp_delete_file( $zip_path );
			}
		);

		// Create ZIP archive.
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'zip_failed', __( 'Could not create ZIP file.', 'photo-competition-manager' ) );
		}

		foreach ( $originals as $original ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false is handled below.
			if ( ! @$zip->addFile( $original['path'], $original['name'] ) ) {
				$zip->close();
				return new WP_Error( 'zip_failed', __( 'Could not create ZIP file.', 'photo-competition-manager' ) );
			}
		}

		// The files are only read here, so this is where a vanished or unreadable original shows up.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false is handled below.
		if ( ! @$zip->close() ) {
			return new WP_Error( 'zip_failed', __( 'Could not create ZIP file.', 'photo-competition-manager' ) );
		}

		return $zip_path;
	}
}
