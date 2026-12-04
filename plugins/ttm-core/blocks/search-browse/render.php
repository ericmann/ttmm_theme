<?php
/**
 * `ttm/search-browse` render (01 §4.43, F31): what a search page shows in place of results.
 * With a query: "Nothing matched “{q}”." and a hint (a link back to the unfiltered search when
 * a filter is set). Always: the sections, each with its article count. '' when the search
 * found something.
 *
 * @package TTM\Core\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use TTM\Core\Bindings\Values;
use TTM\Core\Blocks\Helpers;
use TTM\Core\Config;
use TTM\Core\Query\Search;

if ( 'empty' === Helpers::preview_state( $attributes ) || ! is_search() || Search::found() > 0 ) {
	return '';
}

$ttm_query    = Search::query();
$ttm_params   = Search::params();
$ttm_filtered = '' !== $ttm_params['section'] || $ttm_params['year'] > 0;
$ttm_sections = [];

$ttm_unfiltered = Search::url(
	[
		'section' => '',
		'year'    => 0,
	]
);

foreach ( (array) Config::get( 'sections.order', [] ) as $ttm_slug ) {
	$ttm_term = get_category_by_slug( (string) $ttm_slug );
	if ( $ttm_term instanceof WP_Term && $ttm_term->count > 0 ) {
		$ttm_sections[] = $ttm_term;
	}
}

if ( '' === $ttm_query && empty( $ttm_sections ) ) {
	return '';
}
?>
<div <?php echo Helpers::wrapper( 'search-browse' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() output is already escaped. ?>>
	<?php if ( '' !== $ttm_query ) : ?>
		<div class="ttm-search-browse__none">
			<p class="ttm-search-browse__title"><?php echo esc_html( Values::search_summary( $ttm_query, 0 ) ); ?></p>
			<?php if ( $ttm_filtered ) : ?>
				<p class="ttm-search-browse__hint"><?php esc_html_e( 'Nothing in this filter.', 'ttm-core' ); ?> <a href="<?php echo esc_url( $ttm_unfiltered ); ?>" rel="nofollow"><?php esc_html_e( 'Search every section and year', 'ttm-core' ); ?></a></p>
			<?php else : ?>
				<p class="ttm-search-browse__hint"><?php esc_html_e( 'Check the spelling or try fewer words. Every post is also filed under a section.', 'ttm-core' ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( ! empty( $ttm_sections ) ) : ?>
		<div class="ttm-cell-heading">
			<h2 class="ttm-cell-heading__label"><?php esc_html_e( 'Browse by section', 'ttm-core' ); ?></h2>
		</div>
		<ul class="ttm-search-browse__list">
			<?php foreach ( $ttm_sections as $ttm_section ) : ?>
				<li>
					<a class="ttm-search-browse__item" href="<?php echo esc_url( (string) get_category_link( $ttm_section ) ); ?>">
						<span class="ttm-search-browse__name"><?php echo esc_html( $ttm_section->name ); ?></span>
						<span class="ttm-search-browse__count">
							<?php
							/* translators: %d: article count. */
							echo esc_html( sprintf( _n( '%d article →', '%d articles →', (int) $ttm_section->count, 'ttm-core' ), (int) $ttm_section->count ) );
							?>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
