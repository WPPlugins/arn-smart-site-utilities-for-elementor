<?php
/**
 * Setup wizard demos (VDX-F-072 b): the site owner's own company details in place of the demo's.
 *
 * A demo's data names a made-up company: its phone numbers (+1 555 01xx), e-mail addresses,
 * street address, map position and opening hours, in its "company" block and again in the texts
 * of its pages, menus and records ("Call +1 555 0174", a contact card, a "Call" menu item).
 * apply() puts the details of Company Data there instead (details(): the company step of the
 * wizard writes them before the demo steps run), before any step uses the data
 * (ARNSMESU_Setup_Demo::context()):
 *
 *   - the company's own phone, WhatsApp, e-mail and address become the owner's; a value the
 *     owner has not given is left out, so "Call" buttons, the phone menu item, the map link and
 *     a contact card's phone are not made with a made-up number or place;
 *   - the further numbers, addresses and e-mails of the demo company (a second office, an
 *     appointments line, a contact person) are left out where a field holds them alone, and
 *     become the owner's phone, e-mail or address inside a sentence ("[your phone number]"
 *     and the like without one);
 *   - the opening hours of a contact card become the owner's when Company Data has them (the
 *     ARN Business Hours of the pages shows Company Data's anyway); the demo's map position and
 *     the way there go, a map link follows the owner's address or map address.
 *
 * notes() gives the lines the pages step adds for what was left out. hours_rows() gives the
 * opening hours as days and times for a step that works with them (the ordering hours of Menu
 * & Orders): the demo's rows, or the owner's text when it reads as days and times.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Company {

	/** Company keys of a demo whose value is a phone number (also "phone_<line>"). */
	const PHONE_KEYS = array( 'phone', 'number', 'whatsapp' );

	/** OpenStreetMap search of an address, for the map link of an owner without a map address. */
	const MAP_SEARCH = 'https://www.openstreetmap.org/search?query=%s';

	/** Day names of the owner's working hours (English, as Company Data shows them), ISO weekdays. */
	const DAY_WORDS = array(
		'mon'       => 1,
		'monday'    => 1,
		'tue'       => 2,
		'tues'      => 2,
		'tuesday'   => 2,
		'wed'       => 3,
		'wednesday' => 3,
		'thu'       => 4,
		'thur'      => 4,
		'thurs'     => 4,
		'thursday'  => 4,
		'fri'       => 5,
		'friday'    => 5,
		'sat'       => 6,
		'saturday'  => 6,
		'sun'       => 7,
		'sunday'    => 7,
	);

	/** The other words of the working hours and what they are: all days, closed, "to", "and". */
	const HOUR_WORDS = array(
		'daily'   => 'daily',
		'closed'  => 'closed',
		'to'      => 'range',
		'through' => 'range',
		'thru'    => 'range',
		'till'    => 'range',
		'until'   => 'range',
		'and'     => 'sep',
	);

	/** The days of the rows of hours_rows(), as the demos write them. */
	const ROW_DAYS = array(
		1 => 'Mon',
		2 => 'Tue',
		3 => 'Wed',
		4 => 'Thu',
		5 => 'Fri',
		6 => 'Sat',
		7 => 'Sun',
	);

	/**
	 * The owner's company details from Company Data: phone, WhatsApp, e-mail (not the
	 * administrator's address), address, opening hours and a map address (the Company Data
	 * map URL, else a search of the address); '' for each one not given.
	 *
	 * @return array{phone:string,whatsapp:string,email:string,address:string,hours:string,map:string}
	 */
	public static function details() {
		$settings = ARNSMESU_Admin::get_settings();
		$text     = static function ( $key ) use ( $settings ) {
			return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';
		};
		$email    = $text( 'global_site_email' );
		$address  = $text( 'global_company_address' );
		$map      = esc_url_raw( $text( 'global_company_map_url' ), array( 'http', 'https' ) );
		if ( '' === $map && '' !== $address ) {
			$map = sprintf( self::MAP_SEARCH, rawurlencode( self::one_line( $address ) ) );
		}

		return array(
			'phone'    => $text( 'global_company_phone_1' ),
			'whatsapp' => $text( 'global_company_whatsapp' ),
			'email'    => is_email( $email ) && ! ARNSMESU_Setup_Wizard_Profiles::is_admin_email( $email ) ? $email : '',
			'address'  => $address,
			'hours'    => $text( 'global_company_hours' ),
			'map'      => $map,
		);
	}

	/**
	 * The install data with the owner's company details (class docblock).
	 *
	 * @param array $data Install data (a level of it).
	 * @param array $own  details().
	 * @return array
	 */
	public static function apply( array $data, array $own ) {
		$company = isset( $data['company'] ) && is_array( $data['company'] ) ? $data['company'] : array();
		$swaps   = self::swaps( $company, $own );
		foreach ( $data as $key => $value ) {
			if ( 'demo' !== $key ) {
				$data[ $key ] = self::swap( $value, $swaps );
			}
		}
		if ( ! $company ) {
			return $data;
		}
		$company             = $data['company'];
		$company['phone']    = $own['phone'];
		$company['whatsapp'] = $own['whatsapp'];
		$company['email']    = $own['email'];
		$company['address']  = $own['address'];
		$company['map']      = '' !== $own['map'] ? array( 'url' => $own['map'] ) : array();
		// The way to the demo's place leads nowhere on the owner's site.
		unset( $company['getting_here'] );
		$data['company'] = $company;

		return $data;
	}

	/**
	 * What the pages step says about the details Company Data does not have: the demo's
	 * phone and address were left out.
	 *
	 * @param array $data Install data before apply().
	 * @param array $own  details().
	 * @return string[]
	 */
	public static function notes( array $data, array $own ) {
		$company = isset( $data['company'] ) && is_array( $data['company'] ) ? $data['company'] : array();
		$notes   = array();
		if ( '' === $own['phone'] && ! empty( $company['phone'] ) ) {
			$notes[] = __( 'Company Data has no phone number, so the demo pages got no "Call" buttons or phone menu item. Add your number in ARN Utilities → Company Data and link it on the pages.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( '' === $own['address'] && ! empty( $company['address'] ) ) {
			$notes[] = __( 'Company Data has no address, so the demo pages show no address or map link. Add yours in ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' );
		}

		return $notes;
	}

	/**
	 * The opening hours of a company block as days and times: the demo's own rows, or the
	 * owner's working hours of Company Data (a text after apply()) when the whole text reads as
	 * days and times ("Mon-Fri 09:00-18:00", "Sat 10am-2pm", "Sun closed"; read_hours()).
	 *
	 * @param array $company Company block of the install data.
	 * @return array[] Rows as the demos write them: days ("Tue-Sat"), open and close ("HH:MM"), or
	 *                 days and closed; none without hours or when the owner's text is not read.
	 */
	public static function hours_rows( array $company ) {
		$hours = isset( $company['hours'] ) ? $company['hours'] : array();
		if ( is_array( $hours ) ) {
			return array_values( array_filter( $hours, 'is_array' ) );
		}

		return is_string( $hours ) ? self::read_hours( $hours ) : array();
	}

	/**
	 * The demo company's values and what takes their place, the company's own first: each
	 * array( demo value, value of a field that holds it alone, value inside a text ).
	 *
	 * @param array $company The demo's company block.
	 * @param array $own     details().
	 * @return array[]
	 */
	private static function swaps( array $company, array $own ) {
		$phone_text = '' !== $own['phone'] ? $own['phone'] : __( '[your phone number]', 'arn-smart-site-utilities-for-elementor' );
		$mail_text  = '' !== $own['email'] ? $own['email'] : __( '[your e-mail address]', 'arn-smart-site-utilities-for-elementor' );
		$place_text = '' !== $own['address'] ? self::one_line( $own['address'] ) : __( '[your address]', 'arn-smart-site-utilities-for-elementor' );
		$swaps      = array();
		$add        = static function ( $value, $field, $text ) use ( &$swaps ) {
			if ( ( is_string( $value ) && '' !== trim( $value ) ) || ( is_array( $value ) && $value ) ) {
				$swaps[] = array( is_string( $value ) ? trim( $value ) : $value, $field, $text );
			}
		};
		// A number also as a tel: address takes it (a plan link "tel:+15550188"): the owner's, or none.
		$add_phone = static function ( $value, $field, $text ) use ( $add ) {
			$add( $value, $field, $text );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$tel = '' !== $field ? 'tel:' . preg_replace( '/[^0-9+]/', '', $field ) : '';
				$add( 'tel:' . preg_replace( '/[^0-9+]/', '', $value ), $tel, $tel );
			}
		};
		// An address also as the texts that write it out with its town ("2200 Cinderfield Avenue,
		// Flagstaff, AZ 86001", the street over the town line) and as its street alone: the whole
		// text goes, never the owner's street with the demo's town.
		$add_place = static function ( $address, $field, $text ) use ( $add ) {
			foreach ( self::written( $address ) as $written ) {
				$add( $written, $field, $text );
			}
			$add( self::street( $address ), self::one_line( $field ), $text );
		};
		// The company's own details first: a further value that is the same keeps the company's.
		$add_phone( isset( $company['phone'] ) ? $company['phone'] : '', $own['phone'], $phone_text );
		$add_phone( isset( $company['whatsapp'] ) ? $company['whatsapp'] : '', '' !== $own['whatsapp'] ? $own['whatsapp'] : $own['phone'], '' !== $own['whatsapp'] ? $own['whatsapp'] : $phone_text );
		$add( isset( $company['email'] ) ? $company['email'] : '', $own['email'], $mail_text );
		if ( isset( $company['address'] ) ) {
			$add( $company['address'], $own['address'], $place_text );
			$add_place( $company['address'], $own['address'], $place_text );
		}
		if ( '' !== $own['hours'] && isset( $company['hours'] ) ) {
			$add( $company['hours'], $own['hours'], $own['hours'] );
		}
		// Every further number, e-mail and address of the demo company.
		$further = array();
		self::collect( $company, '', $further );
		foreach ( $further as $found ) {
			if ( 'phone' === $found[0] ) {
				$add_phone( $found[1], '', $phone_text );
			} elseif ( 'email' === $found[0] ) {
				$add( $found[1], '', $mail_text );
			} elseif ( 'address' === $found[0] ) {
				$add( $found[1], '', $place_text );
				$add_place( $found[1], '', $place_text );
			} else {
				$add_place( $found[1], '', $place_text );
			}
		}

		return $swaps;
	}

	/**
	 * The numbers, e-mail addresses and addresses anywhere in the demo's company block: an
	 * address is an "address" value, a place a branch that keeps its street and town as fields
	 * of its own.
	 *
	 * @param mixed  $value Part of the company block.
	 * @param string $key   Its key.
	 * @param array  $found Each array( phone|email|address|place, value ), filled.
	 * @return void
	 */
	private static function collect( $value, $key, array &$found ) {
		$key = (string) $key;
		if ( is_array( $value ) ) {
			if ( 'address' === $key ) {
				$found[] = array( 'address', $value );
				return;
			}
			if ( '' !== self::street( $value ) ) {
				$found[] = array( 'place', $value );
			}
			foreach ( $value as $child_key => $child ) {
				self::collect( $child, is_string( $child_key ) ? $child_key : $key, $found );
			}
			return;
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return;
		}
		if ( in_array( $key, self::PHONE_KEYS, true ) || 0 === strpos( $key, 'phone_' ) ) {
			$found[] = array( 'phone', $value );
		} elseif ( is_email( trim( $value ) ) ) {
			$found[] = array( 'email', $value );
		} elseif ( 'address' === $key ) {
			$found[] = array( 'address', $value );
		}
	}

	/**
	 * A part of the data with the demo company's values in their place: a field that holds
	 * a value alone (a text, or an address object) gets the field value, a longer text the
	 * text value in place of each one it names.
	 *
	 * @param mixed   $value Part of the data.
	 * @param array[] $swaps swaps().
	 * @return mixed
	 */
	private static function swap( $value, array $swaps ) {
		if ( is_array( $value ) ) {
			foreach ( $swaps as $swap ) {
				if ( is_array( $swap[0] ) && $swap[0] === $value ) {
					return $swap[1];
				}
			}
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::swap( $item, $swaps );
			}
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		foreach ( $swaps as $swap ) {
			if ( is_string( $swap[0] ) && trim( $value ) === $swap[0] ) {
				return $swap[1];
			}
		}
		foreach ( $swaps as $swap ) {
			if ( is_string( $swap[0] ) && false !== strpos( $value, $swap[0] ) ) {
				$value = str_replace( $swap[0], $swap[2], $value );
			}
		}

		return $value;
	}

	/**
	 * The street line of a demo address ("street" of an address object), '' for none.
	 *
	 * @param mixed $address Demo address.
	 * @return string
	 */
	private static function street( $address ) {
		return is_array( $address ) && isset( $address['street'] ) && is_string( $address['street'] ) ? trim( $address['street'] ) : '';
	}

	/**
	 * How the texts of a demo write out an address object with its town: the street, then
	 * the town with its region and postal code ("Flagstaff, AZ 86001") or the town alone,
	 * after a comma or on the next line. None without a street and a town.
	 *
	 * @param mixed $address Demo address (or a branch with these fields).
	 * @return string[]
	 */
	private static function written( $address ) {
		$part   = static function ( $key ) use ( $address ) {
			return is_array( $address ) && isset( $address[ $key ] ) && is_string( $address[ $key ] ) ? trim( $address[ $key ] ) : '';
		};
		$street = $part( 'street' );
		$city   = $part( 'city' );
		if ( '' === $street || '' === $city ) {
			return array();
		}
		$area  = trim( $part( 'region' ) . ' ' . $part( 'postal_code' ) );
		$towns = '' !== $area ? array( $city . ', ' . $area, $city ) : array( $city );
		$texts = array();
		foreach ( $towns as $town ) {
			$texts[] = $street . ', ' . $town;
			$texts[] = $street . "\n" . $town;
		}

		return $texts;
	}

	/**
	 * An address of several lines in one line.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	private static function one_line( $address ) {
		return implode( ', ', array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $address ) ), 'strlen' ) );
	}

	/**
	 * The owner's working hours as rows (hours_rows()), only when the whole text is days, each
	 * followed by times or "closed": "Mon-Fri 09:00-18:00", "Tue-Sat 11:30-14:30, 17:30-22:00",
	 * "Sat, Sun 10am - 2pm", "Daily 9:00-18:00; Sun closed" (a later "closed" closes the day). A
	 * day the text does not name is closed. Hours without minutes or am/pm run from earlier to
	 * later ("9-18"; "9-5" may mean 5 pm). A range past midnight opens past noon on the 24-hour
	 * clock or with am/pm ("18:00-02:00", "9pm-2am"), or closes at 0:00 or 24:00 ("10:00-24:00"):
	 * "9:00-5:00" and "11:00-1:00 am" may mean the afternoon or the evening. Anything else
	 * (another language, a note in brackets, two ranges of a day that overlap) reads as nothing.
	 *
	 * @param string $text Working hours of Company Data.
	 * @return array[]
	 */
	private static function read_hours( $text ) {
		$tokens  = self::hour_tokens( $text );
		$count   = count( $tokens );
		$days_at = static function ( $at ) use ( $tokens, $count ) {
			return $at < $count && in_array( $tokens[ $at ][0], array( 'day', 'daily' ), true );
		};
		$open    = array();
		$at      = 0;
		while ( $at < $count ) {
			// The days: "Mon", "Mon-Fri", "Mon to Fri", "Sat, Sun", "daily".
			$days = array();
			while ( $days_at( $at ) ) {
				if ( 'daily' === $tokens[ $at ][0] ) {
					$days = array_merge( $days, array_keys( self::ROW_DAYS ) );
					++$at;
				} else {
					$day = $tokens[ $at ][1];
					$to  = $day;
					if ( $at + 2 < $count && 'range' === $tokens[ $at + 1 ][0] && 'day' === $tokens[ $at + 2 ][0] ) {
						$to  = $tokens[ $at + 2 ][1];
						$at += 2;
					}
					++$at;
					$days[] = $day;
					while ( $day !== $to ) {
						$day    = $day % 7 + 1;
						$days[] = $day;
					}
				}
				if ( $at < $count && 'sep' === $tokens[ $at ][0] && $days_at( $at + 1 ) ) {
					++$at;
				}
			}
			if ( ! $days ) {
				return array();
			}
			$days = array_unique( $days );
			// "Mon: 09:00-18:00", "Sun - closed".
			if ( $at + 1 < $count && ( 'sep' === $tokens[ $at ][0] || ( 'range' === $tokens[ $at ][0] && 'closed' === $tokens[ $at + 1 ][0] ) ) ) {
				++$at;
			}
			if ( $at < $count && 'closed' === $tokens[ $at ][0] ) {
				foreach ( $days as $day ) {
					$open[ $day ] = array();
				}
				++$at;
			} else {
				$ranges = 0;
				while ( $at + 2 < $count && 'time' === $tokens[ $at ][0] && 'range' === $tokens[ $at + 1 ][0] && 'time' === $tokens[ $at + 2 ][0] ) {
					$from = $tokens[ $at ][1];
					$to   = $tokens[ $at + 2 ][1];
					// Past midnight, an opening of 1-12 without am/pm may be in the evening
					// ("11:30-9:30"), unless the close is 0:00 or 24:00 of the 24-hour clock.
					$unclear = $from['bare'] || $to['bare'] || ( null !== $from['plain'] && $from['plain'] >= 1 && $from['plain'] <= 12 && ! in_array( $to['plain'], array( 0, 24 ), true ) );
					if ( $from['at'] === $to['at'] || ( $unclear && $to['at'] < $from['at'] ) ) {
						return array();
					}
					// A range past midnight ends, for this day, at midnight.
					$end = $to['at'] > $from['at'] ? $to['at'] : 1440;
					foreach ( $days as $day ) {
						foreach ( isset( $open[ $day ] ) ? $open[ $day ] : array() as $range ) {
							if ( $from['at'] < $range[2] && $range[0] < $end ) {
								return array();
							}
						}
						$open[ $day ][] = array( $from['at'], $to['at'], $end );
					}
					$at += 3;
					++$ranges;
					// "11:30-14:30, 17:30-22:00".
					if ( $at + 1 < $count && 'sep' === $tokens[ $at ][0] && 'time' === $tokens[ $at + 1 ][0] ) {
						++$at;
					}
				}
				if ( ! $ranges ) {
					return array();
				}
			}
			// A separator before the next days, or at the end.
			if ( $at < $count && 'sep' === $tokens[ $at ][0] && ( $at + 1 === $count || $days_at( $at + 1 ) ) ) {
				++$at;
			}
		}

		$rows   = array();
		$opened = false;
		foreach ( self::ROW_DAYS as $day => $name ) {
			if ( ! isset( $open[ $day ] ) ) {
				continue;
			}
			if ( ! $open[ $day ] ) {
				$rows[] = array(
					'days'   => $name,
					'closed' => true,
				);
				continue;
			}
			usort(
				$open[ $day ],
				static function ( $a, $b ) {
					return $a[0] - $b[0];
				}
			);
			foreach ( $open[ $day ] as $range ) {
				$rows[] = array(
					'days'  => $name,
					'open'  => self::clock( $range[0] ),
					'close' => self::clock( $range[1] ),
				);
			}
			$opened = true;
		}

		return $opened ? $rows : array();
	}

	/**
	 * The parts of a text of working hours (read_hours()): day names, "daily", "closed", the
	 * signs between days or times ("-", "to"; ",", ";", "and") and times of day; none when a
	 * part of the text is something else.
	 *
	 * @param string $text Working hours.
	 * @return array[] Each array( kind, value ): day (ISO weekday), daily, closed, range, sep, or
	 *                 time ("at" minutes since midnight, "bare" without minutes and am/pm,
	 *                 "plain" the hour as written without am/pm, else null).
	 */
	private static function hour_tokens( $text ) {
		// One spelling for dashes, the spaces of copied times, "a.m." and "every day".
		$text   = str_replace( array( "\u{2013}", "\u{2014}", "\u{00a0}", "\u{202f}" ), array( '-', '-', ' ', ' ' ), strtolower( trim( (string) $text ) ) );
		$text   = preg_replace( array( '/(?<![a-z])([ap])\.m\b\.?/', '/\bevery\s+day\b/' ), array( '$1m', 'daily' ), $text );
		$tokens = array();
		$offset = 0;
		$length = strlen( $text );
		while ( $offset < $length ) {
			if ( 1 !== preg_match( '/\G[\s.]*(?:(\d{1,2})(?:[:.](\d{2}))?(?:\s*([ap]m))?\b|([a-z]+)|([-,;&\/:]))[\s.]*/', $text, $match, 0, $offset ) ) {
				return array();
			}
			$offset += strlen( $match[0] );
			if ( isset( $match[1] ) && '' !== $match[1] ) {
				$hour    = (int) $match[1];
				$minutes = isset( $match[2] ) && '' !== $match[2] ? (int) $match[2] : 0;
				$half    = isset( $match[3] ) ? $match[3] : '';
				// 1-12 with am/pm, 0-24 without (24 only as 24:00, the end of the day).
				if ( $minutes > 59 || ( '' !== $half ? $hour < 1 || $hour > 12 : $hour > 24 || ( 24 === $hour && $minutes ) ) ) {
					return array();
				}
				if ( '' !== $half ) {
					$hour = $hour % 12 + ( 'pm' === $half ? 12 : 0 );
				}
				$tokens[] = array(
					'time',
					array(
						'at'    => ( $hour * 60 + $minutes ) % 1440,
						'bare'  => '' === $half && ( ! isset( $match[2] ) || '' === $match[2] ),
						'plain' => '' === $half ? $hour : null,
					),
				);
			} elseif ( isset( $match[4] ) && '' !== $match[4] ) {
				if ( isset( self::DAY_WORDS[ $match[4] ] ) ) {
					$tokens[] = array( 'day', self::DAY_WORDS[ $match[4] ] );
				} elseif ( isset( self::HOUR_WORDS[ $match[4] ] ) ) {
					$tokens[] = array( self::HOUR_WORDS[ $match[4] ], 0 );
				} elseif ( 'noon' === $match[4] || 'midnight' === $match[4] ) {
					$tokens[] = array(
						'time',
						array(
							'at'    => 'noon' === $match[4] ? 720 : 0,
							'bare'  => false,
							'plain' => null,
						),
					);
				} else {
					return array();
				}
			} else {
				$tokens[] = array( '-' === $match[5] ? 'range' : 'sep', 0 );
			}
		}

		return $tokens;
	}

	/**
	 * A time of day "HH:MM" of minutes since midnight.
	 *
	 * @param int $minutes Minutes, 0-1439.
	 * @return string
	 */
	private static function clock( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}
}
