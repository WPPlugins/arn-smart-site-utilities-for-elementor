<?php
/**
 * Menu & Orders: the print view of a menu (?arnsmesu_dn_print=1), a plain document without
 * images, with the allergen lines and the allergen notice.
 *
 * A theme replaces it with arn-smart-site-utilities-for-elementor/dining/print.php.
 * $arnsmesu_dining:
 *   title   title of the page that shows the menu;
 *   back    its address;
 *   menus   menus with sections and dishes (ARNSMESU_Dining_Front::menus());
 *   notice  allergen notice ('' for none).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, follow">
	<title><?php echo esc_html( $arnsmesu_dining['title'] . ' – ' . get_bloginfo( 'name' ) ); ?></title>
	<?php wp_print_styles( ARNSMESU_Dining_Front::PRINT_HANDLE ); ?>
</head>
<body class="arnsmesu-dn-print">
	<p class="arnsmesu-dn-print-back"><a href="<?php echo esc_url( $arnsmesu_dining['back'] ); ?>"><?php esc_html_e( 'Back to the menu', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
	<header class="arnsmesu-dn-print-head">
		<p class="arnsmesu-dn-print-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
		<h1><?php echo esc_html( $arnsmesu_dining['title'] ); ?></h1>
	</header>
	<?php if ( array() === $arnsmesu_dining['menus'] ) : ?>
		<p><?php esc_html_e( 'There is nothing on the menu yet.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $arnsmesu_dining['menus'] as $arnsmesu_dn_menu ) : ?>
		<section class="arnsmesu-dn-print-menu">
			<?php
			foreach ( array_merge( array( $arnsmesu_dn_menu ), $arnsmesu_dn_menu['sections'] ) as $arnsmesu_dn_index => $arnsmesu_dn_part ) :
				$arnsmesu_dn_tag = 0 === $arnsmesu_dn_index ? 'h2' : 'h3';
				?>
				<<?php echo esc_html( $arnsmesu_dn_tag ); ?>><?php echo esc_html( $arnsmesu_dn_part['title'] ); ?></<?php echo esc_html( $arnsmesu_dn_tag ); ?>>
				<?php if ( '' !== $arnsmesu_dn_part['note'] ) : ?>
					<p class="arnsmesu-dn-print-note"><?php echo esc_html( $arnsmesu_dn_part['note'] ); ?></p>
				<?php endif; ?>
				<?php if ( array() !== $arnsmesu_dn_part['items'] ) : ?>
					<ul class="arnsmesu-dn-print-items">
						<?php foreach ( $arnsmesu_dn_part['items'] as $arnsmesu_dn_item ) : ?>
							<li class="arnsmesu-dn-print-item">
								<p class="arnsmesu-dn-print-line">
									<strong><?php echo esc_html( $arnsmesu_dn_item['name'] ); ?></strong>
									<span class="arnsmesu-dn-print-price"><?php echo esc_html( $arnsmesu_dn_item['price_text'] ); ?></span>
								</p>
								<?php if ( '' !== trim( (string) $arnsmesu_dn_item['description'] ) ) : ?>
									<p class="arnsmesu-dn-print-description"><?php echo esc_html( wp_strip_all_tags( $arnsmesu_dn_item['description'] ) ); ?></p>
								<?php endif; ?>
								<?php
								$arnsmesu_dn_lines = array();
								if ( array() !== $arnsmesu_dn_item['diets'] ) {
									$arnsmesu_dn_lines[] = implode( ', ', wp_list_pluck( $arnsmesu_dn_item['diets'], 'name' ) );
								}
								if ( array() !== $arnsmesu_dn_item['allergens'] ) {
									/* translators: %s: allergens, comma separated. */
									$arnsmesu_dn_lines[] = sprintf( __( 'Contains: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_dn_item['allergens'] ) );
								}
								if ( array() !== $arnsmesu_dn_item['may_contain'] ) {
									/* translators: %s: allergens, comma separated. */
									$arnsmesu_dn_lines[] = sprintf( __( 'May contain: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_dn_item['may_contain'] ) );
								}
								if ( array() !== $arnsmesu_dn_item['option_allergens'] ) {
									/* translators: %s: allergens, comma separated. */
									$arnsmesu_dn_lines[] = sprintf( __( 'Some options contain: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_dn_item['option_allergens'] ) );
								}
								if ( $arnsmesu_dn_item['sold_out'] ) {
									$arnsmesu_dn_lines[] = __( 'Sold out', 'arn-smart-site-utilities-for-elementor' );
								}
								foreach ( $arnsmesu_dn_lines as $arnsmesu_dn_line ) :
									?>
									<p class="arnsmesu-dn-print-meta"><?php echo esc_html( $arnsmesu_dn_line ); ?></p>
								<?php endforeach; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endforeach; ?>
		</section>
	<?php endforeach; ?>
	<?php if ( '' !== trim( $arnsmesu_dining['notice'] ) ) : ?>
		<p class="arnsmesu-dn-print-notice"><?php echo esc_html( $arnsmesu_dining['notice'] ); ?></p>
	<?php endif; ?>
</body>
</html>
