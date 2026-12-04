<?php
/**
 * Integration tests for TTM\Core\Query\Search: the main search query's filters and sort, and
 * the facets counted from WordPress when Jetpack Search is not the engine.
 *
 * @package TTM\Tests\Integration\Query
 */

declare( strict_types=1 );

use TTM\Core\Config;
use TTM\Core\Query\Search;

class SearchTest extends TTM_IntegrationTestCase {

	private function category_id( string $slug, string $name ): int {
		$term = term_exists( $slug, 'category' );
		if ( $term ) {
			return (int) $term['term_id'];
		}

		return (int) wp_insert_term( $name, 'category', [ 'slug' => $slug ] )['term_id'];
	}

	/**
	 * Three posts matching "needle": Technology 2026, Technology + Security 2026 (in a series),
	 * Security 2024. One post that does not match.
	 *
	 * @return int[] The three matching ids, in that order.
	 */
	private function fixtures(): array {
		$tech     = $this->category_id( 'technology', 'Technology' );
		$security = $this->category_id( 'security', 'Security' );
		$series   = (int) wp_insert_term( 'Hardening', 'series', [ 'slug' => 'hardening' ] )['term_id'];

		$a = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_title'    => 'Needle one',
				'post_category' => [ $tech ],
				'post_date'     => '2026-03-01 08:00:00',
			]
		);
		$b = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_title'    => 'Needle two',
				'post_category' => [ $tech, $security ],
				'post_date'     => '2026-05-01 08:00:00',
			]
		);
		$c = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_title'    => 'Needle three',
				'post_category' => [ $security ],
				'post_date'     => '2024-05-01 08:00:00',
			]
		);
		wp_set_object_terms( $b, [ $series ], 'series' );

		self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_title'    => 'Haystack',
				'post_category' => [ $tech ],
			]
		);

		return [ $a, $b, $c ];
	}

	/**
	 * The main query's post ids for a URL.
	 *
	 * @param string $url URL to visit.
	 * @return int[]
	 */
	private function ids( string $url ): array {
		// A full URL: go_to() fills $_GET (the filters) only when the URL has a scheme.
		$this->go_to( home_url( $url ) );

		return array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function tear_down(): void {
		$_GET = [];
		parent::tear_down();
	}

	public function test_search_uses_its_own_page_size(): void {
		$this->fixtures();
		$this->ids( '/?s=needle' );

		$this->assertSame( (int) Config::get( 'search.per_page' ), (int) $GLOBALS['wp_query']->get( 'posts_per_page' ) );
	}

	public function test_an_empty_query_matches_nothing(): void {
		$this->fixtures();

		$this->assertSame( [], $this->ids( '/?s=' ) );
		$this->assertSame( [], $this->ids( '/?s=%20%20' ) );
		$this->assertSame( 0, Search::found() );
	}

	public function test_section_and_year_narrow_the_results(): void {
		[ $a, $b, $c ] = $this->fixtures();

		$this->assertEqualsCanonicalizing( [ $a, $b, $c ], $this->ids( '/?s=needle' ) );
		$this->assertEqualsCanonicalizing( [ $b, $c ], $this->ids( '/?s=needle&section=security' ) );
		$this->assertEqualsCanonicalizing( [ $a, $b ], $this->ids( '/?s=needle&yr=2026' ) );
		$this->assertSame( [ $c ], $this->ids( '/?s=needle&section=security&yr=2024' ) );
	}

	/**
	 * A filtered search is still the search page: the section must not turn the request into
	 * a category archive (template, kicker and feed link all read those flags).
	 */
	public function test_filters_do_not_change_what_kind_of_page_it_is(): void {
		$this->fixtures();
		$this->ids( '/?s=needle&section=security&yr=2024' );

		$this->assertTrue( is_search() );
		$this->assertFalse( is_category() );
		$this->assertFalse( is_date() );
	}

	public function test_unknown_filter_values_are_ignored(): void {
		[ $a, $b, $c ] = $this->fixtures();

		$this->assertEqualsCanonicalizing( [ $a, $b, $c ], $this->ids( '/?s=needle&section=nope&yr=abcd&sort=oldest' ) );
	}

	public function test_sort_newest_orders_by_date(): void {
		[ $a, $b, $c ] = $this->fixtures();

		$this->assertSame( [ $b, $a, $c ], $this->ids( '/?s=needle&sort=newest' ) );
	}

	public function test_url_keeps_the_query_and_changes_one_filter(): void {
		$this->fixtures();
		$this->ids( '/?s=needle+two&section=security&yr=2026' );

		$this->assertSame( home_url( '/?s=needle%20two&section=security&yr=2026' ), Search::url() );
		$this->assertSame( home_url( '/?s=needle%20two&yr=2026' ), Search::url( [ 'section' => '' ] ) );
		$this->assertSame(
			home_url( '/?s=needle%20two&section=technology&yr=2026&sort=newest' ),
			Search::url(
				[
					'section' => 'technology',
					'sort'    => 'newest',
				] 
			) 
		);
	}

	public function test_facets_are_counted_from_the_matching_posts(): void {
		$this->fixtures();
		$this->ids( '/?s=needle' );

		$facets = Search::facets();

		$this->assertSame( 3, $facets['total'] );
		$this->assertTrue( $facets['exact'] );
		$this->assertSame( [ 'technology', 'security' ], wp_list_pluck( $facets['sections'], 'slug' ) );
		$this->assertSame( [ 2, 2 ], wp_list_pluck( $facets['sections'], 'count' ) );
		$this->assertSame( [ 'Technology', 'Security' ], wp_list_pluck( $facets['sections'], 'name' ) );
		$this->assertSame(
			[
				[
					'year'  => 2026,
					'count' => 2,
				],
				[
					'year'  => 2024,
					'count' => 1,
				],
			],
			$facets['years']
		);
		$this->assertSame( [ 'Hardening' ], wp_list_pluck( $facets['series'], 'name' ) );
		$this->assertSame( [ 1 ], wp_list_pluck( $facets['series'], 'count' ) );
		$this->assertSame( get_term_link( 'hardening', 'series' ), $facets['series'][0]['url'] );
	}

	/**
	 * Each facet's counts leave its own filter out, so the other choices stay on the page.
	 */
	public function test_facets_on_a_filtered_search_keep_the_other_choices(): void {
		$this->fixtures();
		$this->ids( '/?s=needle&section=technology' );

		$facets = Search::facets();

		$this->assertSame( 2, Search::found() );
		$this->assertSame( 3, $facets['total'] );
		$this->assertSame( [ 2, 2 ], wp_list_pluck( $facets['sections'], 'count' ) );
		$this->assertSame( [ 2026 ], wp_list_pluck( $facets['years'], 'year' ) );
	}

	public function test_facets_at_the_scan_limit_are_marked_inexact(): void {
		add_filter(
			'ttm_config',
			static function ( array $config ): array {
				$config['search.scan_limit'] = 2;

				return $config;
			}
		);
		Config::reset();

		$this->fixtures();
		$this->ids( '/?s=needle' );

		$this->assertFalse( Search::facets()['exact'] );
	}

	public function test_facets_are_empty_outside_a_search_and_for_an_empty_query(): void {
		$this->fixtures();

		$this->go_to( home_url( '/' ) );
		$this->assertSame( [], Search::facets()['sections'] );

		Search::reset();
		$this->ids( '/?s=' );
		$this->assertSame( [], Search::facets()['years'] );
	}
}
