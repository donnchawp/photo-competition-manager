<?php
/**
 * Golden-master snapshot tests for Members_Controller::render().
 *
 * Pins the exact rendered HTML ahead of the template-partial extraction (#40).
 * Nonces, upload-link tokens, wall-clock created_at values, and non-rollback
 * auto-increment IDs are normalized so snapshots do not churn per run.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Members_Controller;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Dependencies;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Admin\Admin_Screen;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Members_Controller
 */
class Members_Controller_Render_Test extends Admin_Controller_Test_Case {

	use \PhotoCompetitionManager\Tests\Matches_Snapshot;
	use \PhotoCompetitionManager\Tests\Sent_Mail;

	/** @var Competitions_Repository */
	private $competitions;

	/** @var Members_Repository */
	private $members;

	/** @var Members_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();
		$this->competitions = new Competitions_Repository();
		$this->members       = new Members_Repository();
		$this->controller    = new Members_Controller( $this->competitions, $this->members );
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
	 */
	private function render_normalized( array $competition_ids = array(), array $member_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		// Normalize per-run nonces embedded via wp_nonce_url() query args.
		$html = preg_replace( '/_wpnonce=[a-f0-9]{10}/', '_wpnonce=NONCE', $html );

		// Normalize per-run nonce hidden-field values from wp_nonce_field(), for
		// every distinct nonce field name this controller emits.
		$html = preg_replace(
			'/(id="(?:_wpnonce|photo_competition_member_nonce|photo_competition_import_nonce)" name="(?:_wpnonce|photo_competition_member_nonce|photo_competition_import_nonce)" value=")[a-f0-9]{10}(")/',
			'$1NONCE$2',
			$html
		);

		// Normalize the referer hidden field wp_nonce_field() emits by default;
		// its value is the current REQUEST_URI, which is test-runner dependent.
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );

		// Normalize per-run upload tokens embedded in "Upload Link" hrefs:
		// generate_upload_url() mints a fresh 64-char hex token whenever no
		// unexpired token exists yet for the member/competition pair.
		$html = preg_replace( '/token=[a-f0-9]{64}/', 'token=TOKEN', $html );

		// Normalize the members table's "Joined" column: Members_Repository::create()
		// always stamps created_at with the current time (it ignores any
		// caller-supplied override), so the formatted date/time is wall-clock
		// dependent and would otherwise churn between the two required test runs.
		$html = preg_replace( '/<td>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}<\/td>/', '<td>CREATED_AT</td>', $html );

		// Normalize non-deterministic auto-increment competition IDs, scoped to
		// the "competition=" query-arg contexts (toggle-uploads link, per-member
		// send-upload-email link). A document-wide digit replacement is too
		// broad and would collide with unrelated numbers (grade slugs, random
		// numbers, etc.) elsewhere on the page.
		foreach ( $competition_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/competition=' . $id_pattern . '(?!\d)/', 'competition=ID', $html );
		}

		// Normalize non-deterministic auto-increment member IDs, scoped to the
		// row checkbox value, the "member=" query-arg contexts (edit link,
		// delete link, send-upload-email link), and the edit form's hidden
		// member_id field.
		foreach ( $member_ids as $id ) {
			$id_pattern = preg_quote( (string) $id, '/' );
			$html       = preg_replace( '/name="member_ids\[\]" value="' . $id_pattern . '"/', 'name="member_ids[]" value="ID"', $html );
			$html       = preg_replace( '/member=' . $id_pattern . '(?!\d)/', 'member=ID', $html );
			$html       = preg_replace( '/name="member_id" value="' . $id_pattern . '"/', 'name="member_id" value="ID"', $html );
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
	 */
	private function assert_matches_snapshot( string $scenario, array $competition_ids = array(), array $member_ids = array() ): void {
		$this->assert_snapshot( __DIR__ . '/../fixtures/members-render', $scenario, $this->render_normalized( $competition_ids, $member_ids ) );
	}

	/**
	 * Seed a competition and return its ID.
	 *
	 * @param string $title    Title.
	 * @param string $slug     Slug.
	 * @param array  $settings Raw settings array.
	 */
	private function seed_competition( string $title, string $slug, array $settings = array() ): int {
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

		return (int) $id;
	}

	/**
	 * Seed a member and return its ID.
	 *
	 * @param string               $name  Member name.
	 * @param string               $email Member email.
	 * @param array<string, mixed> $overrides Field overrides (grade, active, committee).
	 */
	private function seed_member( string $name, string $email, array $overrides = array() ): int {
		return (int) $this->members->create(
			array_merge(
				array(
					'name'  => $name,
					'email' => $email,
					'grade' => 'beginner',
				),
				$overrides
			)
		);
	}

	/*
	 * -----------------------------------------------------------------
	 * Scenarios.
	 * -----------------------------------------------------------------
	 */

	public function test_with_no_members_it_offers_the_add_and_import_forms_but_no_table(): void {
		$html = $this->render_normalized();

		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="create_member"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@type="file"]' ) );
	}

	public function test_with_no_open_competition_no_upload_email_can_be_sent(): void {
		$this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'grade' => 'advanced', 'active' => 1 ) );
		$this->seed_member( 'Bob Baker', 'bob@example.com', array( 'grade' => 'beginner', 'active' => 0 ) );

		$html = $this->render_normalized();

		$this->assertSame( 2, $this->count_matching( $html, '//tbody/tr' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//a[contains(@href, "action=send_member_upload_email")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//a[contains(@href, "action=toggle_uploads")]' ) );
	}

	public function test_render_list_uploads_open(): void {
		// Active, open competition with uploads not closed: exercises the
		// "Uploads are open" / "Close Uploads" notice branch, plus the
		// per-row "Send Upload Email" + "Upload Link" branch for active
		// members with an email address, the disabled-span branch for an
		// inactive member, and the grade-label fallback for a grade slug
		// that doesn't match any configured grade option.
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );

		$ada   = $this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'grade' => 'advanced', 'active' => 1, 'committee' => 1 ) );
		$bob   = $this->seed_member( 'Bob Baker', 'bob@example.com', array( 'grade' => 'beginner', 'active' => 0 ) );
		$carol = Member_Fixtures::insert_with_grade( 'Carol Diaz', 'carol@example.com', 'unknown-grade' );

		$this->assert_matches_snapshot( 'list-uploads-open', array( $comp_id ), array( $ada, $bob, $carol ) );
	}

	public function test_upload_link_matches_the_one_the_reminder_job_sends(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/club-upload/' ) ) ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[competition_upload]',
			)
		);
		$comp_id = $this->seed_competition( 'Spring Show', 'spring-show' );
		$this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$this->catch_mail();

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();
		$jobs = ( new Dependencies() )->email_job_manager;
		$jobs->process_batch( ( new Upload_Link_Service() )->queue_reminders( $comp_id, $jobs ) );

		$this->assertSame( 1, preg_match( '#<a href="(https://example.com/club-upload/\?[^"]+)" target="_blank"#', $html, $on_page ) );
		$this->assertCount( 1, $this->sent_mail );
		$this->assertSame( 1, preg_match( '#href="(https://example.com/club-upload/\?[^"]+)"#', $this->last_mail()['message'], $in_email ) );
		$this->assertSame( html_entity_decode( $on_page[1] ), html_entity_decode( $in_email[1] ) );
	}

	public function test_with_uploads_closed_it_offers_to_open_them(): void {
		$comp_id = $this->seed_competition( 'Winter Salon', 'winter-salon' );
		Workflow_Fixtures::close_uploads( $comp_id );
		$this->seed_member( 'Dave Evans', 'dave@example.com', array( 'grade' => 'intermediate', 'active' => 1 ) );

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "notice-warning")]/a[contains(@href, "action=toggle_uploads&competition=' . $comp_id . '&")][.="Open Uploads"]' ) );
	}

	public function test_render_greys_out_open_uploads_when_reopening_is_refused(): void {
		$comp_id = $this->seed_competition( 'Winter Salon', 'winter-salon' );
		Workflow_Fixtures::publish_results( $comp_id );
		$this->seed_member( 'Dave Evans', 'dave@example.com' );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<button type="button" class="button" disabled title="Hide results before reopening uploads.">Open Uploads</button>', $html );
		$this->assertStringNotContainsString( 'action=toggle_uploads', $html );
	}

	public function test_render_greys_out_open_uploads_once_a_category_has_started_voting(): void {
		$comp_id = $this->seed_competition(
			'Winter Salon',
			'winter-salon',
			array(
				'categories' => array(
					array(
						'slug'  => 'colour',
						'label' => 'Colour',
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
		$this->seed_member( 'Dave Evans', 'dave@example.com' );

		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<button type="button" class="button" disabled title="Voting has started in Colour. Reset that category before reopening uploads.">Open Uploads</button>', $html );
		$this->assertStringNotContainsString( 'action=toggle_uploads', $html );
	}

	public function test_a_search_that_matches_no_one_shows_no_table_and_can_be_cleared(): void {
		$this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'grade' => 'advanced', 'active' => 1 ) );

		$this->set_query(
			array(
				'page' => 'photo-competition-manager-members',
				's'    => 'nonexistent-search-term',
			)
		);
		$html = $this->render_normalized();

		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="s"][@value="nonexistent-search-term"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//form[contains(@class, "photo-comp-filters")]//a[@href="' . admin_url( 'admin.php?page=photo-competition-manager-members' ) . '"]' ) );
	}

	public function test_filtering_by_status_lists_only_those_members_and_says_how_many_of_all(): void {
		$this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'grade' => 'advanced', 'active' => 1 ) );
		$this->seed_member( 'Bob Baker', 'bob@example.com', array( 'grade' => 'beginner', 'active' => 0 ) );

		$this->set_query(
			array(
				'page'   => 'photo-competition-manager-members',
				'status' => 'active',
			)
		);
		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="status"]/option[@selected][@value="active"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//tbody/tr' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//tbody/tr/td[.="Ada Lovelace"]' ) );
	}

	public function test_editing_a_member_fills_the_form_with_theirs_and_shows_no_list(): void {
		$this->seed_competition( 'Spring Show', 'spring-show' );
		$ada = $this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'grade' => 'advanced', 'active' => 1, 'committee' => 1 ) );
		$this->seed_member( 'Bob Byrne', 'bob@example.com' );
		$this->set_query(
			array(
				'page'          => 'photo-competition-manager-members',
				'member_action' => 'edit',
				'member'        => (string) $ada,
			)
		);

		$html = $this->render_normalized();

		$form = '//form[.//input[@name="photo_competition_action"][@value="update_member"]]';
		$this->assertSame( 1, $this->count_matching( $html, $form . '[.//input[@name="photo_competition_member_nonce"]][.//input[@name="member_id"][@value="' . $ada . '"]]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="member_name"][@value="Ada Lovelace"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="member_email"][@value="ada@example.com"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//select[@name="member_grade"]/option[@selected][@value="advanced"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="member_active"][@checked]' ) );
		$this->assertSame( 1, $this->count_matching( $html, $form . '//input[@name="member_committee"][@checked]' ) );
		// Only the edit form: no members list, and no add or import form.
		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="create_member"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//input[@type="file"]' ) );
		// The open competition's notice shows above the edit form too, and closing uploads comes back here.
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "notice-info")][.//strong[.="Spring Show:"]]//a[contains(@href, "action=toggle_uploads")][contains(@href, "ref_page=members")]' ) );
	}

	public function test_the_edit_form_offers_the_past_competitions_choice_only_while_they_are_on(): void {
		$ada = $this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$this->set_query(
			array(
				'page'          => 'photo-competition-manager-members',
				'member_action' => 'edit',
				'member'        => (string) $ada,
			)
		);

		ob_start();
		$this->controller->render();
		$off = (string) ob_get_clean();
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		\PhotoCompetitionManager\Service\Competition_Archive::save_settings( false );
		ob_start();
		$this->controller->render();
		$on = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'name="member_images_public"', $off );
		$this->assertStringContainsString( 'name="member_images_public"', $on );
	}

	public function test_editing_an_unknown_member_shows_no_form(): void {
		$this->set_query(
			array(
				'page'          => 'photo-competition-manager-members',
				'member_action' => 'edit',
				'member'        => '999999999',
			)
		);
		$html = $this->render_normalized();

		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "notice-error")]' ) );
	}

	public function test_with_several_types_the_list_can_filter_and_change_members_by_type(): void {
		Type_Fixtures::clear();
		$individual = Type_Fixtures::create( 'Individual' );
		$team       = Type_Fixtures::create( 'Team' );
		$this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'grade' => 'advanced', 'type_id'  => $individual ) );
		$this->seed_member( 'Bob Baker', 'bob@example.com' );

		$html = $this->render_normalized();

		foreach ( array( 'type', 'bulk_type' ) as $select ) {
			$this->assertSame( 1, $this->count_matching( $html, '//select[@name="' . $select . '"]/option[@value="' . $individual . '"][.="Individual"]' ), $select );
			$this->assertSame( 1, $this->count_matching( $html, '//select[@name="' . $select . '"]/option[@value="' . $team . '"][.="Team"]' ), $select );
		}
		$this->assertSame( 1, $this->count_matching( $html, '//option[@value="bulk_set_type"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//tbody/tr[td[.="Ada Lovelace"]]/td[.="Individual"]' ) );
	}

	/**
	 * A member's grade is club-wide, so the add and edit forms explain how each
	 * type that differs names and uses the club's grades (#247).
	 */
	public function test_member_forms_explain_how_types_map_the_grades(): void {
		Type_Fixtures::clear();
		Type_Fixtures::create( 'Individual' );
		Type_Fixtures::create( 'Club', array( 'advanced' => 'Cup' ), array( 'beginner', 'intermediate' ) );
		$ada  = $this->seed_member( 'Ada Lovelace', 'ada@example.com' );
		$note = 'Club shows Advanced as Cup, and doesn&#039;t use Beginner or Intermediate.';

		$this->set_query( array( 'page' => 'photo-competition-manager-members' ) );
		$list = $this->render_normalized();

		$this->set_query(
			array(
				'page'          => 'photo-competition-manager-members',
				'member_action' => 'edit',
				'member'        => (string) $ada,
			)
		);
		$edit = $this->render_normalized();

		$this->assertStringContainsString( $note, $list );
		$this->assertStringContainsString( $note, $edit );
		$this->assertStringNotContainsString( 'Individual shows', $edit );
	}

	public function test_with_several_types_the_edit_form_shows_the_members_type(): void {
		Type_Fixtures::clear();
		$individual = Type_Fixtures::create( 'Individual' );
		$team       = Type_Fixtures::create( 'Team' );
		$ada        = $this->seed_member( 'Ada Lovelace', 'ada@example.com', array( 'type_id'  => $individual ) );

		$this->set_query(
			array(
				'page'          => 'photo-competition-manager-members',
				'member_action' => 'edit',
				'member'        => (string) $ada,
			)
		);
		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="member_type"]/option[@selected][@value="' . $individual . '"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="member_type"]/option[@value="' . $team . '"]' ) );
	}

	public function test_members_who_stopped_announcements_are_marked_and_can_be_listed_on_their_own(): void {
		$ann = $this->seed_member( 'Ann Murphy', 'ann@example.com' );
		$this->seed_member( 'Bob Baker', 'bob@example.com' );
		( new Announcements() )->set( $this->members->find( $ann ), false );
		$marked = '//tbody/tr[contains(., "Unsubscribed from newsletter emails")]';

		$everyone = $this->render_normalized();
		$this->assertSame( 2, $this->count_matching( $everyone, '//tbody/tr' ) );
		$this->assertSame( 1, $this->count_matching( $everyone, $marked ) );

		$_GET['announcements'] = 'stopped';
		$stopped               = $this->render_normalized();
		$this->assertSame( 1, $this->count_matching( $stopped, '//tbody/tr' ) );
		$this->assertSame( 1, $this->count_matching( $stopped, $marked . '/td[.="Ann Murphy"]' ) );
	}

	public function test_the_edit_form_shows_whether_a_member_gets_announcements(): void {
		$ann  = $this->seed_member( 'Ann Murphy', 'ann@example.com' );
		$box  = '//input[@type="checkbox"][@name="member_announcements_on"]';
		$_GET = array( 'member_action' => 'edit', 'member' => $ann );

		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), $box . '[@checked]' ) );

		( new Announcements() )->set( $this->members->find( $ann ), false );
		$this->assertSame( 1, $this->count_matching( $this->render_normalized(), $box . '[not(@checked)]' ) );
	}

	public function test_the_edit_form_links_to_the_page_newsletters_are_sent_from(): void {
		global $submenu;

		$_GET = array( 'member_action' => 'edit', 'member' => $this->seed_member( 'Ann Murphy', 'ann@example.com' ) );
		$html = $this->render_normalized();
		( new Admin_Screen() )->register_menu();

		$newsletter = array_values( wp_list_filter( $submenu['photo-competition-manager'], array( 0 => 'Send newsletter' ) ) );
		$this->assertCount( 1, $newsletter );
		$this->assertSame( 1, $this->count_matching( $html, '//a[.="Send newsletter"][contains(@href, "page=' . $newsletter[0][2] . '")]' ) );
	}
}
