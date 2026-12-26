<?php
/**
 * Competition settings helper.
 *
 * @package PhotoCompetitionManager\Support
 */

namespace PhotoCompetitionManager\Support;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use WP_Error;

/**
 * Class Competition_Settings
 *
 * @package PhotoCompetitionManager\Support
 */
class Competition_Settings {

	/**
	 * The settings a competition type holds.
	 *
	 * @since 0.4.0
	 * @var string[]
	 */
	public const TYPE_KEYS = array( 'categories', 'upload', 'voting', 'slideshow', 'email_reminders', 'interclub' );

	/**
	 * How voters prove who they are: the club's voting password, a member's
	 * voting link, or an external judge's link.
	 *
	 * @since 0.4.0
	 *
	 * @var string[]
	 */
	public const AUTH_MODES = array( 'password', 'token', 'judges' );

	/**
	 * The slideshow's progress meter styles.
	 *
	 * @since 0.4.0
	 *
	 * @var string[]
	 */
	public const METER_TYPES = array( 'bar', 'line', 'dots', 'radial' );

	/**
	 * The range of each number on the type and competition settings forms, by
	 * section and key. The forms' min, max and step attributes and the save
	 * both come from here. Defaults are in defaults(), except a category
	 * quota's: categories are a list there, so its default is here. A field
	 * with no max has no upper limit.
	 *
	 * @since 0.5.0
	 *
	 * @var array<string, array<string, array{min: int, max?: int, step: int, default?: int}>>
	 */
	public const NUMBER_RANGES = array(
		'categories' => array(
			'quota' => array(
				'min'     => 1,
				'max'     => 10,
				'step'    => 1,
				'default' => 1,
			),
		),
		'upload'     => array(
			'max_file_size_mb' => array(
				'min'  => 1,
				'max'  => 50,
				'step' => 1,
			),
			'max_width'        => array(
				'min'  => 800,
				'max'  => 5000,
				'step' => 10,
			),
			'max_height'       => array(
				'min'  => 800,
				'max'  => 5000,
				'step' => 10,
			),
		),
		'slideshow'  => array(
			'preview_duration'  => array(
				'min'  => 0,
				'max'  => 120,
				'step' => 1,
			),
			'voting_duration'   => array(
				'min'  => 0,
				'max'  => 120,
				'step' => 1,
			),
			'critique_duration' => array(
				'min'  => 0,
				'max'  => 120,
				'step' => 1,
			),
		),
		'interclub'  => array(
			'substitutes'        => array(
				'min'  => 0,
				'step' => 1,
			),
			'photographer_limit' => array(
				'min'  => 0,
				'step' => 1,
			),
		),
	);

	/**
	 * The most awards a competition can give in each category and grade. The
	 * Awards page has a number key for each.
	 *
	 * @since 0.7.0
	 */
	public const MAX_AWARDS = 10;

	/**
	 * The longest an award's name can be, in characters.
	 *
	 * @since 0.7.0
	 */
	public const MAX_AWARD_NAME_LENGTH = 40;

	/**
	 * Query parameter that carries a competition's share hash.
	 *
	 * @since 0.6.0
	 */
	public const SHARE_PARAM = 'share';

	/**
	 * Shortcode tag of each competition page, keyed by its settings URL key.
	 *
	 * @var array<string, string>
	 */
	private const PAGE_SHORTCODES = array(
		'upload_page'  => 'competition_upload',
		'voting_page'  => 'competition_voting',
		'results_page' => 'competition_results',
		'top3_page'    => 'competition_top3',
	);

	/**
	 * Settings URL keys of the pages a competition can have its own address
	 * for. The others come from the club's settings only.
	 *
	 * @var string[]
	 */
	private const COMPETITION_PAGES = array( 'upload_page', 'voting_page' );

	/**
	 * Competition page URLs found this request, keyed by the posts "last
	 * changed" time they were found at, then by shortcode tag.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $page_urls = array();

	/**
	 * Which saved page addresses are dead, keyed by the posts "last changed"
	 * time they were checked at, then by address.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private static $dead_addresses = array();

	/**
	 * Default settings structure.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'categories'      => array(
				array(
					'slug'  => 'colour',
					'label' => __( 'Colour', 'photo-competition-manager' ),
					'quota' => 1,
				),
				array(
					'slug'  => 'black-white',
					'label' => __( 'Mono', 'photo-competition-manager' ),
					'quota' => 1,
				),
			),
			'grades'          => array(
				array(
					'slug'  => 'beginner',
					'label' => __( 'Beginner', 'photo-competition-manager' ),
				),
				array(
					'slug'  => 'intermediate',
					'label' => __( 'Intermediate', 'photo-competition-manager' ),
				),
				array(
					'slug'  => 'advanced',
					'label' => __( 'Advanced', 'photo-competition-manager' ),
				),
			),
			'upload'          => array(
				'max_file_size_mb'     => 5,
				'max_width'            => 1920,
				'max_height'           => 1920,
				'allowed_formats'      => array( 'jpg', 'jpeg' ),
				'originals_max_width'  => 3840,
				'originals_max_height' => 3840,
				'originals_quality'    => 90,
			),
			'voting'          => array(
				'score_matrix'        => array( 9, 8, 7, 6, 5 ),
				'auth_mode'           => 'password', // 'password', 'token' (email magic links) or 'judges' (external judges score it).
				'password'            => '',
				'click_image_to_zoom' => false, // Whether images are clickable to open full-size in voting form.
				'ui_type'             => 'default',
				'several_categories'  => false, // Whether several categories can take votes at once.
				'live_judging'        => false, // Whether judges score each image as the slideshow shows it. Only when judges score.
				'written_critiques'   => false, // Whether judges write a critique of each image. Only when judges score, and not live.
				'give_awards'         => false, // Whether the judges give awards. awards() says which.
			),
			'slideshow'       => array(
				'duration_seconds'    => 10,
				'progress_meter_type' => 'bar',
				'preview_duration'    => 10,
				'voting_duration'     => 15,
				'critique_duration'   => 0,
			),
			'email_reminders' => array(
				'enabled'                => true,
				'days_before_open'       => 7,
				'days_before_close'      => 1,
				'include_qr_code_voting' => true,
			),
			// Entrants are clubs, each entering a panel of images per category.
			// A panel's size is its category's quota.
			'interclub'       => array(
				'enabled'            => false,
				'substitutes'        => 0, // Extra images per panel that can replace a disqualified one.
				'photographer_limit' => 0, // Most images by one photographer in a panel; 0 for no limit.
			),
			'urls'            => array(
				'upload_page' => '',
				'voting_page' => '',
			),
		);
	}

	/**
	 * Generate a 32-character hex share hash.
	 *
	 * @return string
	 */
	public static function generate_share_hash(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Parse stored settings JSON.
	 *
	 * Empty or invalid JSON is treated the same as an empty settings object
	 * (`{}`): both flow through merge_with_defaults() and auto-detection of
	 * page URLs, so "no settings" and "empty settings" behave identically.
	 *
	 * @param string|null $json Settings JSON string.
	 * @return array<string, mixed>
	 */
	public static function parse( ?string $json ): array {
		// Auto-detect page URLs if not set.
		return self::auto_detect_page_urls( self::parse_without_pages( $json ) );
	}

	/**
	 * Parse settings JSON as parse() does, but without looking through the
	 * site's pages for the URLs that aren't set. For requests made every
	 * second or two, such as while judging live.
	 *
	 * @since 0.8.0
	 *
	 * @param string|null $json JSON string.
	 * @return array<string, mixed>
	 */
	public static function parse_without_pages( ?string $json ): array {
		return self::merge_with_defaults( self::decode( $json ) );
	}

	/**
	 * Get the global default settings stored in the site options.
	 *
	 * Reads the `photo_comp_default_settings` option and returns the parsed
	 * settings array, falling back to the hard-coded defaults when the option
	 * is empty or invalid.
	 *
	 * @return array<string, mixed>
	 */
	public static function global_settings(): array {
		return self::parse( self::stored_club_settings() );
	}

	/**
	 * The club's settings JSON as stored in the site options.
	 *
	 * @return string
	 */
	private static function stored_club_settings(): string {
		$saved = get_option( 'photo_comp_default_settings', '' );

		return is_string( $saved ) ? $saved : '';
	}

	/**
	 * The club's settings as stored, without defaults filled in.
	 *
	 * @since 0.4.0
	 * @return array<string, mixed>
	 */
	public static function stored_club_settings_array(): array {
		return self::decode( self::stored_club_settings() );
	}

	/**
	 * Decode settings JSON, treating empty or invalid JSON as no settings.
	 *
	 * @since 0.4.0 Public.
	 * @param string|null $json Settings JSON.
	 * @return array<string, mixed>
	 */
	public static function decode( ?string $json ): array {
		$decoded = ( ! empty( $json ) ) ? json_decode( $json, true ) : array();

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Merge parsed settings with defaults.
	 *
	 * @param array<string, mixed> $settings User settings.
	 * @return array<string, mixed>
	 */
	private static function merge_with_defaults( array $settings ): array {
		$defaults = self::defaults();

		// Grades and categories are read through club_grades() and
		// get_categories(), which fall back to the club's lists, so the
		// built-in lists aren't filled in.
		unset( $defaults['grades'], $defaults['categories'] );

		return self::with_resize_sizes( self::merge_recursive( $defaults, $settings ) );
	}

	/**
	 * Settings with their resize width and height kept to what the form allows.
	 *
	 * Only these two are checked on read: sites that saved a blank size before
	 * #291 have 0 stored, which turned resizing off. Every number is checked
	 * on save.
	 *
	 * @param array<string, mixed> $settings Settings merged with the defaults.
	 * @return array<string, mixed>
	 */
	private static function with_resize_sizes( array $settings ): array {
		foreach ( array( 'max_width', 'max_height' ) as $key ) {
			$settings['upload'][ $key ] = self::number_in_range( 'upload', $key, $settings['upload'][ $key ] );
		}

		return $settings;
	}

	/**
	 * Merge stored settings over defaults, key by key.
	 *
	 * A default that's a list, such as the score matrix, is replaced whole.
	 * array_replace_recursive() would merge it by position, so a stored
	 * [10, 8, 6] would keep the default's trailing 6 and 5. A section such
	 * as `voting` is merged key by key. An empty stored array keeps its
	 * default, so a section stored as [] by wp_json_encode() is filled in,
	 * and an empty score matrix can't leave voting with no scores. An empty
	 * default counts as a list, so a map that must merge with its default
	 * needs at least one default key.
	 *
	 * @since 0.4.0
	 * @param array<string, mixed> $defaults Default values.
	 * @param array<string, mixed> $stored   Stored values.
	 * @return array<string, mixed>
	 */
	private static function merge_recursive( array $defaults, array $stored ): array {
		foreach ( $stored as $key => $value ) {
			if ( array() === $value && is_array( $defaults[ $key ] ?? null ) ) {
				continue;
			}

			if ( is_array( $value ) && is_array( $defaults[ $key ] ?? null ) && ! array_is_list( $defaults[ $key ] ) ) {
				$value = self::merge_recursive( $defaults[ $key ], $value );
			}

			$defaults[ $key ] = $value;
		}

		return $defaults;
	}

	/**
	 * Validate settings array.
	 *
	 * Expects settings built from a form, which always carry a `categories`
	 * key. Parsed settings may not have one; read those with get_categories().
	 *
	 * @param array<string, mixed> $settings      Settings to validate.
	 * @param bool                 $club_settings True for the club's settings, which need at
	 *                                            least one category and a valid grade list;
	 *                                            false for a competition's.
	 * @return true|WP_Error
	 */
	public static function validate( array $settings, bool $club_settings = true ) {
		if ( ! isset( $settings['categories'] ) || ! is_array( $settings['categories'] ) ) {
			return new WP_Error( 'invalid_categories', __( 'Categories must be an array.', 'photo-competition-manager' ) );
		}

		if ( $club_settings && empty( $settings['categories'] ) ) {
			return new WP_Error( 'missing_categories', __( 'At least one category is required.', 'photo-competition-manager' ) );
		}

		foreach ( $settings['categories'] as $index => $category ) {
			if ( ! is_array( $category ) ) {
				return new WP_Error(
					'invalid_category',
					sprintf(
						/* translators: %d: category index */
						__( 'Category %d must be an array.', 'photo-competition-manager' ),
						$index
					)
				);
			}

			if ( empty( $category['slug'] ) || empty( $category['label'] ) ) {
				return new WP_Error(
					'missing_category_fields',
					sprintf(
						/* translators: %d: category index */
						__( 'Category %d must have slug and label.', 'photo-competition-manager' ),
						$index
					)
				);
			}

			if ( ! isset( $category['quota'] ) || ! is_numeric( $category['quota'] ) || $category['quota'] < self::NUMBER_RANGES['categories']['quota']['min'] ) {
				return new WP_Error(
					'invalid_quota',
					sprintf(
						/* translators: %s: category label */
						__( 'Category "%s" must have a quota of at least 1.', 'photo-competition-manager' ),
						$category['label']
					)
				);
			}
		}

		// Grades belong to the club, so only the club's settings carry them.
		if ( $club_settings ) {
			$grades_valid = self::validate_grades( $settings );
			if ( true !== $grades_valid ) {
				return $grades_valid;
			}
		}

		if ( isset( $settings['upload']['max_file_size_mb'] ) ) {
			if ( ! is_numeric( $settings['upload']['max_file_size_mb'] ) || $settings['upload']['max_file_size_mb'] < self::NUMBER_RANGES['upload']['max_file_size_mb']['min'] ) {
				return new WP_Error( 'invalid_file_size', __( 'Max file size must be at least 1 MB.', 'photo-competition-manager' ) );
			}
		}

		if ( isset( $settings['voting']['score_matrix'] ) ) {
			if ( ! is_array( $settings['voting']['score_matrix'] ) || empty( $settings['voting']['score_matrix'] ) ) {
				return new WP_Error( 'invalid_score_matrix', __( 'Score matrix must be a non-empty array.', 'photo-competition-manager' ) );
			}
		}

		if ( isset( $settings['voting']['password'] ) && ! is_string( $settings['voting']['password'] ) ) {
			return new WP_Error( 'invalid_voting_password', __( 'Voting password must be a string.', 'photo-competition-manager' ) );
		}

		if ( isset( $settings['voting']['auth_mode'] ) ) {
			if ( ! in_array( $settings['voting']['auth_mode'], self::AUTH_MODES, true ) ) {
				return new WP_Error( 'invalid_auth_mode', __( 'Voting auth mode must be "password", "token" or "judges".', 'photo-competition-manager' ) );
			}
		}

		if ( isset( $settings['voting']['ui_type'] ) ) {
			$valid_ui_types = array( 'default', 'buttons', 'dropdown' );
			if ( ! in_array( $settings['voting']['ui_type'], $valid_ui_types, true ) ) {
				return new WP_Error( 'invalid_voting_ui_type', __( 'Voting UI type must be "default", "buttons", or "dropdown".', 'photo-competition-manager' ) );
			}
		}

		foreach ( array( 'substitutes', 'photographer_limit' ) as $key ) {
			if ( isset( $settings['interclub'][ $key ] ) && ( ! is_int( $settings['interclub'][ $key ] ) || $settings['interclub'][ $key ] < self::NUMBER_RANGES['interclub'][ $key ]['min'] ) ) {
				return new WP_Error( 'invalid_interclub', __( 'Substitutes and the most images per photographer must be whole numbers, 0 or more.', 'photo-competition-manager' ) );
			}
		}

		if ( isset( $settings['slideshow']['progress_meter_type'] ) ) {
			if ( ! in_array( $settings['slideshow']['progress_meter_type'], self::METER_TYPES, true ) ) {
				return new WP_Error( 'invalid_meter_type', __( 'Progress meter type must be "bar", "line", "dots", or "radial".', 'photo-competition-manager' ) );
			}
		}

		return true;
	}

	/**
	 * Validate the club's grade list.
	 *
	 * @since 0.4.0
	 * @param array<string, mixed> $settings Club settings to validate.
	 * @return true|WP_Error
	 */
	public static function validate_grades( array $settings ) {
		if ( ! isset( $settings['grades'] ) || ! is_array( $settings['grades'] ) ) {
			return new WP_Error( 'invalid_grades', __( 'Grades must be an array.', 'photo-competition-manager' ) );
		}

		if ( empty( $settings['grades'] ) ) {
			return new WP_Error( 'missing_grades', __( 'At least one grade is required.', 'photo-competition-manager' ) );
		}

		$seen_labels = array();
		$seen_slugs  = array();

		foreach ( $settings['grades'] as $index => $grade ) {
			if ( ! is_array( $grade ) ) {
				return new WP_Error(
					'invalid_grade',
					sprintf(
						/* translators: %d: grade index */
						__( 'Grade %d must be an array.', 'photo-competition-manager' ),
						$index
					)
				);
			}

			if ( empty( $grade['slug'] ) || empty( $grade['label'] ) ) {
				return new WP_Error(
					'missing_grade_fields',
					sprintf(
						/* translators: %d: grade index */
						__( 'Grade %d must have slug and label.', 'photo-competition-manager' ),
						$index
					)
				);
			}

			// Ignores case and accents, so "Ógánach" and "oganach" clash.
			$label_key = sanitize_title( $grade['label'] );
			if ( isset( $seen_labels[ $label_key ] ) || isset( $seen_slugs[ $grade['slug'] ] ) ) {
				return new WP_Error(
					'duplicate_grade',
					sprintf(
						/* translators: %s: grade label */
						__( 'The grade "%s" clashes with another grade. Each grade needs its own name.', 'photo-competition-manager' ),
						$grade['label']
					)
				);
			}

			$seen_labels[ $label_key ]    = true;
			$seen_slugs[ $grade['slug'] ] = true;
		}

		return true;
	}

	/**
	 * A type's settings with defaults filled in, for exactly the keys a type holds.
	 *
	 * @since 0.4.0
	 * @param object $type Type row, with its settings decoded to an array.
	 * @return array<string, mixed>
	 */
	public static function type_settings( object $type ): array {
		$stored = is_array( $type->settings ?? null ) ? $type->settings : array();
		$merged = self::with_resize_sizes( self::merge_recursive( self::defaults(), $stored ) );

		return array_intersect_key( $merged, array_flip( self::TYPE_KEYS ) );
	}

	/**
	 * Validate the settings a type holds.
	 *
	 * @since 0.4.0
	 * @param array<string, mixed> $settings Settings to validate.
	 * @return true|WP_Error
	 */
	public static function validate_type_settings( array $settings ) {
		if ( isset( $settings['categories'] ) && is_array( $settings['categories'] ) && empty( $settings['categories'] ) ) {
			return new WP_Error( 'missing_categories', __( 'At least one category is required.', 'photo-competition-manager' ) );
		}

		// The slideshow leads live judging, and it shows one category.
		if ( ! empty( $settings['voting']['live_judging'] ) && ! empty( $settings['voting']['several_categories'] ) ) {
			return new WP_Error( 'live_judging_one_category', __( 'Judges score live one category at a time, so "Judges score live" and "Let several categories take votes at once" can\'t both be on.', 'photo-competition-manager' ) );
		}

		// A judge scoring live has the image only while the slideshow shows it, with no time to write.
		if ( ! empty( $settings['voting']['live_judging'] ) && ! empty( $settings['voting']['written_critiques'] ) ) {
			return new WP_Error( 'live_judging_no_critiques', __( 'Judges scoring live have no time to write, so "Judges score live" and "Judges write critiques" can\'t both be on.', 'photo-competition-manager' ) );
		}

		return self::validate( $settings, false );
	}

	/**
	 * The settings a new competition of a type starts with.
	 *
	 * Competitions keep their own copy of the club's upload and voting page links.
	 *
	 * @since 0.4.0
	 * @param object $type Type row.
	 * @return array<string, mixed>
	 */
	public static function settings_for_new_competition( object $type ): array {
		$settings         = self::type_settings( $type );
		$settings['urls'] = array_intersect_key( self::global_settings()['urls'] ?? array(), array_flip( self::COMPETITION_PAGES ) );

		return $settings;
	}

	/**
	 * Encode settings to JSON.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return string
	 */
	public static function encode( array $settings ): string {
		return wp_json_encode( $settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Get categories from settings.
	 *
	 * A competition with no categories of its own uses the club's.
	 *
	 * @param array<string, mixed> $settings Parsed settings.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_categories( array $settings ): array {
		return ! empty( $settings['categories'] ) ? $settings['categories'] : self::club_categories();
	}

	/**
	 * The club's category list, or the built-in one if the club has none saved.
	 *
	 * @since 0.4.0
	 * @return array<int, array<string, mixed>>
	 */
	public static function club_categories(): array {
		$categories = self::parse_without_pages( self::stored_club_settings() )['categories'] ?? array();

		return ! empty( $categories ) ? $categories : self::defaults()['categories'];
	}

	/**
	 * The awards a competition or type gives in each category and grade, in
	 * the order they're shown. Two can have the same name, so an award is only
	 * ever known by its ID, which it keeps when it's renamed.
	 *
	 * @since 0.7.0
	 *
	 * @param array<string, mixed> $settings Competition or type settings, parsed or as stored.
	 * @return array<string, string> Award ID => name. The default awards when the settings list none.
	 */
	public static function awards( array $settings ): array {
		$defaults = self::default_awards();
		$awards   = array();
		foreach ( $settings['voting']['awards'] ?? array() as $award ) {
			$awards[ $award['id'] ] = '' !== $award['name'] ? $award['name'] : $defaults[ $award['id'] ];
		}

		return $awards ? $awards : $defaults;
	}

	/**
	 * The awards given unless a club makes its own list. Awards already saved
	 * and the badge colours go by these IDs.
	 *
	 * @return array<string, string> Award ID => name.
	 */
	private static function default_awards(): array {
		return array(
			'gold'         => __( 'Gold', 'photo-competition-manager' ),
			'silver'       => __( 'Silver', 'photo-competition-manager' ),
			'bronze'       => __( 'Bronze', 'photo-competition-manager' ),
			'honourable_1' => __( 'Honourable Mention 1', 'photo-competition-manager' ),
			'honourable_2' => __( 'Honourable Mention 2', 'photo-competition-manager' ),
		);
	}

	/**
	 * Sanitize the list of awards posted from a settings form, to store as the
	 * `awards` of the voting settings.
	 *
	 * An award posted with a blank name is left out. One that isn't on the
	 * current list is new, and gets an ID no award has had before: Undo on the
	 * Awards page can still remember one that has since been removed.
	 *
	 * @since 0.7.0
	 *
	 * @param array<int|string, mixed> $posted  Posted names, keyed by award ID, or by anything else for a new award.
	 * @param array<string, mixed>     $current Current settings.
	 * @return array<int, array{id: string, name: string}> A default award's name is '' until it's renamed, so it's still
	 *                                                     translated. Empty for the default awards.
	 */
	public static function sanitize_awards( array $posted, array $current ): array {
		$known    = self::awards( $current );
		$defaults = self::default_awards();
		$awards   = array();

		foreach ( $posted as $id => $name ) {
			$name = is_string( $name ) ? trim( mb_substr( sanitize_text_field( $name ), 0, self::MAX_AWARD_NAME_LENGTH ) ) : '';
			if ( '' === $name ) {
				continue;
			}

			if ( ! isset( $known[ $id ] ) ) {
				$id = 'award_' . bin2hex( random_bytes( 6 ) );
			}

			$awards[] = array(
				'id'   => $id,
				'name' => ( $defaults[ $id ] ?? null ) === $name ? '' : $name,
			);
		}

		return array_slice( $awards, 0, self::MAX_AWARDS );
	}

	/**
	 * Whether a stored voting password is a legacy hash, from before
	 * passwords were kept readable, rather than the password itself.
	 *
	 * @since 0.5.0
	 *
	 * @param string $password Stored voting password.
	 * @return bool
	 */
	public static function is_legacy_password_hash( string $password ): bool {
		return (bool) preg_match( '/^\$P\$|\$wp\$/', $password );
	}

	/**
	 * Find a category's configuration by slug.
	 *
	 * @param array<string, mixed> $settings Parsed settings.
	 * @param string               $slug     Category slug.
	 * @return array<string, mixed>|null Category config, or null if the slug is not configured.
	 */
	public static function find_category( array $settings, string $slug ): ?array {
		foreach ( self::get_categories( $settings ) as $category ) {
			if ( $category['slug'] === $slug ) {
				return $category;
			}
		}

		return null;
	}

	/**
	 * The club's grade list.
	 *
	 * @since 0.4.0
	 * @return array<int, array{label: string, slug: string}>
	 */
	public static function club_grades(): array {
		return self::global_settings()['grades'] ?? self::defaults()['grades'];
	}

	/**
	 * The club's grades as slug => label.
	 *
	 * @since 0.4.0
	 * @return array<string, string>
	 */
	public static function grade_labels(): array {
		return array_column( self::club_grades(), 'label', 'slug' );
	}

	/**
	 * A competition's categories as slug => label.
	 *
	 * @since 0.7.0
	 * @param array<string, mixed> $settings Parsed competition settings.
	 * @return array<string, string>
	 */
	public static function category_labels( array $settings ): array {
		return array_column( self::get_categories( $settings ), 'label', 'slug' );
	}

	/**
	 * Whether a slug is one of the club's grades.
	 *
	 * @since 0.4.0
	 * @param string $slug Grade slug.
	 * @return bool
	 */
	public static function is_club_grade( string $slug ): bool {
		return in_array( $slug, wp_list_pluck( self::club_grades(), 'slug' ), true );
	}

	/**
	 * Find the club grade a label or slug names, ignoring case and accents.
	 *
	 * Labels are checked before slugs. A renamed grade keeps its old slug, so
	 * a new grade given the old name must still win on its label.
	 *
	 * @since 0.4.0
	 * @param string $label_or_slug Grade label or slug, as typed into a CSV file.
	 * @return string|null The grade's slug, or null if no club grade matches.
	 */
	public static function find_club_grade_slug( string $label_or_slug ): ?string {
		$wanted = sanitize_title( $label_or_slug );
		$grades = self::club_grades();

		if ( '' === $wanted ) {
			return null;
		}

		foreach ( $grades as $grade ) {
			if ( sanitize_title( $grade['label'] ) === $wanted ) {
				return $grade['slug'];
			}
		}

		foreach ( $grades as $grade ) {
			if ( $grade['slug'] === $wanted ) {
				return $grade['slug'];
			}
		}

		return null;
	}

	/**
	 * Sanitize grade rows posted from a settings form.
	 *
	 * An existing grade posts its slug, which stays put when the label is
	 * renamed so its members stay in it. A grade added in the browser has no
	 * slug yet, and gets one made from its label, with a number added if a
	 * renamed grade still holds that slug.
	 *
	 * A new slug is a plain key (a-z, 0-9, - and _) so every form that posts
	 * it keeps it: sanitize_title() %-encodes a label with no Latin spelling,
	 * such as Greek, and sanitize_text_field() strips that to nothing. A slug
	 * made %-encoded before 0.6.0 is kept, so its members stay in the grade.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 New slugs are plain keys.
	 * @param array<int, mixed> $rows Posted grade rows.
	 * @return array<int, array{label: string, slug: string}>
	 */
	public static function sanitize_grades( array $rows ): array {
		$rows = array_filter(
			$rows,
			static function ( $row ) {
				return isset( $row['label'] );
			}
		);

		$grades = array();
		foreach ( $rows as $row ) {
			$grades[] = array(
				'label' => sanitize_text_field( $row['label'] ),
				'slug'  => sanitize_title( $row['slug'] ?? '' ),
			);
		}

		$taken = array_filter( wp_list_pluck( $grades, 'slug' ) );

		foreach ( $grades as $index => $grade ) {
			if ( '' !== $grade['slug'] ) {
				continue;
			}

			$base   = sanitize_key( sanitize_title( $grade['label'] ) );
			$slug   = $base;
			$suffix = 1;
			while ( in_array( $slug, $taken, true ) ) {
				++$suffix;
				$slug = $base . '-' . $suffix;
			}

			$grades[ $index ]['slug'] = $slug;
			$taken[]                  = $slug;
		}

		return $grades;
	}

	/**
	 * How many substitutes each panel takes: none unless it's an interclub
	 * competition, whatever number the type keeps for when it is.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $settings Parsed settings.
	 * @return int
	 */
	public static function substitutes( array $settings ): int {
		return empty( $settings['interclub']['enabled'] ) ? 0 : (int) $settings['interclub']['substitutes'];
	}

	/**
	 * Whether a competition's entrants are clubs.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function is_interclub( object $competition ): bool {
		return ! empty( self::parse( $competition->settings )['interclub']['enabled'] );
	}

	/**
	 * Whether a competition type's entrants are clubs.
	 *
	 * @since 0.6.0
	 *
	 * @param object $type Type row, from Competition_Types_Repository.
	 * @return bool
	 */
	public static function type_is_interclub( object $type ): bool {
		return ! empty( self::type_settings( $type )['interclub']['enabled'] );
	}

	/**
	 * A number kept within its range in NUMBER_RANGES.
	 *
	 * A blank, or a 0 or negative number where the range doesn't allow 0,
	 * falls back to the default: a blank field used to save 0, and a resize
	 * size of 0 turned resizing off.
	 *
	 * @since 0.5.0
	 *
	 * @param string $section Settings section, e.g. 'upload'.
	 * @param string $key     Key within the section, e.g. 'max_width'.
	 * @param mixed  $value   Posted or stored value.
	 * @return int
	 */
	public static function number_in_range( string $section, string $key, $value ): int {
		$range  = self::NUMBER_RANGES[ $section ][ $key ];
		$number = is_numeric( $value ) ? (int) $value : null;

		if ( null === $number || ( $number <= 0 && $range['min'] > 0 ) ) {
			return (int) ( $range['default'] ?? self::defaults()[ $section ][ $key ] );
		}

		$number = max( $range['min'], $number );

		return isset( $range['max'] ) ? min( $range['max'], $number ) : $number;
	}

	/**
	 * The min, max and step attributes of each number input in a section.
	 *
	 * @since 0.5.0
	 *
	 * @param string $section Settings section, e.g. 'upload'.
	 * @return array<string, string> Escaped attributes, keyed like the section's settings.
	 */
	public static function number_attributes( string $section ): array {
		$attributes = array();
		foreach ( self::NUMBER_RANGES[ $section ] as $key => $range ) {
			$attributes[ $key ] = 'min="' . esc_attr( (string) $range['min'] ) . '"'
				. ( isset( $range['max'] ) ? ' max="' . esc_attr( (string) $range['max'] ) . '"' : '' )
				. ' step="' . esc_attr( (string) $range['step'] ) . '"';
		}

		return $attributes;
	}

	/**
	 * Get upload constraints from settings.
	 *
	 * @param array<string, mixed> $settings Parsed settings.
	 * @return array<string, mixed>
	 */
	public static function get_upload_constraints( array $settings ): array {
		return $settings['upload'] ?? self::defaults()['upload'];
	}

	/**
	 * The per-file upload limit that's really enforced: the lowest of the
	 * competition's limit, upload_max_filesize and post_max_size. PHP
	 * refuses a bigger file before WordPress sees it.
	 *
	 * Reads PHP's settings directly, not wp_max_upload_size(), which
	 * multisite caps at the network's upload limit and the site's space
	 * quota. The plugin applies neither.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $upload_constraints Upload constraints from get_upload_constraints().
	 * @return int The limit, in bytes.
	 */
	public static function enforced_max_file_size( array $upload_constraints ): int {
		$competition_limit = (int) ( $upload_constraints['max_file_size_mb'] ?? self::defaults()['upload']['max_file_size_mb'] ) * MB_IN_BYTES;
		$php_limit         = self::php_upload_limit( (string) ini_get( 'upload_max_filesize' ), (string) ini_get( 'post_max_size' ) );

		/**
		 * Filters the server's per-file upload limit. Lower it when something in
		 * front of PHP, such as a proxy, refuses smaller files than PHP would.
		 * Raising it above PHP's limit makes the upload page promise a size
		 * PHP will refuse.
		 *
		 * @since 0.4.0
		 *
		 * @param int $server_limit The lower of PHP's upload_max_filesize and post_max_size, in bytes. 0 or less is no limit.
		 */
		$server_limit = (int) apply_filters( 'photo_competition_manager_server_upload_limit', $php_limit );

		return self::lowest_limit( $competition_limit, $server_limit );
	}

	/**
	 * The largest file PHP accepts in an upload: the lower of upload_max_filesize
	 * and post_max_size, ignoring either when it's 0 or less (no limit).
	 *
	 * @since 0.4.0
	 *
	 * @param string $upload_max_filesize PHP's upload_max_filesize, such as "8M".
	 * @param string $post_max_size       PHP's post_max_size, such as "8M".
	 * @return int The limit, in bytes, or 0 when there is none.
	 */
	public static function php_upload_limit( string $upload_max_filesize, string $post_max_size ): int {
		return self::lowest_limit( wp_convert_hr_to_bytes( $upload_max_filesize ), wp_convert_hr_to_bytes( $post_max_size ) );
	}

	/**
	 * The lowest of some size limits, ignoring any of 0 or less, which PHP reads as no limit.
	 *
	 * @since 0.4.0
	 *
	 * @param int ...$limits Limits, in bytes.
	 * @return int The lowest limit, or 0 when there is none.
	 */
	private static function lowest_limit( int ...$limits ): int {
		$limits = array_filter(
			$limits,
			static function ( int $limit ): bool {
				return $limit > 0;
			}
		);

		return $limits ? min( $limits ) : 0;
	}

	/**
	 * Get voting configuration from settings.
	 *
	 * @param array<string, mixed> $settings Parsed settings.
	 * @return array<string, mixed>
	 */
	public static function get_voting_config( array $settings ): array {
		return $settings['voting'] ?? self::defaults()['voting'];
	}

	/**
	 * Get resolved voting UI type.
	 *
	 * @param array<string, mixed> $settings Competition settings array.
	 * @return string 'buttons' or 'dropdown'.
	 */
	public static function get_voting_ui_type( array $settings ): string {
		$voting_config = self::get_voting_config( $settings );
		$ui_type       = $voting_config['ui_type'] ?? 'default';

		if ( in_array( $ui_type, array( 'buttons', 'dropdown' ), true ) ) {
			return $ui_type;
		}

		$global_ui_type = get_option( 'photo_comp_voting_ui_type', 'buttons' );

		return in_array( $global_ui_type, array( 'buttons', 'dropdown' ), true ) ? $global_ui_type : 'buttons';
	}

	/**
	 * Auto-detect page URLs by searching for shortcodes if URLs are not set.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return array<string, mixed> Settings with auto-detected URLs.
	 */
	private static function auto_detect_page_urls( array $settings ): array {
		if ( ! isset( $settings['urls'] ) ) {
			$settings['urls'] = array();
		}

		foreach ( self::PAGE_SHORTCODES as $url_key => $shortcode_tag ) {
			if ( empty( $settings['urls'][ $url_key ] ) ) {
				$url = self::find_page_url_with_shortcode( $shortcode_tag );
				if ( ! empty( $url ) ) {
					$settings['urls'][ $url_key ] = $url;
				}
			}
		}

		return $settings;
	}

	/**
	 * The URL of a competition's voting, upload, results or top 3 page.
	 *
	 * Every email with a page link, the Members screen and the reminder job
	 * use this, so a competition always gets the same link. It takes the
	 * address saved_page() finds or, when none is saved, a published page
	 * containing the page's shortcode.
	 *
	 * A dead saved address means there's no page. Nothing else is tried, so
	 * members are never quietly sent to a page the admin didn't choose;
	 * dead_page_saved_in() says where the address can be corrected.
	 *
	 * @since 0.4.0
	 * @since 0.8.0 Returns '' when the saved address is dead, and takes the results and top 3 pages from the club's settings only.
	 * @param string      $page        'voting_page', 'upload_page', 'results_page' or 'top3_page'.
	 * @param object|null $competition Competition row, or null for the club's page.
	 * @return string The page URL, or '' when no page can be found.
	 */
	public static function page_url( string $page, ?object $competition = null ): string {
		$url = self::saved_page( $page, $competition )['url'];

		if ( '' === $url && isset( self::PAGE_SHORTCODES[ $page ] ) ) {
			$url = self::find_page_url_with_shortcode( self::PAGE_SHORTCODES[ $page ] );
		} elseif ( self::is_dead_address( $url ) ) {
			$url = '';
		}

		if ( 'upload_page' === $page ) {
			/**
			 * Filters the upload page URL that members' upload links are built on.
			 *
			 * @since 0.3.0
			 * @since 0.4.0 Runs on every upload link, and may be passed ''.
			 * @since 0.8.0 Passed '' when the saved page isn't published.
			 *
			 * @param string      $url         Upload page URL, or '' when none was found.
			 * @param object|null $competition Competition row.
			 */
			$url = (string) apply_filters( 'photo_competition_manager_upload_page_url', $url, $competition );
		}

		return $url;
	}

	/**
	 * Where the dead address is saved, when that's why page_url() finds no page.
	 *
	 * @since 0.8.0
	 * @param string      $page        'voting_page', 'upload_page', 'results_page' or 'top3_page'.
	 * @param object|null $competition Competition row, or null for the club's page.
	 * @return string 'competition' or 'settings', or '' when there's a page or no address is saved.
	 */
	public static function dead_page_saved_in( string $page, ?object $competition = null ): string {
		$saved = self::saved_page( $page, $competition );

		return self::is_dead_address( $saved['url'] ) && '' === self::page_url( $page, $competition ) ? $saved['in'] : '';
	}

	/**
	 * Why there's no page to link to, once page_url() has found none.
	 *
	 * @since 0.8.0
	 * @param string      $page        'voting_page', 'upload_page' or 'results_page'.
	 * @param object|null $competition Competition row, or null for the club's page.
	 * @param string      $not_set     What to say when no address is saved.
	 * @return string The saved page isn't published or has a new address, and where to correct it, or $not_set.
	 */
	public static function no_page_reason( string $page, ?object $competition, string $not_set ): string {
		$names = array(
			'upload_page'  => _x( 'upload', 'the upload page', 'photo-competition-manager' ),
			'voting_page'  => _x( 'voting', 'the voting page', 'photo-competition-manager' ),
			'results_page' => _x( 'results', 'the results page', 'photo-competition-manager' ),
		);

		switch ( self::dead_page_saved_in( $page, $competition ) ) {
			case 'competition':
				/* translators: %s: which page, 'upload' or 'voting' */
				return sprintf( __( 'The %s page saved in this competition\'s settings isn\'t published, or its address has changed, so there is no link to it. Publish it again, or correct its address on the competition\'s Settings tab.', 'photo-competition-manager' ), $names[ $page ] );

			case 'settings':
				/* translators: %s: which page, 'upload', 'voting' or 'results' */
				return sprintf( __( 'The %s page saved in Settings isn\'t published, or its address has changed, so there is no link to it. Publish it again, or correct its address in Settings.', 'photo-competition-manager' ), $names[ $page ] );

			default:
				return $not_set;
		}
	}

	/**
	 * A competition's results or top three page with its share link, which
	 * shows its results whoever the club lets see them.
	 *
	 * @since 0.6.0
	 * @param object $competition Competition row.
	 * @param string $page        'results_page' or 'top3_page'.
	 * @return string The URL, or '' when the competition has no share hash or there's no page.
	 */
	public static function share_url( object $competition, string $page = 'results_page' ): string {
		$hash = (string) ( $competition->share_hash ?? '' );
		$url  = '' === $hash ? '' : self::page_url( $page, $competition );

		return '' === $url ? '' : add_query_arg( self::SHARE_PARAM, $hash, $url );
	}

	/**
	 * The address saved for a page: the competition's own, then the club's.
	 *
	 * A competition's copies of the results and top 3 addresses aren't used,
	 * because no screen shows them. It reads the stored settings rather than
	 * parse(), which fills in a shortcode page before the club's setting gets
	 * a say.
	 *
	 * @param string      $page        Settings URL key.
	 * @param object|null $competition Competition row, or null for the club's page.
	 * @return array{url: string, in: string} The address, or '', and 'competition' or 'settings'.
	 */
	private static function saved_page( string $page, ?object $competition ): array {
		if ( $competition && in_array( $page, self::COMPETITION_PAGES, true ) ) {
			$url = self::stored_page_url( $competition->settings ?? '', $page );
			if ( '' !== $url ) {
				return array(
					'url' => $url,
					'in'  => 'competition',
				);
			}
		}

		return array(
			'url' => self::stored_page_url( self::stored_club_settings(), $page ),
			'in'  => 'settings',
		);
	}

	/**
	 * Whether an address belongs to this site but doesn't lead to a published
	 * post or page. Another site's address can't be checked, so it never is.
	 *
	 * Emails look a page up for each member, so the answer is kept until a
	 * post changes.
	 *
	 * @param string $url Saved address, or ''.
	 * @return bool
	 */
	private static function is_dead_address( string $url ): bool {
		if ( '' === $url || ! self::is_on_this_site( $url ) ) {
			return false;
		}

		$last_changed = wp_cache_get_last_changed( 'posts' );
		if ( ! isset( self::$dead_addresses[ $last_changed ] ) ) {
			self::$dead_addresses = array( $last_changed => array() );
		}

		if ( ! isset( self::$dead_addresses[ $last_changed ][ $url ] ) ) {
			// A plain address (?page_id=N) gives its ID back even when the page is gone, so its status decides.
			$post_id = url_to_postid( $url );

			self::$dead_addresses[ $last_changed ][ $url ] = $post_id ? 'publish' !== get_post_status( $post_id ) : ! self::is_moved_page( $url );
		}

		return self::$dead_addresses[ $last_changed ][ $url ];
	}

	/**
	 * Whether an address that leads to no post is the old address of a
	 * published page, moved under another page or out of one, that WordPress
	 * redirects, so links to it still work.
	 *
	 * WordPress also redirects to a page whose name only starts the same. That
	 * could be a different page, so it doesn't count.
	 *
	 * @param string $url Address on this site.
	 * @return bool
	 */
	private static function is_moved_page( string $url ): bool {
		global $wp_rewrite;

		if ( ! $wp_rewrite->using_permalinks() ) {
			return false;
		}

		$home  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path  = substr( (string) wp_parse_url( $url, PHP_URL_PATH ), strlen( $home ) );
		$names = explode( '/', trim( preg_replace( '#^index\.php/#', '', $path ), '/' ) );

		// With these permalinks an old page address isn't taken for a page's, but for a post's. It has to look like one to
		// be redirected: the post's name comes first in them, and there are at most two names in the address.
		if ( $wp_rewrite->use_verbose_page_rules && ( count( $names ) > 2 || ! preg_match( '#^/(?:index\.php/)?%postname%#', $wp_rewrite->permalink_structure ) ) ) {
			return false;
		}

		$name = sanitize_title( end( $names ) );

		return '' !== $name && array() !== get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'name'        => $name,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Whether an address is under this site's, ignoring www. and the scheme
	 * as url_to_postid() does.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function is_on_this_site( string $url ): bool {
		$location = static function ( string $address ): string {
			$parts = wp_parse_url( $address );

			return str_replace( 'www.', '', $parts['host'] ?? '' ) . trailingslashit( $parts['path'] ?? '' );
		};

		return str_starts_with( $location( $url ), $location( home_url() ) );
	}

	/**
	 * A page URL as stored in settings JSON, before any shortcode page is filled in.
	 *
	 * @param string|null $json Settings JSON.
	 * @param string      $page Settings URL key.
	 * @return string The stored URL, or ''.
	 */
	private static function stored_page_url( ?string $json, string $page ): string {
		$url = self::decode( $json )['urls'][ $page ] ?? '';

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Find a page URL that contains a specific shortcode.
	 *
	 * @param string $shortcode_tag The shortcode tag to search for (without brackets).
	 * @return string The page URL if found, empty string otherwise.
	 */
	public static function find_page_url_with_shortcode( string $shortcode_tag ): string {
		if ( empty( $shortcode_tag ) ) {
			return '';
		}

		if ( ! function_exists( 'get_pages' ) || ! function_exists( 'has_shortcode' ) ) {
			return '';
		}

		// Other shortcodes' pages join the request's cache as they're asked for.
		$urls = self::competition_page_urls();
		if ( ! array_key_exists( $shortcode_tag, $urls ) ) {
			$urls[ $shortcode_tag ] = self::find_page_urls( array( $shortcode_tag ) )[ $shortcode_tag ];

			self::$page_urls[ (string) wp_cache_get_last_changed( 'posts' ) ] = $urls;
		}

		return $urls[ $shortcode_tag ];
	}

	/**
	 * Get the URLs of the competition shortcode pages.
	 *
	 * Every parse() looks these up, so they are found in one pass over the
	 * pages and kept for the rest of the request. Any post change bumps the
	 * posts "last changed" time, which makes the next call look again.
	 *
	 * @return array<string, string> Page URLs keyed by shortcode tag.
	 */
	private static function competition_page_urls(): array {
		$last_changed = wp_cache_get_last_changed( 'posts' );

		if ( ! isset( self::$page_urls[ $last_changed ] ) ) {
			self::$page_urls = array( $last_changed => self::find_page_urls( array_values( self::PAGE_SHORTCODES ) ) );
		}

		return self::$page_urls[ $last_changed ];
	}

	/**
	 * Find the first page containing each shortcode, in one pass over the pages.
	 *
	 * @param array<int, string> $shortcode_tags Shortcode tags to search for.
	 * @return array<string, string> Page URLs keyed by shortcode tag, '' when not found.
	 */
	private static function find_page_urls( array $shortcode_tags ): array {
		$urls  = array();
		$pages = get_pages( array( 'number' => 100 ) );

		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			if ( empty( $page->post_content ) ) {
				continue;
			}

			foreach ( $shortcode_tags as $shortcode_tag ) {
				if ( ! isset( $urls[ $shortcode_tag ] ) && has_shortcode( $page->post_content, $shortcode_tag ) ) {
					$url                    = get_permalink( $page->ID );
					$urls[ $shortcode_tag ] = $url ? $url : '';
				}
			}
		}

		return $urls + array_fill_keys( $shortcode_tags, '' );
	}
}
