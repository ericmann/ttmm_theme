<?php
/**
 * `ttm/search-filter` render (01 §4.41): the row above search results. "Filter", an "All" chip
 * and one chip per section that holds a result (each with its count, accent when active), then
 * the sort: "Relevance" / "Newest". '' when the search found nothing and no filter is set.
 *
 * @package TTM\Core\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use TTM\Core\Blocks\Helpers;
use TTM\Core\Query\Search;
use TTM\Core\Query\SearchFacets;

if ( 'empty' === Helpers::preview_state( $attributes ) || ! is_search() ) {
	return '';
}

$ttm_params = Search::params();
$ttm_facets = Search::facets();

if ( '' === Search::query() || ( 0 === Search::found() && 0 === $ttm_facets['total'] && empty( $ttm_facets['years'] ) ) ) {
	return '';
}

$ttm_chips = [
	[
		'label'  => __( 'All', 'ttm-core' ),
		'count'  => $ttm_facets['total'],
		'url'    => Search::url( [ 'section' => '' ] ),
		'active' => '' === $ttm_params['section'],
	],
];
foreach ( $ttm_facets['sections'] as $ttm_section ) {
	$ttm_chips[] = [
		'label'  => $ttm_section['name'],
		'count'  => $ttm_section['count'],
		'url'    => Search::url( [ 'section' => $ttm_section['slug'] ] ),
		'active' => $ttm_section['slug'] === $ttm_params['section'],
	];
}

$ttm_sorts = [
	[
		'label'  => __( 'Relevance', 'ttm-core' ),
		'url'    => Search::url( [ 'sort' => '' ] ),
		'active' => '' === $ttm_params['sort'],
	],
	[
		'label'  => __( 'Newest', 'ttm-core' ),
		'url'    => Search::url( [ 'sort' => SearchFacets::NEWEST ] ),
		'active' => SearchFacets::NEWEST === $ttm_params['sort'],
	],
];
?>
<div <?php echo Helpers::wrapper( 'search-filter', [ 'ttm-filter-row' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() output is already escaped. ?>>
	<span class="ttm-filter-row__label"><?php esc_html_e( 'Filter', 'ttm-core' ); ?></span>
	<?php foreach ( $ttm_chips as $ttm_chip ) : ?>
		<a class="tag <?php echo $ttm_chip['active'] ? 'tag-accent' : 'tag-neutral'; ?>" href="<?php echo esc_url( $ttm_chip['url'] ); ?>" rel="nofollow"<?php echo $ttm_chip['active'] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $ttm_chip['label'] ); ?> <span class="ttm-search-filter__count"><?php echo esc_html( $ttm_facets['exact'] ? number_format_i18n( $ttm_chip['count'] ) : '' ); ?></span></a>
	<?php endforeach; ?>
	<span class="ttm-filter-row__sort ttm-search-filter__sorts">
		<?php foreach ( $ttm_sorts as $ttm_sort ) : ?>
			<a class="ttm-search-filter__sort<?php echo $ttm_sort['active'] ? ' is-current' : ''; ?>" href="<?php echo esc_url( $ttm_sort['url'] ); ?>" rel="nofollow"<?php echo $ttm_sort['active'] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $ttm_sort['label'] ); ?></a>
		<?php endforeach; ?>
	</span>
</div>
