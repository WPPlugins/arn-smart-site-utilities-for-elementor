<?php
/**
 * Events: the buyer's ticket page, a document of its own (ARNSMESU_Events_Page).
 *
 * $arnsmesu_tk: row (order or null), notice (array( ok|error, text ) or null), date (row
 * or null), post_id (the event in the order's language), tickets (rows of a paid or free order).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_tk_row   = $arnsmesu_tk['row'];
$arnsmesu_tk_date  = $arnsmesu_tk['date'];
$arnsmesu_tk_title = $arnsmesu_tk_row ? wp_strip_all_tags( get_the_title( (int) $arnsmesu_tk['post_id'] ) ) : '';
$arnsmesu_tk_venue = $arnsmesu_tk_row ? ARNSMESU_Events_Post_Types::venue_line( ARNSMESU_Events_Post_Types::venue( (int) $arnsmesu_tk['post_id'] ) ) : '';
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( '' !== $arnsmesu_tk_title ? sprintf( /* translators: %s: event title. */ __( 'Your tickets: %s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_tk_title ) : __( 'Your tickets', 'arn-smart-site-utilities-for-elementor' ) ); ?></title>
	<?php wp_print_styles( ARNSMESU_Events_Front::HANDLE ); ?>
</head>
<body class="arnsmesu-tk-page">
	<main class="arnsmesu-tk-sheet">
		<p class="arnsmesu-tk-site"><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></p>
		<?php if ( ! $arnsmesu_tk_row ) : ?>
			<h1><?php esc_html_e( 'This link no longer works', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
			<p><?php esc_html_e( 'Ticket links work for one hour after you open them, and every new ticket e-mail has a new link. Open the link of your latest ticket e-mail.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php else : ?>
			<h1><?php echo esc_html( $arnsmesu_tk_title ); ?></h1>
			<?php if ( $arnsmesu_tk_date ) : ?>
				<p class="arnsmesu-tk-when">
					<span class="arnsmesu-tk-date"><?php echo esc_html( ARNSMESU_Events_Occurrences::label( $arnsmesu_tk_date ) ); ?></span>
					<?php if ( '' !== $arnsmesu_tk_venue ) : ?>
						<span class="arnsmesu-tk-venue"><?php echo esc_html( $arnsmesu_tk_venue ); ?></span>
					<?php endif; ?>
				</p>
				<?php if ( 'cancelled' === $arnsmesu_tk_date['status'] ) : ?>
					<p class="arnsmesu-tk-note is-cancelled"><?php esc_html_e( 'This date is cancelled.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php elseif ( 'postponed' === $arnsmesu_tk_date['status'] ) : ?>
					<p class="arnsmesu-tk-note"><?php esc_html_e( 'This event is postponed. Your tickets stay valid for the new date.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $arnsmesu_tk['notice'] ) : ?>
				<p class="arnsmesu-tk-note<?php echo 'error' === $arnsmesu_tk['notice'][0] ? ' is-error' : ''; ?>" role="<?php echo 'error' === $arnsmesu_tk['notice'][0] ? 'alert' : 'status'; ?>"><?php echo esc_html( $arnsmesu_tk['notice'][1] ); ?></p>
			<?php endif; ?>

			<?php if ( 'pending' === $arnsmesu_tk_row['status'] ) : ?>
				<p class="arnsmesu-tk-note"><?php esc_html_e( 'Your payment has not arrived yet. The tickets appear here once it is paid.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php elseif ( in_array( $arnsmesu_tk_row['status'], array( 'expired', 'cancelled' ), true ) ) : ?>
				<p class="arnsmesu-tk-note"><?php esc_html_e( 'This order was cancelled. It has no valid tickets.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php elseif ( 'refunded' === $arnsmesu_tk_row['status'] ) : ?>
				<p class="arnsmesu-tk-note"><?php esc_html_e( 'This order was refunded. It has no valid tickets.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php elseif ( 'oversold' === $arnsmesu_tk_row['status'] ) : ?>
				<p class="arnsmesu-tk-note"><?php esc_html_e( 'The last places were taken while your payment was on its way, so no tickets could be issued. You will be refunded.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>

			<?php foreach ( $arnsmesu_tk['tickets'] as $arnsmesu_tk_number => $arnsmesu_tk_ticket ) : ?>
				<?php
				$arnsmesu_tk_valid = 'valid' === $arnsmesu_tk_ticket['status'];
				$arnsmesu_tk_token = $arnsmesu_tk_valid ? ARNSMESU_Events_Tickets::token( $arnsmesu_tk_ticket ) : '';
				/* translators: %d: ticket number. */
				$arnsmesu_tk_label = sprintf( __( 'Ticket %d', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_tk_number + 1 );
				?>
				<article class="arnsmesu-tk-ticket<?php echo $arnsmesu_tk_valid ? '' : ' is-cancelled'; ?>">
					<header>
						<h2><?php echo esc_html( $arnsmesu_tk_label ); ?> · <?php echo esc_html( (string) $arnsmesu_tk_ticket['type_name'] ); ?></h2>
						<p><?php echo esc_html( (string) $arnsmesu_tk_ticket['holder_name'] ); ?></p>
					</header>
					<?php if ( ! $arnsmesu_tk_valid ) : ?>
						<p class="arnsmesu-tk-note is-cancelled"><?php esc_html_e( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php else : ?>
						<?php $arnsmesu_tk_svg = '' !== $arnsmesu_tk_token ? ARNSMESU_Gate_Qr::svg( $arnsmesu_tk_token, $arnsmesu_tk_label ) : ''; ?>
						<?php if ( '' !== $arnsmesu_tk_svg ) : ?>
							<div class="arnsmesu-tk-qr">
								<?php echo $arnsmesu_tk_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An SVG of the QR modules made by ARNSMESU_Gate_Qr, its label escaped there. ?>
							</div>
						<?php endif; ?>
						<p class="arnsmesu-tk-code"><?php esc_html_e( 'Code:', 'arn-smart-site-utilities-for-elementor' ); ?> <strong><?php echo esc_html( ARNSMESU_Events_Tickets::code( $arnsmesu_tk_ticket ) ); ?></strong></p>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>

			<?php if ( $arnsmesu_tk['tickets'] ) : ?>
				<div class="arnsmesu-tk-actions">
					<button type="button" class="arnsmesu-tk-print" onclick="window.print()"><?php esc_html_e( 'Print', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<form method="post">
						<?php wp_nonce_field( ARNSMESU_Events_Page::NONCE . (int) $arnsmesu_tk_row['id'], 'arnsmesu_tk_nonce' ); ?>
						<button type="submit"><?php esc_html_e( 'Send the e-mail again', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</form>
				</div>
				<?php if ( $arnsmesu_tk_date && 'cancelled' !== $arnsmesu_tk_date['status'] ) : ?>
					<p class="arnsmesu-tk-calendar">
						<?php esc_html_e( 'Add to calendar:', 'arn-smart-site-utilities-for-elementor' ); ?>
						<a href="<?php echo esc_url( ARNSMESU_Events_Ics::download_url( (int) $arnsmesu_tk_date['id'] ) ); ?>"><?php esc_html_e( 'Calendar file (.ics)', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						<a href="<?php echo esc_url( ARNSMESU_Events_Ics::google_url( $arnsmesu_tk_date ) ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'Google Calendar', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>
	</main>
</body>
</html>
