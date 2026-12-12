<?php
/**
 * Tests for the image permalink.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Frontend\Image_Permalink;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Support\Image_Processor;
use WP_UnitTestCase;

class Image_Permalink_Test extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	private $competition_id;

	/**
	 * @var int
	 */
	private $entry_id;

	/**
	 * Files written by a test.
	 *
	 * @var string[]
	 */
	private $written_files = array();

	public function setUp(): void {
		parent::setUp();

		$this->competition_id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Permalink Comp',
				'slug'      => 'permalink-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
					),
				),
			)
		);

		$this->entry_id = (int) ( new Images_Repository() )->create(
			array(
				'competition_id' => $this->competition_id,
				'member_id'      => 1,
				'category'       => 'colour',
				'filename'       => 'jane-murphy-colour.jpg',
			)
		);

		$folder = wp_upload_dir()['basedir'] . '/competitions/permalink-comp/colour';
		wp_mkdir_p( $folder );
		foreach ( array( 'jane-murphy-colour.jpg', Image_Processor::get_thumbnail_filename( 'jane-murphy-colour.jpg' ) ) as $filename ) {
			$this->written_files[] = $folder . '/' . $filename;
			file_put_contents( $folder . '/' . $filename, 'img' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	public function tearDown(): void {
		parent::tearDown();

		foreach ( $this->written_files as $file ) {
			wp_delete_file( $file );
		}
	}

	public function test_public_urls_use_entry_id_not_filename(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$urls = ( new Entries() )->public_urls( ( new Competitions_Repository() )->find( $this->competition_id ), ( new Images_Repository() )->find( $this->entry_id ) );

		$this->assertStringContainsString( '/photocomp-image/' . $this->entry_id . '/?v=', $urls['full'] );
		$this->assertStringContainsString( '/photocomp-image/' . $this->entry_id . '/thumb/?v=', $urls['thumb'] );
		$this->assertStringNotContainsString( 'jane-murphy', $urls['full'] . $urls['thumb'] );
	}

	public function test_public_urls_use_query_args_on_plain_permalinks(): void {
		$this->set_permalink_structure( '' );
		$urls = ( new Entries() )->public_urls( ( new Competitions_Repository() )->find( $this->competition_id ), ( new Images_Repository() )->find( $this->entry_id ) );

		$this->assertStringNotContainsString( '/photocomp-image/', $urls['full'] . $urls['thumb'] );
		$this->assertStringNotContainsString( 'jane-murphy', $urls['full'] . $urls['thumb'] );
		parse_str( (string) wp_parse_url( $urls['full'], PHP_URL_QUERY ), $full );
		parse_str( (string) wp_parse_url( $urls['thumb'], PHP_URL_QUERY ), $thumb );
		$this->assertSame( (string) $this->entry_id, $full['photocomp_image'] );
		$this->assertArrayNotHasKey( 'photocomp_image_size', $full );
		$this->assertArrayHasKey( 'v', $full );
		$this->assertSame( (string) $this->entry_id, $thumb['photocomp_image'] );
		$this->assertSame( 'thumb', $thumb['photocomp_image_size'] );
		$this->assertArrayHasKey( 'v', $thumb );
	}

	public function test_public_urls_are_empty_when_the_file_is_missing(): void {
		wp_delete_file( $this->written_files[1] );

		$urls = ( new Entries() )->public_urls( ( new Competitions_Repository() )->find( $this->competition_id ), ( new Images_Repository() )->find( $this->entry_id ) );

		$this->assertNotSame( '', $urls['full'] );
		$this->assertSame( '', $urls['thumb'] );
	}

	public function test_resolve_finds_the_full_image_and_the_thumbnail(): void {
		$permalink = new Image_Permalink();

		$this->assertSame( $this->written_files[0], $permalink->resolve( $this->entry_id, '' ) );
		$this->assertSame( $this->written_files[1], $permalink->resolve( $this->entry_id, 'thumb' ) );
	}

	/**
	 * These three cover what resolve() refuses, which serve() then 404s.
	 *
	 * Accepted gap: the status_header( 404 ) in serve() isn't tested, because
	 * serve() exits. A missing 404 would show a broken image, not leak one.
	 */
	public function test_an_unknown_entry_has_no_file_to_serve(): void {
		$this->assertNull( ( new Image_Permalink() )->resolve( $this->entry_id + 1000, '' ) );
	}

	public function test_an_entry_in_a_deleted_competition_has_no_file_to_serve(): void {
		$this->assertTrue( ( new Competitions_Repository() )->archive( $this->competition_id ) );

		$this->assertNull( ( new Image_Permalink() )->resolve( $this->entry_id, '' ) );
	}

	public function test_an_entry_whose_file_is_missing_has_no_file_to_serve(): void {
		wp_delete_file( $this->written_files[0] );

		$this->assertNull( ( new Image_Permalink() )->resolve( $this->entry_id, '' ) );
	}

	public function test_the_permalink_is_routed_to_the_entry_and_size(): void {
		// The plugin the test suite loaded has hooked it already.
		remove_action( 'init', array( Image_Permalink::class, 'add_rewrite_rule' ) );
		( new Image_Permalink() )->register();
		Image_Permalink::add_rewrite_rule();
		$this->set_permalink_structure( '/%postname%/' );

		$this->assertNotFalse( has_action( 'init', array( Image_Permalink::class, 'add_rewrite_rule' ) ), 'register() must add the rule on init, or the next flush drops it.' );

		$this->go_to( home_url( '/photocomp-image/12/thumb/' ) );

		$this->assertSame( '12', get_query_var( Image_Permalink::QUERY_VAR ) );
		$this->assertSame( 'thumb', get_query_var( Image_Permalink::SIZE_QUERY_VAR ) );
	}
}
