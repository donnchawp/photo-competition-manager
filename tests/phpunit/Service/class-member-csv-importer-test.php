<?php
/**
 * Tests for Member_CSV_Importer.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Member_CSV_Importer;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use WP_UnitTestCase;

class Member_CSV_Importer_Test extends WP_UnitTestCase {

	use \PhotoCompetitionManager\Tests\Temp_Uploads;

	/**
	 * @var Member_CSV_Importer
	 */
	private $importer;

	/**
	 * @var Members_Repository
	 */
	private $members_repo;

	public function setUp(): void {
		parent::setUp();

		$this->members_repo = new Members_Repository();
		$this->importer     = new Member_CSV_Importer( $this->members_repo );
		$this->accept_temp_files_as_uploads();
	}

	public function tearDown(): void {
		$this->remove_tmp_files();
		parent::tearDown();
	}

	// ---------------------------------------------------------------
	// import() — validation
	// ---------------------------------------------------------------

	public function test_import_rejects_missing_file(): void {
		$result = $this->importer->import( array( 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE ) );

		$this->assertWPError( $result );
		$this->assertSame( 'upload_failed', $result->get_error_code() );
	}

	public function test_import_refuses_a_file_that_was_not_uploaded_over_http(): void {
		$this->refuse_temp_files_as_uploads();

		$result = $this->importer->import( $this->csv_upload( "name,email\nAnn Example,ann@example.com\n" ) );

		$this->assertWPError( $result );
		$this->assertSame( 'security_check_failed', $result->get_error_code() );
		$this->assertNull( $this->members_repo->find_by_email( 'ann@example.com' ) );
	}

	public function test_import_rejects_non_csv_extension(): void {
		$file = $this->csv_upload( 'name,email', 'members.xlsx' );

		$result = $this->importer->import( $file );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_file_type', $result->get_error_code() );
	}

	public function test_import_rejects_empty_csv(): void {
		$file = $this->csv_upload( '' );

		$result = $this->importer->import( $file );

		$this->assertWPError( $result );
		$this->assertSame( 'empty_file', $result->get_error_code() );
	}

	// ---------------------------------------------------------------
	// import() — with header row
	// ---------------------------------------------------------------

	public function test_import_creates_new_members_with_header(): void {
		$csv  = "name,email,grade,active\n";
		$csv .= "Alice,alice@example.com,beginner,1\n";
		$csv .= "Bob,bob@example.com,advanced,1\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertIsArray( $result );
		$this->assertSame( 2, $result['imported'] );
		$this->assertSame( 0, $result['updated'] );
		$this->assertSame( 0, $result['skipped'] );

		$alice = $this->members_repo->find_by_email( 'alice@example.com' );
		$this->assertNotNull( $alice );
		$this->assertSame( 'Alice', $alice->name );
		$this->assertSame( 'beginner', $alice->grade );
	}

	public function test_import_updates_existing_member_by_email(): void {
		$this->members_repo->create(
			array(
				'name'   => 'Old Name',
				'email'  => 'alice@example.com',
				'grade'  => 'beginner',
				'active' => 1,
			)
		);

		$csv  = "name,email,grade,active\n";
		$csv .= "Alice Updated,alice@example.com,advanced,1\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 0, $result['imported'] );
		$this->assertSame( 1, $result['updated'] );

		$alice = $this->members_repo->find_by_email( 'alice@example.com' );
		$this->assertSame( 'Alice Updated', $alice->name );
		$this->assertSame( 'advanced', $alice->grade );
	}

	public function test_import_skips_rows_with_missing_name_or_email(): void {
		$csv  = "name,email,grade,active\n";
		$csv .= ",alice@example.com,beginner,1\n";
		$csv .= "Bob,,beginner,1\n";
		$csv .= "Charlie,charlie@example.com,beginner,1\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 2, $result['skipped'] );
		$this->assertCount( 2, $result['errors'] );
	}

	public function test_import_skips_rows_with_invalid_email(): void {
		$csv  = "name,email,grade,active\n";
		$csv .= "Alice,not-an-email,beginner,1\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 0, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertCount( 1, $result['errors'] );
	}

	public function test_import_skips_empty_rows(): void {
		$csv  = "name,email,grade,active\n";
		$csv .= "Alice,alice@example.com,beginner,1\n";
		$csv .= ",,,\n";
		$csv .= "Bob,bob@example.com,beginner,1\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 2, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
	}

	/**
	 * Excel's "CSV UTF-8" files start with a byte order mark, which hid the
	 * header row, so columns were read by position (#462).
	 */
	public function test_import_reads_columns_by_header_in_a_file_with_a_bom(): void {
		$result = $this->importer->import(
			$this->csv_upload( "\xEF\xBB\xBFname,email,committee,grade\nAlice,alice@example.com,1,advanced\n" )
		);

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 1, $result['total'] );
		$alice = $this->members_repo->find_by_email( 'alice@example.com' );
		$this->assertSame( 'Alice', $alice->name );
		$this->assertSame( 'advanced', $alice->grade );
		$this->assertEquals( 1, $alice->committee );
	}

	// ---------------------------------------------------------------
	// import() — without header row
	// ---------------------------------------------------------------

	public function test_import_handles_headerless_csv(): void {
		$csv  = "Alice,alice@example.com,beginner,1\n";
		$csv .= "Bob,bob@example.com,advanced,0\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 2, $result['imported'] );

		$alice = $this->members_repo->find_by_email( 'alice@example.com' );
		$this->assertNotNull( $alice );
		$this->assertSame( 'Alice', $alice->name );
		$this->assertSame( 1, (int) $alice->active );
		$this->assertSame( 0, (int) $this->members_repo->find_by_email( 'bob@example.com' )->active );
	}

	/**
	 * The byte order mark isn't part of the first member's name (#462).
	 */
	public function test_import_leaves_the_bom_out_of_the_first_name_in_a_headerless_file(): void {
		$result = $this->importer->import( $this->csv_upload( "\xEF\xBB\xBFAlice,alice@example.com,beginner,1\n" ) );

		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 'Alice', $this->members_repo->find_by_email( 'alice@example.com' )->name );
	}

	public function test_import_reactivates_deactivated_member_by_original_address(): void {
		$id = $this->members_repo->create(
			array(
				'name'   => 'Alice',
				'email'  => 'alice@example.com',
				'grade'  => 'beginner',
				'active' => 0,
			)
		);

		$csv  = "name,email,grade,active\n";
		$csv .= "Alice,alice@example.com,beginner,1\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 0, $result['imported'] );
		$this->assertSame( 1, $result['updated'] );

		$alice = $this->members_repo->find( $id );
		$this->assertSame( 'alice@example.com', $alice->email );
		$this->assertEquals( 1, $alice->active );
	}

	// ---------------------------------------------------------------
	// import() — active/committee normalization
	// ---------------------------------------------------------------

	public function test_import_normalizes_active_field(): void {
		$csv  = "name,email,grade,active\n";
		$csv .= "A,a@example.com,beginner,yes\n";
		$csv .= "B,b@example.com,beginner,true\n";
		$csv .= "C,c@example.com,beginner,0\n";
		$csv .= "D,d@example.com,beginner,no\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 4, $result['imported'] );

		$a = $this->members_repo->find_by_email( 'a@example.com' );
		$c = $this->members_repo->find_by_email( 'c@example.com' );
		$this->assertEquals( 1, $a->active );
		$this->assertEquals( 0, $c->active );
	}

	public function test_import_normalizes_committee_field(): void {
		$csv  = "name,email,grade,active,committee\n";
		$csv .= "A,a@example.com,beginner,1,yes\n";
		$csv .= "B,b@example.com,beginner,1,0\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 2, $result['imported'] );

		$a = $this->members_repo->find_by_email( 'a@example.com' );
		$b = $this->members_repo->find_by_email( 'b@example.com' );
		$this->assertEquals( 1, $a->committee );
		$this->assertEquals( 0, $b->committee );
	}

	// ---------------------------------------------------------------
	// import() — .txt extension
	// ---------------------------------------------------------------

	public function test_import_accepts_txt_extension(): void {
		$csv = "name,email,grade\nAlice,alice@example.com,beginner\n";

		$result = $this->importer->import( $this->csv_upload( $csv, 'members.txt' ) );

		$this->assertIsArray( $result );
		$this->assertSame( 1, $result['imported'] );
	}

	// ---------------------------------------------------------------
	// import() — grades
	// ---------------------------------------------------------------

	/**
	 * Create an existing member.
	 *
	 * @param string $grade Grade slug.
	 * @return int Member ID.
	 */
	private function seed_alice( string $grade = 'intermediate' ): int {
		return (int) $this->members_repo->create(
			array(
				'name'  => 'Alice',
				'email' => 'alice@example.com',
				'grade' => $grade,
			)
		);
	}

	public function test_import_matches_grade_label_or_slug_ignoring_case(): void {
		$csv  = "name,email,grade\n";
		$csv .= "A,a@example.com,Advanced\n";
		$csv .= "B,b@example.com,advanced\n";
		$csv .= "C,c@example.com,ADVANCED\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 3, $result['imported'] );
		foreach ( array( 'a', 'b', 'c' ) as $who ) {
			$this->assertSame( 'advanced', $this->members_repo->find_by_email( "$who@example.com" )->grade );
		}
	}

	public function test_sample_csv_imports_cleanly(): void {
		$result = $this->importer->import( $this->csv_upload( $this->importer->generate_sample_csv() ) );

		$this->assertSame( 3, $result['imported'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( 'intermediate', $this->members_repo->find_by_email( 'jane.smith@example.com' )->grade );
	}

	public function test_import_skips_new_member_without_grade(): void {
		$csv  = "name,email,grade\n";
		$csv .= "Alice,alice@example.com,\n";
		$csv .= "Bob,bob@example.com,beginner\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertNull( $this->members_repo->find_by_email( 'alice@example.com' ) );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'Row 2', $result['errors'][0] );
	}

	public function test_import_skips_new_member_when_file_has_no_grade_column(): void {
		$result = $this->importer->import( $this->csv_upload( "name,email\nAlice,alice@example.com\n" ) );

		$this->assertSame( 0, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertNull( $this->members_repo->find_by_email( 'alice@example.com' ) );
	}

	public function test_import_skips_new_member_with_unknown_grade(): void {
		$csv  = "name,email,grade\n";
		$csv .= "Bob,bob@example.com,beginner\n";
		$csv .= "Alice,alice@example.com,Expert\n";

		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertNull( $this->members_repo->find_by_email( 'alice@example.com' ) );
		$this->assertStringContainsString( 'Row 3', $result['errors'][0] );
		$this->assertStringContainsString( 'Expert', $result['errors'][0] );
	}

	public function test_import_keeps_existing_members_grade_when_cell_is_blank(): void {
		$id = $this->seed_alice();

		$result = $this->importer->import( $this->csv_upload( "name,email,grade\nAlice Renamed,alice@example.com,\n" ) );

		$this->assertSame( 1, $result['updated'] );
		$alice = $this->members_repo->find( $id );
		$this->assertSame( 'Alice Renamed', $alice->name );
		$this->assertSame( 'intermediate', $alice->grade );
	}

	public function test_import_keeps_existing_members_grade_when_file_has_no_grade_column(): void {
		$id = $this->seed_alice();

		$result = $this->importer->import( $this->csv_upload( "name,email\nAlice Renamed,alice@example.com\n" ) );

		$this->assertSame( 1, $result['updated'] );
		$this->assertSame( 'intermediate', $this->members_repo->find( $id )->grade );
	}

	public function test_import_skips_existing_member_with_unknown_grade(): void {
		$id = $this->seed_alice();

		$result = $this->importer->import( $this->csv_upload( "name,email,grade\nAlice Renamed,alice@example.com,Expert\n" ) );

		$this->assertSame( 0, $result['updated'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertStringContainsString( 'Row 2', $result['errors'][0] );
		$alice = $this->members_repo->find( $id );
		$this->assertSame( 'Alice', $alice->name );
		$this->assertSame( 'intermediate', $alice->grade );
	}

	/**
	 * Save the club's grades.
	 *
	 * @param array<int, array{label: string, slug: string}> $grades Grades.
	 */
	private function save_club_grades( array $grades ): void {
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( array( 'grades' => $grades ) ) );
	}

	public function test_import_matches_label_before_another_grades_slug(): void {
		// "Advanced" was renamed "Senior" and kept its slug, then a new
		// "Advanced" was added.
		$this->save_club_grades(
			array(
				array(
					'label' => 'Senior',
					'slug'  => 'advanced',
				),
				array(
					'label' => 'Advanced',
					'slug'  => 'advanced-2',
				),
			)
		);

		$result = $this->importer->import( $this->csv_upload( "name,email,grade\nA,a@example.com,Advanced\nB,b@example.com,senior\n" ) );

		$this->assertSame( 2, $result['imported'] );
		$this->assertSame( 'advanced-2', $this->members_repo->find_by_email( 'a@example.com' )->grade );
		$this->assertSame( 'advanced', $this->members_repo->find_by_email( 'b@example.com' )->grade );
	}

	public function test_import_matches_label_ignoring_accents_and_case(): void {
		$this->save_club_grades(
			array(
				array(
					'label' => 'Ógánach',
					'slug'  => 'oganach',
				),
			)
		);

		$result = $this->importer->import( $this->csv_upload( "name,email,grade\nA,a@example.com,ÓGÁNACH\n" ) );

		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 'oganach', $this->members_repo->find_by_email( 'a@example.com' )->grade );
	}

	public function test_sample_csv_uses_the_clubs_grades(): void {
		$this->save_club_grades(
			array(
				array(
					'label' => 'Novice',
					'slug'  => 'novice',
				),
				array(
					'label' => 'Senior',
					'slug'  => 'senior',
				),
			)
		);

		$result = $this->importer->import( $this->csv_upload( $this->importer->generate_sample_csv() ) );

		$this->assertSame( 3, $result['imported'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( 'senior', $this->members_repo->find_by_email( 'jane.smith@example.com' )->grade );
	}

	public function test_csv_import_tags_new_members_with_the_only_type(): void {
		Type_Fixtures::clear();
		$type = Type_Fixtures::create( 'Individual' );

		$this->importer->import( $this->csv_upload( "name,email,grade\nAda,ada@example.com,beginner\n" ) );

		$this->assertSame( $type, (int) $this->members_repo->find_by_email( 'ada@example.com' )->type_id );
	}

	public function test_csv_import_type_column_sets_each_members_type(): void {
		Type_Fixtures::clear();
		$individual = Type_Fixtures::create( 'Individual' );
		$team       = Type_Fixtures::create( 'Team' );
		$moved      = $this->members_repo->create( array( 'name' => 'Bob', 'email' => 'bob@example.com', 'grade' => 'beginner', 'type_id' => $individual ) );
		$kept       = $this->members_repo->create( array( 'name' => 'Cy', 'email' => 'cy@example.com', 'grade' => 'beginner', 'type_id' => $team ) );

		$result = $this->importer->import(
			$this->csv_upload( "name,email,grade,type\nAda,ada@example.com,beginner, individual \nBob,bob@example.com,,TEAM\nCy,cy@example.com,,\n" )
		);

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $individual, (int) $this->members_repo->find_by_email( 'ada@example.com' )->type_id );
		$this->assertSame( $team, (int) $this->members_repo->find( $moved )->type_id );
		$this->assertSame( $team, (int) $this->members_repo->find( $kept )->type_id );
	}

	/**
	 * Files exported before a member had one type head the column `types`.
	 */
	public function test_csv_import_reads_the_old_types_header(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		$team = Type_Fixtures::create( 'Team' );

		$this->importer->import( $this->csv_upload( "name,email,grade,types\nAda,ada@example.com,beginner,Team\n" ) );

		$this->assertSame( $team, (int) $this->members_repo->find_by_email( 'ada@example.com' )->type_id );
	}

	public function test_csv_import_without_type_column_leaves_types_alone_with_two_types(): void {
		Type_Fixtures::clear();
		$individual = Type_Fixtures::create( 'Individual' );
		Type_Fixtures::create( 'Team' );
		$existing = $this->members_repo->create( array( 'name' => 'Bob', 'email' => 'bob@example.com', 'grade' => 'beginner', 'type_id' => $individual ) );

		$this->importer->import( $this->csv_upload( "name,email,grade\nAda,ada@example.com,beginner\nBob,bob@example.com,advanced\n" ) );

		$this->assertNull( $this->members_repo->find_by_email( 'ada@example.com' )->type_id );
		$this->assertSame( $individual, (int) $this->members_repo->find( $existing )->type_id );
	}

	/**
	 * A member has one type, so a row naming several is skipped, and an
	 * existing member keeps the type they had.
	 */
	public function test_csv_import_skips_a_row_naming_several_types(): void {
		Type_Fixtures::clear();
		$individual = Type_Fixtures::create( 'Individual' );
		Type_Fixtures::create( 'Team' );
		$existing = $this->members_repo->create( array( 'name' => 'Bob', 'email' => 'bob@example.com', 'grade' => 'beginner', 'type_id' => $individual ) );

		$result = $this->importer->import( $this->csv_upload( "name,email,grade,type\nAda,ada@example.com,beginner,Individual;Team\nBob,bob@example.com,,Team; Individual\n" ) );

		$this->assertCount( 2, $result['errors'] );
		$this->assertSame( 2, $result['skipped'] );
		$this->assertNull( $this->members_repo->find_by_email( 'ada@example.com' ) );
		$this->assertSame( $individual, (int) $this->members_repo->find( $existing )->type_id );
	}

	/**
	 * A row naming one type twice, as an old export with a repeated tag
	 * could, names one type.
	 */
	public function test_csv_import_takes_a_type_named_twice_as_one(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		$team = Type_Fixtures::create( 'Team' );

		$result = $this->importer->import( $this->csv_upload( "name,email,grade,type\nAda,ada@example.com,beginner,Team; team\n" ) );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $team, (int) $this->members_repo->find_by_email( 'ada@example.com' )->type_id );
	}

	public function test_csv_import_unknown_type_is_a_row_error(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );

		$result = $this->importer->import( $this->csv_upload( "name,email,grade,type\nAda,ada@example.com,beginner,Pairs\n" ) );

		$this->assertSame( array( 'Row 2: "Pairs" isn\'t a competition type.' ), $result['errors'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertNull( $this->members_repo->find_by_email( 'ada@example.com' ) );
	}

	/**
	 * A file without a header can carry the type as its sixth column, after
	 * committee, read like the header version (#248).
	 */
	public function test_headerless_csv_reads_the_type_from_the_sixth_column(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		$team = Type_Fixtures::create( 'Team' );
		$kept = $this->members_repo->create( array( 'name' => 'Cy', 'email' => 'cy@example.com', 'grade' => 'beginner', 'type_id' => $team ) );

		$result = $this->importer->import(
			$this->csv_upload( "Ann,ann@example.com,beginner,1,0,Team\nCy,cy@example.com,,1,0\nDee,dee@example.com,beginner,1,0,Pairs\n" )
		);

		$this->assertSame( array( 'Row 3: "Pairs" isn\'t a competition type.' ), $result['errors'] );
		$this->assertSame( $team, (int) $this->members_repo->find_by_email( 'ann@example.com' )->type_id );
		$this->assertSame( $team, (int) $this->members_repo->find( $kept )->type_id );
	}

	/**
	 * With several types the sample shows the type column with the club's
	 * own type names, and imports cleanly (#248).
	 */
	public function test_sample_csv_with_several_types_gives_members_those_types(): void {
		Type_Fixtures::clear();
		$individual = Type_Fixtures::create( 'Individual' );
		$team       = Type_Fixtures::create( 'Team' );

		$csv    = $this->importer->generate_sample_csv();
		$result = $this->importer->import( $this->csv_upload( $csv ) );

		$this->assertStringStartsWith( "name,email,grade,active,committee,type\n", $csv );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 3, $result['imported'] );
		$types = array_map(
			fn( $email ) => (int) $this->members_repo->find_by_email( $email )->type_id,
			array( 'john.doe@example.com', 'jane.smith@example.com', 'bob.johnson@example.com' )
		);
		$this->assertEqualsCanonicalizing( array( $individual, $team ), array_values( array_unique( $types ) ) );
	}

	/**
	 * With several types, a new member imported without one gets no upload
	 * links until tagged, so the import counts them (#248).
	 */
	public function test_import_counts_new_members_left_without_a_type(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		Type_Fixtures::create( 'Team' );

		$result = $this->importer->import(
			$this->csv_upload( "name,email,grade,type\nAnn,ann@example.com,beginner,\nBob,bob@example.com,beginner,Team\nCy,cy@example.com,beginner,\n" )
		);

		$this->assertSame( 3, $result['imported'] );
		$this->assertSame( 2, $result['untyped'] );

		// With one type a new member gets it, so nobody is left without one.
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		$result = $this->importer->import( $this->csv_upload( "name,email,grade\nDee,dee@example.com,beginner\n" ) );

		$this->assertSame( 0, $result['untyped'] );
	}

	/**
	 * The import notice says how many new members have no type, and says
	 * nothing about it when none are left without one (#248).
	 */
	public function test_summary_says_how_many_new_members_have_no_type(): void {
		$result = array(
			'imported' => 3,
			'updated'  => 0,
			'skipped'  => 0,
			'untyped'  => 2,
			'errors'   => array(),
		);

		$this->assertStringContainsString( '2 new members have no competition type', Member_CSV_Importer::summary( $result ) );
		$this->assertStringNotContainsString( 'competition type', Member_CSV_Importer::summary( array( 'untyped' => 0 ) + $result ) );
	}

	/**
	 * With one type there's no type column, so a headerless file's extra
	 * column after committee is ignored, as it was before types (#248).
	 */
	public function test_headerless_csv_ignores_a_sixth_column_with_one_type(): void {
		Type_Fixtures::clear();
		$type = Type_Fixtures::create( 'Individual' );

		$result = $this->importer->import( $this->csv_upload( "Ann,ann@example.com,beginner,1,0,087-1234567\n" ) );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( $type, (int) $this->members_repo->find_by_email( 'ann@example.com' )->type_id );
	}

	/**
	 * The unknown-type error shows the cell as text, so markup in a CSV
	 * can't reach the admin notice.
	 */
	public function test_unknown_type_error_strips_markup_from_the_cell(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		Type_Fixtures::create( 'Team' );

		$result = $this->importer->import( $this->csv_upload( "name,email,grade,type\nAnn,ann@example.com,beginner,<img src=x onerror=alert(1)>Pairs\n" ) );

		$this->assertCount( 1, $result['errors'] );
		$this->assertStringNotContainsString( '<', $result['errors'][0] );
	}

	/**
	 * An inactive member gets no links anyway, so one imported without a type
	 * isn't counted as needing one.
	 */
	public function test_import_counts_only_active_new_members_without_a_type(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		Type_Fixtures::create( 'Team' );

		$result = $this->importer->import( $this->csv_upload( "name,email,grade,active\nAnn,ann@example.com,beginner,1\nBob,bob@example.com,beginner,0\n" ) );

		$this->assertSame( 2, $result['imported'] );
		$this->assertSame( 1, $result['untyped'] );
	}
}

