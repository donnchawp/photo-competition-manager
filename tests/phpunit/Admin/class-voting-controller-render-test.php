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

use PhotoCompetitionManager\Admin\Voting_Controller;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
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

	public function test_render_no_open_competitions(): void {
		// No competitions created at all.
		$this->assert_matches_snapshot( 'no-open-competitions' );
	}

	public function test_render_no_images(): void {
		$comp_id = $this->seed_competition(
			array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
				),
			)
		);
		$this->assert_matches_snapshot( 'no-images', array( $comp_id ) );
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
		$comp_id = $this->competitions->create(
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
		$comp_id = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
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

		( new Votes_Repository() )->create( $comp_id, 'colour', 'A Voter', $image_id, 5 );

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
	 * Bug: a competition that doesn't override the voting page URL has
	 * $active_settings['urls']['voting_page'] === '' (empty string, but SET).
	 * The controller must fall through to the global default in that case,
	 * not treat the empty string as an authoritative "no page configured".
	 */
	public function test_render_voting_page_not_missing_when_only_global_url_set(): void {
		// Open competition with default (empty) settings: no per-competition
		// urls override, so active_settings['urls']['voting_page'] === ''.
		$this->seed_competition( array() );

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

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'Missing pages', $html );
	}

	/**
	 * The Results and Top 3 buttons use the competition's own pages, the same
	 * ones the missing-pages check and the emails go by, over the club's.
	 */
	public function test_render_quick_actions_link_the_competitions_own_pages(): void {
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
				'type_id'    => Type_Fixtures::id(),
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
						'results_page' => 'https://example.com/spring-results',
						'top3_page'    => 'https://example.com/spring-top3',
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

		$this->assertStringContainsString( 'href="https://example.com/spring-results"', $html );
		$this->assertStringContainsString( 'href="https://example.com/spring-top3"', $html );
		$this->assertStringNotContainsString( 'club-results', $html );
		$this->assertStringNotContainsString( 'club-top3', $html );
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
	 * Members of a competition taking several categories at once vote from
	 * home, so there's no slideshow for the room before or during voting.
	 */
	public function test_a_category_taking_votes_with_others_has_no_slideshow_until_the_critique(): void {
		$comp_id = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Several Show',
				'slug'     => 'several-show',
				'settings' => array(
					'categories' => array( array( 'slug' => 'colour', 'label' => 'Colour' ) ),
					'voting'     => array( 'several_categories' => true ),
				),
			)
		);
		Entry_Fixtures::insert_entry( $comp_id, 'colour', 1, array() );
		( new Competition_Workflow() )->close_uploads( $comp_id );

		$html = str_replace( '&#038;', '&amp;', $this->render_html() );

		$this->assertSame( 3, preg_match_all( '/class="photo-comp-step\b/', $html ) );
		$this->assertStringNotContainsString( 'step-completed', $html );
		$this->assertStringNotContainsString( 'photo-comp-reset-toggle', $html );
		$this->assertMatchesRegularExpression( '/step-active[^"]*">(?:(?!class="photo-comp-step\b).)*action=open_category_voting/s', $html );

		( new Competition_Workflow() )->open_voting( $comp_id, 'colour' );
		$html = str_replace( '&#038;', '&amp;', $this->render_html() );

		$this->assertSame( 1, preg_match_all( '/class="photo-comp-step\b[^"]*step-completed/', $html ) );
		$this->assertStringContainsString( 'photo-comp-reset-toggle', $html );
		$this->assertMatchesRegularExpression( '/step-active[^"]*">(?:(?!class="photo-comp-step\b).)*action=close_category_voting/s', $html );
	}

	public function test_render_marks_every_category_taking_votes_and_offers_opening_the_rest(): void {
		$comp_id = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Several Show',
				'slug'     => 'several-show',
				'settings' => array(
					'categories' => array(
						array( 'slug' => 'colour', 'label' => 'Colour' ),
						array( 'slug' => 'mono', 'label' => 'Mono' ),
						array( 'slug' => 'nature', 'label' => 'Nature' ),
					),
					'voting'     => array( 'several_categories' => true ),
				),
			)
		);
		foreach ( array( 'colour', 'mono', 'nature' ) as $i => $slug ) {
			Entry_Fixtures::insert_entry( $comp_id, $slug, $i + 1, array() );
		}
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );
		Workflow_Fixtures::set_stage( $comp_id, 'mono', Competition_Workflow::STAGE_VOTING );

		$html = $this->render_html();

		$this->assertSame( 2, substr_count( $html, 'photo-comp-voting-dot' ) );
		$this->assertStringContainsString( 'action=open_all_voting', str_replace( '&#038;', '&amp;', $html ) );

		( new Competition_Workflow() )->open_voting( $comp_id, 'nature' );
		$this->assertStringNotContainsString( 'Open in all categories', $this->render_html() );
	}

	public function test_render_open_all_ignores_a_category_with_no_entries(): void {
		$comp_id = $this->competitions->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Several Show',
				'slug'     => 'several-show',
				'settings' => array(
					'categories' => array(
						array( 'slug' => 'colour', 'label' => 'Colour' ),
						array( 'slug' => 'mono', 'label' => 'Mono' ),
						array( 'slug' => 'nature', 'label' => 'Nature' ),
					),
					'voting'     => array( 'several_categories' => true ),
				),
			)
		);
		Entry_Fixtures::insert_entry( $comp_id, 'colour', 1, array() );
		Entry_Fixtures::insert_entry( $comp_id, 'mono', 2, array() );
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );
		Workflow_Fixtures::set_stage( $comp_id, 'mono', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertStringContainsString( 'action=open_all_voting', str_replace( '&#038;', '&amp;', $this->render_html() ) );

		( new Competition_Workflow() )->open_voting( $comp_id, 'mono' );
		$this->assertStringNotContainsString( 'Open in all categories', $this->render_html() );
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
		$hash    = '0123456789abcdef0123456789abcdef';
		$comp_id = $this->competitions->create(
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
					'urls'       => array(
						'voting_page'  => 'https://example.com/vote',
						'results_page' => 'https://example.com/results',
						'top3_page'    => 'https://example.com/top3',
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
	 * Seed a judged competition with an entry, Ann (who has scored) and Bob
	 * (who hasn't), with the colour category's voting open.
	 *
	 * @return int Competition ID.
	 */
	private function seed_judged_competition(): int {
		$comp_id   = $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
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
		( new Votes_Repository() )->create_judge_ballot( $comp_id, 'colour', $ann_id, array( $image_id => 7 ) );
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
	 * A judged competition with voting open lists each judge as Scored or
	 * Waiting, and shows no scores.
	 */
	public function test_render_judged_voting_shows_which_judges_have_scored(): void {
		$comp_id = $this->seed_judged_competition();

		$html = $this->render_html();

		$this->assertStringContainsString( 'photo-comp-judges-progress', $html );
		$this->assertMatchesRegularExpression( '/Ann<\/td>\s*<td>Scored</', $html );
		$this->assertMatchesRegularExpression( '/Bob<\/td>\s*<td>Waiting</', $html );
		$this->assertStringNotContainsString( '>7<', $html );
		$this->assert_matches_snapshot( 'judged-voting-open', array( $comp_id ) );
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
	 * Guard: when neither the competition nor the global settings configure a
	 * voting page, the missing-pages notice must still appear. The fix for
	 * the bug above must not suppress a genuinely-missing page.
	 */
	public function test_render_missing_pages_notice_appears_when_no_urls_configured(): void {
		// Open competition with default (empty) settings and no global
		// default settings option saved at all.
		$this->seed_competition( array() );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Missing pages', $html );
	}
}
