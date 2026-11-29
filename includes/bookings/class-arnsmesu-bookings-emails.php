<?php
/**
 * Bookings: confirmation, request and cancellation e-mails (plain text, wp_mail).
 *
 * Sent only when the write context says notify (an import never notifies). A
 * confirmation goes once per place, when its booking is confirmed (at once, or
 * when its payment or staff confirm it later; a seat that waits for its payment
 * in a confirmed session gets it when the payment arrives, the engine's
 * arnsmesu_bookings_place_confirmed event, never before), and carries a fresh
 * management link (ARNSMESU_Bookings_Manage). With private messages on, no
 * service name is written: date, time and the link only. Every message is
 * logged without its text or address (messages table); a log row expires with
 * the retention period, counted from the end of the appointment.
 *
 * The client's name greets only as plain text: a name that looks like a link
 * or an address, or is longer than NAME_LENGTH, is left out of the greeting.
 *
 * A stay or a rental (ARNSMESU_Bookings_Stay::summary(), 4.0.0-d) is told as a
 * booking: its messages name the unit and the plan, the check-in and check-out
 * dates and times (a rental: pickup and return), the nights or days, the
 * guests and the total. While the site takes stays as requests, a request gets
 * a "request received" e-mail with the time its dates are held until and a
 * link to withdraw it; staff's answer is the confirmation ("your request is
 * accepted"), or an e-mail saying the request could not be accepted, with the
 * reason staff wrote (the engine's arnsmesu_bookings_request_declined) or
 * because its hold ran out (arnsmesu_bookings_request_expired).
 *
 * A transfer (ARNSMESU_Bookings_Transfer::summary(), 4.0.0-d2) is told as a
 * booking too: the route, the pickup date and time, the passengers and the
 * total (a group's request: the price follows from the office; its acceptance
 * with the price is confirmed with that total and, while the site takes
 * bookings, a payment link, ARNSMESU_Bookings_Transfer_Front::pay_link()). A
 * place of several people in a group session says how many. A tour
 * (ARNSMESU_Bookings_Rest::kind()) is told as a booking in its confirmation
 * and cancellation (booking()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Emails {

	/** Longest first name a greeting writes, in characters. */
	const NAME_LENGTH = 40;

	/** @var bool Leave service names out of messages. */
	private static $private = false;

	/** @var int Days a message log row is kept after the appointment ends (0: no expiry). */
	private static $retention_days = 0;

	/** @var array<int,array|null> Stays and trips of the places messaged in this request (summary() or null). */
	private static $stays = array();

	/**
	 * Hooks the e-mails.
	 *
	 * @param array $settings Module settings (ARNSMESU_Bookings::settings()).
	 */
	public static function init( array $settings ) {
		self::$private        = ! empty( $settings['private_messages'] );
		self::$retention_days = isset( $settings['retention_days'] ) ? max( 0, (int) $settings['retention_days'] ) : 0;
		add_action( 'arnsmesu_bookings_booked', array( __CLASS__, 'on_booked' ), 20, 3 );
		add_action( 'arnsmesu_bookings_joined', array( __CLASS__, 'on_booked' ), 20, 3 );
		// A seat that waited for its payment in a confirmed session was paid.
		add_action( 'arnsmesu_bookings_place_confirmed', array( __CLASS__, 'on_booked' ), 20, 3 );
		add_action( 'arnsmesu_bookings_status_changed', array( __CLASS__, 'on_status' ), 20, 4 );
		add_action( 'arnsmesu_bookings_cancelled', array( __CLASS__, 'on_cancelled' ), 20, 3 );
		add_action( 'arnsmesu_bookings_request_declined', array( __CLASS__, 'on_request_declined' ), 20, 4 );
		add_action( 'arnsmesu_bookings_request_expired', array( __CLASS__, 'on_request_expired' ), 20, 3 );
	}

	/**
	 * A place was booked: confirmed bookings are confirmed by e-mail at once, a
	 * stay request gets the "request received" e-mail.
	 *
	 * @param int   $booking_id  Booking.
	 * @param int   $attendee_id Attendee.
	 * @param array $context     Write context.
	 */
	public static function on_booked( $booking_id, $attendee_id, $context ) {
		if ( empty( $context['notify'] ) ) {
			return;
		}
		$place = self::place( $attendee_id );
		if ( null === $place ) {
			return;
		}
		if ( 'confirmed' === $place['booking_status'] ) {
			self::confirmation( $place );
		} elseif ( 'pending' === $place['booking_status'] && 1 === (int) $place['request'] ) {
			self::request_received( $place );
		}
	}

	/**
	 * Staff declined a stay request: the guest is told, with staff's reason, and asked to try other dates.
	 *
	 * @param int    $booking_id  Booking.
	 * @param int    $attendee_id Attendee.
	 * @param string $reason      Reason staff wrote ('' for none).
	 * @param array  $context     Write context.
	 */
	public static function on_request_declined( $booking_id, $attendee_id, $reason, $context ) {
		if ( empty( $context['notify'] ) ) {
			return;
		}
		$place = self::place( $attendee_id );
		if ( null === $place || '' === $place['email'] ) {
			return;
		}
		$opening = array( __( 'Thank you for asking. We are sorry: we cannot accept your request for these dates.', 'arn-smart-site-utilities-for-elementor' ) );
		if ( '' !== trim( (string) $reason ) ) {
			/* translators: %s: the reason the office wrote. */
			$opening[] = sprintf( __( 'Message from the office: %s', 'arn-smart-site-utilities-for-elementor' ), trim( (string) $reason ) );
		}
		$opening[] = __( 'You are welcome to try other dates on our website, or contact us.', 'arn-smart-site-utilities-for-elementor' );
		$site      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		self::compose( $place, 'request_declined', sprintf( __( '[%s] About your request', 'arn-smart-site-utilities-for-elementor' ), $site ), $opening, '', '' );
	}

	/**
	 * A stay request's hold ran out before staff answered: the guest is asked to try other dates.
	 *
	 * @param int   $booking_id  Booking.
	 * @param int   $attendee_id Attendee.
	 * @param array $context     Write context.
	 */
	public static function on_request_expired( $booking_id, $attendee_id, $context ) {
		if ( empty( $context['notify'] ) ) {
			return;
		}
		$place = self::place( $attendee_id );
		if ( null === $place || '' === $place['email'] ) {
			return;
		}
		$opening = array(
			__( 'We could not confirm your request for these dates in time, so the dates are free again.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'You are welcome to try other dates on our website, or contact us.', 'arn-smart-site-utilities-for-elementor' ),
		);
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		self::compose( $place, 'request_expired', sprintf( __( '[%s] About your request', 'arn-smart-site-utilities-for-elementor' ), $site ), $opening, '', '' );
	}

	/**
	 * A booking changed status: on confirmation every place that has not had its e-mail gets one.
	 *
	 * @param int    $booking_id Booking.
	 * @param string $from       Old status.
	 * @param string $to         New status.
	 * @param array  $context    Write context.
	 */
	public static function on_status( $booking_id, $from, $to, $context ) {
		global $wpdb;
		if ( empty( $context['notify'] ) || 'confirmed' !== $to ) {
			return;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE booking_id = %d AND status = %s', ARNSMESU_Bookings_Schema::table( 'attendees' ), (int) $booking_id, 'booked' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( (array) $ids as $id ) {
			$place = self::place( (int) $id );
			if ( null !== $place ) {
				self::confirmation( $place );
			}
		}
	}

	/**
	 * A place was cancelled.
	 *
	 * @param int   $booking_id  Booking.
	 * @param int   $attendee_id Attendee.
	 * @param array $context     Write context.
	 */
	public static function on_cancelled( $booking_id, $attendee_id, $context ) {
		if ( empty( $context['notify'] ) ) {
			return;
		}
		$place = self::place( $attendee_id );
		if ( null === $place || '' === $place['email'] ) {
			return;
		}
		$booking = self::booking( $place );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines   = array(
			self::greeting( $place ),
			'',
			$booking ? __( 'Your booking has been cancelled.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Your appointment has been cancelled.', 'arn-smart-site-utilities-for-elementor' ),
			'',
		);
		$lines   = array_merge( $lines, self::details( $place ), array( '', $site ) );
		$subject = $booking
			/* translators: %s: site name. */
			? sprintf( __( '[%s] Your booking is cancelled', 'arn-smart-site-utilities-for-elementor' ), $site )
			/* translators: %s: site name. */
			: sprintf( __( '[%s] Your appointment is cancelled', 'arn-smart-site-utilities-for-elementor' ), $site );
		self::send( $place, 'cancellation', $subject, $lines );
	}

	/**
	 * Sends the confirmation of a place once; a seat that waits for its payment waits for it.
	 *
	 * @param array $place Place from place().
	 */
	private static function confirmation( array $place ) {
		global $wpdb;
		if ( '' === $place['email'] || 'pending' === $place['pay_state'] ) {
			return;
		}
		$sent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE attendee_id = %d AND template = %s AND status = %s', ARNSMESU_Bookings_Schema::table( 'messages' ), (int) $place['id'], 'confirmation', 'sent' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $sent ) {
			return;
		}
		$booking = self::booking( $place );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( $booking && 1 === (int) $place['request'] ) {
			$opening = __( 'Good news: your request is accepted and your booking is confirmed.', 'arn-smart-site-utilities-for-elementor' );
			/* translators: %s: site name. */
			$subject = sprintf( __( '[%s] Your request is accepted', 'arn-smart-site-utilities-for-elementor' ), $site );
		} elseif ( $booking ) {
			$opening = __( 'Thank you for booking with us. Your booking is confirmed.', 'arn-smart-site-utilities-for-elementor' );
			/* translators: %s: site name. */
			$subject = sprintf( __( '[%s] Your booking is confirmed', 'arn-smart-site-utilities-for-elementor' ), $site );
		} else {
			$opening = __( 'Your appointment is confirmed.', 'arn-smart-site-utilities-for-elementor' );
			/* translators: %s: site name. */
			$subject = sprintf( __( '[%s] Your appointment is confirmed', 'arn-smart-site-utilities-for-elementor' ), $site );
		}
		$lines  = array(
			self::greeting( $place ),
			'',
			$opening,
			'',
		);
		$manage = ARNSMESU_Bookings_Manage::new_link( (int) $place['id'] );
		// A group's transfer the office priced on accepting its request is paid by its own link (4.0.0-d2).
		$pay    = ARNSMESU_Bookings_Transfer_Front::pay_link( (int) $place['id'], $manage );
		$lines  = array_merge(
			$lines,
			self::details( $place ),
			'' === $pay ? array() : array( '', __( 'Pay for your transfer here:', 'arn-smart-site-utilities-for-elementor' ), $pay ),
			array(
				'',
				$booking ? __( 'See or cancel your booking:', 'arn-smart-site-utilities-for-elementor' ) : __( 'See or cancel your appointment:', 'arn-smart-site-utilities-for-elementor' ),
				$manage,
				'',
				$site,
			)
		);
		self::send( $place, 'confirmation', $subject, $lines );
	}

	/**
	 * Sends the "request received" e-mail of a stay request: not a confirmation; the dates are held until staff answer.
	 *
	 * @param array $place Place from place().
	 */
	private static function request_received( array $place ) {
		if ( '' === $place['email'] ) {
			return;
		}
		$opening = array( __( 'Thank you for your request. Nothing is booked or charged yet: we will answer by e-mail.', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! empty( $place['hold_until_utc'] ) ) {
			$zone = ARNSMESU_Bookings_Time::zone( (string) $place['timezone'] );
			/* translators: %s: date and time until which the requested dates are held. */
			$opening[] = sprintf( __( 'The dates are held for you until %s.', 'arn-smart-site-utilities-for-elementor' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $place['hold_until_utc'] . ' UTC' ), null === $zone ? wp_timezone() : $zone ) );
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		self::compose( $place, 'request', sprintf( __( '[%s] We have received your request', 'arn-smart-site-utilities-for-elementor' ), $site ), $opening, __( 'See or withdraw your request:', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Manage::new_link( (int) $place['id'] ) );
	}

	/**
	 * Sends a message made of the greeting, its opening lines, the place's details and, when given, a management link.
	 *
	 * @param array    $place      Place from place().
	 * @param string   $template   Message kind.
	 * @param string   $subject    Subject.
	 * @param string[] $opening    Lines after the greeting.
	 * @param string   $link_label Line before the link.
	 * @param string   $link       Management link ('' for none).
	 * @return bool Whether wp_mail() took the message.
	 */
	private static function compose( array $place, $template, $subject, array $opening, $link_label, $link ) {
		$lines = array_merge( array( self::greeting( $place ), '' ), $opening, array( '' ), self::details( $place ) );
		if ( '' !== $link ) {
			$lines = array_merge( $lines, array( '', $link_label, $link ) );
		}
		$lines[] = '';
		$lines[] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return self::send( $place, $template, $subject, $lines );
	}

	/**
	 * First line of a message.
	 *
	 * @param array $place Place.
	 * @return string
	 */
	private static function greeting( array $place ) {
		$name = self::plain_name( (string) $place['first_name'] );
		if ( '' === $name ) {
			return __( 'Hello,', 'arn-smart-site-utilities-for-elementor' );
		}
		/* translators: %s: client's first name. */
		return sprintf( __( 'Hello %s,', 'arn-smart-site-utilities-for-elementor' ), $name );
	}

	/**
	 * A name as a greeting may write it: letters (any script), spaces, apostrophes,
	 * hyphens and a dot that ends a word, up to NAME_LENGTH characters. Anything
	 * else (a link, an address, markup, a long text a visitor typed into the
	 * name field) gives '' and the greeting leaves the name out.
	 *
	 * @param string $name First name.
	 * @return string
	 */
	public static function plain_name( $name ) {
		$name = trim( $name );
		if ( '' === $name || mb_strlen( $name ) > self::NAME_LENGTH ) {
			return '';
		}
		if ( ! preg_match( '/^\p{L}[\p{L}\p{M}\' \x{2019}.\-]*$/u', $name ) || preg_match( '/\.(?!\s|$)/u', $name ) ) {
			return '';
		}
		return $name;
	}

	/**
	 * Lines that describe a place.
	 *
	 * @param array $place Place.
	 * @return string[]
	 */
	private static function details( array $place ) {
		$stay = self::stay( $place );
		if ( null !== $stay ) {
			return self::stay_details( $stay );
		}
		$lines = array();
		if ( ! self::$private && '' !== (string) $place['service'] ) {
			/* translators: %s: service name. */
			$lines[] = sprintf( __( 'Service: %s', 'arn-smart-site-utilities-for-elementor' ), $place['service'] );
		}
		/* translators: 1: date and time, 2: time zone. */
		$lines[] = sprintf( __( 'When: %1$s (%2$s)', 'arn-smart-site-utilities-for-elementor' ), mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $place['start_local'] ), $place['timezone'] );
		if ( isset( $place['seats'] ) && (int) $place['seats'] > 1 ) {
			/* translators: %d: number of people of the booking. */
			$lines[] = sprintf( _n( 'People: %d', 'People: %d', (int) $place['seats'], 'arn-smart-site-utilities-for-elementor' ), (int) $place['seats'] );
		}
		return $lines;
	}

	/**
	 * The stay, rental or transfer of a place, read once per request.
	 *
	 * @param array $place Place.
	 * @return array|null ARNSMESU_Bookings_Stay::summary(), or a trip's ARNSMESU_Bookings_Transfer::summary(); null for an appointment.
	 */
	private static function stay( array $place ) {
		$id = (int) $place['id'];
		if ( ! array_key_exists( $id, self::$stays ) ) {
			$summary            = ARNSMESU_Bookings_Stay::summary( $id );
			self::$stays[ $id ] = null === $summary ? ARNSMESU_Bookings_Transfer::summary( $id ) : $summary;
		}
		return self::$stays[ $id ];
	}

	/**
	 * Whether a place's messages speak of a booking rather than an appointment: a stay,
	 * a rental, a transfer or a tour (ARNSMESU_Bookings_Rest::kind()). The visitor's page
	 * (ARNSMESU_Bookings_Manage) uses it too.
	 *
	 * @param array $place Place from place() (id and service_id).
	 * @return bool
	 */
	public static function booking( array $place ) {
		if ( null !== self::stay( $place ) ) {
			return true;
		}
		$service = empty( $place['service_id'] ) ? null : ARNSMESU_Bookings_Catalog::service( (int) $place['service_id'] );
		return null !== $service && 'tour' === ARNSMESU_Bookings_Rest::kind( $service );
	}

	/**
	 * Lines that describe a stay or a rental: the unit and the plan, the dates and
	 * times, the nights or days, the guests and the total (a transfer: trip_details()).
	 *
	 * @param array $stay ARNSMESU_Bookings_Stay::summary() or ARNSMESU_Bookings_Transfer::summary().
	 * @return string[]
	 */
	private static function stay_details( array $stay ) {
		if ( ARNSMESU_Bookings_Transfer::UNIT === $stay['unit'] ) {
			return self::trip_details( $stay );
		}
		$night = 'night' === $stay['unit'];
		$what  = '' !== $stay['resource'] && $stay['resource'] !== $stay['service'] ? $stay['resource'] . ' – ' . $stay['service'] : $stay['service'];
		$date  = static function ( $moment ) {
			return mysql2date( get_option( 'date_format' ), $moment . ':00' );
		};
		$clock = static function ( $moment ) {
			return mysql2date( get_option( 'time_format' ), $moment . ':00' );
		};
		$lines = array();
		if ( ! self::$private && '' !== $what ) {
			/* translators: %s: unit (room type, vehicle) and its rate plan. */
			$lines[] = sprintf( __( 'Unit: %s', 'arn-smart-site-utilities-for-elementor' ), $what );
		}
		if ( '' !== $stay['unit_label'] ) {
			/* translators: %s: the room or unit given (room 204). */
			$lines[] = sprintf( __( 'Room or unit: %s', 'arn-smart-site-utilities-for-elementor' ), $stay['unit_label'] );
		}
		if ( $night ) {
			/* translators: 1: check-in date, 2: check-in time. */
			$lines[] = sprintf( __( 'Check-in: %1$s from %2$s', 'arn-smart-site-utilities-for-elementor' ), $date( $stay['checkin'] ), $clock( $stay['checkin'] ) );
			/* translators: 1: check-out date, 2: check-out time. */
			$lines[] = sprintf( __( 'Check-out: %1$s by %2$s', 'arn-smart-site-utilities-for-elementor' ), $date( $stay['checkout'] ), $clock( $stay['checkout'] ) );
			/* translators: %d: number of nights. */
			$lines[] = sprintf( _n( 'Length: %d night', 'Length: %d nights', $stay['count'], 'arn-smart-site-utilities-for-elementor' ), $stay['count'] );
		} else {
			/* translators: 1: pickup date, 2: pickup time. */
			$lines[] = sprintf( __( 'Pickup: %1$s at %2$s', 'arn-smart-site-utilities-for-elementor' ), $date( $stay['checkin'] ), $clock( $stay['checkin'] ) );
			/* translators: 1: return date, 2: return time. */
			$lines[] = sprintf( __( 'Return: %1$s by %2$s', 'arn-smart-site-utilities-for-elementor' ), $date( $stay['checkout'] ), $clock( $stay['checkout'] ) );
			/* translators: %d: number of rental days. */
			$lines[] = sprintf( _n( 'Length: %d day', 'Length: %d days', $stay['count'], 'arn-smart-site-utilities-for-elementor' ), $stay['count'] );
		}
		/* translators: %d: number of adults. */
		$guests = sprintf( _n( '%d adult', '%d adults', $stay['adults'], 'arn-smart-site-utilities-for-elementor' ), $stay['adults'] );
		if ( $stay['children'] ) {
			/* translators: 1: number of adults (text), 2: number of children. */
			$guests = sprintf( _n( '%1$s, %2$d child', '%1$s, %2$d children', $stay['children'], 'arn-smart-site-utilities-for-elementor' ), $guests, $stay['children'] );
		}
		/* translators: %s: adults and children. */
		$lines[] = sprintf( __( 'Guests: %s', 'arn-smart-site-utilities-for-elementor' ), $guests );
		/* translators: %s: total price of the stay. */
		$lines[] = sprintf( __( 'Total: %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Stay_Rest::money( $stay['total'] ) );
		return $lines;
	}

	/**
	 * Lines that describe a transfer: the route, the vehicle, the pickup date and
	 * time, the passengers and the total (a group's request has no price yet).
	 *
	 * @param array $trip ARNSMESU_Bookings_Transfer::summary().
	 * @return string[]
	 */
	private static function trip_details( array $trip ) {
		$lines = array();
		if ( ! self::$private ) {
			/* translators: 1: where the transfer starts, 2: where it ends. */
			$lines[] = sprintf( __( 'Route: %1$s → %2$s', 'arn-smart-site-utilities-for-elementor' ), $trip['from'], $trip['to'] );
			if ( '' !== $trip['resource'] ) {
				/* translators: %s: vehicle (sedan, van). */
				$lines[] = sprintf( __( 'Vehicle: %s', 'arn-smart-site-utilities-for-elementor' ), $trip['resource'] );
			}
		}
		/* translators: 1: pickup date, 2: pickup time. */
		$lines[] = sprintf( __( 'Pickup: %1$s at %2$s', 'arn-smart-site-utilities-for-elementor' ), mysql2date( get_option( 'date_format' ), $trip['pickup'] . ':00' ), mysql2date( get_option( 'time_format' ), $trip['pickup'] . ':00' ) );
		/* translators: %d: number of passengers. */
		$lines[] = sprintf( _n( 'Passengers: %d', 'Passengers: %d', $trip['people'], 'arn-smart-site-utilities-for-elementor' ), $trip['people'] );
		$lines[] = $trip['group']
			? __( 'Price: we will send it with our answer.', 'arn-smart-site-utilities-for-elementor' )
			/* translators: %s: total price of the transfer. */
			: sprintf( __( 'Total: %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Stay_Rest::money( $trip['total'] ) );
		return $lines;
	}

	/**
	 * Sends one message and logs it without its text or address.
	 *
	 * @param array    $place    Place.
	 * @param string   $template Message kind.
	 * @param string   $subject  Subject.
	 * @param string[] $lines    Body lines.
	 * @return bool Whether wp_mail() took the message.
	 */
	private static function send( array $place, $template, $subject, array $lines ) {
		global $wpdb;
		$sent    = wp_mail( $place['email'], $subject, implode( "\n", $lines ) );
		$now     = time();
		$expires = null;
		if ( self::$retention_days > 0 ) {
			$end     = max( $now, (int) strtotime( $place['end_utc'] . ' UTC' ) );
			$expires = gmdate( 'Y-m-d H:i:s', $end + self::$retention_days * DAY_IN_SECONDS );
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'messages' ),
			array(
				'attendee_id' => (int) $place['id'],
				'channel'     => 'email',
				'template'    => $template,
				'provider'    => 'wp_mail',
				'status'      => $sent ? 'sent' : 'failed',
				'sent_gmt'    => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_gmt' => $expires,
			)
		);
		return (bool) $sent;
	}

	/**
	 * A place with what its messages need.
	 *
	 * @param int $attendee_id Attendee.
	 * @return array|null
	 */
	private static function place( $attendee_id ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT a.id, a.booking_id, a.status, a.pay_state, a.seats, b.service_id, b.status AS booking_status, b.request, b.hold_until_utc, b.start_utc, b.end_utc, b.start_local, b.timezone, s.name AS service,
				COALESCE( c.email, '' ) AS email, COALESCE( c.first_name, '' ) AS first_name
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id LEFT JOIN %i c ON c.id = a.client_id WHERE a.id = %d",
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				ARNSMESU_Bookings_Schema::table( 'clients' ),
				(int) $attendee_id
			),
			ARRAY_A
		);
		return $row ? $row : null;
	}
}
