<?php
/**
 * Memberships: the sign-up (bilet-e/ONERI.md K26): [arnsmesu_member_signup title=""] and the
 * "ARN Member Sign-up" widget.
 *
 * It shows the plan (its name, price and length, the lines of what members get and its
 * description) and, under it:
 * - for a visitor, while the site lets people register (Settings → General → Membership), a form
 *   that makes a WordPress account with a username and an e-mail address (register_new_user():
 *   WordPress e-mails the link to set the password, and its "registration_errors" checks apply).
 *   A free plan then starts at once for the new account (source "free"). Without registration
 *   there is no form, only the link to log in. The profile is WordPress's own;
 * - for a logged-in account: its membership, or a "Join" button (admin-post.php, a nonce per
 *   plan). A free plan starts at once; a paid plan goes to the checkout with the member row as the
 *   object of its line (ARNSMESU_Memberships_Payments; the price is the plan's, read on the
 *   server); a member whose paid plan has an end may extend it the same way.
 * The answer comes back as a notice on the page (arnsmesu_ms in the address, no personal data).
 *
 * Bots and floods (the pattern of the donation form): the account form is refused when its hidden
 * honeypot field is filled or when it is sent less than MIN_SECONDS after it was shown (a signed
 * time in the form, so no script is needed); an address (a keyed hash of it, never the address; an
 * IPv6 address by its /64 network) may try RATE_LIMIT sign-ups in RATE_WINDOW seconds, counted in
 * a short-lived transient per address (sign-ups are rare; no table keeps the address).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Signup {

	/** Shortcode of the sign-up. */
	const SHORTCODE = 'arnsmesu_member_signup';

	/** admin-post action and nonce prefix (the plan follows) of the join button. */
	const ACTION_JOIN = 'arnsmesu_ms_join';

	/** admin-post action of the account form. */
	const ACTION_SIGNUP = 'arnsmesu_ms_signup';

	/** Query argument of the answer. */
	const ARG = 'arnsmesu_ms';

	/** Name of the honeypot field: hidden from people, filled by bots. */
	const HONEYPOT = 'arnsmesu_ms_hp';

	/** Shortest time in seconds between showing the form and sending it. */
	const MIN_SECONDS = 3;

	/** Sign-ups one address may try within RATE_WINDOW seconds. */
	const RATE_LIMIT = 5;

	/** Seconds the address limit counts. */
	const RATE_WINDOW = 3600;

	/** Without an address all visitors share one count: this many times the limit. */
	const SHARED_FACTOR = 10;

	/** Transient prefix of an address's count. */
	const RATE_PREFIX = 'arnsmesu_ms_rate_';

	/**
	 * Hooks (module on). The admin-post actions also answer visitors (the account form, and a join
	 * button of a page left open after the login ended).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_JOIN, array( __CLASS__, 'handle_join' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_JOIN, array( __CLASS__, 'handle_join' ) );
		add_action( 'admin_post_' . self::ACTION_SIGNUP, array( __CLASS__, 'handle_signup' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_SIGNUP, array( __CLASS__, 'handle_signup' ) );
		if ( ! is_admin() ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		}
	}

	/**
	 * [arnsmesu_member_signup title="…"]: the sign-up.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::render( (string) $atts['title'] );
	}

	/* Drawing -------------------------------------------------------------------------------- */

	/**
	 * The sign-up.
	 *
	 * @param string $title Heading ('' for none).
	 * @return string HTML.
	 */
	public static function render( $title = '' ) {
		ARNSMESU_Memberships::enqueue_style();
		$plan = ARNSMESU_Memberships_Plans::the_plan();
		ob_start();
		?>
		<section class="arnsmesu-ms-signup">
			<?php if ( '' !== $title ) : ?>
				<h2 class="arnsmesu-ms-signup__title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<?php self::render_notice(); ?>
			<?php if ( ! $plan ) : ?>
				<p class="arnsmesu-ms-signup__empty"><?php esc_html_e( 'Membership sign-up is closed right now.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<div class="arnsmesu-ms-plan">
					<h3 class="arnsmesu-ms-plan__name"><?php echo esc_html( $plan['title'] ); ?></h3>
					<p class="arnsmesu-ms-plan__price"><?php echo esc_html( ARNSMESU_Memberships_Plans::price_label( $plan ) ); ?></p>
					<?php if ( $plan['features'] ) : ?>
						<ul class="arnsmesu-ms-plan__features">
							<?php foreach ( $plan['features'] as $line ) : ?>
								<li><?php echo esc_html( $line ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( '' !== trim( $plan['description'] ) ) : ?>
						<div class="arnsmesu-ms-plan__text"><?php echo wp_kses_post( wpautop( $plan['description'] ) ); ?></div>
					<?php endif; ?>
					<?php
					if ( is_user_logged_in() ) {
						self::render_action( $plan, ARNSMESU_Memberships_Members::find( get_current_user_id(), (int) $plan['id'] ) );
					} else {
						self::render_visitor( $plan );
					}
					?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * A logged-in account's part: its membership, or the join (or extend) button.
	 *
	 * @param array      $plan Plan.
	 * @param array|null $row  The account's row of the plan.
	 * @return void
	 */
	private static function render_action( array $plan, $row ) {
		$member = $row && ARNSMESU_Memberships_Members::gives_access( $row );
		if ( $member ) {
			$state = '' === $row['expires_utc']
				? __( 'You are a member.', 'arn-smart-site-utilities-for-elementor' )
				/* translators: %s: end date of the membership. */
				: sprintf( __( 'You are a member until %s.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Memberships::date( $row['expires_utc'] ) );
			echo '<p class="arnsmesu-ms-plan__state">' . esc_html( $state ) . '</p>';
			if ( '' === $row['expires_utc'] || $plan['price'] <= 0 ) {
				return;
			}
		} elseif ( ! $plan['open'] ) {
			echo '<p class="arnsmesu-ms-plan__state">' . esc_html__( 'This plan takes no new members right now.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		?>
		<form class="arnsmesu-ms-plan__actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_JOIN ); ?>">
			<input type="hidden" name="plan" value="<?php echo esc_attr( (string) $plan['id'] ); ?>">
			<input type="hidden" name="back" value="<?php echo esc_url( self::current_url() ); ?>">
			<?php wp_nonce_field( self::ACTION_JOIN . '_' . (int) $plan['id'], '_arnsmesu_ms_nonce' ); ?>
			<button type="submit" class="arnsmesu-ms-plan__button"><?php echo esc_html( $member ? __( 'Extend', 'arn-smart-site-utilities-for-elementor' ) : __( 'Join', 'arn-smart-site-utilities-for-elementor' ) ); ?></button>
		</form>
		<?php
	}

	/**
	 * A visitor's part: the account form while the site lets people register, and the login link.
	 *
	 * @param array $plan Plan.
	 * @return void
	 */
	private static function render_visitor( array $plan ) {
		$back  = self::current_url();
		$login = '<a class="arnsmesu-ms-plan__link" href="' . esc_url( wp_login_url( $back ) ) . '">' . esc_html__( 'Log in', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		if ( ! get_option( 'users_can_register' ) || ! $plan['open'] ) {
			echo '<p class="arnsmesu-ms-plan__actions"><a class="arnsmesu-ms-plan__button" href="' . esc_url( wp_login_url( $back ) ) . '">' . esc_html__( 'Log in to join', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
			return;
		}
		$id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'arnsmesu-ms-' ) : 'arnsmesu-ms-' . wp_rand( 1000, 9999 );
		?>
		<form class="arnsmesu-ms-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SIGNUP ); ?>">
			<input type="hidden" name="back" value="<?php echo esc_url( $back ); ?>">
			<input type="hidden" name="started" value="<?php echo esc_attr( self::start_token() ); ?>">
			<p class="arnsmesu-ms-form__field">
				<label for="<?php echo esc_attr( $id . '-login' ); ?>"><?php esc_html_e( 'Username', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $id . '-login' ); ?>" name="user_login" autocomplete="username" maxlength="60" required>
			</p>
			<p class="arnsmesu-ms-form__field">
				<label for="<?php echo esc_attr( $id . '-email' ); ?>"><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="email" id="<?php echo esc_attr( $id . '-email' ); ?>" name="user_email" autocomplete="email" maxlength="100" required aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
			</p>
			<p class="arnsmesu-ms-form__trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $id . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $id . '-hp' ); ?>" name="<?php echo esc_attr( self::HONEYPOT ); ?>" value="" tabindex="-1" autocomplete="off">
			</p>
			<p class="arnsmesu-ms-form__help" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php esc_html_e( 'We e-mail you a link to set your password.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<p class="arnsmesu-ms-form__actions">
				<button type="submit" class="arnsmesu-ms-plan__button"><?php echo esc_html( $plan['price'] <= 0 ? __( 'Create account and join', 'arn-smart-site-utilities-for-elementor' ) : __( 'Create account', 'arn-smart-site-utilities-for-elementor' ) ); ?></button>
				<?php
				/* translators: %s: "Log in" link. */
				printf( esc_html__( 'Already have an account? %s', 'arn-smart-site-utilities-for-elementor' ), $login ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The link is escaped above.
				?>
			</p>
		</form>
		<?php
	}

	/**
	 * The answer of the last sign-up or join, from the address.
	 *
	 * @return void
	 */
	private static function render_notice() {
		$code  = isset( $_GET[ self::ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
		$texts = self::texts();
		if ( ! isset( $texts[ $code ] ) ) {
			return;
		}
		$good = in_array( $code, array( 'joined', 'already', 'registered', 'registered_member' ), true );
		echo '<p class="arnsmesu-ms-signup__notice' . ( $good ? '' : ' arnsmesu-ms-signup__notice--error' ) . '" role="' . ( $good ? 'status' : 'alert' ) . '">' . esc_html( $texts[ $code ] ) . '</p>';
	}

	/**
	 * The answers of a sign-up or a join, by code.
	 *
	 * @return array<string,string>
	 */
	public static function texts() {
		return array(
			'registered'        => __( 'Your account was created. Check your e-mail to set your password, then log in to join.', 'arn-smart-site-utilities-for-elementor' ),
			'registered_member' => __( 'Your account was created and your membership is active. Check your e-mail to set your password.', 'arn-smart-site-utilities-for-elementor' ),
			'joined'            => __( 'Welcome! Your membership is active.', 'arn-smart-site-utilities-for-elementor' ),
			'already'           => __( 'You are already a member.', 'arn-smart-site-utilities-for-elementor' ),
			'closed'            => __( 'This plan takes no new members right now.', 'arn-smart-site-utilities-for-elementor' ),
			'store'             => __( 'The membership cannot be bought on this site right now. Please contact us.', 'arn-smart-site-utilities-for-elementor' ),
			'username'          => __( 'Please choose another username: it is empty, taken or not allowed.', 'arn-smart-site-utilities-for-elementor' ),
			'email'             => __( 'Please enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
			'email_taken'       => __( 'This e-mail address already has an account. Please log in.', 'arn-smart-site-utilities-for-elementor' ),
			'rejected'          => __( 'Your sign-up could not be sent. Please wait a few seconds and try again.', 'arn-smart-site-utilities-for-elementor' ),
			'rate'              => __( 'Too many sign-ups from your connection. Please try again later.', 'arn-smart-site-utilities-for-elementor' ),
			'error'             => __( 'Something went wrong. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/* The account form --------------------------------------------------------------------------- */

	/**
	 * admin-post: the account form (see the class comment).
	 *
	 * @return void
	 */
	public static function handle_signup() {
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- A visitor's account form: the honeypot, the signed time and the address limit stand in for a nonce, which a cached page would make stale.
		$back = wp_validate_redirect( $back, home_url( '/' ) );
		if ( is_user_logged_in() ) {
			wp_safe_redirect( $back );
			exit;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- See above.
		$result = self::register(
			array(
				'user_login'   => isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ) ) : '',
				'user_email'   => isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '',
				'started'      => isset( $_POST['started'] ) ? sanitize_text_field( wp_unslash( $_POST['started'] ) ) : '',
				self::HONEYPOT => isset( $_POST[ self::HONEYPOT ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::HONEYPOT ] ) ) : null,
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		wp_safe_redirect( add_query_arg( self::ARG, $result['code'], $back ) );
		exit;
	}

	/**
	 * Makes an account from the form's fields and starts a free plan for it.
	 *
	 * @param array $fields user_login, user_email, started (start_token()), and the honeypot (HONEYPOT).
	 * @return array code (a key of texts()), user_id (0 when no account was made).
	 */
	public static function register( array $fields ) {
		$plan = ARNSMESU_Memberships_Plans::the_plan();
		if ( ! ARNSMESU_Memberships::is_on() || ! get_option( 'users_can_register' ) || ! $plan || ! $plan['open'] ) {
			return self::outcome( 'closed' );
		}
		if ( self::is_spam( isset( $fields[ self::HONEYPOT ] ) ? $fields[ self::HONEYPOT ] : null, isset( $fields['started'] ) ? $fields['started'] : '' ) ) {
			return self::outcome( 'rejected' );
		}
		if ( ! self::take_attempt() ) {
			return self::outcome( 'rate' );
		}
		$user_id = register_new_user(
			isset( $fields['user_login'] ) ? (string) $fields['user_login'] : '',
			isset( $fields['user_email'] ) ? (string) $fields['user_email'] : ''
		);
		if ( is_wp_error( $user_id ) ) {
			return self::outcome( self::error_code( $user_id ) );
		}
		if ( $plan['price'] > 0 ) {
			return self::outcome( 'registered', (int) $user_id );
		}
		$row = ARNSMESU_Memberships_Members::row_for( (int) $user_id, (int) $plan['id'], 'free' );
		if ( is_wp_error( $row ) ) {
			return self::outcome( 'registered', (int) $user_id );
		}
		ARNSMESU_Memberships_Members::start_once(
			(int) $row['id'],
			$plan,
			array(
				'source'   => 'free',
				'new_only' => true,
			)
		);
		return self::outcome( 'registered_member', (int) $user_id );
	}

	/**
	 * The answer of register().
	 *
	 * @param string $code    A key of texts().
	 * @param int    $user_id Account made (0 for none).
	 * @return array
	 */
	private static function outcome( $code, $user_id = 0 ) {
		return array(
			'code'    => $code,
			'user_id' => (int) $user_id,
		);
	}

	/**
	 * The code of an error of register_new_user() (no personal data in the address).
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	private static function error_code( WP_Error $error ) {
		$code = (string) $error->get_error_code();
		if ( in_array( $code, array( 'empty_username', 'invalid_username', 'username_exists', 'illegal_user_login' ), true ) ) {
			return 'username';
		}
		if ( in_array( $code, array( 'empty_email', 'invalid_email' ), true ) ) {
			return 'email';
		}
		return 'email_exists' === $code ? 'email_taken' : 'error';
	}

	/**
	 * The signed time of the form: when it was shown, and a keyed hash of it.
	 *
	 * @param int|null $time Unix time (now when null).
	 * @return string "<time>-<hash>".
	 */
	public static function start_token( $time = null ) {
		$time = null === $time ? time() : (int) $time;
		return $time . '-' . substr( ARNSMESU_Site_Key::hash( 'memberships-signup-started', (string) $time ), 0, 20 );
	}

	/**
	 * Whether a form is not a person's: the honeypot is filled, or the signed time is missing,
	 * forged, in the future or less than MIN_SECONDS ago.
	 *
	 * @param mixed  $trap  The honeypot field.
	 * @param string $token The signed time (start_token()).
	 * @return bool
	 */
	public static function is_spam( $trap, $token ) {
		if ( null !== $trap && ( ! is_scalar( $trap ) || '' !== trim( (string) $trap ) ) ) {
			return true;
		}
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{9,11})-[a-f0-9]{20}$/D', $token, $match ) ) {
			return true;
		}
		$time = (int) $match[1];
		if ( ! hash_equals( self::start_token( $time ), $token ) ) {
			return true;
		}
		return time() - $time < self::MIN_SECONDS;
	}

	/**
	 * Counts a sign-up of the visitor's address: false when the address reached its limit.
	 *
	 * @return bool
	 */
	private static function take_attempt() {
		$hash  = self::ip_hash();
		$limit = 'shared' === $hash ? self::RATE_LIMIT * self::SHARED_FACTOR : self::RATE_LIMIT;
		$key   = self::RATE_PREFIX . $hash;
		$now   = time();
		$count = get_transient( $key );
		$count = is_array( $count ) && isset( $count['n'], $count['until'] ) && (int) $count['until'] > $now ? $count : array(
			'n'     => 0,
			'until' => $now + self::RATE_WINDOW,
		);
		if ( (int) $count['n'] >= $limit ) {
			return false;
		}
		$count['n'] = (int) $count['n'] + 1;
		set_transient( $key, $count, max( 1, (int) $count['until'] - $now ) );
		return true;
	}

	/**
	 * A keyed hash of the visitor's address (an IPv6 address by its /64 network), never the
	 * address; "shared" without one.
	 *
	 * @return string
	 */
	public static function ip_hash() {
		$ip = ARNSMESU_Forms::client_ip();
		if ( '' === $ip ) {
			return 'shared';
		}
		return substr( ARNSMESU_Site_Key::hash( 'memberships-address', ARNSMESU_Forms::rate_network( $ip ) ), 0, 32 );
	}

	/* Joining ------------------------------------------------------------------------------------ */

	/**
	 * admin-post: the join button (see the class comment).
	 *
	 * @return void
	 */
	public static function handle_join() {
		$plan_id = isset( $_POST['plan'] ) ? absint( wp_unslash( $_POST['plan'] ) ) : 0;
		$back    = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
		$back    = wp_validate_redirect( $back, home_url( '/' ) );
		if ( ! $plan_id || ! isset( $_POST['_arnsmesu_ms_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arnsmesu_ms_nonce'] ) ), self::ACTION_JOIN . '_' . $plan_id ) ) {
			wp_die( esc_html__( 'The link has expired. Please go back and try again.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $back ) );
			exit;
		}
		$result = self::join( get_current_user_id(), $plan_id );
		if ( is_array( $result ) && isset( $result['url'] ) ) {
			wp_safe_redirect( $result['url'] );
			exit;
		}
		wp_safe_redirect( add_query_arg( self::ARG, is_string( $result ) ? $result : 'error', $back ) );
		exit;
	}

	/**
	 * Joins the plan for an account (see the class comment).
	 *
	 * @param int $user_id Account.
	 * @param int $plan_id Plan.
	 * @return string|array A code of texts() (joined, already, closed, store, error), or array( 'url' => checkout address ).
	 */
	public static function join( $user_id, $plan_id ) {
		$plan = ARNSMESU_Memberships_Plans::get( ARNSMESU_Memberships_Plans::original_id( $plan_id ) );
		if ( ! ARNSMESU_Memberships_Plans::sellable( $plan ) || ! ARNSMESU_Memberships::is_on() ) {
			return 'closed';
		}
		$row    = ARNSMESU_Memberships_Members::find( $user_id, (int) $plan['id'] );
		$member = $row && ARNSMESU_Memberships_Members::gives_access( $row );
		if ( ! $plan['open'] && ! $member ) {
			return 'closed';
		}
		$row = $row ? $row : ARNSMESU_Memberships_Members::row_for( $user_id, (int) $plan['id'] );
		if ( is_wp_error( $row ) ) {
			return 'error';
		}
		if ( $plan['price'] <= 0 ) {
			if ( $member ) {
				return 'already';
			}
			$started = ARNSMESU_Memberships_Members::start_once(
				(int) $row['id'],
				$plan,
				array(
					'source'   => 'free',
					'new_only' => true,
				)
			);
			if ( $started ) {
				return 'joined';
			}
			// Another request started it a moment ago.
			$fresh = ARNSMESU_Memberships_Members::get( (int) $row['id'], true );
			return $fresh && ARNSMESU_Memberships_Members::gives_access( $fresh ) ? 'already' : 'error';
		}
		if ( $member && '' === $row['expires_utc'] ) {
			return 'already';
		}
		if ( ! ARNSMESU_Memberships_Payments::ready() ) {
			return 'store';
		}
		$url = ARNSMESU_Payments::purchase_url( ARNSMESU_Memberships_Payments::KIND, (int) $row['id'] );
		return '' !== $url ? array( 'url' => $url ) : 'store';
	}

	/**
	 * The address of the page the sign-up is on, for the forms' way back (the sign-up page of the
	 * settings, else the home page).
	 *
	 * @return string
	 */
	private static function current_url() {
		$url = is_singular() ? get_permalink( get_queried_object_id() ) : '';
		if ( ! $url ) {
			$url = ARNSMESU_Memberships::join_url();
		}
		return '' !== (string) $url ? (string) $url : home_url( '/' );
	}
}
