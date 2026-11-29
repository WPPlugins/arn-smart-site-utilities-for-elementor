<?php
/** Store extension data follows the common full-cleanup and edition handover contract. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'shared' => array(
		'order_meta' => array( '_wc_other/arnsmesu/cx-extra1', '_wc_other/arnsmesu/cx-extra2', '_wc_other/arnsmesu/cx-extra3' ),
		'post_meta' => array( '_arnvx_cx_stock_reference', '_arnvx_cx_sale_state', '_arnvx_cx_build_state', '_arnvx_cx_product', '_arnvx_cx_one_off', '_arnvx_cx_status_show', '_arnvx_cx_videos', '_arnvx_cx_label', '_arnvx_cx_badges' ),
		'user_options' => array( 'arnvx_wishlist', 'arnvx_compare' ),
	),
);
