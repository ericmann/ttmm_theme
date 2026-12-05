<?php
/**
 * A stand-in for Jetpack Search's Inline Search class. Loaded only by SearchJetpackTest, after
 * the classic stand-in it extends.
 *
 * @package TTM\Tests\Integration\Query
 */

declare( strict_types=1 );

namespace Automattic\Jetpack\Search;

/**
 * A stand-in for Jetpack's Inline Search (the v1.3 API), which takes Classic Search's place
 * when `$on` is set. Its results are the API's body as it stands: `total`, `results`,
 * `aggregations`, `corrected_query`.
 */
class Inline_Search extends Classic_Search {

	/**
	 * Whether Jetpack has swapped Inline Search in.
	 *
	 * @var bool
	 */
	public static bool $on = false;

	/**
	 * As Jetpack's: option or filter says to use this class.
	 *
	 * @return bool
	 */
	public static function should_replace_classic_search(): bool {
		return self::$on;
	}

	/**
	 * The singleton.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}
}
