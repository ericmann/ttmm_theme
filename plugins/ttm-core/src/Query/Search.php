<?php
/**
 * The search results page: the main query's filters and sort, and the facets beside it.
 *
 * @package TTM\Core\Query
 */

declare( strict_types=1 );

namespace TTM\Core\Query;

use TTM\Core\Config;
use WP_Query;
use WP_Term;

/**
 * `/?s=…` takes three more values (`SearchFacets::params()`): `section`, `yr` and `sort`. They
 * are set on the main query as WordPress's own category, year and order, so the same URL means
 * the same thing whichever engine answers: WordPress's own search or Jetpack Search in its
 * server-side mode (which reads those values off the query). Facet counts come from Jetpack
 * when it answered (`SearchJetpack`), else from one bounded scan of the matching posts.
 */
class Search {

	/**
	 * The page's facets, once built.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $facets = null;

	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', [ self::class, 'shape' ], 20 );
		SearchJetpack::register();
	}

	/**
	 * The request's filters.
	 *
	 * @return array{section:string,year:int,sort:string}
	 */
	public static function params(): array {
		$raw = [];
		foreach ( [ SearchFacets::SECTION, SearchFacets::YEAR, SearchFacets::SORT ] as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search filter, no state change.
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
				$raw[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}

		return SearchFacets::params( $raw, (array) Config::get( 'sections.order', [] ) );
	}

	/**
	 * The search query as typed, trimmed.
	 *
	 * @return string
	 */
	public static function query(): string {
		return trim( (string) get_query_var( 's' ) );
	}

	/**
	 * The words the results were found for: Jetpack's corrected spelling when it searched for
	 * that instead of what was typed, else the query as typed.
	 *
	 * @return string
	 */
	public static function shown_query(): string {
		$corrected = SearchJetpack::corrected();

		return '' === $corrected ? self::query() : $corrected;
	}

	/**
	 * Shape the main search query: page size, filters and sort. An empty query matches nothing
	 * (WordPress would list every post).
	 *
	 * @param WP_Query $query The query.
	 */
	public static function shape( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() || $query->is_feed() ) {
			return;
		}

		$query->set( 'posts_per_page', (int) Config::get( 'search.per_page', 10 ) );

		if ( '' === trim( (string) $query->get( 's' ) ) ) {
			$query->set( 'post__in', [ 0 ] );

			return;
		}

		$params = self::params();

		if ( '' !== $params['section'] ) {
			$query->set( 'category_name', $params['section'] );
		}
		if ( $params['year'] > 0 ) {
			$query->set( 'year', $params['year'] );
		}
		if ( SearchFacets::NEWEST === $params['sort'] ) {
			$query->set( 'orderby', 'date' );
			$query->set( 'order', 'DESC' );
		}
	}

	/**
	 * A search URL for the current query with some filters changed (always page one).
	 *
	 * @param array{section?:string,year?:int,sort?:string} $changes Filters to replace.
	 * @return string
	 */
	public static function url( array $changes = [] ): string {
		return add_query_arg(
			array_map( 'rawurlencode', SearchFacets::url_args( self::query(), self::params(), $changes ) ),
			home_url( '/' )
		);
	}

	/**
	 * How many posts the page's search found, with every filter applied.
	 *
	 * @return int
	 */
	public static function found(): int {
		global $wp_query;

		return $wp_query instanceof WP_Query && $wp_query->is_search() ? (int) $wp_query->found_posts : 0;
	}

	/**
	 * The page's facets, in display order:
	 * `total` (behind "All"), `exact` (whether counts may be printed), `sections`
	 * (`slug`, `name`, `count`; the site's sections that hold a result, in nav order), `years`
	 * (`year`, `count`; newest first) and `series` (`name`, `url`, `count`). Empty lists when
	 * this is not a search with a query.
	 *
	 * @return array{total:int,exact:bool,sections:array<int,array{slug:string,name:string,count:int}>,years:array<int,array{year:int,count:int}>,series:array<int,array{name:string,url:string,count:int}>}
	 */
	public static function facets(): array {
		if ( null !== self::$facets ) {
			return self::$facets;
		}

		$facets = [
			'total'    => 0,
			'exact'    => true,
			'sections' => [],
			'years'    => [],
			'series'   => [],
		];

		if ( ! is_search() || '' === self::query() ) {
			return $facets;
		}

		$params = self::params();
		$counts = SearchJetpack::facets( $params ) ?? self::scan( $params );

		$facets['total'] = $counts['total'];
		$facets['exact'] = $counts['exact'];

		foreach ( (array) Config::get( 'sections.order', [] ) as $slug ) {
			$term = isset( $counts['sections'][ $slug ] ) ? get_category_by_slug( $slug ) : null;
			if ( $term instanceof WP_Term ) {
				$facets['sections'][] = [
					'slug'  => (string) $slug,
					'name'  => (string) $term->name,
					'count' => $counts['sections'][ $slug ],
				];
			}
		}

		krsort( $counts['years'] );
		foreach ( $counts['years'] as $year => $count ) {
			$facets['years'][] = [
				'year'  => (int) $year,
				'count' => $count,
			];
		}

		arsort( $counts['series'] );
		foreach ( array_slice( $counts['series'], 0, (int) Config::get( 'search.series_limit', 5 ), true ) as $slug => $count ) {
			$term = get_term_by( 'slug', (string) $slug, 'series' );
			$link = $term instanceof WP_Term ? get_term_link( $term ) : '';
			if ( $term instanceof WP_Term && is_string( $link ) ) {
				$facets['series'][] = [
					'name'  => (string) $term->name,
					'url'   => $link,
					'count' => $count,
				];
			}
		}

		self::$facets = $facets;

		return $facets;
	}

	/**
	 * Facet counts without Jetpack: one ids-only query for the search with no section or year
	 * filter, capped at `search.scan_limit`, counted in PHP. At the cap the counts are a sample
	 * and are marked inexact.
	 *
	 * @param array{section:string,year:int,sort:string} $params Current filters.
	 * @return array{total:int,sections:array<string,int>,years:array<int,int>,series:array<string,int>,exact:bool}
	 */
	private static function scan( array $params ): array {
		$limit = (int) Config::get( 'search.scan_limit', 500 );
		$scan  = new WP_Query(
			[
				's'                   => self::query(),
				'post_type'           => 'any',
				'post_status'         => 'publish',
				'fields'              => 'ids',
				'posts_per_page'      => $limit,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		$ids = array_map( 'intval', (array) $scan->posts );
		update_object_term_cache( $ids, 'post' );

		$rows = [];
		foreach ( $ids as $id ) {
			$categories = get_the_terms( $id, 'category' );
			$series     = get_the_terms( $id, 'series' );
			$rows[]     = [
				'sections' => is_array( $categories ) ? wp_list_pluck( $categories, 'slug' ) : [],
				'year'     => (int) get_the_date( 'Y', $id ),
				'series'   => is_array( $series ) ? wp_list_pluck( $series, 'slug' ) : [],
			];
		}

		return SearchFacets::count_rows( $rows, $params, count( $ids ) < $limit );
	}

	/**
	 * Forget the page's facets. Test-only.
	 */
	public static function reset(): void {
		self::$facets = null;
		SearchJetpack::reset();
	}
}
