<?php
/**
 * Logs controller for admin interface.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Current_Plugin_Page;
use PhotoCompetitionManager\Admin\Traits\Date_Formatting;
use PhotoCompetitionManager\Admin\Traits\Form_Rendering;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Service\Competition_Labels;
use PhotoCompetitionManager\Service\Log_Retention;
use function PhotoCompetitionManager\Support\sanitize_csv_row;

/**
 * Manage logs dashboard page.
 *
 * @since 0.1.0
 */
class Logs_Controller {

	use Current_Plugin_Page;
	use Date_Formatting;
	use Form_Rendering;

	/**
	 * Logs repository.
	 *
	 * @var Logs_Repository
	 */
	private $logs;

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Competition names, shared by the filter and the table so each is worked out once.
	 *
	 * @var Competition_Labels
	 */
	private $labels;

	/**
	 * Constructor.
	 *
	 * @param Logs_Repository         $logs         Logs repository.
	 * @param Competitions_Repository $competitions Competitions repository.
	 */
	public function __construct(
		Logs_Repository $logs,
		Competitions_Repository $competitions
	) {
		$this->logs         = $logs;
		$this->competitions = $competitions;
		$this->labels       = new Competition_Labels();
	}

	/**
	 * Register hooks for this controller.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue scripts for logs page.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_scripts( string $hook_suffix ): void {
		// Only load on logs page.
		if ( ! self::is_page_hook( $hook_suffix, 'photo-competition-manager-logs' ) ) {
			return;
		}

		// Enqueue a dummy script handle to attach inline script to.
		wp_register_script( 'photo-comp-logs-metadata-toggle', '', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );
		wp_enqueue_script( 'photo-comp-logs-metadata-toggle' );

		$inline_script = "
		document.addEventListener('DOMContentLoaded', function() {
			var toggles = document.querySelectorAll('.log-metadata-toggle');
			toggles.forEach(function(toggle) {
				toggle.addEventListener('click', function() {
					var logId = this.getAttribute('data-log-id');
					var metadataRow = document.getElementById('log-metadata-row-' + logId);
					if (metadataRow) {
						if (metadataRow.style.display === 'none') {
							metadataRow.style.display = '';
							this.textContent = '" . esc_js( __( 'Hide', 'photo-competition-manager' ) ) . "';
						} else {
							metadataRow.style.display = 'none';
							this.textContent = '" . esc_js( __( 'View', 'photo-competition-manager' ) ) . "';
						}
					}
				});
			});
		});
		";

		wp_add_inline_script( 'photo-comp-logs-metadata-toggle', $inline_script );
	}

	/**
	 * Handle admin post actions.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			return;
		}

		$action = '';

		if ( isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$action = sanitize_key( wp_unslash( $_GET['action'] ) );
		}

		if ( 'export_logs_csv' === $action ) {
			check_admin_referer( 'photo_competition_export_logs' );

			$this->export_logs_csv();
			exit;
		}
	}

	/**
	 * Render logs page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		// Get filter parameters.
		$competition_id = isset( $_GET['competition'] ) ? absint( wp_unslash( $_GET['competition'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_category = isset( $_GET['event_category'] ) ? sanitize_key( wp_unslash( $_GET['event_category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_type     = isset( $_GET['event_type'] ) ? sanitize_key( wp_unslash( $_GET['event_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_from      = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_to        = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_page   = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Build filters array.
		$filters = array();

		if ( $competition_id > 0 ) {
			$filters['competition_id'] = $competition_id;
		}

		if ( ! empty( $event_category ) ) {
			$filters['event_category'] = $event_category;
		}

		if ( ! empty( $event_type ) ) {
			$filters['event_type'] = $event_type;
		}

		if ( ! empty( $date_from ) ) {
			$filters['date_from'] = $date_from . ' 00:00:00';
		}

		if ( ! empty( $date_to ) ) {
			$filters['date_to'] = $date_to . ' 23:59:59';
		}

		// Pagination.
		$per_page = 50;
		$offset   = ( $current_page - 1 ) * $per_page;

		// Fetch logs.
		$logs        = $this->logs->paginate( $per_page, $offset, $filters );
		$total_logs  = $this->logs->count( $filters );
		$total_pages = ceil( $total_logs / $per_page );

		// Every competition, archived ones included: logs outlive the archiving.
		$competitions = $this->competitions->all_with_archived();

		// Get distinct categories and types for filters.
		$event_categories = $this->logs->get_event_categories();
		$event_types      = $this->logs->get_event_types();

		$this->render_logs_page( $logs, $competitions, $event_categories, $event_types, $filters, $current_page, $total_pages, $total_logs );
	}

	/**
	 * Render logs page UI.
	 *
	 * @param array<int, object> $logs             Log entries.
	 * @param array<int, object> $competitions     All competitions.
	 * @param array<int, string> $event_categories Event categories.
	 * @param array<int, string> $event_types      Event types.
	 * @param array              $filters          Active filters.
	 * @param int                $current_page     Current page number.
	 * @param int                $total_pages      Total pages.
	 * @param int                $total_logs       Total logs count.
	 * @return void
	 */
	private function render_logs_page(
		array $logs,
		array $competitions,
		array $event_categories,
		array $event_types,
		array $filters,
		int $current_page,
		int $total_pages,
		int $total_logs
	): void {
		echo '<div class="wrap photo-competition-manager-logs">';
		echo '<h1>' . esc_html__( 'Competition Logs', 'photo-competition-manager' ) . '</h1>';

		$retention = $this->render_template(
			'admin/logs/retention.php',
			array(
				'months'       => Log_Retention::months(),
				'settings_url' => $this->settings_url() . '#log-retention',
			)
		);
		echo $retention; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

		// Filters form.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_filters( $competitions, $event_categories, $event_types, $filters );

		// Log count.
		echo '<p class="log-count" style="margin: 20px 0;">';
		printf(
			/* translators: %s: Number of logs */
			esc_html__( 'Showing %s log entries', 'photo-competition-manager' ),
			'<strong>' . esc_html( number_format( $total_logs ) ) . '</strong>'
		);
		echo '</p>';

		// Export button.
		if ( ! empty( $logs ) ) {
			$export_url = wp_nonce_url(
				add_query_arg(
					array_merge(
						array(
							'page'   => 'photo-competition-manager-logs',
							'action' => 'export_logs_csv',
						),
						array_filter(
							array(
								'competition'    => $filters['competition_id'] ?? '',
								'event_category' => $filters['event_category'] ?? '',
								'event_type'     => $filters['event_type'] ?? '',
								'date_from'      => isset( $filters['date_from'] ) ? gmdate( 'Y-m-d', strtotime( $filters['date_from'] ) ) : '',
								'date_to'        => isset( $filters['date_to'] ) ? gmdate( 'Y-m-d', strtotime( $filters['date_to'] ) ) : '',
							)
						)
					),
					admin_url( 'admin.php' )
				),
				'photo_competition_export_logs'
			);

			echo '<a href="' . esc_url( $export_url ) . '" class="button" style="margin-bottom: 20px;">';
			echo '<span class="dashicons dashicons-download" style="vertical-align: middle;"></span> ';
			echo esc_html__( 'Export to CSV', 'photo-competition-manager' );
			echo '</a>';
		}

		// Logs table.
		if ( empty( $logs ) ) {
			echo '<p>' . esc_html__( 'No log entries found.', 'photo-competition-manager' ) . '</p>';
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_logs_table( $logs, $competitions );
		}

		// Pagination.
		if ( $total_pages > 1 ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
			echo $this->render_pagination( $current_page, $total_pages, $filters );
		}

		echo '</div>';
	}

	/**
	 * Render filters form.
	 *
	 * @param array<int, object> $competitions     All competitions.
	 * @param array<int, string> $event_categories Event categories.
	 * @param array<int, string> $event_types      Event types.
	 * @param array              $filters          Active filters.
	 * @return string
	 */
	private function render_filters( array $competitions, array $event_categories, array $event_types, array $filters ): string {
		$selected_competition = $filters['competition_id'] ?? 0;
		$selected_category    = $filters['event_category'] ?? '';
		$selected_type        = $filters['event_type'] ?? '';
		$date_from            = isset( $filters['date_from'] ) ? gmdate( 'Y-m-d', strtotime( $filters['date_from'] ) ) : '';
		$date_to              = isset( $filters['date_to'] ) ? gmdate( 'Y-m-d', strtotime( $filters['date_to'] ) ) : '';

		$competition_options = array();
		foreach ( $competitions as $competition ) {
			$competition_options[] = array(
				'value' => (int) $competition->id,
				'label' => $this->labels->picker_title( $competition ),
			);
		}

		$category_options = array();
		foreach ( $event_categories as $category ) {
			$category_options[] = array(
				'value' => $category,
				'label' => $this->get_category_label( $category ),
			);
		}

		$type_options = array();
		foreach ( $event_types as $type ) {
			$type_options[] = array(
				'value' => $type,
				'label' => $this->get_type_label( $type ),
			);
		}

		return $this->render_template(
			'admin/logs/filters.php',
			array(
				'competitions'         => $competition_options,
				'event_categories'     => $category_options,
				'event_types'          => $type_options,
				'selected_competition' => $selected_competition,
				'selected_category'    => $selected_category,
				'selected_type'        => $selected_type,
				'date_from'            => $date_from,
				'date_to'              => $date_to,
			)
		);
	}

	/**
	 * Render logs table.
	 *
	 * @param array<int, object> $logs         Log entries.
	 * @param array<int, object> $competitions All competitions.
	 * @return string
	 */
	private function render_logs_table( array $logs, array $competitions ): string {
		$titles = $this->competition_titles( $competitions );

		// Pre-format each row so the partial only reads $data; helper calls
		// live here, where $this is unambiguous.
		$rows = array();
		foreach ( $logs as $log ) {
			$rows[] = (object) array(
				'id'                 => $log->id,
				'formatted_datetime' => $this->format_datetime( $log->created_at ),
				'category_icon'      => $this->get_category_icon( $log->event_category ),
				'category_label'     => $this->get_category_label( $log->event_category ),
				'description'        => $log->description,
				'actor_name'         => $log->actor_name,
				'competition_title'  => $this->competition_title( $log, $titles ),
				'metadata'           => $log->metadata,
			);
		}

		return $this->render_template(
			'admin/logs/logs-table.php',
			array(
				'logs' => $rows,
			)
		);
	}

	/**
	 * Render pagination.
	 *
	 * @param int   $current_page Current page number.
	 * @param int   $total_pages  Total pages.
	 * @param array $filters      Active filters.
	 * @return string
	 */
	private function render_pagination( int $current_page, int $total_pages, array $filters ): string {
		$base_url = add_query_arg(
			array_merge(
				array( 'page' => 'photo-competition-manager-logs' ),
				array_filter(
					array(
						'competition'    => $filters['competition_id'] ?? '',
						'event_category' => $filters['event_category'] ?? '',
						'event_type'     => $filters['event_type'] ?? '',
						'date_from'      => isset( $filters['date_from'] ) ? gmdate( 'Y-m-d', strtotime( $filters['date_from'] ) ) : '',
						'date_to'        => isset( $filters['date_to'] ) ? gmdate( 'Y-m-d', strtotime( $filters['date_to'] ) ) : '',
					)
				)
			),
			admin_url( 'admin.php' )
		);

		return $this->render_template(
			'admin/shared/pagination.php',
			array(
				'current_page' => $current_page,
				'total_pages'  => $total_pages,
				'base_url'     => $base_url,
			)
		);
	}

	/**
	 * Export logs to CSV.
	 *
	 * @return void
	 */
	private function export_logs_csv(): void {
		// Get filter parameters (same as render method).
		$competition_id = isset( $_GET['competition'] ) ? absint( wp_unslash( $_GET['competition'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_category = isset( $_GET['event_category'] ) ? sanitize_key( wp_unslash( $_GET['event_category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_type     = isset( $_GET['event_type'] ) ? sanitize_key( wp_unslash( $_GET['event_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_from      = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_to        = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Build filters array.
		$filters = array();

		if ( $competition_id > 0 ) {
			$filters['competition_id'] = $competition_id;
		}

		if ( ! empty( $event_category ) ) {
			$filters['event_category'] = $event_category;
		}

		if ( ! empty( $event_type ) ) {
			$filters['event_type'] = $event_type;
		}

		if ( ! empty( $date_from ) ) {
			$filters['date_from'] = $date_from . ' 00:00:00';
		}

		if ( ! empty( $date_to ) ) {
			$filters['date_to'] = $date_to . ' 23:59:59';
		}

		// Fetch all logs with filters (no pagination for export).
		$logs = $this->logs->paginate( 10000, 0, $filters );

		// Set headers for CSV download.
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=competition-logs-' . gmdate( 'Y-m-d-H-i-s' ) . '.csv' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Open output stream.
		$output = fopen( 'php://output', 'w' );

		// Write BOM for proper UTF-8 encoding in Excel.
		fprintf( $output, "\xEF\xBB\xBF" );

		foreach ( $this->csv_rows( $logs ) as $row ) {
			fputcsv( $output, sanitize_csv_row( $row ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $output );
	}

	/**
	 * The logs CSV's rows, headings first.
	 *
	 * @since 0.8.0
	 *
	 * @param array<int, object> $logs Log entries.
	 * @return array<int, array<int, string>>
	 */
	public function csv_rows( array $logs ): array {
		$titles = $this->competition_titles( $this->competitions->all_with_archived() );

		$rows = array(
			array(
				__( 'Date/Time', 'photo-competition-manager' ),
				__( 'Category', 'photo-competition-manager' ),
				__( 'Event Type', 'photo-competition-manager' ),
				__( 'Description', 'photo-competition-manager' ),
				__( 'Actor Type', 'photo-competition-manager' ),
				__( 'Actor Name', 'photo-competition-manager' ),
				__( 'Competition', 'photo-competition-manager' ),
				__( 'Metadata', 'photo-competition-manager' ),
			),
		);

		foreach ( $logs as $log ) {
			$rows[] = array(
				$log->created_at,
				$this->get_category_label( $log->event_category ),
				$log->event_type,
				$log->description,
				$log->actor_type,
				$log->actor_name,
				$this->competition_title( $log, $titles ),
				$log->metadata ?? '',
			);
		}

		return $rows;
	}

	/**
	 * Competition titles by competition ID.
	 *
	 * @param array<int, object> $competitions Competition rows.
	 * @return array<int, string>
	 */
	private function competition_titles( array $competitions ): array {
		$titles = array();
		foreach ( $competitions as $competition ) {
			$titles[ (int) $competition->id ] = $this->labels->title_for_everyone( $competition );
		}

		return $titles;
	}

	/**
	 * What a log entry shows as its competition: "Unknown" once the competition is deleted.
	 *
	 * @param object             $log    Log entry.
	 * @param array<int, string> $titles Titles of every competition, by ID.
	 * @return string
	 */
	private function competition_title( object $log, array $titles ): string {
		if ( ! $log->competition_id ) {
			return __( 'Global', 'photo-competition-manager' );
		}

		return $titles[ (int) $log->competition_id ] ?? __( 'Unknown', 'photo-competition-manager' );
	}

	/**
	 * Get human-readable category label.
	 *
	 * @param string $category Category key.
	 * @return string
	 */
	private function get_category_label( string $category ): string {
		$labels = array(
			'email'       => __( 'Email', 'photo-competition-manager' ),
			'voting'      => __( 'Voting', 'photo-competition-manager' ),
			'upload'      => __( 'Upload', 'photo-competition-manager' ),
			'competition' => __( 'Competition', 'photo-competition-manager' ),
			'settings'    => __( 'Settings', 'photo-competition-manager' ),
		);

		return $labels[ $category ] ?? $category;
	}

	/**
	 * Get human-readable type label.
	 *
	 * @param string $type Type key.
	 * @return string
	 */
	private function get_type_label( string $type ): string {
		return str_replace( '_', ' ', ucwords( $type, '_' ) );
	}

	/**
	 * Get dashicon for category.
	 *
	 * @param string $category Category key.
	 * @return string
	 */
	private function get_category_icon( string $category ): string {
		$icons = array(
			'email'       => 'dashicons-email',
			'voting'      => 'dashicons-yes',
			'upload'      => 'dashicons-upload',
			'competition' => 'dashicons-awards',
			'settings'    => 'dashicons-admin-settings',
		);

		return $icons[ $category ] ?? 'dashicons-admin-generic';
	}
}
