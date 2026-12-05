<?php
/**
 * Facet counts from Jetpack Search, when its classic (server-side) mode answers the page's
 * search.
 *
 * @package TTM\Core\Query
 */

declare( strict_types=1 );

namespace TTM\Core\Query;

use TTM\Core\Config;
use WP_Query;

/**
 * Jetpack replaces the main search query with Elasticsearch results and passes the request it
 * is about to send through `jetpack_search_es_query_args`. That filter firing for the main
 * query is the only sign used that Jetpack is the engine: nothing here loads or starts Jetpack.
 * The request gains three aggregations, so an unfiltered search gets its facet counts in the
 * same call; a filtered one asks again, without results, for counts that ignore each facet's own
 * filter (`SearchFacets::facet_request()`). So does an unfiltered one when Jetpack has filters of
 * its own (its Search widget), because it then drops every other aggregation from the result.
 */
class SearchJetpack {

	/**
	 * The main search as Jetpack sent it, or null when Jetpack did not run it.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $request = null;

	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_filter( 'jetpack_search_es_query_args', [ self::class, 'capture' ], 20, 2 );
	}

	/**
	 * Add the facet aggregations to the main search and keep a copy of the request.
	 *
	 * @param mixed $es    The Elasticsearch request.
	 * @param mixed $query The WP_Query it answers.
	 * @return mixed
	 */
	public static function capture( $es, $query ) {
		if ( ! is_array( $es ) || ! $query instanceof WP_Query || ! $query->is_main_query() || ! $query->is_search() ) {
			return $es;
		}

		$es['aggregations'] = array_merge(
			(array) ( $es['aggregations'] ?? [] ),
			SearchFacets::aggregations(
				[
					'section' => '',
					'year'    => 0,
					'sort'    => '',
				],
				(int) Config::get( 'search.section_buckets', 20 ),
				(int) Config::get( 'search.series_limit', 5 )
			)
		);

		self::$request = $es;

		return $es;
	}

	/**
	 * Facet counts for the page's search, or null when Jetpack did not answer it (or failed),
	 * so the caller counts from WordPress instead.
	 *
	 * @param array{section:string,year:int,sort:string} $params Current filters.
	 * @return array{total:int,sections:array<string,int>,years:array<int,int>,series:array<string,int>,exact:bool}|null
	 */
	public static function facets( array $params ): ?array {
		$class = '\Automattic\Jetpack\Search\Classic_Search';
		if ( null === self::$request || ! class_exists( $class ) || ! method_exists( $class, 'instance' ) ) {
			return null;
		}

		$engine = $class::instance();
		if ( ! is_object( $engine ) || ! method_exists( $engine, 'get_search_result' ) || ! method_exists( $engine, 'search' ) ) {
			return null;
		}

		if ( '' === $params['section'] && 0 === $params['year'] ) {
			$results = $engine->get_search_result();
			if ( ! is_array( $results ) ) {
				return null;
			}

			$aggregations = (array) ( $results['aggregations'] ?? [] );
			if ( SearchFacets::has_counts( $aggregations ) ) {
				return SearchFacets::from_aggregations( $aggregations, (int) ( $results['total'] ?? 0 ) );
			}
			// Jetpack kept only its own filters' aggregations: ask for the page's separately.
		}

		$request = SearchFacets::facet_request(
			self::$request,
			$params,
			(int) Config::get( 'search.section_buckets', 20 ),
			(int) Config::get( 'search.series_limit', 5 )
		);
		if ( null === $request ) {
			return null;
		}

		$response = $engine->search( $request );
		if ( ! is_array( $response ) || ! is_array( $response['results'] ?? null ) ) {
			return null;
		}

		return SearchFacets::from_aggregations( (array) ( $response['results']['aggregations'] ?? [] ), (int) ( $response['results']['total'] ?? 0 ) );
	}

	/**
	 * Forget the captured request. Test-only.
	 */
	public static function reset(): void {
		self::$request = null;
	}
}
