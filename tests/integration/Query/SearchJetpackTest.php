<?php
/**
 * Integration tests for TTM\Core\Query\SearchJetpack, against a stand-in for Jetpack's
 * classic search class (tests/integration/Query/fixtures/jetpack-classic-search.php).
 *
 * @package TTM\Tests\Integration\Query
 */

declare( strict_types=1 );

use Automattic\Jetpack\Search\Classic_Search;
use TTM\Core\Query\Search;
use TTM\Core\Query\SearchJetpack;

require_once __DIR__ . '/fixtures/jetpack-classic-search.php';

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
}
