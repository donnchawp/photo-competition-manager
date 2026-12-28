<?php
/**
 * Golden-master snapshot tests for Voting_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#10).
 * Nonces are normalized so snapshots do not churn per run.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Progress_Guide;
use PhotoCompetitionManager\Admin\Voting_Controller;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Admin\Voting_Controller
 */
class Voting_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Competitions_Repository */
	private $competitions;

	/** @var Images_Repository */
	private $images;

	/** @var Members_Repository */
	private $members;

	/** @var Voting_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();
		$this->competitions = new Competitions_Repository();
		$this->images       = new Images_Repository();
		$this->members      = new Members_Repository();
		$this->controller   = new Voting_Controller( $this->competitions, $this->images, $this->members );
	}

	/**
	 * Render the page and return normalized HTML.
	 *
	 * @param array<int,int> $dynamic_ids Auto-increment IDs (e.g. competition ID) to
	 *                                    normalize; these are not stable across test
	 *                                    runs because MySQL does not roll back
	 *                                    auto-increment counters with the transactional
	 *                                    test rollback, so byte-exact comparison would
	 *                                    otherwise churn on every run.
	 */
	private function render_normalized( array $dynamic_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();
		// Normalize per-run nonces: _wpnonce=<10 hex> and nonce field values.
		$html = preg_replace( '/(_wpnonce=)[a-f0-9]{10}/', '$1NONCE', $html );
		$html = preg_replace( '/(name="_wpnonce" value=")[a-f0-9]{10}/', '$1NONCE', $html );
		// Normalize non-deterministic auto-increment IDs, scoped to the specific
		// contexts where a competition ID legitimately appears in the markup:
		// URL query args and data attributes. A document-wide digit replacement
		// is too broad -- on a fresh DB the ID is a small integer (1-5) that
		// collides with unrelated numbers (step-circle labels, tab counts),
		// causing false snapshot failures.
		foreach ( $dynamic_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			// competition=<id> query arg, e.g. "...&competition=2884&...".
			$html = preg_replace( '/competition=' . $id_pattern . '(?!\d)/', 'competition=ID', $html );
			// focus=<id>_<slug> query arg, e.g. "...&focus=2884_colour".
			$html = preg_replace( '/focus=' . $id_pattern . '_/', 'focus=ID_', $html );
			// data-competition-id="<id>" attribute.
			$html = preg_replace( '/data-competition-id="' . $id_pattern . '"/', 'data-competition-id="ID"', $html );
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
	 * @param string         $scenario    Snapshot scenario name.
	 * @param array<int,int> $dynamic_ids Auto-increment IDs to normalize before comparing.
	 */
	private function assert_matches_snapshot( string $scenario, array $dynamic_ids = array() ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/voting-render', $scenario, $this->render_normalized( $dynamic_ids ) );
	}

	/**
	 * Seed a competition with the given categories and return its ID.
	 *
	 * @param array<int,array{slug:string,label:string}> $categories Category defs.
	 */
	private function seed_competition( array $categories ): int {
		return $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Spring Show',
				'slug'       => 'spring-show',
				'open_date'  => null,
				'close_date' => null,
				'settings'   => array( 'categories' => $categories ),
			)
		);
	}

	public function test_with_no_open_competition_there_are_no_controls(): void {
		$html = $this->render_html();

		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "notice-warning")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//*[contains(concat(" ", normalize-space(@class), " "), " photo-comp-step ")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//a[contains(@href, "action=")]' ) );
	}

	public function test_with_no_images_there_is_no_workflow_to_run(): void {
		$comp_id = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		$html = $this->render_html();

		$this->assertSame( 0, $this->count_matching( $html, '//*[contains(concat(" ", normalize-space(@class), " "), " photo-comp-step ")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//*[contains(@class, "photo-comp-category-tabs")]' ) );
		// The competition's steps still show, with what to do next.
		$this->assertSame( 1, $this->count_matching( $html, '//ol[contains(@class, "photo-comp-progress-steps")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[@class="photo-comp-progress-next"]//a[contains(@href, "competition=' . $comp_id . '")]' ) );
	}

	public function test_render_happy_path(): void {
		$comp_id   = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
				array(
					'slug'  => 'mono',
					'label' => 'Mono',
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		foreach ( array( 'colour', 'mono' ) as $cat ) {
			$this->images->create(
				array(
					'competition_id' => $comp_id,
					'member_id'      => $member_id,
					'category'       => $cat,
					'filename'       => $cat . '.jpg',
					'random_number'  => 100,
				)
			);
		}
		$this->assert_matches_snapshot( 'happy-path', array( $comp_id ) );
	}

	/**
	 * Seed a selected-entrants competition with a colour entry from each of
	 * Ann and Bob, both entrants.
	 *
	 * @param string $fee Entry fee, or '' for none.
	 * @return array{0:int,1:int,2:int} Competition, Ann and Bob IDs.
	 */
	private function seed_fee_competition( string $fee ): array {
		$comp_id  = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Spring Show',
				'slug'       => 'spring-show',
				'entry_mode' => 'selected',
				'entry_fee'  => $fee,
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
				),
			)
		);
		$entrants = new Entrants_Repository();
		$ids      = array( $comp_id );
		foreach ( array( 'Ann', 'Bob' ) as $name ) {
			$member_id = $this->members->create(
				array(
					'name'  => $name,
					'email' => strtolower( $name ) . '@example.com',
					'grade' => 'beginner',
				)
			);
			$entrants->add( $comp_id, $member_id );
			Entry_Fixtures::insert_entry( $comp_id, 'colour', $member_id, array() );
			$ids[] = $member_id;
		}

		return $ids;
	}

	/**
	 * The unpaid-entrants warning on the page, or '' when there is none.
	 *
	 * @return string
	 */
	private function unpaid_notice(): string {
		preg_match( '#<div class="notice notice-warning photo-comp-unpaid-notice">.*?</div>#s', $this->render_html(), $match );

		return $match[0] ?? '';
	}

	public function test_render_warns_about_entrants_who_have_not_paid(): void {
		list( $comp_id, $ann ) = $this->seed_fee_competition( '€20' );
		( new Entrants_Repository() )->set_paid( $comp_id, $ann, false );

		$notice = $this->unpaid_notice();

		$this->assertStringContainsString( 'Ann', $notice );
		$this->assertStringNotContainsString( 'Bob', $notice );
		$this->assertStringContainsString( 'tab=entrants', $notice );
	}

	public function test_render_has_no_payment_warning_when_everyone_has_paid(): void {
		$this->seed_fee_competition( '€20' );

		$this->assertSame( '', $this->unpaid_notice() );
	}

	/**
	 * Only entries on the ballot matter on competition night, so an unpaid
	 * entrant who never uploaded isn't named.
	 */
	public function test_render_payment_warning_leaves_out_unpaid_entrants_without_entries(): void {
		list( $comp_id ) = $this->seed_fee_competition( '€20' );
		$cat             = $this->members->create(
			array(
				'name'  => 'Cat',
				'email' => 'cat@example.com',
				'grade' => 'beginner',
			)
		);
		$entrants        = new Entrants_Repository();
		$entrants->add( $comp_id, $cat );
		$entrants->set_paid( $comp_id, $cat, false );

		$this->assertSame( '', $this->unpaid_notice() );
	}

	/**
	 * Render the page with one entrant holding the given grade.
	 *
	 * @param string $grade Entrant's stored grade.
	 * @return string Rendered HTML.
	 */
	private function render_with_entrant_grade( string $grade ): string {
		$comp_id   = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		$member_id = Member_Fixtures::insert_with_grade( 'Ada', 'ada@example.com', $grade );
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
			)
		);

		ob_start();
		$this->controller->render();
		return (string) ob_get_clean();
	}

	/**
	 * Seed a one-category competition with an entry and the given workflow state.
	 *
	 * @param array<string,mixed> $workflow Stored workflow state.
	 */
	private function seed_competition_with_workflow( array $workflow ): void {
		$comp_id   = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
			)
		);
		$this->competitions->save_workflow( $comp_id, $workflow );
	}

	/**
	 * The active step's slideshow button carries what the admin slideshow
	 * posts, and no competition slug, which the server never read.
	 */
	public function test_render_active_slideshow_button_sends_no_competition_slug(): void {
		$this->seed_competition_with_workflow( array( 'uploads_closed' => true ) );

		$html = $this->render_html();

		$this->assertStringContainsString( 'photo-competition-manager-start-slideshow', $html );
		$this->assertStringNotContainsString( 'data-competition-slug', $html );
	}

	/**
	 * Step durations come from the competition's own settings, not the old
	 * club defaults, which competition types replaced.
	 */
	public function test_render_step_durations_come_from_the_competition(): void {
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( array( 'slideshow' => array( 'preview_duration' => 77 ) ) ) );
		$comp_id   = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Show',
				'slug'     => 'spring-show',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'slideshow'  => array( 'preview_duration' => 42 ),
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
			)
		);
		$this->competitions->save_workflow( $comp_id, array( 'uploads_closed' => true ) );

		$html = $this->render_html();
		delete_option( 'photo_comp_default_settings' );

		$this->assertStringContainsString( 'photo-comp-step-duration" value="42"', $html );
		$this->assertStringNotContainsString( 'value="77"', $html );
	}

	/**
	 * A completed competition's Slideshow and Critique replay buttons carry no
	 * competition slug either.
	 */
	public function test_render_replay_buttons_send_no_competition_slug(): void {
		$this->seed_competition_with_workflow(
			array(
				'uploads_closed' => true,
				'stages'         => array( 'colour' => Competition_Workflow::STAGE_DONE ),
			)
		);

		$html = $this->render_html();

		$this->assertStringContainsString( 'All Categories Complete', $html );
		$this->assertStringContainsString( 'photo-competition-manager-start-slideshow', $html );
		$this->assertStringNotContainsString( 'data-competition-slug', $html );
	}

	/**
	 * One Show scores button covers the whole competition, and it's only
	 * there once every category is done.
	 */
	public function test_render_offers_show_scores_only_once_every_category_is_done(): void {
		$comp_id = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
				array(
					'slug'  => 'mono',
					'label' => 'Mono',
				),
			)
		);
		Entry_Fixtures::insert_scored_entry( $comp_id, 'colour', 'Ada', 'beginner', array( 9 ) );
		Entry_Fixtures::insert_scored_entry( $comp_id, 'mono', 'Grace', 'beginner', array( 8 ) );

		$buttons = array();
		foreach ( array( Competition_Workflow::STAGE_VOTING, Competition_Workflow::STAGE_CRITIQUE, Competition_Workflow::STAGE_DONE ) as $mono ) {
			$this->competitions->save_workflow(
				$comp_id,
				array(
					'uploads_closed' => true,
					'stages'         => array(
						'colour' => Competition_Workflow::STAGE_DONE,
						'mono'   => $mono,
					),
				)
			);
			$buttons[ $mono ] = $this->count_matching( $this->render_html(), '//button[normalize-space() = "Show scores"]' );
		}

		$this->assertSame(
			array(
				Competition_Workflow::STAGE_VOTING   => 0,
				Competition_Workflow::STAGE_CRITIQUE => 0,
				Competition_Workflow::STAGE_DONE     => 1,
			),
			$buttons
		);
	}

	/**
	 * A finished category's steps are all crossed out, so the page says which category to do next (#482).
	 *
	 * @dataProvider next_category_cases
	 * @param array<string, string> $stages Each category's stage.
	 * @param string                $on     The category the page shows.
	 * @param string                $next   The category it should lead to, or '' for none.
	 */
	public function test_a_finished_category_leads_to_the_next_one( array $stages, string $on, string $next ): void {
		$categories = array();
		foreach ( array_keys( $stages ) as $slug ) {
			$categories[] = array(
				'slug'  => $slug,
				'label' => ucfirst( $slug ),
			);
		}
		$comp_id = $this->seed_competition( $categories );
		foreach ( array_keys( $stages ) as $slug ) {
			Entry_Fixtures::insert_scored_entry( $comp_id, $slug, 'Ada ' . $slug, 'beginner', array( 9 ) );
		}
		$this->competitions->save_workflow(
			$comp_id,
			array(
				'uploads_closed' => true,
				'stages'         => $stages,
			)
		);

		$_GET['focus'] = $comp_id . '_' . $on;
		$html          = $this->render_html();
		unset( $_GET['focus'] );

		$links = '//a[starts-with( normalize-space(), "Go to " )]';
		if ( '' === $next ) {
			$this->assertSame( 0, $this->count_matching( $html, $links ) );
			return;
		}
		$this->assertSame( 1, $this->count_matching( $html, $links ) );
		$this->assertSame( 1, $this->count_matching( $html, '//a[normalize-space() = "Go to ' . ucfirst( $next ) . '"][contains( @href, "focus=' . $comp_id . '_' . $next . '" )]' ) );
	}

	/**
	 * Cases for test_a_finished_category_leads_to_the_next_one().
	 *
	 * @return array<string, array{array<string, string>, string, string}>
	 */
	public function next_category_cases(): array {
		$new    = Competition_Workflow::STAGE_NOT_STARTED;
		$voting = Competition_Workflow::STAGE_VOTING;
		$done   = Competition_Workflow::STAGE_DONE;

		return array(
			'the first unfinished one, though an earlier tab' => array(
				array(
					'colour' => $new,
					'mono'   => $done,
					'nature' => $new,
				),
				'mono',
				'colour',
			),
			'the one with voting open comes first' => array(
				array(
					'colour' => $done,
					'mono'   => $new,
					'nature' => $voting,
				),
				'colour',
				'nature',
			),
			'not while it has steps left'          => array(
				array(
					'colour' => Competition_Workflow::STAGE_CRITIQUE,
					'mono'   => $new,
				),
				'colour',
				'',
			),
			'not once every category is done'      => array(
				array(
					'colour' => $done,
					'mono'   => $done,
				),
				'colour',
				'',
			),
		);
	}

	/**
	 * Every slideshow asks for a category's images the same way, so a Critique button says it's one.
	 */
	public function test_only_critique_buttons_ask_for_what_judges_wrote(): void {
		$comp_id  = $this->seed_judged_competition();
		$settings = json_decode( $this->competitions->find( $comp_id )->settings, true );
		$buttons  = array();

		foreach ( array( false, true ) as $several ) {
			$settings['voting']['several_categories'] = $several;
			$this->competitions->update( $comp_id, array( 'settings' => $settings ) );

			foreach ( array( 'not_started', 'voting', 'critique', 'done' ) as $stage ) {
				$this->competitions->save_workflow(
					$comp_id,
					array(
						'uploads_closed' => true,
						'stages'         => array( 'colour' => $stage ),
					)
				);
				preg_match_all( '#<button[^>]*start-slideshow[^>]*>.*?</button>#s', $this->render_html(), $match );
				foreach ( $match[0] as $button ) {
					$name               = trim( preg_replace( '/[^\w ()]+/', '', html_entity_decode( wp_strip_all_tags( $button ) ) ) );
					$buttons[ $name ][] = str_contains( $button, 'data-critiques="1"' );
				}
			}
		}

		$asks = array_map( fn( array $asked ) => array_unique( $asked ), $buttons );
		ksort( $asks );
		$this->assertSame(
			array(
				'Critique'                => array( true ),
				'Play Preview (optional)' => array( false ),
				'Slideshow'               => array( false ),
				'Start Critique'          => array( true ),
				'Start Slideshow'         => array( false ),
			),
			$asks
		);
	}

	/**
	 * Uploads can't reopen once a category's voting has started, so Reopen is
	 * disabled with the reason.
	 */
	public function test_render_disables_reopen_once_a_category_has_started_voting(): void {
		$this->seed_competition_with_workflow(
			array(
				'uploads_closed' => true,
				'stages'         => array( 'colour' => 'critique' ),
			)
		);

		$html = $this->render_html();

		$this->assertStringContainsString( '<button type="button" class="button button-small" disabled title="Voting has started in Colour. Reset that category before reopening uploads.">Reopen</button>', $html );
		$this->assertStringNotContainsString( 'action=toggle_uploads', $html );
	}

	/**
	 * A category reset with its votes kept is back at step 1 but still has votes, so it
	 * offers Reset again: moving its entries needs those votes cleared.
	 */
	public function test_render_offers_reset_at_step_one_while_the_category_has_votes(): void {
		$comp_id   = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$image_id  = $this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
			)
		);

		ob_start();
		$this->controller->render();
		$this->assertStringNotContainsString( 'photo-comp-reset-toggle', (string) ob_get_clean() );

		Vote_Fixtures::cast( $comp_id, 'colour', array( $image_id => 5 ), 'A Voter' );

		ob_start();
		$this->controller->render();
		$this->assertStringContainsString( 'photo-comp-reset-toggle', (string) ob_get_clean() );
	}

	/**
	 * An entrant whose grade isn't in the club's list blocks voting, and the
	 * notice names the grade.
	 */
	public function test_render_blocks_entrant_with_grade_not_in_club_list(): void {
		$html = $this->render_with_entrant_grade( 'legacy' );

		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'Ada (ada@example.com)', $html );
		$this->assertStringContainsString( '&quot;legacy&quot; isn&#039;t one of the club&#039;s grades', $html );
		$this->assertStringNotContainsString( 'id="focus-panel"', $html );
	}

	/**
	 * A grade label stored instead of its slug, as the old sample CSV did,
	 * blocks voting.
	 */
	public function test_render_blocks_entrant_with_grade_label_stored(): void {
		$html = $this->render_with_entrant_grade( 'Beginner' );

		$this->assertStringContainsString( '&quot;Beginner&quot; isn&#039;t one of the club&#039;s grades', $html );
	}

	/**
	 * An entrant with no grade blocks voting, and the notice says so.
	 */
	public function test_render_blocks_entrant_with_no_grade(): void {
		$html = $this->render_with_entrant_grade( '' );

		$this->assertStringContainsString( 'Ada (ada@example.com)', $html );
		$this->assertStringContainsString( 'no grade', $html );
	}

	/**
	 * The quick actions use the same pages the missing-pages check and the
	 * emails go by: the competition's own voting page, and the club's results
	 * and top 3 pages.
	 */
	public function test_render_quick_actions_link_the_competitions_pages(): void {
		update_option(
			'photo_comp_default_settings',
			Competition_Settings::encode(
				array(
					'urls' => array(
						'voting_page'  => 'https://example.com/club-vote',
						'results_page' => 'https://example.com/club-results',
						'top3_page'    => 'https://example.com/club-top3',
					),
				)
			)
		);
		$comp_id   = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Show',
				'slug'     => 'spring-show',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'urls'       => array(
						'voting_page' => 'https://example.com/spring-vote',
					),
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
				'random_number'  => 100,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-voting-url="https://example.com/spring-vote"', $html );
		$this->assertStringNotContainsString( 'club-vote', $html );
		$this->assertStringContainsString( 'href="https://example.com/club-results"', $html );
		$this->assertStringContainsString( 'href="https://example.com/club-top3"', $html );
	}

	/**
	 * Voting modes, and whether the quick actions show the saved voting password.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function voting_password_modes(): array {
		return array(
			'members vote with the password'  => array( 'password', true ),
			'members vote with emailed links' => array( 'token', true ),
			'judges score it'                 => array( 'judges', false ),
		);
	}

	/**
	 * The quick actions show the voting password whenever members need it: to
	 * vote with it, or with their emailed links as a check they're in the room.
	 * Judges never need it, so showing it would have the admin share one nobody
	 * can use (#262).
	 *
	 * @dataProvider voting_password_modes
	 *
	 * @param string $auth_mode How the competition's votes are cast.
	 * @param bool   $shown     Whether the password should be shown.
	 */
	public function test_render_quick_actions_show_the_voting_password_only_when_members_need_it( string $auth_mode, bool $shown ): void {
		$comp_id = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Show',
				'slug'     => 'spring-show',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'voting'     => array(
						'auth_mode' => $auth_mode,
						'password'  => 'snapdragon',
					),
					// The password goes with the voting page's QR code.
					'urls'       => array( 'voting_page' => 'https://example.com/spring-vote' ),
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
				'random_number'  => 100,
			)
		);

		$html = $this->render_html();

		$this->assertSame( $shown, str_contains( $html, 'snapdragon' ) );
	}

	/**
	 * Seed a competition whose members vote with emailed links, with Ada's
	 * colour entry and colour taking votes.
	 *
	 * @return int Competition ID.
	 */
	private function seed_links_competition_taking_votes(): int {
		$comp_id   = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Links Show',
				'slug'     => 'links-show',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'voting'     => array( 'auth_mode' => 'token' ),
					'urls'       => array( 'voting_page' => 'https://example.com/vote' ),
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		Entry_Fixtures::insert_entry( $comp_id, 'colour', $member_id, array() );
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );

		return $comp_id;
	}

	public function test_render_offers_to_email_voting_links_until_they_are_sent(): void {
		$comp_id = $this->seed_links_competition_taking_votes();

		$html = $this->render_html();

		$this->assertStringContainsString( 'action=email_voting_links', str_replace( '&#038;', '&amp;', $html ) );
		$this->assertMatchesRegularExpression( '/<option value="\d+">Ada<\/option>/', $html );

		( new Competition_Workflow() )->record_voting_links_sent( $comp_id, array( 'colour' ) );
		$html = $this->render_html();

		$this->assertStringNotContainsString( 'action=email_voting_links', str_replace( '&#038;', '&amp;', $html ) );
		$this->assertMatchesRegularExpression( '/<option value="\d+">Ada<\/option>/', $html );
	}

	/**
	 * A competition taking several categories at once runs as one list of
	 * steps: open voting in every category, close it in every category, then
	 * critique each one. There are no category tabs and no slideshow before
	 * the critique, and a category without entries is left out.
	 */
	public function test_a_competition_taking_several_categories_runs_as_one_list_of_steps(): void {
		$comp_id = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Several Show',
				'slug'     => 'several-show',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
						array(
							'slug'  => 'mono',
							'label' => 'Mono',
						),
						array(
							'slug'  => 'nature',
							'label' => 'Nature',
						),
					),
					'voting'     => array( 'several_categories' => true ),
				),
			)
		);
		Entry_Fixtures::insert_entry( $comp_id, 'colour', 1, array() );
		Entry_Fixtures::insert_entry( $comp_id, 'mono', 2, array() );
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( $comp_id );

		$html = str_replace( '&#038;', '&amp;', $this->render_html() );

		$this->assertStringNotContainsString( 'photo-comp-category-tabs', $html );
		$this->assertStringNotContainsString( 'action=open_category_voting', $html );
		$this->assertSame( 3, preg_match_all( '/class="photo-comp-step\b/', $html ) );
		$this->assertSame( 1, substr_count( $html, 'action=open_all_voting' ), 'Opening is a step, not also a status bar button.' );
		$this->assertMatchesRegularExpression( '/step-active[^"]*">(?:(?!class="photo-comp-step\b).)*action=open_all_voting/s', $html );
		$this->assertStringNotContainsString( 'photo-comp-reset-toggle', $html );

		$workflow->open_all_voting( $comp_id );
		$html = str_replace( '&#038;', '&amp;', $this->render_html() );

		$this->assertMatchesRegularExpression( '/step-active[^"]*">(?:(?!class="photo-comp-step\b).)*action=close_all_voting/s', $html );
		$this->assertStringNotContainsString( 'action=close_category_voting', $html );
		$this->assertSame( 2, substr_count( $html, 'photo-comp-voting-dot' ) );
		$this->assertStringContainsString( 'action=reset_all_voting', $html );

		$workflow->close_all_voting( $comp_id );
		$html = $this->render_html();

		$this->assertSame( array( 'colour', 'mono' ), $this->critique_buttons( $html ) );

		$workflow->advance( $comp_id, 'colour', Competition_Workflow::STAGE_DONE );

		$this->assertSame( array( 'mono' ), $this->critique_buttons( $this->render_html() ) );
	}

	/**
	 * The categories offered a critique on the page, and each one's Done
	 * button that finishes it.
	 *
	 * @param string $html Rendered page.
	 * @return array<int, string> Category slugs, in page order.
	 */
	private function critique_buttons( string $html ): array {
		preg_match_all( '/class="[^"]*photo-competition-manager-start-slideshow[^"]*"[^>]*data-category="([^"]+)"/', $html, $starts );
		preg_match_all( '/class="[^"]*photo-comp-continue-step[^"]*"[^>]*data-category="([^"]+)"\s+data-next-step="6"/', $html, $done );
		$this->assertSame( $starts[1], $done[1], 'Each category with a critique has a button to finish it.' );

		return $starts[1];
	}

	public function test_render_offers_no_voting_links_when_members_vote_with_the_password(): void {
		$comp_id = $this->seed_links_competition_taking_votes();
		$this->competitions->update( $comp_id, array( 'settings' => array( 'voting' => array( 'auth_mode' => 'password' ) ) ) );

		$html = $this->render_html();

		$this->assertStringNotContainsString( 'email_voting_links', $html );
		$this->assertStringNotContainsString( 'send_voting_link', $html );
	}

	/**
	 * The Results and Top 3 buttons carry the share link, before and after
	 * results are published, so they work while the club's results are private.
	 */
	public function test_render_results_buttons_carry_the_share_link(): void {
		update_option(
			'photo_comp_default_settings',
			Competition_Settings::encode(
				array(
					'urls' => array(
						'results_page' => 'https://example.com/results',
						'top3_page'    => 'https://example.com/top3',
					),
				)
			)
		);
		$hash      = '0123456789abcdef0123456789abcdef';
		$comp_id   = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Spring Show',
				'slug'       => 'spring-show',
				'share_hash' => $hash,
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
				'random_number'  => 100,
			)
		);
		$render = function (): string {
			ob_start();
			$this->controller->render();
			return (string) ob_get_clean();
		};

		foreach ( array( 'before publishing', 'after publishing' ) as $when ) {
			if ( 'after publishing' === $when ) {
				Workflow_Fixtures::publish_results( $comp_id );
			}
			$html = $render();
			$this->assertStringContainsString( 'href="https://example.com/results?share=' . $hash . '"', $html, $when );
			$this->assertStringContainsString( 'href="https://example.com/top3?share=' . $hash . '"', $html, $when );
		}
	}

	/**
	 * With no top 3 page anywhere, the Voting screen offers no Top 3 button.
	 */
	public function test_render_quick_actions_omit_top3_without_a_top3_page(): void {
		update_option(
			'photo_comp_default_settings',
			Competition_Settings::encode(
				array(
					'urls' => array(
						'voting_page'  => 'https://example.com/vote',
						'results_page' => 'https://example.com/results',
					),
				)
			)
		);
		$comp_id   = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
				'random_number'  => 100,
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'href="https://example.com/results"', $html );
		$this->assertStringNotContainsString( 'Top 3 Results', $html );
	}

	/**
	 * More than one open competition is a setup mistake, left over from
	 * before only one could be open, so warn and name the competitions.
	 */
	public function test_render_warns_when_multiple_competitions_open(): void {
		$this->seed_competition( array() );
		$this->insert_overlapping_competition( 'Autumn Show', 'autumn-show' );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'More than one competition is open', $html );
		$this->assertStringContainsString( 'Spring Show', $html );
		$this->assertStringContainsString( 'Autumn Show', $html );
	}

	/**
	 * Seed two open competitions, as saved before only one could be open.
	 * "Spring Show" opened later but was created first, so it is the current
	 * competition, while "Old Show" is the newest by created_at.
	 *
	 * @param array<int,string> $current_open Categories with voting open in Spring Show.
	 * @param array<int,string> $older_open   Categories with voting open in Old Show.
	 * @return array{0:int,1:int} Spring Show and Old Show IDs.
	 */
	private function seed_two_open_competitions( array $current_open = array(), array $older_open = array() ): array {
		$current_id = $this->insert_overlapping_competition(
			'Spring Show',
			'spring-show',
			array(
				'open_date'  => utc_time( -5 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 25 * DAY_IN_SECONDS ),
				'settings'   => wp_json_encode(
					array(
						'categories' => array(
							array(
								'slug'  => 'colour',
								'label' => 'Colour',
							),
						),
					)
				),
				'created_at' => '2020-01-01 00:00:00',
			)
		);
		$older_id   = $this->insert_overlapping_competition(
			'Old Show',
			'old-show',
			array(
				'open_date' => utc_time( -30 * DAY_IN_SECONDS ),
				'settings'  => wp_json_encode(
					array(
						'categories' => array(
							array(
								'slug'  => 'mono',
								'label' => 'Mono',
							),
						),
					)
				),
			)
		);

		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		foreach ( array(
			$current_id => 'colour',
			$older_id   => 'mono',
		) as $comp_id => $cat ) {
			$this->images->create(
				array(
					'competition_id' => $comp_id,
					'member_id'      => $member_id,
					'category'       => $cat,
					'filename'       => $cat . '.jpg',
					'random_number'  => 100,
				)
			);
		}

		// Two categories voting at once can't be reached through the workflow
		// any more, but competitions saved before only one could be open may
		// have it, so this writes the state directly.
		foreach ( array(
			$current_id => $current_open,
			$older_id   => $older_open,
		) as $comp_id => $open ) {
			$this->competitions->save_workflow(
				$comp_id,
				array( 'stages' => array_fill_keys( $open, Competition_Workflow::STAGE_VOTING ) )
			);
		}

		return array( $current_id, $older_id );
	}

	/**
	 * Render the page and return its HTML.
	 */
	private function render_html(): string {
		ob_start();
		$this->controller->render();
		return (string) ob_get_clean();
	}

	/**
	 * Seed a judged competition with an entry, Ann (who has scored), Bob and
	 * Cat (who haven't), with the colour category's voting open.
	 *
	 * @return int Competition ID.
	 */
	private function seed_judged_competition(): int {
		$comp_id   = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Judged Show',
				'slug'     => 'judged-show',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'voting'     => array( 'auth_mode' => 'judges' ),
				),
			)
		);
		$member_id = $this->members->create(
			array(
				'name'  => 'Ada',
				'email' => 'ada@example.com',
				'grade' => 'beginner',
			)
		);
		$image_id  = $this->images->create(
			array(
				'competition_id' => $comp_id,
				'member_id'      => $member_id,
				'category'       => 'colour',
				'filename'       => 'colour.jpg',
				'random_number'  => 100,
			)
		);
		$judges    = new Judges_Repository();
		$links     = new Competition_Judges_Repository();
		$ann_id    = $judges->create( 'Ann', 'ann@example.com' );
		$links->assign( $comp_id, $ann_id );
		$links->assign( $comp_id, $judges->create( 'Bob', 'bob@example.com' ) );
		$links->assign( $comp_id, $judges->create( 'Cat', 'cat@example.com' ) );
		Vote_Fixtures::cast_by_judge( $comp_id, 'colour', $ann_id, array( $image_id => 7 ) );
		$this->competitions->save_workflow(
			$comp_id,
			array(
				'uploads_closed' => true,
				'stages'         => array( 'colour' => Competition_Workflow::STAGE_VOTING ),
			)
		);

		return $comp_id;
	}

	/**
	 * A judged competition with voting open lists each judge as Scored, or how
	 * many images their draft has scored, and shows no scores.
	 */
	public function test_render_judged_voting_shows_which_judges_have_scored(): void {
		$competition = $this->competitions->find( $this->seed_judged_competition() );
		$ballots     = new Ballots();
		$links       = array_column( ( new Competition_Judges_Repository() )->judges_for( (int) $competition->id ), 'token', 'name' );
		$image_id    = (int) $this->images->find_entered( (int) $competition->id )[0]->id;
		$this->assertTrue( $ballots->save_draft( $competition, 'colour', $ballots->judge_voter( $competition, $links['Bob'] ), $image_id, '7' ) );

		$html = $this->render_html();

		$this->assertStringContainsString( 'photo-comp-judges-progress', $html );
		$this->assertMatchesRegularExpression( '/Ann<\/td>\s*<td>Scored</', $html );
		$this->assertMatchesRegularExpression( '/Bob<\/td>\s*<td>Draft: 1 of 1 scored</', $html );
		$this->assertMatchesRegularExpression( '/Cat<\/td>\s*<td>Draft: 0 of 1 scored</', $html );
		// The progress guide numbers its seventh step 7; that isn't a score.
		$this->assertStringNotContainsString( '>7<', preg_replace( '#<ol class="photo-comp-progress-steps">.*?</ol>#s', '', $html ) );
	}

	/**
	 * When several categories take votes at once there would be a panel for
	 * each of them, so none is shown.
	 */
	public function test_render_judged_voting_in_several_categories_at_once_has_no_progress(): void {
		$comp_id  = $this->seed_judged_competition();
		$settings = json_decode( $this->competitions->find( $comp_id )->settings, true );

		$settings['voting']['several_categories'] = true;
		$this->assertTrue( $this->competitions->update( $comp_id, array( 'settings' => $settings ) ) );

		$html = $this->render_html();

		$this->assertStringContainsString( 'Lock in votes in every category', $html );
		$this->assertStringNotContainsString( 'photo-comp-judges-progress', $html );
	}

	/**
	 * Judging live is one step: the slideshow leads it, and Close Voting stays
	 * beside it for when every image has its scores. The organiser needs to
	 * know which judge the room sees as which number.
	 */
	public function test_render_live_judging_runs_the_slideshow_and_numbers_the_judges(): void {
		$comp_id  = $this->seed_judged_competition();
		$settings = json_decode( $this->competitions->find( $comp_id )->settings, true );

		$settings['voting']['live_judging'] = true;
		$this->assertTrue( $this->competitions->update( $comp_id, array( 'settings' => $settings ) ) );

		$html = $this->render_html();

		$step = '//div[contains(@class, "step-active")]';
		$this->assertSame( 1, $this->count_matching( $html, $step . '//button[contains(@class, "photo-comp-start-live")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $step . '//a[contains(., "Close Voting")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, $step . '//button[contains(@class, "photo-comp-continue-step")]' ) );
		$this->assertMatchesRegularExpression( '/Judge 1: Ann<.*Judge 2: Bob<.*Judge 3: Cat</s', $html );
	}

	/**
	 * In a judged competition the judges score on their own links, so the
	 * workflow steps mustn't tell the club that members are voting (#243).
	 */
	public function test_render_judged_steps_describe_judges_scoring(): void {
		$comp_id = $this->seed_judged_competition();
		// Previewed: Open Voting is the active step and Show Slideshow is next, so both descriptions show.
		$this->competitions->save_workflow(
			$comp_id,
			array(
				'uploads_closed' => true,
				'stages'         => array( 'colour' => Competition_Workflow::STAGE_PREVIEWED ),
			)
		);

		$html = $this->render_html();

		$this->assertStringContainsString( 'Judges score on their private links', $html );
		$this->assertStringContainsString( 'Show the images to the room while the judges score', $html );
		$this->assertStringNotContainsString( 'Members vote on their devices', $html );
		$this->assertStringNotContainsString( 'members vote on their phones', $html );
	}

	/**
	 * Judges don't need the images previewed to the room, so Open Voting is
	 * the first step, with the preview beside it for a club that wants it.
	 */
	public function test_render_judged_offers_open_voting_first_with_an_optional_preview(): void {
		$comp_id = $this->seed_judged_competition();
		$this->competitions->save_workflow( $comp_id, array( 'uploads_closed' => true ) );

		$html   = $this->render_html();
		$active = '//*[contains(@class, "step-active")]';

		$this->assertSame( 1, $this->count_matching( $html, $active . '//a[contains(@href, "action=open_category_voting")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $active . '//button[contains(@class, "photo-competition-manager-start-slideshow")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, $active . '//button[contains(@class, "photo-comp-continue-step")]' ), 'Nothing to continue past.' );
		preg_match_all( '/class="step-circle [^"]*">([^<]+)</', $html, $circles );
		$this->assertSame( array( '1', '2', '3', '4' ), $circles[1], 'Open Voting is step 1 of 4.' );
	}

	/**
	 * Before voting opens there is nothing for judges to have scored, so no panel.
	 */
	public function test_render_judged_without_open_voting_has_no_progress(): void {
		$comp_id = $this->seed_judged_competition();
		$this->competitions->save_workflow( $comp_id, array( 'uploads_closed' => true ) );

		$this->assertStringNotContainsString( 'photo-comp-judges-progress', $this->render_html() );
	}

	/**
	 * Member-voted competitions show no judges panel.
	 */
	public function test_render_member_voted_has_no_judges_progress(): void {
		$this->seed_competition_with_workflow(
			array(
				'uploads_closed' => true,
				'stages'         => array( 'colour' => Competition_Workflow::STAGE_VOTING ),
			)
		);

		$this->assertStringNotContainsString( 'photo-comp-judges-progress', $this->render_html() );
	}

	/**
	 * With two competitions open, Voting Controls acts on the same one the
	 * public pages show: the latest to open, not the latest created.
	 */
	public function test_render_acts_on_the_current_competition_when_several_are_open(): void {
		list( $current_id, $older_id ) = $this->seed_two_open_competitions();

		$html = $this->render_html();

		$this->assertMatchesRegularExpression( '/More than one competition is open: <strong>[^<]*Old Show[^<]*<\/strong>/', $html );
		$this->assertStringContainsString( 'status-bar-title">Spring Show<', $html );
		$this->assertMatchesRegularExpression( '/competition=' . $current_id . '(?!\d)/', $html );
		$this->assertDoesNotMatchRegularExpression( '/competition=' . $older_id . '(?!\d)/', $html );
	}

	/**
	 * Voting left open in an older competition blocks opening voting here,
	 * and that competition has no tab, so say where it is and how to close it.
	 */
	public function test_render_names_the_competition_with_voting_open_elsewhere(): void {
		$this->seed_two_open_competitions( array(), array( 'mono' ) );

		$this->assertStringContainsString( 'Voting is open in <strong>Old Show</strong>', $this->render_html() );
	}

	/**
	 * When the current competition has voting open, that's the one the page
	 * follows, even if an older competition has voting open too.
	 */
	public function test_render_prefers_voting_open_in_the_current_competition(): void {
		$this->seed_two_open_competitions( array( 'colour' ), array( 'mono' ) );

		$this->assertStringNotContainsString( 'Voting is open in', $this->render_html() );
	}

	/**
	 * A single open competition shows no multiple-competitions warning.
	 */
	public function test_render_no_multiple_competitions_warning_for_one_open(): void {
		$this->seed_competition( array() );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'More than one competition is open', $html );
	}

	/**
	 * Once entries are finalised, Voting Controls still links to the run
	 * order the club sorts prints by, with the steps guide shown or hidden (#432).
	 */
	public function test_render_links_the_run_order_once_entries_are_finalised(): void {
		$comp_id = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		Entry_Fixtures::insert_scored_entry( $comp_id, 'colour', 'Ada', 'beginner', array() );
		$workflow = new Competition_Workflow( $this->competitions );
		$this->assertTrue( $workflow->close_uploads( $comp_id ) );
		$this->assertTrue( $workflow->finalise_entries( $comp_id ) );
		$run_order = '//a[contains(@href, "page=photo-competition-manager-finalise")][normalize-space(.)="Run order"]';

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), $run_order ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		update_user_meta( $admin, Progress_Guide::HIDDEN_META, '1' );

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), $run_order ) );
	}
}
