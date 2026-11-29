<?php
/**
 * Menu & Orders: Products → Menu orders, drawn by ARNSMESU_Dining_Order_List::render().
 * dining-orders.js fills the list from GET dining/orders (the cards of views/order-card.php)
 * and reads its addresses and texts from the data attributes of the wrapper.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div
	class="wrap arnsmesu-dn-orders"
	data-arnsmesu-dn-orders
	data-rest="<?php echo esc_url( rest_url( ARNSMESU_Dining::rest_namespace() . '/dining/orders' ) ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
	data-nonce-url="<?php echo esc_url( admin_url( 'admin-ajax.php?action=rest-nonce' ) ); ?>"
	data-receipt-css="<?php echo esc_url( add_query_arg( 'ver', ARNSMESU_VERSION, ARNSMESU_Dining::asset_url( 'css/dining-receipt.css' ) ) ); ?>"
	data-interval="<?php echo esc_attr( (string) ARNSMESU_Dining_Order_List::INTERVAL ); ?>"
	data-text-sound-on="<?php esc_attr_e( 'Turn on sound', 'arn-smart-site-utilities-for-elementor' ); ?>"
	data-text-sound-off="<?php esc_attr_e( 'Turn off sound', 'arn-smart-site-utilities-for-elementor' ); ?>"
	data-text-empty="<?php esc_attr_e( 'No open orders with dishes of the menu from the last 24 hours.', 'arn-smart-site-utilities-for-elementor' ); ?>"
	data-text-new="<?php /* translators: %s: order number. */ esc_attr_e( 'New order #%s.', 'arn-smart-site-utilities-for-elementor' ); ?>"
	data-text-failed="<?php esc_attr_e( 'That did not work. Please reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ); ?>"
	data-text-offline="<?php esc_attr_e( 'The list could not be refreshed. It tries again in a few seconds.', 'arn-smart-site-utilities-for-elementor' ); ?>"
	data-text-session="<?php esc_attr_e( 'Your session has ended. Please log in again and reload this page.', 'arn-smart-site-utilities-for-elementor' ); ?>"
>
	<h1><?php esc_html_e( 'Menu orders', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
	<p class="description">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %d: seconds between two refreshes. */
				__( 'Processing and on-hold orders with dishes of the menu from the last 24 hours, oldest first. The list refreshes every %d seconds; with the sound on, a new order plays a short tone.', 'arn-smart-site-utilities-for-elementor' ),
				ARNSMESU_Dining_Order_List::INTERVAL
			)
		);
		?>
	</p>
	<p class="arnsmesu-dn-orders-tools">
		<button type="button" class="button" data-arnsmesu-dn-sound><?php esc_html_e( 'Turn on sound', 'arn-smart-site-utilities-for-elementor' ); ?></button>
	</p>
	<p class="arnsmesu-dn-orders-error" role="status" data-arnsmesu-dn-error hidden></p>
	<p class="arnsmesu-dn-orders-notice" role="status" aria-live="polite" data-arnsmesu-dn-status></p>
	<p class="arnsmesu-dn-orders-empty" data-arnsmesu-dn-empty><?php esc_html_e( 'Loading the orders…', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<noscript>
		<p><?php esc_html_e( 'This screen needs JavaScript.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	</noscript>
	<div class="arnsmesu-dn-tickets" data-arnsmesu-dn-tickets></div>
</div>
