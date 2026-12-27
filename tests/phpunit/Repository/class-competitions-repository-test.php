<?php
/**
 * @package PhotoCompetitionManager\Tests\Repository
 */

namespace PhotoCompetitionManager\Tests\Repository;

use PhotoCompetitionManager\Install\Activator;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use WP_UnitTestCase;
use function PhotoCompetitionManager\Support\utc_time;

class Competitions_Repository_Test extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();

		Activator::activate();
	}

	/**
	 * Repository creates competitions and normalizes slug.
	 *
	 * @return void
	 */
	public function test_create_persists_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$result = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'October 2024 Competition',
				'open_date' => '2024-10-01',
			)
		);

		$this->assertIsInt( $result );

		$row = $GLOBALS['wpdb']->get_row(
			$GLOBALS['wpdb']->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$repository->table(),
				$result
			)
		);

		$this->assertSame( 'october-2024-competition', $row->slug );
	}

	/**
	 * Duplicate slugs return an error.
	 *
	 * @return void
	 */
	public function test_duplicate_slug_returns_error(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$first = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'Monthly Challenge',
				'slug'  => 'monthly-challenge',
			)
		);

		$this->assertIsInt( $first );

		$second = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'Another Challenge',
				'slug'  => 'monthly-challenge',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $second );
		$this->assertSame( 'duplicate_slug', $second->get_error_code() );
	}

	/**
	 * Update modifies existing rows.
	 *
	 * @return void
	 */
	public function test_update_persists_changes(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition_id = $repository->create(
			array(
				'type_id' => Type_Fixtures::id(),
				'title'   => 'Winter Showcase',
			)
		);

		$result = $repository->update(
			$competition_id,
			array(
				'title'      => 'Winter Showcase Updated',
				'open_date'  => '2024-12-01',
				'close_date' => '2024-12-31',
			)
		);

		$this->assertTrue( $result );

		$row = $repository->find( $competition_id );

		$this->assertSame( 'Winter Showcase Updated', $row->title );
		$this->assertSame( '2024-12-01 00:00:00', $row->open_date );
		$this->assertSame( '2024-12-31 00:00:00', $row->close_date );
	}

	/**
	 * Update with existing slug on same record succeeds.
	 *
	 * @return void
	 */
	public function test_update_allows_same_slug(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'Spring Gala',
				'slug'  => 'spring-gala',
			)
		);

		$result = $repository->update(
			$competition_id,
			array(
				'title' => 'Spring Gala 2025',
				'slug'  => 'spring-gala',
			)
		);

		$this->assertTrue( $result );
		$row = $repository->find( $competition_id );
		$this->assertSame( 'spring-gala', $row->slug );
		$this->assertSame( 'Spring Gala 2025', $row->title );
	}

	/**
	 * Archive hides competitions from default listings.
	 *
	 * @return void
	 */
	public function test_archive_marks_competition_as_deleted(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'Archive Me',
			)
		);

		$this->assertTrue( $repository->archive( $competition_id ) );

		$this->assertCount( 0, $repository->all() );
		$this->assertCount( 1, $repository->all( 10, true, true ) );
		$this->assertSame( 0, $repository->count( false ) );
		$this->assertSame( 1, $repository->count( true ) );

		$archived = $repository->find( $competition_id, true );

		$this->assertNotNull( $archived );
		$this->assertNotEmpty( $archived->deleted_at );
	}

	/**
	 * Restore brings archived items back to active list.
	 *
	 * @return void
	 */
	public function test_restore_reactivates_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'Restore Me',
			)
		);

		$repository->archive( $competition_id );
		$this->assertTrue( $repository->restore( $competition_id ) );

		$active = $repository->find( $competition_id );

		$this->assertNotNull( $active );
		$this->assertNull( $active->deleted_at );
		$this->assertSame( 1, $repository->count( false ) );
		$this->assertSame( 0, $repository->count( true ) );
	}

	/**
	 * Find by slug retrieves competition.
	 *
	 * @return void
	 */
	public function test_find_by_slug_retrieves_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'October 2025',
				'slug'  => 'october-2025',
			)
		);

		$competition = $repository->find_by_slug( 'october-2025' );

		$this->assertNotNull( $competition );
		$this->assertSame( $competition_id, (int) $competition->id );
		$this->assertSame( 'October 2025', $competition->title );
		$this->assertSame( 'october-2025', $competition->slug );
	}

	/**
	 * Find by slug excludes archived competitions by default.
	 *
	 * @return void
	 */
	public function test_find_by_slug_excludes_archived(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title' => 'Archived Competition',
				'slug'  => 'archived-comp',
			)
		);

		$repository->archive( $competition_id );

		$competition = $repository->find_by_slug( 'archived-comp' );

		$this->assertNull( $competition );

		$competition_archived = $repository->find_by_slug( 'archived-comp', true );

		$this->assertNotNull( $competition_archived );
		$this->assertSame( $competition_id, (int) $competition_archived->id );
	}

	/**
	 * Find by slug returns null for non-existent slug.
	 *
	 * @return void
	 */
	public function test_find_by_slug_returns_null_for_missing(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$competition = $repository->find_by_slug( 'does-not-exist' );

		$this->assertNull( $competition );
	}

	// ---------------------------------------------------------------
	// all_open()
	// ---------------------------------------------------------------

	public function test_all_open_returns_only_open_competitions(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$archived_id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Archived Comp' ) );
		$repository->archive( $archived_id );
		$open_id     = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Open Comp',
				'close_date' => '2098-12-31 00:00:00',
			)
		);
		$closed_id   = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Closed Comp',
				'close_date' => '2020-02-01 00:00:00',
			)
		);
		$future_id   = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Future Comp',
				'open_date' => '2099-01-01 00:00:00',
			)
		);

		$ids = array_map( 'intval', wp_list_pluck( $repository->all_open(), 'id' ) );

		$this->assertSame( array( $open_id ), $ids );
		$this->assertNotContains( $closed_id, $ids );
		$this->assertNotContains( $future_id, $ids );
	}

	/**
	 * An old competition that never closed is still open, however many
	 * newer competitions there are.
	 */
	public function test_all_open_finds_old_open_competition_behind_many_closed_ones(): void {
		global $wpdb;

		$repository = new Competitions_Repository( $wpdb );

		$open_id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Old Open Comp' ) );
		$wpdb->update( $repository->table(), array( 'created_at' => '2000-01-01 00:00:00' ), array( 'id' => $open_id ) );

		for ( $i = 1; $i <= 101; $i++ ) {
			$repository->create(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => "Closed Comp {$i}",
					'close_date' => '2020-02-01 00:00:00',
				)
			);
		}

		$ids = array_map( 'intval', wp_list_pluck( $repository->all_open(), 'id' ) );

		$this->assertSame( array( $open_id ), $ids );
	}

	public function test_all_open_excludes_competition_at_close_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Closing Now',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => utc_time(),
			)
		);

		$this->assertSame( array(), $repository->all_open() );
	}

	public function test_all_open_returns_empty_array_when_none_open(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Closed Comp',
				'close_date' => '2020-02-01 00:00:00',
			)
		);

		$this->assertSame( array(), $repository->all_open() );
	}

	// ---------------------------------------------------------------
	// find_overlapping()
	// ---------------------------------------------------------------

	/**
	 * A range that starts before another competition closes overlaps it.
	 */
	public function test_find_overlapping_returns_competition_whose_dates_overlap(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$current_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);

		$overlap = $repository->find_overlapping( utc_time( 10 * DAY_IN_SECONDS ), utc_time( 40 * DAY_IN_SECONDS ) );

		$this->assertNotNull( $overlap );
		$this->assertSame( $current_id, (int) $overlap->id );
	}

	/**
	 * A competition that closes before the range opens does not overlap it.
	 */
	public function test_find_overlapping_ignores_competition_that_ends_before_range(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);

		$this->assertNull( $repository->find_overlapping( utc_time( 21 * DAY_IN_SECONDS ), utc_time( 50 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * One competition closing on the day the next opens is the normal
	 * month-to-month hand-over, not an overlap.
	 */
	public function test_find_overlapping_allows_range_starting_when_other_closes(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$hand_over  = utc_time( 20 * DAY_IN_SECONDS );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => $hand_over,
			)
		);

		$this->assertNull( $repository->find_overlapping( $hand_over, utc_time( 50 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * A range that closes on the day the next competition opens is the same
	 * hand-over seen from the other side, not an overlap.
	 */
	public function test_find_overlapping_allows_range_closing_when_other_opens(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$hand_over  = utc_time( 20 * DAY_IN_SECONDS );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next',
				'open_date'  => $hand_over,
				'close_date' => utc_time( 50 * DAY_IN_SECONDS ),
			)
		);

		$this->assertNull( $repository->find_overlapping( utc_time( -10 * DAY_IN_SECONDS ), $hand_over ) );
	}

	/**
	 * A competition with no open date has been open since forever, so it
	 * overlaps any range that starts before it closes.
	 */
	public function test_find_overlapping_treats_missing_open_date_of_other_as_already_open(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$undated_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Undated Open',
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);

		$overlap = $repository->find_overlapping( utc_time( 10 * DAY_IN_SECONDS ), utc_time( 40 * DAY_IN_SECONDS ) );

		$this->assertNotNull( $overlap );
		$this->assertSame( $undated_id, (int) $overlap->id );
	}

	/**
	 * A competition with no close date stays open for ever, so it overlaps
	 * anything that opens after it.
	 */
	public function test_find_overlapping_treats_missing_close_date_as_open_ended(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$stale_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Stale',
				'open_date' => '2020-01-01 00:00:00',
			)
		);

		$overlap = $repository->find_overlapping( utc_time( 10 * DAY_IN_SECONDS ), utc_time( 40 * DAY_IN_SECONDS ) );

		$this->assertNotNull( $overlap );
		$this->assertSame( $stale_id, (int) $overlap->id );
	}

	/**
	 * A range with no open date is open from now, so it doesn't clash with
	 * competitions that have already closed.
	 */
	public function test_find_overlapping_treats_missing_open_date_as_now(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Last Year',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2020-02-01 00:00:00',
			)
		);

		$this->assertNull( $repository->find_overlapping( null, null ) );
	}

	/**
	 * Only one competition may be open at a time from now on. Two past
	 * competitions whose dates overlapped don't block each other, so
	 * either can still be edited.
	 */
	public function test_find_overlapping_ignores_overlap_in_the_past(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Last Year',
				'open_date'  => '2025-01-01 00:00:00',
				'close_date' => '2025-02-05 00:00:00',
			)
		);

		$this->assertNull( $repository->find_overlapping( '2025-02-01 00:00:00', '2025-03-01 00:00:00' ) );
	}

	/**
	 * Closing a competition sets its close date to the current time. The
	 * next competition opening today is stored as midnight, which is
	 * before that time, but it only clashes if both are open from now on.
	 */
	public function test_find_overlapping_allows_range_opening_today_after_close_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Closed Today',
				'open_date'  => utc_time( -30 * DAY_IN_SECONDS ),
				'close_date' => utc_time(),
			)
		);

		$this->assertNull( $repository->find_overlapping( gmdate( 'Y-m-d 00:00:00' ), utc_time( 30 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * A closed competition with no open date covers no time from now on,
	 * so it overlaps nothing.
	 */
	public function test_find_overlapping_ignores_closed_range_with_missing_open_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Stale',
				'open_date' => '2020-01-01 00:00:00',
			)
		);

		$this->assertNull( $repository->find_overlapping( null, utc_time( -10 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * The competition being edited does not overlap itself.
	 */
	public function test_find_overlapping_excludes_given_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);

		$this->assertNull( $repository->find_overlapping( utc_time( -10 * DAY_IN_SECONDS ), utc_time( 40 * DAY_IN_SECONDS ), $id ) );
	}

	/**
	 * Archived competitions are never open, so they never overlap.
	 */
	public function test_find_overlapping_ignores_archived_competitions(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Archived' ) );
		$repository->archive( $id );

		$this->assertNull( $repository->find_overlapping( utc_time( 10 * DAY_IN_SECONDS ), utc_time( 40 * DAY_IN_SECONDS ) ) );
	}

	// ---------------------------------------------------------------
	// One open competition at a time: create(), update(), restore()
	// ---------------------------------------------------------------

	public function test_create_refuses_dates_that_overlap_another_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$current_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);

		$result = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Clashing',
				'open_date'  => utc_time( 10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 40 * DAY_IN_SECONDS ),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'competition_overlap', $result->get_error_code() );
		$this->assertSame( $current_id, (int) $result->get_error_data()['competition']->id );
		$this->assertNull( $repository->find_by_slug( 'clashing' ) );
	}

	public function test_create_accepts_competition_opening_when_another_closes(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$hand_over  = utc_time( 20 * DAY_IN_SECONDS );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => $hand_over,
			)
		);

		$this->assertIsInt(
			$repository->create(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => 'Next',
					'open_date'  => $hand_over,
					'close_date' => utc_time( 50 * DAY_IN_SECONDS ),
				)
			)
		);
	}

	public function test_update_refuses_dates_that_overlap_another_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$current_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);
		$next_opens = utc_time( 20 * DAY_IN_SECONDS );
		$next_id    = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next',
				'open_date'  => $next_opens,
				'close_date' => utc_time( 50 * DAY_IN_SECONDS ),
			)
		);

		$result = $repository->update( $next_id, array( 'open_date' => utc_time( 10 * DAY_IN_SECONDS ) ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'competition_overlap', $result->get_error_code() );
		$this->assertSame( $current_id, (int) $result->get_error_data()['competition']->id );
		$this->assertSame( $next_opens, $repository->find( $next_id )->open_date );
	}

	/**
	 * Saving a competition's own dates doesn't clash with itself.
	 */
	public function test_update_accepts_new_dates_for_the_only_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);

		$this->assertTrue( $repository->update( $id, array( 'close_date' => utc_time( 30 * DAY_IN_SECONDS ) ) ) );
	}

	/**
	 * Overlaps that already exist don't block saving anything other than
	 * the dates, such as voting settings.
	 */
	public function test_update_without_dates_ignores_existing_overlap(): void {
		global $wpdb;

		$repository = new Competitions_Repository( $wpdb );

		$first_id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'First' ) );
		$wpdb->insert(
			$repository->table(),
			array(
				'title'      => 'Second',
				'slug'       => 'second',
				'created_at' => utc_time(),
				'updated_at' => utc_time(),
			)
		);

		$this->assertTrue( $repository->update( $first_id, array( 'settings' => array( 'grades' => array() ) ) ) );
	}

	public function test_update_accepts_dates_ending_when_another_opens(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$hand_over  = utc_time( 20 * DAY_IN_SECONDS );

		$current_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 10 * DAY_IN_SECONDS ),
			)
		);
		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next',
				'open_date'  => $hand_over,
				'close_date' => utc_time( 50 * DAY_IN_SECONDS ),
			)
		);

		$this->assertTrue( $repository->update( $current_id, array( 'close_date' => $hand_over ) ) );
	}

	/**
	 * Close Competition sets the close date to now. That must work even
	 * when older competitions saved before the overlap check still clash
	 * with it, since closing is how an admin clears up that clash.
	 */
	public function test_update_closing_now_ignores_existing_overlap(): void {
		global $wpdb;

		$repository = new Competitions_Repository( $wpdb );

		$open_id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Open' ) );
		$wpdb->insert(
			$repository->table(),
			array(
				'title'      => 'Never Closed',
				'slug'       => 'never-closed',
				'created_at' => utc_time(),
				'updated_at' => utc_time(),
			)
		);

		$this->assertTrue( $repository->update( $open_id, array( 'close_date' => utc_time() ) ) );
	}

	// ---------------------------------------------------------------
	// The close date comes after the open date: create(), update()
	// ---------------------------------------------------------------

	/**
	 * A competition that closes before it opens is never open, so it never
	 * takes uploads or votes (#431).
	 */
	public function test_create_refuses_close_date_before_open_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$result = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Backwards',
				'open_date'  => '2027-03-10',
				'close_date' => '2027-03-01',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_dates', $result->get_error_code() );
		$this->assertNull( $repository->find_by_slug( 'backwards' ) );
	}

	/**
	 * Opening and closing at the same moment leaves no time open either.
	 */
	public function test_create_refuses_close_date_equal_to_open_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$result = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Same Day',
				'open_date'  => '2027-03-10',
				'close_date' => '2027-03-10',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_dates', $result->get_error_code() );
	}

	public function test_update_refuses_close_date_before_open_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$id         = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'March',
				'open_date'  => '2027-03-01',
				'close_date' => '2027-03-10',
			)
		);

		$result = $repository->update(
			$id,
			array(
				'open_date'  => '2027-03-10',
				'close_date' => '2027-03-01',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_dates', $result->get_error_code() );
		$this->assertSame( '2027-03-01 00:00:00', $repository->find( $id )->open_date );
	}

	/**
	 * A date sent alone is checked against the other one already saved.
	 */
	public function test_update_refuses_one_date_that_puts_the_dates_out_of_order(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$id         = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'March',
				'open_date'  => '2027-03-01',
				'close_date' => '2027-03-10',
			)
		);

		$this->assertSame( 'invalid_dates', $repository->update( $id, array( 'open_date' => '2027-03-10' ) )->get_error_code() );
		$this->assertSame( 'invalid_dates', $repository->update( $id, array( 'close_date' => '2027-02-20' ) )->get_error_code() );
	}

	/**
	 * Setting an open competition's close date to today closes it (Phase in
	 * CONTEXT.md). It opened earlier, so that is still after its open date.
	 */
	public function test_update_lets_an_open_competition_close_today(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$id         = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Open',
				'open_date'  => utc_time( -3 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 10 * DAY_IN_SECONDS ),
			)
		);

		$this->assertTrue( $repository->update( $id, array( 'close_date' => utc_time() ) ) );
		$this->assertSame( array(), $repository->all_open() );
	}

	/**
	 * A competition saved backwards before this check can still have its
	 * settings or workflow saved; only saving its dates is refused.
	 */
	public function test_update_without_dates_saves_a_competition_stored_backwards(): void {
		global $wpdb;

		$repository = new Competitions_Repository( $wpdb );
		$wpdb->insert(
			$repository->table(),
			array(
				'title'      => 'Backwards',
				'slug'       => 'backwards',
				'type_id'    => Type_Fixtures::id(),
				'open_date'  => '2027-03-10 00:00:00',
				'close_date' => '2027-03-01 00:00:00',
				'created_at' => utc_time(),
				'updated_at' => utc_time(),
			)
		);
		$id = (int) $wpdb->insert_id;

		$this->assertTrue( $repository->update( $id, array( 'title' => 'Renamed' ) ) );
		$this->assertSame( 'invalid_dates', $repository->update( $id, array( 'open_date' => '2027-03-11' ) )->get_error_code() );
	}

	public function test_create_accepts_close_date_after_open_date_and_no_close_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$this->assertIsInt(
			$repository->create(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => 'Valid',
					'open_date'  => '2027-03-01',
					'close_date' => '2027-03-02',
				)
			)
		);
		$this->assertIsInt(
			$repository->create(
				array(
					'type_id'   => Type_Fixtures::id(),
					'title'     => 'Open Ended',
					'open_date' => '2027-04-01',
				)
			)
		);
	}

	public function test_restore_accepts_competition_ending_when_another_opens(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$hand_over  = utc_time( 20 * DAY_IN_SECONDS );

		$archived_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Archived',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => $hand_over,
			)
		);
		$repository->archive( $archived_id );
		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next',
				'open_date'  => $hand_over,
				'close_date' => utc_time( 50 * DAY_IN_SECONDS ),
			)
		);

		$this->assertTrue( $repository->restore( $archived_id ) );
		$this->assertNotNull( $repository->find( $archived_id ) );
	}

	public function test_restore_refuses_competition_that_overlaps_another(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$archived_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Archived',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 20 * DAY_IN_SECONDS ),
			)
		);
		$repository->archive( $archived_id );
		$current_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -5 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 25 * DAY_IN_SECONDS ),
			)
		);

		$result = $repository->restore( $archived_id );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'competition_overlap', $result->get_error_code() );
		$this->assertSame( $current_id, (int) $result->get_error_data()['competition']->id );
		$this->assertNull( $repository->find( $archived_id ) );
	}

	// ---------------------------------------------------------------
	// find_current_active()
	// ---------------------------------------------------------------

	public function test_find_current_active_returns_open_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Active Comp',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2099-12-31 23:59:59',
			)
		);

		$active = $repository->find_current_active();

		$this->assertNotNull( $active );
		$this->assertEquals( $id, (int) $active->id );
	}

	public function test_find_current_active_returns_null_when_none_open(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Past Comp',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2020-02-01 00:00:00',
			)
		);

		$this->assertNull( $repository->find_current_active() );
	}

	public function test_find_current_active_returns_null_at_close_date(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Closing Now',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => utc_time(),
			)
		);

		$this->assertNull( $repository->find_current_active() );
	}

	public function test_find_current_active_excludes_archived(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Archived Active',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2099-12-31 23:59:59',
			)
		);

		$repository->archive( $id );

		$this->assertNull( $repository->find_current_active() );
	}

	// ---------------------------------------------------------------
	// find_latest_opened()
	// ---------------------------------------------------------------

	/**
	 * Between competitions, next month's competition already exists but
	 * hasn't opened, so last month's is the one that opened most recently.
	 */
	public function test_find_latest_opened_leaves_out_competitions_not_yet_open(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$last_month_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Last Month',
				'open_date'  => utc_time( -30 * DAY_IN_SECONDS ),
				'close_date' => utc_time( -25 * DAY_IN_SECONDS ),
			)
		);
		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next Month',
				'open_date'  => utc_time( 2 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 7 * DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( $last_month_id, (int) $repository->find_latest_opened()->id );
	}

	public function test_find_latest_opened_ignores_archived_competitions(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$july_id     = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'July',
				'open_date'  => '2020-07-01 00:00:00',
				'close_date' => '2020-08-01 00:00:00',
			)
		);
		$archived_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Archived',
				'open_date'  => '2020-08-01 00:00:00',
				'close_date' => '2020-09-01 00:00:00',
			)
		);
		$repository->archive( $archived_id );

		$this->assertSame( $july_id, (int) $repository->find_latest_opened()->id );
	}

	/**
	 * A competition saved without an open date opened when it was created.
	 */
	public function test_find_latest_opened_ranks_missing_open_date_by_creation(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'August',
				'open_date'  => '2020-08-01 00:00:00',
				'close_date' => '2020-09-01 00:00:00',
			)
		);
		$undated_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'September',
				'close_date' => utc_time( -DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( $undated_id, (int) $repository->find_latest_opened()->id );
	}

	public function test_find_latest_opened_returns_null_when_nothing_has_opened(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next Month',
				'open_date'  => utc_time( 2 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 7 * DAY_IN_SECONDS ),
			)
		);

		$this->assertNull( $repository->find_latest_opened() );
	}

	// ---------------------------------------------------------------
	// find_current_or_latest_opened()
	// ---------------------------------------------------------------

	/**
	 * The current competition wins, even over a closed one that opened later.
	 */
	public function test_find_current_or_latest_opened_prefers_the_current_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$current_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Current',
				'open_date'  => utc_time( -10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 5 * DAY_IN_SECONDS ),
			)
		);
		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Short',
				'open_date'  => utc_time( -3 * DAY_IN_SECONDS ),
				'close_date' => utc_time( -DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( $current_id, (int) $repository->find_current_or_latest_opened()->id );
	}

	public function test_find_current_or_latest_opened_falls_back_to_the_latest_opened(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$last_month_id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Last Month',
				'open_date'  => utc_time( -30 * DAY_IN_SECONDS ),
				'close_date' => utc_time( -25 * DAY_IN_SECONDS ),
			)
		);
		$repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Next Month',
				'open_date'  => utc_time( 2 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 7 * DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( $last_month_id, (int) $repository->find_current_or_latest_opened()->id );
	}

	// ---------------------------------------------------------------
	// find_by_share_hash() / update_share_hash()
	// ---------------------------------------------------------------

	public function test_find_by_share_hash_returns_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Shared Comp',
				'share_hash' => 'abc123',
			)
		);

		$found = $repository->find_by_share_hash( 'abc123' );

		$this->assertNotNull( $found );
		$this->assertEquals( $id, (int) $found->id );
	}

	public function test_find_by_share_hash_returns_null_for_empty(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id' => Type_Fixtures::id(),
				'title'   => 'Never Shared',
			)
		);
		$this->assertSame( '', $repository->find( $id )->share_hash );

		$this->assertNull( $repository->find_by_share_hash( '' ) );
	}

	public function test_find_by_share_hash_excludes_archived(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Archived Shared',
				'share_hash' => 'xyz789',
			)
		);

		$repository->archive( $id );

		$this->assertNull( $repository->find_by_share_hash( 'xyz789' ) );
	}

	public function test_update_share_hash_persists(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Hash Comp' ) );

		$result = $repository->update_share_hash( $id, 'newhash' );
		$this->assertTrue( $result );

		$found = $repository->find_by_share_hash( 'newhash' );
		$this->assertNotNull( $found );
		$this->assertEquals( $id, (int) $found->id );
	}

	public function test_update_share_hash_rejects_invalid_id(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$result = $repository->update_share_hash( 0, 'hash' );
		$this->assertWPError( $result );
	}

	// ---------------------------------------------------------------
	// delete()
	// ---------------------------------------------------------------

	public function test_delete_removes_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Delete Me' ) );

		$result = $repository->delete( $id );
		$this->assertTrue( $result );

		$this->assertNull( $repository->find( $id ) );
		$this->assertNull( $repository->find( $id, true ) );
	}

	public function test_delete_removes_the_competitions_judge_assignments(): void {
		$repository  = new Competitions_Repository( $GLOBALS['wpdb'] );
		$assignments = new Competition_Judges_Repository();

		$id       = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Judged' ) );
		$judge_id = ( new Judges_Repository() )->create( 'Jane Judge', 'jane@example.com' );
		$token    = $assignments->assign( $id, $judge_id );

		$this->assertTrue( $repository->delete( $id ) );

		$this->assertNull( $assignments->find_by_token( $token ) );
	}

	public function test_delete_removes_the_competitions_entrants(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$entrants   = new \PhotoCompetitionManager\Repository\Entrants_Repository();

		$id    = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Selected', 'entry_mode' => 'selected' ) );
		$other = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Other', 'open_date' => '2020-01-01', 'close_date' => '2020-01-02' ) );
		$entrants->add( $id, 11 );
		$entrants->add( $other, 11 );

		$this->assertTrue( $repository->delete( $id ) );

		$this->assertSame( array(), $entrants->member_ids( $id ) );
		$this->assertSame( array( 11 ), $entrants->member_ids( $other ) );
	}

	public function test_delete_refuses_while_the_competition_has_entries(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$id       = $repository->create( array( 'type_id' => Type_Fixtures::id(), 'title' => 'Still Entered' ) );
		$entry_id = Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );

		$result = $repository->delete( $id );
		$this->assertWPError( $result );
		$this->assertSame( 'has_entries', $result->get_error_code() );

		$this->assertNotNull( $repository->find( $id ) );
		$this->assertNotNull( ( new Images_Repository() )->find( $entry_id ) );
	}

	public function test_delete_rejects_invalid_id(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$result = $repository->delete( 0 );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_competition', $result->get_error_code() );
	}

	public function test_delete_rejects_missing_competition(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		$result = $repository->delete( 9999 );
		$this->assertWPError( $result );
		$this->assertSame( 'missing_competition', $result->get_error_code() );
	}

	public function test_create_refuses_a_missing_or_unknown_type(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );

		foreach ( array( array( 'title' => 'No Type' ), array( 'title' => 'Bad Type', 'type_id' => 999999 ) ) as $data ) {
			$result = $repository->create( $data );
			$this->assertWPError( $result );
			$this->assertSame( 'invalid_type', $result->get_error_code() );
		}
	}

	public function test_create_stores_the_type_and_an_entry_mode_that_defaults_to_all(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$type_id    = Type_Fixtures::id();

		$all      = $repository->find( $repository->create( array( 'type_id' => $type_id, 'title' => 'All Mode', 'open_date' => '2020-01-01', 'close_date' => '2020-01-02' ) ) );
		$selected = $repository->find( $repository->create( array( 'type_id' => $type_id, 'title' => 'Selected Mode', 'open_date' => '2020-01-01', 'close_date' => '2020-01-02', 'entry_mode' => 'selected' ) ) );
		$bogus    = $repository->find( $repository->create( array( 'type_id' => $type_id, 'title' => 'Bogus Mode', 'open_date' => '2020-01-01', 'close_date' => '2020-01-02', 'entry_mode' => 'x' ) ) );

		$this->assertSame( $type_id, (int) $all->type_id );
		$this->assertSame( 'all', $all->entry_mode );
		$this->assertSame( 'selected', $selected->entry_mode );
		$this->assertSame( 'all', $bogus->entry_mode );
	}

	public function test_update_changes_the_type_until_the_competition_has_entries(): void {
		$repository = new Competitions_Repository( $GLOBALS['wpdb'] );
		$types      = new Competition_Types_Repository();
		$first      = Type_Fixtures::id();
		$second     = (int) $types->create( 'Second', array( 'categories' => array( array( 'label' => 'Open', 'slug' => 'open', 'quota' => 1 ) ) ) );
		$id         = $repository->create( array( 'type_id' => $first, 'title' => 'Movable' ) );

		$this->assertTrue( $repository->update( $id, array( 'type_id' => $second ) ) );
		$this->assertSame( $second, (int) $repository->find( $id )->type_id );

		$invalid = $repository->update( $id, array( 'type_id' => 999999 ) );
		$this->assertWPError( $invalid );
		$this->assertSame( 'invalid_type', $invalid->get_error_code() );

		Entry_Fixtures::insert_entry( $id, 'open', 1, array() );

		$locked = $repository->update( $id, array( 'type_id' => $first ) );
		$this->assertWPError( $locked );
		$this->assertSame( 'type_locked', $locked->get_error_code() );
		$this->assertSame( $second, (int) $repository->find( $id )->type_id );

		$this->assertTrue( $repository->update( $id, array( 'title' => 'Renamed', 'type_id' => $second ) ), 'Posting the same type is not a change.' );
	}
}
