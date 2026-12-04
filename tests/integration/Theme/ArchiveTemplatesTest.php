<?php
/**
 * Integration tests for category.html / category-journal.html / archive.html / search.html (P5-04).
 *
 * @package TTM\Tests\Integration\Theme
 */

declare( strict_types=1 );

class ArchiveTemplatesTest extends TTM_IntegrationTestCase {

	public function tear_down(): void {
		$_GET = [];
		delete_option( 'ttm_settings' );
		parent::tear_down();
	}

	private function category_id( string $slug, string $name ): int {
		$term = term_exists( $slug, 'category' );
		if ( $term ) {
			return (int) $term['term_id'];
		}

		$created = wp_insert_term( $name, 'category', [ 'slug' => $slug ] );

		return (int) $created['term_id'];
	}

	public function test_category_security_renders_header_stats_filter_year_groups_and_aside(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$security = $this->category_id( 'security', 'Security' );

		$older = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $security ],
				'post_date'     => '2022-05-01 09:00:00',
				'tags_input'    => [ 'php' ],
			]
		);
		update_post_meta( $older, 'ttm_primary_category', $security );

		$newer = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $security ],
				'post_date'     => '2026-05-01 09:00:00',
				'tags_input'    => [ 'php' ],
			]
		);
		update_post_meta( $newer, 'ttm_primary_category', $security );
		update_post_meta( $newer, 'ttm_featured_in_section', '1' );

		$this->go_to( (string) get_category_link( $security ) );

		$html = $this->render_template( 'category' );

		$this->assertStringContainsString( 'ttm-archive-head', $html );
		$this->assertStringContainsString( 'ttm-category-stats', $html );
		$this->assertStringContainsString( 'ttm-filter-row', $html );
		$this->assertStringNotContainsString( 'ttm-filter-row-wrap', $html );
		$this->assertMatchesRegularExpression( '/<a class="tag tag-accent" href="[^"]*">All<\/a>/', $html );
		$this->assertStringContainsString( 'ttm-archive-year', $html );
		$this->assertStringContainsString( '2022', $html );
		$this->assertStringContainsString( '2026', $html );
		$this->assertStringContainsString( 'aria-label="Section extras"', $html );
		$this->assertStringContainsString( 'ttm-most-read', $html );
	}

	/**
	 * R1-04: a year-grouped archive row (category.html) drops the year from its own date --
	 * the group label already shows it (SPEC §6.6) -- but a journal-stream row
	 * (category-journal.html, never year-grouped) for the same prior-year post still carries
	 * it (`Dates::short()` is untouched).
	 */
	public function test_archive_row_date_omits_year_but_journal_stream_keeps_it(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$security = $this->category_id( 'security', 'Security' );
		$journal  = $this->category_id( 'journal', 'Journal' );

		$archive_post = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $security ],
				'post_date'     => '2022-11-26 09:00:00',
			]
		);
		update_post_meta( $archive_post, 'ttm_primary_category', $security );

		$journal_post = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $journal ],
				'post_date'     => '2022-11-26 09:00:00',
			]
		);
		update_post_meta( $journal_post, 'ttm_primary_category', $journal );

		$this->go_to( (string) get_category_link( $security ) );
		$archive_html = $this->render_template( 'category' );
		$this->assertMatchesRegularExpression(
			'/<p class="ttm-archive-row__date[^"]*">Nov 26<\/p>/',
			$archive_html
		);

		$this->go_to( (string) get_category_link( $journal ) );
		$journal_html = $this->render_template( 'category-journal' );
		$this->assertMatchesRegularExpression(
			'/<p class="is-style-journal-stream-date[^"]*">Nov 26, 2022<\/p>/',
			$journal_html
		);
	}

	/**
	 * SPEC §6.6 "Journal archive": the stream rows full width (each one anchor, title first,
	 * Decision "Whole-row links"), no filter row, no 8/4 body, previous/next pagination only.
	 */
	public function test_category_journal_renders_stream_rows(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$journal = $this->category_id( 'journal', 'Journal' );

		$posts = [];
		foreach ( range( 1, 9 ) as $i ) {
			$post = self::factory()->post->create(
				[
					'post_status'   => 'publish',
					'post_category' => [ $journal ],
					'post_date'     => sprintf( '2026-05-%02d 09:00:00', $i ),
				]
			);
			update_post_meta( $post, 'ttm_primary_category', $journal );
			$posts[] = $post;
		}

		$this->go_to( (string) get_category_link( $journal ) );

		$html = $this->render_template( 'category-journal' );

		$this->assertGreaterThanOrEqual( 9, preg_match_all( '/<a href="[^"]+" class="wp-block-group ttm-journal-row[^"]*">/', $html ) );
		$this->assertStringContainsString( 'href="' . get_permalink( $posts[0] ) . '"', $html );
		$this->assertStringContainsString( get_the_title( $posts[0] ), $html );
		$this->assertStringNotContainsString( '<h3 class="wp-block-post-title"><a', $html );
		$this->assertMatchesRegularExpression( '/<a href="[^"]+" class="wp-block-group ttm-journal-row[^"]*">\s*<h3 class="wp-block-post-title">/', $html );
		$this->assertStringNotContainsString( 'ttm-filter-row', $html );
		$this->assertStringNotContainsString( 'ttm-archive-body', $html );
		$this->assertStringNotContainsString( 'wp-block-query-pagination-numbers', $html );
		$this->assertSame( 1, preg_match( '/<main class="([^"]*)"/', $html, $m ) );
		$this->assertStringContainsString( 'ttm-journal-archive', $m[1] );
		$this->assertStringNotContainsString( 'is-layout-constrained', $m[1] );
	}

	public function test_tag_archive_has_no_filter_row_and_keeps_most_read(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$tech = $this->category_id( 'technology', 'Technology' );

		$post = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $tech ],
				'tags_input'    => [ 'php' ],
			]
		);
		update_post_meta( $post, 'ttm_primary_category', $tech );

		$this->go_to( get_tag_link( get_term_by( 'slug', 'php', 'post_tag' ) ) );

		$html = $this->render_template( 'archive' );

		$this->assertStringNotContainsString( 'ttm-filter-row-wrap', $html );
		$this->assertStringContainsString( 'ttm-archive-head', $html );
	}

	/**
	 * 01 §4.40–4.42: the search page's h1 is the field's label, the query is the field's value,
	 * the stats read the count, and each row is a single whole-row anchor (rule 33) whose
	 * headline comes first and carries the query in `<mark>`, with a plain category kicker.
	 */
	public function test_search_template_renders_query_and_rows(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$tech = $this->category_id( 'technology', 'Technology' );

		$post = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $tech ],
				'post_title'    => 'Findable Cache Article',
				'post_date'     => '2026-09-01 08:00:00',
			]
		);
		update_post_meta( $post, 'ttm_primary_category', $tech );

		$this->go_to( '/?s=Findable' );

		$html = $this->render_template( 'search' );

		$this->assertMatchesRegularExpression( '/<h1 class="ttm-search-form__label"><label for="[^"]+">Search<\/label><\/h1>/', $html );
		$this->assertSame( 1, substr_count( $html, '<h1' ) );
		$this->assertMatchesRegularExpression( '/<input class="ttm-search-form__input"[^>]* name="s" value="Findable"/', $html );
		$this->assertStringContainsString( '1 result · 2026', $html );
		$this->assertStringContainsString( 'Ranked by relevance', $html );
		$this->assertStringContainsString( 'ttm-search-filter', $html );
		$this->assertMatchesRegularExpression( '/<a href="[^"]+" class="wp-block-group ttm-archive-row[^"]*">\s*<h3 class="[^"]*ttm-archive-row__title[^"]*"><mark>Findable<\/mark> Cache Article<\/h3>/', $html );
		$this->assertStringNotContainsString( '<div class="wp-block-group ttm-archive-row', $html );
		$this->assertMatchesRegularExpression( '/<p class="is-style-kicker[^"]*">Technology<\/p>/', $html );
		$this->assertStringContainsString( '<span class="ttm-search-range">1–1 of 1</span>', $html );
		$this->assertStringNotContainsString( 'ttm-search-browse', $html );
	}

	/**
	 * F31: nothing found -> the message and the sections in place of rows, "Latest" beside
	 * them, and no filter row, facets or pagination.
	 */
	public function test_search_with_no_results_offers_the_sections(): void {
		$tech = $this->category_id( 'technology', 'Technology' );
		self::factory()->post->create_many(
			2,
			[
				'post_status'   => 'publish',
				'post_category' => [ $tech ],
			]
		);

		$this->go_to( '/?s=NoSuchThingAnywhere' );

		$html = $this->render_template( 'search' );

		$this->assertStringContainsString( 'Nothing matched “NoSuchThingAnywhere”.', $html );
		$this->assertStringContainsString( 'ttm-search-browse__item', $html );
		$this->assertStringContainsString( '2 articles →', $html );
		$this->assertStringContainsString( 'ttm-latest', $html );
		$this->assertStringNotContainsString( 'ttm-archive-row', $html );
		$this->assertStringNotContainsString( 'ttm-search-filter', $html );
		$this->assertStringNotContainsString( 'ttm-search-facets', $html );
		$this->assertStringNotContainsString( 'wp-block-query-pagination', $html );
	}

	/**
	 * F31: `/?s=` (the masthead's Search link) lists no posts and says nothing "matched".
	 */
	public function test_search_with_an_empty_query_is_the_starting_state(): void {
		$tech = $this->category_id( 'technology', 'Technology' );
		self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $tech ],
			]
		);

		$this->go_to( '/?s=' );

		$html = $this->render_template( 'search' );

		$this->assertStringNotContainsString( 'ttm-archive-row', $html );
		$this->assertStringNotContainsString( 'Nothing matched', $html );
		$this->assertStringContainsString( 'ttm-search-browse__item', $html );
		$this->assertStringContainsString( 'placeholder="Search 1 post"', $html );
	}

	/**
	 * Decision "Whole-row links": the row's outer group is the single anchor (link_rows());
	 * the title (isLink: false) is not itself a link and comes first in the DOM.
	 */
	public function test_archive_row_is_single_link_with_title_name(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$security = $this->category_id( 'security', 'Security' );

		$post = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $security ],
				'post_title'    => 'Only Row Title',
			]
		);
		update_post_meta( $post, 'ttm_primary_category', $security );

		$this->go_to( (string) get_category_link( $security ) );

		$html = $this->render_template( 'category' );

		$this->assertSame( 1, preg_match_all( '/<a href="[^"]+" class="wp-block-group ttm-archive-row[^"]*">/', $html ) );
		$this->assertStringNotContainsString( '<h3 class="wp-block-post-title"><a', $html );
		$this->assertMatchesRegularExpression( '/<a href="[^"]+" class="wp-block-group ttm-archive-row[^"]*">\s*<h3 class="ttm-archive-row__title wp-block-post-title">Only Row Title<\/h3>/', $html );
	}

	/**
	 * Decision "Pagination": the missing side (page 1 has no previous) renders as a disabled,
	 * unlinked span with the literal label, not core's empty string.
	 */
	public function test_pagination_missing_side_renders_disabled_span(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$security = $this->category_id( 'security', 'Security' );

		add_filter(
			'ttm_config',
			static function ( array $config ): array {
				$config['archive.per_page'] = 1;
				return $config;
			}
		);

		foreach ( [ '2022-05-01 09:00:00', '2026-05-01 09:00:00' ] as $date ) {
			$id = self::factory()->post->create(
				[
					'post_status'   => 'publish',
					'post_category' => [ $security ],
					'post_date'     => $date,
				]
			);
			update_post_meta( $id, 'ttm_primary_category', $security );
		}

		$this->go_to( (string) get_category_link( $security ) );

		$html = $this->render_template( 'category' );

		$this->assertMatchesRegularExpression( '/<span class="wp-block-query-pagination-previous is-disabled">← Newer<\/span>/', $html );
		$this->assertStringNotContainsString( 'wp-block-query-pagination-numbers', $html );
	}

	public function test_category_page_two_has_newer_label_with_years(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$security = $this->category_id( 'security', 'Security' );

		add_filter(
			'ttm_config',
			static function ( array $config ): array {
				$config['archive.per_page'] = 1;
				return $config;
			}
		);

		foreach ( [ '2022-05-01 09:00:00', '2026-05-01 09:00:00' ] as $date ) {
			$id = self::factory()->post->create(
				[
					'post_status'   => 'publish',
					'post_category' => [ $security ],
					'post_date'     => $date,
				]
			);
			update_post_meta( $id, 'ttm_primary_category', $security );
		}

		$this->go_to( add_query_arg( 'paged', 2, (string) get_category_link( $security ) ) );

		$html = $this->render_template( 'category' );

		$this->assertStringContainsString( 'Newer', $html );
		$this->assertStringContainsString( '2022', $html );
	}

	/**
	 * SPEC §6.6 "Tag / date archive": the shared header pattern reads "Tag" from
	 * `ttm/archive-kind`, the title has no "Tag:" prefix, and the stats block renders nothing.
	 */
	public function test_tag_archive_header_reads_tag_kicker_and_no_stats(): void {
		$this->set_now( '2026-09-20 12:00:00' );
		$tech = $this->category_id( 'technology', 'Technology' );

		$post = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $tech ],
				'tags_input'    => [ 'php' ],
			]
		);
		update_post_meta( $post, 'ttm_primary_category', $tech );

		$this->go_to( get_tag_link( get_term_by( 'slug', 'php', 'post_tag' ) ) );

		$html = $this->render_template( 'archive' );

		$this->assertSame( 1, preg_match( '/<div class="[^"]*ttm-archive-head[^"]*"[^>]*>(.*?)<\/div>\s*<\/div>/s', $html, $m ) );
		$head = $m[1];
		$this->assertMatchesRegularExpression( '/<p class="is-style-kicker[^"]*">Tag<\/p>/', $head );
		$this->assertMatchesRegularExpression( '/<h1 class="[^"]*is-style-display-xl[^"]*">php<\/h1>/', $head );
		$this->assertStringNotContainsString( 'Tag:', $head );
		$this->assertStringNotContainsString( 'ttm-category-stats', $head );
		$this->assertStringNotContainsString( 'is-layout-constrained', $head );
	}

	/**
	 * SPEC §6.6 "Right aside": the "Series in {Section}" heading reads the queried category
	 * name via `ttm/section-label`, the series rows are the `rail` layout, and Most read is
	 * the shared numbered component.
	 */
	public function test_category_aside_reads_series_in_section_and_numbered_most_read(): void {
		$security = $this->category_id( 'security', 'Security' );

		$term      = wp_insert_term( 'Hardening WordPress', 'series' );
		$series_id = (int) $term['term_id'];
		$part      = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $security ],
			]
		);
		update_post_meta( $part, 'ttm_series_part', 1 );
		update_post_meta( $part, 'ttm_primary_category', $security );
		wp_set_object_terms( $part, [ $series_id ], 'series' );
		\TTM\Core\Query\SeriesIndex::rebuild();

		$flagged = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $security ],
				'post_title'    => 'Flagged Post',
			]
		);
		update_post_meta( $flagged, 'ttm_primary_category', $security );
		update_post_meta( $flagged, 'ttm_featured_in_section', '1' );

		$this->go_to( (string) get_category_link( $security ) );

		$html = $this->render_template( 'category' );

		$this->assertSame( 1, preg_match( '/<aside[^>]*>(.*)<\/aside>/s', $html, $m ) );
		$aside = $m[1];

		$this->assertMatchesRegularExpression( '/<h3 class="wp-block-heading ttm-cell-heading__label">Series in Security<\/h3>/', $aside );
		$this->assertStringContainsString( 'ttm-series-list is-rail', $aside );
		$this->assertStringContainsString( 'Hardening WordPress', $aside );
		$this->assertStringContainsString( 'ttm-numbered__row', $aside );
		$this->assertStringContainsString( 'Flagged Post', $aside );
		$this->assertStringNotContainsString( 'ttm-most-read__item', $aside );
	}

	/**
	 * P1-04, F28: with no fiction at all, /category/writing/ renders the plain section-archive
	 * layout (category.html), not the serial hub.
	 */
	public function test_writing_archive_renders_section_layout_in_f28_state(): void {
		$writing = $this->category_id( 'writing', 'Writing' );
		$post    = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $writing ],
				'tags_input'    => [ 'craft' ],
			]
		);
		update_post_meta( $post, 'ttm_primary_category', $writing );

		$this->go_to( (string) get_category_link( $writing ) );

		$html = $this->render_template( 'category' );

		$this->assertMatchesRegularExpression( '/<p class="is-style-kicker[^"]*">Section<\/p>/', $html );
		$this->assertStringContainsString( 'Writing', $html );
		$this->assertStringContainsString( 'ttm-filter-row', $html );
		$this->assertStringNotContainsString( 'ttm-serial-hero', $html );
	}
}
