<?php
/**
 * Golden-master snapshot tests for Competitions_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#40).
 * Nonces (both the wp_nonce_url() query-arg form and wp_nonce_field() hidden
 * inputs) and the wp_nonce_field() referer hidden field are normalized so
 * snapshots do not churn per run. Auto-increment competition IDs are
 * normalized in their known contexts (competition= query args, the
 * competition_id hidden field) for the same reason -- MySQL does not roll
 * back AUTO_INCREMENT counters with the transactional test rollback.
 * created_at/updated_at/deleted_at are forced directly via a helper so the
 * "Last Updated" column and list ordering are wall-clock independent and do
 * not need normalization.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Tests\Html;
use PhotoCompetitionManager\Admin\Competitions_Controller;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Competitions_Controller
 */
class Competitions_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;

	/** @var Competitions_Repository */
	private $competitions;

	/** @var Competitions_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();

		$this->competitions = new Competitions_Repository();
		$this->controller   = new Competitions_Controller( $this->competitions );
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
	 */
	private function render_normalized( array $competition_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		// Normalize per-run nonces embedded via wp_nonce_url() query args
		// (table row action links).
		$html = preg_replace( '/_wpnonce=[a-f0-9]{10}/', '_wpnonce=NONCE', $html );

		// Normalize the per-run nonce hidden-field value from wp_nonce_field()
		// (create/general/settings forms all use the same field id/name).
		$html = preg_replace(
			'/(id="photo_competition_nonce" name="photo_competition_nonce" value=")[a-f0-9]{10}(")/',
			'$1NONCE$2',
			$html
		);

		// The judges panel's nonce fields have no id, as there is one per form.
		$html = preg_replace( '/(<input type="hidden" name="photo_competition_nonce" value=")[a-f0-9]{10}(")/', '$1NONCE$2', $html );

		// Judge IDs and tokens are not stable across runs.
		$html = preg_replace( '/(name="judge_ids\[\]" value=")\d+(")/', '$1JUDGE$2', $html );
		$html = preg_replace( '/(name="judge_id" value=")\d+(")/', '$1JUDGE$2', $html );
		$html = preg_replace( '/judge=[A-Za-z0-9%_-]+/', 'judge=TOKEN', $html );

		// Member IDs in the entrants panel are not stable across runs either.
		$html = preg_replace( '/(name="member_id" value=")\d+(")/', '$1MEMBER$2', $html );
		$html = preg_replace_callback(
			'/<select[^>]*name="member_ids\[\]".*?<\/select>/s',
			static function ( $m ) {
				return preg_replace( '/(<option value=")\d+(")/', '$1MEMBER$2', $m[0] );
			},
			$html
		);

		// Normalize the referer hidden field wp_nonce_field() emits by default;
		// its value is the current REQUEST_URI, which is test-runner dependent.
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );

		// Normalize non-deterministic auto-increment competition IDs, scoped to
		// the "competition=" query-arg contexts (table row action links) and
		// the competition_id hidden field emitted by the general/settings
		// forms. A document-wide digit replacement is too broad and would
		// collide with unrelated numbers (quotas, durations, score matrices)
		// elsewhere on the page.
		foreach ( $competition_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/competition=' . $id_pattern . '(?!\d)/', 'competition=ID', $html );
			$html       = preg_replace( '/name="competition_id" value="' . $id_pattern . '"/', 'name="competition_id" value="ID"', $html );
		}

		// Type IDs are auto-increment too.
		$html = preg_replace_callback(
			'/<select id="competition_type".*?<\/select>/s',
			static function ( $m ) {
				return preg_replace( '/(<option value=")\d+(")/', '$1TYPE$2', $m[0] );
			},
			$html
		);

		// Fold numeric &#038; to &amp; so snapshots are agnostic to which
		// ampersand entity WordPress emits (esc_url uses &#038;, esc_attr
		// &amp;; core has changed usage between releases).
		$html = preg_replace( '/&#0*38;/', '&amp;', $html );

		return $html;
	}

	/**
	 * Assert live output equals the stored snapshot (see Matches_Snapshot).
	 *
	 * @param string          $scenario        Snapshot scenario name.
	 * @param array<int, int> $competition_ids Competition IDs to normalize before comparing.
	 */
	private function assert_matches_snapshot( string $scenario, array $competition_ids = array() ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/competitions-render', $scenario, $this->render_normalized( $competition_ids ) );
	}

	/**
	 * Seed a competition and return its ID.
	 *
	 * @param string               $title      Title.
	 * @param string               $slug       Slug.
	 * @param array<string, mixed> $overrides  Field overrides (open_date, close_date, settings, share_hash).
	 * @param array<string, mixed> $force      Fields to force directly on the row after insert
	 *                                         (created_at/updated_at/deleted_at), bypassing the
	 *                                         repository's wall-clock timestamp assignment so list
	 *                                         ordering and the "Last Updated" column are deterministic.
	 */
	private function seed_competition( string $title, string $slug, array $overrides = array(), array $force = array() ): int {
		$id = $this->competitions->create(
			array_merge(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => $title,
					'slug'       => $slug,
					'open_date'  => null,
					'close_date' => null,
				),
				$overrides
			)
		);

		if ( ! empty( $force ) ) {
			$this->force_fields( (int) $id, $force );
		}

		return (int) $id;
	}

	/**
	 * Force fields directly on a competition row, bypassing repository
	 * timestamp auto-assignment, to make created_at/updated_at/deleted_at
	 * deterministic in tests.
	 *
	 * @param int                  $id     Row ID.
	 * @param array<string, mixed> $fields Column => value pairs to set.
	 */
	private function force_fields( int $id, array $fields ): void {
		global $wpdb;

		$formats = array_fill( 0, count( $fields ), '%s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->competitions->table(), $fields, array( 'id' => $id ), $formats, array( '%d' ) );
	}

	/*
	 * -----------------------------------------------------------------
	 * Scenarios.
	 * -----------------------------------------------------------------
	 */

	public function test_with_no_competitions_both_views_count_none_and_the_create_form_shows(): void {
		$html = $this->render_normalized();

		$this->assertSame( 2, $this->count_matching( $html, '//ul[@class="subsubsub"]//span[@class="count"][.="(0)"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//tbody/tr/td[contains(@class, "column-primary")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="create_competition"]' ) );
	}

	public function test_render_list_offers_email_judges_only_where_judges_are_assigned(): void {
		// Scheduled, not yet open: judges get their links ahead of the night.
		$judges   = array( 'voting' => array( 'auth_mode' => 'judges' ) );
		$judged   = $this->seed_competition(
			'Judged Show',
			'judged-show',
			array(
				'open_date'  => '2099-01-01 00:00:00',
				'close_date' => '2099-01-10 00:00:00',
				'settings'   => $judges,
			)
		);
		$unjudged = $this->seed_competition(
			'Empty Panel',
			'empty-panel',
			array(
				'open_date'  => '2099-02-01 00:00:00',
				'close_date' => '2099-02-10 00:00:00',
				'settings'   => $judges,
			)
		);
		$members  = $this->seed_competition(
			'Members Show',
			'members-show',
			array(
				'open_date'  => '2099-03-01 00:00:00',
				'close_date' => '2099-03-10 00:00:00',
			)
		);
		( new Competition_Judges_Repository() )->assign( $judged, ( new Judges_Repository() )->create( 'Ann', 'ann@example.com' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, 'Email Judges' ) );
		$this->assertMatchesRegularExpression( '/action=email_judges&(#0*38;|amp;)?competition=' . $judged . '&/', $html );
		$this->assertDoesNotMatchRegularExpression( '/action=email_judges&(#0*38;|amp;)?competition=(' . $unjudged . '|' . $members . ')&/', $html );
	}

	public function test_render_list_links_each_competitions_results_page_with_its_share_link(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'results_page' => 'https://example.com/results' ) ) ) );
		$hash = '0123456789abcdef0123456789abcdef';
		$this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'open_date'  => '2099-01-01 00:00:00',
				'close_date' => '2099-01-10 00:00:00',
				'share_hash' => $hash,
			)
		);
		$render = function (): string {
			ob_start();
			$this->controller->render();
			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( 'href="https://example.com/results?share=' . $hash . '"', $render() );

		delete_option( 'photo_comp_default_settings' );
		$html = $render();

		$this->assertStringContainsString( 'Spring Show', $html );
		$this->assertStringNotContainsString( 'View Results', $html, 'without a results page there is no link' );
	}

	public function test_render_list_active_with_rows(): void {
		// Two active competitions exercising both states of the per-row
		// branches: Spring Show is currently open (open_date in the past,
		// close_date in the future) with uploads NOT closed, so it shows
		// "Close Uploads" and an active "Send Upload Emails" link. Winter
		// Show is closed (close_date in the past) with uploads closed, so it
		// shows "Open Uploads" and the disabled "Send Upload Emails" span.
		// Winter Show's updated_at is forced NULL to exercise the
		// updated_at-empty fallback to created_at in the "Last Updated"
		// column; Spring Show's updated_at differs from created_at to
		// exercise the non-fallback branch. Distinct created_at values pin
		// the ORDER BY created_at DESC list order (Winter Show first).
		$spring_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2099-01-01 00:00:00',
			),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-05 00:00:00',
			)
		);

		$winter_id = $this->seed_competition(
			'Winter Show',
			'winter-show',
			array(
				'open_date'  => null,
				'close_date' => '2020-01-01 00:00:00',
			)
		);
		Workflow_Fixtures::close_uploads( $winter_id );
		$this->force_fields(
			$winter_id,
			array(
				'created_at' => '2026-02-01 00:00:00',
				'updated_at' => null,
			)
		);

		$this->assert_matches_snapshot( 'list-active-with-rows', array( $spring_id, $winter_id ) );
	}

	/**
	 * The open competition's row says so, so an admin needn't read the dates
	 * to find it among scheduled and past ones (#437).
	 */
	public function test_the_open_competitions_row_is_labelled_open_and_a_scheduled_ones_isnt(): void {
		$this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2097-01-01 00:00:00',
			)
		);
		$this->seed_competition(
			'Summer Show',
			'summer-show',
			array(
				'open_date'  => '2098-01-01 00:00:00',
				'close_date' => '2099-01-01 00:00:00',
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( $html );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $doc );
		$label = static function ( string $title ) use ( $xpath ): string {
			$cell = $xpath->query( '//td[contains(@class, "column-primary")][strong[normalize-space(.)="' . $title . '"]]' )->item( 0 );
			self::assertNotNull( $cell, "$title has a row" );
			$badge = $xpath->query( './/span[contains(@class, "photo-comp-badge")]', $cell )->item( 0 );
			return $badge ? trim( $badge->textContent ) : '';
		};

		$this->assertSame( 'Open', $label( 'Spring Show' ) );
		$this->assertSame( '', $label( 'Summer Show' ) );
	}

	public function test_render_greys_out_open_uploads_when_reopening_is_refused(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		Workflow_Fixtures::publish_results( $comp_id );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( Html::canonical( '<span title="Hide results before reopening uploads." style="color: #888">Open Uploads</span>' ), Html::canonical( $html ) );
		$this->assertStringNotContainsString( 'action=toggle_uploads', $html );
	}

	public function test_render_greys_out_open_uploads_once_a_category_has_started_voting(): void {
		$comp_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
				),
			)
		);
		$this->competitions->save_workflow(
			$comp_id,
			array(
				'uploads_closed' => true,
				'stages'         => array( 'colour' => 'critique' ),
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( Html::canonical( '<span title="Voting has started in Colour. Reset that category before reopening uploads." style="color: #888">Open Uploads</span>' ), Html::canonical( $html ) );
		$this->assertStringNotContainsString( 'action=toggle_uploads', $html );
	}

	/**
	 * Once voting has started, the settings form can't change whether several
	 * categories take votes, and still sends the current value, so saving
	 * other settings isn't refused as a change to it.
	 */
	public function test_settings_form_keeps_several_categories_once_voting_has_started(): void {
		$comp_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'settings' => array(
					'voting'     => array( 'several_categories' => true ),
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 3,
						),
					),
				),
			)
		);
		$this->competitions->save_workflow( $comp_id, array( 'stages' => array( 'colour' => 'voting' ) ) );

		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( $this->render_tab( $comp_id, 'settings' ) );
		libxml_clear_errors();
		$checkbox = $doc->getElementById( 'voting_several_categories' );
		$posted   = array();
		foreach ( ( new \DOMXPath( $doc ) )->query( '//input[@name="voting_several_categories"][not(@disabled)]' ) as $input ) {
			if ( 'checkbox' !== $input->getAttribute( 'type' ) || $input->hasAttribute( 'checked' ) ) {
				$posted[] = $input->getAttribute( 'value' );
			}
		}

		$this->assertTrue( $checkbox->hasAttribute( 'disabled' ), 'The setting can\'t be changed.' );
		$this->assertSame( array( '1' ), $posted, 'The form sends the current value.' );
	}

	public function test_render_warns_when_multiple_competitions_open(): void {
		$this->seed_competition( 'Spring Show', 'spring-show' );
		$this->insert_overlapping_competition( 'Autumn Show', 'autumn-show' );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'More than one competition is open', $html );
		$this->assertMatchesRegularExpression( '/More than one competition is open: <strong>[^<]*Spring Show[^<]*<\/strong>/', $html );
		$this->assertMatchesRegularExpression( '/More than one competition is open: <strong>[^<]*Autumn Show[^<]*<\/strong>/', $html );
	}

	/**
	 * A title with the grade placeholder names the grades in the notice,
	 * not the placeholder.
	 */
	public function test_multiple_open_notice_shows_grade_titles_without_the_placeholder(): void {
		$this->seed_competition( '{grade} 2026', 'grade-2026' );
		$this->insert_overlapping_competition( 'Plain', 'plain', array( 'type_id' => Type_Fixtures::id() ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, preg_match( '/More than one competition is open: (.*?)<\/p>/s', $html, $notice ) );
		$this->assertStringNotContainsString( '{grade}', $notice[1] );
		$this->assertStringContainsString( '2026', $notice[1] );
		$this->assertStringContainsString( 'Plain', $notice[1] );
	}

	public function test_render_no_multiple_competitions_warning_for_one_open(): void {
		$this->seed_competition( 'Spring Show', 'spring-show' );
		$this->seed_competition( 'Winter Show', 'winter-show', array( 'close_date' => '2020-01-01 00:00:00' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'More than one competition is open', $html );
	}

	public function test_render_upload_link_job_notice_reports_skipped_members(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		update_option(
			'photo_comp_email_job_upload_test',
			array(
				'type'           => 'upload_reminder',
				'competition_id' => $comp_id,
				'processed_ids'  => array( 1, 2, 3 ),
				'status'         => 'completed',
				'total_count'    => 3,
				'sent_count'     => 1,
				'skipped_count'  => 2,
				'failed_count'   => 0,
				'error_log'      => array(),
			)
		);
		$this->set_query( array( 'job_id' => 'upload_test' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Upload link emails sent.', $html );
		$this->assertStringContainsString( 'Sent 1 of 3 emails. 2 members were skipped because they were emailed in the last 5 minutes.', $html );
	}

	public function test_render_voting_opened_job_notice_says_skipped_members_werent_sent_it_because_it_was_switched_off(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		update_option(
			'photo_comp_email_job_voting_opened_test',
			array(
				'type'           => 'voting_opened',
				'competition_id' => $comp_id,
				'processed_ids'  => array( 1, 2, 3 ),
				'status'         => 'completed',
				'total_count'    => 3,
				'sent_count'     => 1,
				'skipped_count'  => 2,
				'failed_count'   => 0,
				'error_log'      => array(),
			)
		);
		$this->set_query( array( 'job_id' => 'voting_opened_test' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Sent 1 of 3 emails. 2 members were skipped because the Voting opened email was switched off.', $html );
	}

	public function test_render_completed_job_notice_lists_failures(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		update_option(
			'photo_comp_email_job_upload_failed_test',
			array(
				'type'           => 'upload_reminder',
				'competition_id' => $comp_id,
				'processed_ids'  => array( 1, 2 ),
				'status'         => 'completed',
				'total_count'    => 2,
				'sent_count'     => 1,
				'skipped_count'  => 0,
				'failed_count'   => 1,
				'error_log'      => array( 'Failed to send email to Bob (bob@example.com): wp_mail() failed' ),
			)
		);
		$this->set_query( array( 'job_id' => 'upload_failed_test' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '1 emails failed to send.', $html );
		$this->assertStringContainsString( '<li>Failed to send email to Bob (bob@example.com): wp_mail() failed</li>', $html );
	}

	public function test_render_running_job_notice_is_driven_by_ajax(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		update_option(
			'photo_comp_email_job_upload_running_test',
			array(
				'type'           => 'upload_reminder',
				'competition_id' => $comp_id,
				'processed_ids'  => array( 1 ),
				'status'         => 'processing',
				'total_count'    => 2,
				'sent_count'     => 1,
				'skipped_count'  => 0,
				'failed_count'   => 0,
				'error_log'      => array(),
			)
		);
		$this->set_query( array( 'job_id' => 'upload_running_test' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'class="notice notice-info photo-comp-email-job" data-job-id="upload_running_test"', $html );
		$this->assertStringContainsString( 'data-action="photo_comp_send_email_batch"', $html );
		$this->assertStringNotContainsString( 'http-equiv="refresh"', $html );
		$this->assertTrue( wp_script_is( 'photo-comp-email-job', 'enqueued' ) );
	}

	/**
	 * The archived view counts and lists archived competitions, which can be
	 * restored but not archived again or opened for uploads.
	 */
	public function test_the_archived_view_offers_restore_instead_of_archive(): void {
		$comp_id = $this->seed_competition(
			'Retired Salon',
			'retired-salon',
			array(
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2020-06-01 00:00:00',
			),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-02 00:00:00',
				'deleted_at' => '2026-03-01 00:00:00',
			)
		);

		$this->set_query( array( 'view' => 'archived' ) );
		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//ul[@class="subsubsub"]//a[@class="current"][contains(@href, "view=archived")]/span[.="(1)"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(@href, "action=restore&competition=' . $comp_id . '&")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//a[contains(@href, "action=archive&") or contains(@href, "action=toggle_uploads&")]' ) );
	}

	public function test_render_list_archived_view_offers_only_actions_that_apply_to_an_archived_competition(): void {
		// The edit screen and the results-link action can't find an archived competition, and an archived competition never opens for upload emails.
		$comp_id = $this->seed_competition( 'Retired Salon', 'retired-salon', array(), array( 'deleted_at' => '2026-03-01 00:00:00' ) );
		$this->set_query( array( 'view' => 'archived' ) );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Retired Salon', $html );
		$this->assertDoesNotMatchRegularExpression( '/action=(edit|generate_results_link)&(#038;|amp;)?competition=' . $comp_id . '\b/', $html );
		$this->assertStringNotContainsString( 'Send Upload Emails', $html );
		$this->assertStringNotContainsString( 'View Results', $html );
	}

	/**
	 * @dataProvider provide_views
	 */
	public function test_paging_through_the_list_shows_every_competition_once( string $view ): void {
		$this->seed_monthly_competitions( 24, $view );

		$this->set_query( array( 'view' => $view ) );
		$titles = array();
		do {
			$html = $this->render_normalized();
			preg_match_all( '/Month \d\d/', $html, $matches );
			$titles = array_merge( $titles, $matches[0] );
		} while ( $this->follow_link( $html, 'Next' ) );

		$expected = array_map( static fn( int $month ): string => sprintf( 'Month %02d', $month ), range( 24, 1 ) );
		$this->assertSame( $expected, $titles );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_views(): array {
		return array(
			'active'   => array( 'active' ),
			'archived' => array( 'archived' ),
		);
	}

	public function test_a_page_past_the_end_shows_the_last_page(): void {
		// As when the only competition on the last page has just been deleted in another tab.
		$this->seed_monthly_competitions( 11, 'active' );

		$this->set_query( array( 'paged' => '9' ) );

		$this->assertStringContainsString( 'Month 01', $this->render_normalized() );
	}

	/**
	 * Seed competitions titled Month 01 (the oldest) and up, each created and run in its own month.
	 *
	 * @param int    $count How many.
	 * @param string $view  The view they belong in: active or archived.
	 */
	private function seed_monthly_competitions( int $count, string $view ): void {
		for ( $month = 1; $month <= $count; $month++ ) {
			$opens  = gmdate( 'Y-m-d H:i:s', gmmktime( 0, 0, 0, $month, 1, 2024 ) );
			$closes = gmdate( 'Y-m-d H:i:s', gmmktime( 0, 0, 0, $month, 5, 2024 ) );
			$force  = array( 'created_at' => $opens );
			if ( 'archived' === $view ) {
				$force['deleted_at'] = '2026-03-01 00:00:00';
			}
			$this->seed_competition( sprintf( 'Month %02d', $month ), sprintf( 'month-%02d', $month ), array( 'open_date' => $opens, 'close_date' => $closes ), $force );
		}
	}

	/**
	 * Set the query to that of a paging link on the page.
	 *
	 * @param string $html Page HTML.
	 * @param string $text Text of the link.
	 * @return bool False when the page has no such link.
	 */
	private function follow_link( string $html, string $text ): bool {
		if ( ! preg_match( '/<a class="button" href="([^"]*)">[^<]*\b' . $text . '\b[^<]*<\/a>/', $html, $matches ) ) {
			return false;
		}

		wp_parse_str( (string) wp_parse_url( html_entity_decode( $matches[1] ), PHP_URL_QUERY ), $query );
		$_GET = array(); // A followed link keeps nothing from the address before it.
		$this->set_query( $query );

		return true;
	}

	public function test_a_save_error_shows_above_the_list(): void {
		add_settings_error(
			'photo_competition_manager',
			'missing_categories',
			'At least one category is required.',
			'error'
		);

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), '//div[@id="setting-error-missing_categories"][following::form]' ) );
	}

	public function test_editing_an_unknown_competition_shows_no_tabs_or_form(): void {
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => '999999',
			)
		);

		$html = $this->render_normalized();

		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//*[contains(@class, "nav-tab-wrapper")]' ) );
	}

	public function test_the_general_tab_is_the_default_and_fills_the_form_with_the_competitions_details(): void {
		$comp_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'open_date'  => '2026-04-01 00:00:00',
				'close_date' => '2026-04-30 00:00:00',
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
			)
		);

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//*[contains(@class, "nav-tab-wrapper")]/a[contains(@class, "nav-tab-active")][contains(@href, "tab=general")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//*[contains(@class, "nav-tab-wrapper")]/a[contains(@class, "nav-tab-active")]' ) );
		$this->assertSame( 3, $this->count_matching( $html, '//*[contains(@class, "nav-tab-wrapper")]/a[contains(@href, "competition=' . $comp_id . '&tab=")]' ) );
		$form = '//form[.//input[@name="photo_competition_action"][@value="update_competition"]]';
		$this->assertSame( 1, $this->count_matching( $html, $form . '[.//input[@name="photo_competition_nonce"]][.//input[@name="competition_id"][@value="' . $comp_id . '"]]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="competition_title"][@value="Spring Show"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="competition_slug"][@value="spring-show"]' ) );
		// The stored times are cut to the date the date inputs take.
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="competition_open_date"][@type="date"][@value="2026-04-01"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="competition_close_date"][@type="date"][@value="2026-04-30"]' ) );
	}

	/**
	 * Replace the site's types with Individual and Team.
	 *
	 * @return array<string, int> Type IDs by name.
	 */
	private function use_two_types(): array {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'photocomp_competition_types' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET type_id = NULL', $wpdb->prefix . 'photocomp_members' ) );

		$types      = new Competition_Types_Repository();
		$categories = array(
			'categories' => array(
				array(
					'label' => 'Open',
					'slug'  => 'open',
					'quota' => 2,
				),
			),
		);

		return array(
			'Individual' => (int) $types->create( 'Individual', $categories ),
			'Team'       => (int) $types->create( 'Team', $categories ),
		);
	}

	/**
	 * The competition type <select> in a rendered screen.
	 *
	 * @param string $html Rendered screen.
	 * @return array{tag: string, options: string} Opening tag and the options inside it.
	 */
	private function type_select( string $html ): array {
		$this->assertSame( 1, preg_match( '#(<select[^>]*name="competition_type"[^>]*>)(.*?)</select>#s', $html, $match ), 'No type select' );

		return array(
			'tag'     => $match[1],
			'options' => $match[2],
		);
	}

	public function test_render_create_form_with_two_types_has_a_required_type_select(): void {
		$this->use_two_types();

		$select = $this->type_select( $this->render_normalized() );

		$this->assertMatchesRegularExpression( '/\srequired[\s>]/', $select['tag'] );
		$this->assertMatchesRegularExpression( '#<option value="">[^<]+</option>#', $select['options'], 'No empty choice to force a pick' );
		$this->assertStringContainsString( '>Individual</option>', $select['options'] );
		$this->assertStringContainsString( '>Team</option>', $select['options'] );
	}

	public function test_render_edit_general_tab_with_two_types_offers_the_type(): void {
		$ids     = $this->use_two_types();
		$comp_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'type_id'    => $ids['Team'],
				'open_date'  => '2026-04-01 00:00:00',
				'close_date' => '2026-04-30 00:00:00',
			),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-01 00:00:00',
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
			)
		);

		$select = $this->type_select( $this->render_normalized( array( $comp_id ) ) );

		$this->assertMatchesRegularExpression( '/\srequired[\s>]/', $select['tag'] );
		$this->assertStringContainsString( '>Individual</option>', $select['options'] );
		$this->assertMatchesRegularExpression( '#<option [^>]*selected[^>]*>Team</option>#', $select['options'] );
	}

	public function test_render_edit_general_tab_shows_the_type_read_only_once_there_are_entries(): void {
		$ids     = $this->use_two_types();
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show', array( 'type_id' => $ids['Team'] ) );
		Entry_Fixtures::insert_entry( $comp_id, 'open', 1, array() );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( '<strong>Team</strong>', $html );
		$this->assertStringContainsString( 'A competition&#039;s type can&#039;t change once it has entries.', $html );
		$this->assertStringNotContainsString( 'name="competition_type"', $html );
	}

	public function test_render_edit_general_tab_with_one_type_has_no_type_field(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
			)
		);

		$this->assertStringNotContainsString( 'competition_type', $this->render_normalized( array( $comp_id ) ) );
	}

	/**
	 * With nothing saved the settings tab shows the defaults, and a results
	 * link hash with no results page to put it on gives no share link.
	 */
	public function test_the_settings_tab_falls_back_to_the_defaults(): void {
		$comp_id = $this->seed_competition(
			'Autumn Exhibition',
			'autumn-exhibition',
			array( 'share_hash' => 'abc123sharehash' ),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-01 00:00:00',
			)
		);

		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$defaults   = Competition_Settings::defaults();
		$categories = $defaults['categories'];
		foreach ( $categories as $index => $category ) {
			$this->assertSame( 1, $this->count_matching( $html, '//input[@name="categories[' . $index . '][slug]"][@value="' . $category['slug'] . '"]' ), $category['slug'] );
		}
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="categories[' . count( $categories ) . '][slug]"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="max_file_size_mb"][@value="' . $defaults['upload']['max_file_size_mb'] . '"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//option[@value="' . $defaults['voting']['auth_mode'] . '"][@selected]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="voting_password"][@value=""]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="progress_meter_type"][@value="' . $defaults['slideshow']['progress_meter_type'] . '"][@checked]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//code[.="abc123sharehash"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//a[contains(@href, "share=")]' ) );
	}

	public function test_render_edit_settings_tab_share_link_uses_the_clubs_results_page(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'results_page' => 'https://example.com/club-results/' ) ) ) );
		$comp_id = $this->seed_competition( 'Club Results', 'club-results', array( 'share_hash' => 'clubhash' ) );

		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		$this->assertStringContainsString( 'href="https://example.com/club-results/?share=clubhash"', $this->render_normalized( array( $comp_id ) ) );
	}

	public function test_render_edit_settings_tab_configured(): void {
		// tab=settings with a fully configured, non-default settings array:
		// 3 categories and 2 grades (both counts different from the 2/3
		// defaults, to prove the category-field/grade-field loops emit the
		// right number of rows), token auth mode, a plaintext (non-legacy)
		// voting password, click-to-zoom enabled, voting_ui_type explicitly
		// "dropdown", the "radial" progress-meter active card, and a
		// share_hash with the club's results_page URL configured (the full
		// share-link branch).
		$settings = array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 2,
				),
				array(
					'slug'  => 'mono',
					'label' => 'Monochrome',
					'quota' => 1,
				),
				array(
					'slug'  => 'nature',
					'label' => 'Nature',
					'quota' => 3,
				),
			),
			'grades'     => array(
				array(
					'slug'  => 'novice',
					'label' => 'Novice',
				),
				array(
					'slug'  => 'expert',
					'label' => 'Expert',
				),
			),
			'upload'     => array(
				'max_file_size_mb' => 8,
				'max_width'        => 2000,
				'max_height'       => 1500,
			),
			'voting'     => array(
				'score_matrix'        => array( 10, 8, 6, 4, 2 ),
				'auth_mode'           => 'token',
				'password'            => 'secret123',
				'click_image_to_zoom' => true,
				'ui_type'             => 'dropdown',
			),
			'slideshow'  => array(
				'progress_meter_type' => 'radial',
			),
			'urls'       => array(
				'upload_page' => 'https://example.com/upload',
				'voting_page' => 'https://example.com/vote',
			),
		);
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'results_page' => 'https://example.com/results' ) ) ) );

		$comp_id = $this->seed_competition(
			'Summer Salon',
			'summer-salon',
			array(
				'settings'   => $settings,
				'share_hash' => 'def456sharehash',
			),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-01 00:00:00',
			)
		);

		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		$this->assert_matches_snapshot( 'edit-settings-tab-configured', array( $comp_id ) );
	}

	public function test_a_judged_competition_lists_its_judges_with_their_links(): void {
		// A competition judges score shows the judges panel under the form: a
		// checkbox per judge, and a link, last-sent time and Send link action
		// for each assigned judge. Cat is not assigned.
		$comp_id = $this->seed_competition(
			'Judged Show',
			'judged-show',
			array(
				'settings'   => array(
					'voting' => array( 'auth_mode' => 'judges' ),
					'urls'   => array( 'voting_page' => 'https://example.com/vote/' ),
				),
				'share_hash' => 'judgedsharehash',
			),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-01 00:00:00',
			)
		);

		$judges = new Judges_Repository();
		$links  = new Competition_Judges_Repository();
		$links->assign( $comp_id, $judges->create( 'Ann', 'ann@example.com' ) );
		$links->assign( $comp_id, $judges->create( 'Bob', 'bob@example.com' ) );
		$judges->create( 'Cat', 'cat@example.com' );

		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		$html   = $this->render_normalized( array( $comp_id ) );
		$panel  = '//div[@id="photo-comp-judges"]';
		$picker = $panel . '//label[input[@name="judge_ids[]"]]';

		$this->assertSame( 1, $this->count_matching( $html, $picker . '[contains(., "Ann")]/input[@checked]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $picker . '[contains(., "Bob")]/input[@checked]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $picker . '[contains(., "Cat")]/input[not(@checked)]' ) );
		foreach ( array( 'Ann', 'Bob' ) as $judge ) {
			$row = $panel . '//tbody/tr[td[1]="' . $judge . '"]';
			$this->assertSame( 1, $this->count_matching( $html, $row . '//input[starts-with(@value, "https://example.com/vote/?judge=")]' ), $judge );
			$this->assertSame( 1, $this->count_matching( $html, $row . '//input[@name="photo_competition_action"][@value="send_judge_link"]' ), $judge );
		}
		$this->assertSame( 2, $this->count_matching( $html, $panel . '//tbody/tr' ) );
	}

	public function test_render_judges_panel_links_to_the_judges_screen_when_there_are_none(): void {
		$comp_id = $this->seed_competition( 'Judged Show', 'judged-show', array( 'settings' => array( 'voting' => array( 'auth_mode' => 'judges' ) ) ) );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'page=photo-competition-manager-judges', $html );
		$this->assertStringNotContainsString( 'Send link to all judges', $html );
	}

	public function test_render_no_judges_panel_when_members_score(): void {
		$comp_id = $this->seed_competition( 'Members Show', 'members-show' );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<h3>Judges</h3>', $html );
	}

	public function test_an_open_to_all_competition_has_no_entrant_list(): void {
		// One type: the entry setting offers "Open to all members", chosen,
		// and there is no entrant list.
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="entry_mode"][@value="all"][@checked]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="add_entrants" or @value="add_new_entrant"]' ) );
	}

	public function test_render_entrants_tab_of_a_closed_competition_says_it_has_closed(): void {
		$comp_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'open_date'  => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
				'close_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			)
		);
		// Closed without voting ever starting, which locks entry too.
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'This competition has closed, so who enters it can&#039;t change.', $html );
		$this->assertStringNotContainsString( 'Voting has started', $html );
		$this->assertStringNotContainsString( 'name="entry_mode"', $html );
	}

	public function test_selected_entrants_can_be_sent_links_and_removed_until_they_have_entries(): void {
		// Selected entrants while uploads are open: Ann has an entry, so she
		// can't be removed; Bob can. Both can be sent their upload link. The
		// picker lists the other active members, and the new member form
		// follows.
		$comp_id  = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'entry_mode' => 'selected',
				'settings'   => array( 'urls' => array( 'upload_page' => 'https://example.com/upload/' ) ),
			)
		);
		$members  = new Members_Repository();
		$entrants = new Entrants_Repository();
		$ann      = $members->create(
			array(
				'name'  => 'Ann',
				'email' => 'ann@example.com',
				'grade' => 'beginner',
			)
		);
		$bob      = $members->create(
			array(
				'name'  => 'Bob',
				'email' => 'bob@example.com',
				'grade' => 'beginner',
			)
		);
		$members->create(
			array(
				'name'  => 'Cat',
				'email' => 'cat@example.com',
				'grade' => 'advanced',
			)
		);
		$members->create(
			array(
				'name'   => 'Dan',
				'email'  => 'dan@example.com',
				'grade'  => 'advanced',
				'active' => false,
			)
		);
		$entrants->add( $comp_id, $ann );
		$entrants->add( $comp_id, $bob );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', $ann, array() );

		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html   = $this->render_normalized( array( $comp_id ) );
		$row    = '//tbody/tr[td[1]="%s"]//input[@name="photo_competition_action"][@value="%s"]';
		$picker = '//select[@id="entrant_member_ids"]/option';

		$this->assertSame( 1, $this->count_matching( $html, sprintf( $row, 'Ann', 'send_entrant_upload_link' ) ) );
		$this->assertSame( 0, $this->count_matching( $html, sprintf( $row, 'Ann', 'remove_entrant' ) ) );
		$this->assertSame( 1, $this->count_matching( $html, sprintf( $row, 'Bob', 'send_entrant_upload_link' ) ) );
		$this->assertSame( 1, $this->count_matching( $html, sprintf( $row, 'Bob', 'remove_entrant' ) ) );
		$this->assertSame( 1, $this->count_matching( $html, $picker . '[contains(., "Cat")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, $picker . '[contains(., "Ann") or contains(., "Bob") or contains(., "Dan")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="add_new_entrant"]' ) );
	}

	/**
	 * With an entry fee, each entrant shows whether they've paid, with a
	 * button to change it, even after voting has started (#315).
	 */
	public function test_render_entrants_tab_with_a_fee_shows_who_has_paid(): void {
		$comp_id  = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'entry_mode'           => 'selected',
				'entry_fee'            => '€20',
				'payment_instructions' => 'Pay by PayPal.',
			)
		);
		$members  = new Members_Repository();
		$entrants = new Entrants_Repository();
		$ann      = $members->create(
			array(
				'name'  => 'Ann',
				'email' => 'ann@example.com',
				'grade' => 'beginner',
			)
		);
		$bob      = $members->create(
			array(
				'name'  => 'Bob',
				'email' => 'bob@example.com',
				'grade' => 'beginner',
			)
		);
		$entrants->add( $comp_id, $ann );
		$entrants->add( $comp_id, $bob );
		$entrants->set_paid( $comp_id, $ann, false );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', $ann, array() );
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( 'value="€20"', $html );
		$this->assertStringContainsString( 'Pay by PayPal.</textarea>', $html );
		$this->assertMatchesRegularExpression( '#<td>Ann</td>.*?Unpaid.*?Mark paid#s', $html );
		$this->assertMatchesRegularExpression( '#<td>Bob</td>.*?Paid.*?Mark unpaid#s', $html );
	}

	public function test_render_entrants_tab_doesnt_offer_changing_whether_unpaid_entrants_are_left_out_once_finalised(): void {
		$comp_id  = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array(
				'entry_mode' => 'selected',
				'entry_fee'  => '€20',
			)
		);
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( $comp_id );
		$workflow->finalise_entries( $comp_id );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringNotContainsString( 'value="set_leave_out_unpaid"', $html );
		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="leave_out_unpaid" value="1"[^>]* disabled#', $html );
	}

	public function test_render_entrants_tab_shows_leaving_unpaid_out_as_off_once_voting_started_without_finalising(): void {
		$comp_id = $this->seed_competition(
			'Spring Show',
			'spring-show',
			array( 'entry_mode' => 'selected' )
		);
		$entry   = new \PhotoCompetitionManager\Service\Competition_Entry();
		$this->assertTrue( $entry->set_leave_out_unpaid( $this->competitions->find( $comp_id ), true ) );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ), array() );
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );
		// The fee arrives mid-vote, so the stored setting never takes effect.
		$this->assertTrue( $entry->set_fee( $this->competitions->find( $comp_id ), '€20', '' ) );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( '<input type="checkbox" name="leave_out_unpaid" value="1" disabled=\'disabled\' />', $html );
	}

	/**
	 * Render one tab of a competition's edit screen.
	 *
	 * @param int    $comp_id Competition ID.
	 * @param string $tab     Tab slug.
	 * @return string
	 */
	private function render_tab( int $comp_id, string $tab ): string {
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => $tab,
			)
		);

		return $this->render_normalized( array( $comp_id ) );
	}

	public function test_settings_and_entrants_warn_that_changes_can_disrupt_a_competition_with_entries(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', 42, array() );

		foreach ( array( 'settings', 'entrants' ) as $tab ) {
			$this->assertMatchesRegularExpression( '#<div class="notice notice-warning[^"]*"><p><strong>This competition has entries#', $this->render_tab( $comp_id, $tab ), $tab );
		}
		$this->assertStringNotContainsString( 'This competition has entries', $this->render_tab( $comp_id, 'general' ) );
	}

	public function test_once_voting_starts_the_finalised_warning_offers_no_undo(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', 42, array() );
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( $comp_id );
		$workflow->finalise_entries( $comp_id );
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );

		foreach ( array( 'settings', 'entrants' ) as $tab ) {
			$html = $this->render_tab( $comp_id, $tab );
			$this->assertStringContainsString( 'entries are finalised and voting has started', $html, $tab );
			$this->assertStringNotContainsString( 'Undo finalising', $html, $tab );
		}
	}

	public function test_settings_and_entrants_dont_warn_while_a_competition_has_no_entries(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );

		foreach ( array( 'settings', 'entrants' ) as $tab ) {
			$html = $this->render_tab( $comp_id, $tab );
			$this->assertStringNotContainsString( 'This competition has entries', $html, $tab );
			$this->assertStringNotContainsString( 'entries are finalised', $html, $tab );
		}
	}

	public function test_settings_and_entrants_warn_more_strongly_once_entries_are_finalised(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', 42, array() );
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( $comp_id );
		$workflow->finalise_entries( $comp_id );

		foreach ( array( 'settings', 'entrants' ) as $tab ) {
			$html = $this->render_tab( $comp_id, $tab );
			$this->assertStringContainsString( 'entries are finalised', $html, $tab );
			$this->assertMatchesRegularExpression( '#<a href="[^"]*page=photo-competition-manager-finalise[^"]*">Undo finalising</a>#', $html, $tab );
			$this->assertStringNotContainsString( 'This competition has entries', $html, $tab );
		}
	}

	public function test_render_entrants_tab_says_which_entrants_registered_themselves(): void {
		$comp_id  = $this->seed_competition( 'Spring Show', 'spring-show', array( 'entry_mode' => 'selected' ) );
		$members  = new Members_Repository();
		$entrants = new Entrants_Repository();
		$entrants->add(
			$comp_id,
			$members->create(
				array(
					'name'  => 'Ann',
					'email' => 'ann@example.com',
					'grade' => 'beginner',
				)
			),
			Entrants_Repository::SOURCE_REGISTRATION
		);
		$entrants->add(
			$comp_id,
			$members->create(
				array(
					'name'  => 'Bob',
					'email' => 'bob@example.com',
					'grade' => 'beginner',
				)
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertMatchesRegularExpression( '#<td>Ann</td><td>ann@example.com</td><td>Registered</td>#', $html );
		$this->assertMatchesRegularExpression( '#<td>Bob</td><td>bob@example.com</td><td>Added by admin</td>#', $html );
	}

	public function test_render_entrants_tab_without_a_fee_shows_no_paid_status(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show', array( 'entry_mode' => 'selected' ) );
		( new Entrants_Repository() )->add(
			$comp_id,
			( new Members_Repository() )->create(
				array(
					'name'  => 'Ann',
					'email' => 'ann@example.com',
					'grade' => 'beginner',
				)
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringNotContainsString( 'Unpaid', $html );
		$this->assertStringNotContainsString( 'set_entrant_paid', $html );
	}

	/**
	 * Only members tagged with the competition's type can be entered, so only
	 * they are offered (#246).
	 */
	public function test_render_entrants_tab_with_two_types_offers_only_the_types_members(): void {
		$ids     = $this->use_two_types();
		$comp_id = $this->seed_competition(
			'Team Show',
			'team-show',
			array(
				'type_id'    => $ids['Team'],
				'entry_mode' => 'selected',
			)
		);
		$members = new Members_Repository();
		$members->create(
			array(
				'name'    => 'Ann',
				'email'   => 'ann@example.com',
				'grade'   => 'beginner',
				'type_id' => $ids['Individual'],
			)
		);
		$members->create(
			array(
				'name'    => 'Zoe',
				'email'   => 'zoe@example.com',
				'grade'   => 'beginner',
				'type_id' => $ids['Team'],
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( 'Open to everyone in Team', $html );
		$this->assertStringContainsString( '<option value="MEMBER">Zoe (zoe@example.com)</option>', $html );
		$this->assertStringNotContainsString( 'ann@example.com', $html );
		$this->assertStringNotContainsString( 'Other members', $html );
	}

	/**
	 * An interclub competition's entrants are clubs, so only the type's members
	 * are offered and the panel talks about clubs (#246).
	 */
	public function test_render_interclub_entrants_tab_offers_only_the_types_clubs(): void {
		$ids     = $this->use_two_types();
		$comp_id = $this->seed_competition(
			'Interclub',
			'interclub',
			array(
				'type_id'    => $ids['Team'],
				'entry_mode' => 'selected',
				'settings'   => array(
					'categories' => array(
						array(
							'label' => 'Open',
							'slug'  => 'open',
							'quota' => 2,
						),
					),
					'interclub'  => array( 'enabled' => true ),
				),
			)
		);
		$members = new Members_Repository();
		$members->create(
			array(
				'name'    => 'Ann',
				'email'   => 'ann@example.com',
				'grade'   => 'beginner',
				'type_id' => $ids['Individual'],
			)
		);
		$members->create(
			array(
				'name'    => 'Riverside Camera Club',
				'email'   => 'riverside@example.com',
				'grade'   => 'beginner',
				'type_id' => $ids['Team'],
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( 'Riverside Camera Club (riverside@example.com)', $html );
		$this->assertStringNotContainsString( 'ann@example.com', $html );
		$this->assertStringNotContainsString( 'Other members', $html );
		$this->assertStringContainsString( '<h4>Add clubs</h4>', $html );
		$this->assertStringContainsString( '<h4>Add a new club and enter it</h4>', $html );
		$this->assertStringContainsString( 'The new club will be added to the Team type.', $html );
	}

	/**
	 * The new-member form names grades the way the competition's type does,
	 * with the club's name beside it, as other admin screens do (#246).
	 */
	public function test_render_entrants_tab_new_member_grades_use_the_types_names(): void {
		$ids   = $this->use_two_types();
		$types = new Competition_Types_Repository();
		$team  = $types->find( $ids['Team'] );
		$types->update( $ids['Team'], 'Team', $team->settings, array( 'advanced' => 'Cup' ), array() );
		$comp_id = $this->seed_competition(
			'Team Show',
			'team-show',
			array(
				'type_id'    => $ids['Team'],
				'entry_mode' => 'selected',
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( '<option value="advanced">Cup (Advanced)</option>', $html );
		$this->assertStringContainsString( '<option value="beginner">Beginner</option>', $html );
	}

	/**
	 * Nobody can be entered in a grade the type leaves out, so neither the
	 * picker nor the new-member form offers it (#247).
	 */
	public function test_render_entrants_tab_leaves_out_unused_grades(): void {
		$ids   = $this->use_two_types();
		$types = new Competition_Types_Repository();
		$team  = $types->find( $ids['Team'] );
		$types->update( $ids['Team'], 'Team', $team->settings, array(), array( 'beginner' ) );
		$comp_id = $this->seed_competition(
			'Team Show',
			'team-show',
			array(
				'type_id'    => $ids['Team'],
				'entry_mode' => 'selected',
			)
		);
		$members = new Members_Repository();
		$members->create(
			array(
				'name'    => 'Bea',
				'email'   => 'bea@example.com',
				'grade'   => 'beginner',
				'type_id' => $ids['Team'],
			)
		);
		$members->create(
			array(
				'name'    => 'Ada',
				'email'   => 'ada@example.com',
				'grade'   => 'advanced',
				'type_id' => $ids['Team'],
			)
		);
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringNotContainsString( 'bea@example.com', $html );
		$this->assertStringContainsString( 'Ada (ada@example.com)', $html );
		$this->assertStringNotContainsString( '<option value="beginner">', $html );
		$this->assertStringContainsString( '<option value="advanced">Advanced</option>', $html );
	}

	public function test_render_entrants_tab_once_voting_has_started_changes_nothing(): void {
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show', array( 'entry_mode' => 'selected' ) );
		$ann     = ( new Members_Repository() )->create(
			array(
				'name'  => 'Ann',
				'email' => 'ann@example.com',
				'grade' => 'beginner',
			)
		);
		( new Entrants_Repository() )->add( $comp_id, $ann );
		Entry_Fixtures::insert_entry( $comp_id, 'colour', $ann, array() );
		Workflow_Fixtures::set_stage( $comp_id, 'colour', Competition_Workflow::STAGE_VOTING );
		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'entrants',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );

		$this->assertStringContainsString( 'Ann', $html );
		foreach ( array( 'set_entry_mode', 'add_entrants', 'add_new_entrant', 'remove_entrant' ) as $action ) {
			$this->assertStringNotContainsString( 'value="' . $action . '"', $html );
		}
		// The fee can still change, since payment is often checked afterwards (#315).
		$this->assertStringContainsString( 'value="set_entry_fee"', $html );
	}

	public function test_render_edit_settings_tab_legacy_password(): void {
		// tab=settings with a legacy phpass-style hashed password (matches
		// /^\$P\$|\$wp\$/): the password field renders blank with the
		// "Remove password protection" checkbox and legacy-specific
		// description, instead of the plaintext value. No share_hash is
		// configured (create()'s default when the override is omitted),
		// exercising the "no share_hash at all" branch that skips the whole
		// share section.
		$comp_id = $this->seed_competition(
			'Winter Salon',
			'winter-salon',
			array(
				'settings' => array(
					'voting' => array(
						'password' => '$P$B1234567890abcdefghijklmnopqrstuv0',
					),
				),
			),
			array(
				'created_at' => '2026-01-01 00:00:00',
				'updated_at' => '2026-01-01 00:00:00',
			)
		);

		$this->set_query(
			array(
				'action'      => 'edit',
				'competition' => (string) $comp_id,
				'tab'         => 'settings',
			)
		);

		$html = $this->render_normalized( array( $comp_id ) );
		$this->assertStringNotContainsString( '$P$', $html );
		$this->assertStringContainsString( 'name="voting_password_clear"', $html );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="voting_password"][@value=""]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//code' ) );
	}
}
