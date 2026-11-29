<?php
/**
 * Gate: the scanner page, a document of its own (ARNSMESU_Gate_Scanner).
 *
 * $arnsmesu_gate: state (ready, denied, not_ready), config (for gate-scanner.js), assets.
 * Accessibility (bilet-e/ONERI.md K44): every result is read out (aria-live) and says itself in
 * words and with its own icon, not only in colour; touch targets are 44 px or more; the code
 * field has its label, help and error tied to it; a refused camera explains itself and leaves
 * the code field; sound and vibration can be switched off; logical CSS properties make the
 * right-to-left page the mirror. One device scans at a time: a second one is asked to take over.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_gate_state  = $arnsmesu_gate['state'];
$arnsmesu_gate_assets = $arnsmesu_gate['assets'];
$arnsmesu_gate_site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
$arnsmesu_gate_icons  = array(
	'ok'    => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
	'warn'  => '<path d="M12 4l9 16H3z"/><path d="M12 10v4"/><path d="M12 17.5v.5"/>',
	'error' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 8.5l7 7"/><path d="M15.5 8.5l-7 7"/>',
);
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<meta name="theme-color" content="#0e1419">
	<title><?php echo esc_html( sprintf( /* translators: %s: site name. */ __( 'Door · %s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_gate_site ) ); ?></title>
	<?php wp_print_styles( ARNSMESU_Gate_Scanner::HANDLE ); ?>
</head>
<body class="arnvx-gate">
	<svg class="gate-sprite" aria-hidden="true" focusable="false">
		<?php foreach ( $arnsmesu_gate_icons as $arnsmesu_gate_icon => $arnsmesu_gate_paths ) : ?>
			<symbol id="gate-i-<?php echo esc_attr( $arnsmesu_gate_icon ); ?>" viewBox="0 0 24 24"><?php echo $arnsmesu_gate_paths; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed SVG paths of this file. ?></symbol>
		<?php endforeach; ?>
	</svg>
	<div class="gate">
		<header class="gate-top">
			<p class="gate-site"><span class="gate-mark" aria-hidden="true">✓</span><span class="gate-site__name"><?php echo esc_html( $arnsmesu_gate_site ); ?></span></p>
			<a class="gate-btn is-quiet" href="<?php echo esc_url( wp_logout_url( ARNSMESU_Gate_Scanner::url() ) ); ?>"><?php esc_html_e( 'Log out', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		</header>
		<main class="gate-main" id="gate-main">
			<?php if ( 'denied' === $arnsmesu_gate_state ) : ?>
				<section class="gate-card gate-panel">
					<h1><?php esc_html_e( 'This account cannot scan tickets', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
					<p><?php esc_html_e( 'Ask the organiser to add you to the door staff, then open this page again.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</section>
			<?php elseif ( 'not_ready' === $arnsmesu_gate_state ) : ?>
				<section class="gate-card gate-panel">
					<h1><?php esc_html_e( 'The door is not set up yet', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
					<p><?php esc_html_e( 'An administrator opens the Events screen once; then this page works.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</section>
			<?php else : ?>
				<section class="gate-card gate-panel" id="gate-start" aria-labelledby="gate-start-title">
					<h1 id="gate-start-title" tabindex="-1"><?php esc_html_e( 'Start scanning', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
					<p><?php esc_html_e( 'Choose what this door checks. You can end the session at any time.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<form id="gate-start-form" novalidate>
						<fieldset class="gate-fieldset" id="gate-dates">
							<legend><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
							<p class="gate-empty" id="gate-no-dates" hidden><?php esc_html_e( 'No event date in the next 14 days. Dates appear here once events with tickets are planned.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						</fieldset>
						<p class="gate-field">
							<label for="gate-device"><?php esc_html_e( 'Name of this device', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<input id="gate-device" type="text" maxlength="60" autocomplete="off" placeholder="<?php esc_attr_e( 'For example: Main door, phone 2', 'arn-smart-site-utilities-for-elementor' ); ?>">
						</p>
						<p class="gate-switch">
							<input id="gate-sound" type="checkbox" checked>
							<label for="gate-sound"><?php esc_html_e( 'Sound on each result', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						</p>
						<p class="gate-switch">
							<input id="gate-vibrate" type="checkbox" checked>
							<label for="gate-vibrate"><?php esc_html_e( 'Vibration on each result', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						</p>
						<p class="gate-error" id="gate-start-error" role="alert" hidden></p>
						<button type="submit" class="gate-btn is-primary gate-wide"><?php esc_html_e( 'Start session', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</form>
				</section>

				<section class="gate-card gate-panel gate-taken" id="gate-taken" aria-labelledby="gate-taken-title" hidden>
					<h1 id="gate-taken-title" tabindex="-1"><?php esc_html_e( 'This door is open on another device', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
					<p id="gate-taken-who"></p>
					<p><?php esc_html_e( 'One device scans at a time. Taking over ends the session on the other device.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<button type="button" class="gate-btn is-primary gate-wide" id="gate-takeover"><?php esc_html_e( 'Take over this door', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<p></p>
					<button type="button" class="gate-btn gate-wide" id="gate-takeover-cancel"><?php esc_html_e( 'Cancel', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</section>

				<section class="gate-scan" id="gate-scan" aria-labelledby="gate-session-title" hidden>
					<div class="gate-card gate-session">
						<div>
							<h1 id="gate-session-title"></h1>
							<p id="gate-session-meta"></p>
						</div>
						<p class="gate-net" id="gate-net" role="status"></p>
					</div>

					<div class="gate-camera" id="gate-camera">
						<video id="gate-video" playsinline muted aria-hidden="true"></video>
						<div class="gate-frame" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
						<p class="gate-camera__hint" id="gate-camera-hint"></p>
						<div class="gate-camera__tools">
							<button type="button" class="gate-icon-btn" id="gate-camera-toggle" aria-pressed="true"><?php esc_html_e( 'Camera', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</div>
					</div>

					<div class="gate-result" id="gate-result" role="status" aria-live="assertive" aria-atomic="true" hidden>
						<svg class="gate-result__icon" aria-hidden="true" focusable="false"><use href="#gate-i-ok"></use></svg>
						<p class="gate-result__word" id="gate-result-word"></p>
						<p class="gate-result__say" id="gate-result-say"></p>
						<p class="gate-result__tag" id="gate-result-tag" hidden></p>
						<dl id="gate-result-details"></dl>
						<div class="gate-result__actions">
							<button type="button" class="gate-btn" id="gate-undo" hidden><?php esc_html_e( 'Undo check-in', 'arn-smart-site-utilities-for-elementor' ); ?></button>
							<button type="button" class="gate-btn" id="gate-next"><?php esc_html_e( 'Next', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</div>
					</div>

					<form class="gate-card gate-code" id="gate-code-form" novalidate>
						<label for="gate-code"><?php esc_html_e( 'Ticket code or reader input', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<div class="gate-code__row">
							<input id="gate-code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="go" dir="ltr" aria-describedby="gate-code-help gate-code-error">
							<button type="submit" class="gate-btn is-primary"><?php esc_html_e( 'Check', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</div>
						<p id="gate-code-help"><?php esc_html_e( 'Type the 10-character code under the QR code, or scan with a USB or Bluetooth reader.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<p class="gate-error" id="gate-code-error" role="alert" hidden></p>
					</form>

					<section class="gate-card gate-recent" aria-labelledby="gate-recent-title">
						<h2 id="gate-recent-title"><?php esc_html_e( 'Last 20 scans', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
						<ol id="gate-recent"></ol>
					</section>

					<button type="button" class="gate-btn gate-wide" id="gate-end"><?php esc_html_e( 'End session', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</section>
			<?php endif; ?>
		</main>
	</div>
	<?php if ( 'ready' === $arnsmesu_gate_state ) : ?>
		<script type="application/json" id="gate-config"><?php echo wp_json_encode( array_merge( $arnsmesu_gate['config'], array( 'assets' => $arnsmesu_gate_assets ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with HTML characters escaped. ?></script>
		<?php wp_print_scripts( ARNSMESU_Gate_Scanner::HANDLE ); ?>
	<?php endif; ?>
</body>
</html>
