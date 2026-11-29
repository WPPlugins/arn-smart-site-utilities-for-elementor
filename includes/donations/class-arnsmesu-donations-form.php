<?php
/**
 * Donations: the donation form and the start of a donation (bilet-e/ONERI.md K21, K22, K25, K44).
 *
 * The form shows the campaign's progress (raised, donors, the goal bar, the end), the suggested
 * amounts as a radio group in a fieldset with a legend and, when the campaign allows it, an
 * amount field; the donor's name and e-mail address; "Give anonymously". It is drawn by:
 * - the campaign page itself (the_content of a single campaign, once, unless the content
 *   already holds the shortcode),
 * - the shortcode [arnsmesu_donation_form id="<campaign>"] and the Elementor widget "ARN Donation
 *   Form" (widgets/class-arnsmesu-elementor-donation-form.php).
 * donations-front.js sends it to donations/start (ARNSMESU_Donations_Rest) and goes on to the
 * payment page with the answer.
 *
 * start() is the only way a visitor's donation is made. Nothing the browser says about money is
 * trusted: the amount is checked against the campaign on the server (check_amount(): a number
 * with at most the store's decimals, at least the setting "min_amount" and the campaign's least,
 * at most the campaign's most and HARD_MAX, one of the suggested amounts when the campaign does
 * not take free amounts); the price of the payment line is the stored row's
 * (ARNSMESU_Donations_Payments::price()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Form {

	/** Shortcode of the form. */
	const SHORTCODE = 'arnsmesu_donation_form';

	/** Handle of the stylesheet and the script. */
	const HANDLE = 'arnsmesu-donations';

	/** @var int[] Campaigns whose form this request drew. */
	private static $drawn = array();

	/**
	 * Hooks the shortcode, the campaign page and the assets (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'append_form' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_content' ), 20 );
	}

	/**
	 * Registers the stylesheet and the script (loaded only where a form is drawn).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/donations-front.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/donations-front.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuDonations',
			array(
				'start'    => ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Donations_Rest::REST_NAMESPACE . ARNSMESU_Donations_Rest::ROUTE_START ) ),
				// Only a signed-in visitor's page carries a nonce; guests' pages may be cached.
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'honeypot' => ARNSMESU_Donations_Abuse::HONEYPOT,
				'money'    => self::money_format(),
				'texts'    => array(
					'sending'  => __( 'Sending…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'   => __( 'Something went wrong. Please check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
					'amount'   => __( 'Please choose or enter an amount.', 'arn-smart-site-utilities-for-elementor' ),
					'required' => __( 'Please enter your first name and a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: total amount. */
					'total'    => __( 'You give %s', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/**
	 * wp_enqueue_scripts (late): a campaign page and a page whose content holds the shortcode get
	 * the assets in the head.
	 *
	 * @return void
	 */
	public static function enqueue_for_content() {
		$post = get_post();
		if ( is_singular( ARNSMESU_Donations_Post_Types::POST_TYPE ) || ( is_singular() && $post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueues the assets (registered first when the request has not registered them yet).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * [arnsmesu_donation_form id="<campaign>" title=""]: the form of a campaign (the current
	 * campaign when no id is given, else the newest published campaign).
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::form( self::campaign_of( (int) $atts['id'] ), (string) $atts['title'] );
	}

	/**
	 * The campaign a shortcode or widget means: the given one, the current campaign page, or the
	 * newest published campaign.
	 *
	 * @param int $id Given campaign (0: none).
	 * @return int
	 */
	public static function campaign_of( $id ) {
		if ( $id > 0 ) {
			return $id;
		}
		if ( ARNSMESU_Donations_Post_Types::POST_TYPE === get_post_type() ) {
			return (int) get_the_ID();
		}
		$newest = get_posts(
			array(
				'post_type'        => ARNSMESU_Donations_Post_Types::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		return $newest ? (int) $newest[0] : 0;
	}

	/**
	 * the_content of a single campaign: its form after the text, once per request.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function append_form( $content ) {
		if ( ! is_singular( ARNSMESU_Donations_Post_Types::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post_id = (int) get_the_ID();
		if ( isset( self::$drawn[ $post_id ] ) || has_shortcode( (string) $content, self::SHORTCODE ) ) {
			return $content;
		}
		return $content . self::form( $post_id, '' );
	}

	/**
	 * The form of a campaign.
	 *
	 * @param int    $post_id Campaign (any language).
	 * @param string $title   Heading ('' for "Donate").
	 * @return string HTML ('' for a post that is not a public campaign).
	 */
	public static function form( $post_id, $title ) {
		$post_id = (int) $post_id;
		if ( ! ARNSMESU_Donations_Post_Types::is_public( $post_id ) ) {
			return '';
		}
		self::$drawn[ $post_id ] = true;
		self::enqueue();

		$settings = ARNSMESU_Donations::settings();
		$campaign = ARNSMESU_Donations_Post_Types::campaign( $post_id );
		$totals   = ARNSMESU_Donations_Totals::get( $campaign['id'] );
		$user     = wp_get_current_user();
		$min      = max( (float) $settings['min_amount'], $campaign['min'] );
		$amounts  = array_values(
			array_filter(
				$campaign['amounts'],
				static function ( $amount ) use ( $min, $campaign ) {
					return $amount >= $min && ( $campaign['max'] <= 0 || $amount <= $campaign['max'] );
				}
			)
		);
		$default  = in_array( $campaign['default'], $amounts, true ) ? $campaign['default'] : ( $amounts ? $amounts[0] : 0.0 );

		ob_start();
		self::template(
			'form.php',
			array(
				'post_id'  => $post_id,
				'campaign' => $campaign,
				'title'    => '' !== trim( $title ) ? $title : __( 'Donate', 'arn-smart-site-utilities-for-elementor' ),
				'open'     => ARNSMESU_Donations_Post_Types::open( $post_id ),
				'pay'      => ARNSMESU_Donations_Payments::ready(),
				'raised'   => $totals['raised'],
				'donors'   => $totals['donors'],
				'percent'  => ARNSMESU_Donations_Totals::percent( $totals['raised'], $campaign['goal'] ),
				'amounts'  => $amounts,
				'default'  => $default,
				'custom'   => $campaign['custom'],
				'min'      => $min,
				'max'      => $campaign['max'] > 0 ? min( $campaign['max'], (float) ARNSMESU_Donations_Post_Types::HARD_MAX ) : (float) ARNSMESU_Donations_Post_Types::HARD_MAX,
				'decimals' => ARNSMESU_Donations::decimals(),
				'id'       => 'arnsmesu-don-' . $post_id . '-' . count( self::$drawn ),
				'name'     => $user->exists() ? (string) $user->first_name : '',
				'surname'  => $user->exists() ? (string) $user->last_name : '',
				'email'    => $user->exists() ? (string) $user->user_email : '',
				'honeypot' => ARNSMESU_Donations_Abuse::HONEYPOT,
			)
		);
		return (string) ob_get_clean();
	}

	/* Starting a donation ------------------------------------------------------------------------ */

	/**
	 * Starts a visitor's donation: every check on the server, then the donor, the pending row and
	 * the purchase link.
	 *
	 * @param array $input campaign, amount, first_name, last_name, email, anonymous.
	 * @return array|WP_Error donation_id, redirect (the payment link).
	 */
	public static function start( array $input ) {
		if ( ! ARNSMESU_Donations_Schema::upgrade() ) {
			return new WP_Error( 'donations_unavailable', __( 'Donations are not set up yet: a site manager needs to open the WordPress dashboard once.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! ARNSMESU_Donations_Payments::ready() ) {
			return new WP_Error( 'donations_no_payments', __( 'Online donations are not available on this site right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$post_id = isset( $input['campaign'] ) ? absint( $input['campaign'] ) : 0;
		$open    = ARNSMESU_Donations_Post_Types::open( $post_id );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		$settings = ARNSMESU_Donations::settings();
		$campaign = ARNSMESU_Donations_Post_Types::campaign( $post_id );

		$amount = self::check_amount( isset( $input['amount'] ) ? $input['amount'] : '', $campaign, (float) $settings['min_amount'], ARNSMESU_Donations::decimals() );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}
		$first = ARNSMESU_Donations_Donors::name_part( isset( $input['first_name'] ) ? $input['first_name'] : '' );
		$last  = ARNSMESU_Donations_Donors::name_part( isset( $input['last_name'] ) ? $input['last_name'] : '' );
		$email = ARNSMESU_Donations_Donors::normalize_email( isset( $input['email'] ) ? $input['email'] : '' );
		if ( '' === $first || '' === $email ) {
			return new WP_Error( 'donations_donor', __( 'Please enter your first name and a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$allowed = ARNSMESU_Donations_Abuse::check( $email );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$donor_id = ARNSMESU_Donations_Donors::find_or_create( $email, $first, $last );
		if ( is_wp_error( $donor_id ) ) {
			return $donor_id;
		}
		$id = ARNSMESU_Donations_Ledger::create(
			array(
				'campaign_id' => $campaign['id'],
				'donor_id'    => $donor_id,
				'first_name'  => $first,
				'last_name'   => $last,
				'amount'      => number_format( $amount, 4, '.', '' ),
				'currency'    => ARNSMESU_Donations::currency(),
				'type'        => 'one_off',
				'method'      => 'woocommerce',
				'anonymous'   => empty( $input['anonymous'] ) ? 0 : 1,
				'ip_hash'     => ARNSMESU_Donations_Abuse::ip_hash(),
				'lang'        => ARNSMESU_Multilingual::current_language(),
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$url = ARNSMESU_Payments::purchase_url( ARNSMESU_Donations_Payments::KIND, $id );
		if ( '' === $url ) {
			ARNSMESU_Donations_Ledger::end( $id, 'cancelled', array( 'pending' ) );
			return new WP_Error( 'donations_no_payments', __( 'Online donations are not available on this site right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'donation_id' => $id,
			'redirect'    => $url,
		);
	}

	/**
	 * The amount of a donation as the server takes it (never the browser's word).
	 *
	 * @param mixed $raw         Given amount ("25", "25.50", "25,50").
	 * @param array $campaign    Campaign (amounts, custom, min, max).
	 * @param float $min_setting The setting "min_amount".
	 * @param int   $decimals    Money decimals of the store.
	 * @return float|WP_Error
	 */
	public static function check_amount( $raw, array $campaign, $min_setting, $decimals ) {
		$raw = is_int( $raw ) || is_float( $raw ) ? (string) $raw : ( is_string( $raw ) ? trim( $raw ) : '' );
		if ( 1 !== preg_match( '/^(\d{1,9})(?:[.,](\d+))?$/D', $raw, $parts ) ) {
			return new WP_Error( 'donations_amount', __( 'Please choose or enter an amount.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$fraction = isset( $parts[2] ) ? rtrim( $parts[2], '0' ) : '';
		if ( strlen( $fraction ) > (int) $decimals ) {
			/* translators: %d: number of decimals. */
			return new WP_Error( 'donations_amount', sprintf( _n( 'Please enter the amount with at most %d decimal.', 'Please enter the amount with at most %d decimals.', (int) $decimals, 'arn-smart-site-utilities-for-elementor' ), (int) $decimals ) );
		}
		$value = round( (float) ( $parts[1] . ( '' !== $fraction ? '.' . $fraction : '' ) ), (int) $decimals );
		$min   = max( (float) $min_setting, (float) $campaign['min'] );
		$max   = (float) $campaign['max'] > 0 ? min( (float) $campaign['max'], (float) ARNSMESU_Donations_Post_Types::HARD_MAX ) : (float) ARNSMESU_Donations_Post_Types::HARD_MAX;
		if ( $value <= 0 ) {
			return new WP_Error( 'donations_amount', __( 'Please choose or enter an amount.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $value < $min ) {
			/* translators: %s: least amount. */
			return new WP_Error( 'donations_amount_min', sprintf( __( 'The least amount is %s.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( $min ) ) );
		}
		if ( $value > $max ) {
			/* translators: %s: highest amount. */
			return new WP_Error( 'donations_amount_max', sprintf( __( 'The highest amount is %s.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( $max ) ) );
		}
		if ( empty( $campaign['custom'] ) ) {
			$suggested = false;
			foreach ( (array) $campaign['amounts'] as $amount ) {
				if ( abs( round( (float) $amount, (int) $decimals ) - $value ) < 0.00001 ) {
					$suggested = true;
					break;
				}
			}
			if ( ! $suggested ) {
				return new WP_Error( 'donations_amount_choice', __( 'Please choose one of the amounts.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		return $value;
	}

	/* Drawing ------------------------------------------------------------------------------------- */

	/**
	 * Includes a template of templates/donations/ with its data.
	 *
	 * @param string $file Template file name.
	 * @param array  $data Variables of the template ($arnsmesu_don).
	 * @return void
	 */
	public static function template( $file, array $data ) {
		$arnsmesu_don = $data;
		include dirname( __DIR__, 2 ) . '/templates/donations/' . basename( $file );
	}

	/**
	 * How the script writes the total: the store's currency symbol, its place, decimals and separators.
	 *
	 * @return array
	 */
	private static function money_format() {
		if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return array(
				'symbol'   => '',
				'position' => 'left',
				'decimals' => 2,
				'decimal'  => '.',
				'thousand' => ',',
			);
		}
		return array(
			'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'position' => (string) get_option( 'woocommerce_currency_pos', 'left' ),
			'decimals' => wc_get_price_decimals(),
			'decimal'  => wc_get_price_decimal_separator(),
			'thousand' => wc_get_price_thousand_separator(),
		);
	}
}
