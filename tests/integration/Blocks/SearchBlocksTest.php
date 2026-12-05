<?php
/**
 * Integration tests for the search blocks: ttm/search-form, ttm/search-filter,
 * ttm/search-facets and ttm/search-browse (01 §4.40–4.43).
 *
 * @package TTM\Tests\Integration\Blocks
 */

declare( strict_types=1 );

use TTM\Core\Query\Search;

class SearchBlocksTest extends TTM_IntegrationTestCase {

	private function category_id( string $slug, string $name ): int {
		$term = term_exists( $slug, 'category' );
		if ( $term ) {
			return (int) $term['term_id'];
		}

		return (int) wp_insert_term( $name, 'category', [ 'slug' => $slug ] )['term_id'];
	}

	/**
	 * Two "needle" posts: Technology 2026 (in a series) and Security 2024.
	 */
	private function fixtures(): void {
		$series = (int) wp_insert_term( 'Hardening', 'series', [ 'slug' => 'hardening' ] )['term_id'];
		$first  = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_title'    => 'Needle one',
				'post_category' => [ $this->category_id( 'technology', 'Technology' ) ],
				'post_date'     => '2026-03-01 08:00:00',
			]
		);
		wp_set_object_terms( $first, [ $series ], 'series' );

		self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_title'    => 'Needle two',
				'post_category' => [ $this->category_id( 'security', 'Security' ) ],
				'post_date'     => '2024-05-01 08:00:00',
			]
		);
	}

	private function visit( string $url ): void {
		Search::reset();
		// A full URL: go_to() fills $_GET (the filters) only when the URL has a scheme.
		$this->go_to( home_url( $url ) );
	}

	public function tear_down(): void {
		$_GET = [];
		parent::tear_down();
	}

	public function test_form_carries_the_query_and_counts_the_posts(): void {
		$this->fixtures();
		$this->visit( '/?s=needle' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-form /-->' );

		$this->assertMatchesRegularExpression( '/<form class="ttm-search-form[^"]*"[^>]* role="search" method="get" action="' . preg_quote( esc_url( home_url( '/' ) ), '/' ) . '"/', $html );
		$this->assertStringContainsString( '<h1 class="ttm-search-form__label">', $html );
		$this->assertStringContainsString( 'name="s" value="needle" placeholder="Search 2 posts"', $html );
		$this->assertStringContainsString( 'class="btn btn-secondary ttm-search-form__submit" type="submit"', $html );
		$this->assertSame( 1, preg_match( '/<label for="([^"]+)"/', $html, $label ) );
		$this->assertStringContainsString( 'id="' . $label[1] . '"', $html );
	}

	/**
	 * Rule 50: with no search in the request the form is still a form (the 404 uses it), its
	 * label a paragraph and its field empty.
	 */
	public function test_form_rule_50_no_context(): void {
		$this->fixtures();
		$this->visit( '/' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-form /-->' );

		$this->assertStringContainsString( '<p class="ttm-search-form__label">', $html );
		$this->assertStringNotContainsString( '<h1', $html );
		$this->assertStringContainsString( 'value=""', $html );
	}

	public function test_form_escapes_the_query(): void {
		$this->visit( '/?s=' . rawurlencode( '"><script>x</script>' ) );

		$html = $this->render_block_html( '<!-- wp:ttm/search-form /-->' );

		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_filter_lists_all_and_each_section_with_counts_and_the_sort(): void {
		$this->fixtures();
		$this->visit( '/?s=needle' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-filter /-->' );

		$this->assertStringContainsString( 'ttm-search-filter ttm-filter-row', $html );
		$this->assertMatchesRegularExpression( '/<a class="tag tag-accent" href="[^"]*\?s=needle" rel="nofollow" aria-current="true">All <span class="ttm-search-filter__count">2<\/span><\/a>/', $html );
		$this->assertMatchesRegularExpression( '/<a class="tag tag-neutral" href="[^"]*\?s=needle&#038;section=technology" rel="nofollow">Technology <span class="ttm-search-filter__count">1<\/span><\/a>/', $html );
		$this->assertMatchesRegularExpression( '/<a class="tag tag-neutral" href="[^"]*section=security" rel="nofollow">Security /', $html );
		$this->assertMatchesRegularExpression( '/<a class="ttm-search-filter__sort is-current" href="[^"]*\?s=needle" rel="nofollow" aria-current="true">Relevance<\/a>/', $html );
		$this->assertMatchesRegularExpression( '/<a class="ttm-search-filter__sort" href="[^"]*sort=newest" rel="nofollow">Newest<\/a>/', $html );
	}

	public function test_filter_marks_the_active_section_and_sort_and_keeps_the_other_filters(): void {
		$this->fixtures();
		$this->visit( '/?s=needle&section=security&yr=2024&sort=newest' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-filter /-->' );

		$this->assertMatchesRegularExpression( '/<a class="tag tag-accent" href="[^"]*section=security&#038;yr=2024&#038;sort=newest" rel="nofollow" aria-current="true">Security /', $html );
		$this->assertMatchesRegularExpression( '/<a class="tag tag-neutral" href="[^"]*\?s=needle&#038;yr=2024&#038;sort=newest" rel="nofollow">All /', $html );
		$this->assertMatchesRegularExpression( '/<a class="ttm-search-filter__sort is-current" href="[^"]*" rel="nofollow" aria-current="true">Newest<\/a>/', $html );
	}

	public function test_filter_renders_nothing_without_results_or_a_query(): void {
		$this->fixtures();

		$this->visit( '/?s=nothingmatchesthis' );
		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-filter /-->' ) ) );

		$this->visit( '/?s=' );
		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-filter /-->' ) ) );
	}

	/**
	 * A filter that empties the page keeps the row, so the reader can step back out of it.
	 */
	public function test_filter_stays_when_only_the_filter_is_empty(): void {
		$this->fixtures();
		$this->visit( '/?s=needle&section=security&yr=2026' );

		$this->assertSame( 0, Search::found() );
		$this->assertStringContainsString( 'ttm-search-filter', $this->render_block_html( '<!-- wp:ttm/search-filter /-->' ) );
	}

	public function test_filter_and_facets_rule_50_no_context(): void {
		$this->fixtures();
		$this->visit( '/' );

		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-filter /-->' ) ) );
		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-facets /-->' ) ) );
		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-facets {"facet":"series"} /-->' ) ) );
		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-browse /-->' ) ) );
	}

	public function test_year_facet_lists_years_newest_first_as_filters(): void {
		$this->fixtures();
		$this->visit( '/?s=needle' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-facets /-->' );

		$this->assertStringContainsString( 'ttm-search-facets is-year', $html );
		$this->assertStringContainsString( '>By year</h2>', $html );
		$this->assertLessThan( strpos( $html, '>2024<' ), strpos( $html, '>2026<' ) );
		$this->assertMatchesRegularExpression( '/<a class="ttm-search-facets__item" href="[^"]*\?s=needle&#038;yr=2026" rel="nofollow">\s*<span class="ttm-search-facets__name">2026<\/span>\s*<span class="ttm-search-facets__count">1<\/span>/', $html );
	}

	public function test_active_year_links_back_to_every_year(): void {
		$this->fixtures();
		$this->visit( '/?s=needle&yr=2026' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-facets /-->' );

		$this->assertMatchesRegularExpression( '/<a class="ttm-search-facets__item is-current" href="[^"]*\?s=needle" rel="nofollow" aria-current="true">/', $html );
		$this->assertStringContainsString( '(remove filter)', $html );
		$this->assertStringContainsString( 'yr=2024', $html );
	}

	public function test_series_facet_links_to_the_series(): void {
		$this->fixtures();
		$this->visit( '/?s=needle' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-facets {"facet":"series"} /-->' );

		$this->assertStringContainsString( 'ttm-search-facets is-series', $html );
		$this->assertStringContainsString( '>In series</h2>', $html );
		$link = get_term_link( 'hardening', 'series' );
		$this->assertIsString( $link );
		$this->assertStringContainsString( 'href="' . esc_url( $link ) . '"', $html );
		$this->assertStringNotContainsString( 'nofollow', $html );
	}

	public function test_series_facet_renders_nothing_when_no_part_matched(): void {
		$this->fixtures();
		$this->visit( '/?s=needle&section=security' );

		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-facets {"facet":"series"} /-->' ) ) );
	}

	public function test_browse_renders_nothing_when_the_search_found_something(): void {
		$this->fixtures();
		$this->visit( '/?s=needle' );

		$this->assertSame( '', trim( $this->render_block_html( '<!-- wp:ttm/search-browse /-->' ) ) );
	}

	public function test_browse_says_nothing_matched_and_lists_sections_with_posts(): void {
		$this->fixtures();
		$this->category_id( 'faith', 'Faith' );
		$this->visit( '/?s=nothingmatchesthis' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-browse /-->' );

		$this->assertStringContainsString( 'Nothing matched “nothingmatchesthis”.', $html );
		$this->assertStringContainsString( 'Check the spelling', $html );
		$this->assertMatchesRegularExpression( '/<a class="ttm-search-browse__item" href="[^"]+">\s*<span class="ttm-search-browse__name">Technology<\/span>\s*<span class="ttm-search-browse__count">\s*1 article →/', $html );
		$this->assertStringNotContainsString( 'Faith', $html );
	}

	public function test_browse_offers_the_unfiltered_search_when_a_filter_emptied_it(): void {
		$this->fixtures();
		$this->visit( '/?s=needle&section=security&yr=2026&sort=newest' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-browse /-->' );

		$this->assertStringContainsString( 'Nothing in this filter.', $html );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*\?s=needle&#038;sort=newest" rel="nofollow">Search every section and year<\/a>/', $html );
	}

	public function test_browse_for_an_empty_query_has_no_message(): void {
		$this->fixtures();
		$this->visit( '/?s=' );

		$html = $this->render_block_html( '<!-- wp:ttm/search-browse /-->' );

		$this->assertStringNotContainsString( 'ttm-search-browse__none', $html );
		$this->assertStringContainsString( 'Browse by section', $html );
	}
}
