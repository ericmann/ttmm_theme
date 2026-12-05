<?php
/**
 * A stand-in for Jetpack Search's classic search class, with the three methods
 * TTM\Core\Query\SearchJetpack calls. Loaded only by SearchJetpackTest.
 *
 * @package TTM\Tests\Integration\Query
 */

declare( strict_types=1 );

namespace Automattic\Jetpack\Search;

/**
 * Records facet requests and answers with what a test queued.
 */
class Classic_Search {

	/**
	 * What get_search_result() returns: the main search's `results`, or false.
	 *
	 * @var array<string, mixed>|false
	 */
	public static $result = false;

	/**
	 * Queued answers for search(), first in first out.
	 *
	 * @var array<int, mixed>
	 */
	public static array $responses = [];

	/**
	 * Every request passed to search().
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $requests = [];

	/**
	 * The singleton.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * The main search's results.
	 *
	 * @return array<string, mixed>|false
	 */
	public function get_search_result() {
		return self::$result;
	}

	/**
	 * Run a request.
	 *
	 * @param array<string, mixed> $es_args The request.
	 * @return mixed
	 */
	public function search( array $es_args ) {
		self::$requests[] = $es_args;

		return array_shift( self::$responses );
	}
}
