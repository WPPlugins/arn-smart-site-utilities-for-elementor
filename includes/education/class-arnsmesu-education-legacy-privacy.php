<?php
/**
 * Privacy access to education data left by Vendix Pro, without enabling its features.
 * Existing encrypted values are exported as stored; no encryption key is created or changed.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Legacy_Privacy {

	/** A database failure must never be treated as an empty personal data set. */
	private static $query_failed = false;

	/** A related waiting list batch must finish before its application is anonymized. */
	private static $more_waitlist = false;

	/** Returns an existing shared table, never installing or upgrading one. */
	private static function table( $name ) {
		global $wpdb;
		$table = ARNSMESU_Education_Schema::table( $name );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Privacy requests only.
		self::$query_failed = self::$query_failed || '' !== (string) $wpdb->last_error;
		return $table === $found ? $table : '';
	}

	/** The account and verified address of a privacy request. */
	private static function applications( $email ) {
		$user = get_user_by( 'email', $email );
		return array( 'email' => $email, 'user' => $user ? (int) $user->ID : 0 );
	}

	/** Bounded pages, using only fixed SQL structure and bound identities. */
	private static function rows( $name, array $scope, $page = 1 ) {
		global $wpdb;
		$table = self::table( $name );
		if ( '' === $table ) {
			return array();
		}
		$sql = 'SELECT * FROM %i WHERE erased_gmt IS NULL';
		if ( 'documents' === $name ) {
			$sql = "SELECT * FROM %i WHERE ( deleted_gmt IS NULL OR file <> '' OR file_name IS NOT NULL )";
		}
		$values = array( $table );
		if ( isset( $scope['application_id'] ) ) {
			$sql .= ' AND application_id = %d';
			$values[] = (int) $scope['application_id'];
		} elseif ( isset( $scope['id'] ) ) {
			$sql .= ' AND id = %d';
			$values[] = (int) $scope['id'];
		} elseif ( 'applications' === $name ) {
			$sql .= ' AND ( email = %s OR student_email = %s OR guardian_email = %s OR ( user_id > 0 AND user_id = %d ) )';
			$values = array_merge( $values, array( $scope['email'], $scope['email'], $scope['email'], $scope['user'] ) );
		} else {
			if ( 'consents' === $name ) {
				$sql .= ' AND ( guardian_email = %s';
				$values[] = $scope['email'];
			} elseif ( 'waitlist' === $name ) {
				$sql .= ' AND ( email = %s OR ( user_id > 0 AND user_id = %d )';
				$values = array_merge( $values, array( $scope['email'], $scope['user'] ) );
			} else {
				$sql .= ' AND ( 1 = 0';
			}
			$applications = self::table( 'applications' );
			if ( '' !== $applications ) {
				$sql .= ' OR application_id IN ( SELECT id FROM %i WHERE erased_gmt IS NULL AND ( email = %s OR student_email = %s OR guardian_email = %s OR ( user_id > 0 AND user_id = %d ) ) )';
				$values = array_merge( $values, array( $applications, $scope['email'], $scope['email'], $scope['email'], $scope['user'] ) );
			}
			$sql .= ' )';
		}
		$sql .= ' ORDER BY id ASC LIMIT %d OFFSET %d';
		$values[] = ARNSMESU_Education_Privacy::PER_PAGE;
		$values[] = ( max( 1, (int) $page ) - 1 ) * ARNSMESU_Education_Privacy::PER_PAGE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- SQL structure above is entirely fixed; all identifiers and personal values are bound. Privacy reads must be current.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );
		self::$query_failed = self::$query_failed || '' !== (string) $wpdb->last_error;
		return (array) $rows;
	}

	/** Fields of the existing records that contain personal data, never access tokens. */
	private static function fields() {
		return array(
			'applications' => array(
				'email'          => __( 'Applicant e-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'student_name'   => __( 'Student\'s name', 'arn-smart-site-utilities-for-elementor' ),
				'student_email'  => __( 'Student e-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'student_dob'    => __( 'Date of birth (stored encrypted)', 'arn-smart-site-utilities-for-elementor' ),
				'guardian_name'  => __( 'Parent or guardian name', 'arn-smart-site-utilities-for-elementor' ),
				'guardian_email' => __( 'Parent or guardian e-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'answers'        => __( 'Answers (stored encrypted)', 'arn-smart-site-utilities-for-elementor' ),
				'note'           => __( 'Note (stored encrypted)', 'arn-smart-site-utilities-for-elementor' ),
				'ip_hash'        => __( 'Network address hash', 'arn-smart-site-utilities-for-elementor' ),
				'status'         => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
			),
			'consents'     => array(
				'guardian_name'  => __( 'Parent or guardian name', 'arn-smart-site-utilities-for-elementor' ),
				'guardian_email' => __( 'Parent or guardian e-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'signed_name'    => __( 'Signed name', 'arn-smart-site-utilities-for-elementor' ),
				'ip_hash'        => __( 'Network address hash', 'arn-smart-site-utilities-for-elementor' ),
				'result'         => __( 'Consent result', 'arn-smart-site-utilities-for-elementor' ),
				'decided_gmt'    => __( 'Date', 'arn-smart-site-utilities-for-elementor' ),
				'text_version'   => __( 'Consent text version', 'arn-smart-site-utilities-for-elementor' ),
			),
			'waitlist'     => array(
				'email'        => __( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'student_name' => __( 'Student\'s name', 'arn-smart-site-utilities-for-elementor' ),
				'status'       => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
			),
			'documents'    => array(
				'file_name' => __( 'Document name (stored encrypted)', 'arn-smart-site-utilities-for-elementor' ),
				'mime'      => __( 'Document type', 'arn-smart-site-utilities-for-elementor' ),
				'size'      => __( 'Document size', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/** Export only existing records matching the verified WordPress privacy request. */
	public static function export( $email, $page ) {
		self::$query_failed = false;
		$email  = strtolower( trim( (string) $email ) );
		$result = array( 'data' => array(), 'done' => true );
		foreach ( self::fields() as $name => $fields ) {
			$rows = self::rows( $name, self::applications( $email ), $page );
			$result['done'] = $result['done'] && count( $rows ) < ARNSMESU_Education_Privacy::PER_PAGE;
			foreach ( $rows as $row ) {
				$data = array();
				foreach ( $fields as $column => $label ) {
					if ( isset( $row[ $column ] ) && '' !== (string) $row[ $column ] ) {
						$data[] = array( 'name' => $label, 'value' => (string) $row[ $column ] );
					}
				}
				$result['data'][] = array(
					'group_id'    => 'arnsmesu-education-' . $name,
					'group_label' => __( 'Stored education data', 'arn-smart-site-utilities-for-elementor' ),
					'item_id'     => 'arnsmesu-education-' . $name . '-' . (int) $row['id'],
					'data'        => $data,
				);
			}
		}
		return self::$query_failed ? self::database_error() : $result;
	}

	/** Clear personal and authentication fields, retaining anonymous educational proof. */
	private static function anonymize( $name, array $where ) {
		global $wpdb;
		$table = self::table( $name );
		if ( self::$query_failed ) {
			return false;
		}
		if ( '' === $table ) {
			return 0;
		}
		if ( 'waitlist' === $name ) {
			return self::leave_waitlist( $where );
		}
		$fields = array(
			'applications' => array(
				'user_id' => 0,
				'email' => '',
				'student_name' => '',
				'student_email' => '',
				'student_dob' => null,
				'guardian_name' => '',
				'guardian_email' => '',
				'answers' => null,
				'note' => null,
				'ip_hash' => '',
				'token_hash' => '',
			),
			'consents'     => array(
				'guardian_name' => '',
				'guardian_email' => '',
				'signed_name' => '',
				'ip_hash' => '',
				'token_hash' => '',
				'withdraw_hash' => '',
			),

		);
		$values = $fields[ $name ] + array( 'erased_gmt' => ARNSMESU_Education::now(), 'updated_gmt' => ARNSMESU_Education::now() );
		$done = $wpdb->update( $table, $values, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Existing shared personal data, privacy request only.
		self::$query_failed = self::$query_failed || false === $done;
		return $done;
	}

	/** Leave and anonymize each offered entry atomically, returning its seat once. */
	private static function leave_waitlist( array $where ) {
		global $wpdb;
		$rows = self::rows( 'waitlist', $where );
		self::$more_waitlist = self::$more_waitlist || count( $rows ) === ARNSMESU_Education_Privacy::PER_PAGE;
		$intakes = self::table( 'intakes' );
		if ( self::$query_failed ) {
			return false;
		}
		$changed = 0;
		foreach ( $rows as $row ) {
			$now = ARNSMESU_Education::now();
			if ( '' !== $intakes ) {
				// One row per statement: two offers of the same intake each give back one seat.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL and prepared identifiers/values; conditional atomic change of shared rows.
				$done = $wpdb->query( $wpdb->prepare(
					"UPDATE %i w LEFT JOIN %i i ON i.id = w.intake_id AND w.status = 'offered' SET i.taken = GREATEST(i.taken - 1, 0), i.updated_gmt = %s, w.status = IF(w.status IN ('waiting','offered'), 'left', w.status), w.email = '', w.user_id = 0, w.student_name = '', w.offer_hash = '', w.offer_until = NULL, w.erased_gmt = %s, w.updated_gmt = %s WHERE w.id = %d AND w.erased_gmt IS NULL",
					self::table( 'waitlist' ), $intakes, $now, $now, $now, (int) $row['id']
				) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A privacy erasure must update the stored row directly.
				$done = $wpdb->update(
					self::table( 'waitlist' ),
					array(
						'status' => in_array( $row['status'], array( 'waiting', 'offered' ), true ) ? 'left' : $row['status'],
						'email' => '',
						'user_id' => 0,
						'student_name' => '',
						'offer_hash' => '',
						'offer_until' => null,
						'erased_gmt' => $now,
						'updated_gmt' => $now,
					),
					array( 'id' => (int) $row['id'] )
				);
			}
			if ( false === $done ) {
				self::$query_failed = true;
				return false;
			}
			$changed += $done > 0 ? 1 : 0;
		}
		return $changed;
	}

	/** Delete a Pro document only inside its original private education directory. */
	private static function delete_file( $relative ) {
		if ( '' === $relative ) {
			return true;
		}
		if ( ! preg_match( '#^education/[A-Za-z0-9][A-Za-z0-9._-]*$#', $relative ) || in_array( strtolower( wp_basename( $relative ) ), array( 'index.php', 'web.config' ), true ) ) {
			return false;
		}
		$uploads = wp_upload_dir( null, false );
		$root    = $uploads['basedir'] . '/arnvx-private';
		$path    = $root . '/' . $relative;
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			return true;
		}
		$base = realpath( $root );
		$real = realpath( $path );
		if ( false === $base || false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR . 'education' . DIRECTORY_SEPARATOR ) || ! is_file( $real ) ) {
			return false;
		}
		wp_delete_file( $real );
		return ! file_exists( $real );
	}

	/** Delete a bounded batch before the application loses the identity needed to find it. */
	private static function documents( $application_id ) {
		global $wpdb;
		$rows = self::rows( 'documents', array( 'application_id' => $application_id ) );
		$result = array(
			'removed' => false,
			'failed'  => self::$query_failed,
			'more'    => count( $rows ) === ARNSMESU_Education_Privacy::PER_PAGE,
		);
		foreach ( $rows as $row ) {
			if ( self::$query_failed ) {
				break;
			}
			if ( ! self::delete_file( (string) $row['file'] ) ) {
				$result['failed'] = true;
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Anonymize only after successful file removal.
			$done = $wpdb->update(
				self::table( 'documents' ),
				array(
					'file'        => '',
					'file_name'   => null,
					'deleted_gmt' => ARNSMESU_Education::now(),
					'updated_gmt' => ARNSMESU_Education::now(),
				),
				array( 'id' => (int) $row['id'] )
			);
			self::$query_failed = self::$query_failed || false === $done;
			$result['failed']  = $result['failed'] || false === $done;
			$result['removed'] = $result['removed'] || $done > 0;
		}
		return $result;
	}

	/** Paged erasure; anonymous proof stays, failed file removal is explicitly retained. */
	public static function erase( $email ) {
		self::$query_failed = false;
		self::$more_waitlist = false;
		$email  = strtolower( trim( (string) $email ) );
		$result = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		$failed = false;
		$rows   = self::rows( 'applications', self::applications( $email ) );
		$result['done'] = count( $rows ) < ARNSMESU_Education_Privacy::PER_PAGE;
		foreach ( $rows as $row ) {
			$docs = self::documents( (int) $row['id'] );
			$result['items_removed'] = $result['items_removed'] || $docs['removed'];
			if ( $docs['failed'] || $docs['more'] ) {
				$failed = $failed || $docs['failed'];
				$result['done'] = false;
				continue;
			}
			$consents = self::anonymize( 'consents', array( 'application_id' => (int) $row['id'] ) );
			$waitlist = self::anonymize( 'waitlist', array( 'application_id' => (int) $row['id'] ) );
			if ( false === $consents || false === $waitlist ) {
				$failed = true;
				continue;
			}
			if ( self::$more_waitlist ) {
				$result['done'] = false;
				continue;
			}
			$done = self::anonymize( 'applications', array( 'id' => (int) $row['id'] ) );
			$failed = $failed || false === $done;
			$result['items_removed'] = $result['items_removed'] || $done > 0 || $consents > 0 || $waitlist > 0;
		}
		foreach ( array( 'consents', 'waitlist' ) as $name ) {
			$rows = self::rows( $name, self::applications( $email ) );
			$result['done'] = $result['done'] && count( $rows ) < ARNSMESU_Education_Privacy::PER_PAGE;
			foreach ( $rows as $row ) {
				$done = self::anonymize( $name, array( 'id' => (int) $row['id'] ) );
				$failed = $failed || false === $done;
				$result['items_removed'] = $result['items_removed'] || $done > 0;
			}
		}
		$result['done'] = $result['done'] && ! self::$more_waitlist;
		if ( $result['items_removed'] ) {
			$result['items_retained'] = true;
			$result['messages'][] = __( 'Education application, consent and waiting list records were kept without personal details. Stored documents were deleted.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $failed ) {
			$result['items_retained'] = true;
			$result['messages'][] = __( 'Some education data could not be erased. A site administrator must check the stored documents and run this request again.', 'arn-smart-site-utilities-for-elementor' );
			$result['done'] = true; // Stop an endless automatic retry; retain the identity for the administrator's retry.
		}
		return self::$query_failed ? self::database_error() : $result;
	}

	/** A visible failure lets WordPress retry without declaring erasure complete. */
	private static function database_error() {
		return new WP_Error( 'arnsmesu_education_privacy_db', __( 'Education data could not be read or erased. Please try this privacy request again.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** Deleted accounts keep no user ID links, even where an address differs. */
	public static function forget_user( $user_id ) {
		global $wpdb;
		if ( (int) $user_id <= 0 ) {
			return;
		}
		foreach ( array( 'applications', 'waitlist', 'enrollments' ) as $name ) {
			$table = self::table( $name );
			if ( '' !== $table ) {
				$wpdb->update( $table, array( 'user_id' => 0 ), array( 'user_id' => (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The account no longer exists.
			}
		}
	}
}
