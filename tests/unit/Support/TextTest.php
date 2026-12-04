<?php
/**
 * Unit tests for TTM\Core\Support\Text.
 *
 * @package TTM\Tests\Unit\Support
 */

declare( strict_types=1 );

namespace TTM\Tests\Unit\Support;

use TTM\Core\Support\Text;
use TTM\Tests\Unit\TestCase;

class TextTest extends TestCase {

	public function test_word_count_ignores_code_blocks_shortcodes_and_tags(): void {
		$content = '<!-- wp:paragraph --><p>One two three</p><!-- /wp:paragraph -->'
			. '<!-- wp:code --><pre><code>ignored code words here</code></pre><!-- /wp:code -->'
			. '[gallery ids="1,2,3"]'
			. '<pre>more ignored words in a raw pre block</pre>'
			. '[/gallery]'
			. '<p>Four five.</p>';

		$this->assertSame( 5, Text::word_count( $content ) );
	}

	public function test_sentence_excerpt_returns_whole_sentence_without_ellipsis(): void {
		$text = 'One two three four five. Six seven eight.';

		$this->assertSame( 'One two three four five.', Text::sentence_excerpt( $text, 5, 20 ) );
	}

	public function test_sentence_excerpt_extends_to_sentence_end(): void {
		$text = 'One two three four five six seven. Eight nine.';

		// Cutting at 5 words lands mid-sentence ("One two three four five"); extend to the period at word 7.
		$this->assertSame( 'One two three four five six seven.', Text::sentence_excerpt( $text, 5, 20 ) );
	}

	public function test_sentence_excerpt_cuts_back_to_earlier_sentence(): void {
		// First sentence ends at word 5 ("echo."); the next 30 words have no punctuation at all,
		// so extending (up to max_words = words + 15, matching the old hardcoded "+15") never
		// finds a boundary and the excerpt must cut back to the earlier sentence instead of
		// hard-truncating with an ellipsis.
		$tail = array_fill( 0, 30, 'word' );
		$text = 'Alpha beta gamma delta echo. ' . implode( ' ', $tail );

		$this->assertSame( 'Alpha beta gamma delta echo.', Text::sentence_excerpt( $text, 10, 25 ) );
	}

	public function test_sentence_excerpt_hard_caps_at_max_words_with_ellipsis(): void {
		$words = array_fill( 0, 40, 'word' );
		$text  = implode( ' ', $words );

		// No terminator anywhere: the hard cut now lands at $max_words (15), not $words (10).
		$this->assertSame( str_repeat( 'word ', 14 ) . 'word…', Text::sentence_excerpt( $text, 10, 15 ) );
	}

	public function test_sentence_excerpt_extends_only_up_to_max_words(): void {
		// A terminator exists at word 10, but max_words caps the search at 8: neither the
		// extend-forward search (words..max_words) nor the cut-back search (words/2..words)
		// ever reaches it, so the result is a hard cut at max_words, not the word-10 sentence.
		$text = 'One two three four five six seven eight nine ten.';

		$this->assertSame(
			'One two three four five six seven eight…',
			Text::sentence_excerpt( $text, 5, 8 )
		);
	}

	public function test_truncate_sentences_keeps_short_text(): void {
		$this->assertSame(
			'One two three.',
			Text::truncate_sentences( 'One two three.', 10 )
		);
	}

	public function test_truncate_sentences_cuts_at_sentence_boundary(): void {
		$text = 'One two three. Four five six seven eight nine ten.';

		$this->assertSame(
			'One two three.',
			Text::truncate_sentences( $text, 6 )
		);
	}

	public function test_truncate_sentences_falls_back_to_word_cut_with_ellipsis(): void {
		$text = 'One two three four five six seven eight nine ten';

		$this->assertSame(
			'One two three four five…',
			Text::truncate_sentences( $text, 5 )
		);
	}

	public function test_curly_quotes_pairs_double_quotes_and_apostrophes(): void {
		$input  = 'She said "it\'s <b>fine</b>" to us.';
		$result = Text::curly_quotes( $input );

		$this->assertSame( 'She said “it’s <b>fine</b>” to us.', $result );
	}

	public function test_strip_outer_quotes_drops_an_unclosed_leading_quote(): void {
		$this->assertSame( 'I hate, I despise your religious feasts; stream!', Text::strip_outer_quotes( '"I hate, I despise your religious feasts; stream!' ) );
	}

	public function test_strip_outer_quotes_drops_a_matching_pair(): void {
		$this->assertSame( 'Be still.', Text::strip_outer_quotes( '"Be still."' ) );
		$this->assertSame( 'Be still.', Text::strip_outer_quotes( ' “Be still.” ' ) );
	}

	public function test_strip_outer_quotes_keeps_inner_pairs(): void {
		$this->assertSame( 'A," he said, "B.', Text::strip_outer_quotes( '"A," he said, "B."' ) );
		$this->assertSame( 'He said: "I am the LORD."', Text::strip_outer_quotes( 'He said: "I am the LORD."' ) );
	}

	public function test_reading_minutes_rounds_up_and_floors_at_one(): void {
		$this->assertSame( 1, Text::reading_minutes( 10, 230 ) );
		$this->assertSame( 2, Text::reading_minutes( 231, 230 ) );
		$this->assertSame( 5, Text::reading_minutes( 1000, 230 ) );
	}

	public function test_search_terms_drop_stop_words_short_words_and_endings(): void {
		$this->assertSame( [ 'kubernet', 'deployment', 'php' ], Text::search_terms( 'The Kubernetes deployments "of" PHP', 5 ) );
		$this->assertSame( [ 'the', 'of' ], Text::search_terms( 'the of', 5 ) );
		$this->assertSame( [], Text::search_terms( ' ? ', 5 ) );
	}

	public function test_mark_wraps_whole_words_that_begin_with_a_term_and_escapes_the_rest(): void {
		$this->assertSame(
			'A &lt;b&gt;<mark>Kubernetes</mark>&lt;/b&gt; &amp; <mark>kube</mark> tool, not minikube',
			Text::mark( 'A <b>Kubernetes</b> & kube tool, not minikube', [ 'kube' ] )
		);
	}

	public function test_mark_without_terms_or_matches_only_escapes(): void {
		$this->assertSame( 'Tom &amp; Jerry', Text::mark( 'Tom & Jerry', [] ) );
		$this->assertSame( 'Tom &amp; Jerry', Text::mark( 'Tom & Jerry', [ 'spike' ] ) );
	}

	public function test_has_term_matches_word_starts_case_insensitively(): void {
		$this->assertTrue( Text::has_term( 'Deployments are hard', [ 'deployment' ] ) );
		$this->assertFalse( Text::has_term( 'Redeployment', [ 'deployment' ] ) );
		$this->assertFalse( Text::has_term( 'anything', [] ) );
	}

	public function test_snippet_is_the_passage_around_the_first_match(): void {
		$text = str_repeat( 'alpha beta gamma delta ', 10 ) . 'then Kubernetes arrives ' . str_repeat( 'epsilon zeta eta theta ', 10 );

		$snippet = Text::snippet( $text, [ 'kubernet' ], 80 );

		$this->assertStringStartsWith( '… ', $snippet );
		$this->assertStringEndsWith( ' …', $snippet );
		$this->assertStringContainsString( 'then Kubernetes arrives', $snippet );
		$this->assertLessThanOrEqual( 84, mb_strlen( $snippet ) );
		// Cut at word boundaries: every word in the passage is a whole word of the text.
		foreach ( preg_split( '/\s+/', trim( $snippet, '… ' ) ) as $word ) {
			$this->assertContains( $word, [ 'alpha', 'beta', 'gamma', 'delta', 'then', 'Kubernetes', 'arrives', 'epsilon', 'zeta', 'eta', 'theta' ] );
		}
	}

	public function test_snippet_has_no_ellipsis_at_the_ends_of_the_text_and_is_empty_without_a_match(): void {
		$this->assertSame( 'Kubernetes is here', Text::snippet( "Kubernetes  is\nhere", [ 'kubernet' ], 80 ) );
		$this->assertSame( '', Text::snippet( 'nothing to see', [ 'kubernet' ], 80 ) );
	}
}
