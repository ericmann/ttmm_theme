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

	private const CLASSIC    = '\\Automattic\\Jetpack\\Search\\Classic_Search';
	private const INLINE     = '\\Automattic\\Jetpack\\Search\\Inline_Search';
	private const CORRECTION = 'Automattic\\Jetpack\\Search\\Inline_Search_Correction';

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
		add_action( 'wp', [ self::class, 'quiet_correction' ] );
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
		$engine = self::engine();
		if ( null === self::$request || null === $engine ) {
			return null;
		}

		if ( self::is_inline( $engine ) ) {
			return self::inline_facets( $engine, $params );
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
	 * The query Jetpack searched for instead of the one typed, when its Inline Search corrected a
	 * misspelling and found something; '' otherwise (Classic Search never corrects).
	 *
	 * @return string
	 */
	public static function corrected(): string {
		$engine = self::engine();
		if ( null === self::$request || null === $engine || ! self::is_inline( $engine ) ) {
			return '';
		}

		$result = $engine->get_search_result();
		if ( ! is_array( $result ) || empty( $result['results'] ) || ! is_string( $result['corrected_query'] ?? null ) ) {
			return '';
		}

		return trim( wp_strip_all_tags( $result['corrected_query'] ) );
	}

	/**
	 * Jetpack's Inline Search announces a corrected query with a script that looks for a page
	 * title to write beside, and a stylesheet for it. The page prints its own line on the
	 * server (`ttm/search-summary`, format `corrected`), so both are taken off.
	 */
	public static function quiet_correction(): void {
		global $wp_filter;

		foreach ( [ 'wp_enqueue_scripts', 'wp_footer' ] as $hook ) {
			foreach ( (array) ( $wp_filter[ $hook ]->callbacks ?? [] ) as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$target = $callback['function'] ?? null;
					if ( is_array( $target ) && is_object( $target[0] ) && self::CORRECTION === get_class( $target[0] ) ) {
						remove_action( $hook, $target, (int) $priority );
					}
				}
			}
		}
	}

	/**
	 * The Jetpack class answering searches: its Inline Search when Jetpack has swapped that in
	 * for Classic Search (option `swap_classic_to_inline_search` or filter
	 * `jetpack_search_replace_classic`), else Classic Search; null without Jetpack Search.
	 * Asking the wrong one would create a second, idle engine with hooks of its own.
	 *
	 * @return object|null
	 */
	private static function engine(): ?object {
		$inline = self::INLINE;
		$class  = self::CLASSIC;

		if ( class_exists( $inline ) && method_exists( $inline, 'should_replace_classic_search' ) && $inline::should_replace_classic_search() ) {
			$class = $inline;
		}

		if ( ! class_exists( $class ) || ! method_exists( $class, 'instance' ) ) {
			return null;
		}

		$engine = $class::instance();

		return is_object( $engine ) && method_exists( $engine, 'get_search_result' ) && method_exists( $engine, 'search' ) ? $engine : null;
	}

	/**
	 * Whether the engine is Jetpack's Inline Search.
	 *
	 * @param object $engine From engine().
	 * @return bool
	 */
	private static function is_inline( object $engine ): bool {
		return is_a( $engine, self::INLINE );
	}

	/**
	 * Facet counts from Inline Search. Its main result carries the three aggregations with
	 * every filter of the page applied. Section counts must ignore the section filter and year
	 * counts the year filter, and the API has no way to say so inside one request, so a filtered
	 * page asks once more for each facet whose filters differ from the page's (one request with
	 * one filter set, two with both).
	 *
	 * @param object                                     $engine Inline Search.
	 * @param array{section:string,year:int,sort:string} $params Current filters.
	 * @return array{total:int,sections:array<string,int>,years:array<int,int>,series:array<string,int>,exact:bool}|null
	 */
	private static function inline_facets( object $engine, array $params ): ?array {
		$active = array_values(
			array_filter(
				[
					'' === $params['section'] ? '' : 'section',
					0 === $params['year'] ? '' : 'year',
				]
			)
		);
		$seen   = [];

		$counts = static function ( array $keep ) use ( $engine, $active, &$seen ): ?array {
			$key = implode( '+', $keep );
			if ( array_key_exists( $key, $seen ) ) {
				return $seen[ $key ];
			}

			$seen[ $key ] = null;
			$result       = null;

			if ( $keep === $active ) {
				$result = $engine->get_search_result();
				if ( ! is_array( $result ) || ! SearchFacets::has_counts( (array) ( $result['aggregations'] ?? [] ) ) ) {
					// Not there, or Jetpack kept only its own filters' aggregations.
					$result = null;
				}
			}

			if ( null === $result ) {
				$corrected = self::corrected();
				$request   = SearchFacets::inline_request(
					(array) self::$request,
					'' === $corrected ? Search::query() : $corrected,
					(array) apply_filters( 'jetpack_search_query_languages', [ get_locale() ] ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Jetpack's own filter, applied as Jetpack does.
					$keep,
					(int) Config::get( 'search.section_buckets', 20 ),
					(int) Config::get( 'search.series_limit', 5 )
				);
				$result    = null === $request ? null : $engine->search( $request );
			}

			if ( is_array( $result ) && isset( $result['total'] ) ) {
				$seen[ $key ] = SearchFacets::from_aggregations( (array) ( $result['aggregations'] ?? [] ), (int) $result['total'] );
			}

			return $seen[ $key ];
		};

		$by_section = $counts( array_values( array_intersect( $active, [ 'year' ] ) ) );
		$by_year    = $counts( array_values( array_intersect( $active, [ 'section' ] ) ) );
		$by_both    = $counts( $active );

		if ( null === $by_section || null === $by_year || null === $by_both ) {
			return null;
		}

		return [
			'total'    => $by_section['total'],
			'sections' => $by_section['sections'],
			'years'    => $by_year['years'],
			'series'   => $by_both['series'],
			'exact'    => true,
		];
	}

	/**
	 * Forget the captured request. Test-only.
	 */
	public static function reset(): void {
		self::$request = null;
	}
}
