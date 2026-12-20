<?php
/**
 * Editor blocks for the application form and quick order. The pages we create use these blocks
 * instead of shortcodes: if the plugin is ever switched off, a block simply shows nothing, where a
 * shortcode would print its raw [tag] for visitors.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'magna_wh_register_blocks' );
add_action( 'magna_wh_upgraded', 'magna_wh_pages_to_blocks' );

/**
 * Register both blocks.
 */
function magna_wh_register_blocks() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}
	wp_register_script( 'magna-wholesale-blocks', MAGNA_WH_URL . 'assets/js/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ), MAGNA_WH_VERSION, true );
	wp_localize_script(
		'magna-wholesale-blocks',
		'magna_wh_blocks',
		array(
			'application' => array(
				'title' => __( 'Dealer application form', 'magna-wholesale' ),
				'desc'  => __( 'Businesses apply for a dealer account here. You review them in Wholesale > Applications.', 'magna-wholesale' ),
			),
			'quick'       => array(
				'title' => __( 'Dealer quick order', 'magna-wholesale' ),
				'desc'  => __( 'Dealers paste a parts list and add it all to the cart at their prices.', 'magna-wholesale' ),
			),
		)
	);
	$common = array(
		'api_version'   => 3,
		'editor_script' => 'magna-wholesale-blocks',
		'category'      => 'woocommerce',
		'supports'      => array(
			'align'    => array( 'wide', 'full' ),
			'html'     => false,
			'multiple' => false,
		),
		'attributes'    => array(
			'align' => array(
				'type'    => 'string',
				'default' => 'wide',
			),
		),
	);
	register_block_type(
		'magna-wholesale/application',
		array_merge(
			$common,
			array(
				'title'           => __( 'Dealer application form', 'magna-wholesale' ),
				'render_callback' => function () {
					return magna_wh_block_wrap( 'magna_wh_application_shortcode' );
				},
			)
		)
	);
	register_block_type(
		'magna-wholesale/quick-order',
		array_merge(
			$common,
			array(
				'title'           => __( 'Dealer quick order', 'magna-wholesale' ),
				'render_callback' => function () {
					return magna_wh_block_wrap( 'magna_wh_quick_order_shortcode' );
				},
			)
		)
	);
}

/**
 * Block wrapper around one of our renderers.
 *
 * @param callable $render Renderer.
 * @return string
 */
function magna_wh_block_wrap( $render ) {
	if ( ! is_callable( $render ) ) {
		return '';
	}
	$attrs = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : 'class="alignwide"';
	return '<div ' . $attrs . '>' . call_user_func( $render ) . '</div>';
}

/**
 * Block markup for a page.
 *
 * @param string $which application|quick.
 * @return string
 */
function magna_wh_page_block( $which ) {
	return 'quick' === $which ? '<!-- wp:magna-wholesale/quick-order {"align":"wide"} /-->' : '<!-- wp:magna-wholesale/application {"align":"wide"} /-->';
}

/**
 * Switch our own pages from the 1.0.0 shortcode to the block, but only when the page holds nothing
 * else (pages the store edited by hand are left alone).
 */
function magna_wh_pages_to_blocks() {
	// Upgrades run on plugins_loaded, before WordPress is ready to save posts.
	if ( ! did_action( 'init' ) ) {
		add_action( 'init', 'magna_wh_pages_to_blocks', 20 );
		return;
	}
	$map = array(
		'application_page' => array( 'magna_wholesale_application', 'application' ),
		'quick_order_page' => array( 'magna_wholesale_quick_order', 'quick' ),
	);
	foreach ( $map as $opt => $m ) {
		$id   = (int) magna_wh_opt( $opt, 0 );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			continue;
		}
		$bare = trim( preg_replace( '#<!--\s*/?wp:shortcode\s*-->#', '', (string) $post->post_content ) );
		if ( '[' . $m[0] . ']' === $bare ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => magna_wh_page_block( $m[1] ),
				)
			);
		}
	}
}
