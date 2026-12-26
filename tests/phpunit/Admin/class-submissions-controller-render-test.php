<?php
/**
 * Golden-master snapshot tests for Submissions_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#40).
 * Nonces, upload-link tokens, and non-rollback auto-increment IDs are
 * normalized so snapshots do not churn per run.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Submissions_Controller;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Upload_Token_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Submissions_Controller
 */
class Submissions_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Competitions_Repository */
	private $competitions;

	/** @var Members_Repository */
	private $members;

	/** @var Images_Repository */
	private $images;

	/** @var Votes_Repository */
	private $votes;

	/** @var Submissions_Controller */
	private $controller;

	/**
	 * Files written to the uploads directory during a test, cleaned up in tear_down().
	 *
	 * @var array<int,string>
	 */
	private $written_files = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/photo-upload/' ) ) ) );
		$this->competitions = new Competitions_Repository();
		$this->members      = new Members_Repository();
		$this->images       = new Images_Repository();
		$this->votes        = new Votes_Repository();
		$this->controller   = new Submissions_Controller(
			$this->competitions,
			$this->members,
			$this->images,
			$this->votes
		);
	}

	public function tear_down(): void {
		foreach ( $this->written_files as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		$this->written_files = array();
		parent::tear_down();
	}

	/**
	 * Render the page and return normalized HTML.
	 *
	 * @param array<int,int> $competition_ids Competition IDs to normalize; these
	 *                                        are not stable across test runs
	 *                                        because MySQL does not roll back
	 *                                        auto-increment counters with the
	 *                                        transactional test rollback, so
	 *                                        byte-exact comparison would
	 *                                        otherwise churn on every run.
	 * @param array<int,int> $member_ids      Member IDs to normalize, same reason.
	 * @param array<int,int> $image_ids       Image (submission) IDs to normalize, same reason.
	 */
	private function render_normalized( array $competition_ids = array(), array $member_ids = array(), array $image_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		// Normalize per-run nonces: _wpnonce=<10 hex> and nonce field values.
		$html = preg_replace( '/(_wpnonce=)[a-f0-9]{10}/', '$1NONCE', $html );
		$html = preg_replace( '/(name="_wpnonce" value=")[a-f0-9]{10}/', '$1NONCE', $html );

		// Normalize the referer hidden field wp_nonce_field() emits by default;
		// its value is the current REQUEST_URI, which is test-runner dependent.
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );

		// Normalize per-run upload tokens embedded in "View/Edit Uploads" links:
		// generate_upload_url() mints a fresh 64-char hex token whenever no
		// unexpired token exists yet for the member/competition pair.
		$html = preg_replace( '/token=[a-f0-9]{64}/', 'token=TOKEN', $html );

		// Normalize the submissions table's "Submitted" column: Images_Repository::create()
		// always stamps created_at with the current time (it ignores any
		// caller-supplied override), so the formatted date/time is wall-clock
		// dependent and would otherwise churn between the two required test runs.
		$html = preg_replace( '/<td>[A-Z][a-z]+ \d{1,2}, \d{4} \d{1,2}:\d{2} (?:am|pm)<\/td><\/tr>/', '<td>SUBMITTED</td></tr>', $html );

		// Normalize non-deterministic auto-increment competition IDs, scoped to
		// the specific contexts where a competition ID legitimately appears:
		// the filter dropdown's <option value="..."> and the "competition_id="
		// hidden-input/query-arg contexts used by the action forms. A
		// document-wide digit replacement is too broad and would collide with
		// unrelated numbers (random numbers, scores, vote counts) elsewhere on
		// the page.
		foreach ( $competition_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/<option value="' . $id_pattern . '"/', '<option value="ID"', $html );
			$html       = preg_replace( '/competition_id=' . $id_pattern . '(?!\d)/', 'competition_id=ID', $html );
			$html       = preg_replace( '/name="competition_id" value="' . $id_pattern . '"/', 'name="competition_id" value="ID"', $html );
		}

		// Normalize non-deterministic auto-increment member IDs, scoped to the
		// member filter dropdown's <option value="..."> and the status form's member_id; the row checkbox
		// values are image IDs, not member IDs, so no collision there.
		foreach ( $member_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/<option value="' . $id_pattern . '"/', '<option value="ID"', $html );
			$html       = preg_replace( '/name="member_id" value="' . $id_pattern . '"/', 'name="member_id" value="ID"', $html );
		}

		// Normalize non-deterministic auto-increment image (submission) IDs,
		// scoped to the row checkbox value, the status buttons' names and the file names.
		foreach ( $image_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/name="image_ids\[\]" value="' . $id_pattern . '"/', 'name="image_ids[]" value="ID"', $html );
			$html       = preg_replace( '/name="entry_status\[' . $id_pattern . '\]"/', 'name="entry_status[ID]"', $html );
			$html       = preg_replace( '/-' . $id_pattern . '\.jpg/', '-ID.jpg', $html );
		}

		// Fold numeric &#038; to &amp; so snapshots are agnostic to which
		// ampersand entity WordPress emits (esc_url uses &#038;, esc_attr
		// &amp;; core has changed usage between releases).
		$html = preg_replace( '/&#0*38;/', '&amp;', $html );

		return $html;
	}

	/**
	 * Assert live output equals the stored snapshot (see Matches_Snapshot).
	 *
	 * @param string         $scenario        Snapshot scenario name.
	 * @param array<int,int> $competition_ids Competition IDs to normalize before comparing.
	 * @param array<int,int> $member_ids      Member IDs to normalize before comparing.
	 * @param array<int,int> $image_ids       Image (submission) IDs to normalize before comparing.
	 */
	private function assert_matches_snapshot( string $scenario, array $competition_ids = array(), array $member_ids = array(), array $image_ids = array() ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/submissions-render', $scenario, $this->render_normalized( $competition_ids, $member_ids, $image_ids ) );
	}

	/**
	 * Seed a competition and return its ID.
	 *
	 * @param string      $title      Title.
	 * @param string      $slug       Slug.
	 * @param array|null  $categories Category config; null uses global defaults.
	 * @param bool        $archived   Whether to archive the competition immediately.
	 * @param string|null $created_at Explicit created_at to force a deterministic
	 *                                Competitions_Repository::all() DESC ordering
	 *                                when a scenario seeds more than one competition;
	 *                                MySQL does not guarantee tie-break order for
	 *                                equal auto-assigned timestamps.
	 */
	private function seed_competition( string $title, string $slug, ?array $categories = null, bool $archived = false, ?string $created_at = null ): int {
		$settings = array();
		if ( null !== $categories ) {
			$settings['categories'] = $categories;
		}

		$id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => $slug,
				'open_date'  => null,
				'close_date' => null,
				'settings'   => $settings,
			)
		);

		if ( null !== $created_at ) {
			$this->force_created_at( $this->competitions->table(), (int) $id, $created_at );
		}

		if ( $archived ) {
			$this->competitions->archive( $id );
		}

		return (int) $id;
	}

	/**
	 * Force a row's created_at directly, bypassing repository timestamp
	 * auto-assignment, to make ORDER BY created_at DESC deterministic in tests.
	 *
	 * @param string $table      Table name.
	 * @param int    $id         Row ID.
	 * @param string $created_at Timestamp to set.
	 */
	private function force_created_at( string $table, int $id, string $created_at ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $table, array( 'created_at' => $created_at ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Seed a member and return its ID.
	 *
	 * @param string $name  Member name.
	 * @param string $email Member email.
	 */
	private function seed_member( string $name, string $email ): int {
		return (int) $this->members->create(
			array(
				'name'  => $name,
				'email' => $email,
				'grade' => 'beginner',
			)
		);
	}

	/**
	 * Seed an image record and return its ID.
	 *
	 * @param int   $competition_id Competition ID.
	 * @param array $overrides      Field overrides.
	 */
	private function seed_image( int $competition_id, array $overrides = array() ): int {
		$data = array_merge(
			array(
				'competition_id' => $competition_id,
				'member_id'      => 42,
				'category'       => 'colour',
				'filename'       => 'photo.jpg',
				'random_number'  => 7,
			),
			$overrides
		);

		return (int) $this->images->create( $data );
	}

	/**
	 * Write a full-size and thumbnail file to the uploads dir so the
	 * submissions table renders the "image available" thumbnail branch
	 * instead of "Unavailable".
	 *
	 * @param string $slug     Competition slug.
	 * @param string $category Category slug.
	 * @param string $filename Image filename.
	 */
	private function write_submission_files( string $slug, string $category, string $filename ): void {
		$uploads = wp_upload_dir();
		$folder  = trailingslashit( $uploads['basedir'] ) . 'competitions/' . $slug . '/' . $category;

		wp_mkdir_p( $folder );

		$info  = pathinfo( $filename );
		$base  = $info['filename'] ?? $filename;
		$ext   = isset( $info['extension'] ) && '' !== $info['extension'] ? '.' . $info['extension'] : '';
		$thumb = $base . '-thumb' . $ext;

		$full_path  = trailingslashit( $folder ) . $filename;
		$thumb_path = trailingslashit( $folder ) . $thumb;

		file_put_contents( $full_path, 'full' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $thumb_path, 'thumb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		// A fixed modified time, so the URLs' ?v= doesn't change the snapshot.
		touch( $full_path, 1767225600 );
		touch( $thumb_path, 1767225600 );

		$this->written_files[] = $full_path;
		$this->written_files[] = $thumb_path;
	}

	/**
	 * Mark an upload token as opened, for a member/competition pair.
	 *
	 * @param int $member_id      Member ID.
	 * @param int $competition_id Competition ID.
	 */
	private function mark_upload_link_opened( int $member_id, int $competition_id ): void {
		$repo  = new Upload_Token_Repository();
		$token = $repo->find_or_create( $member_id, $competition_id );
		$repo->find_valid_token( $token->token );
	}

	/*
	 * -----------------------------------------------------------------
	 * Scenarios.
	 * -----------------------------------------------------------------
	 */

	public function test_with_no_competitions_there_is_nothing_to_filter_or_upload_to(): void {
		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//div[@class="wrap"]/h1' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[@class="wrap"]/p' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
	}

	public function test_with_no_submissions_there_is_nothing_to_delete_and_no_one_in_the_status_table(): void {
		$this->seed_competition( 'Spring Show', 'spring-show' );

		$html   = $this->render_normalized();
		$status = '//h3[.="Submission Status"]/following-sibling::table';

		$this->assertSame( 0, $this->count_matching( $html, '//form[@id="bulk-delete-form"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $status . '/thead//th[.="Colour"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, $status . '/tbody/tr' ) );
	}

	public function test_render_selected_competition_with_null_settings_does_not_deprecate(): void {
		// Competitions created without a settings payload persist a literal NULL
		// in the settings column. Selecting such a competition on the
		// submissions screen previously passed that NULL straight to
		// json_decode(), which is deprecated on PHP 8.1+.
		global $wpdb;
		$comp_id = $this->seed_competition( 'No Settings Show', 'no-settings-show' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->competitions->table(), array( 'settings' => null ), array( 'id' => $comp_id ), array( '%s' ), array( '%d' ) );

		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		$json_decode_deprecations = array();
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$json_decode_deprecations ) {
				if ( false !== strpos( $errstr, 'json_decode' ) ) {
					$json_decode_deprecations[] = $errstr;
				}
				return true;
			},
			E_DEPRECATED
		);

		try {
			ob_start();
			$this->controller->render();
			$html = (string) ob_get_clean();
		} finally {
			restore_error_handler();
		}

		$this->assertSame( array(), $json_decode_deprecations, 'Rendering a null-settings competition must not emit a json_decode() deprecation.' );
		// The selected competition still renders its admin action forms.
		$this->assertStringContainsString( 'name="competition_id" value="' . $comp_id . '"', $html );
	}

	public function test_a_competition_with_no_settings_offers_the_clubs_categories(): void {
		// Like the upload page, a competition without settings takes the club's categories.
		global $wpdb;
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'categories' => array( array( 'slug' => 'nature', 'label' => 'Nature', 'quota' => 1 ) ) ) ) );
		$comp_id = $this->seed_competition( 'No Settings Show', 'no-settings-show' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $this->competitions->table(), array( 'settings' => null ), array( 'id' => $comp_id ), array( '%s' ), array( '%d' ) ) );
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#<select name="category" id="admin-upload-category"[^>]*>.*<option value="nature">Nature</option>#s', $html );
		// The status summary has a column for the club's category.
		$this->assertStringContainsString( '<th>Nature</th>', $html );
	}

	public function test_render_happy_path(): void {
		// Two competitions, one archived (exercises the "(Archived)" label in
		// the filter dropdown). Explicit, distinct created_at values keep the
		// Competitions_Repository::all() ORDER BY created_at DESC list
		// deterministic -- MySQL does not guarantee tie-break order when both
		// rows would otherwise share the same auto-assigned timestamp.
		$archived_id = $this->seed_competition( 'Winter Salon', 'winter-salon', null, true, '2026-01-02 00:00:00' );
		$comp_id     = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 2,
				),
				array(
					'slug'  => 'mono',
					'label' => 'Mono',
					'quota' => 1,
				),
			),
			false,
			'2026-01-01 00:00:00'
		);

		$ada   = $this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$grace = $this->seed_member( 'Grace Hopper', 'grace@example.com' );

		// Ada: two colour submissions (quota met), no mono (quota not met).
		// One of the two colour images has real files on disk (thumbnail
		// branch); the other does not (Unavailable branch).
		$this->write_submission_files( 'spring-show', 'colour', 'ada-sunset.jpg' );
		$ada_img_1 = $this->seed_image(
			$comp_id,
			array(
				'member_id'     => $ada,
				'category'      => 'colour',
				'filename'      => 'ada-sunset.jpg',
				'random_number' => 3,
			)
		);
		$ada_img_2 = $this->seed_image(
			$comp_id,
			array(
				'member_id'     => $ada,
				'category'      => 'colour',
				'filename'      => 'ada-harbour.jpg',
				'random_number' => 3,
			)
		);

		// Grace: one mono submission (quota met), no colour (quota not met).
		$grace_img = $this->seed_image(
			$comp_id,
			array(
				'member_id'     => $grace,
				'category'      => 'mono',
				'filename'      => 'grace-portrait.jpg',
				'random_number' => 5,
			)
		);

		// Votes on one image so total-score/vote-count columns are non-empty.
		Vote_Fixtures::cast_by_link( $comp_id, 'colour', 101, array( $ada_img_1 => 8 ) );
		Vote_Fixtures::cast_by_link( $comp_id, 'colour', 102, array( $ada_img_1 => 6 ) );

		// Ada's upload link has been opened; Grace's has not, and neither has
		// opened their voting link -- exercises both tracking-column states.
		$this->mark_upload_link_opened( $ada, $comp_id );

		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		$this->assert_matches_snapshot(
			'happy-path',
			array( $archived_id, $comp_id ),
			array( $ada, $grace ),
			array( $ada_img_1, $ada_img_2, $grace_img )
		);
	}

	public function test_filtering_by_member_lists_only_their_entries(): void {
		$comp_id = $this->seed_competition(
			'Autumn Exhibition',
			'autumn-exhibition',
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			)
		);

		$ada   = $this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$grace = $this->seed_member( 'Grace Hopper', 'grace@example.com' );

		$this->seed_image(
			$comp_id,
			array(
				'member_id'     => $ada,
				'category'      => 'colour',
				'filename'      => 'ada-photo.jpg',
				'random_number' => 1,
			)
		);
		$grace_img = $this->seed_image(
			$comp_id,
			array(
				'member_id'     => $grace,
				'category'      => 'colour',
				'filename'      => 'grace-photo.jpg',
				'random_number' => 2,
			)
		);

		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
				'member_id'      => (string) $grace,
			)
		);

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="member_id"]/option[@selected][@value="' . $grace . '"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//form[@id="bulk-delete-form"]//input[@type="checkbox"][@value="' . $grace_img . '"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//form[@id="bulk-delete-form"]//tbody/tr' ) );
	}

	/**
	 * Render the entries of one competition with one entry, given the club's upload page.
	 *
	 * @param string $club_upload_page Club upload page URL, or '' for none.
	 * @return string Rendered HTML.
	 */
	private function render_one_entry( string $club_upload_page ): string {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => $club_upload_page ) ) ) );
		$comp_id = $this->seed_competition( 'Autumn Exhibition', 'autumn-exhibition' );
		$this->seed_image(
			$comp_id,
			array(
				'member_id' => $this->seed_member( 'Ada Lovelace', 'ada@example.com' ),
				'category'  => 'colour',
				'filename'  => 'ada-photo.jpg',
			)
		);
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		return (string) ob_get_clean();
	}

	public function test_the_summary_counts_only_a_members_entered_images_against_the_quota(): void {
		$comp_id   = $this->seed_competition(
			'Interclub',
			'interclub',
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 2,
				),
			)
		);
		$member_id = $this->seed_member( 'Lee Camera Club', 'lee@example.com' );
		foreach ( array( 'entered', 'substitute', 'disqualified' ) as $status ) {
			$this->seed_image(
				$comp_id,
				array(
					'member_id'    => $member_id,
					'filename'     => $status . '.jpg',
					'entry_status' => $status,
				)
			);
		}
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#font-weight: bold;">1/2</td>#', $html );
	}

	public function test_the_submitted_photos_come_before_the_submission_status(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		$this->seed_image( $comp_id, array( 'member_id' => $this->seed_member( 'Ada Lovelace', 'ada@example.com' ) ) );
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Submission Status', $html );
		$this->assertStringContainsString( 'id="bulk-delete-form"', $html );
		$this->assertLessThan( strpos( $html, 'Submission Status' ), strpos( $html, 'id="bulk-delete-form"' ) );
	}

	public function test_with_no_submissions_the_notice_comes_before_the_submission_status(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		$this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Ada Lovelace', substr( $html, (int) strpos( $html, 'Submission Status' ) ) );
		$this->assertStringContainsString( 'No submissions', $html );
		$this->assertLessThan( strpos( $html, 'Submission Status' ), strpos( $html, 'No submissions' ) );
	}

	public function test_each_entry_shows_its_photographer_and_the_status_changes_it_allows(): void {
		$comp_id    = (int) $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Interclub',
				'slug'       => 'interclub',
				'open_date'  => null,
				'close_date' => null,
				'settings'   => array(
					'interclub'  => array(
						'enabled'            => true,
						'substitutes'        => 1,
						'photographer_limit' => 0,
					),
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
				),
			)
		);
		$member_id  = $this->seed_member( 'Lee Camera Club', 'lee@example.com' );
		$substitute = $this->seed_image(
			$comp_id,
			array(
				'member_id'    => $member_id,
				'filename'     => 'substitute.jpg',
				'photographer' => 'Bob Byrne',
				'entry_status' => 'substitute',
			)
		);
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'form="photo-comp-photographer-form-' . $substitute . '" name="photographer" value="Bob Byrne"', $html );
		preg_match_all( '#name="entry_status\[' . $substitute . '\]" value="([a-z]+)"#', $html, $offered );
		$this->assertSame( array( 'entered', 'disqualified' ), $offered[1] );
	}

	public function test_only_the_entrant_left_out_as_unpaid_loses_the_reinstate_button(): void {
		$comp_id = $this->seed_competition(
			'Fee Show',
			'fee-show',
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			)
		);
		$this->competitions->update(
			$comp_id,
			array(
				'entry_mode' => 'selected',
				'entry_fee'  => '€10',
			)
		);
		( new Competition_Entry() )->set_leave_out_unpaid( $this->competitions->find( $comp_id ), true );
		$entrants = new Entrants_Repository();
		$entries  = array();
		foreach ( array( 'Ada Paid' => true, 'Bob Unpaid' => false ) as $name => $paid ) {
			$member_id = $this->seed_member( $name, strtolower( strtok( $name, ' ' ) ) . '@example.com' );
			$entrants->add( $comp_id, $member_id, Entrants_Repository::SOURCE_ADMIN, $paid );
			$entries[ $name ] = $this->seed_image(
				$comp_id,
				array(
					'member_id'    => $member_id,
					'filename'     => $name . '.jpg',
					'entry_status' => 'disqualified',
				)
			);
		}
		Workflow_Fixtures::close_uploads( $comp_id );
		( new Competition_Workflow( $this->competitions ) )->finalise_entries( $comp_id );
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="entry_status[' . $entries['Ada Paid'] . ']" value="entered"', $html );
		$this->assertStringNotContainsString( 'name="entry_status[' . $entries['Bob Unpaid'] . ']"', $html );
	}

	public function test_the_summary_lists_the_members_who_may_enter_and_any_others_with_entries(): void {
		$comp_id = $this->seed_competition( 'Selected Show', 'selected-show' );
		$this->competitions->update( $comp_id, array( 'entry_mode' => 'selected' ) );
		$entrant = $this->seed_member( 'Ada Entrant', 'ada@example.com' );
		$this->seed_member( 'Bob Outsider', 'bob@example.com' );
		$former  = $this->seed_member( 'Cat Former', 'cat@example.com' );
		( new \PhotoCompetitionManager\Repository\Entrants_Repository() )->add( $comp_id, $entrant );
		// Cat entered, then was taken off the entrants.
		$this->seed_image(
			$comp_id,
			array(
				'member_id' => $former,
				'filename'  => 'cat.jpg',
			)
		);
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$summary = substr( $html, (int) strpos( $html, 'Submission Status' ) );
		$this->assertStringContainsString( '<strong>Ada Entrant</strong>', $summary );
		$this->assertStringContainsString( '<strong>Cat Former</strong>', $summary );
		$this->assertStringNotContainsString( 'Bob Outsider</strong>', $summary );
	}

	public function test_a_members_upload_link_uses_the_competitions_upload_page(): void {
		$html = $this->render_one_entry( 'https://example.com/club-upload/' );

		$this->assertMatchesRegularExpression( '#<a href="https://example.com/club-upload/\?token=[a-f0-9]{64}[^"]*"#', $html );
	}

	public function test_no_upload_link_is_shown_without_an_upload_page(): void {
		$html = $this->render_one_entry( '' );

		$this->assertStringNotContainsString( 'token=', $html );
	}

	public function test_no_upload_link_is_shown_for_a_member_who_may_no_longer_enter(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/club-upload/' ) ) ) );
		$comp_id = $this->seed_competition( 'Autumn Exhibition', 'autumn-exhibition' );
		$ada     = $this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$this->seed_image(
			$comp_id,
			array(
				'member_id' => $ada,
				'category'  => 'colour',
				'filename'  => 'ada-photo.jpg',
			)
		);
		// Ada no longer carries the competition's type.
		$this->members->set_type( $ada, null );
		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-submissions',
				'competition_id' => (string) $comp_id,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'ada-lovelace-colour-', $html );
		$this->assertStringNotContainsString( 'token=', $html );
	}
}
