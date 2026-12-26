<?php
/**
 * Tests for Competition_Settings.
 *
 * @package PhotoCompetitionManager\Tests\Support
 */

namespace PhotoCompetitionManager\Tests\Support;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_UnitTestCase;

class Competition_Settings_Test extends WP_UnitTestCase {

	public function test_find_category_returns_matching_config(): void {
		$settings = array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 2,
				),
				array(
					'slug'  => 'mono',
					'label' => 'Mono',
					'quota' => 1,
				),
			),
		);

		$category = Competition_Settings::find_category( $settings, 'mono' );

		$this->assertSame( 'Mono', $category['label'] );
		$this->assertSame( 1, $category['quota'] );
	}

	public function test_find_category_returns_null_for_unknown_slug(): void {
		$this->assertNull( Competition_Settings::find_category( Competition_Settings::defaults(), 'nonexistent' ) );
	}

	/**
	 * The defaults parse() fills in. Grades and categories are left out: they
	 * are read through club_grades() and get_categories(), which fall back to
	 * the club's lists.
	 *
	 * @return array<string, mixed>
	 */
	private function filled_defaults(): array {
		return array_diff_key(
			Competition_Settings::defaults(),
			array(
				'grades'     => true,
				'categories' => true,
			)
		);
	}

	/**
	 * Save the club's categories.
	 *
	 * @param array<int, string> $slugs Category slugs; labels are made from them.
	 */
	private function save_club_categories( array $slugs ): void {
		$categories = array();
		foreach ( $slugs as $slug ) {
			$categories[] = array(
				'slug'  => $slug,
				'label' => ucfirst( $slug ),
				'quota' => 1,
			);
		}

		update_option( 'photo_comp_default_settings', Competition_Settings::encode( array( 'categories' => $categories ) ) );
	}

	public function test_parse_empty_json_returns_defaults(): void {
		$result = Competition_Settings::parse( null );

		$this->assertEquals( $this->filled_defaults(), $result );
	}

	public function test_parse_invalid_json_returns_defaults(): void {
		$result = Competition_Settings::parse( '{invalid json' );

		$this->assertEquals( $this->filled_defaults(), $result );
	}

	public function test_parse_keeps_a_short_score_matrix_whole(): void {
		$parsed = Competition_Settings::parse( '{"voting":{"score_matrix":[10,8,6]}}' );

		$this->assertSame( array( 10, 8, 6 ), $parsed['voting']['score_matrix'] );
	}

	public function test_parse_keeps_a_short_format_list_whole(): void {
		$parsed = Competition_Settings::parse( '{"upload":{"allowed_formats":["png"]}}' );

		$this->assertSame( array( 'png' ), $parsed['upload']['allowed_formats'] );
	}

	public function test_parse_keeps_a_long_score_matrix_whole(): void {
		$parsed = Competition_Settings::parse( '{"voting":{"score_matrix":[10,9,8,7,6,5]}}' );

		$this->assertSame( array( 10, 9, 8, 7, 6, 5 ), $parsed['voting']['score_matrix'] );
	}

	public function test_parse_fills_in_the_rest_of_a_partly_stored_section(): void {
		$parsed = Competition_Settings::parse( '{"voting":{"password":"x"}}' );

		$this->assertSame(
			array_merge( Competition_Settings::defaults()['voting'], array( 'password' => 'x' ) ),
			$parsed['voting']
		);
	}

	/**
	 * Sites that saved a blank size before #291 have 0 stored, which turned resizing off.
	 */
	public function test_a_competition_with_a_stored_0_resize_size_resizes_to_1920(): void {
		$upload = Competition_Settings::get_upload_constraints( Competition_Settings::parse( '{"upload":{"max_width":0,"max_height":0}}' ) );

		$this->assertSame( array( 1920, 1920 ), array( $upload['max_width'], $upload['max_height'] ) );
	}

	public function test_a_type_with_a_stored_0_resize_size_shows_1920(): void {
		$upload = Competition_Settings::type_settings( (object) array( 'settings' => array( 'upload' => array( 'max_width' => 0, 'max_height' => 0 ) ) ) )['upload'];

		$this->assertSame( array( 1920, 1920 ), array( $upload['max_width'], $upload['max_height'] ) );
	}

	public function test_parse_fills_in_a_section_stored_empty(): void {
		// wp_json_encode() writes an empty section as [], not {}.
		$parsed = Competition_Settings::parse( '{"slideshow":[]}' );

		$this->assertSame( Competition_Settings::defaults()['slideshow'], $parsed['slideshow'] );
	}

	public function test_parse_uses_the_default_score_matrix_when_stored_empty(): void {
		$parsed = Competition_Settings::parse( '{"voting":{"score_matrix":[]}}' );

		$this->assertSame( Competition_Settings::defaults()['voting']['score_matrix'], $parsed['voting']['score_matrix'] );
	}

	public function test_parse_keeps_a_score_matrix_stored_with_gaps_in_its_keys(): void {
		// The settings forms drop non-numeric entries with array_filter(),
		// which keeps keys, so "10, x, 8" is stored as {"0":10,"2":8}.
		$parsed = Competition_Settings::parse( '{"voting":{"score_matrix":{"0":10,"2":8}}}' );

		$this->assertSame( array( 10, 8 ), array_values( $parsed['voting']['score_matrix'] ) );
	}

	public function test_parse_valid_json_merges_with_defaults(): void {
		$custom = array(
			'categories' => array(
				array(
					'slug'  => 'nature',
					'label' => 'Nature',
					'quota' => 3,
				),
			),
		);

		$json   = wp_json_encode( $custom );
		$result = Competition_Settings::parse( $json );

		$this->assertCount( 1, $result['categories'] );
		$this->assertEquals( 'nature', $result['categories'][0]['slug'] );
		// Grades belong to the club, so parse() never fills them in. A
		// competition settings array written back after parsing gains none.
		$this->assertArrayNotHasKey( 'grades', $result );
	}

	public function test_validate_accepts_valid_settings(): void {
		$settings = Competition_Settings::defaults();
		$result   = Competition_Settings::validate( $settings );

		$this->assertTrue( $result );
	}

	public function test_validate_accepts_judges_auth_mode(): void {
		$settings                        = Competition_Settings::defaults();
		$settings['voting']['auth_mode'] = 'judges';

		$this->assertTrue( Competition_Settings::validate( $settings ) );
	}

	public function test_validate_rejects_unknown_auth_mode(): void {
		$settings                        = Competition_Settings::defaults();
		$settings['voting']['auth_mode'] = 'carrier-pigeon';

		$this->assertSame( 'invalid_auth_mode', Competition_Settings::validate( $settings )->get_error_code() );
	}

	public function test_validate_rejects_missing_categories(): void {
		$settings = Competition_Settings::defaults();
		unset( $settings['categories'] );

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_categories', $result->get_error_code() );
	}

	public function test_validate_rejects_empty_categories(): void {
		$settings               = Competition_Settings::defaults();
		$settings['categories'] = array();

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'missing_categories', $result->get_error_code() );
	}

	public function test_validate_rejects_category_without_slug(): void {
		$settings = array(
			'categories' => array(
				array(
					'label' => 'Test',
					'quota' => 2,
				),
			),
			'grades'     => array(
				array(
					'slug'  => 'beginner',
					'label' => 'Beginner',
				),
			),
		);

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'missing_category_fields', $result->get_error_code() );
	}

	public function test_validate_rejects_category_with_invalid_quota(): void {
		$settings = array(
			'categories' => array(
				array(
					'slug'  => 'test',
					'label' => 'Test',
					'quota' => 0,
				),
			),
			'grades'     => array(
				array(
					'slug'  => 'beginner',
					'label' => 'Beginner',
				),
			),
		);

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_quota', $result->get_error_code() );
	}

	public function test_validate_rejects_missing_grades(): void {
		$settings = Competition_Settings::defaults();
		unset( $settings['grades'] );

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_grades', $result->get_error_code() );
	}

	public function test_validate_rejects_empty_grades(): void {
		$settings           = Competition_Settings::defaults();
		$settings['grades'] = array();

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'missing_grades', $result->get_error_code() );
	}

	public function test_validate_rejects_grade_without_slug(): void {
		$settings = array(
			'categories' => array(
				array(
					'slug'  => 'test',
					'label' => 'Test',
					'quota' => 2,
				),
			),
			'grades'     => array(
				array(
					'label' => 'Beginner',
				),
			),
		);

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'missing_grade_fields', $result->get_error_code() );
	}

	public function test_validate_rejects_invalid_file_size(): void {
		$settings                               = Competition_Settings::defaults();
		$settings['upload']['max_file_size_mb'] = 0;

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_file_size', $result->get_error_code() );
	}

	public function test_validate_rejects_invalid_score_matrix(): void {
		$settings                           = Competition_Settings::defaults();
		$settings['voting']['score_matrix'] = array();

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_score_matrix', $result->get_error_code() );
	}

	public function test_validate_rejects_invalid_voting_ui_type(): void {
		$settings                      = Competition_Settings::defaults();
		$settings['voting']['ui_type'] = 'slider';

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_voting_ui_type', $result->get_error_code() );
	}

	public function test_a_type_saved_before_interclub_settings_is_an_individual_competition(): void {
		$type = (object) array( 'settings' => array( 'categories' => Competition_Settings::defaults()['categories'] ) );

		$this->assertFalse( Competition_Settings::type_settings( $type )['interclub']['enabled'] );
	}

	public function test_a_competition_takes_substitutes_only_while_interclub_is_on(): void {
		$settings              = Competition_Settings::defaults();
		$settings['interclub'] = array(
			'enabled'            => true,
			'substitutes'        => 2,
			'photographer_limit' => 0,
		);
		$this->assertSame( 2, Competition_Settings::substitutes( $settings ) );

		// Switching interclub off keeps the number for switching it back on.
		$settings['interclub']['enabled'] = false;
		$this->assertSame( 0, Competition_Settings::substitutes( $settings ) );
	}

	/**
	 * @dataProvider invalid_interclub_numbers
	 *
	 * @param string $key   Interclub setting.
	 * @param mixed  $value Its invalid value.
	 */
	public function test_validate_type_settings_rejects_an_invalid_interclub_number( string $key, $value ): void {
		$settings                      = Competition_Settings::type_settings( (object) array() );
		$settings['interclub'][ $key ] = $value;

		$result = Competition_Settings::validate_type_settings( $settings );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_interclub', $result->get_error_code() );
	}

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public function invalid_interclub_numbers(): array {
		return array(
			'negative substitutes'          => array( 'substitutes', -1 ),
			'non-numeric substitutes'       => array( 'substitutes', 'two' ),
			'negative photographer limit'   => array( 'photographer_limit', -2 ),
			'fractional photographer limit' => array( 'photographer_limit', 1.5 ),
		);
	}

	public function test_validate_rejects_non_string_voting_password(): void {
		$settings                       = Competition_Settings::defaults();
		$settings['voting']['password'] = array( 'not-a-string' );

		$result = Competition_Settings::validate( $settings );

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid_voting_password', $result->get_error_code() );
	}

	public function test_settings_saved_with_encode_read_back_the_same_with_parse(): void {
		$settings                           = Competition_Settings::defaults();
		$settings['categories']             = array(
			array(
				'slug'  => 'nature',
				'label' => 'Nature & Wildlife',
				'quota' => 3,
			),
			array(
				'slug'  => 'portrait',
				'label' => 'Portrait',
				'quota' => 1,
			),
		);
		$settings['grades']                 = array(
			array(
				'slug'  => 'novice',
				'label' => 'Novice',
			),
			array(
				'slug'  => 'expert',
				'label' => 'Expert',
			),
		);
		$settings['voting']['score_matrix'] = array( 9, 7, 5 );

		$this->assertEquals( $settings, Competition_Settings::parse( Competition_Settings::encode( $settings ) ) );
	}

	public function test_empty_category_list_uses_the_clubs_categories(): void {
		$this->save_club_categories( array( 'open' ) );

		$categories = Competition_Settings::get_categories( Competition_Settings::parse( '{"categories":[]}' ) );

		$this->assertSame( array( 'open' ), wp_list_pluck( $categories, 'slug' ) );
	}

	public function test_competition_without_categories_uses_the_clubs_categories(): void {
		$this->save_club_categories( array( 'open', 'nature', 'mono' ) );

		foreach ( array( '{}', null ) as $stored ) {
			$categories = Competition_Settings::get_categories( Competition_Settings::parse( $stored ) );

			$this->assertSame( array( 'open', 'nature', 'mono' ), wp_list_pluck( $categories, 'slug' ) );
		}
	}

	public function test_competitions_own_categories_win_over_the_clubs(): void {
		$this->save_club_categories( array( 'open' ) );

		$categories = Competition_Settings::get_categories(
			Competition_Settings::parse( '{"categories":[{"slug":"portrait","label":"Portrait","quota":2}]}' )
		);

		$this->assertSame( array( 'portrait' ), wp_list_pluck( $categories, 'slug' ) );
	}

	public function test_no_categories_anywhere_uses_the_built_in_categories(): void {
		delete_option( 'photo_comp_default_settings' );

		foreach ( array( '{}', '{"categories":[]}' ) as $stored ) {
			$categories = Competition_Settings::get_categories( Competition_Settings::parse( $stored ) );

			$this->assertSame( array( 'colour', 'black-white' ), wp_list_pluck( $categories, 'slug' ) );
		}
	}

	public function test_parse_does_not_add_categories_to_a_competition_without_them(): void {
		$this->assertArrayNotHasKey( 'categories', Competition_Settings::parse( '{}' ) );
	}

	public function test_club_grades_returns_defaults_when_none_saved(): void {
		delete_option( 'photo_comp_default_settings' );

		$this->assertSame( Competition_Settings::defaults()['grades'], Competition_Settings::club_grades() );
	}

	public function test_club_grades_returns_saved_grades(): void {
		$grades = array(
			array(
				'slug'  => 'novice',
				'label' => 'Novice',
			),
			array(
				'slug'  => 'salon',
				'label' => 'Salon',
			),
		);
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( array( 'grades' => $grades ) ) );

		$this->assertSame( $grades, Competition_Settings::club_grades() );
	}

	public function test_validate_competition_settings_ignores_grades(): void {
		$settings = Competition_Settings::defaults();
		unset( $settings['grades'] );

		$this->assertTrue( Competition_Settings::validate( $settings, false ) );
	}

	public function test_get_voting_ui_type_respects_competition_override(): void {
		$settings                      = Competition_Settings::defaults();
		$settings['voting']['ui_type'] = 'dropdown';

		$this->assertSame( 'dropdown', Competition_Settings::get_voting_ui_type( $settings ) );
	}

	public function test_get_voting_ui_type_falls_back_to_global_option(): void {
		$settings                      = Competition_Settings::defaults();
		$settings['voting']['ui_type'] = 'default';

		update_option( 'photo_comp_voting_ui_type', 'dropdown' );

		$this->assertSame( 'dropdown', Competition_Settings::get_voting_ui_type( $settings ) );

		delete_option( 'photo_comp_voting_ui_type' );
	}

	public function test_get_voting_ui_type_defaults_to_buttons_when_global_invalid(): void {
		$settings                      = Competition_Settings::defaults();
		$settings['voting']['ui_type'] = 'default';

		update_option( 'photo_comp_voting_ui_type', 'slider' );

		$this->assertSame( 'buttons', Competition_Settings::get_voting_ui_type( $settings ) );

		delete_option( 'photo_comp_voting_ui_type' );
	}

	// ---------------------------------------------------------------
	// global_settings()
	// ---------------------------------------------------------------

	public function test_global_settings_returns_defaults_when_option_unset(): void {
		delete_option( 'photo_comp_default_settings' );

		$result = Competition_Settings::global_settings();

		$this->assertEquals( $this->filled_defaults(), $result );
	}

	public function test_global_settings_reads_stored_option(): void {
		$custom = array(
			'categories' => array(
				array(
					'slug'  => 'macro',
					'label' => 'Macro',
					'quota' => 4,
				),
			),
			'grades'     => Competition_Settings::defaults()['grades'],
		);

		update_option( 'photo_comp_default_settings', Competition_Settings::encode( $custom ) );

		$result = Competition_Settings::global_settings();

		$categories = Competition_Settings::get_categories( $result );
		$this->assertCount( 1, $categories );
		$this->assertSame( 'macro', $categories[0]['slug'] );
		$this->assertSame( 4, $categories[0]['quota'] );

		delete_option( 'photo_comp_default_settings' );
	}

	public function test_global_settings_returns_defaults_when_option_invalid(): void {
		update_option( 'photo_comp_default_settings', '{invalid json' );

		$result = Competition_Settings::global_settings();

		$this->assertEquals( $this->filled_defaults(), $result );

		delete_option( 'photo_comp_default_settings' );
	}

	// ---------------------------------------------------------------
	// parse() auto-detects page URLs even for empty/invalid settings.
	// ---------------------------------------------------------------

	public function test_parse_empty_string_auto_detects_voting_page(): void {
		$page_id = $this->create_page( '[competition_voting]' );

		$expected_url = get_permalink( $page_id );

		$result = Competition_Settings::parse( '' );

		$this->assertSame( $expected_url, $result['urls']['voting_page'] );
	}

	public function test_parse_empty_and_empty_object_return_same_urls(): void {
		$page_id = $this->create_page( '[competition_voting]' );

		$empty_result        = Competition_Settings::parse( '' );
		$empty_object_result = Competition_Settings::parse( '{}' );

		$this->assertSame( $empty_object_result['urls'], $empty_result['urls'] );
		$this->assertNotSame( '', $empty_result['urls']['voting_page'] );
	}

	public function test_parse_null_auto_detects_nothing_when_no_shortcode_page_exists(): void {
		$result = Competition_Settings::parse( null );

		$this->assertSame( '', $result['urls']['voting_page'] );
	}

	public function test_parse_invalid_json_auto_detects_voting_page(): void {
		$page_id = $this->create_page( '[competition_voting]' );

		$expected_url = get_permalink( $page_id );

		$result = Competition_Settings::parse( '{invalid json' );

		$this->assertSame( $expected_url, $result['urls']['voting_page'] );
	}

	// ---------------------------------------------------------------
	// Page URL detection is done once per request until posts change.
	// ---------------------------------------------------------------

	/**
	 * Count get_pages() calls made while running a callback.
	 *
	 * @param callable $run Code to run.
	 * @return int Number of get_pages() calls.
	 */
	private function count_page_lookups( callable $run ): int {
		$lookups = 0;
		$count   = static function ( $pages ) use ( &$lookups ) {
			++$lookups;
			return $pages;
		};

		add_filter( 'get_pages', $count );
		try {
			$run();
		} finally {
			remove_filter( 'get_pages', $count );
		}

		return $lookups;
	}

	/**
	 * Create a published page with the given content.
	 *
	 * @param string $content Page content.
	 * @param int    $parent  Page it's under, or 0.
	 * @return int Page ID.
	 */
	private function create_page( string $content, int $parent = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'post_parent'  => $parent,
			)
		);
	}

	public function test_parsing_several_times_looks_up_pages_once(): void {
		$this->create_page( '[competition_voting]' );

		$lookups = $this->count_page_lookups(
			static function () {
				Competition_Settings::parse( null );
				Competition_Settings::parse( '{}' );
				Competition_Settings::parse( '{"title":"Another"}' );
				Competition_Settings::find_page_url_with_shortcode( 'competition_upload' );
			}
		);

		$this->assertSame( 1, $lookups );
	}

	public function test_page_published_after_first_lookup_is_found(): void {
		$this->assertSame( '', Competition_Settings::parse( null )['urls']['voting_page'] );

		$page_id = $this->create_page( '[competition_voting]' );

		$this->assertSame( get_permalink( $page_id ), Competition_Settings::parse( null )['urls']['voting_page'] );
	}

	public function test_trashed_page_is_no_longer_found(): void {
		$page_id = $this->create_page( '[competition_voting]' );
		$this->assertSame( get_permalink( $page_id ), Competition_Settings::parse( null )['urls']['voting_page'] );

		wp_trash_post( $page_id );

		$this->assertSame( '', Competition_Settings::parse( null )['urls']['voting_page'] );
	}

	public function test_each_shortcode_resolves_to_its_own_page(): void {
		$upload  = $this->create_page( '[competition_upload]' );
		$voting  = $this->create_page( '[competition_voting]' );
		$results = $this->create_page( '[competition_results]' );
		$top3    = $this->create_page( '[competition_top3]' );

		$urls = Competition_Settings::parse( null )['urls'];

		$this->assertSame( get_permalink( $upload ), $urls['upload_page'] );
		$this->assertSame( get_permalink( $voting ), $urls['voting_page'] );
		$this->assertSame( get_permalink( $results ), $urls['results_page'] );
		$this->assertSame( get_permalink( $top3 ), $urls['top3_page'] );
		$this->assertSame( get_permalink( $upload ), Competition_Settings::find_page_url_with_shortcode( 'competition_upload' ) );
	}

	public function test_undetected_page_url_is_left_unset(): void {
		$this->create_page( '[competition_voting]' );

		$this->assertArrayNotHasKey( 'top3_page', Competition_Settings::parse( null )['urls'] );
	}

	public function test_page_with_two_shortcodes_is_found_for_both(): void {
		$page_id = $this->create_page( '[competition_results] [competition_top3]' );

		$urls = Competition_Settings::parse( null )['urls'];

		$this->assertSame( get_permalink( $page_id ), $urls['results_page'] );
		$this->assertSame( get_permalink( $page_id ), $urls['top3_page'] );
	}

	public function test_first_page_in_title_order_wins_when_two_have_the_shortcode(): void {
		$second = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'B Voting',
				'post_content' => '[competition_voting]',
			)
		);
		$first  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'A Voting',
				'post_content' => '[competition_voting]',
			)
		);

		$this->assertSame( get_permalink( $first ), Competition_Settings::parse( null )['urls']['voting_page'] );
		$this->assertNotSame( get_permalink( $second ), get_permalink( $first ) );
	}

	public function test_empty_shortcode_tag_finds_no_page(): void {
		$this->create_page( '[competition_upload]' );

		$this->assertSame( '', Competition_Settings::find_page_url_with_shortcode( '' ) );
	}

	public function test_set_page_url_is_not_replaced_by_detection(): void {
		$this->create_page( '[competition_voting]' );

		$urls = Competition_Settings::parse( '{"urls":{"voting_page":"https://example.com/vote"}}' )['urls'];

		$this->assertSame( 'https://example.com/vote', $urls['voting_page'] );
	}

	public function test_unknown_shortcode_is_still_looked_up(): void {
		$page_id = $this->create_page( '[gallery]' );

		$this->assertSame( get_permalink( $page_id ), Competition_Settings::find_page_url_with_shortcode( 'gallery' ) );
		$this->assertSame( '', Competition_Settings::find_page_url_with_shortcode( 'no_such_shortcode' ) );
	}

	// ---------------------------------------------------------------
	// page_url(): one rule for the voting, upload and results pages.
	// ---------------------------------------------------------------

	/**
	 * Create a competition and load it back.
	 *
	 * @param array<string, string> $urls The competition's own page URLs.
	 * @return object Competition row.
	 */
	private function competition_with_urls( array $urls ): object {
		$repo = new Competitions_Repository();
		$id   = $repo->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'    => 'Links',
				'slug'     => 'links-' . wp_generate_password( 6, false ),
				'settings' => array( 'urls' => $urls ),
			)
		);

		return $repo->find( (int) $id );
	}

	/**
	 * Save the club's page URLs.
	 *
	 * @param array<string, string> $urls Club page URLs.
	 */
	private function set_club_urls( array $urls ): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => $urls ) ) );
	}

	public function test_page_url_prefers_the_competitions_own_page(): void {
		$this->create_page( '[competition_voting]' );
		$this->set_club_urls( array( 'voting_page' => 'https://example.com/club-vote/' ) );
		$competition = $this->competition_with_urls( array( 'voting_page' => 'https://example.com/comp-vote/' ) );

		$this->assertSame( 'https://example.com/comp-vote/', Competition_Settings::page_url( 'voting_page', $competition ) );
	}

	public function test_page_url_uses_the_clubs_page_before_a_shortcode_page(): void {
		$this->create_page( '[competition_voting]' );
		$this->set_club_urls( array( 'voting_page' => 'https://example.com/club-vote/' ) );
		$competition = $this->competition_with_urls( array( 'voting_page' => '' ) );

		$this->assertSame( 'https://example.com/club-vote/', Competition_Settings::page_url( 'voting_page', $competition ) );
	}

	public function test_page_url_falls_back_to_a_page_with_the_shortcode(): void {
		$voting      = $this->create_page( '[competition_voting]' );
		$upload      = $this->create_page( '[competition_upload]' );
		$results     = $this->create_page( '[competition_results]' );
		$competition = $this->competition_with_urls( array() );

		$this->assertSame( get_permalink( $voting ), Competition_Settings::page_url( 'voting_page', $competition ) );
		$this->assertSame( get_permalink( $upload ), Competition_Settings::page_url( 'upload_page', $competition ) );
		$this->assertSame( get_permalink( $results ), Competition_Settings::page_url( 'results_page', $competition ) );
	}

	public function test_page_url_is_empty_when_no_page_can_be_found(): void {
		$this->create_page( '[competition_upload]' );
		$competition = $this->competition_with_urls( array() );

		$this->assertSame( '', Competition_Settings::page_url( 'voting_page', $competition ) );
	}

	public function test_page_url_without_a_competition_uses_the_clubs_page(): void {
		$this->set_club_urls( array( 'results_page' => 'https://example.com/results/' ) );

		$this->assertSame( 'https://example.com/results/', Competition_Settings::page_url( 'results_page' ) );
	}

	/**
	 * Ways a page stops being published, with pretty permalinks and with plain ones.
	 *
	 * @return array<string, array{callable, string}>
	 */
	public function ways_to_unpublish_a_page(): array {
		$to_status = static function ( string $status ): callable {
			return static function ( int $page_id ) use ( $status ): void {
				wp_update_post(
					array(
						'ID'          => $page_id,
						'post_status' => $status,
					)
				);
			};
		};

		$ways = array(
			'binned'  => 'wp_trash_post',
			'deleted' => static function ( int $page_id ): void {
				wp_delete_post( $page_id, true );
			},
			'draft'   => $to_status( 'draft' ),
			'private' => $to_status( 'private' ),
		);

		$cases = array();
		foreach ( $ways as $name => $unpublish ) {
			$cases[ "$name, pretty permalinks" ] = array( $unpublish, '/%postname%/' );
			$cases[ "$name, plain permalinks" ]  = array( $unpublish, '' );
		}

		return $cases;
	}

	/**
	 * A saved address that leads nowhere means no page: the lookup doesn't go
	 * on to the club's address, or to another page with the shortcode.
	 *
	 * @dataProvider ways_to_unpublish_a_page
	 *
	 * @param callable $unpublish Unpublishes the page with the given ID.
	 * @param string   $structure Permalink structure.
	 */
	public function test_page_url_is_empty_once_the_saved_page_is_not_published( callable $unpublish, string $structure ): void {
		// An admin can open private pages, but members can't.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_permalink_structure( $structure );
		$page_id = $this->create_page( '[competition_upload]' );
		$this->create_page( '[competition_upload]' );
		$this->set_club_urls( array( 'upload_page' => 'https://example.com/club-upload/' ) );
		$address     = get_permalink( $page_id );
		$competition = $this->competition_with_urls( array( 'upload_page' => $address ) );
		$this->assertSame( $address, Competition_Settings::page_url( 'upload_page', $competition ) );

		$unpublish( $page_id );

		$this->assertSame( '', Competition_Settings::page_url( 'upload_page', $competition ) );
		$this->assertSame( 'competition', Competition_Settings::dead_page_saved_in( 'upload_page', $competition ) );
	}

	public function test_page_url_works_again_once_the_saved_page_is_restored(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$page_id = $this->create_page( '[competition_upload]' );
		$address = get_permalink( $page_id );
		$this->set_club_urls( array( 'upload_page' => $address ) );
		wp_trash_post( $page_id );
		$this->assertSame( '', Competition_Settings::page_url( 'upload_page' ) );
		$this->assertSame( 'settings', Competition_Settings::dead_page_saved_in( 'upload_page' ) );

		wp_untrash_post( $page_id );
		wp_publish_post( $page_id );

		$this->assertSame( $address, Competition_Settings::page_url( 'upload_page' ) );
		$this->assertSame( '', Competition_Settings::dead_page_saved_in( 'upload_page' ) );
	}

	/**
	 * Pages moved under or out of others, and whether WordPress redirects their old address.
	 *
	 * @return array<string, array{string, int, bool}>
	 */
	public function moved_pages(): array {
		return array(
			'from the top level'                    => array( '/%postname%/', 0, true ),
			'out of one page'                       => array( '/%postname%/', 1, true ),
			'out of two pages'                      => array( '/%postname%/', 2, false ),
			'out of two pages, dates in permalinks' => array( '/%year%/%monthnum%/%day%/%postname%/', 2, true ),
			'from the top level, fixed text first'  => array( '/blog/%postname%/', 0, false ),
			'from the top level, category first'    => array( '/%category%/%postname%/', 0, false ),
		);
	}

	/**
	 * Links to a moved page's old address work only where WordPress redirects it.
	 *
	 * @dataProvider moved_pages
	 *
	 * @param string $structure Permalink structure.
	 * @param int    $parents   How many pages the saved page is under before it moves. With none, it moves under one.
	 * @param bool   $redirects Whether WordPress redirects the old address.
	 */
	public function test_a_moved_page_keeps_its_links_where_wordpress_redirects_them( string $structure, int $parents, bool $redirects ): void {
		$this->set_permalink_structure( $structure );
		list( $page_id, $address ) = $this->move_the_saved_upload_page( $parents );

		$this->go_to( $address );
		$this->assertSame( $redirects ? get_permalink( $page_id ) : null, redirect_canonical( $address, false ), 'What WordPress does.' );

		$this->assertSame( $redirects ? $address : '', Competition_Settings::page_url( 'upload_page' ) );
	}

	/**
	 * The site's own folder isn't one of the pages in the address.
	 */
	public function test_a_moved_page_keeps_its_links_on_a_site_in_a_folder(): void {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'home', 'http://example.org/club' );
		list( , $address ) = $this->move_the_saved_upload_page( 1 );

		$this->assertSame( $address, Competition_Settings::page_url( 'upload_page' ) );
	}

	public function test_a_named_address_is_dead_once_the_site_uses_plain_permalinks(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$this->set_club_urls( array( 'upload_page' => get_permalink( $this->create_page( '[competition_upload]' ) ) ) );

		$this->set_permalink_structure( '' );

		$this->assertSame( '', Competition_Settings::page_url( 'upload_page' ) );
	}

	public function test_a_moved_page_that_is_then_unpublished_is_dead(): void {
		$this->set_permalink_structure( '/%postname%/' );
		list( $page_id ) = $this->move_the_saved_upload_page( 0 );

		wp_update_post(
			array(
				'ID'          => $page_id,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( '', Competition_Settings::page_url( 'upload_page' ) );
	}

	/**
	 * Save the club's upload page, then move it to the top level or, when it's there already, under another page.
	 *
	 * @param int $parents How many pages it's under when it's saved.
	 * @return array{int, string} The page's ID and the address saved for it.
	 */
	private function move_the_saved_upload_page( int $parents ): array {
		$parent = 0;
		for ( $i = 0; $i < $parents; $i++ ) {
			$parent = $this->create_page( 'Parent', $parent );
		}
		$page_id = $this->create_page( '[competition_upload]', $parent );
		$address = get_permalink( $page_id );
		$this->set_club_urls( array( 'upload_page' => $address ) );

		wp_update_post(
			array(
				'ID'          => $page_id,
				'post_parent' => $parents ? 0 : $this->create_page( 'Parent' ),
			)
		);
		$this->assertNotSame( $address, get_permalink( $page_id ) );

		return array( $page_id, $address );
	}

	/**
	 * WordPress may redirect to a page whose name only starts the same, but that could be a different page.
	 */
	public function test_a_page_with_a_similar_name_does_not_stand_in_for_the_saved_one(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$page_id = $this->create_page( '[competition_upload]' );
		$this->set_club_urls( array( 'upload_page' => get_permalink( $page_id ) ) );

		wp_update_post(
			array(
				'ID'        => $page_id,
				'post_name' => get_post( $page_id )->post_name . '-2025',
			)
		);

		$this->assertSame( '', Competition_Settings::page_url( 'upload_page' ) );
	}

	public function test_a_password_protected_page_and_the_static_front_page_are_published(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$protected = $this->create_page( '[competition_upload]' );
		wp_update_post(
			array(
				'ID'            => $protected,
				'post_password' => 'secret',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $this->create_page( '[competition_voting]' ) );
		$this->set_club_urls(
			array(
				'upload_page' => get_permalink( $protected ),
				'voting_page' => home_url( '/' ),
			)
		);

		$this->assertSame( get_permalink( $protected ), Competition_Settings::page_url( 'upload_page' ) );
		$this->assertSame( home_url( '/' ), Competition_Settings::page_url( 'voting_page' ) );
	}

	/**
	 * Only this site's addresses can be checked. www. and the scheme don't
	 * make an address another site's, but a folder beside this site's does.
	 */
	public function test_only_an_address_on_this_site_can_be_dead(): void {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'home', 'http://example.org/club' );

		$this->set_club_urls(
			array(
				'upload_page' => 'https://www.example.org/club/no-such-page/',
				'voting_page' => 'http://example.org/other/vote/',
			)
		);

		$this->assertSame( '', Competition_Settings::page_url( 'upload_page' ) );
		$this->assertSame( 'http://example.org/other/vote/', Competition_Settings::page_url( 'voting_page' ) );
	}

	public function test_results_and_top3_pages_come_from_the_club_not_the_competitions_copy(): void {
		$copies = array(
			'results_page' => 'https://example.com/old-results/',
			'top3_page'    => 'https://example.com/old-top3/',
		);
		$this->set_club_urls(
			array(
				'results_page' => 'https://example.com/results/',
				'top3_page'    => 'https://example.com/top3/',
			)
		);
		$competition = $this->competition_with_urls( $copies );

		$this->assertSame( 'https://example.com/results/', Competition_Settings::page_url( 'results_page', $competition ) );
		$this->assertSame( 'https://example.com/top3/', Competition_Settings::page_url( 'top3_page', $competition ) );
	}

	/**
	 * Emails look the page up for each member.
	 */
	public function test_a_saved_address_is_checked_once_for_many_lookups(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$this->set_club_urls( array( 'upload_page' => get_permalink( $this->create_page( '[competition_upload]' ) ) ) );
		$checks = 0;
		$count  = static function ( $url ) use ( &$checks ) {
			++$checks;
			return $url;
		};
		add_filter( 'url_to_postid', $count );

		Competition_Settings::page_url( 'upload_page' );
		Competition_Settings::page_url( 'upload_page' );
		remove_filter( 'url_to_postid', $count );

		$this->assertSame( 1, $checks );
	}

	/**
	 * @dataProvider php_upload_limit_cases
	 */
	public function test_php_upload_limit_is_the_lower_of_the_two_ini_values( string $upload_max_filesize, string $post_max_size, int $expected ): void {
		$this->assertSame( $expected, Competition_Settings::php_upload_limit( $upload_max_filesize, $post_max_size ) );
	}

	/**
	 * @return array<string, array{string, string, int}>
	 */
	public function php_upload_limit_cases(): array {
		return array(
			'upload_max_filesize is lower'  => array( '2M', '8M', 2 * MB_IN_BYTES ),
			'post_max_size is lower'        => array( '8M', '2M', 2 * MB_IN_BYTES ),
			'upload_max_filesize is 0'      => array( '0', '8M', 8 * MB_IN_BYTES ),
			'post_max_size is 0'            => array( '8M', '0', 8 * MB_IN_BYTES ),
			'neither has a limit'           => array( '0', '0', 0 ),
			'gigabytes and bytes are mixed' => array( '1G', '3145728', 3 * MB_IN_BYTES ),
		);
	}

	/**
	 * The size limit enforced is the lower of the competition's and the
	 * server's. PHP refuses a bigger file before WordPress sees it.
	 *
	 * @dataProvider enforced_max_file_size_cases
	 *
	 * @param int $server_limit The server's limit, in bytes.
	 * @param int $expected_mb  The limit enforced, in MB.
	 */
	public function test_enforced_max_file_size_is_the_lower_of_the_competitions_and_the_servers( int $server_limit, int $expected_mb ): void {
		add_filter(
			'photo_competition_manager_server_upload_limit',
			static function () use ( $server_limit ) {
				return $server_limit;
			}
		);

		$this->assertSame( $expected_mb * MB_IN_BYTES, Competition_Settings::enforced_max_file_size( array( 'max_file_size_mb' => 5 ) ) );
	}

	/**
	 * @return array<string, array{int, int}>
	 */
	public function enforced_max_file_size_cases(): array {
		return array(
			'server below the competition' => array( 2 * MB_IN_BYTES, 2 ),
			'competition below the server' => array( 8 * MB_IN_BYTES, 5 ),
			// PHP reads a size limit of 0 or less as no limit.
			'no server limit'              => array( 0, 5 ),
		);
	}

	/**
	 * Multisite caps upload_size_limit at the network's limit, which isn't
	 * what PHP refuses, so it plays no part.
	 */
	public function test_enforced_max_file_size_ignores_the_networks_upload_limit(): void {
		add_filter(
			'upload_size_limit',
			static function () {
				return MB_IN_BYTES;
			}
		);
		add_filter(
			'photo_competition_manager_server_upload_limit',
			static function () {
				return 2 * MB_IN_BYTES;
			}
		);

		$this->assertSame( 2 * MB_IN_BYTES, Competition_Settings::enforced_max_file_size( array( 'max_file_size_mb' => 10 ) ) );
	}

	public function test_settings_for_new_competition_copies_type_and_club_urls(): void {
		update_option(
			'photo_comp_default_settings',
			wp_json_encode(
				array(
					'urls' => array(
						'upload_page'  => 'https://example.com/upload/',
						'results_page' => 'https://example.com/results/',
					),
				)
			)
		);
		$type = (object) array(
			'settings' => array(
				'categories' => array(
					array(
						'slug'  => 'open',
						'label' => 'Open',
						'quota' => 3,
					),
				),
				'voting'     => array( 'score_matrix' => array( 10, 8 ) ),
			),
		);

		$settings = Competition_Settings::settings_for_new_competition( $type );

		$this->assertSame( 'open', $settings['categories'][0]['slug'] );
		$this->assertSame( array( 10, 8 ), $settings['voting']['score_matrix'] );
		$this->assertSame( Competition_Settings::defaults()['voting']['auth_mode'], $settings['voting']['auth_mode'] );
		$this->assertSame( 'https://example.com/upload/', $settings['urls']['upload_page'] );
		$this->assertArrayNotHasKey( 'results_page', $settings['urls'], 'The results page comes from Settings only.' );
		$this->assertArrayNotHasKey( 'grades', $settings );
		$this->assertEqualsCanonicalizing(
			array_merge( Competition_Settings::TYPE_KEYS, array( 'urls' ) ),
			array_keys( $settings )
		);
	}

	/**
	 * Leaving unpaid entrants out is the organiser's choice, competition by
	 * competition, so a new competition with a fee keeps them in until it's
	 * turned on.
	 */
	public function test_a_new_competition_with_a_fee_keeps_unpaid_entrants_in(): void {
		$settings    = Competition_Settings::settings_for_new_competition( (object) array( 'settings' => array() ) );
		$competition = (object) array(
			'entry_mode' => 'selected',
			'entry_fee'  => '€10',
			'settings'   => Competition_Settings::encode( $settings ),
		);

		$this->assertFalse( Competition_Entry::leaves_out_unpaid( $competition ) );
	}

	public function test_validate_type_settings_rejects_empty_score_matrix(): void {
		$settings                           = Competition_Settings::type_settings( (object) array( 'settings' => array() ) );
		$settings['voting']['score_matrix'] = array();

		$result = Competition_Settings::validate_type_settings( $settings );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_score_matrix', $result->get_error_code() );
		$this->assertTrue( Competition_Settings::validate_type_settings( Competition_Settings::type_settings( (object) array( 'settings' => array() ) ) ) );
	}
}
