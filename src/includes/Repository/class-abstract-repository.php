<?php
/**
 * Base repository for custom tables.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Abstract class Abstract_Repository
 *
 * @package PhotoCompetitionManager\Repository
 */
abstract class Abstract_Repository {

	/**
	 * Whether the table has been seen to exist. Only a positive result is
	 * cached, so a table created later in the request is still picked up.
	 *
	 * @var bool
	 */
	private $table_found = false;

	/**
	 * Fully qualified table name.
	 *
	 * @return string
	 */
	public function table(): string {
		global $wpdb;

		return $wpdb->prefix . $this->table_suffix();
	}

	/**
	 * Determine whether the table exists.
	 *
	 * @return bool
	 */
	public function table_exists(): bool {
		global $wpdb;

		if ( $this->table_found ) {
			return true;
		}

		$table = $this->table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->table_found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;

		return $this->table_found;
	}

	/**
	 * IDs for an IN list, with its placeholders.
	 *
	 * @since 0.8.0
	 *
	 * @param array $ids IDs.
	 * @return array{0: int[], 1: string} The distinct IDs as integers, and one %d per ID.
	 */
	protected static function id_list( array $ids ): array {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );

		return array( $ids, implode( ',', array_fill( 0, count( $ids ), '%d' ) ) );
	}

	/**
	 * Retrieve table suffix (without prefix).
	 *
	 * @return string
	 */
	abstract protected function table_suffix(): string;
}
