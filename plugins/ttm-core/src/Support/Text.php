<?php
/**
 * Pure text helpers: word counting, sentence-aware excerpts, curly quotes, reading time.
 *
 * @package TTM\Core\Support
 */

declare( strict_types=1 );

namespace TTM\Core\Support;

/**
 * Pure text helpers.
 */
class Text {

	/**
	 * Count words in post content, ignoring code/preformatted blocks, shortcodes and markup.
	 *
	 * @param string $content Raw post content.
	 * @return int
	 */
	public static function word_count( string $content ): int {
		$content = (string) preg_replace( '#<!--\s*wp:code[^>]*-->.*?<!--\s*/wp:code\s*-->#s', ' ', $content );
		$content = (string) preg_replace( '#<!--\s*wp:preformatted[^>]*-->.*?<!--\s*/wp:preformatted\s*-->#s', ' ', $content );
		$content = (string) preg_replace( '#<pre[^>]*>.*?</pre>#s', ' ', $content );
		$content = (string) preg_replace( '#\[/?[a-zA-Z0-9_-]+[^\]]*\]#', ' ', $content );
		$content = (string) preg_replace( '#<!--.*?-->#s', ' ', $content );
		$content = wp_strip_all_tags( $content );
		$content = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );

		preg_match_all( '/\S+/u', $content, $matches );

		return count( $matches[0] );
	}

	/**
	 * Sentence-aware excerpt of roughly $words words, never exceeding $max_words.
	 *
	 * @param string $text      Raw content (may include tags).
	 * @param int    $words     Target word count.
	 * @param int    $max_words Hard cap: the caller's `journal.excerpt_max_words` (rule 24 -- no
	 *                          literal here, every caller passes the config value).
	 * @return string
	 */
	public static function sentence_excerpt( string $text, int $words, int $max_words ): string {
		$plain = trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );

		preg_match_all( '/\S+/u', $plain, $matches, PREG_OFFSET_CAPTURE );
		$tokens = $matches[0];

		if ( count( $tokens ) <= $words ) {
			return $plain;
		}

		$terminator = '/[.!?…]([\'"”’)\]]*)$/u';

		// 1. Exact cut ends a sentence already.
		$slice = self::join_tokens( $tokens, 0, $words );
		if ( preg_match( $terminator, $slice ) ) {
			return $slice;
		}

		// 2. Extend up to $max_words to find the next terminator.
		$max_extend = min( count( $tokens ), $max_words );
		for ( $i = $words; $i < $max_extend; $i++ ) {
			$candidate = self::join_tokens( $tokens, 0, $i + 1 );
			if ( preg_match( $terminator, $candidate ) ) {
				return $candidate;
			}
		}

		// 3. Cut back to an earlier terminator, as long as at least half the target words remain.
		$min_words = intdiv( $words, 2 );
		for ( $i = $words - 1; $i >= $min_words; $i-- ) {
			$candidate = self::join_tokens( $tokens, 0, $i );
			if ( preg_match( $terminator, $candidate ) ) {
				return $candidate;
			}
		}

		// 4. No boundary found: hard cut at $max_words with an ellipsis.
		return self::join_tokens( $tokens, 0, $max_words ) . '…';
	}

	/**
	 * Truncate to at most `$max_words` words, cutting at the longest sentence boundary (`.`,
	 * `!`, `?`) within that cap when one exists; otherwise a hard word cut with a trailing "…"
	 * (SPEC §6.7 `migrate:excerpts --from=yoast`).
	 *
	 * @param string $text      Raw content (may include tags).
	 * @param int    $max_words Hard word cap.
	 * @return string
	 */
	public static function truncate_sentences( string $text, int $max_words ): string {
		$plain = trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );

		preg_match_all( '/\S+/u', $plain, $matches, PREG_OFFSET_CAPTURE );
		$tokens = $matches[0];

		if ( count( $tokens ) <= $max_words ) {
			return $plain;
		}

		$terminator = '/[.!?]$/u';

		for ( $i = $max_words; $i >= 1; $i-- ) {
			$candidate = self::join_tokens( $tokens, 0, $i );
			if ( preg_match( $terminator, $candidate ) ) {
				return $candidate;
			}
		}

		return self::join_tokens( $tokens, 0, $max_words ) . '…';
	}

	/**
	 * Join a token slice (from preg_match_all with PREG_OFFSET_CAPTURE) back into text.
	 *
	 * @param array<int, array{0:string,1:int}> $tokens Captured tokens.
	 * @param int                               $start  Start index.
	 * @param int                               $end    End index (exclusive).
	 * @return string
	 */
	private static function join_tokens( array $tokens, int $start, int $end ): string {
		$slice = array_slice( $tokens, $start, $end - $start );

		return implode( ' ', array_map( static fn ( array $token ): string => $token[0], $slice ) );
	}

	/**
	 * Drop a quotation's own outer double quotes, so a caller that wraps it in “…” doesn't
	 * double them: a leading quote always, and a trailing one only when it closes that leading
	 * quote (an odd number of quotes left), so `"A," he said, "B."` keeps its inner pair.
	 *
	 * @param string $s Quotation text.
	 * @return string
	 */
	public static function strip_outer_quotes( string $s ): string {
		$s = trim( $s );
		if ( ! preg_match( '/^["“”]/u', $s ) ) {
			return $s;
		}

		$s = (string) preg_replace( '/^["“”]\s*/u', '', $s );
		if ( 1 === preg_match_all( '/["“”]/u', $s ) % 2 ) {
			$s = (string) preg_replace( '/\s*["“”]$/u', '', $s );
		}

		return $s;
	}

	/**
	 * Convert straight quotes to curly quotes, leaving markup untouched.
	 *
	 * @param string $s Input string.
	 * @return string
	 */
	public static function curly_quotes( string $s ): string {
		$tags = [];

		// Protect tags with a placeholder that cannot match the "opening quote" context below,
		// so quote direction is decided by real surrounding text, not tag boundaries.
		$protected = (string) preg_replace_callback(
			'/<[^>]*>/',
			static function ( array $m ) use ( &$tags ): string {
				$tags[] = $m[0];
				return "\x01" . ( count( $tags ) - 1 ) . "\x01";
			},
			$s
		);

		$protected = preg_replace( '/(^|[\s(\[])"/u', '$1“', $protected );
		$protected = preg_replace( '/"/u', '”', $protected );
		$protected = preg_replace( "/(\\w)'/u", '$1’', $protected );
		$protected = preg_replace( "/'/u", '‘', $protected );

		return (string) preg_replace_callback(
			"/\x01(\d+)\x01/",
			static fn ( array $m ): string => $tags[ (int) $m[1] ],
			$protected
		);
	}

	/**
	 * Reading time in whole minutes, minimum 1.
	 *
	 * @param int $words           Word count.
	 * @param int $words_per_minute Reading speed.
	 * @return int
	 */
	public static function reading_minutes( int $words, int $words_per_minute ): int {
		return max( 1, (int) ceil( $words / $words_per_minute ) );
	}

	/**
	 * Words too common to be worth marking in a search result.
	 */
	private const STOP_WORDS = [ 'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'for', 'in', 'is', 'it', 'of', 'on', 'or', 'the', 'to', 'with' ];

	/**
	 * The words of a search query worth marking: lowercased, punctuation and quotes dropped,
	 * one-letter words and stop words removed (kept when nothing else is left), and a plural or
	 * verb ending cut from longer words so "deployments" also marks "deployment" and "deployed".
	 *
	 * @param string $query    The search query as typed.
	 * @param int    $min_stem Shortest word an ending is cut from.
	 * @return string[]
	 */
	public static function search_terms( string $query, int $min_stem ): array {
		preg_match_all( '/[\p{L}\p{N}]+/u', mb_strtolower( $query, 'UTF-8' ), $matches );

		$words = array_values( array_unique( array_filter( $matches[0], static fn ( string $w ): bool => mb_strlen( $w, 'UTF-8' ) > 1 ) ) );
		$kept  = array_values( array_diff( $words, self::STOP_WORDS ) );
		$terms = [];

		foreach ( empty( $kept ) ? $words : $kept as $word ) {
			if ( mb_strlen( $word, 'UTF-8' ) >= $min_stem ) {
				$word = (string) preg_replace( '/(ing|ed|es|s)$/u', '', $word );
			}
			$terms[] = $word;
		}

		return array_values( array_unique( $terms ) );
	}

	/**
	 * The pattern that finds a whole word beginning with any of the terms; '' without terms.
	 *
	 * @param string[] $terms From search_terms().
	 * @return string
	 */
	private static function terms_pattern( array $terms ): string {
		$quoted = array_map( static fn ( string $t ): string => preg_quote( $t, '/' ), array_filter( $terms, static fn ( string $t ): bool => '' !== $t ) );

		return empty( $quoted ) ? '' : '/(?<![\p{L}\p{N}])(?:' . implode( '|', $quoted ) . ')[\p{L}\p{N}]*/iu';
	}

	/**
	 * Whether plain text holds a word beginning with any of the terms.
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $terms From search_terms().
	 * @return bool
	 */
	public static function has_term( string $text, array $terms ): bool {
		$pattern = self::terms_pattern( $terms );

		return '' !== $pattern && 1 === preg_match( $pattern, $text );
	}

	/**
	 * Plain text as HTML with each word that begins with a term wrapped in `<mark>`. Everything
	 * else is escaped, so the result is safe to print as it stands.
	 *
	 * @param string   $text  Plain text (not HTML).
	 * @param string[] $terms From search_terms().
	 * @return string
	 */
	public static function mark( string $text, array $terms ): string {
		$escape  = static fn ( string $s ): string => htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$pattern = self::terms_pattern( $terms );

		if ( '' === $pattern ) {
			return $escape( $text );
		}

		$pieces = preg_split( $pattern, $text, -1, PREG_SPLIT_OFFSET_CAPTURE );
		if ( false === $pieces || ! preg_match_all( $pattern, $text, $hits ) ) {
			return $escape( $text );
		}

		$html = '';
		foreach ( $pieces as $index => $piece ) {
			$html .= $escape( $piece[0] );
			if ( isset( $hits[0][ $index ] ) ) {
				$html .= '<mark>' . $escape( $hits[0][ $index ] ) . '</mark>';
			}
		}

		return $html;
	}

	/**
	 * The passage of plain text around the first word that begins with a term: about $chars
	 * characters, cut at word boundaries, with an ellipsis on each cut side. '' when no term
	 * occurs.
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $terms From search_terms().
	 * @param int      $chars Target length in characters.
	 * @return string
	 */
	public static function snippet( string $text, array $terms, int $chars ): string {
		$pattern = self::terms_pattern( $terms );
		$text    = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		if ( '' === $pattern || ! preg_match( $pattern, $text, $hit, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}

		$length = mb_strlen( $text, 'UTF-8' );
		$at     = mb_strlen( substr( $text, 0, (int) $hit[0][1] ), 'UTF-8' );
		$start  = max( 0, $at - intdiv( $chars, 3 ) );
		$end    = min( $length, $start + $chars );

		if ( $start > 0 ) {
			$space = mb_strpos( $text, ' ', $start, 'UTF-8' );
			$start = false !== $space && $space < $at ? $space + 1 : $start;
		}
		if ( $end < $length ) {
			$space = mb_strrpos( mb_substr( $text, 0, $end, 'UTF-8' ), ' ', 0, 'UTF-8' );
			$end   = false !== $space && $space > $at ? $space : $end;
		}

		$passage = trim( mb_substr( $text, $start, $end - $start, 'UTF-8' ) );

		return ( $start > 0 ? '… ' : '' ) . $passage . ( $end < $length ? ' …' : '' );
	}
}
