<?php
/**
 * Search & Replace (Smart Features): change an address or a text everywhere in
 * this site's database, safely.
 *
 *   preview    every change is listed before anything is written
 *   run        each changed field is saved to a log first, then written;
 *              the last 5 runs can be undone (a field changed again since
 *              the run is left as it is)
 *   formats    ARNSMESU_Replace_Engine keeps serialized, JSON, URL-encoded,
 *              base64 and page builder data valid
 *   afterwards Elementor, Divi and Beaver Builder CSS caches are rebuilt and
 *              known page cache plugins are purged
 *   old domain a scan finds uploads addresses on other domains (a site moved
 *              from a staging address) and fills in the replacement
 *
 * Work runs in short AJAX steps, so large databases never hit a time limit.
 * Left out by default: post GUIDs, the site address (siteurl, home),
 * transients, login sessions, other sites and network tables of a multisite.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Search_Replace {

	const NONCE        = 'arnsmesu_search_replace';
	const RUNS         = 'arnsmesu_replace_runs';
	const LOCK         = 'arnsmesu_replace_lock';
	const JOB_PREFIX   = 'arnsmesu_replace_job_';
	const DB_OPTION    = 'arnsmesu_replace_db';
	const DB_VERSION   = '1';
	const LOG_TABLE    = 'arnsmesu_replace_log';
	const MAX_RUNS     = 5;
	const MAX_PAIRS    = 5;
	const MIN_SEARCH   = 3;
	const BATCH        = 100;
	const STEP_SECONDS = 5;
	const MAX_PREVIEW  = 200;
	const LOCK_SECONDS = 600;

	/** Meta keys whose whole value is base64 and so cannot be found with LIKE. */
	const BASE64_META_KEYS = array( 'mfn-page-items' );

	/**
	 * Network-wide tables on the base prefix of a multisite network, which the main
	 * site's prefix matches too: the ARN Smart AI usage of every site, kept by the
	 * shared AI layer of ARN Smart Vendix and the other ARN Pro plugins (the tables
	 * of this plugin, ARN Free AI's among them, belong to each site).
	 */
	const NETWORK_TABLES = array( 'arn_smart_ai_usage' );

	public static function init() {
		add_action( 'wp_ajax_arnsmesu_search_replace', array( __CLASS__, 'ajax' ) );
	}

	/** Administrators only; on a multisite network only super admins (raw database writes skip WordPress' own checks). */
	public static function user_allowed() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return ! is_multisite() || is_super_admin();
	}

	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . self::LOG_TABLE;
	}

	/* Tables ------------------------------------------------------------- */

	/** This site's tables, without the log and, on a multisite, without other sites and network tables. */
	public static function tables() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The live table list of this site.
		$names = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		return self::site_tables( $names, is_multisite() );
	}

	/**
	 * This site's tables among those its prefix matches (pure, for the test without a
	 * network): without the log and, on a multisite network, without the network tables
	 * of WordPress and of the ARN Pro plugins (NETWORK_TABLES) and without the other
	 * sites' tables.
	 *
	 * @param string[] $names     Tables whose names start with this site's prefix.
	 * @param bool     $multisite Whether the site is part of a network.
	 * @return string[]
	 */
	public static function site_tables( array $names, $multisite ) {
		global $wpdb;
		$network = array();
		if ( $multisite ) {
			// 'global' holds the network tables only while WordPress runs as a network; 'ms_global' always does.
			$network = array_merge( array_values( $wpdb->tables( 'global' ) ), array_values( $wpdb->tables( 'ms_global' ) ) );
			foreach ( self::NETWORK_TABLES as $table ) {
				$network[] = $wpdb->base_prefix . $table;
			}
		}
		$out = array();
		foreach ( $names as $name ) {
			if ( ! preg_match( '/^[A-Za-z0-9_$]+$/', $name ) || self::log_table() === $name || in_array( $name, $network, true ) ) {
				continue;
			}
			// The main site's prefix also matches wp_2_posts and the other sites' tables.
			if ( $multisite && preg_match( '/^\d+_/', substr( $name, strlen( $wpdb->prefix ) ) ) ) {
				continue;
			}
			$out[] = $name;
		}
		return $out;
	}

	/**
	 * Primary key and text columns of a table. A table without text columns has
	 * nothing to change and is passed over quietly; null means text columns
	 * without a single-column, non-binary primary key (the table is reported as skipped).
	 */
	private static function table_info( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live table structure, read once per table per step.
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A );
		$keys    = array();
		$text    = array();
		$numeric = false;
		$binary  = false;
		foreach ( (array) $columns as $column ) {
			if ( 'PRI' === $column['Key'] ) {
				$keys[]  = $column['Field'];
				$numeric = (bool) preg_match( '/int/i', $column['Type'] );
				$binary  = $binary || preg_match( '/binary|blob/i', $column['Type'] );
			}
			if ( preg_match( '/char|text/i', $column['Type'] ) && preg_match( '/^[A-Za-z0-9_$]+$/', $column['Field'] ) ) {
				$text[] = $column['Field'];
			}
		}
		$text = array_values( array_diff( $text, $keys ) );
		if ( ! $text ) {
			return array(
				'key'     => '',
				'numeric' => false,
				'columns' => array(),
			);
		}
		// A binary key (Wordfence's wffilemods: BINARY(16)) cannot be kept as the job's place in the table or
		// in the log's text column: such a table is reported as skipped, never read again and again.
		if ( $binary || 1 !== count( $keys ) || ! preg_match( '/^[A-Za-z0-9_$]+$/', $keys[0] ) ) {
			return null;
		}
		return array(
			'key'     => $keys[0],
			'numeric' => $numeric,
			'columns' => $text,
		);
	}

	/** Columns a run must not change in this table. */
	private static function skipped_columns( $table, array $job ) {
		global $wpdb;
		return ( $wpdb->posts === $table && empty( $job['guid'] ) ) ? array( 'guid' ) : array();
	}

	/** SQL conditions that leave out rows a run must not change. */
	private static function skipped_rows_sql( $table, array $job ) {
		global $wpdb;
		$sql = '';
		if ( $wpdb->options === $table ) {
			$names = array( self::RUNS, self::LOCK, self::DB_OPTION );
			if ( empty( $job['site_address'] ) ) {
				$names[] = 'siteurl';
				$names[] = 'home';
			}
			$sql .= ' AND option_name NOT IN (' . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ')';
			$sql  = $wpdb->prepare( $sql, $names ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built above.
			$sql .= $wpdb->prepare(
				' AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s',
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_' ) . '%',
				$wpdb->esc_like( self::JOB_PREFIX ) . '%'
			);
		} elseif ( $wpdb->usermeta === $table ) {
			$sql .= $wpdb->prepare( ' AND meta_key <> %s', 'session_tokens' );
		}
		return $sql;
	}

	/* AJAX --------------------------------------------------------------- */

	public static function ajax() {
		if ( ! self::user_allowed() || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		$do =isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'start' === $do ) {
			self::start();
		} elseif ( 'step' === $do ) {
			self::step();
		}
		wp_send_json_error( array( 'message' => __( 'Unknown request.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
	}

	/** JSON field of the request as an array. */
	private static function posted_json( $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in ajax(); decoded and checked field by field by the callers.
		$raw     = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : '';
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function start() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in ajax().
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'preview', 'apply', 'undo', 'scan' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		self::forget_old_jobs();

		$job = array(
			'id'          => strtolower( wp_generate_password( 16, false ) ),
			'user'        => get_current_user_id(),
			'mode'        => $mode,
			'started'     => time(),
			'table_index' => 0,
			'last_key'    => null,
			'counts'      => array(),
			'preview'     => array(),
			'unsafe'      => 0,
			'failed'      => 0,
			'conflicts'   => 0,
			'skipped'     => array(),
		);

		if ( 'scan' === $mode ) {
			global $wpdb;
			$job['tables'] = array( $wpdb->posts, $wpdb->postmeta, $wpdb->options );
			$job['hosts']  = array();
		} elseif ( 'undo' === $mode ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in ajax().
			$run_id = isset( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : '';
			$run    = self::find_run( $run_id );
			// A run stopped before the end (closed tab) can be undone too: its log holds what it wrote.
			if ( ! $run || ! in_array( $run['status'], array( 'done', 'running' ), true ) ) {
				wp_send_json_error( array( 'message' => __( 'This change cannot be undone any more.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
			}
			$job['run']       = $run_id;
			$job['last_id']   = 0;
			$job['restored']  = 0;
		} else {
			$job = array_merge( $job, self::read_request() );
		}

		if ( in_array( $mode, array( 'apply', 'undo' ), true ) ) {
			// The log table is created on the Smart Features screen, never during a request like this one.
			if ( ! self::log_ready() ) {
				wp_send_json_error( array( 'message' => __( 'The change log table is not ready, so nothing was changed. Reload the Smart Features screen and try again.', 'arn-smart-site-utilities-for-elementor' ) ), 500 );
			}
			if ( ! self::take_lock( $job['id'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Another replace or undo is running. Wait until it finishes.', 'arn-smart-site-utilities-for-elementor' ) ), 409 );
			}
			if ( 'apply' === $mode ) {
				$job['run'] = $job['id'];
				self::add_run( $job );
			}
		}

		update_option( self::JOB_PREFIX . $job['id'], $job, false );
		wp_send_json_success(
			array(
				'job'   => $job['id'],
				'total' => isset( $job['tables'] ) ? count( $job['tables'] ) : 0,
			)
		);
	}

	/** Replacements, options and tables of a preview or run, checked. */
	private static function read_request() {
		$pairs = array();
		foreach ( array_slice( self::posted_json( 'pairs' ), 0, self::MAX_PAIRS ) as $pair ) {
			$search  = isset( $pair[0] ) && is_string( $pair[0] ) ? $pair[0] : '';
			$replace = isset( $pair[1] ) && is_string( $pair[1] ) ? $pair[1] : '';
			if ( '' === $search ) {
				continue;
			}
			if ( strlen( $search ) < self::MIN_SEARCH ) {
				/* translators: %d: shortest search text allowed. */
				wp_send_json_error( array( 'message' => sprintf( __( 'Each search text needs at least %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_SEARCH ) ), 400 );
			}
			if ( $search !== $replace ) {
				$pairs[] = array( $search, $replace );
			}
		}
		if ( ! $pairs ) {
			wp_send_json_error( array( 'message' => __( 'Enter what to search for and what to put in its place.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		$options = self::posted_json( 'options' );
		$tables  = array_values( array_intersect( self::tables(), array_map( 'strval', self::posted_json( 'tables' ) ) ) );
		if ( ! $tables ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one table.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		return array(
			'pairs'        => $pairs,
			'case'         => ! empty( $options['case'] ),
			'guid'         => ! empty( $options['guid'] ),
			'site_address' => ! empty( $options['site_address'] ),
			'tables'       => $tables,
		);
	}

	private static function step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in ajax().
		$id  = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
		$job = '' !== $id ? get_option( self::JOB_PREFIX . $id ) : false;
		if ( ! is_array( $job ) || (int) $job['user'] !== get_current_user_id() ) {
			wp_send_json_error( array( 'message' => __( 'This job is no longer available. Start again.', 'arn-smart-site-utilities-for-elementor' ) ), 404 );
		}
		// A job whose lock went to another run (it waited longer than the lock lives) stops; its log stays for an undo.
		if ( in_array( $job['mode'], array( 'apply', 'undo' ), true ) && ! self::take_lock( $job['id'] ) ) {
			delete_option( self::JOB_PREFIX . $job['id'] );
			wp_send_json_error( array( 'message' => __( 'Another replace or undo took over while this one waited. What was changed so far can be undone in the list of runs.', 'arn-smart-site-utilities-for-elementor' ) ), 409 );
		}

		$deadline = microtime( true ) + self::STEP_SECONDS;
		$done     = 'undo' === $job['mode'] ? self::undo_batches( $job, $deadline ) : self::scan_batches( $job, $deadline );

		if ( ! $done ) {
			update_option( self::JOB_PREFIX . $job['id'], $job, false );
			wp_send_json_success(
				array(
					'done'  => false,
					'index' => (int) $job['table_index'],
					'table' => isset( $job['tables'][ $job['table_index'] ] ) ? $job['tables'][ $job['table_index'] ] : '',
				)
			);
		}

		delete_option( self::JOB_PREFIX . $job['id'] );
		wp_send_json_success( array_merge( array( 'done' => true ), self::finish( $job ) ) );
	}

	/* Preview, run and scan ---------------------------------------------- */

	/** Work through the tables until the time is up. Returns true when every table is done. */
	private static function scan_batches( array &$job, $deadline ) {
		global $wpdb;
		$engine = 'scan' === $job['mode'] ? null : new ARNSMESU_Replace_Engine( $job['pairs'], $job['case'] );
		while ( $job['table_index'] < count( $job['tables'] ) ) {
			if ( microtime( true ) > $deadline ) {
				return false;
			}
			$table = $job['tables'][ $job['table_index'] ];
			$info  = self::table_info( $table );
			$rows  = $info ? self::candidate_rows( $table, $info, $job, $engine ) : array();
			if ( ! $info || '' !== $wpdb->last_error ) {
				$job['skipped'][] = $table;
				++$job['table_index'];
				$job['last_key'] = null;
				continue;
			}
			foreach ( $rows as $row ) {
				if ( $engine ) {
					self::replace_row( $table, $info, $row, $job, $engine );
				} else {
					self::collect_hosts( $row, $info, $job );
				}
				$job['last_key'] = $row[ $info['key'] ];
			}
			if ( count( $rows ) < self::BATCH ) {
				++$job['table_index'];
				$job['last_key'] = null;
			}
		}
		return true;
	}

	/**
	 * Next batch of rows that may hold a search text (LOCATE finds plain, JSON and URL-encoded forms; base64 is looked up by name).
	 *
	 * LOCATE() and not LIKE for the search texts: with the utf8mb4_unicode_ci and utf8mb4_unicode_520_ci
	 * collations a LIKE pattern whose text starts with an escaped backslash (the JSON form "\/\/old-site"
	 * of "//old-site") matches nothing, so rows holding it only in JSON were skipped.
	 */
	private static function candidate_rows( $table, array $info, array $job, $engine ) {
		global $wpdb;
		$wpdb->last_error = '';
		$columns = array_values( array_diff( $info['columns'], self::skipped_columns( $table, $job ) ) );
		if ( ! $columns ) {
			return array();
		}
		$finds  = array();
		$values = array();
		foreach ( $columns as $column ) {
			if ( $engine ) {
				foreach ( $engine->needles() as $needle ) {
					$finds[] = 'LOCATE( %s, %i ) > 0';
					array_push( $values, $needle, $column );
				}
			} else {
				$finds[]  = '`' . $column . '` LIKE %s';
				$values[] = '%wp-content%uploads%';
			}
		}
		if ( $engine ) {
			foreach ( $columns as $column ) {
				$finds[]  = '`' . $column . '` LIKE %s';
				$values[] = '%' . $wpdb->esc_like( '[vc_raw_' ) . '%';
			}
			if ( $wpdb->postmeta === $table ) {
				$finds[] = 'meta_key IN (' . implode( ',', array_fill( 0, count( self::BASE64_META_KEYS ), '%s' ) ) . ')';
				$values  = array_merge( $values, self::BASE64_META_KEYS );
			}
		}
		$where = '(' . implode( ' OR ', $finds ) . ')';
		if ( null !== $job['last_key'] ) {
			$where   .= ' AND `' . $info['key'] . '` > ' . ( $info['numeric'] ? '%d' : '%s' );
			$values[] = $job['last_key'];
		}
		$sql = 'SELECT * FROM `' . $table . '` WHERE ' . $where . self::skipped_rows_sql( $table, $job ) . ' ORDER BY `' . $info['key'] . '` LIMIT ' . self::BATCH;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Identifiers checked against SHOW TABLES / SHOW COLUMNS; every value uses a placeholder.
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );
	}

	private static function replace_row( $table, array $info, array $row, array &$job, ARNSMESU_Replace_Engine $engine ) {
		global $wpdb;
		$columns = array_diff( $info['columns'], self::skipped_columns( $table, $job ) );
		foreach ( $columns as $column ) {
			if ( ! isset( $row[ $column ] ) || '' === $row[ $column ] ) {
				continue;
			}
			$old = (string) $row[ $column ];
			$new = $engine->replace( $old );
			if ( $engine->unsafe ) {
				++$job['unsafe'];
			}
			if ( $new === $old ) {
				continue;
			}
			if ( 'apply' === $job['mode'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own log table.
				$logged = $wpdb->insert(
					self::log_table(),
					array(
						'run_id'    => $job['run'],
						'tbl'       => $table,
						'pk_col'    => $info['key'],
						'pk_val'    => (string) $row[ $info['key'] ],
						'col'       => $column,
						'old_value' => $old,
						'new_hash'  => sha1( $new ),
					)
				);
				// Nothing is written without its copy in the log.
				if ( ! $logged ) {
					++$job['failed'];
					continue;
				}
				$log_id = (int) $wpdb->insert_id;
				$written = self::write_if_unchanged( $table, $info['key'], $row[ $info['key'] ], $column, $old, $new );
				if ( 1 !== $written ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove an unused row from the private undo log.
					$wpdb->delete( self::log_table(), array( 'id' => $log_id ) );
					if ( false === $written ) {
						++$job['failed'];
					} else {
						$job['conflicts'] = ( $job['conflicts'] ?? 0 ) + 1;
					}
					continue;
				}
			}
			if ( ! isset( $job['counts'][ $table ] ) ) {
				$job['counts'][ $table ] = array(
					'fields'  => 0,
					'changes' => 0,
				);
			}
			++$job['counts'][ $table ]['fields'];
			$job['counts'][ $table ]['changes'] += $engine->count;
			if ( count( $job['preview'] ) < self::MAX_PREVIEW ) {
				$job['preview'][] = array_merge(
					array(
						'table'  => $table,
						'label'  => self::row_label( $table, $row, $info['key'] ),
						'column' => $column,
						'kinds'  => array_keys( $engine->kinds ),
					),
					array_map( 'wp_check_invalid_utf8', $engine->change_excerpt( $old, $new ) )
				);
			}
		}
	}

	/** Readable name of a row for the preview: the post, the meta key, the option … */
	private static function row_label( $table, array $row, $key ) {
		global $wpdb;
		$title = static function ( $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post ) {
				/* translators: %d: post ID. */
				return sprintf( __( 'Post #%d', 'arn-smart-site-utilities-for-elementor' ), (int) $post_id );
			}
			$name = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'arn-smart-site-utilities-for-elementor' );
			return $name . ' · ' . $post->post_type . ' #' . $post->ID;
		};
		switch ( $table ) {
			case $wpdb->posts:
				return $title( $row['ID'] );
			case $wpdb->postmeta:
				return $title( $row['post_id'] ) . ' · ' . $row['meta_key'];
			case $wpdb->options:
				return $row['option_name'];
			case $wpdb->termmeta:
				$term = get_term( (int) $row['term_id'] );
				return ( $term && ! is_wp_error( $term ) ? $term->name : '#' . $row['term_id'] ) . ' · ' . $row['meta_key'];
			case $wpdb->terms:
				return $row['name'];
			case $wpdb->usermeta:
				/* translators: %d: user ID. */
				return sprintf( __( 'User #%d', 'arn-smart-site-utilities-for-elementor' ), (int) $row['user_id'] ) . ' · ' . $row['meta_key'];
			case $wpdb->comments:
				/* translators: %d: comment ID. */
				return sprintf( __( 'Comment #%d', 'arn-smart-site-utilities-for-elementor' ), (int) $row['comment_ID'] );
			default:
				return '#' . $row[ $key ];
		}
	}

	/* Old domain scan ---------------------------------------------------- */

	/** Hosts of this site, which never count as old domains. */
	private static function own_hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url(), content_url() ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' !== $host ) {
				$hosts[] = $host;
				$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			}
		}
		return array_unique( $hosts );
	}

	/** Count uploads addresses on other domains in one row. */
	private static function collect_hosts( array $row, array $info, array &$job ) {
		static $own = null;
		if ( null === $own ) {
			$own = self::own_hosts();
		}
		foreach ( $info['columns'] as $column ) {
			if ( empty( $row[ $column ] ) || false === strpos( (string) $row[ $column ], 'uploads' ) ) {
				continue;
			}
			$text = str_replace( '\/', '/', (string) $row[ $column ] );
			if ( ! preg_match_all( '#(https?:)?//([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::\d+)?)((?:/[^"\'\s<>()/]+)*?)/wp-content/uploads/([^"\'\s<>()?\#\\\\]+)#i', $text, $matches, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $matches as $match ) {
				$host = strtolower( $match[2] );
				if ( in_array( $host, $own, true ) ) {
					continue;
				}
				if ( ! isset( $job['hosts'][ $host ] ) ) {
					if ( count( $job['hosts'] ) >= 50 ) {
						continue;
					}
					$job['hosts'][ $host ] = array(
						'count'  => 0,
						'prefix' => $match[3],
						'scheme' => '' !== $match[1] ? rtrim( strtolower( $match[1] ), ':' ) : 'https',
						'sample' => $match[4],
					);
				}
				++$job['hosts'][ $host ]['count'];
			}
		}
	}

	/** Scan result: each old host with a sample file, whether this site has that file and whether the old address still answers. */
	private static function scan_result( array $job ) {
		$hosts = $job['hosts'];
		uasort(
			$hosts,
			static function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);
		$uploads  = wp_get_upload_dir();
		$site     = untrailingslashit( site_url() );
		$site_rel = '//' . preg_replace( '#^https?://#i', '', $site );
		$out      = array();
		// Five hosts at most: each one costs an HTTP request of up to five seconds.
		foreach ( array_slice( $hosts, 0, 5, true ) as $host => $data ) {
			$sample   = rawurldecode( $data['sample'] );
			$local    = '' !== $sample && false === strpos( $sample, '..' ) && file_exists( trailingslashit( $uploads['basedir'] ) . $sample );
			$address  = $data['scheme'] . '://' . $host . $data['prefix'] . '/wp-content/uploads/' . $data['sample'];
			$response = wp_safe_remote_head(
				$address,
				array(
					'timeout'     => 5,
					'redirection' => 2,
				)
			);
			$answers  = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
			$origin   = $host . $data['prefix'];
			$out[]    = array(
				'host'     => $host,
				'count'    => $data['count'],
				'sample'   => $address,
				'local'    => $local,
				'answers'  => $answers,
				// Another site's files (a plugin's icons, an embedded image): still online and not a copy of this site's uploads.
				'external' => ! $local && $answers,
				// The trailing slash keeps "old.com/" from also matching "old.com.sa/".
				'pairs'   => array(
					array( 'http://' . $origin . '/', $site . '/' ),
					array( 'https://' . $origin . '/', $site . '/' ),
					array( '//' . $origin . '/', $site_rel . '/' ),
				),
			);
		}
		// Leftovers of this site first, other websites' files last.
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) $a['external'] - (int) $b['external'];
			}
		);
		return $out;
	}

	/* Undo --------------------------------------------------------------- */

	private static function undo_batches( array &$job, $deadline ) {
		global $wpdb;
		$tables = self::tables();
		while ( microtime( true ) < $deadline ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own log table, read in batches during an undo.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %s AND id > %d ORDER BY id LIMIT %d', self::log_table(), $job['run'], $job['last_id'], self::BATCH ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$job['last_id'] = (int) $row['id'];
				$table          = $row['tbl'];
				$key            = $row['pk_col'];
				$column         = $row['col'];
				if ( ! in_array( $table, $tables, true ) || ! preg_match( '/^[A-Za-z0-9_$]+$/', $key . $column ) ) {
					++$job['conflicts'];
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The current value must come from the database itself; identifiers checked above.
				$current = $wpdb->get_var( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i = %s', $column, $table, $key, $row['pk_val'] ) );
				// A field changed again after the run is left as it is.
				if ( null === $current || ! hash_equals( $row['new_hash'], sha1( (string) $current ) ) ) {
					++$job['conflicts'];
					continue;
				}
				if ( 1 !== self::write_if_unchanged( $table, $key, $row['pk_val'], $column, (string) $current, $row['old_value'] ) ) {
					++$job['conflicts'];
					continue;
				}
				++$job['restored'];
			}
			if ( count( (array) $rows ) < self::BATCH ) {
				return true;
			}
		}
		return false;
	}

	/** Compare the bytes inside the UPDATE so a concurrent save cannot be overwritten. */
	private static function write_if_unchanged( $table, $key, $id, $column, $before, $after ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk writes use validated table/column identifiers and clear caches when the job finishes.
		return $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET %i = %s WHERE %i = %s AND HEX(%i) = %s',
				$table,
				$column,
				$after,
				$key,
				$id,
				$column,
				strtoupper( bin2hex( $before ) )
			)
		);
	}

	/* Finish ------------------------------------------------------------- */

	private static function finish( array $job ) {
		$fields  = 0;
		$changes = 0;
		foreach ( $job['counts'] as $count ) {
			$fields  += $count['fields'];
			$changes += $count['changes'];
		}
		$result = array(
			'mode'    => $job['mode'],
			'fields'  => $fields,
			'changes' => $changes,
			'counts'  => $job['counts'],
			'preview' => $job['preview'],
			'more'    => max( 0, $fields - count( $job['preview'] ) ),
			'unsafe'  => (int) $job['unsafe'],
			'failed'  => (int) $job['failed'],
			'conflicts' => (int) ( $job['conflicts'] ?? 0 ),
			'skipped' => array_values( array_unique( $job['skipped'] ) ),
		);

		if ( 'scan' === $job['mode'] ) {
			$result['hosts'] = self::scan_result( $job );
		}
		if ( 'apply' === $job['mode'] ) {
			self::update_run(
				$job['run'],
				array(
					'status' => $fields > 0 ? 'done' : 'empty',
					'fields' => $fields,
				)
			);
			$result['after'] = $fields > 0 ? self::refresh_caches() : array();
		}
		if ( 'undo' === $job['mode'] ) {
			self::update_run( $job['run'], array( 'status' => $job['conflicts'] > 0 ? 'partly' : 'undone' ) );
			$result['restored']  = (int) $job['restored'];
			$result['after']     = $job['restored'] > 0 ? self::refresh_caches() : array();
		}
		if ( in_array( $job['mode'], array( 'apply', 'undo' ), true ) ) {
			self::release_lock( $job['id'] );
			$result['runs'] = self::runs_for_screen();
		}
		return $result;
	}

	/**
	 * Rebuild page builder CSS and purge page caches after the database changed.
	 * Returns what was done and what the administrator still has to do.
	 */
	private static function refresh_caches() {
		$done   = array();
		$manual = array();
		$try    = static function ( $label, $callback ) use ( &$done ) {
			try {
				call_user_func( $callback );
				$done[] = $label;
			} catch ( Throwable $error ) {
				unset( $error );
			}
		};

		wp_cache_flush();

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			$try(
				__( 'Elementor CSS files regenerated', 'arn-smart-site-utilities-for-elementor' ),
				static function () {
					\Elementor\Plugin::$instance->files_manager->clear_cache();
					delete_post_meta_by_key( '_elementor_element_cache' );
				}
			);
		}
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			$try(
				__( 'Divi static CSS cleared', 'arn-smart-site-utilities-for-elementor' ),
				static function () {
					ET_Core_PageResource::remove_static_resources( 'all', 'all', true );
				}
			);
		}
		if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'delete_asset_cache_for_all_posts' ) ) {
			$try(
				__( 'Beaver Builder cache cleared', 'arn-smart-site-utilities-for-elementor' ),
				static function () {
					FLBuilderModel::delete_asset_cache_for_all_posts();
				}
			);
		}
		if ( defined( 'BRICKS_VERSION' ) ) {
			$manual[] = __( 'Bricks: if you use external CSS files, regenerate them in Bricks → Settings → Performance.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( defined( 'CT_VERSION' ) ) {
			$manual[] = __( 'Oxygen: regenerate the CSS cache in Oxygen\'s settings.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( function_exists( 'mfn_opts_get' ) ) {
			$manual[] = __( 'BeTheme: if a page still shows an old address, regenerate the BeBuilder CSS from the theme\'s tools.', 'arn-smart-site-utilities-for-elementor' );
		}

		$done = array_merge( $done, self::purge_page_caches() );

		$header = self::server_cache_header();
		if ( '' !== $header ) {
			/* translators: %s: HTTP response header that shows a page cache. */
			$manual[] = sprintf( __( 'Your host or CDN caches pages (%s header). Clear that cache in the hosting or CDN panel, otherwise visitors keep seeing the old pages.', 'arn-smart-site-utilities-for-elementor' ), $header );
		} else {
			$manual[] = __( 'If your host or a CDN (for example Cloudflare) caches pages, clear that cache too.', 'arn-smart-site-utilities-for-elementor' );
		}

		return array(
			'done'   => $done,
			'manual' => $manual,
		);
	}

	/**
	 * Purge the page caches of known cache plugins. Also used by the Header &
	 * Footer Builder after a save or a delete, and by the setup wizard's apply
	 * and Undo setup. Returns what was purged.
	 */
	public static function purge_page_caches() {
		$done   = array();
		$caches = array(
			'LiteSpeed Cache'   => defined( 'LSCWP_V' ) ? static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge action.
				do_action( 'litespeed_purge_all' );
			} : null,
			'WP Rocket'         => function_exists( 'rocket_clean_domain' ) ? 'rocket_clean_domain' : null,
			'W3 Total Cache'    => function_exists( 'w3tc_flush_all' ) ? 'w3tc_flush_all' : null,
			'WP Super Cache'    => function_exists( 'wp_cache_clear_cache' ) ? 'wp_cache_clear_cache' : null,
			'WP Fastest Cache'  => isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ? static function () {
				$GLOBALS['wp_fastest_cache']->deleteCache( true );
			} : null,
			'SiteGround Speed Optimizer' => function_exists( 'sg_cachepress_purge_cache' ) ? 'sg_cachepress_purge_cache' : null,
			'Autoptimize'       => class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ? array( 'autoptimizeCache', 'clearall' ) : null,
			'Breeze'            => defined( 'BREEZE_VERSION' ) ? static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's own purge action.
				do_action( 'breeze_clear_all_cache' );
			} : null,
			'Hummingbird'       => defined( 'WPHB_VERSION' ) ? static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hummingbird's own purge action.
				do_action( 'wphb_clear_page_cache' );
			} : null,
			'Nginx Helper'      => class_exists( 'Nginx_Helper' ) ? static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Nginx Helper's own purge action.
				do_action( 'rt_nginx_helper_purge_all' );
			} : null,
		);
		foreach ( $caches as $name => $callback ) {
			if ( null === $callback ) {
				continue;
			}
			try {
				call_user_func( $callback );
				/* translators: %s: cache plugin name. */
				$done[] = sprintf( __( '%s purged', 'arn-smart-site-utilities-for-elementor' ), $name );
			} catch ( Throwable $error ) {
				unset( $error );
			}
		}
		return $done;
	}

	/** Name of a response header of the home page that shows a server or CDN page cache, or ''. */
	private static function server_cache_header() {
		$response = wp_safe_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 6,
				'redirection' => 2,
			)
		);
		if ( is_wp_error( $response ) ) {
			return '';
		}
		foreach ( array( 'x-cache', 'x-cache-status', 'x-fastcgi-cache', 'x-nginx-cache', 'x-proxy-cache', 'x-litespeed-cache', 'x-varnish', 'x-srcache-fetch-status', 'x-sucuri-cache', 'x-kinsta-cache', 'cf-cache-status' ) as $name ) {
			if ( '' !== (string) wp_remote_retrieve_header( $response, $name ) ) {
				return $name;
			}
		}
		return '';
	}

	/* Runs, log and lock ------------------------------------------------- */

	private static function runs() {
		$runs = get_option( self::RUNS, array() );
		return is_array( $runs ) ? $runs : array();
	}

	private static function find_run( $id ) {
		foreach ( self::runs() as $run ) {
			if ( $run['id'] === $id ) {
				return $run;
			}
		}
		return null;
	}

	/** Remember a new run; the log of runs past the newest five is deleted. */
	private static function add_run( array $job ) {
		global $wpdb;
		$runs   = self::runs();
		$runs[] = array(
			'id'     => $job['run'],
			'time'   => time(),
			'user'   => get_current_user_id(),
			'pairs'  => $job['pairs'],
			'fields' => 0,
			'status' => 'running',
		);
		while ( count( $runs ) > self::MAX_RUNS ) {
			$old = array_shift( $runs );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own log table.
			$wpdb->delete( self::log_table(), array( 'run_id' => $old['id'] ) );
		}
		update_option( self::RUNS, array_values( $runs ), false );
	}

	private static function update_run( $id, array $changes ) {
		$runs = self::runs();
		foreach ( $runs as $index => $run ) {
			if ( $run['id'] === $id ) {
				$runs[ $index ] = array_merge( $run, $changes );
			}
		}
		update_option( self::RUNS, $runs, false );
	}

	/** Runs for the screen, newest first. */
	public static function runs_for_screen() {
		$out = array();
		foreach ( array_reverse( self::runs() ) as $run ) {
			$user  = get_userdata( (int) $run['user'] );
			$out[] = array(
				'id'     => $run['id'],
				'date'   => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $run['time'] ),
				'user'   => $user ? $user->display_name : '',
				'pairs'  => $run['pairs'],
				'fields' => (int) $run['fields'],
				'status' => $run['status'],
			);
		}
		return $out;
	}

	/** True when the change log table exists in its current version. */
	private static function log_ready() {
		global $wpdb;
		$table = self::log_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Whether the log table exists right now.
		return self::DB_VERSION === get_option( self::DB_OPTION ) && $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/** Create the change log table once; called only from the Smart Features screen. */
	private static function install_log() {
		global $wpdb;
		if ( self::log_ready() ) {
			return;
		}
		$table = self::log_table();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id varchar(32) NOT NULL,
			tbl varchar(191) NOT NULL,
			pk_col varchar(64) NOT NULL,
			pk_val varchar(191) NOT NULL,
			col varchar(64) NOT NULL,
			old_value longtext NOT NULL,
			new_hash char(40) NOT NULL,
			PRIMARY KEY  (id),
			KEY run_id (run_id)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * One run or undo at a time; a lock left by a broken run expires after ten minutes.
	 * The lock is one options row "<job>:<time>" that a single INSERT IGNORE adds, so two
	 * runs started at the same moment never both take it. Each step of the job that holds
	 * it moves its time on; a stale lock is taken over only while it still holds the value
	 * read, and the list of runs (RUNS) changes only under the lock.
	 *
	 * @param string $job_id Job ID.
	 * @return bool Whether the job holds the lock now.
	 */
	private static function take_lock( $job_id ) {
		global $wpdb;
		$value = $job_id . ':' . time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic lock row; the options cache would hide another request's row.
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )", self::LOCK, $value ) ) ) {
				return true;
			}
			$held  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `$wpdb->options` WHERE option_name = %s", self::LOCK ) );
			$parts = explode( ':', $held );
			$owner = 2 === count( $parts ) ? $parts[0] : '';
			$since = 2 === count( $parts ) ? (int) $parts[1] : 0;
			if ( $owner === $job_id ) {
				return $held === $value || 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE `$wpdb->options` SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::LOCK, $held ) );
			}
			if ( $since > time() - self::LOCK_SECONDS ) {
				return false;
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM `$wpdb->options` WHERE option_name = %s AND option_value = %s", self::LOCK, $held ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false;
	}

	/**
	 * Gives the lock back, only when the job still holds it.
	 *
	 * @param string $job_id Job ID.
	 */
	private static function release_lock( $job_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock row of take_lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$wpdb->options` WHERE option_name = %s AND option_value LIKE %s", self::LOCK, $wpdb->esc_like( $job_id . ':' ) . '%' ) );
		wp_cache_delete( self::LOCK, 'options' );
	}

	/** Jobs left behind by a closed browser tab are removed after a day. */
	private static function forget_old_jobs() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A handful of temporary job rows.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::JOB_PREFIX ) . '%' ) );
		foreach ( (array) $names as $name ) {
			$job = get_option( $name );
			if ( ! is_array( $job ) || (int) $job['started'] < time() - DAY_IN_SECONDS ) {
				delete_option( $name );
			}
		}
	}

	/* Screen ------------------------------------------------------------- */

	/** Script data for the Smart Features screen. */
	public static function script_data() {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE ),
			'runs'    => self::runs_for_screen(),
			'i18n'    => array(
				'failed'       => __( 'The request failed. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: 1: table number, 2: tables in total, 3: table name. */
				'working'      => __( 'Working on table %1$d of %2$d: %3$s', 'arn-smart-site-utilities-for-elementor' ),
				'scanning'     => __( 'Scanning…', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: 1: fields, 2: replacements. */
				'previewDone'  => __( 'Preview: %1$d fields would change (%2$d replacements). Nothing has been written yet.', 'arn-smart-site-utilities-for-elementor' ),
				'previewNone'  => __( 'Nothing to change: the search text was not found in the chosen tables.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: 1: fields, 2: replacements. */
				'applyDone'    => __( 'Done: %1$d fields changed (%2$d replacements). The run can be undone below.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: fields that were not shown. */
				'more'         => __( '%d more changes are not listed.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: fields left unchanged. */
				'unsafe'       => __( '%d fields hold data that cannot be read safely (custom or damaged serialized data); they were left unchanged.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: fields that could not be written. */
				'writeFailed'  => __( '%d fields could not be written.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: fields skipped because another edit changed them. */
				'writeConflict' => __( '%d fields were left unchanged because another edit changed them.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: table names. */
				'skipped'      => __( 'Tables without a single primary key were skipped: %s', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: 1: fields, 2: replacements. */
				'confirmApply' => __( 'Change %1$d fields (%2$d replacements) in the database now? Make sure you have a backup. The run can be undone afterwards.', 'arn-smart-site-utilities-for-elementor' ),
				'confirmUndo'  => __( 'Undo this run and put the old values back?', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: 1: fields restored, 2: fields skipped. */
				'undoDone'     => __( 'Undone: %1$d fields restored, %2$d skipped because they changed again after the run.', 'arn-smart-site-utilities-for-elementor' ),
				'afterDone'    => __( 'Done automatically:', 'arn-smart-site-utilities-for-elementor' ),
				'afterManual'  => __( 'Still to do:', 'arn-smart-site-utilities-for-elementor' ),
				'noHosts'      => __( 'No uploads addresses on other domains were found.', 'arn-smart-site-utilities-for-elementor' ),
				'local'        => __( 'This site has the file', 'arn-smart-site-utilities-for-elementor' ),
				'notLocal'     => __( 'File not found on this site', 'arn-smart-site-utilities-for-elementor' ),
				'answers'      => __( 'Old address still answers', 'arn-smart-site-utilities-for-elementor' ),
				'dead'         => __( 'Old address does not answer: images are broken', 'arn-smart-site-utilities-for-elementor' ),
				'fix'          => __( 'Use this site\'s address', 'arn-smart-site-utilities-for-elementor' ),
				'external'     => __( 'Looks like another website\'s files, not a leftover of this site: no replacement is offered. You can still enter one below if you are sure.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: addresses found. */
				'addresses'    => __( '%d addresses', 'arn-smart-site-utilities-for-elementor' ),
				'noRuns'       => __( 'No runs yet.', 'arn-smart-site-utilities-for-elementor' ),
				'undo'         => __( 'Undo', 'arn-smart-site-utilities-for-elementor' ),
				'statusDone'   => __( 'Applied', 'arn-smart-site-utilities-for-elementor' ),
				'statusUndone' => __( 'Undone', 'arn-smart-site-utilities-for-elementor' ),
				'statusPartly' => __( 'Partly undone', 'arn-smart-site-utilities-for-elementor' ),
				'statusEmpty'  => __( 'Nothing changed', 'arn-smart-site-utilities-for-elementor' ),
				'statusRunning' => __( 'Stopped before the end', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: fields changed. */
				'fields'       => __( '%d fields', 'arn-smart-site-utilities-for-elementor' ),
				'previewFirst' => __( 'Preview the changes first; the run button opens after a preview of the same settings.', 'arn-smart-site-utilities-for-elementor' ),
				'table'        => __( 'Table', 'arn-smart-site-utilities-for-elementor' ),
				'item'         => __( 'Item', 'arn-smart-site-utilities-for-elementor' ),
				'field'        => __( 'Field', 'arn-smart-site-utilities-for-elementor' ),
				'change'       => __( 'Change', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	public static function render_panel() {
		if ( ! self::user_allowed() ) {
			return;
		}
		self::install_log();
		$tables = self::tables();
		ARNSMESU_Tool_UI::panel_open( 'smart-features-search-replace', __( 'Search & Replace', 'arn-smart-site-utilities-for-elementor' ), __( 'Change an address or a text everywhere in the database: see every change before it is made, undo a run afterwards. Elementor, Divi, WPBakery, Beaver Builder, BeTheme, Bricks, Oxygen, Breakdance and block editor data stay valid.', 'arn-smart-site-utilities-for-elementor' ) );
		?>
		<div class="arnsmesu-sr" data-arnsmesu-sr>
			<div class="arnsmesu-notice"><p><?php esc_html_e( 'Take a database backup before a run. Each run keeps the old value of every field it changes, and the last 5 runs can be undone. The post GUIDs, the site address (siteurl, home), temporary data and login sessions are left out unless you choose otherwise.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>

			<section class="arnsmesu-sr__box">
				<h3><?php esc_html_e( 'Find old addresses', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
				<p class="description"><?php esc_html_e( 'After a move from a staging or old domain, images often still point to the old address. The scan lists uploads addresses on other domains and checks whether they still answer.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<p><button type="button" class="button" data-arnsmesu-sr-scan><?php esc_html_e( 'Scan the database', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				<div data-arnsmesu-sr-hosts></div>
			</section>

			<section class="arnsmesu-sr__box">
				<h3><?php esc_html_e( 'Replace', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
				<div class="arnsmesu-sr__pairs" data-arnsmesu-sr-pairs></div>
				<p><button type="button" class="button-link" data-arnsmesu-sr-add><?php esc_html_e( '+ Add another replacement', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				<div class="arnsmesu-sr__options">
					<label><input type="checkbox" data-arnsmesu-sr-option="case"> <?php esc_html_e( 'Ignore upper and lower case', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<label><input type="checkbox" data-arnsmesu-sr-option="guid"> <?php esc_html_e( 'Also change post GUIDs', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<label><input type="checkbox" data-arnsmesu-sr-option="site_address"> <?php esc_html_e( 'Also change the site address (siteurl and home)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				</div>
				<details class="arnsmesu-sr__tables">
					<summary>
						<?php
						/* translators: %d: number of tables. */
						echo esc_html( sprintf( __( 'Tables (%d, all chosen)', 'arn-smart-site-utilities-for-elementor' ), count( $tables ) ) );
						?>
					</summary>
					<p>
						<button type="button" class="button-link" data-arnsmesu-sr-tables="all"><?php esc_html_e( 'Choose all', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						·
						<button type="button" class="button-link" data-arnsmesu-sr-tables="none"><?php esc_html_e( 'Choose none', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</p>
					<div class="arnsmesu-check-grid">
						<?php foreach ( $tables as $table ) : ?>
							<label><input type="checkbox" value="<?php echo esc_attr( $table ); ?>" data-arnsmesu-sr-table checked> <code><?php echo esc_html( $table ); ?></code></label>
						<?php endforeach; ?>
					</div>
				</details>
				<p class="arnsmesu-sr__actions">
					<button type="button" class="button" data-arnsmesu-sr-preview><?php esc_html_e( 'Preview changes', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<button type="button" class="button button-primary" data-arnsmesu-sr-apply disabled><?php esc_html_e( 'Run replace', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</p>
				<p class="arnsmesu-sr__status" data-arnsmesu-sr-status role="status" aria-live="polite"></p>
				<div data-arnsmesu-sr-result></div>
			</section>

			<section class="arnsmesu-sr__box">
				<h3><?php esc_html_e( 'Recent runs', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
				<div data-arnsmesu-sr-runs></div>
			</section>

			<template data-arnsmesu-sr-pair-template>
				<div class="arnsmesu-sr__pair" data-arnsmesu-sr-pair>
					<input type="text" class="regular-text" data-arnsmesu-sr-search placeholder="<?php esc_attr_e( 'Search for, e.g. https://old-domain.com', 'arn-smart-site-utilities-for-elementor' ); ?>" aria-label="<?php esc_attr_e( 'Search for', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<span aria-hidden="true">→</span>
					<input type="text" class="regular-text" data-arnsmesu-sr-replace placeholder="<?php esc_attr_e( 'Replace with, e.g. https://new-domain.com', 'arn-smart-site-utilities-for-elementor' ); ?>" aria-label="<?php esc_attr_e( 'Replace with', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<button type="button" class="button-link arnsmesu-sr__remove" data-arnsmesu-sr-remove aria-label="<?php esc_attr_e( 'Remove this replacement', 'arn-smart-site-utilities-for-elementor' ); ?>">×</button>
				</div>
			</template>
		</div>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}
}
