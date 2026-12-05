<?php
/**
 * Unit tests for the search strings in TTM\Core\Bindings\Values.
 *
 * @package TTM\Tests\Unit\Bindings
 */

declare( strict_types=1 );

namespace TTM\Tests\Unit\Bindings;

use Brain\Monkey\Functions;
use TTM\Core\Bindings\Values;
use TTM\Tests\Unit\TestCase;

class SearchValuesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'number_format_i18n' )->alias( static fn ( $n ): string => number_format( (float) $n ) );
	}

	public function test_count_with_year_range_single_year_and_no_years(): void {
		$this->assertSame( '14 results · 2025–2026', Values::search_count( 14, 2026, 2025 ) );
		$this->assertSame( '1 result · 2026', Values::search_count( 1, 2026, 2026 ) );
		$this->assertSame( '1,262 results', Values::search_count( 1262, null, null ) );
	}

	public function test_count_is_empty_when_nothing_was_found(): void {
		$this->assertSame( '', Values::search_count( 0, 2025, 2026 ) );
	}

	public function test_order(): void {
		$this->assertSame( 'Ranked by relevance', Values::search_order( false ) );
		$this->assertSame( 'Newest first', Values::search_order( true ) );
	}

	public function test_range(): void {
		$this->assertSame( '1–10 of 14', Values::search_range( 1, 10, 10, 14 ) );
		$this->assertSame( '11–14 of 14', Values::search_range( 2, 10, 4, 14 ) );
		$this->assertSame( '', Values::search_range( 1, 10, 0, 0 ) );
	}

	public function test_page_labels(): void {
		$this->assertSame( '← Previous', Values::search_page_label( 'newer' ) );
		$this->assertSame( 'Next →', Values::search_page_label( 'older' ) );
	}

	public function test_dek_is_the_marked_excerpt_when_title_or_excerpt_hold_the_query(): void {
		$this->assertSame(
			'Years of <mark>Kubernetes</mark> adoption.',
			Values::search_dek( 'A tool', 'Years of Kubernetes adoption.', 'Body text about kubernetes.', [ 'kubernet' ], 80 )
		);
		$this->assertSame(
			'A plain excerpt.',
			Values::search_dek( 'Kubernetes tool', 'A plain excerpt.', 'Body text about kubernetes.', [ 'kubernet' ], 80 )
		);
	}

	public function test_dek_is_the_matching_passage_when_only_the_text_holds_the_query(): void {
		$this->assertSame(
			'Body text about <mark>kubernetes</mark>.',
			Values::search_dek( 'A tool', 'A plain excerpt.', 'Body text about kubernetes.', [ 'kubernet' ], 80 )
		);
	}

	public function test_dek_falls_back_to_the_excerpt_when_nothing_matches(): void {
		$this->assertSame( 'A plain &amp; simple excerpt.', Values::search_dek( 'A tool', 'A plain & simple excerpt.', 'Body.', [ 'kubernet' ], 80 ) );
	}
}
