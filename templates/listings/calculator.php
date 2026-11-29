<?php
/**
 * Listings: mortgage or vehicle finance calculator. assets/js/listings.js computes the
 * monthly payment in the browser; nothing is sent. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/calculator.php.
 *
 * $arnsmesu_listing:
 *   mode      mortgage (term in years) | finance (term in months);
 *   id        ID of the form;
 *   heading   tag of the title (h2 … h6);
 *   currency  ISO code of the amounts;
 *   price     price filled in ('' none);
 *   down      down payment filled in ('' none);
 *   rate      example yearly interest rate (%);
 *   term      example term.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id       = $arnsmesu_listing['id'];
$arnsmesu_heading  = $arnsmesu_listing['heading'];
$arnsmesu_mortgage = 'mortgage' === $arnsmesu_listing['mode'];
?>
<form class="arnsmesu-lst arnsmesu-lst-calc" id="<?php echo esc_attr( $arnsmesu_id ); ?>" data-arnsmesu-calc="<?php echo esc_attr( $arnsmesu_listing['mode'] ); ?>" data-currency="<?php echo esc_attr( $arnsmesu_listing['currency'] ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>" novalidate>
	<<?php echo esc_html( $arnsmesu_heading ); ?> class="arnsmesu-lst-calc__title" id="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>">
		<?php echo $arnsmesu_mortgage ? esc_html__( 'Mortgage calculator', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Finance calculator', 'arn-smart-site-utilities-for-elementor' ); ?>
	</<?php echo esc_html( $arnsmesu_heading ); ?>>
	<div class="arnsmesu-lst-calc__fields">
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-price' ); ?>">
				<?php
				/* translators: %s: currency code, e.g. USD. */
				echo esc_html( sprintf( $arnsmesu_mortgage ? __( 'Property price (%s)', 'arn-smart-site-utilities-for-elementor' ) : __( 'Vehicle price (%s)', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['currency'] ) );
				?>
			</label>
			<input class="arnsmesu-lst-input" type="number" min="0" step="any" inputmode="decimal" id="<?php echo esc_attr( $arnsmesu_id . '-price' ); ?>" name="price" value="<?php echo esc_attr( $arnsmesu_listing['price'] ); ?>" required>
		</div>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-down' ); ?>">
				<?php
				/* translators: %s: currency code, e.g. USD. */
				echo esc_html( sprintf( __( 'Down payment (%s)', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['currency'] ) );
				?>
			</label>
			<input class="arnsmesu-lst-input" type="number" min="0" step="any" inputmode="decimal" id="<?php echo esc_attr( $arnsmesu_id . '-down' ); ?>" name="down" value="<?php echo esc_attr( $arnsmesu_listing['down'] ); ?>">
		</div>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-rate' ); ?>"><?php esc_html_e( 'Interest rate (% per year)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input class="arnsmesu-lst-input" type="number" min="0" max="100" step="any" inputmode="decimal" id="<?php echo esc_attr( $arnsmesu_id . '-rate' ); ?>" name="rate" value="<?php echo esc_attr( $arnsmesu_listing['rate'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-rate-help' ); ?>" required>
			<p class="arnsmesu-lst-field__help" id="<?php echo esc_attr( $arnsmesu_id . '-rate-help' ); ?>"><?php esc_html_e( 'The rate filled in is only an example. Ask your lender for your own rate.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-term' ); ?>"><?php echo $arnsmesu_mortgage ? esc_html__( 'Term (years)', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Term (months)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input class="arnsmesu-lst-input" type="number" min="1" max="<?php echo $arnsmesu_mortgage ? '50' : '120'; ?>" step="1" inputmode="numeric" id="<?php echo esc_attr( $arnsmesu_id . '-term' ); ?>" name="term" value="<?php echo esc_attr( $arnsmesu_listing['term'] ); ?>" required>
		</div>
	</div>
	<button type="submit" class="arnsmesu-lst-button"><?php esc_html_e( 'Calculate', 'arn-smart-site-utilities-for-elementor' ); ?></button>
	<div class="arnsmesu-lst-calc__result" role="status" aria-live="polite" data-arnsmesu-result></div>
	<p class="arnsmesu-lst-calc__note"><?php esc_html_e( 'An estimate for planning only, not an offer of credit. Fees, taxes and insurance are not included.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</form>
