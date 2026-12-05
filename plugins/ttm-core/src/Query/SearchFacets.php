<?php
/**
 * Search filters and facet counts as pure data (no WordPress): reading the request's filter
 * values, counting facets over a list of posts, and shaping the Elasticsearch request and
 * response that Jetpack Search carries.
 *
 * @package TTM\Core\Query
 */

declare( strict_types=1 );

namespace TTM\Core\Query;

/**
 * A facet's counts always leave that facet's own filter out and keep the others, so the
 * section chips on a page filtered to Technology still say how many results every other
 * section holds. Counts come back as `[ 'total', 'sections', 'years', 'series', 'exact' ]`:
 * `total` is the count behind the "All" chip (the year filter applied, the section filter not),
 * `sections` and `series` are slug => count, `years` is year => count, and `exact` is false when
 * the counts came from a capped scan and must not be printed.
 */
class SearchFacets {

	public const SECTION = 'section';
	public const YEAR    = 'yr';
	public const SORT    = 'sort';
	public const NEWEST  = 'newest';

	/**
	 * Aggregation labels in the Elasticsearch request.
	 */
	private const AGG_SECTION = 'ttm_section';
	private const AGG_YEAR    = 'ttm_year';
	private const AGG_SERIES  = 'ttm_series';

	/**
	 * The request's filter values, each '' (or 0) unless valid: a section must be one of the
	 * site's sections, a year four digits, a sort the one alternative to relevance.
	 *
	 * @param array<string, mixed> $raw      Query-string values.
	 * @param string[]             $sections The site's section slugs.
	 * @return array{section:string,year:int,sort:string}
	 */
	public static function params( array $raw, array $sections ): array {
		$section = is_string( $raw[ self::SECTION ] ?? null ) ? strtolower( trim( $raw[ self::SECTION ] ) ) : '';
		$year    = is_string( $raw[ self::YEAR ] ?? null ) ? trim( $raw[ self::YEAR ] ) : '';
		$sort    = is_string( $raw[ self::SORT ] ?? null ) ? trim( $raw[ self::SORT ] ) : '';

		return [
			'section' => in_array( $section, $sections, true ) ? $section : '',
			'year'    => 1 === preg_match( '/^[12]\d{3}$/', $year ) ? (int) $year : 0,
			'sort'    => self::NEWEST === $sort ? self::NEWEST : '',
		];
	}

	/**
	 * The query-string values of a search URL: the query, then the filters with one or more
	 * changed. Empty values are left out, so clearing a filter is passing '' (or 0) for it.
	 *
	 * @param string                                        $query   The search query.
	 * @param array{section:string,year:int,sort:string}    $params  Current filters.
	 * @param array{section?:string,year?:int,sort?:string} $changes Filters to replace.
	 * @return array<string, string>
	 */
	public static function url_args( string $query, array $params, array $changes ): array {
		$next = array_merge( $params, $changes );
		$args = [ 's' => $query ];

		if ( '' !== $next['section'] ) {
			$args[ self::SECTION ] = $next['section'];
		}
		if ( $next['year'] > 0 ) {
			$args[ self::YEAR ] = (string) $next['year'];
		}
		if ( '' !== $next['sort'] ) {
			$args[ self::SORT ] = $next['sort'];
		}

		return $args;
	}

	/**
	 * Facet counts over every matching post, one row each.
	 *
	 * @param array<int, array{sections:string[],year:int,series:string[]}> $rows   The matching posts.
	 * @param array{section:string,year:int,sort:string}                    $params Current filters.
	 * @param bool                                                          $exact  False when $rows is a capped sample.
	 * @return array{total:int,sections:array<string,int>,years:array<int,int>,series:array<string,int>,exact:bool}
	 */
	public static function count_rows( array $rows, array $params, bool $exact ): array {
		$counts = [
			'total'    => 0,
			'sections' => [],
			'years'    => [],
			'series'   => [],
			'exact'    => $exact,
		];

		foreach ( $rows as $row ) {
			$in_year    = 0 === $params['year'] || $row['year'] === $params['year'];
			$in_section = '' === $params['section'] || in_array( $params['section'], $row['sections'], true );

			if ( $in_year ) {
				++$counts['total'];
				foreach ( $row['sections'] as $slug ) {
					$counts['sections'][ $slug ] = ( $counts['sections'][ $slug ] ?? 0 ) + 1;
				}
			}
			if ( $in_section ) {
				$counts['years'][ $row['year'] ] = ( $counts['years'][ $row['year'] ] ?? 0 ) + 1;
			}
			if ( $in_year && $in_section ) {
				foreach ( $row['series'] as $slug ) {
					$counts['series'][ $slug ] = ( $counts['series'][ $slug ] ?? 0 ) + 1;
				}
			}
		}

		return $counts;
	}

	/**
	 * The three aggregations, each inside the filters of the other facets when any are set.
	 *
	 * @param array{section:string,year:int,sort:string} $params         Current filters.
	 * @param int                                        $section_limit  Most section buckets.
	 * @param int                                        $series_limit   Most series buckets.
	 * @return array<string, array<string, mixed>>
	 */
	public static function aggregations( array $params, int $section_limit, int $series_limit ): array {
		$section = '' === $params['section'] ? null : [ 'term' => [ 'category.slug' => $params['section'] ] ];
		$year    = 0 === $params['year'] ? null : [
			'range' => [
				'date' => [
					'gte' => $params['year'] . '-01-01 00:00:00',
					'lte' => $params['year'] . '-12-31 23:59:59',
				],
			],
		];

		return [
			self::AGG_SECTION => self::within(
				[
					'terms' => [
						'field' => 'category.slug',
						'size'  => $section_limit,
					],
				],
				array_filter( [ $year ] )
			),
			self::AGG_YEAR    => self::within(
				[
					'date_histogram' => [
						'interval'      => 'year',
						'field'         => 'date',
						'min_doc_count' => 1,
					],
				],
				array_filter( [ $section ] )
			),
			self::AGG_SERIES  => self::within(
				[
					'terms' => [
						'field' => 'taxonomy.series.slug',
						'size'  => $series_limit,
					],
				],
				array_filter( [ $section, $year ] )
			),
		];
	}

	/**
	 * An aggregation as it stands, or nested (as `b`) in a filter aggregation.
	 *
	 * @param array<string, mixed>             $aggregation The aggregation.
	 * @param array<int, array<string, mixed>> $filters     Filters to count inside.
	 * @return array<string, mixed>
	 */
	private static function within( array $aggregation, array $filters ): array {
		$filters = array_values( $filters );
		if ( empty( $filters ) ) {
			return $aggregation;
		}

		return [
			'filter' => 1 === count( $filters ) ? $filters[0] : [ 'bool' => [ 'must' => $filters ] ],
			'aggs'   => [ 'b' => $aggregation ],
		];
	}

	/**
	 * The request that counts facets on its own: the search Jetpack built, without the section
	 * and year filters it added for the page and without results, carrying aggregations().
	 * null when the page is filtered and the request is not shaped the way Jetpack's is known
	 * to be, so the caller can count another way.
	 *
	 * @param array<string, mixed>                       $es             The search as Jetpack sent it.
	 * @param array{section:string,year:int,sort:string} $params         Current filters.
	 * @param int                                        $section_limit  Most section buckets.
	 * @param int                                        $series_limit   Most series buckets.
	 * @return array<string, mixed>|null
	 */
	public static function facet_request( array $es, array $params, int $section_limit, int $series_limit ): ?array {
		$es['size']         = 0;
		$es['from']         = 0;
		$es['aggregations'] = self::aggregations( $params, $section_limit, $series_limit );

		// Nothing of the page's to take out: the request's own filter stays whole.
		if ( '' === $params['section'] && 0 === $params['year'] ) {
			return $es;
		}

		if ( ! isset( $es['filter']['and'] ) || ! is_array( $es['filter']['and'] ) ) {
			return null;
		}

		$kept = [];
		foreach ( $es['filter']['and'] as $filter ) {
			if ( isset( $filter['range'] ) || isset( $filter['term']['category.slug'] ) || isset( $filter['terms']['category.slug'] ) ) {
				continue;
			}
			$kept[] = $filter;
		}

		$es['filter'] = [ 'and' => $kept ];

		if ( empty( $kept ) ) {
			unset( $es['filter'] );
		}

		return $es;
	}

	/**
	 * A counting request for Jetpack's Inline Search (the v1.3 API): no results, the three
	 * aggregations as they stand, and the search's own filters with the page's section or year
	 * filter taken out unless `$keep` names it. That API refuses an aggregation nested in a
	 * filter, so each facet that must ignore its own filter is counted by a request of its own.
	 * null when the request Jetpack built is not shaped the way its Inline Search's is known to be.
	 *
	 * @param array<string, mixed> $es            The search as Jetpack passed it through its filter.
	 * @param string               $query         The words searched for.
	 * @param string[]             $langs         Languages for Jetpack's query parser.
	 * @param string[]             $keep          Which of the page's filters stay: `section`, `year`.
	 * @param int                  $section_limit Most section buckets.
	 * @param int                  $series_limit  Most series buckets.
	 * @return array<string, mixed>|null
	 */
	public static function inline_request( array $es, string $query, array $langs, array $keep, int $section_limit, int $series_limit ): ?array {
		$must = $es['filter']['bool']['must'] ?? null;
		if ( ! is_array( $must ) || ! isset( $es['blog_id'] ) ) {
			return null;
		}

		$kept = [];
		foreach ( $must as $filter ) {
			$is_year    = is_array( $filter ) && isset( $filter['range'] );
			$is_section = is_array( $filter ) && ( isset( $filter['term']['category.slug'] ) || isset( $filter['terms']['category.slug'] ) );
			if ( ( $is_year && ! in_array( 'year', $keep, true ) ) || ( $is_section && ! in_array( 'section', $keep, true ) ) ) {
				continue;
			}
			$kept[] = $filter;
		}

		return [
			'blog_id'      => $es['blog_id'],
			'size'         => 0,
			'from'         => 0,
			'fields'       => [ 'post_id' ],
			'query'        => $query,
			'sort'         => 'score_recency',
			'langs'        => array_values( $langs ),
			'filter'       => [ 'bool' => [ 'must' => $kept ] ],
			'aggregations' => self::aggregations(
				[
					'section' => '',
					'year'    => 0,
					'sort'    => '',
				],
				$section_limit,
				$series_limit
			),
		];
	}

	/**
	 * Whether a response's aggregations carry the ones aggregations() asked for. Jetpack drops
	 * them from the main result when it has filters of its own (its Search widget): it rewrites
	 * the response's aggregations to its own list.
	 *
	 * @param array<string, mixed> $aggregations The response's `aggregations`.
	 * @return bool
	 */
	public static function has_counts( array $aggregations ): bool {
		return isset( $aggregations[ self::AGG_SECTION ] );
	}

	/**
	 * Facet counts from an Elasticsearch response's aggregations.
	 *
	 * @param array<string, mixed> $aggregations The response's `aggregations`.
	 * @param int                  $total        The response's total hits (every filter the request carried applied).
	 * @return array{total:int,sections:array<string,int>,years:array<int,int>,series:array<string,int>,exact:bool}
	 */
	public static function from_aggregations( array $aggregations, int $total ): array {
		$section = $aggregations[ self::AGG_SECTION ] ?? [];

		$counts = [
			'total'    => isset( $section['b'] ) ? (int) ( $section['doc_count'] ?? 0 ) : $total,
			'sections' => [],
			'years'    => [],
			'series'   => [],
			'exact'    => true,
		];

		foreach ( self::buckets( $section ) as $bucket ) {
			$counts['sections'][ (string) $bucket['key'] ] = (int) $bucket['doc_count'];
		}
		foreach ( self::buckets( $aggregations[ self::AGG_YEAR ] ?? [] ) as $bucket ) {
			$year = (int) substr( (string) ( $bucket['key_as_string'] ?? '' ), 0, 4 );
			if ( $year > 0 && (int) $bucket['doc_count'] > 0 ) {
				$counts['years'][ $year ] = (int) $bucket['doc_count'];
			}
		}
		foreach ( self::buckets( $aggregations[ self::AGG_SERIES ] ?? [] ) as $bucket ) {
			$counts['series'][ (string) $bucket['key'] ] = (int) $bucket['doc_count'];
		}

		return $counts;
	}

	/**
	 * An aggregation's buckets, whether or not it sits in a filter aggregation.
	 *
	 * @param mixed $aggregation One entry of the response's `aggregations`.
	 * @return array<int, array<string, mixed>>
	 */
	private static function buckets( $aggregation ): array {
		if ( ! is_array( $aggregation ) ) {
			return [];
		}

		$buckets = $aggregation['b']['buckets'] ?? $aggregation['buckets'] ?? [];

		return is_array( $buckets ) ? array_values( array_filter( $buckets, static fn ( $b ): bool => is_array( $b ) && isset( $b['key'], $b['doc_count'] ) ) ) : [];
	}
}
