<?php
/**
 * Golden-master snapshot tests for Logs_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#40).
 * Nonces and non-rollback auto-increment IDs are normalized so snapshots do
 * not churn per run.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Logs_Controller;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Service\Log_Retention;

/**
 * @covers \PhotoCompetitionManager\Admin\Logs_Controller
 */
class Logs_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Logs_Repository */
	private $logs;

	/** @var Competitions_Repository */
	private $competitions;

	/** @var Logs_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();
		$this->logs         = new Logs_Repository();
		$this->competitions = new Competitions_Repository();
		$this->controller   = new Logs_Controller( $this->logs, $this->competitions );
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
	 * @param array<int,int> $log_ids         Log row IDs to normalize, same reason.
	 */
	private function render_normalized( array $competition_ids = array(), array $log_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		// Normalize per-run nonces: _wpnonce=<10 hex> query args.
		$html = preg_replace( '/(_wpnonce=)[a-f0-9]{10}/', '$1NONCE', $html );

		// Normalize non-deterministic auto-increment competition IDs, scoped to
		// the specific contexts where a competition ID legitimately appears:
		// the filter dropdown's <option value="..."> and the "competition="
		// query arg used in pagination/export links. A document-wide digit
		// replacement is too broad and would collide with unrelated numbers
		// (page counts, log IDs) elsewhere on the page.
		foreach ( $competition_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/<option value="' . $id_pattern . '"/', '<option value="ID"', $html );
			$html       = preg_replace( '/competition=' . $id_pattern . '(?!\d)/', 'competition=ID', $html );
		}

		// Normalize non-deterministic auto-increment log row IDs, scoped to
		// the specific contexts where a log ID legitimately appears: the
		// metadata toggle button's data attribute and the two metadata
		// container element IDs.
		foreach ( $log_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/data-log-id="' . $id_pattern . '"/', 'data-log-id="ID"', $html );
			$html       = preg_replace( '/id="log-metadata-' . $id_pattern . '"/', 'id="log-metadata-ID"', $html );
			$html       = preg_replace( '/id="log-metadata-row-' . $id_pattern . '"/', 'id="log-metadata-row-ID"', $html );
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
	 * @param string          $scenario         Snapshot scenario name.
	 * @param array<int,int>  $competition_ids  Competition IDs to normalize before comparing.
	 * @param array<int,int>  $log_ids          Log row IDs to normalize before comparing.
	 */
	private function assert_matches_snapshot( string $scenario, array $competition_ids = array(), array $log_ids = array() ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/logs-render', $scenario, $this->render_normalized( $competition_ids, $log_ids ) );
	}

	/**
	 * Seed a competition and return its ID.
	 *
	 * @param string      $title      Competition title.
	 * @param string|null $created_at Explicit created_at to force a deterministic
	 *                                Competitions_Repository::all() DESC ordering
	 *                                when a scenario seeds more than one
	 *                                competition; MySQL does not guarantee
	 *                                tie-break order for equal auto-assigned
	 *                                timestamps.
	 */
	private function seed_competition( string $title, ?string $created_at = null ): int {
		$id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => sanitize_title( $title ),
				// A past, closed range never overlaps the other seeded competitions.
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2020-02-01 00:00:00',
			)
		);

		if ( null !== $created_at ) {
			$this->force_created_at( $this->competitions->table(), (int) $id, $created_at );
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
	 * Seed a log entry and return its ID.
	 *
	 * @param array<string, mixed> $overrides Data overrides.
	 */
	private function seed_log( array $overrides = array() ): int {
		$defaults = array(
			'competition_id' => null,
			'event_type'     => 'settings_updated',
			'event_category' => 'settings',
			'actor_type'     => 'admin',
			'actor_id'       => $this->admin_id,
			'actor_name'     => 'Ada Lovelace',
			'description'    => 'Updated global settings.',
			'metadata'       => null,
			'created_at'     => '2026-01-15 10:30:00',
		);

		$this->logs->create( wp_parse_args( $overrides, $defaults ) );

		global $wpdb;
		return (int) $wpdb->insert_id;
	}

	public function test_with_no_logs_there_is_nothing_to_export_or_page_through(): void {
		$html = $this->render_normalized();

		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//a[contains(@href, "export_logs_csv")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//div[@class="tablenav"]' ) );
	}

	public function test_render_says_how_long_logs_are_kept(): void {
		update_option( Log_Retention::OPTION, 6 );

		$this->assertStringContainsString( '6 months', $this->render_normalized() );
	}

	public function test_render_logs_with_pagination(): void {
		// Explicit, distinct created_at (Spring Show newer than Autumn
		// Exhibition) to keep the filter dropdown's ORDER BY created_at DESC
		// list deterministic; both would otherwise tie on the auto-assigned
		// current-time timestamp.
		$comp_a = $this->seed_competition( 'Spring Show', '2026-01-15 10:00:00' );
		$comp_b = $this->seed_competition( 'Autumn Exhibition', '2026-01-14 10:00:00' );

		$log_ids = array();

		// Bulk out to 58 global (no-competition) logs so total exceeds the
		// 50-per-page limit and pagination renders (Next/Last present,
		// First/Previous absent since we are viewing page 1). Dated earlier
		// than the two logs below so those two sort onto page 1 (DESC by
		// created_at) and their metadata/no-metadata branches are exercised.
		for ( $i = 0; $i < 58; $i++ ) {
			$log_ids[] = $this->seed_log(
				array(
					'event_type'      => 'settings_updated',
					'event_category'  => 'settings',
					'description'     => 'Updated global settings entry ' . $i . '.',
					'created_at'      => '2026-01-17 00:' . str_pad( (string) ( $i % 60 ), 2, '0', STR_PAD_LEFT ) . ':00',
				)
			);
		}

		// One log with metadata, one without, both tied to a competition,
		// dated after the bulk logs so both land on page 1.
		$log_ids[] = $this->seed_log(
			array(
				'competition_id' => $comp_a,
				'event_type'     => 'image_uploaded',
				'event_category' => 'upload',
				'actor_type'     => 'member',
				'actor_name'     => 'Grace Hopper',
				'description'    => 'Uploaded "Sunset over the harbour".',
				'metadata'       => array(
					'filename' => 'sunset.jpg',
					'category' => 'colour',
				),
				'created_at'     => '2026-01-18 09:00:00',
			)
		);

		$log_ids[] = $this->seed_log(
			array(
				'competition_id' => $comp_b,
				'event_type'     => 'vote_cast',
				'event_category' => 'voting',
				'actor_type'     => 'member',
				'actor_name'     => 'Alan Turing',
				'description'    => 'Cast a vote in the Mono category.',
				'created_at'     => '2026-01-18 10:00:00',
			)
		);

		$this->assert_matches_snapshot( 'logs-with-pagination', array( $comp_a, $comp_b ), $log_ids );
	}

	public function test_a_filtered_page_keeps_its_filters_when_exporting_and_paging(): void {
		// Explicit, distinct created_at (Winter Salon newer than Summer
		// Showcase) to keep the filter dropdown's ORDER BY created_at DESC
		// list deterministic; both would otherwise tie on the auto-assigned
		// current-time timestamp.
		$comp_a = $this->seed_competition( 'Winter Salon', '2026-01-15 10:00:00' );
		$comp_b = $this->seed_competition( 'Summer Showcase', '2026-01-14 10:00:00' );

		$log_ids = array();

		// 130 matching logs (event_category=voting for comp_a) so filtered
		// pagination spans 3 pages; viewing page 2 exercises all four
		// pagination link branches (First, Previous, Next, Last).
		for ( $i = 0; $i < 130; $i++ ) {
			$log_ids[] = $this->seed_log(
				array(
					'competition_id' => $comp_a,
					'event_type'     => 'vote_cast',
					'event_category' => 'voting',
					'actor_type'     => 'member',
					'actor_name'     => 'Voter ' . $i,
					'description'    => 'Cast a vote entry ' . $i . '.',
					'created_at'     => '2026-02-0' . ( 1 + ( $i % 8 ) ) . ' 12:00:00',
				)
			);
		}

		// Non-matching logs (different category/competition) that the
		// filters must exclude.
		$this->seed_log(
			array(
				'competition_id' => $comp_b,
				'event_type'     => 'image_uploaded',
				'event_category' => 'upload',
				'description'    => 'Uploaded a photo.',
				'created_at'     => '2026-02-02 12:00:00',
			)
		);

		$this->set_query(
			array(
				'page'           => 'photo-competition-manager-logs',
				'competition'    => (string) $comp_a,
				'event_category' => 'voting',
				'event_type'     => 'vote_cast',
				'date_from'      => '2026-02-01',
				'date_to'        => '2026-02-08',
				'paged'          => '2',
			)
		);

		$html    = $this->render_normalized( array( $comp_a, $comp_b ), $log_ids );
		$filters = 'competition=ID&event_category=voting&event_type=vote_cast&date_from=2026-02-01&date_to=2026-02-08';

		// The filters stay chosen, and the count is of the logs they match.
		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="competition"]/option[@selected][.="Winter Salon"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="event_category"]/option[@selected][@value="voting"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="event_type"]/option[@selected][@value="vote_cast"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="date_from"][@value="2026-02-01"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="date_to"][@value="2026-02-08"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//p[@class="log-count"]/strong[.="130"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//td[.="Uploaded a photo."]' ) );

		// Exporting and paging keep the filters.
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(@href, "action=export_logs_csv&' . $filters . '&")]' ) );
		foreach ( array( 'First' => 1, 'Previous' => 1, 'Next' => 3, 'Last' => 3 ) as $link => $page ) {
			$this->assertSame( 1, $this->count_matching( $html, '//div[@class="tablenav-pages"]//a[contains(., "' . $link . '")][contains(@href, "' . $filters . '&paged=' . $page . '")]' ), $link );
		}
	}

	public function test_an_archived_competitions_logs_show_its_name_and_can_be_filtered(): void {
		$archived = $this->seed_competition( 'Winter Salon' );
		$this->seed_log( array( 'competition_id' => $archived ) );
		$this->competitions->archive( $archived );

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//td[normalize-space()="Winter Salon"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="competition"]/option[@value="' . $archived . '"][.="Winter Salon (Archived)"]' ) );
	}

	public function test_a_competition_older_than_the_newest_hundred_keeps_its_name(): void {
		$oldest = $this->seed_competition( 'Winter Salon', '2019-01-01 10:00:00' );
		$this->seed_log( array( 'competition_id' => $oldest ) );
		for ( $i = 0; $i < 100; $i++ ) {
			$this->seed_competition( 'Monthly ' . $i );
		}

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), '//td[normalize-space()="Winter Salon"]' ) );
	}

	public function test_the_csv_names_archived_competitions_and_only_deleted_ones_are_unknown(): void {
		$archived = $this->seed_competition( 'Winter Salon' );
		$deleted  = $this->seed_competition( 'Summer Showcase' );
		$this->seed_log( array( 'competition_id' => $archived, 'created_at' => '2026-01-15 10:00:00' ) );
		$this->seed_log( array( 'competition_id' => $deleted, 'created_at' => '2026-01-14 10:00:00' ) );
		$this->competitions->archive( $archived );
		$this->competitions->delete( $deleted );

		$rows = $this->controller->csv_rows( $this->logs->paginate( 10, 0, array() ) );

		$this->assertSame(
			array( 'Competition', 'Winter Salon', 'Unknown' ),
			array_column( $rows, 6 )
		);
	}
}
