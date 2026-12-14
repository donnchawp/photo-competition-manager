<?php
/**
 * The Ballots module: one owner for casting a ballot.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

use function PhotoCompetitionManager\Support\image_number_list;

/**
 * Establishes who is voting and casts their ballot, applying the ballot rules
 * the same way for a link voter and a named voter.
 *
 * @since 0.4.0
 */
final class Ballots {

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes;

	/**
	 * Voting token repository.
	 *
	 * @var Voting_Token_Repository
	 */
	private $voting_tokens;

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images;

	/**
	 * Competition judges repository.
	 *
	 * @var Competition_Judges_Repository
	 */
	private $competition_judges;

	/**
	 * Draft scores repository.
	 *
	 * @var Draft_Scores_Repository
	 */
	private $draft_scores;

	/**
	 * Constructor.
	 *
	 * @param Competition_Workflow|null          $workflow      Competition workflow.
	 * @param Votes_Repository|null              $votes         Votes repository.
	 * @param Voting_Token_Repository|null       $voting_tokens Voting token repository.
	 * @param Members_Repository|null            $members       Members repository.
	 * @param Images_Repository|null             $images        Images repository.
	 * @param Competition_Judges_Repository|null $competition_judges Competition judges repository.
	 * @param Draft_Scores_Repository|null       $draft_scores  Draft scores repository.
	 */
	public function __construct(
		?Competition_Workflow $workflow = null,
		?Votes_Repository $votes = null,
		?Voting_Token_Repository $voting_tokens = null,
		?Members_Repository $members = null,
		?Images_Repository $images = null,
		?Competition_Judges_Repository $competition_judges = null,
		?Draft_Scores_Repository $draft_scores = null
	) {
		$this->workflow      = $workflow ?? new Competition_Workflow();
		$this->images        = $images ?? new Images_Repository();
		$this->votes         = $votes ?? new Votes_Repository();
		$this->voting_tokens = $voting_tokens ?? new Voting_Token_Repository();
		$this->members       = $members ?? new Members_Repository();

		$this->competition_judges = $competition_judges ?? new Competition_Judges_Repository();
		$this->draft_scores       = $draft_scores ?? new Draft_Scores_Repository();
	}

	/**
	 * Whether external judges, not members, score the competition.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function is_judged( object $competition ): bool {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return 'judges' === ( $voting['auth_mode'] ?? 'password' );
	}

	/**
	 * Whether a voting setting that only applies to judges is on. It isn't
	 * while members score the competition, whatever is saved.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $key         The setting, e.g. 'live_judging'.
	 * @return bool
	 */
	public static function judges_setting( object $competition, string $key ): bool {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return ! empty( $voting[ $key ] ) && self::is_judged( $competition );
	}

	/**
	 * Whether members vote with emailed links.
	 *
	 * @since 0.5.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function votes_by_link( object $competition ): bool {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return 'token' === ( $voting['auth_mode'] ?? 'password' );
	}

	/**
	 * Whether the competition's categories can take votes at the same time,
	 * rather than one at a time.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function takes_several_categories( object $competition ): bool {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return ! empty( $voting['several_categories'] );
	}

	/**
	 * The error for a member trying to vote in a judged competition.
	 *
	 * @return WP_Error
	 */
	private static function judged_error(): WP_Error {
		return new WP_Error( 'judged_competition', __( 'Judges are scoring this competition, so members can\'t vote in it.', 'photo-competition-manager' ) );
	}

	/**
	 * A judge, once their link checks out: known, and for this judged competition.
	 *
	 * @param object $competition Competition row.
	 * @param string $token       The token from the judge's link.
	 * @return Judge_Voter|WP_Error
	 */
	public function judge_voter( object $competition, string $token ) {
		if ( ! self::is_judged( $competition ) ) {
			return new WP_Error( 'not_judged', __( 'This competition isn\'t scored by judges.', 'photo-competition-manager' ) );
		}

		$assignment = $this->competition_judges->find_by_token( $token );
		if ( ! $assignment || (int) $assignment->competition_id !== (int) $competition->id ) {
			return new WP_Error( 'invalid_link', __( 'This judging link isn\'t valid.', 'photo-competition-manager' ) );
		}

		return new Judge_Voter( $assignment );
	}

	/**
	 * A link voter, once their voting link checks out: not expired, an active
	 * member's, and for this competition.
	 *
	 * Casting a ballot also needs the competition's voting password, when it
	 * has one: it shows the voter is in the room, where it's shown.
	 *
	 * @since 0.5.0 Takes the voting password.
	 *
	 * @param object      $competition Competition row.
	 * @param string      $token       The token from the voting link.
	 * @param string|null $password    The voting password they gave, or null to only check the link, as when showing the ballot.
	 * @return Link_Voter|WP_Error
	 */
	public function link_voter( object $competition, string $token, ?string $password = null ) {
		if ( self::is_judged( $competition ) ) {
			return self::judged_error();
		}

		$record = '' === $token ? null : $this->voting_tokens->find_valid_token( hash( 'sha256', $token ) );
		$member = $record && (int) $record->competition_id === (int) $competition->id ? $this->members->find( (int) $record->member_id ) : null;

		if ( ! $member ) {
			return new WP_Error( 'invalid_link', __( 'This voting link has expired or isn\'t valid. Ask for a new one below.', 'photo-competition-manager' ) );
		}

		$password_error = null === $password ? null : self::link_voting_password_error( $competition, $password );
		if ( $password_error ) {
			return $password_error;
		}

		return new Link_Voter( $record, $member );
	}

	/**
	 * Why a link voter's voting password isn't the competition's, if it isn't.
	 * A legacy hash can't be shown in the room, so it asks nothing of them.
	 *
	 * @since 0.5.0
	 *
	 * @param object $competition Competition row.
	 * @param string $password    The voting password they gave.
	 * @return WP_Error|null
	 */
	public static function link_voting_password_error( object $competition, string $password ): ?WP_Error {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );
		if ( Competition_Settings::is_legacy_password_hash( (string) ( $voting['password'] ?? '' ) ) ) {
			return null;
		}

		return self::voting_password_error( $competition, $password );
	}

	/**
	 * A named voter, once their voting password checks out.
	 *
	 * @param object $competition Competition row.
	 * @param string $name        The name they gave.
	 * @param string $password    The voting password they gave.
	 * @return Named_Voter|WP_Error
	 */
	public function named_voter( object $competition, string $name, string $password ) {
		if ( self::is_judged( $competition ) ) {
			return self::judged_error();
		}

		$voter = new Named_Voter( $name );
		if ( '' === $voter->name() ) {
			return new WP_Error( 'missing_name', __( 'Please enter your name.', 'photo-competition-manager' ) );
		}

		$wrong_password = self::voting_password_error( $competition, $password );

		return $wrong_password ? $wrong_password : $voter;
	}

	/**
	 * Why a voting password isn't the competition's, if it isn't. Any will
	 * do when the competition has none.
	 *
	 * @since 0.5.0
	 *
	 * @param object $competition Competition row.
	 * @param string $password    The voting password the voter gave.
	 * @return WP_Error|null 'missing_password' or 'wrong_password', or null when it's right.
	 */
	public static function voting_password_error( object $competition, string $password ): ?WP_Error {
		$voting   = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );
		$expected = (string) ( $voting['password'] ?? '' );
		$password = strtolower( sanitize_text_field( $password ) );

		if ( '' === $expected ) {
			return null;
		}

		if ( '' === $password ) {
			return new WP_Error( 'missing_password', __( 'Please enter the voting password.', 'photo-competition-manager' ) );
		}

		// Plaintext and case-insensitive, or a legacy hash of the lowercased password.
		if ( strtolower( $expected ) !== $password && ! wp_check_password( $password, $expected ) ) {
			return new WP_Error( 'wrong_password', __( 'The voting password is incorrect.', 'photo-competition-manager' ) );
		}

		return null;
	}

	/**
	 * Cast a voter's ballot. The rules apply in this order, for either voter:
	 * the voter may vote in the category, voting is open, only the category's
	 * entries count, there's at least one score, every entry is scored, and
	 * each score is a whole number in the competition's score matrix, and not
	 * negative. An unanswered entry (an empty score) isn't scored.
	 *
	 * A judge's ballot is refused when their draft has a score or a critique the
	 * page they submitted never had, because they changed it on another device since.
	 *
	 * Their critiques are saved with the scores, some or none, when the
	 * competition asks for them, and are ignored when it doesn't.
	 *
	 * In a competition judged live a judge has no ballot to submit: closing
	 * voting casts it, from their draft (see Live_Judging::cast_ballots()).
	 *
	 * Error codes: judged_live, not_your_category, voting_closed and draft_changed (data
	 * when the draft changed: scores and critiques, the ones posted with the
	 * changed ones from the draft),
	 * empty_ballot, incomplete_ballot (data: voted, total), invalid_score,
	 * critique_too_long, already_cast and insert_failed. The message is for the voter, and says
	 * scores to a judge.
	 *
	 * Casting a judge's ballot deletes their draft of it. A refused ballot
	 * leaves the draft alone.
	 *
	 * @param object                    $competition Competition row.
	 * @param string                    $category    Category slug.
	 * @param Voter                     $voter       Who is voting.
	 * @param array<int|string, mixed>  $scores      Image ID => score, as the form posted them.
	 * @param array<int, string[]>|null $seen       Image ID => the draft scores a judge's page knows may be saved, or null not to check.
	 * @param array<int|string, string> $critiques      Image ID => a judge's critique, as the form posted it.
	 * @param array<int, string[]>|null $critiques_seen Image ID => the draft critiques a judge's page knows may be saved, or null not to check.
	 * @return true|WP_Error
	 */
	public function cast( object $competition, string $category, Voter $voter, array $scores, ?array $seen = null, array $critiques = array(), ?array $critiques_seen = null ) {
		if ( Written_Critiques::enabled( $competition ) ) {
			$critiques = array_map( array( Written_Critiques::class, 'clean' ), $critiques );
		} else {
			$critiques      = array();
			$critiques_seen = null;
		}

		if ( $voter instanceof Judge_Voter && Live_Judging::enabled( $competition ) ) {
			return new WP_Error( 'judged_live', __( 'This competition is judged live, so there\'s nothing to submit. Your scores become final when voting closes.', 'photo-competition-manager' ) );
		}

		if ( ! $voter->may_vote_in( $category ) ) {
			return new WP_Error( 'not_your_category', __( 'Your voting link is for another category.', 'photo-competition-manager' ) );
		}

		// First, or a refused page would come back with the older scores and save them over the newer ones.
		$changed = $voter instanceof Judge_Voter ? $this->draft_changed_error( $competition, $category, $voter, $scores, $seen, $critiques, $critiques_seen ) : null;

		if ( ! $this->workflow->is_accepting_votes( $competition, $category ) ) {
			$closed = self::voting_closed_error();
			if ( $changed ) {
				$closed->add_data( $changed->get_error_data() );
			}
			return $closed;
		}

		if ( $changed ) {
			return $changed;
		}

		$entries = $this->entry_ids( $competition, $category );
		$scores  = array_filter(
			array_intersect_key( $scores, array_flip( $entries ) ),
			fn( $score ) => ! is_scalar( $score ) || '' !== trim( (string) $score )
		);
		if ( empty( $scores ) ) {
			return new WP_Error( 'empty_ballot', $voter::empty_ballot_message() );
		}

		if ( count( $scores ) < count( $entries ) ) {
			return new WP_Error(
				'incomplete_ballot',
				$voter::incomplete_ballot_message( count( $scores ), count( $entries ) ),
				array(
					'voted' => count( $scores ),
					'total' => count( $entries ),
				)
			);
		}

		$allowed = self::allowed_scores( $competition );
		foreach ( $scores as $image_id => $score ) {
			if ( ! self::is_allowed_score( $score, $allowed ) ) {
				return new WP_Error( 'invalid_score', __( 'Please choose a score from the list for every image.', 'photo-competition-manager' ) );
			}
			$scores[ $image_id ] = (int) $score;
		}

		$critiques = array_intersect_key( $critiques, $scores );
		$too_long  = Written_Critiques::length_error( $critiques, fn() => $this->image_numbers( $competition, $category ) );
		if ( $too_long ) {
			return $too_long;
		}

		if ( $voter instanceof Judge_Voter ) {
			$voter = $voter->with_critiques( $critiques );
		}

		$result = $voter->record( $this->votes, (int) $competition->id, $category, $scores );

		// A category with votes takes no new entries, so a second ballot is always a full duplicate.
		if ( is_wp_error( $result ) && 'duplicate_vote' === $result->get_error_code() ) {
			return new WP_Error( 'already_cast', $voter::already_cast_message() );
		}

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'insert_failed', __( 'Failed to record votes. Please try again.', 'photo-competition-manager' ), $result->get_error_data() );
		}

		if ( $voter instanceof Judge_Voter ) {
			$this->draft_scores->delete(
				array(
					'competition_id' => (int) $competition->id,
					'category'       => $category,
					'judge_id'       => $voter->judge_id(),
				)
			);
		}

		return true;
	}

	/**
	 * The error for a judge's ballot when their draft has scores or critiques
	 * the page they submitted never had.
	 *
	 * @param object                    $competition    Competition row.
	 * @param string                    $category       Category slug.
	 * @param Judge_Voter               $judge          The judge.
	 * @param array<int|string, mixed>  $scores         Image ID => score, as the form posted them.
	 * @param array<int, string[]>|null $seen           Image ID => the draft scores the page knows may be saved, or null not to check.
	 * @param array<int|string, string> $critiques      Image ID => critique, cleaned; none when the competition doesn't ask for them.
	 * @param array<int, string[]>|null $critiques_seen Image ID => the draft critiques the page knows may be saved, or null not to check or when the competition doesn't ask for them.
	 * @return WP_Error|null Null when there are none.
	 */
	private function draft_changed_error( object $competition, string $category, Judge_Voter $judge, array $scores, ?array $seen, array $critiques, ?array $critiques_seen ): ?WP_Error {
		$newer_scores    = null === $seen ? array() : $this->newer_scores( $competition, $category, $judge, $scores, $seen );
		$newer_critiques = null === $critiques_seen ? array() : $this->newer_critiques( $competition, $category, $judge, $critiques, $critiques_seen );
		if ( ! $newer_scores && ! $newer_critiques ) {
			return null;
		}

		$changed_images = array_intersect_key( $this->image_numbers( $competition, $category ), $newer_scores + $newer_critiques );
		if ( ! $changed_images ) {
			return null;
		}

		/* translators: %s: list of image numbers, e.g. "#4, #7" */
		$message = __( 'Your scores weren\'t submitted. You changed these on another device after opening this page: %s. The latest scores are shown now. Check them, then submit again.', 'photo-competition-manager' );
		if ( $newer_critiques ) {
			/* translators: %s: list of image numbers, e.g. "#4, #7" */
			$message = __( 'Your scores and critiques weren\'t submitted. You changed these on another device after opening this page: %s. The latest scores and critiques are shown now. Check them, then submit again.', 'photo-competition-manager' );
		}

		return new WP_Error(
			'draft_changed',
			sprintf( $message, image_number_list( $changed_images ) ),
			array(
				'scores'    => array_replace( $scores, $newer_scores ),
				'critiques' => array_replace( $critiques, $newer_critiques ),
			)
		);
	}

	/**
	 * The scores in a judge's draft that differ from the ones posted, and that
	 * the page never had.
	 *
	 * @param object                   $competition Competition row.
	 * @param string                   $category    Category slug.
	 * @param Judge_Voter              $judge       The judge.
	 * @param array<int|string, mixed> $scores      Image ID => score, as the form posted them.
	 * @param array<int, string[]>     $seen        Image ID => the draft scores the page knows may be saved.
	 * @return array<int, string> Image ID => score, '' for a cleared one.
	 */
	private function newer_scores( object $competition, string $category, Judge_Voter $judge, array $scores, array $seen ): array {
		$draft   = $this->draft_scores->scores_by_judge( (int) $competition->id, $category, $judge->judge_id() )[ $judge->judge_id() ] ?? array();
		$allowed = self::allowed_scores( $competition );

		// No page shows a score that has left the score list. A cleared one is null.
		$saved = array_filter( array_map( 'strval', $draft ), fn( string $score ) => '' === $score || self::is_allowed_score( $score, $allowed ) );

		return self::newer_than_page( $saved, $scores, $seen );
	}

	/**
	 * The critiques in a judge's draft that differ from the ones posted, and
	 * that the page never had.
	 *
	 * @param object                    $competition Competition row.
	 * @param string                    $category    Category slug.
	 * @param Judge_Voter               $judge       The judge.
	 * @param array<int|string, string> $critiques   Image ID => critique, cleaned.
	 * @param array<int, string[]>      $seen        Image ID => the draft critiques the page knows may be saved.
	 * @return array<int, string> Image ID => critique, '' for a cleared one.
	 */
	private function newer_critiques( object $competition, string $category, Judge_Voter $judge, array $critiques, array $seen ): array {
		$saved = $this->draft_scores->critiques( (int) $competition->id, $category, $judge->judge_id() );
		$seen  = array_map( fn( array $known ) => array_map( array( Written_Critiques::class, 'clean' ), array_filter( $known, 'is_string' ) ), $seen );

		return self::newer_than_page( $saved, $critiques, $seen );
	}

	/**
	 * What's saved in a judge's draft that differs from what was posted, and
	 * that the page never had. An image not in the draft was never saved, or
	 * was deleted by a reset or a cast ballot, which isn't the same as cleared.
	 *
	 * @param array<int, string>       $saved  Image ID => what the draft has, '' when cleared.
	 * @param array<int|string, mixed> $posted Image ID => what the form posted.
	 * @param array<int, string[]>     $seen   Image ID => what the page knows may be saved.
	 * @return array<int, string> Image ID => what the draft has.
	 */
	private static function newer_than_page( array $saved, array $posted, array $seen ): array {
		return array_filter(
			$saved,
			fn( string $value, int $image_id ) => ( $posted[ $image_id ] ?? '' ) !== $value && ! in_array( $value, $seen[ $image_id ] ?? array( '' ), true ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * The error for a category that isn't taking votes.
	 *
	 * @since 0.8.0
	 *
	 * @return WP_Error
	 */
	public static function voting_closed_error(): WP_Error {
		return new WP_Error( 'voting_closed', __( 'Voting is not open for this category.', 'photo-competition-manager' ) );
	}

	/**
	 * IDs of the entries on a category's ballot.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return int[]
	 */
	public function entry_ids( object $competition, string $category ): array {
		return array_map( 'intval', array_column( $this->workflow->judged_entries( $competition, $category ), 'id' ) );
	}

	/**
	 * The numbers judges know a category's entries by, in the ballot's order.
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return array<int, int|string> Image ID => number.
	 */
	private function image_numbers( object $competition, string $category ): array {
		return array_column( $this->workflow->judged_entries( $competition, $category ), 'random_number', 'id' );
	}

	/**
	 * The scores in the competition's score matrix.
	 *
	 * @param object $competition Competition row.
	 * @return int[]
	 */
	private static function allowed_scores( object $competition ): array {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return array_map( 'intval', $voting['score_matrix'] );
	}

	/**
	 * Whether a score, as posted, is a whole number in the score matrix.
	 * Scores are never negative, whatever the matrix says.
	 *
	 * @param mixed $score   The score.
	 * @param int[] $allowed The scores in the matrix.
	 * @return bool
	 */
	private static function is_allowed_score( $score, array $allowed ): bool {
		return is_scalar( $score ) && preg_match( '/^\d+$/', trim( (string) $score ) ) && in_array( (int) $score, $allowed, true );
	}

	/**
	 * Whether the voter has cast a ballot in the category.
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @param Voter  $voter       Who is voting.
	 * @return bool
	 */
	public function has_cast( object $competition, string $category, Voter $voter ): bool {
		return $voter->has_ballot( $this->votes, (int) $competition->id, $category );
	}

	/**
	 * Save one score to a judge's draft ballot, replacing the one saved for
	 * that image before. A draft isn't a ballot: it counts for nothing until
	 * the judge casts it.
	 *
	 * In a competition judged live only the image on screen can be scored, and
	 * its score can be changed but not cleared.
	 *
	 * Error codes: voting_closed, already_cast, not_on_screen, not_on_ballot,
	 * invalid_score and save_failed. Saving again may work only after save_failed.
	 *
	 * @since 0.8.0
	 *
	 * @param object      $competition Competition row.
	 * @param string      $category    Category slug.
	 * @param Judge_Voter $judge       Whose draft it is.
	 * @param int         $image_id    The image scored.
	 * @param string      $score       The score, or '' to clear it.
	 * @return true|WP_Error
	 */
	public function save_draft( object $competition, string $category, Judge_Voter $judge, int $image_id, string $score ) {
		$refused = $this->draft_refusal( $competition, $category, $judge, $image_id );
		if ( $refused ) {
			return $refused;
		}

		if ( ( '' !== $score || Live_Judging::enabled( $competition ) ) && ! self::is_allowed_score( $score, self::allowed_scores( $competition ) ) ) {
			return new WP_Error( 'invalid_score', __( 'This score is no longer in the score list. Reload the page to carry on.', 'photo-competition-manager' ) );
		}

		if ( ! $this->draft_scores->save( (int) $competition->id, $category, $judge->judge_id(), $image_id, '' === $score ? null : (int) $score ) ) {
			return new WP_Error( 'save_failed', __( 'The score couldn\'t be saved.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Save a judge's critique of one image to their draft ballot, replacing
	 * the one saved for that image before. The image needn't have a score.
	 *
	 * Error codes: critiques_off, voting_closed, already_cast, not_on_ballot,
	 * critique_too_long and save_failed. Saving again may work only after save_failed.
	 *
	 * @since 0.8.0
	 *
	 * @param object      $competition Competition row.
	 * @param string      $category    Category slug.
	 * @param Judge_Voter $judge       Whose draft it is.
	 * @param int         $image_id    The image it's about.
	 * @param string      $critique    The critique, or '' to clear it.
	 * @return true|WP_Error
	 */
	public function save_draft_critique( object $competition, string $category, Judge_Voter $judge, int $image_id, string $critique ) {
		if ( ! Written_Critiques::enabled( $competition ) ) {
			return new WP_Error( 'critiques_off', __( 'This competition doesn\'t ask for critiques.', 'photo-competition-manager' ) );
		}

		$critique = Written_Critiques::clean( $critique );
		$refused  = $this->draft_refusal( $competition, $category, $judge, $image_id )
			?? Written_Critiques::length_error( array( $image_id => $critique ), fn() => $this->image_numbers( $competition, $category ) );
		if ( $refused ) {
			return $refused;
		}

		if ( ! $this->draft_scores->save_critique( (int) $competition->id, $category, $judge->judge_id(), $image_id, $critique ) ) {
			return new WP_Error( 'save_failed', __( 'The critique couldn\'t be saved.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Why nothing about an image can be saved to a judge's draft ballot, if it can't.
	 *
	 * @param object      $competition Competition row.
	 * @param string      $category    Category slug.
	 * @param Judge_Voter $judge       Whose draft it is.
	 * @param int         $image_id    The image.
	 * @return WP_Error|null 'voting_closed', 'already_cast', 'not_on_screen' or 'not_on_ballot', or null.
	 */
	private function draft_refusal( object $competition, string $category, Judge_Voter $judge, int $image_id ): ?WP_Error {
		if ( ! $this->workflow->is_accepting_votes( $competition, $category ) ) {
			return self::voting_closed_error();
		}

		if ( $this->has_cast( $competition, $category, $judge ) ) {
			return new WP_Error( 'already_cast', __( 'You\'ve already submitted your scores for this category.', 'photo-competition-manager' ) );
		}

		if ( Live_Judging::enabled( $competition ) && Live_Judging::image_taking_scores( $competition, $category ) !== $image_id ) {
			return new WP_Error( 'not_on_screen', __( 'That image is no longer on screen.', 'photo-competition-manager' ) );
		}

		if ( ! in_array( $image_id, $this->entry_ids( $competition, $category ), true ) ) {
			return new WP_Error( 'not_on_ballot', __( 'This image is no longer in the category. Reload the page to carry on.', 'photo-competition-manager' ) );
		}

		return null;
	}

	/**
	 * The critiques in a judge's draft ballot, for entries on the ballot,
	 * scored or not.
	 *
	 * @since 0.8.0
	 *
	 * @param object      $competition Competition row.
	 * @param string      $category    Category slug.
	 * @param Judge_Voter $judge       Whose draft it is.
	 * @return array<int, string> Image ID => critique.
	 */
	public function draft_critiques( object $competition, string $category, Judge_Voter $judge ): array {
		return array_filter(
			array_intersect_key(
				$this->draft_scores->critiques( (int) $competition->id, $category, $judge->judge_id() ),
				$this->image_numbers( $competition, $category )
			),
			'strlen'
		);
	}

	/**
	 * The scores in a judge's draft ballot that still apply: for entries on
	 * the ballot, from the score matrix.
	 *
	 * @since 0.8.0
	 *
	 * @param object      $competition Competition row.
	 * @param string      $category    Category slug.
	 * @param Judge_Voter $judge       Whose draft it is.
	 * @return array<int, int> Image ID => score.
	 */
	public function draft( object $competition, string $category, Judge_Voter $judge ): array {
		$drafts = $this->drafts( $competition, $category, $this->entry_ids( $competition, $category ), $judge->judge_id() );

		return $drafts[ $judge->judge_id() ] ?? array();
	}

	/**
	 * How far each judge's draft ballot has got, without its scores.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return array{scored: array<int, int>, total: int} Images scored, by judge ID for judges with a draft, and images on the ballot.
	 */
	public function draft_progress( object $competition, string $category ): array {
		$entries = $this->entry_ids( $competition, $category );

		return array(
			'scored' => array_map( 'count', $this->drafts( $competition, $category, $entries ) ),
			'total'  => count( $entries ),
		);
	}

	/**
	 * Every judge's draft scores that still apply, for adding up a live
	 * judged image's total. Nobody may be shown them.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @param int[]  $entries     IDs of the entries to read scores of, all on the ballot.
	 * @return array<int, array<int, int>> Judge ID => image ID => score.
	 */
	public function draft_scores( object $competition, string $category, array $entries ): array {
		return $this->drafts( $competition, $category, $entries );
	}

	/**
	 * Judges' draft scores that still apply.
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @param int[]  $entries     IDs of the entries on the ballot.
	 * @param int    $judge_id    One judge's only, or 0 for every judge's.
	 * @return array<int, array<int, int>> Judge ID => image ID => score.
	 */
	private function drafts( object $competition, string $category, array $entries, int $judge_id = 0 ): array {
		$entries = array_flip( $entries );
		$allowed = self::allowed_scores( $competition );

		return array_map(
			fn( array $scores ) => array_intersect( array_intersect_key( $scores, $entries ), $allowed ),
			$this->draft_scores->scores_by_judge( (int) $competition->id, $category, $judge_id )
		);
	}
}
