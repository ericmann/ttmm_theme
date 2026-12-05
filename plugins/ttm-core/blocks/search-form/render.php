<?php
/**
 * `ttm/search-form` render (01 §4.40): the search field, the query set at display size on a
 * 2px ink rule (search results, 404). On the search results page the label is the page's
 * `<h1>`.
 *
 * @package TTM\Core\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use TTM\Core\Blocks\Helpers;

if ( 'empty' === Helpers::preview_state( $attributes ) ) {
	return '';
}

$ttm_id    = wp_unique_id( 'ttm-search-' );
$ttm_count = (int) ( wp_count_posts( 'post' )->publish ?? 0 );
$ttm_tag   = is_search() ? 'h1' : 'p';

$ttm_placeholder = __( 'Search', 'ttm-core' );
if ( $ttm_count > 0 ) {
	/* translators: %s: number of published posts. */
	$ttm_placeholder = sprintf( _n( 'Search %s post', 'Search %s posts', $ttm_count, 'ttm-core' ), number_format_i18n( $ttm_count ) );
}

$ttm_wrapper = Helpers::wrapper(
	'search-form',
	[],
	[
		'role'   => 'search',
		'method' => 'get',
		'action' => home_url( '/' ),
	]
);
?>
<form <?php echo $ttm_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() output is already escaped. ?>>
	<<?php echo esc_html( $ttm_tag ); ?> class="ttm-search-form__label"><label for="<?php echo esc_attr( $ttm_id ); ?>"><?php esc_html_e( 'Search', 'ttm-core' ); ?></label></<?php echo esc_html( $ttm_tag ); ?>>
	<div class="ttm-search-form__field">
		<input class="ttm-search-form__input" id="<?php echo esc_attr( $ttm_id ); ?>" type="search" name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>" placeholder="<?php echo esc_attr( $ttm_placeholder ); ?>" autocomplete="off" enterkeyhint="search" />
		<button class="btn btn-secondary ttm-search-form__submit" type="submit"><?php esc_html_e( 'Search', 'ttm-core' ); ?></button>
	</div>
</form>
