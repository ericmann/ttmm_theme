<?php
/**
 * Integration tests for TTM\Core\Query\SearchJetpack, against a stand-in for Jetpack's
 * classic search class (tests/integration/Query/fixtures/jetpack-classic-search.php).
 *
 * @package TTM\Tests\Integration\Query
 */

declare( strict_types=1 );

use Automattic\Jetpack\Search\Classic_Search;
use Automattic\Jetpack\Search\Inline_Search;
use TTM\Core\Query\Search;
use TTM\Core\Query\SearchJetpack;

require_once __DIR__ . '/fixtures/jetpack-classic-search.php';
require_once __DIR__ . '/fixtures/jetpack-inline-search.php';

class SearchJetpackTest extends TTM_IntegrationTestCase {

	private const NONE = [
		'section' => '',
		'year'    => 0,
		'sort'    => '',
	];

	public function set_up(): void {
		parent::set_up();
		Classic_Search::$result    = false;
		Classic_Search::$responses = [];
		Classic_Search::$requests  = [];
		Inline_Search::$on         = false;
		wp_insert_term( 'Technology', 'category', [ 'slug' => 'technology' ] );
	}

	public function tear_down(): void {
		$_GET = [];
		parent::tear_down();
	}

	/**
	 * Visit a search and pass a request through the filter Jetpack applies to the main query.
	 *
	 * @param string $url Search URL.
	 * @return array<string, mixed> The request as Jetpack would send it.
	 */
	private function search( string $url ): array {
		// A full URL: go_to() fills $_GET (the filters) only when the URL has a scheme.
		$this->go_to( home_url( $url ) );

		return (array) apply_filters(
			'jetpack_search_es_query_args',
			[
				'size'   => 10,
				'from'   => 0,
				'query'  => [ 'match_all' => [] ],
				'filter' => [
					'and' => [
						[ 'terms' => [ 'post_type' => [ 'post' ] ] ],
						[ 'term' => [ 'category.slug' => 'technology' ] ],
					],
				],
			],
			$GLOBALS['wp_query']
		);
	}

	public function test_no_facets_until_jetpack_runs_the_main_search(): void {
		$this->assertNull( SearchJetpack::facets( self::NONE ) );
	}

	public function test_the_main_search_gains_the_three_aggregations(): void {
		$request = $this->search( '/?s=needle' );

		$this->assertSame( [ 'ttm_section', 'ttm_year', 'ttm_series' ], array_keys( $request['aggregations'] ) );
		$this->assertSame( 10, $request['size'] );
	}

	public function test_other_queries_are_left_alone(): void {
		$this->go_to( home_url( '/?s=needle' ) );
		$request = [ 'size' => 10 ];

		$this->assertSame( $request, apply_filters( 'jetpack_search_es_query_args', $request, new WP_Query() ) );
		$this->assertNull( SearchJetpack::facets( self::NONE ) );
	}

	public function test_unfiltered_facets_come_from_the_main_result(): void {
		$this->search( '/?s=needle' );
		Classic_Search::$result = [
			'total'        => 14,
			'aggregations' => [
				'ttm_section' => [
					'buckets' => [
						[
							'key'       => 'technology',
							'doc_count' => 13,
						],
					],
				],
				'ttm_year'    => [
					'buckets' => [
						[
							'key'           => 1767225600000,
							'key_as_string' => '2026-01-01 00:00:00',
							'doc_count'     => 8,
						],
					],
				],
			],
		];

		$facets = Search::facets();

		$this->assertSame( [], Classic_Search::$requests );
		$this->assertSame( 14, $facets['total'] );
		$this->assertSame( 'Technology', $facets['sections'][0]['name'] );
		$this->assertSame( 13, $facets['sections'][0]['count'] );
		$this->assertSame( 2026, $facets['years'][0]['year'] );
	}

	/**
	 * With filters of its own (the Search widget) Jetpack rewrites the result's aggregations to
	 * its list, so the page's are missing: it asks for them separately.
	 */
	public function test_unfiltered_facets_ask_again_when_jetpack_dropped_them(): void {
		$this->search( '/?s=needle' );
		Classic_Search::$result      = [
			'total'        => 14,
			'aggregations' => [
				'taxonomy_0' => [
					'buckets' => [
						[
							'key'       => 'technology',
							'doc_count' => 5,
						],
					],
				],
			],
		];
		Classic_Search::$responses[] = [
			'results' => [
				'total'        => 14,
				'aggregations' => [
					'ttm_section' => [
						'buckets' => [
							[
								'key'       => 'technology',
								'doc_count' => 13,
							],
						],
					],
				],
			],
		];

		$facets = Search::facets();

		$this->assertCount( 1, Classic_Search::$requests );
		$this->assertSame( 0, Classic_Search::$requests[0]['size'] );
		$this->assertSame( [ 'ttm_section', 'ttm_year', 'ttm_series' ], array_keys( Classic_Search::$requests[0]['aggregations'] ) );
		$this->assertSame( 14, $facets['total'] );
		$this->assertSame( 13, $facets['sections'][0]['count'] );
	}

	/**
	 * A filtered page asks once more: no results, no section or year filter, and each
	 * aggregation inside the other facet's filter.
	 */
	public function test_filtered_facets_ask_again_without_the_filters(): void {
		$this->search( '/?s=needle&section=technology' );
		Classic_Search::$responses[] = [
			'results' => [
				'total'        => 14,
				'aggregations' => [
					'ttm_section' => [
						'buckets' => [
							[
								'key'       => 'technology',
								'doc_count' => 13,
							],
						],
					],
					'ttm_year'    => [
						'doc_count' => 13,
						'b'         => [
							'buckets' => [
								[
									'key'           => 1767225600000,
									'key_as_string' => '2026-01-01 00:00:00',
									'doc_count'     => 8,
								],
							],
						],
					],
				],
			],
		];

		$facets = Search::facets();

		$this->assertCount( 1, Classic_Search::$requests );
		$sent = Classic_Search::$requests[0];
		$this->assertSame( 0, $sent['size'] );
		$this->assertSame( [ 'and' => [ [ 'terms' => [ 'post_type' => [ 'post' ] ] ] ] ], $sent['filter'] );
		$this->assertSame( [ 'term' => [ 'category.slug' => 'technology' ] ], $sent['aggregations']['ttm_year']['filter'] );
		$this->assertArrayNotHasKey( 'filter', $sent['aggregations']['ttm_section'] );

		$this->assertSame( 14, $facets['total'] );
		$this->assertSame( 8, $facets['years'][0]['count'] );
	}

	/**
	 * Jetpack failing (no result) falls back to counting from WordPress.
	 */
	public function test_a_failed_search_falls_back_to_wordpress_counts(): void {
		self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_title'  => 'Needle',
				'post_date'   => '2025-02-01 08:00:00',
			]
		);
		$this->search( '/?s=needle' );
		Classic_Search::$result = false;

		$facets = Search::facets();

		$this->assertSame( 1, $facets['total'] );
		$this->assertSame( 2025, $facets['years'][0]['year'] );
	}

	public function test_a_failed_facet_request_falls_back_to_wordpress_counts(): void {
		$this->search( '/?s=needle&yr=2025' );
		Classic_Search::$responses[] = new WP_Error( 'http', 'down' );

		$this->assertSame( 0, Search::facets()['total'] );
		$this->assertCount( 1, Classic_Search::$requests );
	}

	/**
	 * Visit a search the way Jetpack's Inline Search passes it through the filter: a made-up
	 * Elasticsearch request whose `filter` is the API's (`bool.must`).
	 *
	 * @param string                           $url  Search URL.
	 * @param array<int, array<string, mixed>> $must The page's filters as Jetpack built them.
	 */
	private function inline_search( string $url, array $must = [] ): void {
		Inline_Search::$on = true;
		$this->go_to( home_url( $url ) );

		apply_filters(
			'jetpack_search_es_query_args',
			[
				'blog_id' => 7,
				'size'    => 10,
				'from'    => 0,
				'filter'  => [ 'bool' => [ 'must' => array_merge( [ [ 'terms' => [ 'post_type' => [ 'post' ] ] ] ], $must ) ] ],
				'query'   => [ 'function_score' => [] ],
			],
			$GLOBALS['wp_query']
		);
	}

	/**
	 * An Inline Search body with one section and one year bucket.
	 *
	 * @param int    $total     Total hits.
	 * @param int    $section   Posts in Technology.
	 * @param string $year      The year bucket.
	 * @param string $corrected The corrected query, if any.
	 * @return array<string, mixed>
	 */
	private function inline_body( int $total, int $section, string $year = '2026', string $corrected = '' ): array {
		return [
			'total'           => $total,
			'corrected_query' => '' === $corrected ? false : $corrected,
			'results'         => [ [ 'fields' => [ 'post_id' => 1 ] ] ],
			'aggregations'    => [
				'ttm_section' => [
					'buckets' => [
						[
							'key'       => 'technology',
							'doc_count' => $section,
						],
					],
				],
				'ttm_year'    => [
					'buckets' => [
						[
							'key'           => 1,
							'key_as_string' => $year . '-01-01 00:00:00',
							'doc_count'     => $total,
						],
					],
				],
			],
		];
	}

	public function test_inline_unfiltered_facets_come_from_the_main_result(): void {
		$this->inline_search( '/?s=needle' );
		Inline_Search::$result = $this->inline_body( 14, 13 );

		$facets = Search::facets();

		$this->assertSame( [], Inline_Search::$requests );
		$this->assertSame( 14, $facets['total'] );
		$this->assertSame( 13, $facets['sections'][0]['count'] );
		$this->assertSame( 2026, $facets['years'][0]['year'] );
	}

	/**
	 * With a section chosen the main result counts years inside it; section counts and the
	 * total behind "All" come from one more request without the section filter, no results,
	 * and plain aggregations (the v1.3 API refuses one nested in a filter).
	 */
	public function test_inline_section_filter_asks_once_without_it(): void {
		$this->inline_search( '/?s=needle&section=technology', [ [ 'term' => [ 'category.slug' => 'technology' ] ] ] );
		Inline_Search::$result      = $this->inline_body( 5, 5, '2025' );
		Inline_Search::$responses[] = $this->inline_body( 14, 5 );

		$facets = Search::facets();

		$this->assertCount( 1, Inline_Search::$requests );
		$sent = Inline_Search::$requests[0];
		$this->assertSame( 0, $sent['size'] );
		$this->assertSame( 7, $sent['blog_id'] );
		$this->assertSame( 'needle', $sent['query'] );
		$this->assertSame( [ [ 'terms' => [ 'post_type' => [ 'post' ] ] ] ], $sent['filter']['bool']['must'] );
		$this->assertArrayHasKey( 'terms', $sent['aggregations']['ttm_section'] );
		$this->assertSame( 14, $facets['total'] );
		$this->assertSame( 5, $facets['sections'][0]['count'] );
		$this->assertSame( 2025, $facets['years'][0]['year'] );
	}

	public function test_inline_both_filters_ask_twice(): void {
		$year = [ 'range' => [ 'date' => [ 'gte' => '2026-01-01 00:00:00' ] ] ];
		$this->inline_search( '/?s=needle&section=technology&yr=2026', [ $year, [ 'term' => [ 'category.slug' => 'technology' ] ] ] );
		Inline_Search::$result      = $this->inline_body( 2, 2 );
		Inline_Search::$responses[] = $this->inline_body( 6, 2 );
		Inline_Search::$responses[] = $this->inline_body( 5, 5, '2025' );

		$facets = Search::facets();

		$this->assertCount( 2, Inline_Search::$requests );
		$this->assertCount( 2, Inline_Search::$requests[0]['filter']['bool']['must'] );
		$this->assertArrayHasKey( 'range', Inline_Search::$requests[0]['filter']['bool']['must'][1] );
		$this->assertArrayHasKey( 'term', Inline_Search::$requests[1]['filter']['bool']['must'][1] );
		$this->assertSame( 6, $facets['total'] );
		$this->assertSame( 2025, $facets['years'][0]['year'] );
	}

	public function test_inline_corrected_query_is_reported_and_searched_for(): void {
		$this->inline_search( '/?s=nedle&section=technology', [ [ 'term' => [ 'category.slug' => 'technology' ] ] ] );
		Inline_Search::$result      = $this->inline_body( 5, 5, '2026', 'needle' );
		Inline_Search::$responses[] = $this->inline_body( 14, 5 );

		$this->assertSame( 'needle', SearchJetpack::corrected() );
		$this->assertSame( 'needle', Search::shown_query() );
		$this->assertSame( 'nedle', Search::query() );

		Search::facets();

		$this->assertSame( 'needle', Inline_Search::$requests[0]['query'] );
	}

	public function test_no_correction_without_results_or_on_classic(): void {
		$this->inline_search( '/?s=nedle' );
		Inline_Search::$result = [
			'total'           => 0,
			'corrected_query' => 'needle',
			'results'         => [],
		];
		$this->assertSame( '', SearchJetpack::corrected() );

		Inline_Search::$on     = false;
		Inline_Search::$result = $this->inline_body( 5, 5, '2026', 'needle' );
		$this->assertSame( '', SearchJetpack::corrected() );
	}

	public function test_corrected_line_is_rendered_on_the_search_page(): void {
		$this->inline_search( '/?s=nedle' );
		Inline_Search::$result            = $this->inline_body( 5, 5, '2026', 'needle' );
		$GLOBALS['wp_query']->found_posts = 5;

		$html = do_blocks( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"ttm/search-summary","args":{"format":"corrected"}}}}} --><p></p><!-- /wp:paragraph -->' );

		$this->assertStringContainsString( 'No results for “nedle”. Showing results for “needle”.', $html );

		Inline_Search::$result = $this->inline_body( 5, 5 );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"ttm/search-summary","args":{"format":"corrected"}}}}} --><p></p><!-- /wp:paragraph -->' ) ) );
	}
}
