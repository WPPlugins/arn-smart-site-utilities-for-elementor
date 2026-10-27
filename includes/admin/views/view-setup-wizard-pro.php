<?php
/**
 * ARN Utilities → Setup while ARN Smart Vendix (Vendix Pro) is active: its own
 * setup takes over, so this screen only points to it.
 *
 * @var string $pro_url Address of the Vendix Pro setup.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap arnsmesu-setup">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Site Setup', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
	<div class="arnsmesu-setup__panel">
		<h2><?php esc_html_e( 'Vendix Pro is active', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<p class="arnsmesu-setup__lead"><?php esc_html_e( 'Vendix Pro is active on this site and its own setup takes over: it also reads your company details and colors from here.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<p class="arnsmesu-setup__actions">
			<a class="arnsmesu-setup__btn is-primary" href="<?php echo esc_url( $pro_url ); ?>"><?php esc_html_e( 'Open the Vendix Pro setup', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		</p>
	</div>
</div>
