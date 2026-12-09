<?php
/**
 * Finalise entries controller: review a competition's entrants, finalise its
 * entries, and show and print its run order.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Form_Rendering;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * The Finalise entries page. Before finalising it lists the entrants, with
 * a Paid/Unpaid switch when there's an entry fee, and previews the run
 * order; after, it shows the run order with its saved positions. Either way
 * the run order prints one category to a page, for sorting prints.
 *
 * @since 0.7.0
 */
class Finalise_Entries_Controller {

	use Form_Rendering;

	/**
	 * The admin page's slug.
	 */
	const PAGE = 'photo-competition-manager-finalise';

	private const GROUP = 'photo_competition_finalise';

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images;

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
	 * Constructor.
	 *
	 * @param Competitions_Repository $competitions Competitions repository.
	 */
	public function __construct( Competitions_Repository $competitions ) {
		$this->competitions = $competitions;
		$this->images       = new Images_Repository();
		$this->members      = new Members_Repository();
		$this->workflow     = new Competition_Workflow( $competitions, $this->images );
	}

	/**
	 * Register hooks for this controller.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

	/**
	 * The page's address for a competition.
	 *
	 * @param int $competition_id Competition ID.
	 * @return string
	 */
	public static function url( int $competition_id ): string {
		return add_query_arg(
			array(
				'page'        => self::PAGE,
				'competition' => $competition_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Handle the page's posted actions: finalise, undo, and Paid/Unpaid.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) || ! isset( $_POST['photo_competition_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routing only; each action checks its nonce.
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['photo_competition_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routing only; each action checks its nonce.
		if ( ! in_array( $action, array( 'finalise_entries', 'undo_finalise', 'finalise_set_paid' ), true ) ) {
			return;
		}

		$competition_id = absint( $this->get_post_string( 'competition_id' ) );
		check_admin_referer( 'photo_comp_finalise_' . $competition_id, 'photo_comp_finalise_nonce' );

		$back = self::url( $competition_id );

		if ( 'finalise_entries' === $action ) {
			$this->notice_and_redirect( self::GROUP, $this->workflow->finalise_entries( $competition_id ), 'entries_finalised', __( 'Entries finalised. The run order below won\'t change.', 'photo-competition-manager' ), $back );
		}

		if ( 'undo_finalise' === $action ) {
			$this->notice_and_redirect( self::GROUP, $this->workflow->undo_finalise( $competition_id ), 'finalise_undone', __( 'Finalising undone. Run positions can change again, so check any numbers written on prints.', 'photo-competition-manager' ), $back );
		}

		$competition = $this->competitions->find( $competition_id );
		$result      = $competition
			? ( new Competition_Entry( $this->competitions, $this->members ) )->set_paid( $competition, absint( $this->get_post_string( 'member_id' ) ), '1' === $this->get_post_string( 'paid' ) )
			: new \WP_Error( 'competition_not_found', __( 'Competition not found.', 'photo-competition-manager' ) );

		$this->notice_and_redirect( self::GROUP, $result, 'entrant_paid_updated', __( 'Payment status saved.', 'photo-competition-manager' ), $back );
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading query vars to render the page.
		$competition_id = isset( $_GET['competition'] ) ? absint( wp_unslash( $_GET['competition'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading query vars to render the page.
		$filter = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : '';
		// Opened from the menu, it shows the competition the other screens open on.
		$competition = $competition_id ? $this->competitions->find( $competition_id, true ) : $this->competitions->find_current_or_latest_opened();

		wp_enqueue_style( 'photo-competition-manager-admin-finalise', PHOTO_COMPETITION_MANAGER_URL . 'assets/css/admin-finalise.css', array(), PHOTO_COMPETITION_MANAGER_VERSION );

		settings_errors( self::GROUP );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_template( 'admin/finalise/finalise-screen.php', $competition ? $this->screen_data( $competition, $filter ) : array( 'competition' => null ) );
	}

	/**
	 * Everything the page shows for a competition.
	 *
	 * @param object $competition Competition row.
	 * @param string $filter      Category slug to show alone, or '' for all.
	 * @return array<string, mixed>
	 */
	private function screen_data( object $competition, string $filter ): array {
		$id               = (int) $competition->id;
		$finalised        = $this->workflow->is_finalised( $competition );
		$categories       = Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) );
		$slugs            = wp_list_pluck( $categories, 'slug' );
		$filter           = in_array( $filter, $slugs, true ) ? $filter : '';
		$entered          = $this->images->find_entered( $id );
		$members          = $this->members->find_many( array_map( 'intval', array_column( $entered, 'member_id' ) ) );
		$can_undo         = $this->workflow->can_undo_finalise( $competition );
		$entrants         = $this->entrant_rows( $competition, $entered, $members, $categories );
		$left_out         = array_values( array_filter( $entrants, fn( $row ) => $row['left_out'] ) );
		$left_out_entries = array_sum( array_map( fn( $row ) => array_sum( $row['counts'] ), $left_out ) );

		return array(
			'competition'      => $competition,
			'title'            => ( new Competition_Labels() )->title_for_everyone( $competition ),
			'uploads_closed'   => $this->workflow->uploads_closed( $competition ),
			'finalised'        => $finalised,
			'can_finalise'     => $this->workflow->can_finalise_entries( $competition ),
			'can_undo'         => true === $can_undo,
			'has_fee'          => Competition_Entry::has_fee( $competition ),
			'entrants'         => $entrants,
			'judged_entries'   => count( $entered ) - $left_out_entries,
			'judged_entrants'  => count( $entrants ) - count( $left_out ),
			'left_out'         => $left_out,
			'left_out_entries' => $left_out_entries,
			'categories'       => $categories,
			'filter'           => $filter,
			'run'              => $this->run_sections( $competition, $categories, $filter, $members ),
			'page'             => self::PAGE,
			'nonce_action'     => 'photo_comp_finalise_' . $id,
			'action_url'       => self::url( $id ),
		);
	}

	/**
	 * One row per entrant with entered entries, in name order. An entrant is
	 * left out once finalising left them out, or before then while the
	 * competition leaves unpaid entrants out and they're unpaid.
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, object> $entered     The competition's entered entries.
	 * @param array<int, object> $members     Members by ID.
	 * @param array<int, array>  $categories  The competition's categories.
	 * @return array<int, array<string, mixed>>
	 */
	private function entrant_rows( object $competition, array $entered, array $members, array $categories ): array {
		$unpaid = array_flip( ( new Competition_Entry( $this->competitions, $this->members ) )->unpaid_member_ids( $competition ) );
		// Only a listed entrant has a payment to switch.
		$listed   = Competition_Entry::has_fee( $competition ) ? array_flip( ( new Entrants_Repository() )->member_ids( (int) $competition->id ) ) : array();
		$labels   = new Competition_Labels();
		$left_out = $this->workflow->is_finalised( $competition )
			? array_flip( $this->workflow->left_out_at_finalising( $competition ) )
			: ( $this->workflow->leaves_out_unpaid( $competition ) ? $unpaid : array() );
		$rows     = array();

		foreach ( $entered as $entry ) {
			$member_id = (int) $entry->member_id;
			if ( ! isset( $rows[ $member_id ] ) ) {
				$member             = $members[ $member_id ] ?? null;
				$rows[ $member_id ] = array(
					'member_id'  => $member_id,
					'name'       => $member ? (string) $member->name : __( 'Former member', 'photo-competition-manager' ),
					'grade'      => $member ? $labels->admin_grade_label( $competition, (string) $member->grade ) : '',
					'counts'     => array_fill_keys( wp_list_pluck( $categories, 'slug' ), 0 ),
					'can_toggle' => isset( $listed[ $member_id ] ),
					'paid'       => ! isset( $unpaid[ $member_id ] ),
					'left_out'   => isset( $left_out[ $member_id ] ),
				);
			}
			++$rows[ $member_id ]['counts'][ (string) $entry->category ];
		}

		usort( $rows, fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );

		return $rows;
	}

	/**
	 * Each category's run: its entries in run order, with a gap row for a
	 * saved position whose entry is no longer judged.
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, array>  $categories  The competition's categories.
	 * @param string             $filter      Category slug to show alone, or ''.
	 * @param array<int, object> $members     Members by ID.
	 * @return array<int, array{label: string, rows: array<int, array<string, mixed>>}>
	 */
	private function run_sections( object $competition, array $categories, string $filter, array $members ): array {
		$entries  = new Entries( $this->competitions, $this->images, $this->members );
		$labels   = new Competition_Labels();
		$sections = array();

		foreach ( $categories as $category ) {
			$slug = (string) $category['slug'];
			if ( '' !== $filter && $filter !== $slug ) {
				continue;
			}

			$run    = $this->workflow->in_run( $competition, $slug );
			$in_run = array_column( $run, null, 'run_position' );
			$saved  = array_flip( $this->workflow->run_positions( $competition, $slug ) );
			$rows   = array();
			$length = $this->workflow->run_length( $competition, $slug, $run );
			for ( $position = 1; $position <= $length; $position++ ) {
				$entry = $in_run[ $position ] ?? null;
				if ( $entry ) {
					$urls   = $entries->urls( $competition, $entry );
					$rows[] = array(
						'position' => $position,
						'number'   => (int) $entry->random_number,
						'thumb'    => '' !== $urls['thumb'] ? $urls['thumb'] : $urls['full'],
						'by'       => $labels->entry_by( $competition, $entry, $members[ (int) $entry->member_id ] ?? null ),
						'gap'      => '',
					);
					continue;
				}

				// A removed entry just leaves its number out; one still on file was disqualified.
				$left_out = isset( $saved[ $position ] ) ? $this->images->find( $saved[ $position ] ) : null;
				if ( $left_out ) {
					$rows[] = array(
						'position' => $position,
						'number'   => 0,
						'thumb'    => '',
						'by'       => '',
						'gap'      => __( 'disqualified', 'photo-competition-manager' ),
					);
				}
			}

			$sections[] = array(
				'label' => (string) $category['label'],
				'rows'  => $rows,
			);
		}

		return $sections;
	}
}
