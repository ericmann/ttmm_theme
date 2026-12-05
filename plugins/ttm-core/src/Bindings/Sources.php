<?php
/**
 * Registers the front-page block-binding sources (SPEC §6.3, 05 §4).
 *
 * @package TTM\Core\Bindings
 */

declare( strict_types=1 );

namespace TTM\Core\Bindings;

use TTM\Core\Comments\Threading;
use TTM\Core\Config;
use TTM\Core\Meta\PrimaryCategory;
use TTM\Core\Meta\SeriesPosition;
use TTM\Core\Query\Archive;
use TTM\Core\Query\Search;
use TTM\Core\Query\SearchFacets;
use TTM\Core\Query\SearchJetpack;
use TTM\Core\Query\SeriesIndex;
use TTM\Core\Support\Clock;
use TTM\Core\Support\Dates;
use TTM\Core\Support\Html;
use TTM\Core\Support\Text;
use WP_Block;

/**
 * Gathers WordPress data (post, primary category, series position, category counts) and hands
 * it to the pure `Values` functions; only `ttm/meta-line` may return HTML, and only for
 * `core/paragraph`'s `content` attribute.
 */
class Sources {

	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_action( 'init', [ self::class, 'register_sources' ] );
		add_filter( 'render_block_core/paragraph', [ self::class, 'drop_empty_bound' ], 20, 2 );
		add_filter( 'render_block_core/heading', [ self::class, 'drop_empty_bound' ], 20, 2 );
		add_filter( 'render_block_core/query-pagination-next', [ self::class, 'label_next' ], 10, 3 );
		add_filter( 'render_block_core/query-pagination-previous', [ self::class, 'label_previous' ], 10, 3 );
		add_filter( 'render_block_core/query-pagination', [ self::class, 'search_range' ], 10, 3 );
	}

	/**
	 * Register every source. No-op on WordPress versions without block bindings.
	 */
	public static function register_sources(): void {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}

		// Guard against re-registration: this runs on every `init` fire (including the test
		// harness's per-test re-fire), and the registry throws a doing_it_wrong() otherwise.
		if ( \WP_Block_Bindings_Registry::get_instance()->is_registered( 'ttm/kicker' ) ) {
			return;
		}

		register_block_bindings_source(
			'ttm/kicker',
			[
				'label'              => __( 'TTM: Kicker', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'kicker' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/meta-line',
			[
				'label'              => __( 'TTM: Meta line', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'meta_line' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/short-date',
			[
				'label'              => __( 'TTM: Short date', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'short_date' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/relative-date',
			[
				'label'              => __( 'TTM: Relative date', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'relative_date' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/category-count',
			[
				'label'              => __( 'TTM: Category count', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'category_count' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/today',
			[
				'label'              => __( 'TTM: Today', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'today' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/reading-time',
			[
				'label'              => __( 'TTM: Reading time', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'reading_time' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/word-count',
			[
				'label'              => __( 'TTM: Word count', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'word_count' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/comments-label',
			[
				'label'              => __( 'TTM: Comments wording', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'comments_label' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/journal-subline',
			[
				'label'              => __( 'TTM: Journal subline', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'journal_subline' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/series-name',
			[
				'label'              => __( 'TTM: Series name', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'series_name' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/series-part',
			[
				'label'              => __( 'TTM: Series part', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'series_part' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/pagination-label',
			[
				'label'              => __( 'TTM: Pagination label', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'pagination_label' ],
			]
		);

		register_block_bindings_source(
			'ttm/newsletter-copy',
			[
				'label'              => __( 'TTM: Newsletter copy', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'newsletter_copy' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/section-label',
			[
				'label'              => __( 'TTM: Section label', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'section_label' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);

		register_block_bindings_source(
			'ttm/archive-kind',
			[
				'label'              => __( 'TTM: Archive kind', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'archive_kind' ],
			]
		);

		register_block_bindings_source(
			'ttm/search-summary',
			[
				'label'              => __( 'TTM: Search summary', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'search_summary' ],
			]
		);

		register_block_bindings_source(
			'ttm/search-title',
			[
				'label'              => __( 'TTM: Search result title', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'search_title' ],
				'uses_context'       => [ 'postId' ],
			]
		);

		register_block_bindings_source(
			'ttm/search-dek',
			[
				'label'              => __( 'TTM: Search result excerpt', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'search_dek' ],
				'uses_context'       => [ 'postId' ],
			]
		);

		register_block_bindings_source(
			'ttm/author-name',
			[
				'label'              => __( 'TTM: Author name', 'ttm-core' ),
				'get_value_callback' => [ self::class, 'author_name' ],
			]
		);
	}

	/**
	 * `ttm/archive-kind` (Decision S5): "Section" / "Tag" / "Month" / "Year" / "Day" / "Author" /
	 * "Search" from the main query's conditionals; '' elsewhere.
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function archive_kind( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$flags = [
			'category' => is_category(),
			'tag'      => is_tag(),
			'month'    => is_month(),
			'year'     => is_year(),
			'day'      => is_day(),
			'author'   => is_author(),
			'search'   => is_search(),
		];

		return self::finalize( Values::archive_kind( $flags ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/search-summary`: '' outside `is_search()`. `{"format":"count"}` -> "14 results ·
	 * 2025–2026", `{"format":"order"}` -> "Ranked by relevance" / "Newest first" (both '' when
	 * nothing was found); no format -> "Results for “{q}”" or "Nothing matched “{q}”." ('' for
	 * an empty query).
	 *
	 * @param array{format?: string} $source_args    `{format: 'count'|'order'}` or none.
	 * @param WP_Block               $block_instance Consuming block.
	 * @param string                 $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function search_summary( array $source_args, $block_instance, string $attribute_name ): string {
		if ( ! is_search() ) {
			return '';
		}

		$format = (string) ( $source_args['format'] ?? '' );
		$found  = Search::found();
		$params = Search::params();

		if ( 'order' === $format ) {
			return self::finalize( $found > 0 ? Values::search_order( SearchFacets::NEWEST === $params['sort'] ) : '', $block_instance, $attribute_name );
		}

		if ( 'corrected' === $format ) {
			$corrected = SearchJetpack::corrected();

			return self::finalize( '' === $corrected || $found <= 0 ? '' : Values::search_corrected( Search::query(), $corrected ), $block_instance, $attribute_name );
		}

		if ( 'count' === $format ) {
			$years = $params['year'] > 0 ? [ $params['year'] ] : wp_list_pluck( Search::facets()['years'], 'year' );

			return self::finalize(
				Values::search_count( $found, empty( $years ) ? null : (int) min( $years ), empty( $years ) ? null : (int) max( $years ) ),
				$block_instance,
				$attribute_name
			);
		}

		return self::finalize( '' === Search::query() ? '' : Values::search_summary( get_search_query(), $found ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/search-title`: the looped post's title with the query's words in `<mark>` (plain
	 * outside a search). HTML only in a paragraph or heading's `content`.
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function search_title( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post = self::context_post( $block_instance );
		if ( ! $post ) {
			return '';
		}

		return self::finalize( Text::mark( self::plain( get_the_title( $post ) ), self::search_terms() ), $block_instance, $attribute_name, true, true );
	}

	/**
	 * `ttm/search-dek`: the looped post's excerpt with the query's words marked, or the
	 * passage of its text around the first match when neither title nor excerpt holds one
	 * (`Values::search_dek()`).
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function search_dek( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post = self::context_post( $block_instance );
		if ( ! $post ) {
			return '';
		}

		$value = Values::search_dek(
			self::plain( get_the_title( $post ) ),
			self::plain( get_the_excerpt( $post ) ),
			self::plain( strip_shortcodes( (string) $post->post_content ) ),
			self::search_terms(),
			(int) Config::get( 'search.snippet_chars', 180 )
		);

		return self::finalize( $value, $block_instance, $attribute_name, true );
	}

	/**
	 * The words of the page's search query worth marking; none outside a search.
	 *
	 * @return string[]
	 */
	private static function search_terms(): array {
		return is_search() ? Text::search_terms( Search::shown_query(), (int) Config::get( 'search.min_stem', 5 ) ) : [];
	}

	/**
	 * Markup as plain text: tags and comments out, entities decoded, whitespace collapsed.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function plain( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * `render_block_core/query-pagination` on a search page: "1–10 of 14" between the two
	 * links.
	 *
	 * @param string               $content Rendered block HTML.
	 * @param array<string, mixed> $parsed  Parsed block.
	 * @param WP_Block|null        $block   The pagination block.
	 * @return string
	 */
	public static function search_range( string $content, array $parsed = [], $block = null ): string {
		unset( $parsed );

		if ( ! is_search() || empty( $block->context['query']['inherit'] ) ) {
			return $content;
		}

		global $wp_query;
		$range = Values::search_range( max( 1, (int) get_query_var( 'paged' ) ), (int) Config::get( 'search.per_page', 10 ), (int) $wp_query->post_count, Search::found() );
		if ( '' === $range || ! preg_match( '/<(?:a|span)\b[^>]*class="wp-block-query-pagination-next/', $content, $next, PREG_OFFSET_CAPTURE ) ) {
			return $content;
		}

		return substr_replace( $content, '<span class="ttm-search-range">' . esc_html( $range ) . '</span>', (int) $next[0][1], 0 );
	}

	/**
	 * `ttm/newsletter-copy` (Decision S3): "Get the next part" on a single post that belongs to
	 * a series or on a series term archive, else "New posts by email."
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function newsletter_copy( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$in_series = is_tax( 'series' );

		if ( ! $in_series && is_singular( 'post' ) ) {
			$post_id   = (int) ( $block_instance->context['postId'] ?? get_queried_object_id() );
			$in_series = $post_id > 0 && null !== SeriesIndex::for_post( $post_id );
		}

		return self::finalize( Values::newsletter_title( $in_series ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/section-label` (Decision "New bindings"): `{"format":"more-in"}` -> "More in {primary
	 * category name}" on a singular post; `{"format":"series-in"}` -> "Series in {queried
	 * category name}" on a category archive; `{"format":"search-row"}` -> the looped post's
	 * primary category name, plain (R1-01: search result row kicker, whole-row-link safe); ''
	 * otherwise.
	 *
	 * @param array{format?: string} $source_args    `{format: 'more-in'|'series-in'|'search-row'}`.
	 * @param WP_Block               $block_instance Consuming block.
	 * @param string                 $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function section_label( array $source_args, $block_instance, string $attribute_name ): string {
		$format = (string) ( $source_args['format'] ?? 'more-in' );
		$name   = '';

		if ( 'more-in' === $format || 'search-row' === $format ) {
			$post_id     = (int) ( $block_instance->context['postId'] ?? 0 );
			$category_id = $post_id ? PrimaryCategory::id( $post_id ) : 0;
			$category    = $category_id ? get_term( $category_id, 'category' ) : null;
			$name        = $category && ! is_wp_error( $category ) ? (string) $category->name : '';
		} elseif ( 'series-in' === $format && is_category() ) {
			$queried = get_queried_object();
			$name    = $queried instanceof \WP_Term ? (string) $queried->name : '';
		}

		return self::finalize( Values::section_label( $format, $name ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/kicker`.
	 *
	 * @param array<string, mixed> $source_args     Unused: no args.
	 * @param WP_Block             $block_instance  Consuming block.
	 * @param string               $attribute_name  Consuming attribute.
	 * @return string
	 */
	public static function kicker( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post_id = (int) ( $block_instance->context['postId'] ?? 0 );
		if ( ! $post_id ) {
			return '';
		}

		$category_id  = PrimaryCategory::id( $post_id );
		$category     = $category_id ? get_term( $category_id, 'category' ) : null;
		$has_category = $category && ! is_wp_error( $category );

		$ctx = [
			'section_name' => $has_category ? $category->name : '',
			'is_politics'  => $has_category && (string) Config::get( 'sections.politics_slug', 'politics' ) === $category->slug,
		];

		$series = SeriesPosition::for_post( $post_id );
		if ( $series ) {
			$ctx['series_name'] = $series['name'];
			$ctx['part']        = $series['part'];
			$ctx['total']       = self::open_ended_total( $series['slug'] );
		}

		return self::finalize( Values::kicker( $ctx ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/meta-line`. Along with `ttm/author-name`'s `byline-link` format, the only sources
	 * allowed to return HTML (a "Part N: {title}" link here), and only into
	 * `core/paragraph`'s `content` attribute.
	 *
	 * @param array{parts?: string[]} $source_args    `{parts: string[]}`.
	 * @param WP_Block                $block_instance Consuming block.
	 * @param string                  $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function meta_line( array $source_args, $block_instance, string $attribute_name ): string {
		$post_id = (int) ( $block_instance->context['postId'] ?? 0 );
		$parts   = array_values( (array) ( $source_args['parts'] ?? [] ) );

		if ( ! $post_id || empty( $parts ) ) {
			return '';
		}

		$ctx = [];

		if ( in_array( 'date', $parts, true ) ) {
			$post        = get_post( $post_id );
			$ctx['date'] = $post ? self::short_date_string( $post->post_date ) : '';
		}

		if ( in_array( 'reading', $parts, true ) ) {
			$ctx['reading'] = 'short' === ( $source_args['readingFormat'] ?? 'long' )
				/* translators: %d: minutes to read. */
				? self::reading_time_string( $post_id, __( '%d min', 'ttm-core' ) )
				/* translators: %d: minutes to read. */
				: self::reading_time_string( $post_id, __( '%d min read', 'ttm-core' ) );
		}

		if ( in_array( 'prev-part', $parts, true ) ) {
			$prev = self::previous_part( $post_id );
			if ( $prev ) {
				$ctx['prev_part'] = $prev;
			}
		}

		if ( in_array( 'tags-or-series', $parts, true ) ) {
			$ctx['tags_or_series'] = self::tags_or_series( $post_id );
		}

		if ( self::in_politics( $post_id ) ) {
			$ctx['politics'] = true;
		}

		return self::finalize( Values::meta_line( $parts, $ctx ), $block_instance, $attribute_name, true );
	}

	/**
	 * `ttm/short-date`. `{"noYear":true}` (R1-04) drops the year entirely, for a row already
	 * grouped under a year label (`ttm-archive-by-year`); the default keeps `Dates::short()`'s
	 * year-when-different behaviour for the journal stream, search rows and hub part dates.
	 *
	 * @param array{noYear?: bool} $source_args    `{noYear: bool}`.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function short_date( array $source_args, $block_instance, string $attribute_name ): string {
		$post = self::context_post( $block_instance );
		if ( ! $post ) {
			return '';
		}

		$date = Clock::at( $post->post_date );
		if ( ! $date ) {
			return '';
		}

		$value = ! empty( $source_args['noYear'] )
			? Values::short_date_no_year( $date )
			: Values::short_date( $date, Clock::now() );

		return self::finalize( $value, $block_instance, $attribute_name );
	}

	/**
	 * `ttm/relative-date`.
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function relative_date( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post = self::context_post( $block_instance );
		if ( ! $post ) {
			return '';
		}

		$date = Clock::at( $post->post_date );
		if ( ! $date ) {
			return '';
		}

		$window      = (int) Config::get( 'journal.relative_day_window', 6 );
		$rail_window = (int) Config::get( 'journal.rail_window_days', 30 );

		return self::finalize( Values::relative_date( $date, Clock::now(), $window, $rail_window ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/category-count`.
	 *
	 * @param array{category?: string, format?: string} $source_args    `{category: slug, format: articles|short}`.
	 * @param WP_Block                                  $block_instance Consuming block.
	 * @param string                                    $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function category_count( array $source_args, $block_instance, string $attribute_name ): string {
		$slug   = (string) ( $source_args['category'] ?? '' );
		$format = (string) ( $source_args['format'] ?? 'articles' );

		$term  = '' !== $slug ? get_term_by( 'slug', $slug, 'category' ) : null;
		$count = $term && ! is_wp_error( $term ) ? (int) $term->count : 0;
		$text  = Values::category_count( $count, $format );

		if ( $term && ! is_wp_error( $term ) ) {
			$link = (string) get_category_link( $term );
			return self::finalize( Html::link( $link, $text ), $block_instance, $attribute_name, true );
		}

		return self::finalize( $text, $block_instance, $attribute_name );
	}

	/**
	 * `ttm/today`.
	 *
	 * @param array{format?: string} $source_args    `{format: masthead|compact|year}`.
	 * @param WP_Block               $block_instance Consuming block.
	 * @param string                 $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function today( array $source_args, $block_instance, string $attribute_name ): string {
		$format = (string) ( $source_args['format'] ?? 'masthead' );

		if ( 'footer' === $format ) {
			$value = Values::footer_line( get_bloginfo( 'name' ), Clock::now()->format( 'Y' ), Config::author_name() );
			return self::finalize( $value, $block_instance, $attribute_name );
		}

		return self::finalize( Values::today( Clock::now(), $format ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/author-name`. Formats: `by` (default), `name`, `byline-link` (HTML, only into
	 * `core/paragraph`'s `content`), `url`. `{"unlessInTitle": true}` -> '' when the site
	 * title already names the author (the masthead bylines).
	 *
	 * @param array{format?: string, unlessInTitle?: bool} $source_args    `{format: by|name|byline-link|url, unlessInTitle?}`.
	 * @param WP_Block                                     $block_instance Consuming block.
	 * @param string                                       $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function author_name( array $source_args, $block_instance, string $attribute_name ): string {
		$format = (string) ( $source_args['format'] ?? 'by' );
		$name   = Config::author_name();
		if ( ! empty( $source_args['unlessInTitle'] ) && Values::name_in_title( (string) get_bloginfo( 'name' ), $name ) ) {
			return '';
		}

		$value = Values::author_line( $format, $name, home_url( '/about/' ), Config::author_url() );

		return self::finalize( $value, $block_instance, $attribute_name, 'byline-link' === $format );
	}

	/**
	 * `ttm/reading-time`. `''` for a Journal post (03 §10: reading time is not shown there).
	 *
	 * @param array{format?: string} $source_args    `{format: long|short}`.
	 * @param WP_Block               $block_instance Consuming block.
	 * @param string                 $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function reading_time( array $source_args, $block_instance, string $attribute_name ): string {
		$format  = 'short' === ( $source_args['format'] ?? 'long' ) ? 'short' : 'long';
		$post_id = (int) ( $block_instance->context['postId'] ?? 0 );

		if ( ! $post_id ) {
			return '';
		}

		$words = (int) get_post_meta( $post_id, 'ttm_word_count', true );
		$wpm   = (int) Config::get( 'reading.words_per_minute', 230 );

		return self::finalize( Values::reading_time( $words, $wpm, $format, self::is_journal_post( $post_id ) ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/word-count` (`{"whenUnsyndicated": true}` -> '' when the post has any syndication URL).
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function word_count( array $source_args, $block_instance, string $attribute_name ): string {
		$post_id = (int) ( $block_instance->context['postId'] ?? 0 );
		if ( ! $post_id ) {
			return '';
		}

		$words      = (int) get_post_meta( $post_id, 'ttm_word_count', true );
		$suppressed = ! empty( $source_args['whenUnsyndicated'] ) && self::is_syndicated( $post_id );

		return self::finalize( Values::word_count( $words, $suppressed ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/comments-label` (`{"part": "title"|"count"|"cta"|"note"}`): the comments section's
	 * words for the post's section -- Discussion, Reflections or Reader notes (Comments\Threading).
	 *
	 * @param array<string, mixed> $source_args    `part`, default `title`.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function comments_label( array $source_args, $block_instance, string $attribute_name ): string {
		$post_id = (int) ( $block_instance->context['postId'] ?? 0 );
		if ( ! $post_id ) {
			return '';
		}

		return self::finalize(
			Values::comments_label( Threading::kind_of( $post_id ), (string) ( $source_args['part'] ?? 'title' ), (int) get_comments_number( $post_id ) ),
			$block_instance,
			$attribute_name
		);
	}

	/**
	 * Whether `ttm_syndication` holds at least one non-empty URL (SPEC §6.4 F14 inverse).
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function is_syndicated( int $post_id ): bool {
		$syndication = get_post_meta( $post_id, 'ttm_syndication', true );
		if ( ! is_array( $syndication ) ) {
			return false;
		}

		foreach ( $syndication as $url ) {
			if ( is_string( $url ) && '' !== trim( $url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Decision "Empty bound blocks": a paragraph/heading bound to a `ttm/*` source whose rendered
	 * text is empty renders nothing at all (06 governing rule: nothing renders empty).
	 *
	 * @param string               $content      Rendered block HTML.
	 * @param array<string, mixed> $parsed_block Parsed block.
	 * @return string
	 */
	public static function drop_empty_bound( string $content, array $parsed_block ): string {
		$source = (string) ( $parsed_block['attrs']['metadata']['bindings']['content']['source'] ?? '' );
		if ( 0 !== strpos( $source, 'ttm/' ) ) {
			return $content;
		}

		return '' === trim( wp_strip_all_tags( $content ) ) ? '' : $content;
	}

	/**
	 * `ttm/journal-subline`: "Sunday · Portland" (location appended only when set).
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function journal_subline( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post = self::context_post( $block_instance );
		if ( ! $post ) {
			return '';
		}

		$date = Clock::at( $post->post_date );
		if ( ! $date ) {
			return '';
		}

		$location = (string) get_post_meta( $post->ID, 'ttm_location', true );

		return self::finalize( Values::journal_subline( $date, $location ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/series-name`.
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function series_name( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post_id  = (int) ( $block_instance->context['postId'] ?? 0 );
		$position = $post_id ? SeriesPosition::for_post( $post_id ) : null;

		return self::finalize( Values::series_name( $position ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/series-part`: "Part 3 of 6", or F23's open-ended "Part 3".
	 *
	 * @param array<string, mixed> $source_args    Unused: no args.
	 * @param WP_Block             $block_instance Consuming block.
	 * @param string               $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function series_part( array $source_args, $block_instance, string $attribute_name ): string {
		unset( $source_args );

		$post_id  = (int) ( $block_instance->context['postId'] ?? 0 );
		$position = $post_id ? SeriesPosition::for_post( $post_id ) : null;

		if ( null !== $position ) {
			$position['total'] = self::open_ended_total( $position['slug'] );
		}

		return self::finalize( Values::series_part( $position ), $block_instance, $attribute_name );
	}

	/**
	 * `ttm/pagination-label`: "Older (2014–2022) →" / "← Newer (2023–2026)".
	 *
	 * @param array{dir?: string} $source_args    `{dir: older|newer}`.
	 * @param WP_Block            $block_instance Consuming block.
	 * @param string              $attribute_name Consuming attribute.
	 * @return string
	 */
	public static function pagination_label( array $source_args, $block_instance, string $attribute_name ): string {
		$dir = 'newer' === ( $source_args['dir'] ?? 'older' ) ? 'newer' : 'older';

		return self::finalize( self::resolve_pagination_label( $dir ), $block_instance, $attribute_name );
	}

	/**
	 * `render_block_core/query-pagination-next`: relabel "Older (2014–2022) →" when the
	 * pagination's query inherits the main query.
	 *
	 * @param string               $content      Rendered block HTML.
	 * @param array<string, mixed> $parsed_block Parsed block (unused).
	 * @param WP_Block             $block        The pagination-next block.
	 * @return string
	 */
	public static function label_next( string $content, $parsed_block, $block ): string {
		unset( $parsed_block );

		return self::relabel_pagination( $content, $block, 'older' );
	}

	/**
	 * `render_block_core/query-pagination-previous`: relabel "← Newer (2023–2026)".
	 *
	 * @param string               $content      Rendered block HTML.
	 * @param array<string, mixed> $parsed_block Parsed block (unused).
	 * @param WP_Block             $block        The pagination-previous block.
	 * @return string
	 */
	public static function label_previous( string $content, $parsed_block, $block ): string {
		unset( $parsed_block );

		return self::relabel_pagination( $content, $block, 'newer' );
	}

	/**
	 * Swap a pagination link's text for the year-range label, only when the query inherits the
	 * main query (a custom, non-inheriting query keeps core's own "Older"/"Newer" markup).
	 *
	 * @param string   $content Rendered block HTML.
	 * @param WP_Block $block   The pagination-next/previous block.
	 * @param string   $dir     `older` or `newer`.
	 * @return string
	 */
	private static function relabel_pagination( string $content, $block, string $dir ): string {
		if ( empty( $block->context['query']['inherit'] ) ) {
			return $content;
		}

		// A search that found nothing has no pages to step through (F31).
		if ( is_search() && 0 === Search::found() ) {
			return '';
		}

		// Decision "Pagination": core renders '' when there is no next/previous page; that
		// side becomes a disabled, unlinked span with the literal (year-less) label.
		if ( '' === trim( $content ) ) {
			$tag = 'older' === $dir ? 'next' : 'previous';

			return sprintf(
				'<span class="wp-block-query-pagination-%1$s is-disabled">%2$s</span>',
				$tag,
				esc_html( is_search() ? Values::search_page_label( $dir ) : Values::pagination_disabled_label( $dir ) )
			);
		}

		$label = is_search() ? Values::search_page_label( $dir ) : self::resolve_pagination_label( $dir );
		if ( '' === $label ) {
			return $content;
		}

		if ( preg_match( '/(<a[^>]*>)(.*?)(<\/a>)/s', $content, $matches ) ) {
			return $matches[1] . esc_html( $label ) . $matches[3];
		}

		return $content;
	}

	/**
	 * The formatted pagination label for a direction, from `Query\Archive::year_range()`'s pure
	 * year-range lookup and `Values::pagination_label()`'s formatting -- the single source of
	 * the "Older"/"← Newer" translatable strings. `''` when there is no target page.
	 *
	 * @param string $dir `older` or `newer`.
	 * @return string
	 */
	public static function resolve_pagination_label( string $dir ): string {
		$range = Archive::year_range( $dir );

		if ( null === $range ) {
			return '';
		}

		return Values::pagination_label( $dir, $range['from'], $range['to'] );
	}

	/**
	 * The consuming block's contextual post, or null.
	 *
	 * @param WP_Block $block_instance Consuming block.
	 * @return \WP_Post|null
	 */
	private static function context_post( $block_instance ): ?\WP_Post {
		$post_id = (int) ( $block_instance->context['postId'] ?? 0 );

		return $post_id ? get_post( $post_id ) : null;
	}

	/**
	 * A MySQL datetime formatted with Dates::short() relative to now. Duplicated here (rather
	 * than reused from `Blocks\Helpers::date_short()`) because `Bindings/` may not import
	 * `Blocks/` (SPEC §4.2); both compositions of `Support\Clock` + `Support\Dates` stay in
	 * sync because neither has any other logic.
	 *
	 * @param string $mysql_date MySQL datetime string.
	 * @return string
	 */
	private static function short_date_string( string $mysql_date ): string {
		$date = Clock::at( $mysql_date );
		if ( ! $date ) {
			return '';
		}

		return Dates::short( $date, Clock::now() );
	}

	/**
	 * Reading time, formatted with `%d` for the minute count. Duplicated here (rather than
	 * reused from `Blocks\Helpers::reading_time()`) because `Bindings/` may not import
	 * `Blocks/` (SPEC §4.2).
	 *
	 * @param int    $post_id Post id.
	 * @param string $format  sprintf() format containing one `%d`.
	 * @return string
	 */
	private static function reading_time_string( int $post_id, string $format ): string {
		$words   = (int) get_post_meta( $post_id, 'ttm_word_count', true );
		$minutes = Text::reading_minutes( $words, (int) Config::get( 'reading.words_per_minute', 230 ) );

		return sprintf( $format, $minutes );
	}

	/**
	 * Whether a post carries the "politics" category (Opinion's child, 03 §1), in any position
	 * — not just primary.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function in_politics( int $post_id ): bool {
		$politics_slug = (string) Config::get( 'sections.politics_slug', 'politics' );

		foreach ( wp_get_post_categories( $post_id ) as $category_id ) {
			$category = get_term( $category_id, 'category' );
			if ( $category && ! is_wp_error( $category ) && $politics_slug === $category->slug ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The previous published part `{part, title, url}`, or null (none, or this is part 1).
	 *
	 * @param int $post_id Current post id.
	 * @return array{part:int, title:string, url:string}|null
	 */
	private static function previous_part( int $post_id ): ?array {
		$row = SeriesIndex::for_post( $post_id );
		if ( ! $row ) {
			return null;
		}

		$current_part = 0;
		foreach ( $row['parts'] as $entry ) {
			if ( (int) $entry['post_id'] === $post_id ) {
				$current_part = (int) $entry['part'];
				break;
			}
		}

		if ( $current_part <= 1 ) {
			return null;
		}

		foreach ( $row['parts'] as $entry ) {
			if ( (int) $entry['part'] === $current_part - 1 && 'publish' === $entry['status'] ) {
				return [
					'part'  => $current_part - 1,
					'title' => (string) $entry['title'],
					'url'   => (string) get_permalink( $entry['post_id'] ),
				];
			}
		}

		return null;
	}

	/**
	 * Whether a post's primary category is Journal.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function is_journal_post( int $post_id ): bool {
		$category_id = PrimaryCategory::id( $post_id );
		if ( ! $category_id ) {
			return false;
		}

		$category = get_term( $category_id, 'category' );

		return $category && ! is_wp_error( $category ) && (string) Config::get( 'sections.journal_slug', 'journal' ) === $category->slug;
	}

	/**
	 * The series' declared total parts, or null when `ttm_total_parts` is open-ended (0/empty).
	 *
	 * @param string $slug Series term slug.
	 * @return int|null
	 */
	private static function open_ended_total( string $slug ): ?int {
		$term = get_term_by( 'slug', $slug, 'series' );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}

		$raw = (int) get_term_meta( $term->term_id, 'ttm_total_parts', true );

		return $raw > 0 ? $raw : null;
	}

	/**
	 * "Series: Reading CVEs, 4 of 4" when the post is in a series, else up to
	 * `archive.row_tags` tag names joined with ", "; `''` with neither (P5-04 archive row).
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private static function tags_or_series( int $post_id ): string {
		$series = SeriesPosition::for_post( $post_id );

		if ( $series ) {
			return Values::series_tag_label( $series['name'], $series['part'], self::open_ended_total( $series['slug'] ) );
		}

		$limit = (int) Config::get( 'archive.row_tags', 2 );
		$tags  = get_the_tags( $post_id );

		if ( ! is_array( $tags ) || empty( $tags ) ) {
			return '';
		}

		$names = wp_list_pluck( array_slice( $tags, 0, $limit ), 'name' );

		return Values::tags_line( $names );
	}

	/**
	 * An HTML-capable source keeps its markup only in `core/paragraph`'s `content` attribute
	 * (and, for the search title's `<mark>`, `core/heading`'s); every other source/attribute
	 * combination is plain text (SPEC §6.3).
	 *
	 * @param string   $value          The source's raw value.
	 * @param WP_Block $block_instance Consuming block.
	 * @param string   $attribute_name Consuming attribute.
	 * @param bool     $allow_html     Whether this source is HTML-capable at all.
	 * @param bool     $in_heading     Whether a heading's content may keep the markup too.
	 * @return string
	 */
	private static function finalize( string $value, $block_instance, string $attribute_name, bool $allow_html = false, bool $in_heading = false ): string {
		$block = (string) ( $block_instance->name ?? '' );

		if ( $allow_html && 'content' === $attribute_name && ( 'core/paragraph' === $block || ( $in_heading && 'core/heading' === $block ) ) ) {
			return $value;
		}

		return wp_strip_all_tags( $value );
	}
}
