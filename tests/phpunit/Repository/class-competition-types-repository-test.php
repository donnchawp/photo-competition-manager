<?php
/**
 * Tests for Competition_Types_Repository.
 *
 * @package PhotoCompetitionManager\Tests\Repository
 */

namespace PhotoCompetitionManager\Tests\Repository;

use PhotoCompetitionManager\Install\Activator;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use WP_UnitTestCase;

class Competition_Types_Repository_Test extends WP_UnitTestCase {

	/**
	 * Repository instance.
	 *
	 * @var Competition_Types_Repository
	 */
	private $repository;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->repository = new Competition_Types_Repository();
		$this->clear_types();
	}

	/**
	 * Remove types the upgrade may have left, inside the test transaction.
	 *
	 * @return void
	 */
	private function clear_types(): void {
		global $wpdb;

		$wpdb->query( "DELETE FROM {$wpdb->prefix}photocomp_competition_types" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$wpdb->prefix}photocomp_members SET type_id = NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Settings a type could hold.
	 *
	 * @return array<string, mixed>
	 */
	private function settings(): array {
		return array(
			'categories' => array(
				array(
					'slug'  => 'open',
					'label' => 'Open',
					'quota' => 2,
				),
			),
			'voting'     => array( 'score_matrix' => array( 10, 8, 6 ) ),
		);
	}

	/**
	 * Insert a bare competition row for a type.
	 *
	 * @param int  $type_id  Type ID.
	 * @param bool $archived Whether the competition is soft-deleted.
	 * @return void
	 */
	private function insert_competition( int $type_id, bool $archived ): void {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'photocomp_competitions',
			array(
				'title'      => 'Typed',
				'slug'       => 'typed-' . ( $archived ? 'archived' : 'live' ),
				'type_id'    => $type_id,
				'deleted_at' => $archived ? current_time( 'mysql', true ) : null,
			)
		);
	}

	/**
	 * Member fields with the given type.
	 *
	 * @param string   $name    Member name, also used for the email.
	 * @param int|null $type_id Type ID, or null for none.
	 * @return array<string, mixed>
	 */
	private function member( string $name, ?int $type_id ): array {
		return array(
			'name'    => $name,
			'email'   => $name . '@example.com',
			'grade'   => 'beginner',
			'type_id' => $type_id,
		);
	}

	public function test_create_and_find_type_round_trips_settings_and_grade_names() {
		$id = $this->repository->create( 'Juniors', $this->settings(), array( 'novice' => 'Beginner' ) );

		$this->assertIsInt( $id );
		$type = $this->repository->find( $id );
		$this->assertSame( 'Juniors', $type->name );
		$this->assertSame( $this->settings(), $type->settings );
		$this->assertSame( array( 'novice' => 'Beginner' ), $type->grade_names );
		$this->assertSame( 1, $this->repository->count() );
		$this->assertSame( array( $id ), array_map( fn( $t ) => (int) $t->id, $this->repository->all() ) );
	}

	public function test_create_rejects_missing_name_and_invalid_settings() {
		$result = $this->repository->create( '  ', $this->settings() );
		$this->assertWPError( $result );
		$this->assertSame( 'missing_name', $result->get_error_code() );

		$bad                           = $this->settings();
		$bad['voting']['score_matrix'] = array();
		$result                        = $this->repository->create( 'Bad', $bad );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_settings', $result->get_error_code() );
	}

	public function test_update_changes_the_type() {
		$id = $this->repository->create( 'Juniors', $this->settings() );

		$this->assertTrue( $this->repository->update( $id, 'Seniors', $this->settings(), array( 'a' => 'B' ), array() ) );

		$type = $this->repository->find( $id );
		$this->assertSame( 'Seniors', $type->name );
		$this->assertSame( array( 'a' => 'B' ), $type->grade_names );
	}

	public function test_delete_removes_type_and_takes_it_from_its_members() {
		$members = new Members_Repository();
		$keep    = $this->repository->create( 'Keep', $this->settings() );
		$this->repository->create( 'Other', $this->settings() );
		$id     = $this->repository->create( 'Drop', $this->settings() );
		$member = $members->create( $this->member( 'dropped', $id ) );

		$this->assertTrue( $this->repository->delete( $id ) );

		$this->assertNull( $this->repository->find( $id ) );
		$this->assertNull( $members->find( $member )->type_id );
		$this->assertNotNull( $this->repository->find( $keep ) );
	}

	public function test_deleting_down_to_one_type_tags_every_member_with_it() {
		$members  = new Members_Repository();
		$keep     = $this->repository->create( 'Keep', $this->settings() );
		$drop     = $this->repository->create( 'Drop', $this->settings() );
		$untagged = $members->create( $this->member( 'untagged', null ) );
		$dropped  = $members->create( $this->member( 'dropped', $drop ) );
		$kept     = $members->create( $this->member( 'kept', $keep ) );

		$this->assertTrue( $this->repository->delete( $drop ) );

		foreach ( array( $untagged, $dropped, $kept ) as $member_id ) {
			$this->assertSame( $keep, (int) $members->find( $member_id )->type_id );
		}
	}

	public function test_deleting_one_of_three_types_leaves_untagged_members_untagged() {
		$members = new Members_Repository();
		$this->repository->create( 'One', $this->settings() );
		$this->repository->create( 'Two', $this->settings() );
		$drop     = $this->repository->create( 'Drop', $this->settings() );
		$untagged = $members->create( $this->member( 'untagged', null ) );

		$this->assertTrue( $this->repository->delete( $drop ) );

		$this->assertNull( $members->find( $untagged )->type_id );
	}

	public function test_create_rejects_a_name_another_type_has() {
		$this->repository->create( 'Juniors', $this->settings() );

		$result = $this->repository->create( ' juniors ', $this->settings() );

		$this->assertWPError( $result );
		$this->assertSame( 'duplicate_name', $result->get_error_code() );
		$this->assertSame( 1, $this->repository->count() );
	}

	public function test_update_rejects_a_name_another_type_has_but_keeps_its_own() {
		$this->repository->create( 'Juniors', $this->settings() );
		$id = $this->repository->create( 'Seniors', $this->settings() );

		$result = $this->repository->update( $id, 'JUNIORS', $this->settings(), array(), array() );
		$this->assertWPError( $result );
		$this->assertSame( 'duplicate_name', $result->get_error_code() );
		$this->assertSame( 'Seniors', $this->repository->find( $id )->name );

		$this->assertTrue( $this->repository->update( $id, 'Seniors', $this->settings(), array(), array() ) );
	}

	public function test_delete_refuses_type_in_use() {
		$this->repository->create( 'Other', $this->settings() );
		$live     = $this->repository->create( 'Live', $this->settings() );
		$archived = $this->repository->create( 'Archived', $this->settings() );
		$this->insert_competition( $live, false );
		$this->insert_competition( $archived, true );

		foreach ( array( $live, $archived ) as $id ) {
			$result = $this->repository->delete( $id );
			$this->assertWPError( $result );
			$this->assertSame( 'type_in_use', $result->get_error_code() );
			$this->assertNotNull( $this->repository->find( $id ) );
		}
	}

	/**
	 * Competitions copy "Entrants are clubs" when they're created, but whether
	 * a member is a club follows the type, so once a competition, archived or
	 * not, has the type, the setting can't change (#323).
	 */
	public function test_entrants_are_clubs_cant_change_once_a_competition_has_the_type() {
		$clubs                    = $this->settings() + array( 'interclub' => array( 'enabled' => true ) );
		$people                   = $this->settings();
		$people['interclub']      = array( 'enabled' => false );
		$live                     = $this->repository->create( 'Live', $people );
		$archived                 = $this->repository->create( 'Archived', $clubs );
		$unused                   = $this->repository->create( 'Unused', $people );
		$this->insert_competition( $live, false );
		$this->insert_competition( $archived, true );

		foreach ( array( $live => $clubs, $archived => $people ) as $id => $flipped ) {
			$result = $this->repository->update( $id, 'Renamed ' . $id, $flipped, array(), array() );
			$this->assertWPError( $result );
			$this->assertSame( 'interclub_locked', $result->get_error_code() );
			$this->assertNotSame( 'Renamed ' . $id, $this->repository->find( $id )->name );
		}

		$this->assertTrue( $this->repository->update( $live, 'Live', $people + array( 'slideshow' => array() ), array(), array() ) );
		$this->assertTrue( $this->repository->update( $unused, 'Unused', $clubs, array(), array() ) );
	}

	public function test_delete_refuses_last_type() {
		$id = $this->repository->create( 'Only', $this->settings() );

		$result = $this->repository->delete( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'last_type', $result->get_error_code() );
		$this->assertNotNull( $this->repository->find( $id ) );
	}

	public function test_only_returns_null_with_two_types() {
		$this->assertNull( $this->repository->only() );

		$first = $this->repository->create( 'One', $this->settings() );
		$this->assertSame( $first, (int) $this->repository->only()->id );

		$this->repository->create( 'Two', $this->settings() );
		$this->assertNull( $this->repository->only() );
	}

	public function test_find_returns_null_for_unknown_id() {
		$this->assertNull( $this->repository->find( 999999 ) );
	}

	public function test_reads_the_shape_the_upgrade_writes() {
		Type_Fixtures::clear();

		$type_id = Activator::create_default_type();

		$this->assertIsInt( $type_id );
		$type = $this->repository->find( $type_id );
		$this->assertSame( array(), $type->grade_names );
		global $wpdb;
		$stored = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT settings FROM %i WHERE id = %d', $this->repository->table(), $type_id ) ), true );
		$this->assertNotEmpty( $stored['categories'] );
		$this->assertSame( array_column( $stored['categories'], 'slug' ), array_column( $type->settings['categories'], 'slug' ) );
	}

	/**
	 * A type can leave out some of the club's grades, and one saved before it
	 * could still uses every grade (#247).
	 */
	public function test_a_type_keeps_the_grades_it_leaves_out() {
		$id = $this->repository->create( 'Interclub', $this->settings(), array( 'advanced' => 'Cup' ), array( 'beginner' ) );

		$type = $this->repository->find( $id );
		$this->assertSame( array( 'beginner' ), $type->unused_grades );
		$this->assertSame( array( 'advanced' => 'Cup' ), $type->grade_names );

		$this->assertTrue( $this->repository->update( $id, 'Interclub', $this->settings(), array(), array( 'beginner', 'intermediate' ) ) );
		$this->assertSame( array( 'beginner', 'intermediate' ), $this->repository->find( $id )->unused_grades );

		$this->assertSame( array(), $this->repository->find( $this->repository->create( 'Individual', $this->settings() ) )->unused_grades );
	}

	/**
	 * Unticking a grade keeps the name the type gives it, so ticking it again brings it back.
	 */
	public function test_leaving_a_grade_out_keeps_its_name() {
		$id = $this->repository->create( 'Interclub', $this->settings(), array( 'advanced' => 'Cup' ), array( 'advanced' ) );

		$type = $this->repository->find( $id );
		$this->assertSame( array( 'advanced' ), $type->unused_grades );
		$this->assertSame( array( 'advanced' => 'Cup' ), $type->grade_names );
	}

	public function test_a_type_must_use_at_least_one_grade() {
		$every_grade = array_keys( Competition_Settings::grade_labels() );

		$result = $this->repository->create( 'Interclub', $this->settings(), array(), $every_grade );

		$this->assertWPError( $result );
		$this->assertSame( 'no_grades', $result->get_error_code() );
	}

	public function test_create_rejects_empty_categories() {
		$result = $this->repository->create( 'Empty', array( 'categories' => array() ) );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_settings', $result->get_error_code() );
		$this->assertSame( 'missing_categories', $result->get_error_data() );
	}

	public function test_stored_categories_round_trip_through_type_settings() {
		$id   = $this->repository->create( 'Juniors', $this->settings() );
		$type = $this->repository->find( $id );

		$this->assertSame( $this->settings()['categories'], Competition_Settings::type_settings( $type )['categories'] );
	}
}
