<?php
/**
 * The site as built with Elementor's own elements (header and footer parts, pages, store).
 *
 * Elementor carries the structure, the texts, the pictures and the styles of each element and class. This file adds what
 * Elementor's elements cannot carry: the stylesheet with the states, pseudo-elements and keyframes (site/el-site.css) and the
 * script with the motion and the small behaviours (site/el-site.js). Both find the elements by the same ids and class names the
 * design has always used, which Elementor prints on its elements.
 */

defined( 'ABSPATH' ) || exit;

/** Loads the stylesheet and the script on every page of the site except the two older whole-page templates. */
function bebrand_el_assets() {
	if ( is_admin() || bebrand_is_landing() ) {
		return;
	}
	wp_dequeue_style( 'bebrand' );
	wp_dequeue_style( 'bebrand-motion' );
	wp_dequeue_script( 'bebrand-motion' );
	$base = get_template_directory_uri() . '/site/';
	$dir  = get_template_directory() . '/site/';
	// The version is the time each file last changed, so a new stylesheet or script is never served from an old copy.
	$css_v = file_exists( $dir . 'el-site.css' ) ? (string) filemtime( $dir . 'el-site.css' ) : BEBRAND_VERSION;
	$js_v  = file_exists( $dir . 'el-site.js' ) ? (string) filemtime( $dir . 'el-site.js' ) : BEBRAND_VERSION;
	wp_enqueue_style( 'bebrand-fonts', BEBRAND_FONTS, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_enqueue_style( 'bebrand-el', $base . 'el-site.css', array(), $css_v );
	if ( function_exists( 'is_woocommerce' ) && ( is_cart() || is_checkout() || is_account_page() || is_woocommerce() ) ) {
		$woo_v = file_exists( $dir . 'el-woo.css' ) ? (string) filemtime( $dir . 'el-woo.css' ) : BEBRAND_VERSION;
		wp_enqueue_style( 'bebrand-el-woo', $base . 'el-woo.css', array( 'bebrand-el' ), $woo_v );
	}
	// "?bbplain=1" shows a signed-in editor the page as it is laid out before the script touches it (for checking the layout).
	if ( isset( $_GET['bbplain'] ) && current_user_can( 'edit_pages' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	wp_enqueue_script( 'bebrand-el', $base . 'el-site.js', array(), $js_v, true );
	wp_localize_script( 'bebrand-el', 'bbSite', array( 'base' => $base, 'home' => home_url( '/' ) ) );
}
add_action( 'wp_enqueue_scripts', 'bebrand_el_assets', 200 );

/**
 * Lets an administrator add the site's own icons (SVG files) to the Media Library, where Elementor's icon element takes them
 * from. WordPress refuses SVG files by default.
 */
function bebrand_el_svg_mime( $mimes ) {
	if ( current_user_can( 'manage_options' ) ) {
		$mimes['svg'] = 'image/svg+xml';
	}
	return $mimes;
}
add_filter( 'upload_mimes', 'bebrand_el_svg_mime' );

function bebrand_el_svg_check( $data, $file, $filename, $mimes ) {
	if ( current_user_can( 'manage_options' ) && 'svg' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
		$data['ext']  = 'svg';
		$data['type'] = 'image/svg+xml';
	}
	return $data;
}
add_filter( 'wp_check_filetype_and_ext', 'bebrand_el_svg_check', 10, 4 );

/**
 * Store products are built with Elementor like the pages: each product's own page content is made in Elementor, and the
 * single-product template shows it between the header and the footer.
 */
function bebrand_el_product_support() {
	if ( post_type_exists( 'product' ) ) {
		add_post_type_support( 'product', 'elementor' );
	}
}
add_action( 'init', 'bebrand_el_product_support', 20 );
add_filter(
	'option_elementor_cpt_support',
	function ( $types ) {
		$types = is_array( $types ) ? $types : array( 'post', 'page' );
		if ( ! in_array( 'product', $types, true ) ) {
			$types[] = 'product';
		}
		return $types;
	}
);

/**
 * The theme works with WooCommerce: its store pages are Elementor templates (store, product page) and Elementor pages (cart,
 * checkout, account). Without this, WooCommerce replaces a product's own content with its standard product layout.
 */
function bebrand_el_woocommerce_support() {
	add_theme_support( 'woocommerce' );
}
add_action( 'after_setup_theme', 'bebrand_el_woocommerce_support' );

/**
 * On a product page, the Post Content element of the product template shows the product's own Elementor content.
 */
function bebrand_el_product_content( $content, $widget ) {
	if ( 'theme-post-content' !== $widget->get_name() || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $content;
	}
	$id       = get_the_ID();
	$document = \Elementor\Plugin::$instance->documents->get( $id );
	if ( ! $document || ! $document->is_built_with_elementor() ) {
		return $content;
	}
	$built = \Elementor\Plugin::$instance->frontend->get_builder_content( $id, true );
	return $built ? $built : $content;
}
add_filter( 'elementor/widget/render_content', 'bebrand_el_product_content', 10, 2 );

/**
 * A page whose search title already names BeBrand (the titles set from the design, such as "About BeBrand | Digital agency
 * for real estate websites") is sent as it is, without WordPress adding the site name or tagline a second time.
 */
function bebrand_el_title_parts( $parts ) {
	if ( ! empty( $parts['title'] ) && false !== stripos( $parts['title'], 'BeBrand' ) ) {
		unset( $parts['site'], $parts['tagline'] );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'bebrand_el_title_parts', 99 );

/**
 * Everything in the store is a download, so the checkout asks only for a name and an email (where the receipt and the download
 * links go), as the design does. A cart with something to ship keeps the full address.
 */
function bebrand_el_checkout_fields( $fields ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->needs_shipping() ) {
		return $fields;
	}
	foreach ( array( 'billing_company', 'billing_country', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_phone' ) as $key ) {
		unset( $fields['billing'][ $key ] );
	}
	return $fields;
}
add_filter( 'woocommerce_checkout_fields', 'bebrand_el_checkout_fields', 20 );

