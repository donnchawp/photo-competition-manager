<?php
/**
 * Golden-file assertion for render tests.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

/**
 * Compare rendered HTML with a committed golden file.
 *
 * Both sides are compared in Html::canonical() form, so a golden written
 * on one WordPress version still holds on another, with adjacent tags on
 * separate lines, so a failure's diff is shorter than the whole page. A missing golden fails. Run
 * with UPDATE_SNAPSHOTS=1 (`make test UPDATE_SNAPSHOTS=1`) to write missing
 * goldens and rewrite ones that drifted; review the diff before committing.
 */
trait Matches_Snapshot {

	/**
	 * Assert HTML matches the golden file for a scenario.
	 *
	 * @param string $dir      Directory holding the goldens.
	 * @param string $scenario Scenario name; the golden is "<scenario>.html".
	 * @param string $html     Rendered, normalised HTML.
	 */
	private function assert_snapshot( string $dir, string $scenario, string $html ): void {
		$file = $dir . '/' . $scenario . '.html';

		if ( '1' === getenv( 'UPDATE_SNAPSHOTS' ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $file, self::tag_per_line( $html ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->addToAssertionCount( 1 );
			return;
		}

		if ( ! file_exists( $file ) ) {
			$this->fail( "No golden file for scenario {$scenario} ({$file}). Run `make test UPDATE_SNAPSHOTS=1` to write it, then review and commit it." );
		}

		$this->assertSame( self::tag_per_line( (string) file_get_contents( $file ) ), self::tag_per_line( $html ), "Rendered markup drifted for scenario {$scenario}." ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * HTML in canonical form, with each tag starting a line.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function tag_per_line( string $html ): string {
		return str_replace( '><', ">\n<", Html::canonical( trim( $html ) ) ) . "\n";
	}
}
