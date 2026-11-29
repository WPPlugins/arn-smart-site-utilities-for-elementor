<?php
/**
 * Donations: the donor's receipt page, a document of its own (ARNSMESU_Donations_Receipts).
 *
 * $arnsmesu_don: row (donation or null), html (the receipt, ARNSMESU_Donations_Receipts::html()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_don_row = $arnsmesu_don['row'];
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( $arnsmesu_don_row ? sprintf( /* translators: %s: receipt number. */ __( 'Donation receipt %s', 'arn-smart-site-utilities-for-elementor' ), (string) $arnsmesu_don_row['receipt_no'] ) : __( 'Donation receipt', 'arn-smart-site-utilities-for-elementor' ) ); ?></title>
	<?php wp_print_styles( ARNSMESU_Donations_Form::HANDLE ); ?>
</head>
<body class="arnsmesu-don-page">
	<main class="arnsmesu-don-sheet">
		<?php if ( ! $arnsmesu_don_row ) : ?>
			<h1><?php esc_html_e( 'This link no longer works', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
			<p><?php esc_html_e( 'Receipt links work for one hour after you open them, and every new receipt e-mail has a new link. Open the link of your latest receipt e-mail.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php else : ?>
			<?php echo wp_kses_post( $arnsmesu_don['html'] ); ?>
			<p class="arnsmesu-don-page-actions">
				<?php esc_html_e( 'Use your browser\'s print command to print this receipt or save it as a PDF.', 'arn-smart-site-utilities-for-elementor' ); ?>
			</p>
		<?php endif; ?>
	</main>
</body>
</html>
