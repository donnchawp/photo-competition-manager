<?php
/**
 * Tests for Type_Settings_Form.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

use PhotoCompetitionManager\Admin\Type_Settings_Form;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_UnitTestCase;

/**
 * @covers \PhotoCompetitionManager\Admin\Type_Settings_Form
 */
class Type_Settings_Form_Test extends WP_UnitTestCase {

	public function tear_down(): void {
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Parse a posted form over the default settings.
	 *
	 * @param array<string, mixed> $post Posted fields.
	 * @return array<string, mixed>
	 */
	private function parse( array $post ): array {
		$_POST = $post;

		return ( new Type_Settings_Form() )->from_post( Competition_Settings::type_settings( (object) array() ) );
	}

	/**
	 * The form's min and max are only browser hints, and a blank field used to
	 * save 0, which turned resizing off (#291, #292). Expected values come
	 * from the ranges and defaults, so changing a range doesn't break this.
	 *
	 * @dataProvider posted_numbers
	 *
	 * @param string $section  Settings section.
	 * @param string $key      Setting within it.
	 * @param string $posted   What's posted: 'blank', 'zero', 'negative', 'below', 'above' or 'within'.
	 * @param string $expected What's saved: 'default', 'min', 'max' or 'posted'.
	 */
	public function test_a_number_is_kept_to_the_forms_range_and_blank_means_the_default( string $section, string $key, string $posted, string $expected ): void {
		$range = Competition_Settings::NUMBER_RANGES[ $section ][ $key ];
		$value = array(
			'blank'    => '',
			'zero'     => '0',
			'negative' => '-1',
			'below'    => (string) ( $range['min'] - 1 ),
			'above'    => (string) ( ( $range['max'] ?? 0 ) + 1 ),
			'within'   => (string) ( $range['min'] + $range['step'] ),
		)[ $posted ];

		$settings = $this->parse( $this->post_number( $section, $key, $value ) );
		$saved    = 'categories' === $section ? $settings['categories'][0]['quota'] : $settings[ $section ][ $key ];

		$this->assertSame(
			array(
				'default' => $range['default'] ?? Competition_Settings::defaults()[ $section ][ $key ],
				'min'     => $range['min'],
				'max'     => $range['max'] ?? null,
				'posted'  => (int) $value,
			)[ $expected ],
			$saved
		);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public function posted_numbers(): array {
		return array(
			'blank width'           => array( 'upload', 'max_width', 'blank', 'default' ),
			'zero width'            => array( 'upload', 'max_width', 'zero', 'default' ),
			'negative width'        => array( 'upload', 'max_width', 'negative', 'default' ),
			'width below range'     => array( 'upload', 'max_width', 'below', 'min' ),
			'width above range'     => array( 'upload', 'max_width', 'above', 'max' ),
			'width within range'    => array( 'upload', 'max_width', 'within', 'posted' ),
			'blank height'          => array( 'upload', 'max_height', 'blank', 'default' ),
			'blank file size'       => array( 'upload', 'max_file_size_mb', 'blank', 'default' ),
			'file size above range' => array( 'upload', 'max_file_size_mb', 'above', 'max' ),
			'blank quota'           => array( 'categories', 'quota', 'blank', 'default' ),
			'quota above range'     => array( 'categories', 'quota', 'above', 'max' ),
			'blank preview time'    => array( 'slideshow', 'preview_duration', 'blank', 'default' ),
			'voting time above'     => array( 'slideshow', 'voting_duration', 'above', 'max' ),
			'negative substitutes'  => array( 'interclub', 'substitutes', 'negative', 'min' ),
		);
	}

	/**
	 * The posted form for one number.
	 *
	 * @param string $section Settings section.
	 * @param string $key     Setting within it.
	 * @param string $value   Posted value.
	 * @return array<string, mixed>
	 */
	private function post_number( string $section, string $key, string $value ): array {
		if ( 'categories' === $section ) {
			return array(
				'categories' => array(
					array(
						'label' => 'Open',
						'slug'  => 'open',
						'quota' => $value,
					),
				),
			);
		}

		if ( 'interclub' === $section ) {
			return array(
				'interclub_section' => '1',
				'interclub_' . $key => $value,
			);
		}

		return array( $key => $value );
	}

	public function test_score_matrix_with_a_non_number_is_stored_as_a_list(): void {
		$settings = $this->parse( array( 'score_matrix' => '10, x, 8' ) );

		$this->assertSame( array( 10, 8 ), $settings['voting']['score_matrix'] );
	}

	public function test_an_empty_score_matrix_falls_back_to_nine_to_five(): void {
		$settings = $this->parse( array( 'score_matrix' => '' ) );

		$this->assertSame( array( 9, 8, 7, 6, 5 ), $settings['voting']['score_matrix'] );
	}

	public function test_who_scores_can_be_judges(): void {
		$settings = $this->parse( array( 'voting_auth_mode' => 'judges' ) );

		$this->assertSame( 'judges', $settings['voting']['auth_mode'] );
	}

	public function test_an_unknown_who_scores_falls_back_to_password(): void {
		$settings = $this->parse( array( 'voting_auth_mode' => 'robots' ) );

		$this->assertSame( 'password', $settings['voting']['auth_mode'] );
	}

	/**
	 * Blank names are skipped, and the order posted is the order kept. Names
	 * can repeat: each is its own award.
	 */
	public function test_the_awards_are_the_names_posted_in_their_order(): void {
		$settings = $this->parse(
			array(
				'awards_section' => '1',
				'awards'         => array(
					'bronze' => 'Bronze',
					'new-1'  => ' Highly <b>Commended</b> ',
					'gold'   => 'Kingfisher',
					'new-2'  => '  ',
					'silver' => '',
					'new-3'  => 'Highly Commended',
				),
			)
		);

		$awards = Competition_Settings::awards( $settings );
		$this->assertSame( array( 'Bronze', 'Highly Commended', 'Kingfisher', 'Highly Commended' ), array_values( $awards ) );
		$this->assertSame( 'Kingfisher', $awards['gold'], 'A renamed award is still the same award.' );
	}

	public function test_an_award_the_club_added_keeps_its_id_when_renamed(): void {
		$first = $this->parse(
			array(
				'awards_section' => '1',
				'awards'         => array( 'new-1' => 'Otter' ),
			)
		);
		$id    = array_key_first( Competition_Settings::awards( $first ) );

		$_POST = array(
			'awards_section' => '1',
			'awards'         => array(
				'new-1' => 'Red Squirrel',
				$id     => 'Sea Otter',
			),
		);
		$again = Competition_Settings::awards( ( new Type_Settings_Form() )->from_post( $first ) );

		$this->assertSame( 'Sea Otter', $again[ $id ] );
		$this->assertSame( array( 'Red Squirrel', 'Sea Otter' ), array_values( $again ) );
	}

	/**
	 * @dataProvider awards_left_at_the_default
	 *
	 * @param array<string, mixed> $post Posted fields.
	 */
	public function test_awards_left_blank_or_not_posted_are_the_default_five( array $post ): void {
		$this->assertSame(
			array(
				'gold'         => 'Gold',
				'silver'       => 'Silver',
				'bronze'       => 'Bronze',
				'honourable_1' => 'Honourable Mention 1',
				'honourable_2' => 'Honourable Mention 2',
			),
			Competition_Settings::awards( $this->parse( $post ) )
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function awards_left_at_the_default(): array {
		return array(
			'not posted'  => array( array() ),
			'none listed' => array( array( 'awards_section' => '1' ) ),
			'all blank'   => array(
				array(
					'awards_section' => '1',
					'awards'         => array(
						'gold'  => '',
						'new-1' => ' ',
					),
				),
			),
		);
	}

	public function test_a_form_without_the_awards_list_leaves_it_alone(): void {
		$current = $this->parse(
			array(
				'awards_section' => '1',
				'awards'         => array( 'new-1' => 'Otter' ),
			)
		);

		$_POST = array();
		$this->assertSame( array( 'Otter' ), array_values( Competition_Settings::awards( ( new Type_Settings_Form() )->from_post( $current ) ) ) );
	}

	/**
	 * A default name that's left alone follows the site's language, though
	 * the form posts it with the rest.
	 */
	public function test_only_a_default_award_nobody_has_renamed_is_translated(): void {
		$settings = $this->parse(
			array(
				'awards_section' => '1',
				'awards'         => array(
					'gold'   => 'Gold',
					'silver' => 'Kingfisher',
					'new-1'  => 'Bronze',
				),
			)
		);

		$translate = static fn( string $translation, string $text ): string => 'Gold' === $text || 'Bronze' === $text ? 'Translated' : $translation;
		add_filter( 'gettext_photo-competition-manager', $translate, 10, 2 );
		$names = array_values( Competition_Settings::awards( $settings ) );
		remove_filter( 'gettext_photo-competition-manager', $translate, 10 );

		$this->assertSame( array( 'Translated', 'Kingfisher', 'Bronze' ), $names );
	}

	public function test_there_are_at_most_ten_awards_of_forty_characters(): void {
		$settings = $this->parse(
			array(
				'awards_section' => '1',
				'awards'         => array_fill_keys( array_map( static fn( int $n ): string => 'new-' . $n, range( 1, 11 ) ), str_repeat( 'é', 41 ) ),
			)
		);

		$this->assertSame( array_fill( 0, 10, str_repeat( 'é', 40 ) ), array_values( Competition_Settings::awards( $settings ) ) );
	}

	public function test_category_rows_missing_a_field_are_dropped(): void {
		$settings = $this->parse(
			array(
				'categories' => array(
					array(
						'label' => 'Open <b>Mono</b>',
						'slug'  => 'Open Mono',
						'quota' => '2',
					),
					array( 'label' => 'No slug' ),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'label' => 'Open Mono',
					'slug'  => 'open-mono',
					'quota' => 2,
				),
			),
			$settings['categories']
		);
	}

	public function test_settings_the_form_does_not_show_are_kept(): void {
		$_POST   = array();
		$current = Competition_Settings::type_settings( (object) array() );

		$current['email_reminders']['days_before_open'] = 3;
		$current['upload']['originals_quality']         = 70;

		$settings = ( new Type_Settings_Form() )->from_post( $current );

		$this->assertSame( 3, $settings['email_reminders']['days_before_open'] );
		$this->assertSame( 70, $settings['upload']['originals_quality'] );
		$this->assertSame( Competition_Settings::TYPE_KEYS, array_keys( $settings ) );
	}

	public function test_the_type_form_saves_its_interclub_section(): void {
		$settings = $this->parse(
			array(
				'interclub_section'            => '1',
				'interclub_enabled'            => '1',
				'interclub_substitutes'        => '2',
				'interclub_photographer_limit' => '2',
			)
		);

		$this->assertSame(
			array(
				'enabled'            => true,
				'substitutes'        => 2,
				'photographer_limit' => 2,
			),
			$settings['interclub']
		);
	}

	public function test_unticking_entrants_are_clubs_turns_interclub_off(): void {
		$_POST   = array(
			'interclub_section'            => '1',
			'interclub_substitutes'        => '2',
			'interclub_photographer_limit' => '0',
		);
		$current = Competition_Settings::type_settings( (object) array() );

		$current['interclub']['enabled'] = true;

		$settings = ( new Type_Settings_Form() )->from_post( $current );

		$this->assertFalse( $settings['interclub']['enabled'] );
	}

	public function test_a_form_without_the_interclub_section_keeps_the_interclub_settings(): void {
		// The competition edit form posts the other sections but not this one.
		$_POST   = array( 'score_matrix' => '9, 8, 7' );
		$current = Competition_Settings::type_settings( (object) array() );

		$current['interclub'] = array(
			'enabled'            => true,
			'substitutes'        => 2,
			'photographer_limit' => 2,
		);

		$settings = ( new Type_Settings_Form() )->from_post( $current );

		$this->assertSame( $current['interclub'], $settings['interclub'] );
	}

	public function test_render_sections_leaves_out_the_voting_ui_type(): void {
		$html = ( new Type_Settings_Form() )->render_sections( Competition_Settings::type_settings( (object) array() ) );

		$this->assertStringContainsString( 'id="categories-container"', $html );
		$this->assertStringContainsString( 'name="score_matrix"', $html );
		$this->assertStringContainsString( 'name="progress_meter_type"', $html );
		$this->assertStringNotContainsString( 'name="voting_ui_type"', $html );
	}
}
