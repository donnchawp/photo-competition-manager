<?php
/**
 * Handle plugin activation.
 *
 * @package PhotoCompetitionManager\Install
 */

namespace PhotoCompetitionManager\Install;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Frontend\Archive_Shortcode;
use PhotoCompetitionManager\Frontend\Image_Permalink;
use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Member_Meta;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Recorded_Results_Repository;
use PhotoCompetitionManager\Repository\Upload_Token_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Service\Competition_Archive;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Public_Results;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Support\Competition_Settings;
use wpdb;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * Plugin Activator.
 *
 * @since 0.1.0
 */
class Activator {

	/**
	 * Current data version. Bump it and add a step to maybe_upgrade() to migrate existing data.
	 */
	const DB_VERSION = 22;

	/**
	 * Option holding the installed data version.
	 */
	const DB_VERSION_OPTION = 'photo_comp_db_version';

	/**
	 * Run installation routines.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::create_tables();
		self::add_capabilities();
		self::maybe_upgrade();
		self::flush_image_permalink_rule();
	}

	/**
	 * Register the image permalink's and the archive page's rewrite rules, then flush the rules.
	 *
	 * Registered first, because the flush can run before init registers it. The
	 * upgrade runs on plugins_loaded, before WordPress creates its rewrite
	 * object, so then the flush waits for the end of init.
	 *
	 * @return void
	 */
	public static function flush_image_permalink_rule(): void {
		if ( ! did_action( 'init' ) && ! doing_action( 'init' ) ) {
			add_action( 'init', array( self::class, 'flush_image_permalink_rule' ), 99 );
			return;
		}

		Image_Permalink::add_rewrite_rule();
		add_filter( 'rewrite_rules_array', array( Archive_Shortcode::class, 'add_rewrite_rules' ) );
		flush_rewrite_rules( false );
	}

	/**
	 * Migrate existing data when the installed data version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$installed = (int) get_option( self::DB_VERSION_OPTION, 0 );

		if ( $installed >= self::DB_VERSION ) {
			return;
		}

		// A kind of email has one name, so an email job's type is its kind's
		// key. First, because it needs no other step and every admin page
		// shows unfinished jobs by their kind. Renaming is safe to repeat.
		if ( $installed < 5 ) {
			self::name_email_jobs_by_kind();
		}

		// The originals ZIP is now built outside uploads. One a cancelled
		// download left there could be downloaded by anyone who guessed its
		// name. Deleting is safe to repeat.
		if ( $installed < 17 ) {
			Uninstaller::delete_old_export_zips();
		}

		// Leave the version alone on failure so the step runs again on the next request.
		if ( $installed < 1 && false === ( new Members_Repository() )->mark_inactive_emails() ) {
			return;
		}

		// Email jobs are sent from the admin page now, and the competition
		// closed email is gone, so these WP-Cron events have no handler and
		// its saved template is never used.
		if ( $installed < 2 ) {
			wp_unschedule_hook( 'photo_competition_daily_cron' );
			wp_unschedule_hook( 'photo_comp_send_email_batch' );
			wp_unschedule_hook( 'photo_comp_send_results_batch' );

			$templates = get_option( 'photo_comp_email_templates' );
			if ( is_array( $templates ) && isset( $templates['competition_closed'] ) ) {
				unset( $templates['competition_closed'] );
				update_option( 'photo_comp_email_templates', $templates );
			}
		}

		// The competition workflow moved out of the settings blob into its
		// own column, so saving settings can't wipe it.
		if ( $installed < 3 && ! self::move_workflow_out_of_settings() ) {
			return;
		}

		// A voter gets one vote per image. Unique keys enforce it, and votes
		// are the only record of a used voting token.
		if ( $installed < 4 && ( ! self::make_votes_unique() || ! self::drop_token_used_at() ) ) {
			return;
		}

		// A member has one voting token per category, and asking for a link
		// again renews it. Old tables never got the unique key that says so.
		if ( $installed < 6 && ! self::make_voting_tokens_unique() ) {
			return;
		}

		// An image has a photographer and an entry status, so a club can
		// upload substitutes and an admin can disqualify an image. Existing
		// images take the column defaults: entered, with no photographer.
		// Before step 7, because recording results reads images by status.
		if ( $installed < 11 && ! self::add_entry_status_schema() ) {
			return;
		}

		// Results are recorded when they're published, so deleting a member
		// later moves nobody. Record what past competitions have now, and
		// drop the score column nothing read.
		if ( $installed < 7 && ( ! self::record_past_results() || ! self::drop_image_score() ) ) {
			return;
		}

		// A member has one upload token per competition. Old tables never got
		// the unique key that says so.
		if ( $installed < 8 && ! self::make_upload_tokens_unique() ) {
			return;
		}

		// External judges are invited by competition and score images through
		// votes that carry the judge's ID.
		if ( $installed < 9 && ! self::add_judging_schema() ) {
			return;
		}

		// Competitions have a type, members are tagged with types, and a
		// competition can list its entrants. Every existing competition and
		// member gets the one type, so a club with a single type sees no change.
		if ( $installed < 10 && ( ! self::add_types_schema() || false === self::create_default_type() ) ) {
			return;
		}

		// Members choose whether their images show in the past competitions
		// archive, all of them and one by one. Everything starts shown.
		if ( $installed < 12 && ! self::add_archive_visibility_schema() ) {
			return;
		}

		// Who sees published results is one choice now, and past
		// competitions are its third option. A club that showed past
		// competitions keeps them, one with competitions keeps its results
		// public, and a new install starts private.
		if ( $installed < 13 ) {
			if ( Competition_Archive::was_enabled() ) {
				$visibility = Public_Results::WITH_ARCHIVE;
			} else {
				$visibility = self::has_competitions() ? Public_Results::PUBLIC : Public_Results::PRIVATE;
			}
			add_option( Public_Results::OPTION, $visibility );
		}

		// Private results need a share link, and older competitions may not have one.
		if ( $installed < 13 && ! self::give_competitions_share_hashes() ) {
			return;
		}

		// A competition for selected entrants can charge an entry fee, and
		// each entrant is paid or not. Existing entrants count as paid.
		if ( $installed < 14 && ! self::add_entry_fee_schema() ) {
			return;
		}

		// A competition for selected entrants can take registrations, held
		// until confirmed by email. Existing entrants were added by an admin.
		if ( $installed < 15 && ! self::add_registration_schema() ) {
			return;
		}

		// A member has one type: it decides which competitions they enter
		// and whether they're a club or a person. After the types step, which
		// tags members in the old tag table.
		if ( $installed < 16 && ! self::move_types_onto_members() ) {
			return;
		}

		// Per-member settings get their own meta table, so a new one needs no
		// schema change.
		if ( $installed < 17 && ! self::add_missing_table( Member_Meta::TABLE ) ) {
			return;
		}

		// Someone signing up can opt out of announcements; the choice waits
		// with their registration.
		if ( $installed < 18 && ! self::add_announcement_opt_out_column() ) {
			return;
		}

		// Originals were ordinary attachments, which WordPress lists to
		// anyone through the REST API. New ones are saved as private.
		if ( $installed < 19 && ! self::make_originals_private() ) {
			return;
		}

		// A judge's scores are saved as they work, apart from the votes, until
		// they submit their ballot.
		if ( $installed < 20 && ! self::add_missing_table( 'photocomp_draft_scores' ) ) {
			return;
		}

		// When judges score live, the room knows each by a number that stays
		// the same for the whole competition.
		if ( $installed < 21 && ! self::number_competition_judges() ) {
			return;
		}

		// A judge can write a critique of each image, kept with their score
		// for it: in their draft ballot, then with their votes.
		if ( $installed < 22 && ! self::add_critique_columns() ) {
			return;
		}

		if ( $installed < 9 ) {
			self::flush_image_permalink_rule();
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Old email job types and the kind of email each one sends. Jobs from
	 * before job types existed have no type and send detailed results.
	 */
	const LEGACY_EMAIL_JOB_TYPES = array(
		''              => 'results_detailed',
		'results'       => 'results_detailed',
		'results_share' => 'results_published',
		'upload_link'   => 'upload_reminder',
	);

	/**
	 * Rename the type of every stored email job to its kind of email.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	private static function name_email_jobs_by_kind(): void {
		foreach ( Email_Job_Manager::get_all_jobs() as $job_id => $job ) {
			$type = (string) ( $job['type'] ?? '' );

			if ( isset( self::LEGACY_EMAIL_JOB_TYPES[ $type ] ) ) {
				$job['type'] = self::LEGACY_EMAIL_JOB_TYPES[ $type ];
				update_option( Email_Job_Manager::OPTION_PREFIX . $job_id, $job, false );
			}
		}
	}

	/**
	 * Old voting steps, as stored in settings, and the stage each one is now.
	 * Voting_Controller::STEP_STAGES has the same numbers today, but this is
	 * what the stored data meant, so it stays as it is if the page changes.
	 */
	const LEGACY_STEP_STAGES = array(
		1 => Competition_Workflow::STAGE_NOT_STARTED,
		2 => Competition_Workflow::STAGE_PREVIEWED,
		3 => Competition_Workflow::STAGE_VOTING,
		4 => Competition_Workflow::STAGE_SLIDESHOW_SHOWN,
		5 => Competition_Workflow::STAGE_CRITIQUE,
		6 => Competition_Workflow::STAGE_DONE,
	);

	/**
	 * Move every competition's workflow state from its settings into the
	 * workflow column, and remove it from settings.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if a competition couldn't be saved.
	 */
	private static function move_workflow_out_of_settings(): bool {
		global $wpdb;

		$repository = new Competitions_Repository();

		// Requests run upgrades without activating, so add the column here.
		// Only when it's missing: DDL ends the running transaction.
		if ( ! self::column_exists( $repository->table(), 'workflow' ) ) {
			self::create_tables();
		}

		// A failed run leaves the version behind and runs again, so only move
		// competitions not moved yet: a moved one's settings no longer hold
		// its workflow. Both columns change in one UPDATE, so a competition
		// is either moved or untouched.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, settings FROM %i WHERE workflow IS NULL', $repository->table() ) );

		foreach ( $rows as $row ) {
			$id       = (int) $row->id;
			$settings = json_decode( (string) $row->settings, true );
			$settings = is_array( $settings ) ? $settings : array();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$moved = $wpdb->update(
				$repository->table(),
				array(
					'workflow' => wp_json_encode( self::legacy_workflow( $id, $settings ) ),
					'settings' => wp_json_encode( self::without_workflow( $settings ) ),
				),
				array(
					'id'       => $id,
					'workflow' => null,
				)
			);

			if ( false === $moved ) {
				return false;
			}
		}

		// New competitions copy the club's settings, so clean those too.
		$club = json_decode( (string) get_option( 'photo_comp_default_settings', '' ), true );
		if ( is_array( $club ) ) {
			update_option( 'photo_comp_default_settings', Competition_Settings::encode( self::without_workflow( $club ) ) );
		}

		return true;
	}

	/**
	 * Delete all but the earliest vote each voter has on an image, then add
	 * the unique keys that stop a second one.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the keys couldn't be added.
	 */
	private static function make_votes_unique(): bool {
		global $wpdb;

		$table = ( new Votes_Repository() )->table();

		// Only when the keys are missing: DDL ends the running transaction.
		if ( self::votes_are_unique( $table ) ) {
			return true;
		}

		$removed = array();

		foreach ( array( 'voting_token_id', 'voter_name' ) as $voter ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$duplicates = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT MIN(competition_id) AS competition_id, image_id, %i AS voter, MIN(id) AS earliest FROM %i
					WHERE %i IS NOT NULL
					GROUP BY image_id, %i
					HAVING COUNT(*) > 1',
					$voter,
					$table,
					$voter,
					$voter
				)
			);

			foreach ( $duplicates as $duplicate ) {
				$competition_id = (int) $duplicate->competition_id;

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$removed[ $competition_id ] = ( $removed[ $competition_id ] ?? 0 ) + (int) $wpdb->query(
					$wpdb->prepare(
						'DELETE FROM %i WHERE image_id = %d AND %i = %s AND id <> %d',
						$table,
						$duplicate->image_id,
						$voter,
						$duplicate->voter,
						$duplicate->earliest
					)
				);
			}
		}

		self::log_removed_votes( $removed, 'Upgrade removed %d duplicate vote(s), keeping each voter\'s earliest vote for an image.' );

		self::create_tables();

		return self::votes_are_unique( $table );
	}

	/**
	 * Log, per competition, the votes an upgrade deleted.
	 *
	 * Totals come from the votes, so say which competitions' results changed.
	 * The upgrade runs on whichever request comes first, so the system is
	 * the actor, not the current user. It runs before translations can
	 * load, so the description is in English.
	 *
	 * @since 0.4.0
	 *
	 * @param array<int, int> $removed     Votes deleted, by competition ID.
	 * @param string          $description Description, with %d for the count.
	 * @return void
	 */
	private static function log_removed_votes( array $removed, string $description ): void {
		foreach ( array_filter( $removed ) as $competition_id => $count ) {
			( new Logs_Repository() )->create(
				array(
					'competition_id' => $competition_id,
					'event_type'     => 'duplicate_votes_removed',
					'event_category' => 'voting',
					'actor_type'     => 'system',
					'actor_name'     => 'System',
					'description'    => sprintf( $description, $count ),
					'metadata'       => array( 'removed' => $count ),
				)
			);
		}
	}

	/**
	 * Keep one voting token per member, competition and category, then add
	 * the unique key that stops a second one.
	 *
	 * Of a member's tokens for a category, the one renew() would use stays
	 * (see Voting_Token_Repository::member_token_id()). The other tokens go,
	 * and their votes with them: those can only be a second ballot from the
	 * same member.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the key couldn't be added.
	 */
	private static function make_voting_tokens_unique(): bool {
		global $wpdb;

		$tokens = new Voting_Token_Repository();
		$table  = $tokens->table();
		$votes  = ( new Votes_Repository() )->table();

		// Only when the key is missing: DDL ends the running transaction.
		if ( self::voting_tokens_are_unique( $table ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$duplicates = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT member_id, competition_id, category FROM %i
				GROUP BY member_id, competition_id, category
				HAVING COUNT(*) > 1',
				$table
			)
		);

		$removed  = array();
		$complete = true;

		foreach ( $duplicates as $duplicate ) {
			$competition_id = (int) $duplicate->competition_id;
			$keep           = $tokens->member_token_id( (int) $duplicate->member_id, $competition_id, $duplicate->category );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$others = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE member_id = %d AND competition_id = %d AND category = %s AND id <> %d',
					$table,
					$duplicate->member_id,
					$competition_id,
					$duplicate->category,
					$keep
				)
			);

			foreach ( $others as $token_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$deleted = $wpdb->delete( $votes, array( 'voting_token_id' => $token_id ), array( '%d' ) );

				// Keep the token, or its votes would count with no token to
				// find them by. The step runs again on the next request.
				if ( false === $deleted ) {
					$complete = false;
					continue;
				}

				$removed[ $competition_id ] = ( $removed[ $competition_id ] ?? 0 ) + $deleted;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->delete( $table, array( 'id' => $token_id ), array( '%d' ) );
			}
		}

		self::log_removed_votes( $removed, 'Upgrade removed %d vote(s) cast with a member\'s second voting link, keeping their earliest ballot in each category.' );

		if ( ! $complete ) {
			return false;
		}

		// Old tables have a plain key with this name, so dbDelta can't add
		// the unique one: drop it and add it back unique in one statement.
		// Without one, the drop would fail every time, so just add it.
		if ( self::has_key( $table, 'member_competition_category' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX member_competition_category, ADD UNIQUE KEY member_competition_category (member_id, competition_id, category)', $table ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD UNIQUE KEY member_competition_category (member_id, competition_id, category)', $table ) );
		}

		return self::voting_tokens_are_unique( $table );
	}

	/**
	 * Keep one upload token per member and competition, then add the unique
	 * key that stops a second one.
	 *
	 * The earliest token stays: it's the one find_or_create() returns and
	 * refreshes. Nothing refers to a token by its ID, so deleting the others
	 * only stops their emailed links working.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the key couldn't be added.
	 */
	private static function make_upload_tokens_unique(): bool {
		global $wpdb;

		$table = ( new Upload_Token_Repository() )->table();

		// Only when the key is missing: DDL ends the running transaction.
		if ( self::upload_tokens_are_unique( $table ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$duplicates = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT member_id, competition_id, MIN(id) AS earliest FROM %i
				GROUP BY member_id, competition_id
				HAVING COUNT(*) > 1',
				$table
			)
		);

		foreach ( $duplicates as $duplicate ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE member_id = %d AND competition_id = %d AND id <> %d',
					$table,
					$duplicate->member_id,
					$duplicate->competition_id,
					$duplicate->earliest
				)
			);

			if ( false === $deleted ) {
				return false;
			}
		}

		// Old tables have a plain key with this name, so dbDelta can't add
		// the unique one: drop it and add it back unique in one statement.
		// Without one, the drop would fail every time, so just add it.
		if ( self::has_key( $table, 'member_competition' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX member_competition, ADD UNIQUE KEY member_competition (member_id, competition_id)', $table ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD UNIQUE KEY member_competition (member_id, competition_id)', $table ) );
		}

		return self::upload_tokens_are_unique( $table );
	}

	/**
	 * Whether the votes table has its unique keys.
	 *
	 * @since 0.4.0
	 *
	 * @param string $table Votes table.
	 * @return bool
	 */
	private static function votes_are_unique( string $table ): bool {
		return self::has_unique_keys( $table, array( 'image_token', 'image_voter' ) );
	}

	/**
	 * Whether the voting tokens table has its unique key.
	 *
	 * @since 0.4.0
	 *
	 * @param string $table Voting tokens table.
	 * @return bool
	 */
	private static function voting_tokens_are_unique( string $table ): bool {
		return self::has_unique_keys( $table, array( 'member_competition_category' ) );
	}

	/**
	 * Whether the upload tokens table has its unique key.
	 *
	 * @since 0.4.0
	 *
	 * @param string $table Upload tokens table.
	 * @return bool
	 */
	private static function upload_tokens_are_unique( string $table ): bool {
		return self::has_unique_keys( $table, array( 'member_competition' ) );
	}

	/**
	 * Add the judges tables, and the judge column and keys on votes.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the schema is still incomplete, so the step runs again.
	 */
	private static function add_judging_schema(): bool {
		global $wpdb;

		$judges      = $wpdb->prefix . 'photocomp_judges';
		$assignments = $wpdb->prefix . 'photocomp_competition_judges';
		$votes       = $wpdb->prefix . 'photocomp_votes';

		// Requests run upgrades without activating, so add the tables here.
		// Only when they're missing: DDL ends the running transaction.
		if ( ! self::table_exists( $judges ) || ! self::table_exists( $assignments ) ) {
			self::create_tables();
		}

		if ( ! self::column_exists( $votes, 'judge_id' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN judge_id BIGINT UNSIGNED NULL, ADD KEY judge_id (judge_id), ADD UNIQUE KEY image_judge (image_id, judge_id)', $votes ) );
		}

		return self::table_exists( $judges )
			&& self::table_exists( $assignments )
			&& self::column_exists( $votes, 'judge_id' );
	}

	/**
	 * Add the type, member tag and entrant tables and the competition columns.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the schema is still incomplete, so the step runs again.
	 */
	private static function add_types_schema(): bool {
		global $wpdb;

		$types        = $wpdb->prefix . 'photocomp_competition_types';
		$member_types = $wpdb->prefix . 'photocomp_member_types';
		$entrants     = $wpdb->prefix . 'photocomp_entrants';
		$competitions = $wpdb->prefix . 'photocomp_competitions';

		// Requests run upgrades without activating, so add the tables here.
		// Only when they're missing: DDL ends the running transaction.
		if ( ! self::table_exists( $types ) || ! self::table_exists( $member_types ) || ! self::table_exists( $entrants ) ) {
			self::create_tables();
		}

		if ( ! self::column_exists( $competitions, 'type_id' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN type_id BIGINT UNSIGNED NULL', $competitions ) );
		}

		if ( ! self::has_key( $competitions, 'type_id' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD KEY type_id (type_id)', $competitions ) );
		}

		if ( ! self::column_exists( $competitions, 'entry_mode' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN entry_mode VARCHAR(20) NOT NULL DEFAULT 'all'", $competitions ) );
		}

		return self::table_exists( $types )
			&& self::table_exists( $member_types )
			&& self::table_exists( $entrants )
			&& self::column_exists( $competitions, 'type_id' )
			&& self::has_key( $competitions, 'type_id' )
			&& self::column_exists( $competitions, 'entry_mode' );
	}

	/**
	 * Add the photographer and entry status columns to the images table.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if a column is still missing, so the step runs again.
	 */
	private static function add_entry_status_schema(): bool {
		global $wpdb;

		$images = $wpdb->prefix . 'photocomp_images';

		if ( ! self::column_exists( $images, 'photographer' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN photographer VARCHAR(191) NOT NULL DEFAULT ''", $images ) );
		}

		if ( ! self::column_exists( $images, 'entry_status' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN entry_status VARCHAR(20) NOT NULL DEFAULT 'entered'", $images ) );
		}

		return self::column_exists( $images, 'photographer' ) && self::column_exists( $images, 'entry_status' );
	}

	/**
	 * Add the archive visibility columns: a member's "all my images" choice and an image's own.
	 *
	 * @since 0.5.0
	 *
	 * @return bool False if a column is still missing, so the step runs again.
	 */
	private static function add_archive_visibility_schema(): bool {
		global $wpdb;

		$members = $wpdb->prefix . 'photocomp_members';
		$images  = $wpdb->prefix . 'photocomp_images';

		if ( ! self::column_exists( $members, 'images_public' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN images_public TINYINT(1) NOT NULL DEFAULT 1', $members ) );
		}

		if ( ! self::column_exists( $images, 'archive_hidden' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN archive_hidden TINYINT(1) NOT NULL DEFAULT 0', $images ) );
		}

		return self::column_exists( $members, 'images_public' ) && self::column_exists( $images, 'archive_hidden' );
	}

	/**
	 * Add the entry fee and payment instructions to competitions, and paid
	 * status to entrants. Existing entrants take the default: paid.
	 *
	 * @since 0.6.0
	 *
	 * @return bool False if a column is still missing, so the step runs again.
	 */
	private static function add_entry_fee_schema(): bool {
		global $wpdb;

		$competitions = $wpdb->prefix . 'photocomp_competitions';
		$entrants     = $wpdb->prefix . 'photocomp_entrants';

		if ( ! self::column_exists( $competitions, 'entry_fee' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN entry_fee VARCHAR(191) NOT NULL DEFAULT ''", $competitions ) );
		}

		if ( ! self::column_exists( $competitions, 'payment_instructions' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN payment_instructions TEXT NULL', $competitions ) );
		}

		if ( ! self::column_exists( $entrants, 'paid' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN paid TINYINT(1) NOT NULL DEFAULT 1', $entrants ) );
		}

		return self::column_exists( $competitions, 'entry_fee' )
			&& self::column_exists( $competitions, 'payment_instructions' )
			&& self::column_exists( $entrants, 'paid' );
	}

	/**
	 * Add the registration switch and close date to competitions, how each
	 * entrant was added, and the table of registrations waiting for their
	 * email address to be confirmed.
	 *
	 * @since 0.6.0
	 *
	 * @return bool False if the schema is still incomplete, so the step runs again.
	 */
	private static function add_registration_schema(): bool {
		global $wpdb;

		$competitions  = $wpdb->prefix . 'photocomp_competitions';
		$entrants      = $wpdb->prefix . 'photocomp_entrants';
		$registrations = $wpdb->prefix . 'photocomp_registrations';

		// Requests run upgrades without activating, so add the table here.
		// Only when it's missing: DDL ends the running transaction.
		if ( ! self::table_exists( $registrations ) ) {
			self::create_tables();
		}

		if ( ! self::column_exists( $competitions, 'registration_open' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN registration_open TINYINT(1) NOT NULL DEFAULT 0', $competitions ) );
		}

		if ( ! self::column_exists( $competitions, 'registration_closes' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN registration_closes DATETIME NULL', $competitions ) );
		}

		if ( ! self::column_exists( $entrants, 'source' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'admin'", $entrants ) );
		}

		return self::table_exists( $registrations )
			&& self::column_exists( $competitions, 'registration_open' )
			&& self::column_exists( $competitions, 'registration_closes' )
			&& self::column_exists( $entrants, 'source' );
	}

	/**
	 * Add whether someone opted out of announcements to the registrations
	 * waiting to be confirmed. Those already waiting didn't.
	 *
	 * @since 0.7.0
	 *
	 * @return bool False if the column is still missing, so the step runs again.
	 */
	private static function add_announcement_opt_out_column(): bool {
		global $wpdb;

		$registrations = $wpdb->prefix . 'photocomp_registrations';

		if ( ! self::column_exists( $registrations, 'stop_announcements' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN stop_announcements TINYINT(1) NOT NULL DEFAULT 0', $registrations ) );
		}

		return self::column_exists( $registrations, 'stop_announcements' );
	}

	/**
	 * Add the judge number column, and number each competition's judges in
	 * the order they were added.
	 *
	 * @since 0.8.0
	 *
	 * @return bool False if a judge is still without a number, so the step runs again.
	 */
	private static function number_competition_judges(): bool {
		global $wpdb;

		$assignments = $wpdb->prefix . 'photocomp_competition_judges';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! self::column_exists( $assignments, 'judge_number' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN judge_number SMALLINT UNSIGNED NOT NULL DEFAULT 0', $assignments ) );
		}
		if ( ! self::column_exists( $assignments, 'judge_number' ) ) {
			return false;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, competition_id, judge_number FROM %i ORDER BY competition_id, id', $assignments ) );
		$last = array();
		foreach ( $rows as $row ) {
			$number                       = (int) $row->judge_number ? (int) $row->judge_number : ( $last[ $row->competition_id ] ?? 0 ) + 1;
			$last[ $row->competition_id ] = $number;

			if ( ! (int) $row->judge_number && false === $wpdb->update( $assignments, array( 'judge_number' => $number ), array( 'id' => (int) $row->id ), array( '%d' ), array( '%d' ) ) ) {
				return false;
			}
		}
		// phpcs:enable

		return true;
	}

	/**
	 * Add judges' written critiques to the votes and the draft scores, and
	 * when an admin edited one to the votes.
	 *
	 * @since 0.8.0
	 *
	 * @return bool False if a column is still missing, so the step runs again.
	 */
	private static function add_critique_columns(): bool {
		global $wpdb;

		$votes   = $wpdb->prefix . 'photocomp_votes';
		$columns = array(
			array( $votes, 'critique', 'TEXT NULL' ),
			array( $votes, 'critique_edited_at', 'DATETIME NULL' ),
			array( $wpdb->prefix . 'photocomp_draft_scores', 'critique', 'TEXT NULL' ),
		);

		foreach ( $columns as list( $table, $column, $type ) ) {
			if ( ! self::column_exists( $table, $column ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $type is one of the literals above.
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i {$type}", $table, $column ) );
			}

			if ( ! self::column_exists( $table, $column ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Make the originals of existing entries private, as new ones are.
	 *
	 * Only attachments the plugin made, which carry its meta. Their files
	 * aren't moved or renamed. One update rather than a wp_update_post() for
	 * each: a club can have thousands.
	 *
	 * @since 0.7.0
	 *
	 * @return bool False if the originals can't be read or updated, so the step runs again.
	 */
	private static function make_originals_private(): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_photo_comp_slug' WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'",
				$wpdb->posts,
				$wpdb->postmeta
			)
		);
		if ( '' !== $wpdb->last_error ) {
			return false;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_photo_comp_slug' SET p.post_status = 'private' WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'",
				$wpdb->posts,
				$wpdb->postmeta
			)
		);
		// phpcs:enable

		wp_cache_delete_multiple( $ids, 'posts' );
		wp_cache_set_posts_last_changed();

		return false !== $updated;
	}

	/**
	 * Add a table that has come in since the site was installed.
	 *
	 * @since 0.7.0
	 *
	 * @param string $name Table name, without the site's prefix.
	 * @return bool False if the table is still missing, so the step runs again.
	 */
	private static function add_missing_table( string $name ): bool {
		global $wpdb;

		$table = $wpdb->prefix . $name;

		// Requests run upgrades without activating, so add the table here.
		// Only when it's missing: DDL ends the running transaction.
		if ( ! self::table_exists( $table ) ) {
			self::create_tables();
		}

		return self::table_exists( $table );
	}

	/**
	 * Give each member a type column holding one of their type tags, and log
	 * any other tag, since a member has one type now.
	 *
	 * A member tagged with a type whose entrants are clubs keeps that one,
	 * since a member tagged with both kinds counted as a club. Otherwise
	 * they keep their first tag, the lowest ID.
	 *
	 * The tag table is left as it was, but nothing reads or writes it after
	 * this step, so a downgrade gets the tags as they were at the upgrade:
	 * type changes and members added since are lost.
	 *
	 * @since 0.6.0
	 *
	 * @return bool False if the column, its key or a member's type is still missing, or the types or tags can't be read, so the step runs again.
	 */
	private static function move_types_onto_members(): bool {
		global $wpdb;

		$members = $wpdb->prefix . 'photocomp_members';
		$tags    = $wpdb->prefix . 'photocomp_member_types';

		if ( ! self::column_exists( $members, 'type_id' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN type_id BIGINT UNSIGNED NULL AFTER images_public', $members ) );
		}

		if ( ! self::has_key( $members, 'type_id' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD KEY type_id (type_id)', $members ) );
		}

		if ( ! self::column_exists( $members, 'type_id' ) || ! self::has_key( $members, 'type_id' ) ) {
			return false;
		}

		if ( ! self::table_exists( $tags ) ) {
			return true;
		}

		$type_names = array();
		$club_types = array();
		foreach ( ( new Competition_Types_Repository() )->all() as $type ) {
			$type_names[ (int) $type->id ] = $type->name;
			if ( Competition_Settings::type_is_interclub( $type ) ) {
				$club_types[ (int) $type->id ] = true;
			}
		}
		// Without the types, a member tagged with both kinds would lose the club one.
		if ( '' !== $wpdb->last_error ) {
			return false;
		}

		// Only members not moved yet, so running again moves and logs nothing twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.member_id, t.type_id, m.name FROM %i t JOIN %i m ON m.id = t.member_id WHERE m.type_id IS NULL ORDER BY t.member_id, t.type_id',
				$tags,
				$members
			)
		);
		if ( '' !== $wpdb->last_error ) {
			return false;
		}

		$logs      = new Logs_Repository();
		$by_member = array();
		foreach ( $rows as $row ) {
			$by_member[ (int) $row->member_id ]['name']    = $row->name;
			$by_member[ (int) $row->member_id ]['types'][] = (int) $row->type_id;
		}

		foreach ( $by_member as $member_id => $member ) {
			$clubs = array_values( array_filter( $member['types'], fn( $type_id ) => isset( $club_types[ $type_id ] ) ) );
			$kept  = $clubs ? $clubs[0] : $member['types'][0];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->update( $members, array( 'type_id' => $kept ), array( 'id' => $member_id ), array( '%d' ), array( '%d' ) ) ) {
				return false;
			}

			foreach ( array_diff( $member['types'], array( $kept ) ) as $type_id ) {
				// The upgrade runs before translations load, so this is in English.
				$logs->create(
					array(
						'event_type'     => 'member_type_removed',
						'event_category' => 'members',
						'actor_type'     => 'system',
						'actor_name'     => 'System',
						'description'    => sprintf(
							'Upgrade took the %1$s type away from %2$s, who keeps %3$s, since a member has one type now.',
							$type_names[ $type_id ] ?? '#' . $type_id,
							$member['name'],
							$type_names[ $kept ] ?? '#' . $kept
						),
						'metadata'       => array(
							'member_id' => $member_id,
							'type_id'   => $type_id,
						),
					)
				);
			}
		}

		return true;
	}

	/**
	 * Give every competition without a share hash its own, so its results
	 * can be shared while the club's results are private.
	 *
	 * @since 0.6.0
	 *
	 * @return bool False if a competition still has none, so the step runs again.
	 */
	private static function give_competitions_share_hashes(): bool {
		global $wpdb;

		$table = ( new Competitions_Repository() )->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE share_hash = ''", $table ) );

		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'share_hash' => Competition_Settings::generate_share_hash() ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE share_hash = ''", $table ) );
	}

	/**
	 * Whether the site has any competitions, archived ones included.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	private static function has_competitions(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', ( new Competitions_Repository() )->table() ) );
	}

	/**
	 * Create the one type every existing competition and member gets.
	 *
	 * Its competition defaults are the club's settings. A site that already
	 * has a type keeps its first one. Either way the backfill runs, so an
	 * upgrade that died partway is finished: it only touches members without
	 * the tag and competitions without a type.
	 *
	 * @since 0.4.0
	 *
	 * @return int|false The type's ID, or false if a step failed and the upgrade must run again.
	 */
	public static function create_default_type() {
		global $wpdb;

		$types        = $wpdb->prefix . 'photocomp_competition_types';
		$member_types = $wpdb->prefix . 'photocomp_member_types';
		$competitions = $wpdb->prefix . 'photocomp_competitions';
		$members      = $wpdb->prefix . 'photocomp_members';

		$categories = Competition_Settings::club_categories();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id ASC LIMIT 1', $types ) );
		$type_id  = null !== $existing ? (int) $existing : self::insert_default_type( $types, $categories );
		if ( ! $type_id ) {
			return false;
		}

		$tagged = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (member_id, type_id) SELECT id, %d FROM %i', $member_types, $type_id, $members ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$typed  = $wpdb->query( $wpdb->prepare( "UPDATE %i SET type_id = %d, entry_mode = 'all' WHERE type_id IS NULL", $competitions, $type_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$listed = self::give_competitions_the_club_categories( $competitions, $categories );

		return false === $tagged || false === $typed || ! $listed ? false : $type_id;
	}

	/**
	 * Insert the Individual type, with the club's settings as its defaults.
	 *
	 * @since 0.4.0
	 *
	 * @param string                           $table      Types table.
	 * @param array<int, array<string, mixed>> $categories The club's category list.
	 * @return int The new type's ID, or 0 on failure.
	 */
	private static function insert_default_type( string $table, array $categories ): int {
		global $wpdb;

		$club     = Competition_Settings::global_settings();
		$defaults = array();
		foreach ( array( 'upload', 'voting', 'slideshow', 'email_reminders' ) as $key ) {
			if ( isset( $club[ $key ] ) ) {
				$defaults[ $key ] = $club[ $key ];
			}
		}
		$defaults = array( 'categories' => $categories ) + $defaults;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$table,
			array(
				'name'        => __( 'Individual', 'photo-competition-manager' ),
				'settings'    => wp_json_encode( $defaults ),
				'grade_names' => '{}',
				'created_at'  => utc_time(),
			)
		);
		if ( ! $inserted ) {
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Give each competition without categories the club's current list.
	 *
	 * @since 0.4.0
	 *
	 * @param string                           $table      Competitions table.
	 * @param array<int, array<string, mixed>> $categories The club's category list.
	 * @return bool False if a competition couldn't be updated.
	 */
	private static function give_competitions_the_club_categories( string $table, array $categories ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, settings FROM %i', $table ) );

		foreach ( $rows as $row ) {
			$settings = ! empty( $row->settings ) ? json_decode( $row->settings, true ) : array();
			$settings = is_array( $settings ) ? $settings : array();

			if ( ! empty( $settings['categories'] ) ) {
				continue;
			}

			$settings['categories'] = $categories;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->update( $table, array( 'settings' => wp_json_encode( $settings ) ), array( 'id' => (int) $row->id ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a table exists.
	 *
	 * @since 0.4.0
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/**
	 * Whether a table has all of the named keys, and each is unique.
	 *
	 * A name isn't enough: old voting and upload tokens tables have a plain
	 * key named as the unique one is now.
	 *
	 * @since 0.4.0
	 *
	 * @param string        $table Table name.
	 * @param array<string> $keys  Key names.
	 * @return bool
	 */
	private static function has_unique_keys( string $table, array $keys ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Non_unique = 0', $table ), 2 );

		return array() === array_diff( $keys, $found );
	}

	/**
	 * Whether a table has a key of that name, unique or not.
	 *
	 * @since 0.4.0
	 *
	 * @param string $table Table name.
	 * @param string $key   Key name.
	 * @return bool
	 */
	private static function has_key( string $table, string $key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $key ) );
	}

	/**
	 * Whether a table has a column.
	 *
	 * @since 0.4.0
	 *
	 * @param string $table  Table name.
	 * @param string $column Column name.
	 * @return bool
	 */
	private static function column_exists( string $table, string $column ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) );
	}

	/**
	 * Record the results of every competition whose results are published,
	 * or that has closed or been archived, unless they have a trusted record
	 * (see Results_Ranking::record_if_missing()).
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if a competition couldn't be recorded.
	 */
	private static function record_past_results(): bool {
		global $wpdb;

		// Requests run upgrades without activating, so add the table here.
		// Only when it's missing: DDL ends the running transaction.
		if ( ! ( new Recorded_Results_Repository() )->table_exists() ) {
			self::create_tables();
		}

		$ranking = new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', ( new Competitions_Repository() )->table() ) ) as $competition ) {
			if ( is_wp_error( $ranking->record_if_missing( $competition ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Drop images.score. Nothing read it.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the column couldn't be dropped.
	 */
	private static function drop_image_score(): bool {
		global $wpdb;

		$table = ( new Images_Repository() )->table();

		if ( ! self::column_exists( $table, 'score' ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN score', $table ) );

		return ! self::column_exists( $table, 'score' );
	}

	/**
	 * Drop voting_tokens.used_at. Nothing ever set it.
	 *
	 * @since 0.4.0
	 *
	 * @return bool False if the column couldn't be dropped.
	 */
	private static function drop_token_used_at(): bool {
		global $wpdb;

		$table = ( new Voting_Token_Repository() )->table();

		if ( ! self::column_exists( $table, 'used_at' ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		return false !== $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN used_at', $table ) );
	}

	/**
	 * Remove the old workflow keys from a settings array.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function without_workflow( array $settings ): array {
		unset(
			$settings['upload']['uploads_closed'],
			$settings['voting']['open_categories'],
			$settings['voting']['category_steps'],
			$settings['voting']['voted_categories'],
			$settings['results']
		);

		return array_filter( $settings, fn( $value ) => array() !== $value );
	}

	/**
	 * Work out a competition's workflow from its old settings.
	 *
	 * Old pages reconciled the stored step with the live state on every
	 * load. This applies that once: an open category is voting, unless its
	 * slideshow was already shown, and a voted one is at least at critique.
	 *
	 * @since 0.4.0
	 *
	 * @param int                  $id       Competition ID.
	 * @param array<string, mixed> $settings Old settings.
	 * @return array<string, mixed>
	 */
	private static function legacy_workflow( int $id, array $settings ): array {
		$voting = is_array( $settings['voting'] ?? null ) ? $settings['voting'] : array();
		$stages = array();

		foreach ( (array) ( $voting['category_steps'] ?? array() ) as $slug => $step ) {
			$stages[ $slug ] = self::LEGACY_STEP_STAGES[ (int) $step ] ?? Competition_Workflow::STAGE_NOT_STARTED;
		}

		foreach ( (array) ( $voting['open_categories'] ?? array() ) as $slug ) {
			if ( Competition_Workflow::STAGE_SLIDESHOW_SHOWN !== ( $stages[ $slug ] ?? '' ) ) {
				$stages[ $slug ] = Competition_Workflow::STAGE_VOTING;
			}
		}

		$prefix = $id . '_';

		foreach ( (array) ( $voting['voted_categories'] ?? array() ) as $key ) {
			if ( 0 !== strpos( (string) $key, $prefix ) ) {
				continue;
			}

			$slug = substr( (string) $key, strlen( $prefix ) );
			if ( ! in_array( $stages[ $slug ] ?? '', array( Competition_Workflow::STAGE_CRITIQUE, Competition_Workflow::STAGE_DONE ), true ) ) {
				$stages[ $slug ] = Competition_Workflow::STAGE_CRITIQUE;
			}
		}

		return array(
			'uploads_closed'    => ! empty( $settings['upload']['uploads_closed'] ),
			'results_published' => ! empty( $settings['results']['results_visible'] ),
			'stages'            => array_diff( $stages, array( Competition_Workflow::STAGE_NOT_STARTED ) ),
		);
	}

	/**
	 * Add custom capabilities to appropriate roles.
	 *
	 * @return void
	 */
	private static function add_capabilities(): void {
		$capability = 'manage_photo_competitions';

		// Add capability to administrator role.
		$admin_role = get_role( 'administrator' );
		if ( $admin_role ) {
			$admin_role->add_cap( $capability );
		}

		// Add capability to editor role.
		$editor_role = get_role( 'editor' );
		if ( $editor_role ) {
			$editor_role->add_cap( $capability );
		}
	}

	/**
	 * Generate SQL schema and create tables.
	 *
	 * @return void
	 */
	private static function create_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		// Temporarily suppress duplicate key errors from dbDelta.
		// This happens when tables already exist with the correct schema.
		$suppress_errors = $wpdb->suppress_errors();

		foreach ( self::get_schema( $wpdb ) as $sql ) {
			dbDelta( $sql );
		}

		// Restore error reporting.
		$wpdb->suppress_errors( $suppress_errors );
	}

	/**
	 * Get SQL schema for custom tables.
	 *
	 * Exposed for testing.
	 *
	 * @param wpdb|null $wpdb WordPress database instance.
	 * @return array<string>
	 */
	public static function get_schema( ?wpdb $wpdb = null ): array {
		$wpdb = $wpdb ? $wpdb : $GLOBALS['wpdb'];

		$charset_collate = $wpdb->get_charset_collate();

		$members = "CREATE TABLE {$wpdb->prefix}photocomp_members (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			email VARCHAR(191) NOT NULL,
			grade VARCHAR(100) NOT NULL,
			active TINYINT(1) NOT NULL DEFAULT 1,
			committee TINYINT(1) NOT NULL DEFAULT 0,
			images_public TINYINT(1) NOT NULL DEFAULT 1,
			type_id BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY email (email),
			KEY type_id (type_id)
		) {$charset_collate};";

		$competitions = "CREATE TABLE {$wpdb->prefix}photocomp_competitions (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(191) NOT NULL,
			slug VARCHAR(191) NOT NULL,
			open_date DATETIME NULL,
			close_date DATETIME NULL,
			settings LONGTEXT NULL,
			workflow LONGTEXT NULL,
			share_hash VARCHAR(64) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NULL,
			deleted_at DATETIME NULL,
			type_id BIGINT UNSIGNED NULL,
			entry_mode VARCHAR(20) NOT NULL DEFAULT 'all',
			entry_fee VARCHAR(191) NOT NULL DEFAULT '',
			payment_instructions TEXT NULL,
			registration_open TINYINT(1) NOT NULL DEFAULT 0,
			registration_closes DATETIME NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY share_hash (share_hash),
			KEY type_id (type_id)
		) {$charset_collate};";

		$images = "CREATE TABLE {$wpdb->prefix}photocomp_images (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			member_id BIGINT UNSIGNED NOT NULL,
			competition_id BIGINT UNSIGNED NOT NULL,
			category VARCHAR(100) NOT NULL,
			filename VARCHAR(191) NOT NULL,
			random_number BIGINT UNSIGNED NOT NULL,
			original_attachment_id BIGINT UNSIGNED NULL,
			photographer VARCHAR(191) NOT NULL DEFAULT '',
			entry_status VARCHAR(20) NOT NULL DEFAULT 'entered',
			archive_hidden TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY competition (competition_id),
			KEY member (member_id),
			KEY original_attachment (original_attachment_id)
		) {$charset_collate};";

		$votes = "CREATE TABLE {$wpdb->prefix}photocomp_votes (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			competition_id BIGINT UNSIGNED NOT NULL,
			category VARCHAR(100) NOT NULL,
			voter_name VARCHAR(191) NULL,
			voting_token_id BIGINT UNSIGNED NULL,
			judge_id BIGINT UNSIGNED NULL,
			image_id BIGINT UNSIGNED NOT NULL,
			score INT NOT NULL,
			critique TEXT NULL,
			critique_edited_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY competition (competition_id),
			KEY image (image_id),
			KEY voting_token (voting_token_id),
			KEY voter_name (voter_name),
			KEY judge_id (judge_id),
			UNIQUE KEY image_token (image_id, voting_token_id),
			UNIQUE KEY image_voter (image_id, voter_name),
			UNIQUE KEY image_judge (image_id, judge_id)
		) {$charset_collate};";

		$upload_tokens = "CREATE TABLE {$wpdb->prefix}photocomp_upload_tokens (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			member_id BIGINT UNSIGNED NOT NULL,
			competition_id BIGINT UNSIGNED NOT NULL,
			token VARCHAR(64) NOT NULL,
			expires_at DATETIME NOT NULL,
			first_accessed_at DATETIME NULL,
			sent_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY member_competition (member_id, competition_id),
			KEY token (token),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		$voting_tokens = "CREATE TABLE {$wpdb->prefix}photocomp_voting_tokens (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			member_id BIGINT UNSIGNED NOT NULL,
			competition_id BIGINT UNSIGNED NOT NULL,
			category VARCHAR(100) NOT NULL,
			token_hash VARCHAR(64) NOT NULL,
			expires_at DATETIME NOT NULL,
			first_accessed_at DATETIME NULL,
			sent_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY member_competition_category (member_id, competition_id, category),
			KEY token_hash (token_hash),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		$logs = "CREATE TABLE {$wpdb->prefix}photocomp_logs (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			competition_id BIGINT UNSIGNED NULL,
			event_type VARCHAR(100) NOT NULL,
			event_category VARCHAR(50) NOT NULL,
			actor_type VARCHAR(50) NOT NULL,
			actor_id BIGINT UNSIGNED NULL,
			actor_name VARCHAR(191) NULL,
			description TEXT NOT NULL,
			metadata LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY competition_id (competition_id),
			KEY event_type (event_type),
			KEY event_category (event_category),
			KEY created_at (created_at)
		) {$charset_collate};";

		// A row outlives its entry and member: deleting either sets its ID to null.
		$recorded_results = "CREATE TABLE {$wpdb->prefix}photocomp_recorded_results (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			competition_id BIGINT UNSIGNED NOT NULL,
			category VARCHAR(100) NOT NULL,
			entry_id BIGINT UNSIGNED NULL,
			member_id BIGINT UNSIGNED NULL,
			grade VARCHAR(100) NOT NULL DEFAULT '',
			total_score INT NOT NULL,
			vote_count INT NOT NULL,
			position INT NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY competition_entry (competition_id, entry_id),
			KEY entry (entry_id),
			KEY member (member_id)
		) {$charset_collate};";

		$judges = "CREATE TABLE {$wpdb->prefix}photocomp_judges (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			email VARCHAR(191) NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY email (email)
		) {$charset_collate};";

		$competition_judges = "CREATE TABLE {$wpdb->prefix}photocomp_competition_judges (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			competition_id BIGINT UNSIGNED NOT NULL,
			judge_id BIGINT UNSIGNED NOT NULL,
			judge_number SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			token VARCHAR(64) NOT NULL,
			sent_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY competition_judge (competition_id, judge_id),
			UNIQUE KEY token (token)
		) {$charset_collate};";

		$competition_types = "CREATE TABLE {$wpdb->prefix}photocomp_competition_types (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			settings LONGTEXT NULL,
			grade_names LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NULL,
			PRIMARY KEY  (id)
		) {$charset_collate};";

		// Type tags from before a member had one type. The 0.4.0 upgrade tags
		// members here and upgrade 16 moves the tags onto the members table, so
		// even a new site needs it; nothing else reads it.
		$member_types = "CREATE TABLE {$wpdb->prefix}photocomp_member_types (
			member_id BIGINT UNSIGNED NOT NULL,
			type_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY  (member_id, type_id),
			KEY type_id (type_id)
		) {$charset_collate};";

		$entrants = "CREATE TABLE {$wpdb->prefix}photocomp_entrants (
			competition_id BIGINT UNSIGNED NOT NULL,
			member_id BIGINT UNSIGNED NOT NULL,
			paid TINYINT(1) NOT NULL DEFAULT 1,
			source VARCHAR(20) NOT NULL DEFAULT 'admin',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (competition_id, member_id),
			KEY member_id (member_id)
		) {$charset_collate};";

		// A registration waiting for its emailed link to be used. It holds the
		// email address until then, and is deleted when they finish signing up or
		// it expires. The name and grade are empty, except in rows from before 0.7.0.
		$registrations = "CREATE TABLE {$wpdb->prefix}photocomp_registrations (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			competition_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(191) NOT NULL,
			email VARCHAR(191) NOT NULL,
			grade VARCHAR(100) NOT NULL,
			token_hash CHAR(64) NOT NULL,
			expires_at DATETIME NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			stop_announcements TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY email (email),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		// Per-member settings that aren't part of who the member is, through
		// WordPress's metadata API with the meta type `photocomp_member`, so a
		// new one needs no schema change. Shaped the way core expects a meta table.
		$member_meta_table = $wpdb->prefix . Member_Meta::TABLE;
		$member_meta       = "CREATE TABLE {$member_meta_table} (
			meta_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			photocomp_member_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			meta_key VARCHAR(255) NULL,
			meta_value LONGTEXT NULL,
			PRIMARY KEY  (meta_id),
			KEY photocomp_member_id (photocomp_member_id),
			KEY meta_key (meta_key(191))
		) {$charset_collate};";

		// A judge's scores before they submit their ballot. Apart from the votes,
		// so nothing that counts votes can count a draft. A cleared score is null,
		// and so is one never given to an image with a critique. A cleared critique
		// is empty, and one never written is null.
		$draft_scores = "CREATE TABLE {$wpdb->prefix}photocomp_draft_scores (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			competition_id BIGINT UNSIGNED NOT NULL,
			category VARCHAR(100) NOT NULL,
			judge_id BIGINT UNSIGNED NOT NULL,
			image_id BIGINT UNSIGNED NOT NULL,
			score INT NULL,
			critique TEXT NULL,
			PRIMARY KEY  (id),
			KEY competition (competition_id),
			KEY judge_id (judge_id),
			UNIQUE KEY image_judge (image_id, judge_id)
		) {$charset_collate};";

		return array(
			$members,
			$competitions,
			$images,
			$votes,
			$upload_tokens,
			$voting_tokens,
			$logs,
			$recorded_results,
			$judges,
			$competition_judges,
			$competition_types,
			$member_types,
			$entrants,
			$registrations,
			$member_meta,
			$draft_scores,
		);
	}
}
