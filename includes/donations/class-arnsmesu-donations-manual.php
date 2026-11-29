<?php
/**
 * Donations: donations recorded by hand (bank transfer, cash, cheque; bilet-e/ONERI.md K25, user
 * decision S2).
 *
 * The "Record a donation" tab of the Donations screen: the donor (e-mail address; a new address
 * makes a new donor), the amount, the date, the method, a reference (a bank reference, a cheque
 * number), the campaign, "anonymous in public" and "Send the receipt". The donation is paid at
 * once (ARNSMESU_Donations_Ledger::mark_paid(): its receipt number in the year of its date, the
 * totals); there is no WooCommerce order.
 *
 * A donation recorded by hand can be corrected (amount, date, method, reference; the totals take
 * the difference) or cancelled (it leaves the totals; its receipt number stays and its receipt
 * says "Cancelled"); each change keeps who made it and when (updated_by, ended_by and their
 * times). Online donations are refunded in WooCommerce, never here.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Manual {

	/** Methods of a donation recorded by hand. */
	const METHODS = array( 'bank', 'cash', 'cheque', 'other' );

	/**
	 * The "Record a donation" tab (or the correction of one, ?edit=<id>).
	 *
	 * @return void
	 */
	public static function render() {
		$edit = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$row  = $edit ? ARNSMESU_Donations_Ledger::get( $edit, true ) : null;
		if ( $row && ( 'manual' !== $row['type'] || 'paid' !== $row['status'] ) ) {
			$row = null;
		}
		$back      = ARNSMESU_Donations_Admin::url( array( 'tab' => $row ? 'donations' : 'record' ) );
		$campaigns = ARNSMESU_Donations_Admin::campaign_options();
		$donor     = $row ? ARNSMESU_Donations_Donors::get( (int) $row['donor_id'] ) : null;
		$date      = $row && '' !== (string) $row['paid_utc'] ? wp_date( 'Y-m-d', strtotime( $row['paid_utc'] . ' UTC' ) ) : wp_date( 'Y-m-d' );
		?>
		<div class="arnsmesu-panel arnsmesu-don-card">
			<?php if ( $row ) : ?>
				<?php /* translators: %s: receipt number. */ ?>
				<h2><?php echo esc_html( sprintf( __( 'Correct donation %s', 'arn-smart-site-utilities-for-elementor' ), (string) $row['receipt_no'] ) ); ?></h2>
			<?php else : ?>
				<h2><?php esc_html_e( 'Record a donation', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<p><?php esc_html_e( 'For gifts by bank transfer, in cash or by cheque. The donation counts at once and gets its receipt number; no order is made.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $campaigns ) : ?>
				<div class="arnsmesu-notice arnsmesu-notice--warning"><p><?php esc_html_e( 'Add a campaign first.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-don-form">
					<?php ARNSMESU_Donations_Admin::form_fields( $row ? 'correct' : 'record', $back ); ?>
					<?php if ( $row ) : ?>
						<input type="hidden" name="donation" value="<?php echo esc_attr( (string) (int) $row['id'] ); ?>">
					<?php endif; ?>
					<fieldset>
						<legend><?php esc_html_e( 'Donor', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
						<?php if ( $row ) : ?>
							<p><?php echo esc_html( ARNSMESU_Donations_Donors::full_name( $row ) ); ?><?php echo $donor && ! empty( $donor['email'] ) ? ' · ' . esc_html( (string) $donor['email'] ) : ''; ?></p>
						<?php else : ?>
							<label><span><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<input type="email" name="email" required class="regular-text" autocomplete="off"></label>
							<label><span><?php esc_html_e( 'First name', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<input type="text" name="first_name" required class="regular-text"></label>
							<label><span><?php esc_html_e( 'Last name', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<input type="text" name="last_name" class="regular-text"></label>
							<label class="arnsmesu-don-check"><input type="checkbox" name="anonymous" value="1"> <span><?php esc_html_e( 'Anonymous in public (the receipt still names the donor)', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
						<?php endif; ?>
					</fieldset>
					<fieldset>
						<legend><?php esc_html_e( 'Donation', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
						<label><span><?php esc_html_e( 'Amount', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<input type="text" inputmode="decimal" name="amount" required value="<?php echo esc_attr( $row ? number_format( (float) $row['amount'], ARNSMESU_Donations::decimals(), '.', '' ) : '' ); ?>"></label>
						<label><span><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<input type="date" name="date" required value="<?php echo esc_attr( $date ); ?>"></label>
						<label><span><?php esc_html_e( 'Method', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<select name="method">
								<?php foreach ( self::METHODS as $method ) : ?>
									<option value="<?php echo esc_attr( $method ); ?>" <?php selected( $row ? (string) $row['method'] : 'bank', $method ); ?>><?php echo esc_html( ARNSMESU_Donations_Ledger::method_label( $method ) ); ?></option>
								<?php endforeach; ?>
							</select></label>
						<label><span><?php esc_html_e( 'Reference (bank reference, cheque number)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<input type="text" name="reference" class="regular-text" value="<?php echo esc_attr( $row ? (string) $row['reference'] : '' ); ?>"></label>
						<?php if ( ! $row ) : ?>
							<label><span><?php esc_html_e( 'Campaign', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<select name="campaign" required>
									<?php foreach ( $campaigns as $id => $title ) : ?>
										<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $title ); ?></option>
									<?php endforeach; ?>
								</select></label>
						<?php endif; ?>
					</fieldset>
					<?php if ( ! $row ) : ?>
						<label class="arnsmesu-don-check"><input type="checkbox" name="send_receipt" value="1" checked> <span><?php esc_html_e( 'Send the receipt to the donor', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
					<?php endif; ?>
					<p><button type="submit" class="button button-primary"><?php echo esc_html( $row ? __( 'Save the correction', 'arn-smart-site-utilities-for-elementor' ) : __( 'Record the donation', 'arn-smart-site-utilities-for-elementor' ) ); ?></button></p>
				</form>
				<?php if ( $row ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-don-cancel">
						<?php ARNSMESU_Donations_Admin::form_fields( 'cancel', $back ); ?>
						<input type="hidden" name="donation" value="<?php echo esc_attr( (string) (int) $row['id'] ); ?>">
						<label class="arnsmesu-don-check"><input type="checkbox" name="confirm" value="1" required> <span><?php esc_html_e( 'Yes, cancel this donation: it leaves the totals and its receipt says "Cancelled".', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
						<p><button type="submit" class="button"><?php esc_html_e( 'Cancel the donation', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The record, correction and cancellation of the tab (ARNSMESU_Donations_Admin::handle()
	 * checked the nonce and the capability).
	 *
	 * @param string $do   record, correct or cancel.
	 * @param array  $post Posted fields (unslashed).
	 * @return string|WP_Error Message.
	 */
	public static function handle( $do, array $post ) {
		$actor = get_current_user_id();
		if ( 'record' === $do ) {
			$id = self::record( $post, $actor );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$row = ARNSMESU_Donations_Ledger::get( $id, true );
			/* translators: %s: receipt number. */
			return sprintf( __( 'The donation was recorded with receipt %s.', 'arn-smart-site-utilities-for-elementor' ), $row ? (string) $row['receipt_no'] : '' );
		}
		$id  = isset( $post['donation'] ) ? absint( $post['donation'] ) : 0;
		$row = ARNSMESU_Donations_Ledger::get( $id, true );
		if ( ! $row || 'manual' !== $row['type'] || 'paid' !== $row['status'] ) {
			return new WP_Error( 'donations_manual', __( 'Only a paid donation recorded by hand can be changed here. Online donations are refunded in WooCommerce.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'cancel' === $do ) {
			if ( empty( $post['confirm'] ) ) {
				return new WP_Error( 'donations_confirm', __( 'Please confirm the cancellation.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			return ARNSMESU_Donations_Ledger::end( $id, 'cancelled', array( 'paid' ), $actor )
				? __( 'The donation was cancelled and left the totals.', 'arn-smart-site-utilities-for-elementor' )
				: new WP_Error( 'donations_cancel', __( 'The donation could not be cancelled.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return self::correct( $row, $post, $actor );
	}

	/**
	 * Records a donation by hand.
	 *
	 * @param array $post  Posted fields.
	 * @param int   $actor Manager.
	 * @return int|WP_Error Donation ID.
	 */
	public static function record( array $post, $actor ) {
		if ( ! ARNSMESU_Donations_Schema::upgrade() ) {
			return new WP_Error( 'donations_unavailable', __( 'The donation tables are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$campaign_id = isset( $post['campaign'] ) ? ARNSMESU_Donations_Post_Types::original_id( absint( $post['campaign'] ) ) : 0;
		if ( $campaign_id <= 0 || ARNSMESU_Donations_Post_Types::POST_TYPE !== get_post_type( $campaign_id ) ) {
			return new WP_Error( 'donations_campaign', __( 'Please choose a campaign.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$email = ARNSMESU_Donations_Donors::normalize_email( isset( $post['email'] ) ? $post['email'] : '' );
		$first = ARNSMESU_Donations_Donors::name_part( isset( $post['first_name'] ) ? $post['first_name'] : '' );
		$last  = ARNSMESU_Donations_Donors::name_part( isset( $post['last_name'] ) ? $post['last_name'] : '' );
		if ( '' === $email || '' === $first ) {
			return new WP_Error( 'donations_donor', __( 'Please enter the donor\'s first name and e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$amount = self::amount( isset( $post['amount'] ) ? $post['amount'] : '' );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}
		$paid = self::paid_utc( isset( $post['date'] ) ? $post['date'] : '' );
		if ( is_wp_error( $paid ) ) {
			return $paid;
		}
		$donor_id = ARNSMESU_Donations_Donors::find_or_create( $email, $first, $last );
		if ( is_wp_error( $donor_id ) ) {
			return $donor_id;
		}
		$id = ARNSMESU_Donations_Ledger::create(
			array(
				'campaign_id' => $campaign_id,
				'donor_id'    => $donor_id,
				'first_name'  => $first,
				'last_name'   => $last,
				'amount'      => number_format( $amount, 4, '.', '' ),
				'currency'    => ARNSMESU_Donations::currency(),
				'type'        => 'manual',
				'method'      => isset( $post['method'] ) && in_array( $post['method'], self::METHODS, true ) ? (string) $post['method'] : 'other',
				'anonymous'   => empty( $post['anonymous'] ) ? 0 : 1,
				'reference'   => self::reference( isset( $post['reference'] ) ? $post['reference'] : '' ),
				'lang'        => ARNSMESU_Multilingual::default_language(),
				'created_by'  => (int) $actor,
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		ARNSMESU_Donations_Ledger::mark_paid(
			$id,
			array(
				'paid_utc'     => $paid,
				'send_receipt' => ! empty( $post['send_receipt'] ),
			)
		);
		return $id;
	}

	/**
	 * Corrects a paid donation recorded by hand.
	 *
	 * @param array $row   Donation.
	 * @param array $post  Posted fields.
	 * @param int   $actor Manager.
	 * @return string|WP_Error Message.
	 */
	private static function correct( array $row, array $post, $actor ) {
		$amount = self::amount( isset( $post['amount'] ) ? $post['amount'] : '' );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}
		$paid = self::paid_utc( isset( $post['date'] ) ? $post['date'] : '' );
		if ( is_wp_error( $paid ) ) {
			return $paid;
		}
		ARNSMESU_Donations_Ledger::change_amount( (int) $row['id'], $amount, $actor );
		// The receipt year and number stay those of the first record; only the shown date moves.
		ARNSMESU_Donations_Ledger::update_fields(
			(int) $row['id'],
			array(
				'method'     => isset( $post['method'] ) && in_array( $post['method'], self::METHODS, true ) ? (string) $post['method'] : (string) $row['method'],
				'reference'  => self::reference( isset( $post['reference'] ) ? $post['reference'] : '' ),
				'paid_utc'   => $paid,
				'updated_by' => (int) $actor,
			)
		);
		return __( 'The correction was saved.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The amount of a donation recorded by hand.
	 *
	 * @param mixed $raw Given amount.
	 * @return float|WP_Error
	 */
	private static function amount( $raw ) {
		return ARNSMESU_Donations_Form::check_amount(
			$raw,
			array(
				'amounts' => array(),
				'custom'  => true,
				'min'     => 0,
				'max'     => 0,
			),
			0.0,
			ARNSMESU_Donations::decimals()
		);
	}

	/**
	 * The payment time of a date given by a manager: midday of that day in the site's time zone,
	 * in UTC; not later than today.
	 *
	 * @param mixed $raw Date (Y-m-d).
	 * @return string|WP_Error
	 */
	private static function paid_utc( $raw ) {
		$raw  = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $raw . ' 12:00', wp_timezone() );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $raw ) {
			return new WP_Error( 'donations_date', __( 'Please enter the date of the donation.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $date->format( 'Y-m-d' ) > wp_date( 'Y-m-d' ) ) {
			return new WP_Error( 'donations_date', __( 'The date of the donation cannot be in the future.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A reference as it is kept.
	 *
	 * @param mixed $raw Given reference.
	 * @return string
	 */
	private static function reference( $raw ) {
		return is_scalar( $raw ) ? substr( trim( sanitize_text_field( (string) $raw ) ), 0, 190 ) : '';
	}
}
