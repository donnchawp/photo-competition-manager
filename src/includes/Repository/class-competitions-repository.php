<?php
/**
 * Repository for competitions.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

use function PhotoCompetitionManager\Support\format_slug;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Repository for competitions.
 *
 * @package PhotoCompetitionManager\Repository
 */
class Competitions_Repository extends Abstract_Repository {

	/**
	 * Fetch competitions, newest first by creation date.
	 *
	 * @since 0.8.0 Added $offset.
	 *
	 * @param int  $limit Number of records to return.
	 * @param bool $include_archived Whether to include archived records.
	 * @param bool $only_archived Whether to return only archived records.
	 * @param int  $offset Number of records to skip.
	 * @return array<int, object>
	 */
	public function all( int $limit = 20, bool $include_archived = false, bool $only_archived = false, int $offset = 0 ): array {
		global $wpdb;

		if ( $only_archived ) {
			$conditions = 'deleted_at IS NOT NULL';
		} elseif ( $include_archived ) {
			$conditions = '1=1';
		} else {
			$conditions = 'deleted_at IS NULL';
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $conditions is a hardcoded string.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $conditions . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', $this->table(), $limit, $offset ) );
	}

	/**
	 * Fetch every competition, archived ones included, newest first.
	 *
	 * @since 0.8.0
	 *
	 * @return array<int, object>
	 */
	public function all_with_archived(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC', $this->table() ) );
	}

	/**
	 * Fetch open competitions, newest first.
	 *
	 * @since 0.3.0
	 *
	 * @return array<int, object>
	 */
	public function all_open(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- open_condition() is prepared.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $this->open_condition() . ' ORDER BY created_at DESC', $this->table() ) );
	}

	/**
	 * Fetch competitions that haven't closed: open or scheduled, and not
	 * archived. Matches Competition_Workflow::has_closed() being false.
	 *
	 * @since 0.5.0
	 *
	 * @return array<int, object>
	 */
	public function all_unclosed(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- unclosed_condition() is prepared.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $this->unclosed_condition() . ' ORDER BY created_at DESC', $this->table() ) );
	}

	/**
	 * Fetch competitions that haven't closed, the soonest to open first.
	 *
	 * @since 0.7.0
	 *
	 * @return array<int, object>
	 */
	public function all_unclosed_by_open_date(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- unclosed_condition() is prepared.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $this->unclosed_condition() . ' ORDER BY open_date ASC, created_at DESC', $this->table() ) );
	}

	/**
	 * WHERE clause for competitions that haven't closed: not archived, and
	 * no close date or one still to come.
	 *
	 * @since 0.5.0
	 *
	 * @return string Prepared SQL condition.
	 */
	private function unclosed_condition(): string {
		global $wpdb;

		return $wpdb->prepare( 'deleted_at IS NULL AND (close_date IS NULL OR close_date > %s)', utc_time() );
	}

	/**
	 * WHERE clause for competitions open now: not archived, and
	 * open_date <= now < close_date. Matches Competition_Workflow::is_open().
	 *
	 * @since 0.3.0
	 *
	 * @return string Prepared SQL condition.
	 */
	private function open_condition(): string {
		global $wpdb;

		return $this->unclosed_condition() . $wpdb->prepare( ' AND (open_date IS NULL OR open_date <= %s)', utc_time() );
	}

	/**
	 * Count competitions.
	 *
	 * @param bool $only_archived Whether to count only archived records.
	 * @return int
	 */
	public function count( bool $only_archived = false ): int {
		global $wpdb;

		$condition = $only_archived ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $condition is a hardcoded string.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $condition", $this->table() ) );
	}

	/**
	 * Locate a competition by ID.
	 *
	 * @param int  $id Competition ID.
	 * @param bool $include_archived Whether to include archived competitions.
	 * @return object|null
	 */
	public function find( int $id, bool $include_archived = false ) {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$conditions = '';

		if ( ! $include_archived ) {
			$conditions .= ' AND deleted_at IS NULL';
		}

		// phpcs:disable WordPress.DB.PreparedSQL,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $conditions is a hardcoded string.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM %i WHERE id = %d{$conditions}",
				$this->table(),
				$id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL,PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Locate a competition by slug.
	 *
	 * @param string $slug Competition slug.
	 * @param bool   $include_archived Whether to include archived competitions.
	 * @return object|null
	 */
	public function find_by_slug( string $slug, bool $include_archived = false ) {
		global $wpdb;

		if ( empty( $slug ) ) {
			return null;
		}

		$conditions = '';
		if ( ! $include_archived ) {
			$conditions .= ' AND deleted_at IS NULL';
		}

		// phpcs:disable WordPress.DB.PreparedSQL,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $conditions is a hardcoded string.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM %i WHERE slug = %s{$conditions}",
				$this->table(),
				$slug
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL,PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Find the current active competition.
	 *
	 * Returns a competition whose open date has started, close date has not arrived,
	 * and that has not been archived.
	 *
	 * @return object|null
	 */
	public function find_current_active() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- open_condition() is prepared.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $this->open_condition() . ' ORDER BY open_date DESC, created_at DESC LIMIT 1', $this->table() ) );
	}

	/**
	 * Fetch unarchived competitions, the one that opened last first.
	 *
	 * A competition without an open date opened when it was created.
	 *
	 * @since 0.4.0
	 *
	 * @return array<int, object>
	 */
	public function all_by_opening(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE deleted_at IS NULL ORDER BY COALESCE(open_date, created_at) DESC, created_at DESC', $this->table() ) );
	}

	/**
	 * Find the competition that opened most recently.
	 *
	 * Competitions that haven't opened yet are left out, so next month's
	 * competition, created early, doesn't win before it opens. A competition
	 * without an open date opened when it was created. Archived competitions
	 * are ignored.
	 *
	 * @since 0.3.0
	 *
	 * @return object|null
	 */
	public function find_latest_opened() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE deleted_at IS NULL AND COALESCE(open_date, created_at) <= %s ORDER BY COALESCE(open_date, created_at) DESC, created_at DESC LIMIT 1', $this->table(), utc_time() ) );
	}

	/**
	 * Find the competition an admin screen opens on by default.
	 *
	 * That's the current competition, or, between competitions, the one that
	 * opened most recently.
	 *
	 * @since 0.3.0
	 *
	 * @return object|null
	 */
	public function find_current_or_latest_opened() {
		return $this->find_current_active() ?? $this->find_latest_opened();
	}

	/**
	 * Find a competition whose dates overlap the given range.
	 *
	 * Only one competition may be open at a time from now on, so only the
	 * part of the range from now onwards is checked: competitions whose
	 * dates overlapped in the past don't block each other. A missing open
	 * date means the range starts now; a missing close date means it never
	 * ends, so a competition with no close date overlaps everything after it
	 * opens. A range that starts at the moment another closes does not
	 * overlap it, the same rule Competition_Workflow::is_open() uses.
	 * Archived competitions are ignored.
	 *
	 * @since 0.3.0
	 *
	 * @param string|null $open_date  Open date of the range, or null for now.
	 * @param string|null $close_date Close date of the range, or null for unbounded.
	 * @param int         $exclude_id Competition to leave out, e.g. the one being edited.
	 * @return object|null The first overlapping competition, or null.
	 */
	public function find_overlapping( ?string $open_date, ?string $close_date, int $exclude_id = 0 ) {
		global $wpdb;

		$now        = utc_time();
		$open_date  = max( $this->normalize_date( $open_date ) ?? $now, $now );
		$close_date = $this->normalize_date( $close_date );

		if ( null !== $close_date && $close_date <= $open_date ) {
			return null;
		}

		$conditions = 'deleted_at IS NULL AND id <> %d AND (close_date IS NULL OR close_date > %s)';
		$args       = array( $this->table(), $exclude_id, $open_date );

		if ( null !== $close_date ) {
			$conditions .= ' AND (open_date IS NULL OR open_date < %s)';
			$args[]      = $close_date;
		}

		// phpcs:disable WordPress.DB.PreparedSQL
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $conditions only holds literal SQL and placeholders.
		return $wpdb->get_row(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT * FROM %i WHERE ' . $conditions . ' ORDER BY created_at DESC LIMIT 1', ...$args )
		);
		// phpcs:enable WordPress.DB.PreparedSQL
	}

	/**
	 * Build the error returned when a range overlaps another competition.
	 *
	 * @since 0.3.0
	 *
	 * @param string|null $open_date  Open date of the range, or null for now.
	 * @param string|null $close_date Close date of the range, or null for unbounded.
	 * @param int         $exclude_id Competition to leave out, e.g. the one being saved.
	 * @return WP_Error|null Error carrying the other competition as 'competition' data, or null.
	 *                       The message names it by its raw title; the admin screen relabels it.
	 */
	private function overlap_error( ?string $open_date, ?string $close_date, int $exclude_id = 0 ): ?WP_Error {
		$other = $this->find_overlapping( $open_date, $close_date, $exclude_id );

		if ( ! $other ) {
			return null;
		}

		return new WP_Error(
			'competition_overlap',
			sprintf(
				/* translators: %s: title of the overlapping competition */
				__( 'These dates overlap %s, and only one competition can be open at a time. Change its dates or close it first.', 'photo-competition-manager' ),
				$other->title
			),
			array( 'competition' => $other )
		);
	}

	/**
	 * Build the error returned when a competition would close on or before it opens.
	 *
	 * Such a competition goes straight from Scheduled to Closed, so it never
	 * takes uploads or votes. A missing date can't be out of order.
	 *
	 * @since 0.8.0
	 *
	 * @param string|null $open_date  Normalised open date, or null.
	 * @param string|null $close_date Normalised close date, or null.
	 * @return WP_Error|null
	 */
	private function dates_error( ?string $open_date, ?string $close_date ): ?WP_Error {
		if ( null === $open_date || null === $close_date || $close_date > $open_date ) {
			return null;
		}

		return new WP_Error( 'invalid_dates', __( 'The close date must be after the open date.', 'photo-competition-manager' ) );
	}

	/**
	 * Create a competition.
	 *
	 * Refuses a close date on or before the open date with an 'invalid_dates'
	 * error, dates that overlap another competition with a
	 * 'competition_overlap' error, and a missing type with 'invalid_type'.
	 *
	 * @since 0.4.0 Needs a `type_id`, and takes an `entry_mode` ('all' or 'selected', default 'all').
	 * @since 0.6.0 Takes `entry_fee`, `payment_instructions`, `registration_open` and `registration_closes`.
	 * @since 0.8.0 Refuses a close date on or before the open date.
	 *
	 * @param array<string, mixed> $data Competition data.
	 * @return int|WP_Error
	 */
	public function create( array $data ) {
		global $wpdb;

		$type_id = isset( $data['type_id'] ) ? (int) $data['type_id'] : 0;

		if ( ! ( new Competition_Types_Repository() )->find( $type_id ) ) {
			return $this->invalid_type();
		}

		$entry_mode = $this->entry_mode( $data['entry_mode'] ?? 'all' );

		$title = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';

		if ( '' === $title ) {
			return new WP_Error( 'invalid_title', __( 'Competition title is required.', 'photo-competition-manager' ) );
		}

		$slug = isset( $data['slug'] ) && '' !== trim( (string) $data['slug'] )
			? sanitize_title( $data['slug'] )
			: format_slug( $title );

		if ( $this->slug_exists( $slug ) ) {
			return new WP_Error( 'duplicate_slug', __( 'A competition with this slug already exists.', 'photo-competition-manager' ) );
		}

		$open_date  = $this->normalize_date( $data['open_date'] ?? null );
		$close_date = $this->normalize_date( $data['close_date'] ?? null );
		$dates      = $this->dates_error( $open_date, $close_date ) ?? $this->overlap_error( $open_date, $close_date );

		if ( $dates ) {
			return $dates;
		}

		$now = utc_time();

		$payload = array(
			'title'                => $title,
			'slug'                 => $slug,
			'open_date'            => $open_date,
			'close_date'           => $close_date,
			'settings'             => isset( $data['settings'] ) ? wp_json_encode( $data['settings'] ) : null,
			'share_hash'           => isset( $data['share_hash'] ) ? sanitize_text_field( (string) $data['share_hash'] ) : '',
			'type_id'              => $type_id,
			'entry_mode'           => $entry_mode,
			'entry_fee'            => self::entry_fee( $data['entry_fee'] ?? '' ),
			'payment_instructions' => self::payment_instructions( $data['payment_instructions'] ?? '' ),
			'registration_open'    => empty( $data['registration_open'] ) ? 0 : 1,
			'registration_closes'  => $this->normalize_date( $data['registration_closes'] ?? null ),
			'created_at'           => $now,
			'updated_at'           => $now,
		);

		$format = array(
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%d',
			'%s',
			'%s',
			'%s',
			'%d',
			'%s',
			'%s',
			'%s',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert( $this->table(), $payload, $format );

		if ( false === $inserted ) {
			return new WP_Error( 'db_insert_failed', __( 'Could not create competition.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a competition.
	 *
	 * When the dates change, refuses a close date on or before the open date
	 * with 'invalid_dates', comparing a date sent alone with the other one
	 * saved, and dates that overlap another competition with a
	 * 'competition_overlap' error. A `type_id` that names no type is
	 * refused with 'invalid_type', and one that changes while the competition
	 * has entries with 'type_locked'. A changed type replaces the competition's categories and
	 * type settings with the new type's, keeping its page links.
	 *
	 * @since 0.4.0 Takes `type_id` and `entry_mode`.
	 * @since 0.6.0 Takes `entry_fee`, `payment_instructions`, `registration_open` and `registration_closes`.
	 * @since 0.8.0 Refuses a close date on or before the open date.
	 *
	 * @param int                  $id   Competition ID.
	 * @param array<string, mixed> $data Updated data.
	 * @return bool|WP_Error
	 */
	public function update( int $id, array $data ) {
		global $wpdb;

		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$current = $this->find( $id );

		if ( ! $current ) {
			return new WP_Error( 'missing_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$title = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : $current->title;

		if ( '' === $title ) {
			return new WP_Error( 'invalid_title', __( 'Competition title is required.', 'photo-competition-manager' ) );
		}

		$slug_source = isset( $data['slug'] ) && '' !== trim( (string) $data['slug'] )
			? sanitize_title( $data['slug'] )
			: ( $current->slug ? $current->slug : format_slug( $title ) );

		$slug = $slug_source ? $slug_source : format_slug( $title );

		if ( $this->slug_exists( $slug, $id ) ) {
			return new WP_Error( 'duplicate_slug', __( 'A competition with this slug already exists.', 'photo-competition-manager' ) );
		}

		$open_date  = array_key_exists( 'open_date', $data ) ? $this->normalize_date( $data['open_date'] ) : $current->open_date;
		$close_date = array_key_exists( 'close_date', $data ) ? $this->normalize_date( $data['close_date'] ) : $current->close_date;

		if ( array_key_exists( 'open_date', $data ) || array_key_exists( 'close_date', $data ) ) {
			$dates = $this->dates_error( $open_date, $close_date ) ?? $this->overlap_error( $open_date, $close_date, $id );

			if ( $dates ) {
				return $dates;
			}
		}

		$type_id = isset( $data['type_id'] ) ? (int) $data['type_id'] : (int) $current->type_id;

		$settings_json = isset( $data['settings'] ) ? wp_json_encode( $data['settings'] ) : $current->settings;

		if ( isset( $data['type_id'] ) && $type_id !== (int) $current->type_id ) {
			$new_type = ( new Competition_Types_Repository() )->find( $type_id );

			if ( ! $new_type ) {
				return $this->invalid_type();
			}

			if ( $this->has_entries( $id ) ) {
				return new WP_Error( 'type_locked', __( 'A competition\'s type can\'t change once it has entries.', 'photo-competition-manager' ) );
			}

			// The competition takes the new type's categories and settings, and keeps its own page links.
			$own           = isset( $data['settings'] ) ? (array) $data['settings'] : Competition_Settings::decode( $current->settings );
			$settings_json = wp_json_encode( array_merge( array_diff_key( $own, array_flip( Competition_Settings::TYPE_KEYS ) ), Competition_Settings::type_settings( $new_type ) ) );
		}

		$payload = array(
			'title'                => $title,
			'slug'                 => $slug,
			'open_date'            => $open_date,
			'close_date'           => $close_date,
			'settings'             => $settings_json,
			'entry_mode'           => isset( $data['entry_mode'] ) ? $this->entry_mode( $data['entry_mode'] ) : $current->entry_mode,
			'entry_fee'            => array_key_exists( 'entry_fee', $data ) ? self::entry_fee( $data['entry_fee'] ) : (string) $current->entry_fee,
			'payment_instructions' => array_key_exists( 'payment_instructions', $data ) ? self::payment_instructions( $data['payment_instructions'] ) : (string) $current->payment_instructions,
			'registration_open'    => array_key_exists( 'registration_open', $data ) ? (int) ! empty( $data['registration_open'] ) : (int) $current->registration_open,
			'registration_closes'  => array_key_exists( 'registration_closes', $data ) ? $this->normalize_date( $data['registration_closes'] ) : $current->registration_closes,
			'updated_at'           => utc_time(),
		);

		$format = array(
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%d',
			'%s',
			'%s',
		);

		if ( isset( $data['type_id'] ) ) {
			$payload['type_id'] = $type_id;
			$format[]           = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->table(),
			$payload,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'db_update_failed', __( 'Could not update competition.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		// Voting links last until the competition closes, so they move with its close date.
		if ( $close_date !== $current->close_date ) {
			( new Voting_Token_Repository() )->follow_close_date( $id, $close_date, $current->close_date );
		}

		return true;
	}

	/**
	 * Whether a competition has any entries.
	 *
	 * @since 0.4.0
	 *
	 * @param int $id Competition ID.
	 * @return bool
	 */
	public function has_entries( int $id ): bool {
		return array() !== ( new Images_Repository() )->member_ids( $id );
	}

	/**
	 * The error for a type that doesn't exist.
	 *
	 * @return WP_Error
	 */
	private function invalid_type(): WP_Error {
		return new WP_Error( 'invalid_type', __( 'Choose a competition type.', 'photo-competition-manager' ) );
	}

	/**
	 * A valid entry mode.
	 *
	 * @param mixed $value Requested mode.
	 * @return string 'selected' or 'all'.
	 */
	private function entry_mode( $value ): string {
		return 'selected' === $value ? 'selected' : 'all';
	}

	/**
	 * An entry fee as stored: plain text, such as "€20 per club".
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Requested fee.
	 * @return string
	 */
	private static function entry_fee( $value ): string {
		return mb_substr( sanitize_text_field( (string) $value ), 0, 191 );
	}

	/**
	 * Payment instructions as stored: text that may hold links, without scripts.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Requested instructions.
	 * @return string
	 */
	private static function payment_instructions( $value ): string {
		return trim( wp_kses_post( (string) $value ) );
	}

	/**
	 * Soft delete (archive) a competition.
	 *
	 * @param int $id Competition ID.
	 * @return bool|WP_Error
	 */
	public function archive( int $id ) {
		global $wpdb;

		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->table(),
			array(
				'deleted_at' => utc_time(),
				'updated_at' => utc_time(),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'db_archive_failed', __( 'Could not archive competition.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return true;
	}

	/**
	 * Restore archived competition.
	 *
	 * Refuses with a 'competition_overlap' error if its dates overlap
	 * another competition.
	 *
	 * @param int $id Competition ID.
	 * @return bool|WP_Error
	 */
	public function restore( int $id ) {
		global $wpdb;

		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$archived = $this->find( $id, true );
		$overlap  = $archived ? $this->overlap_error( $archived->open_date, $archived->close_date, $id ) : null;

		if ( $overlap ) {
			return $overlap;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- plugin check doesn't like $this
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'UPDATE %i SET deleted_at = NULL, updated_at = %s WHERE id = %d',
				$this->table(),
				utc_time(),
				$id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		if ( false === $updated ) {
			return new WP_Error( 'db_restore_failed', __( 'Could not restore competition.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return true;
	}

	/**
	 * Permanently delete a competition with its votes and tokens.
	 *
	 * Its entries have to be removed first, through the Entries module, so their files go
	 * with them. Until then this refuses with `has_entries`.
	 *
	 * @since 0.4.0 Refuses while the competition has entries, instead of deleting their rows.
	 *
	 * @param int $id Competition ID.
	 * @return bool|WP_Error
	 */
	public function delete( int $id ) {
		global $wpdb;

		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		// Verify competition exists.
		$competition = $this->find( $id, true );
		if ( ! $competition ) {
			return new WP_Error( 'missing_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		if ( ( new Images_Repository() )->find_uploads( $id ) ) {
			return new WP_Error( 'has_entries', __( 'This competition still has entries. Remove them before deleting it.', 'photo-competition-manager' ) );
		}

		$votes_repo        = new Votes_Repository();
		$upload_token_repo = new Upload_Token_Repository();
		$voting_token_repo = new Voting_Token_Repository();

		// Votes and draft scores left behind by entries that are already gone.
		$votes_repo->delete_by_competition( $id );
		( new Draft_Scores_Repository() )->delete( array( 'competition_id' => $id ) );

		$upload_token_repo->delete_by_competition( $id );
		$voting_token_repo->delete_by_competition( $id );
		( new Competition_Judges_Repository() )->delete_by_competition( $id );
		( new Entrants_Repository() )->delete_by_competition( $id );
		( new Recorded_Results_Repository() )->delete_by_competition( $id );

		// Finally, delete the competition itself.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->table(),
			array( 'id' => $id ),
			array( '%d' )
		);

		if ( false === $deleted ) {
			return new WP_Error( 'db_delete_failed', __( 'Could not delete competition.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return true;
	}

	/**
	 * Find a competition by its share hash.
	 *
	 * @param string $share_hash Share hash to look up.
	 * @return object|null
	 */
	public function find_by_share_hash( string $share_hash ) {
		global $wpdb;

		if ( empty( $share_hash ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE share_hash = %s AND deleted_at IS NULL LIMIT 1',
				$this->table(),
				$share_hash
			)
		);
	}

	/**
	 * Update the share hash for a competition.
	 *
	 * @param int    $id         Competition ID.
	 * @param string $share_hash New share hash.
	 * @return bool|WP_Error
	 */
	public function update_share_hash( int $id, string $share_hash ) {
		global $wpdb;

		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->table(),
			array(
				'share_hash' => $share_hash,
				'updated_at' => utc_time(),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'db_update_failed', __( 'Could not update share hash.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return true;
	}

	/**
	 * Save a competition's workflow state.
	 *
	 * Only Competition_Workflow calls this. update() never touches the
	 * column, so saving a competition's settings can't wipe it.
	 *
	 * @since 0.4.0
	 *
	 * @param int                  $id       Competition ID.
	 * @param array<string, mixed> $workflow Workflow state.
	 * @return bool|WP_Error
	 */
	public function save_workflow( int $id, array $workflow ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->table(),
			array(
				'workflow'   => wp_json_encode( $workflow ),
				'updated_at' => utc_time(),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'db_update_failed', __( 'Could not update competition.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return true;
	}

	/**
	 * Check whether a slug already exists.
	 *
	 * @param string   $slug        Competition slug.
	 * @param int|null $exclude_id  Competition ID to exclude.
	 * @return bool
	 */
	private function slug_exists( string $slug, ?int $exclude_id = null ): bool {
		global $wpdb;

		$params = array( $slug );

		$conditions = '';

		if ( $exclude_id ) {
			$conditions .= ' AND id != %d';
			$params[]    = $exclude_id;
		}

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE slug = %s' . $conditions,
			$this->table(),
			...$params
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is a prepared SQL string.
		return (int) $wpdb->get_var( $sql ) > 0;
	}

	/**
	 * Normalize user-supplied date.
	 *
	 * @param mixed $value Date value.
	 * @return string|null
	 */
	private function normalize_date( $value ): ?string {
		if ( empty( $value ) ) {
			return null;
		}

		$timestamp = strtotime( (string) $value );

		if ( false === $timestamp ) {
			return null;
		}

		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function table_suffix(): string {
		return 'photocomp_competitions';
	}
}
