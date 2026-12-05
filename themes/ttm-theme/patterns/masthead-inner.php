<?php
/**
 * Title: Masthead — Inner
 * Slug: ttm/masthead-inner
 * Categories: ttm-front
 * Inserter: no
 *
 * @package TTM\Theme
 */

declare( strict_types=1 );

// Fallback labels only: used when a section's category term doesn't exist yet (e.g. before
// starter content runs). Once the term exists, its own (possibly owner-renamed) name is used
// instead -- the theme reads the category, never re-derives a name of its own (rule 1).
$ttm_sections = [
	'technology' => __( 'Technology', 'ttm-theme' ),
	'business'   => __( 'Business', 'ttm-theme' ),
	'faith'      => __( 'Faith', 'ttm-theme' ),
	'journal'    => __( 'Journal', 'ttm-theme' ),
	'writing'    => __( 'Writing', 'ttm-theme' ),
	'security'   => __( 'Security', 'ttm-theme' ),
	'opinion'    => __( 'Opinion', 'ttm-theme' ),
];

$ttm_nav_links = '';
foreach ( $ttm_sections as $ttm_slug => $ttm_fallback_name ) {
	$ttm_term = get_category_by_slug( $ttm_slug );
	$ttm_name = $ttm_term ? $ttm_term->name : $ttm_fallback_name;
	$ttm_url  = $ttm_term ? get_category_link( $ttm_term ) : home_url( '/category/' . $ttm_slug . '/' );
	// Q10: Writing's canonical URL is its page (starter content always creates it).
	$ttm_url        = 'writing' === $ttm_slug ? home_url( '/writing/' ) : $ttm_url;
	$ttm_nav_links .= sprintf(
		'<!-- wp:navigation-link {"label":"%s","url":"%s","kind":"custom"} /-->',
		esc_attr( $ttm_name ),
		esc_url( $ttm_url )
	);
}
// RSS follows the page: a category archive offers its own feed, everything else the site's.
// Patterns render with the main query in place, so this is per page, never per visitor.
$ttm_queried  = get_queried_object();
$ttm_feed_url = is_category() && $ttm_queried instanceof WP_Term ? get_category_feed_link( $ttm_queried->term_id ) : get_feed_link();

$ttm_nav_links .= sprintf(
	'<!-- wp:navigation-link {"label":"%s","url":"%s","kind":"custom","className":"ttm-nav__hub"} /-->',
	esc_attr__( 'Series', 'ttm-theme' ),
	esc_url( home_url( '/series/' ) )
);
?>
<!-- wp:group {"className":"ttm-masthead-inner","layout":{"type":"default"}} -->
<div class="wp-block-group ttm-masthead-inner">

	<!-- wp:group {"className":"ttm-masthead-inner__title","layout":{"type":"default"}} -->
	<div class="wp-block-group ttm-masthead-inner__title">
		<!-- wp:site-title {"level":0} /-->
		<!-- wp:paragraph {"className":"ttm-masthead-inner__by","metadata":{"bindings":{"content":{"source":"ttm/author-name","args":{"format":"by","unlessInTitle":true}}}}} -->
		<p class="ttm-masthead-inner__by"></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:navigation {"className":"ttm-nav ttm-masthead-inner__nav","overlayMenu":"mobile","hasIcon":false,"ariaLabel":"<?php echo esc_attr__( 'Sections', 'ttm-theme' ); ?>"} -->
	<?php echo $ttm_nav_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr()/esc_url()-escaped pieces above. ?>
	<!-- /wp:navigation -->

	<!-- wp:paragraph {"className":"ttm-masthead-inner__aside"} -->
	<p class="ttm-masthead-inner__aside">
		<a class="ttm-masthead__search" href="<?php echo esc_url( home_url( '/?s=' ) ); ?>"><?php esc_html_e( 'Search', 'ttm-theme' ); ?></a>
		<a href="<?php echo esc_url( home_url( '/newsletter/' ) ); ?>"><?php esc_html_e( 'Newsletter', 'ttm-theme' ); ?></a>
		<a href="<?php echo esc_url( $ttm_feed_url ); ?>"><?php esc_html_e( 'RSS', 'ttm-theme' ); ?></a>
		<a href="<?php echo esc_url( home_url( '/about/' ) ); ?>"><?php esc_html_e( 'About', 'ttm-theme' ); ?></a>
	</p>
	<!-- /wp:paragraph -->

</div>
<!-- /wp:group -->
