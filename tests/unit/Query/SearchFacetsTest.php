<?php
/**
 * Unit tests for TTM\Core\Query\SearchFacets.
 *
 * @package TTM\Tests\Unit\Query
 */

declare( strict_types=1 );

namespace TTM\Tests\Unit\Query;

use TTM\Core\Query\SearchFacets;
use TTM\Tests\Unit\TestCase;

class SearchFacetsTest extends TestCase {

	private const SECTIONS = [ 'technology', 'business', 'security' ];

	private const NONE = [
		'section' => '',
		'year'    => 0,
		'sort'    => '',
	];

	public function test_params_keep_only_valid_values(): void {
		$this->assertSame(
			[
				'section' => 'security',
				'year'    => 2024,
				'sort'    => 'newest',
			],
			SearchFacets::params(
				[
					'section' => ' Security ',
					'yr'      => '2024',
					'sort'    => 'newest',
				],
				self::SECTIONS
			)
		);
	}

	public function test_params_drop_unknown_section_bad_year_and_other_sorts(): void {
		$this->assertSame(
			self::NONE,
			SearchFacets::params(
				[
					'section' => 'politics',
					'yr'      => '20264',
					'sort'    => 'oldest',
				],
				self::SECTIONS
			)
		);
		$this->assertSame( self::NONE, SearchFacets::params( [ 'yr' => [ '2024' ] ], self::SECTIONS ) );
		$this->assertSame( self::NONE, SearchFacets::params( [], self::SECTIONS ) );
	}

	public function test_url_args_carry_the_query_and_only_set_filters(): void {
		$params = [
			'section' => 'security',
			'year'    => 2024,
			'sort'    => '',
		];

		$this->assertSame(
			[
				's'       => 'password hashing',
				'section' => 'security',
				'yr'      => '2024',
			],
			SearchFacets::url_args( 'password hashing', $params, [] )
		);
		$this->assertSame(
			[
				's'    => 'password hashing',
				'yr'   => '2024',
				'sort' => 'newest',
			],
			SearchFacets::url_args(
				'password hashing',
				$params,
				[
					'section' => '',
					'sort'    => 'newest',
				]
			)
		);
	}

	/**
	 * Three posts: two in 2026 (one in both sections), one Security post in 2024.
	 *
	 * @return array<int, array{sections:string[],year:int,series:string[]}>
	 */
	private function rows(): array {
		return [
			[
				'sections' => [ 'technology' ],
				'year'     => 2026,
				'series'   => [],
			],
			[
				'sections' => [ 'technology', 'security' ],
				'year'     => 2026,
				'series'   => [ 'hardening' ],
			],
			[
				'sections' => [ 'security' ],
				'year'     => 2024,
				'series'   => [ 'hardening' ],
			],
		];
	}

	public function test_count_rows_without_filters(): void {
		$counts = SearchFacets::count_rows( $this->rows(), self::NONE, true );

		$this->assertSame( 3, $counts['total'] );
		$this->assertSame(
			[
				'technology' => 2,
				'security'   => 2,
			],
			$counts['sections']
		);
		$this->assertSame(
			[
				2026 => 2,
				2024 => 1,
			],
			$counts['years']
		);
		$this->assertSame( [ 'hardening' => 2 ], $counts['series'] );
		$this->assertTrue( $counts['exact'] );
	}

	/**
	 * A facet's counts leave its own filter out: on a page filtered to Technology, Security
	 * still shows its full count, while the years count Technology posts only.
	 */
	public function test_count_rows_leave_each_facets_own_filter_out(): void {
		$counts = SearchFacets::count_rows(
			$this->rows(),
			[
				'section' => 'technology',
				'year'    => 0,
				'sort'    => '',
			],
			true
		);

		$this->assertSame( 3, $counts['total'] );
		$this->assertSame( 2, $counts['sections']['security'] );
		$this->assertSame( [ 2026 => 2 ], $counts['years'] );
		$this->assertSame( [ 'hardening' => 1 ], $counts['series'] );

		$by_year = SearchFacets::count_rows(
			$this->rows(),
			[
				'section' => '',
				'year'    => 2024,
				'sort'    => '',
			],
			false
		);

		$this->assertSame( 1, $by_year['total'] );
		$this->assertSame( [ 'security' => 1 ], $by_year['sections'] );
		$this->assertSame( 2, $by_year['years'][2026] );
		$this->assertFalse( $by_year['exact'] );
	}

	public function test_aggregations_are_plain_without_filters(): void {
		$aggs = SearchFacets::aggregations( self::NONE, 20, 5 );

		$this->assertSame( 'category.slug', $aggs['ttm_section']['terms']['field'] );
		$this->assertSame( 20, $aggs['ttm_section']['terms']['size'] );
		$this->assertSame( 'year', $aggs['ttm_year']['date_histogram']['interval'] );
		$this->assertSame( 'taxonomy.series.slug', $aggs['ttm_series']['terms']['field'] );
		$this->assertSame( 5, $aggs['ttm_series']['terms']['size'] );
	}

	public function test_aggregations_sit_inside_the_other_facets_filters(): void {
		$aggs = SearchFacets::aggregations(
			[
				'section' => 'security',
				'year'    => 2024,
				'sort'    => '',
			],
			20,
			5
		);

		$year    = [
			'range' => [
				'date' => [
					'gte' => '2024-01-01 00:00:00',
					'lte' => '2024-12-31 23:59:59',
				],
			],
		];
		$section = [ 'term' => [ 'category.slug' => 'security' ] ];

		$this->assertSame( $year, $aggs['ttm_section']['filter'] );
		$this->assertSame( 'category.slug', $aggs['ttm_section']['aggs']['b']['terms']['field'] );
		$this->assertSame( $section, $aggs['ttm_year']['filter'] );
		$this->assertSame( [ 'bool' => [ 'must' => [ $section, $year ] ] ], $aggs['ttm_series']['filter'] );
	}

	public function test_facet_request_drops_section_and_year_filters_and_results(): void {
		$es = [
			'size'   => 10,
			'from'   => 10,
			'query'  => [ 'match' => [ 'title' => 'x' ] ],
			'filter' => [
				'and' => [
					[ 'terms' => [ 'post_type' => [ 'post', 'page' ] ] ],
					[ 'term' => [ 'category.slug' => 'security' ] ],
					[ 'range' => [ 'date' => [ 'gte' => '2024-01-01 00:00:00' ] ] ],
				],
			],
		];

		$request = SearchFacets::facet_request(
			$es,
			[
				'section' => 'security',
				'year'    => 2024,
				'sort'    => '',
			],
			20,
			5
		);

		$this->assertSame( 0, $request['size'] );
		$this->assertSame( 0, $request['from'] );
		$this->assertSame( $es['query'], $request['query'] );
		$this->assertSame( [ 'and' => [ [ 'terms' => [ 'post_type' => [ 'post', 'page' ] ] ] ] ], $request['filter'] );
		$this->assertArrayHasKey( 'filter', $request['aggregations']['ttm_section'] );
	}

	public function test_facet_request_is_null_for_an_unfamiliar_filtered_request(): void {
		$filtered = [
			'section' => 'security',
			'year'    => 0,
			'sort'    => '',
		];

		$this->assertNull( SearchFacets::facet_request( [ 'filter' => [ 'bool' => [] ] ], $filtered, 20, 5 ) );
		$this->assertNull( SearchFacets::facet_request( [], $filtered, 20, 5 ) );
	}

	public function test_facet_request_keeps_an_unfiltered_request_whole(): void {
		$es = [
			'size'         => 10,
			'query'        => [ 'match' => [ 'title' => 'x' ] ],
			'filter'       => [ 'terms' => [ 'post_type' => [ 'post', 'page' ] ] ],
			'aggregations' => [ 'taxonomy_0' => [ 'terms' => [ 'field' => 'tag.slug' ] ] ],
		];

		$request = SearchFacets::facet_request( $es, self::NONE, 20, 5 );

		$this->assertSame( 0, $request['size'] );
		$this->assertSame( $es['filter'], $request['filter'] );
		$this->assertSame( [ 'ttm_section', 'ttm_year', 'ttm_series' ], array_keys( $request['aggregations'] ) );
	}

	public function test_has_counts_looks_for_the_section_aggregation(): void {
		$this->assertTrue( SearchFacets::has_counts( [ 'ttm_section' => [ 'buckets' => [] ] ] ) );
		$this->assertFalse( SearchFacets::has_counts( [ 'taxonomy_0' => [ 'buckets' => [] ] ] ) );
		$this->assertFalse( SearchFacets::has_counts( [] ) );
	}

	public function test_from_aggregations_reads_plain_buckets(): void {
		$counts = SearchFacets::from_aggregations(
			[
				'ttm_section' => [
					'buckets' => [
						[
							'key'       => 'technology',
							'doc_count' => 13,
						],
						[
							'key'       => 'politics',
							'doc_count' => 1,
						],
					],
				],
				'ttm_year'    => [
					'buckets' => [
						[
							'key'           => 1735689600000,
							'key_as_string' => '2025-01-01 00:00:00',
							'doc_count'     => 6,
						],
						[
							'key'           => 1767225600000,
							'key_as_string' => '2026-01-01 00:00:00',
							'doc_count'     => 8,
						],
					],
				],
				'ttm_series'  => [
					'buckets' => [
						[
							'key'       => 'php-native-ai-tooling',
							'doc_count' => 1,
						],
					],
				],
			],
			14
		);

		$this->assertSame( 14, $counts['total'] );
		$this->assertSame(
			[
				'technology' => 13,
				'politics'   => 1,
			],
			$counts['sections']
		);
		$this->assertSame(
			[
				2025 => 6,
				2026 => 8,
			],
			$counts['years']
		);
		$this->assertSame( [ 'php-native-ai-tooling' => 1 ], $counts['series'] );
		$this->assertTrue( $counts['exact'] );
	}

	/**
	 * A filtered request nests each aggregation; the section wrapper's own doc_count is the
	 * count behind "All" (the year filter applied, the section filter not).
	 */
	public function test_from_aggregations_reads_nested_buckets_and_the_all_count(): void {
		$counts = SearchFacets::from_aggregations(
			[
				'ttm_section' => [
					'doc_count' => 8,
					'b'         => [
						'buckets' => [
							[
								'key'       => 'technology',
								'doc_count' => 7,
							],
						],
					],
				],
				'ttm_year'    => [
					'doc_count' => 1,
					'b'         => [
						'buckets' => [
							[
								'key_as_string' => '2026-01-01 00:00:00',
								'key'           => 1767225600000,
								'doc_count'     => 1,
							],
						],
					],
				],
			],
			14
		);

		$this->assertSame( 8, $counts['total'] );
		$this->assertSame( [ 'technology' => 7 ], $counts['sections'] );
		$this->assertSame( [ 2026 => 1 ], $counts['years'] );
		$this->assertSame( [], $counts['series'] );
	}

	public function test_from_aggregations_tolerates_missing_and_malformed_data(): void {
		$counts = SearchFacets::from_aggregations(
			[
				'ttm_section' => 'nope',
				'ttm_year'    => [ 'buckets' => [ 'x', [ 'key' => 1 ] ] ],
			],
			3
		);

		$this->assertSame( 3, $counts['total'] );
		$this->assertSame( [], $counts['sections'] );
		$this->assertSame( [], $counts['years'] );
	}

	public function test_inline_request_keeps_only_the_named_filters(): void {
		$year    = [ 'range' => [ 'date' => [ 'gte' => '2026-01-01 00:00:00' ] ] ];
		$section = [ 'term' => [ 'category.slug' => 'security' ] ];
		$types   = [ 'terms' => [ 'post_type' => [ 'post' ] ] ];
		$es      = [
			'blog_id' => 7,
			'filter'  => [ 'bool' => [ 'must' => [ $types, $year, $section ] ] ],
		];

		$request = SearchFacets::inline_request( $es, 'privacy', [ 'en_US' ], [ 'year' ], 20, 5 );

		$this->assertSame( 0, $request['size'] );
		$this->assertSame( 'privacy', $request['query'] );
		$this->assertSame( [ $types, $year ], $request['filter']['bool']['must'] );
		$this->assertSame( [ 'ttm_section', 'ttm_year', 'ttm_series' ], array_keys( $request['aggregations'] ) );
		$this->assertArrayNotHasKey( 'filter', $request['aggregations']['ttm_section'] );

		$this->assertSame( [ $types ], SearchFacets::inline_request( $es, 'privacy', [ 'en_US' ], [], 20, 5 )['filter']['bool']['must'] );
		$this->assertSame( [ $types, $year, $section ], SearchFacets::inline_request( $es, 'privacy', [ 'en_US' ], [ 'section', 'year' ], 20, 5 )['filter']['bool']['must'] );
	}

	public function test_inline_request_refuses_an_unfamiliar_shape(): void {
		$this->assertNull( SearchFacets::inline_request( [ 'filter' => [ 'and' => [] ] ], 'privacy', [ 'en_US' ], [], 20, 5 ) );
	}
}
