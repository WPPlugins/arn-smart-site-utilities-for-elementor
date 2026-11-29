<?php
/**
 * Menu & Orders: one order of Products → Menu orders, drawn by
 * ARNSMESU_Dining_Order_List::card(). The same card is the order's 80 mm receipt: the
 * screen's script prints it alone with dining-receipt.css, which shows the site name and
 * leaves out the buttons.
 *
 * Variables: $order (WC_Order), $mode ("Pickup: …", "Delivery: …" or ''), $lines (each:
 * quantity, name, total (price HTML), extras (each: label, text)).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_dn_id      = (string) $order->get_id();
$arnsmesu_dn_title_id = 'arnsmesu-dn-order-' . $arnsmesu_dn_id;
$arnsmesu_dn_number  = (string) $order->get_order_number();
$arnsmesu_dn_created = $order->get_date_created();
$arnsmesu_dn_name    = trim( $order->get_formatted_billing_full_name() );
$arnsmesu_dn_note    = trim( (string) $order->get_customer_note() );
$arnsmesu_dn_payment = trim( (string) $order->get_payment_method_title() );
/* translators: %s: order number. */
$arnsmesu_dn_heading = sprintf( __( 'Order #%s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_dn_number );
/* translators: %s: order number. */
$arnsmesu_dn_print_label = sprintf( __( 'Print receipt of order #%s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_dn_number );
/* translators: %s: order number. */
$arnsmesu_dn_complete_label = sprintf( __( 'Complete order #%s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_dn_number );
?>
<article class="arnsmesu-dn-ticket" data-arnsmesu-dn-order="<?php echo esc_attr( $arnsmesu_dn_id ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_dn_title_id ); ?>">
	<p class="arnsmesu-dn-ticket-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
	<div class="arnsmesu-dn-ticket-head">
		<h2 class="arnsmesu-dn-ticket-title" id="<?php echo esc_attr( $arnsmesu_dn_title_id ); ?>">
			<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php echo esc_html( $arnsmesu_dn_heading ); ?></a>
		</h2>
		<span class="arnsmesu-dn-ticket-status arnsmesu-dn-ticket-status-<?php echo esc_attr( $order->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span>
	</div>
	<?php if ( $arnsmesu_dn_created ) : ?>
		<p class="arnsmesu-dn-ticket-time">
			<time datetime="<?php echo esc_attr( $arnsmesu_dn_created->format( DATE_ATOM ) ); ?>"><?php echo esc_html( wc_format_datetime( $arnsmesu_dn_created, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></time>
		</p>
	<?php endif; ?>
	<?php if ( '' !== $mode ) : ?>
		<p class="arnsmesu-dn-ticket-mode"><?php echo esc_html( $mode ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $arnsmesu_dn_name ) : ?>
		<p class="arnsmesu-dn-ticket-customer"><?php echo esc_html( $arnsmesu_dn_name ); ?></p>
	<?php endif; ?>
	<ul class="arnsmesu-dn-ticket-items">
		<?php foreach ( $lines as $arnsmesu_dn_line ) : ?>
			<li class="arnsmesu-dn-ticket-item">
				<p class="arnsmesu-dn-ticket-line">
					<span class="arnsmesu-dn-ticket-qty"><?php echo esc_html( (string) $arnsmesu_dn_line['quantity'] ); ?>&nbsp;&times;</span>
					<span class="arnsmesu-dn-ticket-name"><?php echo esc_html( $arnsmesu_dn_line['name'] ); ?></span>
					<span class="arnsmesu-dn-ticket-price"><?php echo wp_kses_post( $arnsmesu_dn_line['total'] ); ?></span>
				</p>
				<?php if ( array() !== $arnsmesu_dn_line['extras'] ) : ?>
					<ul class="arnsmesu-dn-ticket-extras">
						<?php foreach ( $arnsmesu_dn_line['extras'] as $arnsmesu_dn_extra ) : ?>
							<li><span class="arnsmesu-dn-ticket-extra-label"><?php echo esc_html( $arnsmesu_dn_extra['label'] ); ?>:</span> <?php echo esc_html( $arnsmesu_dn_extra['text'] ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( '' !== $arnsmesu_dn_note ) : ?>
		<p class="arnsmesu-dn-ticket-note"><strong><?php esc_html_e( 'Order note:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <?php echo esc_html( $arnsmesu_dn_note ); ?></p>
	<?php endif; ?>
	<p class="arnsmesu-dn-ticket-total">
		<span><?php esc_html_e( 'Total', 'arn-smart-site-utilities-for-elementor' ); ?></span>
		<span><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></span>
	</p>
	<?php if ( '' !== $arnsmesu_dn_payment ) : ?>
		<p class="arnsmesu-dn-ticket-payment"><?php echo esc_html( $arnsmesu_dn_payment ); ?></p>
	<?php endif; ?>
	<p class="arnsmesu-dn-ticket-actions">
		<button type="button" class="button" data-arnsmesu-dn-print aria-label="<?php echo esc_attr( $arnsmesu_dn_print_label ); ?>"><?php esc_html_e( 'Print receipt', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		<button type="button" class="button button-primary" data-arnsmesu-dn-complete aria-label="<?php echo esc_attr( $arnsmesu_dn_complete_label ); ?>"><?php esc_html_e( 'Complete', 'arn-smart-site-utilities-for-elementor' ); ?></button>
	</p>
</article>
