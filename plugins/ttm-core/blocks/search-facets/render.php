<?php
/**
 * `ttm/search-facets` render (01 §4.42): one list beside the search results. `facet` "year":
 * the years that hold a result, newest first, each a filter (the active year links back to
 * every year). `facet` "series": the series whose parts matched, each linking to its hub.
 * '' when the list is empty.
 *
 * @package TTM\Core\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use TTM\Core\Blocks\Helpers;
use TTM\Core\Query\Search;

if ( 'empty' === Helpers::preview_state( $attributes ) || ! is_search() ) {
	return '';
}

$ttm_is_series = 'series' === ( $attributes['facet'] ?? 'year' );
$ttm_params    = Search::params();
$ttm_facets    = Search::facets();
$ttm_items     = [];

if ( $ttm_is_series ) {
	foreach ( $ttm_facets['series'] as $ttm_series ) {
		$ttm_items[] = [
			'label'  => $ttm_series['name'],
			'count'  => $ttm_series['count'],
			'url'    => $ttm_series['url'],
			'active' => false,
		];
	}
} else {
	foreach ( $ttm_facets['years'] as $ttm_year ) {
		$ttm_active  = $ttm_year['year'] === $ttm_params['year'];
		$ttm_items[] = [
			'label'  => (string) $ttm_year['year'],
			'count'  => $ttm_year['count'],
			'url'    => Search::url( [ 'year' => $ttm_active ? 0 : $ttm_year['year'] ] ),
			'active' => $ttm_active,
		];
	}
}

if ( empty( $ttm_items ) ) {
	return '';
}
?>
<section <?php echo Helpers::wrapper( 'search-facets', [ $ttm_is_series ? 'is-series' : 'is-year' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() output is already escaped. ?>>
	<div class="ttm-cell-heading is-rail">
		<h2 class="ttm-cell-heading__label"><?php echo esc_html( $ttm_is_series ? __( 'In series', 'ttm-core' ) : __( 'By year', 'ttm-core' ) ); ?></h2>
	</div>
	<ul class="ttm-search-facets__list">
		<?php foreach ( $ttm_items as $ttm_item ) : ?>
			<li>
				<a class="ttm-search-facets__item<?php echo $ttm_item['active'] ? ' is-current' : ''; ?>" href="<?php echo esc_url( $ttm_item['url'] ); ?>"<?php echo $ttm_is_series ? '' : ' rel="nofollow"'; ?><?php echo $ttm_item['active'] ? ' aria-current="true"' : ''; ?>>
					<span class="ttm-search-facets__name"><?php echo esc_html( $ttm_item['label'] ); ?></span>
					<?php if ( $ttm_item['active'] ) : ?>
						<span class="ttm-search-facets__clear"><span aria-hidden="true">×</span><span class="screen-reader-text"><?php esc_html_e( '(remove filter)', 'ttm-core' ); ?></span></span>
					<?php endif; ?>
					<?php if ( $ttm_facets['exact'] ) : ?>
						<span class="ttm-search-facets__count"><?php echo esc_html( number_format_i18n( $ttm_item['count'] ) ); ?></span>
					<?php endif; ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
