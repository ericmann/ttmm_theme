<?php
/**
 * Pure value functions for the front-page block-binding sources (SPEC §6.3, 03 §13).
 *
 * @package TTM\Core\Bindings
 */

declare( strict_types=1 );

namespace TTM\Core\Bindings;

use DateTimeImmutable;
use TTM\Core\Support\Dates;
use TTM\Core\Support\Html;
use TTM\Core\Support\Text;

/**
 * No WordPress data reads: every input is already-resolved arrays/DateTimeImmutable so these
 * are directly unit-testable (SPEC rule 9 compliant: no clock reads here, callers pass `$now`).
 */
class Values {

	/**
	 * "Technology · Series: Hardening WordPress, part 3 of 6"; open-ended → "part 3";
	 * `is_politics` → "Opinion · Politics".
	 *
	 * @param array{section_name?: string, series_name?: string, part?: int, total?: int|null, is_politics?: bool} $ctx Context.
	 * @return string
	 */
	public static function kicker( array $ctx ): string {
		$section = (string) ( $ctx['section_name'] ?? '' );

		if ( ! empty( $ctx['is_politics'] ) ) {
			return sprintf( '%1$s · %2$s', $section, __( 'Politics', 'ttm-core' ) );
		}

		if ( ! empty( $ctx['series_name'] ) ) {
			$part  = (int) ( $ctx['part'] ?? 0 );
			$total = $ctx['total'] ?? null;

			$part_label = null !== $total
				? sprintf(
					/* translators: 1: part number, 2: total parts. */
					__( 'part %1$d of %2$d', 'ttm-core' ),
					$part,
					(int) $total
				)
				: sprintf(
					/* translators: %d: part number. */
					__( 'part %d', 'ttm-core' ),
					$part
				);

			return sprintf(
				/* translators: 1: section name, 2: series name, 3: "part N [of M]". */
				__( '%1$s · Series: %2$s, %3$s', 'ttm-core' ),
				$section,
				(string) $ctx['series_name'],
				$part_label
			);
		}//end if

		return $section;
	}

	/**
	 * Join the requested parts (`date`, `reading`, `prev-part`) with " · "; `prev-part` renders
	 * as a link "Part 2: {title}" (the only meta-line part that may carry HTML). When
	 * `$ctx['politics']` is set, "Politics" is always appended last (03 §1: an Opinion post
	 * also filed under the Politics child category), independent of `$parts`.
	 *
	 * @param string[]                                                                                                                                $parts Requested parts, in order.
	 * @param array{date?: string, reading?: string, prev_part?: array{part:int, title:string, url:string}, politics?: bool, tags_or_series?: string} $ctx Context.
	 * @return string
	 */
	public static function meta_line( array $parts, array $ctx ): string {
		$pieces = [];

		foreach ( $parts as $part ) {
			switch ( $part ) {
				case 'date':
					if ( ! empty( $ctx['date'] ) ) {
						$pieces[] = (string) $ctx['date'];
					}
					break;
				case 'reading':
					if ( ! empty( $ctx['reading'] ) ) {
						$pieces[] = (string) $ctx['reading'];
					}
					break;
				case 'prev-part':
					if ( ! empty( $ctx['prev_part']['url'] ) ) {
						$prev  = $ctx['prev_part'];
						$label = sprintf(
							/* translators: 1: previous part number, 2: previous part's title. */
							__( 'Part %1$d: %2$s', 'ttm-core' ),
							(int) ( $prev['part'] ?? 0 ),
							(string) ( $prev['title'] ?? '' )
						);
						$pieces[] = Html::link( (string) $prev['url'], $label );
					}
					break;
				case 'tags-or-series':
					if ( ! empty( $ctx['tags_or_series'] ) ) {
						$pieces[] = (string) $ctx['tags_or_series'];
					}
					break;
			}//end switch
		}//end foreach

		if ( ! empty( $ctx['politics'] ) ) {
			$pieces[] = __( 'Politics', 'ttm-core' );
		}

		return implode( ' · ', $pieces );
	}

	/**
	 * "Sept 20", or "Jul 30, 2025" when the year differs from `$now`.
	 *
	 * @param DateTimeImmutable $d   Date.
	 * @param DateTimeImmutable $now Reference "now".
	 * @return string
	 */
	public static function short_date( DateTimeImmutable $d, DateTimeImmutable $now ): string {
		return Dates::short( $d, $now );
	}

	/**
	 * "Sept 20" -- never a year, for a row already grouped under a year label (R1-01/R1-04:
	 * `ttm/short-date` `{"noYear":true}`, `ttm-archive-by-year` rows). `Dates::short()` itself is
	 * untouched: the journal stream, search rows and hub part dates keep the year when it differs.
	 *
	 * @param DateTimeImmutable $d Date.
	 * @return string
	 */
	public static function short_date_no_year( DateTimeImmutable $d ): string {
		return Dates::short_month( $d ) . ' ' . $d->format( 'j' );
	}

	/**
	 * "Today · Sept 20" / "Yesterday · Sept 19" / "Thursday · Sept 17" (within `$window` days) /
	 * "Sept 3" (within `$rail_window` days) / "Aug 3, 2026" (older — always with year, even the
	 * current year; Decisions, P3-05).
	 *
	 * @param DateTimeImmutable $d           Date.
	 * @param DateTimeImmutable $now         Reference "now".
	 * @param int               $window      Days that still get a weekday name (journal.relative_day_window).
	 * @param int               $rail_window Days that still get a bare short date (journal.rail_window_days).
	 * @return string
	 */
	public static function relative_date( DateTimeImmutable $d, DateTimeImmutable $now, int $window, int $rail_window ): string {
		$label = Dates::relative_day( $d, $now, $window );

		if ( null !== $label ) {
			return $label . ' · ' . Dates::short( $d, $now );
		}

		if ( Dates::days_between( $d, $now ) <= $rail_window ) {
			return Dates::short( $d, $now );
		}

		return Dates::short_with_year( $d );
	}

	/**
	 * "431 articles →" / "431 →" / "All 431 entries" / "Full journal · 87 entries"; 0 → "All →"
	 * for every format (F25).
	 *
	 * @param int    $count  Post count.
	 * @param string $format `articles`, `short`, `entries` or `journal-full`.
	 * @return string
	 */
	public static function category_count( int $count, string $format ): string {
		if ( 0 === $count ) {
			return __( 'All →', 'ttm-core' );
		}

		if ( 'journal-full' === $format ) {
			/* translators: %d: journal entry count. */
			return sprintf( __( 'Full journal · %d entries', 'ttm-core' ), $count );
		}

		if ( 'entries' === $format ) {
			/* translators: %d: post count. */
			return sprintf( __( 'All %d entries', 'ttm-core' ), $count );
		}

		if ( 'short' === $format ) {
			/* translators: %d: post count. */
			return sprintf( __( '%d →', 'ttm-core' ), $count );
		}

		return sprintf(
			/* translators: %d: post count. */
			_n( '%d article →', '%d articles →', $count, 'ttm-core' ),
			$count
		);
	}

	/**
	 * `masthead` → "Sunday, September 20, 2026"; `compact` → "Sun, Sept 20, 2026"; `year` → "2026".
	 *
	 * @param DateTimeImmutable $now    Reference "now".
	 * @param string            $format `masthead`, `compact`, or `year`.
	 * @return string
	 */
	public static function today( DateTimeImmutable $now, string $format ): string {
		switch ( $format ) {
			case 'compact':
				return Dates::compact( $now );
			case 'year':
				return $now->format( 'Y' );
			case 'masthead':
			default:
				return Dates::masthead( $now );
		}
	}

	/**
	 * "These Things Matter · © 2026 {author_name} · Built on WordPress" (SPEC §6.1.8): the
	 * footer's single meta line, bound via `ttm/today format=footer`.
	 *
	 * @param string $site_name   Site name (`get_bloginfo('name')`).
	 * @param string $year        Four-digit year.
	 * @param string $author_name Owner's display name (`Config::author_name()`).
	 * @return string
	 */
	public static function footer_line( string $site_name, string $year, string $author_name ): string {
		/* translators: 1: site name, 2: four-digit year, 3: author name. */
		return sprintf( __( '%1$s · © %2$s %3$s · Built on WordPress', 'ttm-core' ), $site_name, $year, $author_name );
	}

	/**
	 * `ttm/author-name` formats: `by` (default) → "by {author_name}"; `name` → the name;
	 * `byline-link` → `<span>by</span> <a href="{about_url}">{author_name}</a>` (HTML, only
	 * into `core/paragraph`'s `content`, like `ttm/meta-line`); `url` → `$author_url`.
	 * `''` name → `''` (the empty bound paragraph renders nothing).
	 *
	 * @param string $format     `by`, `name`, `byline-link` or `url`.
	 * @param string $name       Owner's display name (`Config::author_name()`).
	 * @param string $about_url  `/about/` URL for `byline-link`.
	 * @param string $author_url `Config::author_url()`, for `url`.
	 * @return string
	 */
	public static function author_line( string $format, string $name, string $about_url, string $author_url ): string {
		if ( '' === $name ) {
			return '';
		}

		switch ( $format ) {
			case 'name':
				return $name;
			case 'byline-link':
				return Html::el( 'span', [], Html::text( __( 'by', 'ttm-core' ) ) ) . ' ' . Html::link( $about_url, $name );
			case 'url':
				return $author_url;
			case 'by':
			default:
				/* translators: %s: author name. */
				return sprintf( __( 'by %s', 'ttm-core' ), $name );
		}
	}

	/**
	 * Whether the site title already names the author ("Ada Example's Blog"), so a masthead
	 * byline under it would repeat the name (`ttm/author-name` `{"unlessInTitle": true}`).
	 * Case-insensitive; an empty name never matches.
	 *
	 * @param string $site_name Site title (`get_bloginfo( 'name' )`).
	 * @param string $name      Owner's display name (`Config::author_name()`).
	 * @return bool
	 */
	public static function name_in_title( string $site_name, string $name ): bool {
		return '' !== $name && false !== mb_stripos( $site_name, $name );
	}

	/**
	 * "14 min read" / "14 min"; `''` for a Journal post (03 §10: not shown there).
	 *
	 * @param int    $words      Word count.
	 * @param int    $wpm        Reading speed (reading.words_per_minute).
	 * @param string $format     `long` or `short`.
	 * @param bool   $is_journal Whether the post's primary category is Journal.
	 * @return string
	 */
	public static function reading_time( int $words, int $wpm, string $format, bool $is_journal ): string {
		if ( $is_journal ) {
			return '';
		}

		$minutes = Text::reading_minutes( $words, $wpm );

		if ( 'short' === $format ) {
			/* translators: %d: minutes to read. */
			return sprintf( __( '%d min', 'ttm-core' ), $minutes );
		}

		/* translators: %d: minutes to read. */
		return sprintf( __( '%d min read', 'ttm-core' ), $minutes );
	}

	/**
	 * "248 words"; `''` when the count is 0 (not yet computed).
	 *
	 * @param int  $words      Word count.
	 * @param bool $suppressed `whenUnsyndicated` in effect: the post is syndicated, so the
	 *                         standing-note column must not repeat the count (F14 inverse).
	 * @return string
	 */
	public static function word_count( int $words, bool $suppressed = false ): string {
		if ( $suppressed ) {
			return '';
		}

		if ( 0 === $words ) {
			return '';
		}

		/* translators: %d: word count. */
		return sprintf( _n( '%d word', '%d words', $words, 'ttm-core' ), $words );
	}

	/**
	 * The comments section's words. `title`: Discussion / Reflections / Reader notes; `count`:
	 * "3 comments" ('' at 0); `cta`: the button that opens the form; `note`: the line under the
	 * form ('' for a discussion).
	 *
	 * @param string $kind  `discussion`, `reflections` or `notes`.
	 * @param string $part  `title`, `count`, `cta` or `note`.
	 * @param int    $count Approved comments.
	 * @return string
	 */
	public static function comments_label( string $kind, string $part, int $count = 0 ): string {
		if ( 'count' === $part ) {
			if ( $count < 1 ) {
				return '';
			}
			switch ( $kind ) {
				case 'reflections':
					/* translators: %d: number of reflections left on a journal entry. */
					return sprintf( _n( '%d reflection', '%d reflections', $count, 'ttm-core' ), $count );
				case 'notes':
					/* translators: %d: number of reader notes on a chapter or story. */
					return sprintf( _n( '%d note', '%d notes', $count, 'ttm-core' ), $count );
				default:
					/* translators: %d: number of comments. */
					return sprintf( _n( '%d comment', '%d comments', $count, 'ttm-core' ), $count );
			}
		}

		$words = [
			'discussion'  => [
				'title' => __( 'Discussion', 'ttm-core' ),
				'cta'   => $count > 0 ? __( 'Join the discussion', 'ttm-core' ) : __( 'Start the discussion', 'ttm-core' ),
				'note'  => '',
			],
			'reflections' => [
				'title' => __( 'Reflections', 'ttm-core' ),
				'cta'   => __( 'Leave a reflection', 'ttm-core' ),
				'note'  => __( 'I read every reflection. I don’t reply here.', 'ttm-core' ),
			],
			'notes'       => [
				'title' => __( 'Reader notes', 'ttm-core' ),
				'cta'   => __( 'Leave a note', 'ttm-core' ),
				'note'  => __( 'Notes are read before they appear. Please don’t spoil later chapters.', 'ttm-core' ),
			],
		];

		return $words[ $kind ][ $part ] ?? $words['discussion'][ $part ] ?? '';
	}

	/**
	 * "Sunday · Portland"; location appended only when set.
	 *
	 * @param DateTimeImmutable $date     Post date.
	 * @param string            $location `ttm_location` meta, or ''.
	 * @return string
	 */
	public static function journal_subline( DateTimeImmutable $date, string $location ): string {
		$weekday = Dates::weekday( $date );

		return '' !== $location ? $weekday . ' · ' . $location : $weekday;
	}

	/**
	 * The series name, or `''` without a series.
	 *
	 * @param array{name?: string}|null $position `Blocks\Helpers::series_position()` shape.
	 * @return string
	 */
	public static function series_name( ?array $position ): string {
		return null !== $position ? (string) ( $position['name'] ?? '' ) : '';
	}

	/**
	 * "Part 3 of 6", or F23's open-ended "Part 3"; `''` without a series.
	 *
	 * @param array{part?: int, total?: int|null}|null $position `Blocks\Helpers::series_position()`
	 *                                                            shape, with `total` overridden to
	 *                                                            null when open-ended.
	 * @return string
	 */
	public static function series_part( ?array $position ): string {
		if ( null === $position ) {
			return '';
		}

		$part  = (int) ( $position['part'] ?? 0 );
		$total = $position['total'] ?? null;

		if ( null === $total ) {
			/* translators: %d: part number. */
			return sprintf( __( 'Part %d', 'ttm-core' ), $part );
		}

		/* translators: 1: part number, 2: total parts. */
		return sprintf( __( 'Part %1$d of %2$d', 'ttm-core' ), $part, (int) $total );
	}

	/**
	 * "Older (2014–2022) →" / "← Newer (2023–2026)"; same year collapses to one; `''` without
	 * a target page (no years).
	 *
	 * @param string   $dir       `older` or `newer`.
	 * @param int|null $from_year Earliest year on the target page.
	 * @param int|null $to_year   Latest year on the target page.
	 * @return string
	 */
	public static function pagination_label( string $dir, ?int $from_year, ?int $to_year ): string {
		if ( null === $from_year || null === $to_year ) {
			return '';
		}

		$lo    = min( $from_year, $to_year );
		$hi    = max( $from_year, $to_year );
		$range = $lo === $hi ? (string) $lo : $lo . '–' . $hi;

		if ( 'newer' === $dir ) {
			/* translators: %s: year or year range. */
			return sprintf( __( '← Newer (%s)', 'ttm-core' ), $range );
		}

		/* translators: %s: year or year range. */
		return sprintf( __( 'Older (%s) →', 'ttm-core' ), $range );
	}

	/**
	 * "Series: Reading CVEs, 4 of 4" (archive row meta-line's `tags-or-series` part); the
	 * open-ended form has no "of M" (P5-04 reuses the P3-05/06/07/08 open-ended convention).
	 *
	 * @param string   $name  Series name.
	 * @param int      $part  Part number.
	 * @param int|null $total Total parts, or null when open-ended.
	 * @return string
	 */
	public static function series_tag_label( string $name, int $part, ?int $total ): string {
		$part_label = null !== $total
			? sprintf(
				/* translators: 1: part number, 2: total parts. */
				__( '%1$d of %2$d', 'ttm-core' ),
				$part,
				$total
			)
			: sprintf(
				/* translators: %d: part number. */
				__( 'part %d', 'ttm-core' ),
				$part
			);

		/* translators: 1: series name, 2: "N of M" or "part N". */
		return sprintf( __( 'Series: %1$s, %2$s', 'ttm-core' ), $name, $part_label );
	}

	/**
	 * Newsletter box title (Decision S3): "Get the next part" in series contexts (a single
	 * post that belongs to a series, or a series term archive), else "New posts by email." (Jetpack
	 * sends each post as it publishes; subscribers can switch to a daily or weekly digest).
	 *
	 * @param bool $in_series Whether the request is a series context.
	 * @return string
	 */
	public static function newsletter_title( bool $in_series ): string {
		return $in_series
			? __( 'Get the next part', 'ttm-core' )
			: __( 'New posts by email.', 'ttm-core' );
	}

	/**
	 * Cell-heading label with the section name inline (Decision "New bindings"): `more-in` ->
	 * "More in Technology", `series-in` -> "Series in Technology", `search-row` -> "Technology"
	 * (plain, for the search result row kicker, R1-01); `''` without a name or for an unknown
	 * format.
	 *
	 * @param string $format `more-in`, `series-in` or `search-row`.
	 * @param string $name   Category name, or ''.
	 * @return string
	 */
	public static function section_label( string $format, string $name ): string {
		if ( '' === $name ) {
			return '';
		}

		if ( 'more-in' === $format ) {
			/* translators: %s: category name. */
			return sprintf( __( 'More in %s', 'ttm-core' ), $name );
		}

		if ( 'series-in' === $format ) {
			/* translators: %s: category name. */
			return sprintf( __( 'Series in %s', 'ttm-core' ), $name );
		}

		if ( 'search-row' === $format ) {
			return $name;
		}

		return '';
	}

	/**
	 * Archive kicker (Decision S5): the first true flag, in this order, names the archive --
	 * "Section" (category), "Tag", "Month", "Year", "Day", "Author", "Search"; `''` otherwise
	 * (the bound paragraph is then dropped, Decision "Empty bound blocks").
	 *
	 * @param array<string, bool> $flags `category|tag|month|year|day|author|search` => bool.
	 * @return string
	 */
	public static function archive_kind( array $flags ): string {
		$labels = [
			'category' => __( 'Section', 'ttm-core' ),
			'tag'      => __( 'Tag', 'ttm-core' ),
			'month'    => __( 'Month', 'ttm-core' ),
			'year'     => __( 'Year', 'ttm-core' ),
			'day'      => __( 'Day', 'ttm-core' ),
			'author'   => __( 'Author', 'ttm-core' ),
			'search'   => __( 'Search', 'ttm-core' ),
		];

		foreach ( $labels as $kind => $label ) {
			if ( ! empty( $flags[ $kind ] ) ) {
				return $label;
			}
		}

		return '';
	}

	/**
	 * Join tag names for the "tags-or-series" meta-line part (Decision "New bindings"
	 * extension): middle dots, not commas.
	 *
	 * @param string[] $names Tag names.
	 * @return string
	 */
	public static function tags_line( array $names ): string {
		return implode( ' · ', $names );
	}

	/**
	 * The disabled side of pagination (Decision "Pagination"): literal, with no year range,
	 * since there is no target page to name one from.
	 *
	 * @param string $dir `older` or `newer`.
	 * @return string
	 */
	public static function pagination_disabled_label( string $dir ): string {
		return 'newer' === $dir
			? __( '← Newer', 'ttm-core' )
			: __( 'Older →', 'ttm-core' );
	}

	/**
	 * Search results summary (Decision "New bindings"): "Results for “{q}”" or "Nothing
	 * matched “{q}”." when there are none; '' when not a search request (the caller checks
	 * `is_search()`).
	 *
	 * @param string $query Search query.
	 * @param int    $found Matching post count.
	 * @return string
	 */
	public static function search_summary( string $query, int $found ): string {
		if ( 0 === $found ) {
			/* translators: %s: the search query. */
			return sprintf( __( 'Nothing matched “%s”.', 'ttm-core' ), $query );
		}

		/* translators: %s: the search query. */
		return sprintf( __( 'Results for “%s”', 'ttm-core' ), $query );
	}

	/**
	 * The line under a search that Jetpack answered for a corrected spelling: what was typed
	 * found nothing, and whose results these are.
	 *
	 * @param string $typed     The query as typed.
	 * @param string $corrected The query searched for.
	 * @return string
	 */
	public static function search_corrected( string $typed, string $corrected ): string {
		/* translators: 1: the search query as typed, 2: the corrected query the results are for. */
		return sprintf( __( 'No results for “%1$s”. Showing results for “%2$s”.', 'ttm-core' ), $typed, $corrected );
	}

	/**
	 * "14 results · 2025–2026" (one year collapses; no years, no range); '' when nothing was
	 * found.
	 *
	 * @param int      $found     Matching post count.
	 * @param int|null $from_year Earliest year among the results.
	 * @param int|null $to_year   Latest year among the results.
	 * @return string
	 */
	public static function search_count( int $found, ?int $from_year, ?int $to_year ): string {
		if ( $found <= 0 ) {
			return '';
		}

		/* translators: %s: number of search results. */
		$label = sprintf( _n( '%s result', '%s results', $found, 'ttm-core' ), number_format_i18n( $found ) );

		if ( null === $from_year || null === $to_year ) {
			return $label;
		}

		$lo = min( $from_year, $to_year );
		$hi = max( $from_year, $to_year );

		return $label . ' · ' . ( $lo === $hi ? (string) $lo : $lo . '–' . $hi );
	}

	/**
	 * How the results are ordered: "Newest first" or "Ranked by relevance".
	 *
	 * @param bool $newest Whether the newest-first sort is on.
	 * @return string
	 */
	public static function search_order( bool $newest ): string {
		return $newest ? __( 'Newest first', 'ttm-core' ) : __( 'Ranked by relevance', 'ttm-core' );
	}

	/**
	 * "1–10 of 14": the results on this page; '' when there are none.
	 *
	 * @param int $page     Page number, from 1.
	 * @param int $per_page Results per page.
	 * @param int $on_page  Results on this page.
	 * @param int $found    Matching post count.
	 * @return string
	 */
	public static function search_range( int $page, int $per_page, int $on_page, int $found ): string {
		if ( $on_page <= 0 || $found <= 0 ) {
			return '';
		}

		$first = ( max( 1, $page ) - 1 ) * $per_page + 1;

		/* translators: 1: first result on the page, 2: last result on the page, 3: all results. */
		return sprintf( __( '%1$s–%2$s of %3$s', 'ttm-core' ), number_format_i18n( $first ), number_format_i18n( $first + $on_page - 1 ), number_format_i18n( $found ) );
	}

	/**
	 * Search pagination: "← Previous" / "Next →" (results are ranked, so "Newer"/"Older" would
	 * be wrong).
	 *
	 * @param string $dir `older` (next page) or `newer` (previous page).
	 * @return string
	 */
	public static function search_page_label( string $dir ): string {
		return 'newer' === $dir ? __( '← Previous', 'ttm-core' ) : __( 'Next →', 'ttm-core' );
	}

	/**
	 * A search result's line under the headline, as HTML with the query's words marked: the
	 * excerpt when the headline or the excerpt already shows why the post matched, else the
	 * passage of the text around the first match, else the excerpt unmarked.
	 *
	 * @param string   $title   Post title, plain text.
	 * @param string   $excerpt Post excerpt, plain text.
	 * @param string   $content Post text, plain text.
	 * @param string[] $terms   From Text::search_terms().
	 * @param int      $chars   Passage length in characters.
	 * @return string
	 */
	public static function search_dek( string $title, string $excerpt, string $content, array $terms, int $chars ): string {
		if ( ! Text::has_term( $title, $terms ) && ! Text::has_term( $excerpt, $terms ) ) {
			$passage = Text::snippet( $content, $terms, $chars );
			if ( '' !== $passage ) {
				return Text::mark( $passage, $terms );
			}
		}

		return Text::mark( $excerpt, $terms );
	}
}
