<?php
/**
 * Self-test of the private folder of the site-type modules (4.0.0, VDX-F-085, ORT-106 PZ2-ST12-02): whether a file in
 * uploads/arnsmesu-private (ARNSMESU_Protected_Files) opens from the web. Apache, LiteSpeed and IIS read the guard
 * files of the folder; nginx reads none of them, so without a rule in its server block the résumés of job
 * applications, the listing import files and the demo image pack there are served to anyone who has their address.
 * ARN Smart Vendix has the same check for its own folder (uploads/arnvx-private).
 *
 * - The check (run()): for each file type the modules keep (PROBE_TYPES), a probe file with a random token in a folder
 *   of the private folder (access-check/, made with the guard files of every module folder) and a control file with
 *   the same token in the uploads folder. Both are asked for over HTTP like a visitor (no cookies) and removed again.
 *   A probe whose token comes back means the folder is open ("exposed"). A probe that does not come back counts as
 *   protected only when its control came back: when the control did not come back either (this site cannot reach
 *   its own address, a firewall), the result is "unknown", never "protected".
 * - Requests go only to the site's own address (the host and port of the home or siteurl option): the uploads
 *   address, or the content or site address of the same folder when uploads are served from another host (then a
 *   check with no open probe is "unknown": visitors use the other host, which is not asked); a redirect is followed
 *   only to that address. wp_safe_remote_get(), no cookies, a short timeout, a small body. Nothing a visitor or
 *   another user sends goes into an address.
 * - When: an administrator's "Check now" (admin-post, nonce, manage_options) or one WP-Cron event, which an
 *   administrator's admin page schedules while the folder exists and the result is missing or old (a week; a day
 *   while the folder is open or the result unknown), again when the event is an hour overdue. Never on a visitor,
 *   AJAX or REST request.
 * - The result is one option (OPTION): status, time, the types that opened and those that could not be compared,
 *   reason, server and the place it was checked at (place(): a copied or moved site starts with no result). Site
 *   Health shows it (a direct test of the stored result; only a "protected" result younger than a week is good);
 *   while the folder is open the plugin's pages and the dashboard show a notice, while the result is unknown, old or
 *   missing the plugin's pages do; both say what to do for the server, with the nginx location block of the
 *   folder's real address (nginx_rule()).
 *
 * Hooks: init(). Uninstall removes OPTION and the CRON event.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-arnsmesu-protected-files.php';

final class ARNSMESU_Protected_Files_Check {

	/** The stored result (autoloaded: the admin pages of administrators read it). */
	const OPTION = 'arnsmesu_private_check';

	/** The WP-Cron event of a scheduled check. */
	const CRON = 'arnsmesu_private_check';

	/** The admin-post action and nonce of "Check now"; with "_done" the query argument of the page it returns to. */
	const ACTION = 'arnsmesu_private_check';

	/** Folder of the probe files in the private folder. */
	const PROBE_DIR = 'access-check';

	/** Name start of the control files in the uploads folder. */
	const CONTROL_PREFIX = 'arnsmesu-access-check-';

	/**
	 * File types the modules keep in the private folder (résumés, import files and the demo pack) and those of the
	 * same folder of ARN Smart Vendix, plus plain text: an nginx block that serves some types by a regular expression
	 * opens only those.
	 */
	const PROBE_TYPES = array( 'txt', 'pdf', 'docx', 'jpg', 'png', 'webp', 'csv', 'zip' );

	/** Age (seconds) after which a "protected" result is checked again: a week. */
	const FRESH = 604800;

	/** Age (seconds) after which an "exposed" or "unknown" result is checked again: a day. */
	const RECHECK = 86400;

	/** Timeout (seconds) of one request. */
	const TIMEOUT = 5;

	/** Capability that sees the result and runs the check. */
	const CAP = 'manage_options';

	/**
	 * Hooks of the check: its WP-Cron event; in wp-admin "Check now", the scheduling, the notice and the Site Health test.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'site_status_tests' ) );
	}

	/* State ------------------------------------------------------------------------------ */

	/**
	 * Whether a module keeps files in the private folder (the folder is there).
	 *
	 * @return bool
	 */
	public static function in_use() {
		return is_dir( ARNSMESU_Protected_Files::base_dir() );
	}

	/**
	 * The stored result. A result checked at another place (another address or folder: a copied
	 * or moved site brings the option with it) or under another web server counts as none.
	 *
	 * @return array status ('protected', 'exposed', 'unknown'; '' when there is none), time, open (types), unclear
	 *               (types), reason ('', 'address', 'elsewhere', 'loopback', 'unclear', 'write'), detail, server.
	 */
	public static function result() {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) && isset( $stored['place'] ) && self::place() === $stored['place'] ? $stored : array();
		// Checked under another web server (Apache before a move to nginx): no result. A check from the command line
		// knows no web server.
		$software = self::server_software();
		if ( isset( $stored['software'] ) && '' !== $stored['software'] && '' !== $software && $software !== $stored['software'] ) {
			$stored = array();
		}
		$result = array(
			'status'  => '',
			'time'    => 0,
			'open'    => array(),
			'unclear' => array(),
			'reason'  => '',
			'detail'  => '',
			'server'  => '',
		);
		foreach ( array( 'status', 'reason', 'detail', 'server' ) as $key ) {
			$result[ $key ] = isset( $stored[ $key ] ) && is_string( $stored[ $key ] ) ? $stored[ $key ] : '';
		}
		$result['time'] = isset( $stored['time'] ) ? (int) $stored['time'] : 0;
		foreach ( array( 'open', 'unclear' ) as $key ) {
			$types          = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
			$result[ $key ] = array_values( array_intersect( self::PROBE_TYPES, $types ) );
		}
		if ( ! in_array( $result['status'], array( 'protected', 'exposed', 'unknown' ), true ) ) {
			$result['status'] = '';
		}

		return $result;
	}

	/**
	 * Where a result belongs: a hash of the home and siteurl options, of the WordPress and content folders and of the
	 * private folder's inode (a copy on another machine has another one; 0 where the file system gives none). Only
	 * values that are the same on every request and on every server of the site (no upload_dir filter, no machine
	 * name), so WP-Cron, the admin and the servers behind one database see the same place.
	 *
	 * @return string
	 */
	private static function place() {
		$base = ARNSMESU_Protected_Files::base_dir();

		return md5(
			(string) wp_json_encode(
				array(
					(string) get_option( 'home' ),
					(string) get_option( 'siteurl' ),
					wp_normalize_path( ABSPATH ),
					wp_normalize_path( WP_CONTENT_DIR ),
					is_dir( $base ) ? (int) fileinode( $base ) : 0,
				)
			)
		);
	}

	/**
	 * What the screens say of a result: 'protected', 'old' (a "protected" result older than FRESH, or from the
	 * future), 'exposed', 'unknown' or 'none' (no result).
	 *
	 * @param array $result A result (result()).
	 * @return string
	 */
	private static function state( array $result ) {
		if ( '' === $result['status'] ) {
			return 'none';
		}

		return 'protected' === $result['status'] && self::is_stale( $result ) ? 'old' : $result['status'];
	}

	/**
	 * Whether a result needs a new check: none, or older than FRESH ("protected") or RECHECK (otherwise), or from the
	 * future.
	 *
	 * @param array $result A result (result()).
	 * @return bool
	 */
	public static function is_stale( array $result ) {
		if ( empty( $result['status'] ) || empty( $result['time'] ) ) {
			return true;
		}
		$age = time() - (int) $result['time'];

		return $age < 0 || $age > ( 'protected' === $result['status'] ? self::FRESH : self::RECHECK );
	}

	/**
	 * admin_init: an administrator's admin page schedules one check while the private folder exists and its result is
	 * missing or old. An event more than an hour overdue (WP-Cron does not run) is scheduled again; the plugin's pages
	 * show a missing or old result meanwhile (admin_notice()). No check is scheduled within an hour of the last one,
	 * whatever its place: where the place of a result changes from server to server (an inode a FUSE mount gives
	 * anew), checks come at most once an hour. Nothing is requested here.
	 *
	 * @return void
	 */
	public static function maybe_schedule() {
		if ( wp_doing_ajax() || ! current_user_can( self::CAP ) || ! self::in_use() || ! self::is_stale( self::result() ) ) {
			return;
		}
		$stored = get_option( self::OPTION );
		if ( is_array( $stored ) && isset( $stored['time'] ) && abs( time() - (int) $stored['time'] ) < HOUR_IN_SECONDS ) {
			return;
		}
		$next = wp_next_scheduled( self::CRON );
		if ( false !== $next && $next > time() - HOUR_IN_SECONDS ) {
			return;
		}
		if ( false !== $next ) {
			wp_unschedule_event( $next, self::CRON );
		}
		wp_schedule_single_event( time() + 60, self::CRON );
	}

	/* The check -------------------------------------------------------------------------- */

	/**
	 * Checks the private folder (check()) and stores the result with its place (place()) and the web server it ran
	 * under; with no private folder the stored result goes. The WP-Cron event and "Check now" call it.
	 *
	 * @return array The result (check()).
	 */
	public static function run() {
		$result = self::check();
		if ( 'unused' === $result['status'] ) {
			delete_option( self::OPTION );
		} else {
			update_option(
				self::OPTION,
				array_merge(
					$result,
					array(
						'place'    => self::place(),
						'software' => self::server_software(),
					)
				),
				true
			);
		}

		return $result;
	}

	/**
	 * Asks for a probe and a control file of each type over HTTP (see the file comment) and removes them again.
	 *
	 * @return array status ('unused' without the private folder, 'exposed', 'unknown', 'protected'), time, open (types
	 *               whose probe came back), unclear (types whose probe and control did not), reason ('address': the
	 *               uploads folder has no address on this site; 'elsewhere': no probe opened on the site's address,
	 *               but the uploads address of WordPress is on another host, which was not asked; 'loopback': a
	 *               request failed; 'unclear'; 'write': a test file could not be written), detail (the request error,
	 *               or the other host), server ('nginx', 'apache', 'litespeed', 'iis' or '').
	 */
	public static function check() {
		$result = array(
			'status'  => 'unused',
			'time'    => time(),
			'open'    => array(),
			'unclear' => array(),
			'reason'  => '',
			'detail'  => '',
			'server'  => self::server_software(),
		);
		if ( ! self::in_use() ) {
			return $result;
		}
		$result['status'] = 'unknown';
		$urls             = self::urls();
		if ( null === $urls ) {
			$result['reason'] = 'address';
			return $result;
		}
		try {
			$id    = bin2hex( random_bytes( 8 ) );
			$token = bin2hex( random_bytes( 16 ) );
		} catch ( Exception $exception ) {
			$result['reason'] = 'write';
			return $result;
		}

		$probe_dir = ARNSMESU_Protected_Files::sub_dir( self::PROBE_DIR );
		$content   = 'ARN Smart Site Utilities private folder check ' . $token . "\n";
		$files     = array();
		$written   = array();
		try {
			if ( ! ARNSMESU_Protected_Files::protect( self::PROBE_DIR ) ) {
				$result['reason'] = 'write';
				return $result;
			}
			foreach ( self::PROBE_TYPES as $type ) {
				$probe   = 'access-check-' . $id . '.' . $type;
				$control = self::CONTROL_PREFIX . $id . '.' . $type;
				$files[ $type ] = array(
					'probe'   => $urls['private'] . self::PROBE_DIR . '/' . $probe,
					'control' => $urls['uploads'] . $control,
				);
				foreach ( array( $probe_dir . '/' . $probe, $urls['dir'] . '/' . $control ) as $path ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A small test file of this check in the uploads folder, removed below.
					$bytes = file_put_contents( $path, $content, LOCK_EX );
					if ( false !== $bytes ) {
						$written[] = $path;
					}
					if ( strlen( $content ) !== $bytes ) {
						$result['reason'] = 'write';
						return $result;
					}
				}
			}

			$header = '';
			foreach ( $files as $type => $addresses ) {
				$control = self::fetch( $addresses['control'], $token, $urls['hosts'] );
				$probe   = '' === $control['error'] ? self::fetch( $addresses['probe'], $token, $urls['hosts'] ) : $control;
				if ( '' !== $probe['error'] ) {
					$result['reason'] = 'loopback';
					$result['detail'] = $probe['error'];
					break;
				}
				if ( '' === $header ) {
					$header = $probe['server'];
				}
				if ( $probe['found'] ) {
					$result['open'][] = $type;
				} elseif ( ! $control['found'] ) {
					$result['unclear'][] = $type;
				}
			}
			$server = self::server_name( $header );
			if ( '' !== $server ) {
				$result['server'] = $server;
			}
		} finally {
			foreach ( $written as $path ) {
				wp_delete_file( $path );
			}
		}

		if ( ! empty( $result['open'] ) ) {
			$result['status'] = 'exposed';
			$result['reason'] = '';
			$result['detail'] = '';
		} elseif ( '' === $result['reason'] && ! empty( $result['unclear'] ) ) {
			$result['reason'] = 'unclear';
		} elseif ( '' === $result['reason'] && '' !== $urls['elsewhere'] ) {
			// Visitors get the files from the uploads address on the other host, which may serve the folder.
			$result['reason'] = 'elsewhere';
			$result['detail'] = $urls['elsewhere'];
		} elseif ( '' === $result['reason'] ) {
			$result['status'] = 'protected';
		}

		return $result;
	}

	/**
	 * The addresses of the check: the uploads folder on this site's own address.
	 *
	 * @return array|null uploads (address of the uploads folder, trailing slash), private (of the private folder,
	 *                    trailing slash), path (path part of private), dir (uploads folder), hosts (own_hosts()),
	 *                    elsewhere (the host of WordPress's uploads address when that is not on the site's own address
	 *                    and the content or site address is asked instead; '' otherwise); null when none of the
	 *                    uploads, content and site addresses of the folder is on the site's own address.
	 */
	private static function urls() {
		$uploads    = wp_upload_dir( null, false );
		$dir        = wp_normalize_path( untrailingslashit( (string) $uploads['basedir'] ) );
		$hosts      = self::own_hosts();
		$published  = self::full_url( (string) $uploads['baseurl'] );
		$elsewhere  = self::own_url( $published . '/', $hosts ) ? '' : strtolower( (string) wp_parse_url( $published, PHP_URL_HOST ) );
		$candidates = array( $published );
		foreach ( array( 'content' => WP_CONTENT_DIR, 'site' => ABSPATH ) as $kind => $root ) {
			$root = wp_normalize_path( untrailingslashit( (string) $root ) );
			if ( '' !== $root && 0 === strpos( $dir . '/', $root . '/' ) ) {
				$relative     = substr( $dir, strlen( $root ) );
				$candidates[] = 'content' === $kind ? content_url( $relative ) : site_url( $relative );
			}
		}
		foreach ( $candidates as $candidate ) {
			$candidate = self::full_url( $candidate );
			if ( self::own_url( $candidate . '/', $hosts ) ) {
				$private = $candidate . '/' . ARNSMESU_Protected_Files::BASE_DIR . '/';

				return array(
					'uploads'   => $candidate . '/',
					'private'   => $private,
					'path'      => (string) wp_parse_url( $private, PHP_URL_PATH ),
					'dir'       => $dir,
					'hosts'     => $hosts,
					'elsewhere' => $elsewhere,
				);
			}
		}

		return null;
	}

	/**
	 * An address without trailing slash, with the scheme of home when it starts with "//".
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function full_url( $url ) {
		$url = untrailingslashit( $url );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = wp_parse_url( home_url(), PHP_URL_SCHEME ) . ':' . $url;
		}

		return $url;
	}

	/**
	 * The site's own addresses: host and port of the home and siteurl options (not of the home_url and site_url
	 * filters), as "host:port"; both 80 and 443 for an address without a port, so a redirect between http and https
	 * stays on the site.
	 *
	 * @return string[]
	 */
	private static function own_hosts() {
		$hosts = array();
		foreach ( array( (string) get_option( 'home' ), (string) get_option( 'siteurl' ) ) as $address ) {
			$host = strtolower( (string) wp_parse_url( $address, PHP_URL_HOST ) );
			if ( '' === $host ) {
				continue;
			}
			$port = wp_parse_url( $address, PHP_URL_PORT );
			if ( null === $port || false === $port ) {
				$hosts[] = $host . ':80';
				$hosts[] = $host . ':443';
			} else {
				$hosts[] = $host . ':' . (int) $port;
			}
		}

		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Whether an address is an http or https address on one of the site's own addresses (own_hosts()).
	 *
	 * @param string   $url   Address.
	 * @param string[] $hosts own_hosts().
	 * @return bool
	 */
	private static function own_url( $url, array $hosts ) {
		$parts  = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );

		return in_array( strtolower( $parts['host'] ) . ':' . $port, $hosts, true );
	}

	/**
	 * Asks for a test file like a visitor: no cookies, the site as referrer, a small body; a redirect is followed (at
	 * most twice) only to the site's own address.
	 *
	 * @param string   $url   Address of the file.
	 * @param string   $token The token of the file.
	 * @param string[] $hosts own_hosts().
	 * @return array found (the token came back), error (the request failed: its message; '' otherwise), server (the
	 *               Server header, lower case).
	 */
	private static function fetch( $url, $token, array $hosts ) {
		$answer = array(
			'found'  => false,
			'error'  => '',
			'server' => '',
		);
		for ( $hop = 0; $hop < 3; $hop++ ) {
			if ( ! self::own_url( $url, $hosts ) ) {
				return $answer;
			}
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => 4096,
					/** This filter is documented in wp-includes/cron.php */
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core defines this filter for requests to the local site.
					'sslverify'           => apply_filters( 'https_local_ssl_verify', false ),
					'headers'             => array(
						'Referer'       => home_url( '/' ),
						'Cache-Control' => 'no-cache',
					),
					'cookies'             => array(),
				)
			);
			if ( is_wp_error( $response ) ) {
				$answer['error'] = substr( sanitize_text_field( $response->get_error_message() ), 0, 200 );
				if ( '' === $answer['error'] ) {
					$answer['error'] = $response->get_error_code();
				}
				return $answer;
			}
			$server           = wp_remote_retrieve_header( $response, 'server' );
			$answer['server'] = strtolower( is_string( $server ) ? $server : '' );
			$code             = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 300 && $code < 400 ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				$location = is_array( $location ) ? (string) end( $location ) : (string) $location;
				if ( '' === $location ) {
					return $answer;
				}
				$url = WP_Http::make_absolute_url( $location, $url );
				continue;
			}
			$answer['found'] = false !== strpos( (string) wp_remote_retrieve_body( $response ), $token );

			return $answer;
		}

		return $answer;
	}

	/**
	 * The web server PHP runs under, from WordPress's own globals (wp-includes/vars.php).
	 *
	 * @return string 'nginx', 'apache', 'litespeed', 'iis' or ''.
	 */
	private static function server_software() {
		global $is_nginx, $is_apache, $is_IIS, $is_iis7;
		if ( ! empty( $is_nginx ) ) {
			return 'nginx';
		}
		if ( ! empty( $is_IIS ) || ! empty( $is_iis7 ) ) {
			return 'iis';
		}
		if ( ! empty( $is_apache ) ) {
			$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
			return false !== strpos( $software, 'litespeed' ) ? 'litespeed' : 'apache';
		}

		return '';
	}

	/**
	 * The web server of a Server header (the one that served the test files, also when it stands in front of PHP's).
	 *
	 * @param string $header Server header, lower case.
	 * @return string 'nginx', 'apache', 'litespeed', 'iis' or ''.
	 */
	private static function server_name( $header ) {
		$names = array(
			'nginx'         => 'nginx',
			'openresty'     => 'nginx',
			'litespeed'     => 'litespeed',
			'apache'        => 'apache',
			'microsoft-iis' => 'iis',
		);
		foreach ( $names as $needle => $name ) {
			if ( false !== strpos( (string) $header, $needle ) ) {
				return $name;
			}
		}

		return '';
	}

	/* What to do ------------------------------------------------------------------------- */

	/**
	 * The path part of the private folder's address on this site (from its uploads address when that is not on the
	 * site's own address), as nginx matches it. On a site of a subdirectory network nginx's rewrite of
	 * "/<site>/wp-…" to the main files runs before the location blocks, so the site's part is left out.
	 *
	 * @return string With leading and trailing slash.
	 */
	public static function private_path() {
		$urls = self::urls();
		if ( null !== $urls ) {
			$path = $urls['path'];
		} else {
			$path = self::published_path();
		}
		$path = '/' . trim( rawurldecode( $path ), '/' ) . '/';
		if ( is_multisite() && ! is_subdomain_install() && ! is_main_site() ) {
			$site    = get_site();
			$network = get_network();
			if ( $site && $network && $site->path !== $network->path && 0 === strpos( $path, $site->path ) ) {
				$path = $network->path . substr( $path, strlen( $site->path ) );
			}
		}

		return $path;
	}

	/**
	 * The path part of the private folder's address under WordPress's uploads address.
	 *
	 * @return string
	 */
	private static function published_path() {
		$uploads = wp_upload_dir( null, false );

		return (string) wp_parse_url( untrailingslashit( (string) $uploads['baseurl'] ) . '/' . ARNSMESU_Protected_Files::BASE_DIR . '/', PHP_URL_PATH );
	}

	/**
	 * The nginx location block that refuses the private folder: a "^~" prefix location, which wins over the regular
	 * expression locations of static files. A path with characters nginx would split on is quoted.
	 *
	 * @param string $path Path of the folder's address (private_path()).
	 * @return string
	 */
	public static function nginx_rule( $path ) {
		$path = '/' . trim( (string) $path, '/' ) . '/';
		if ( 1 !== preg_match( '#^[A-Za-z0-9/._~-]+$#', $path ) ) {
			$path = '"' . addcslashes( $path, '"\\' ) . '"';
		}

		return 'location ^~ ' . $path . " {\n\tdeny all;\n}";
	}

	/**
	 * For a network: one regular expression location that refuses the private folder of every site (the main site's
	 * uploads/arnsmesu-private and each site's uploads/sites/<n>/arnsmesu-private). '' when the path has characters this
	 * rule does not write.
	 *
	 * @param string $path Path of the folder's address on this site (private_path()).
	 * @return string
	 */
	public static function nginx_network_rule( $path ) {
		$path    = '/' . trim( (string) $path, '/' );
		$suffix  = '/' . ARNSMESU_Protected_Files::BASE_DIR;
		$uploads = substr( $path, 0, -strlen( $suffix ) );
		if ( $suffix !== substr( $path, -strlen( $suffix ) ) || 1 !== preg_match( '#^[A-Za-z0-9/._~-]*$#', $uploads ) ) {
			return '';
		}
		$uploads = (string) preg_replace( '#/sites/[0-9]+$#', '', $uploads );

		return 'location ~ ^' . preg_quote( $uploads ) . '/(sites/[0-9]+/)?' . preg_quote( ARNSMESU_Protected_Files::BASE_DIR ) . "/ {\n\tdeny all;\n}";
	}

	/**
	 * What the administrator does on this server, each with the text to copy.
	 *
	 * @param string $server 'nginx', 'apache', 'litespeed', 'iis' or '' (all of them).
	 * @return array[] text, code.
	 */
	public static function solutions( $server ) {
		$path      = self::private_path();
		$solutions = array();
		$urls      = self::urls();
		$uploads   = wp_upload_dir( null, false );
		$elsewhere = null !== $urls ? $urls['elsewhere'] : strtolower( (string) wp_parse_url( self::full_url( (string) $uploads['baseurl'] ), PHP_URL_HOST ) );
		if ( '' !== $elsewhere ) {
			$solutions[] = array(
				/* translators: %s: host name of the uploads address, such as static.example.com. */
				'text' => sprintf( __( 'The uploads address of this site is on %s. The server that answers there must refuse the private folder too; on nginx, with this block in its server block.', 'arn-smart-site-utilities-for-elementor' ), $elsewhere ),
				'code' => self::nginx_rule( rawurldecode( self::published_path() ) ),
			);
		}
		if ( in_array( $server, array( 'nginx', 'apache', 'litespeed', '' ), true ) ) {
			$solutions[] = array(
				'text' => __( 'nginx: add this block to the server block of this site (in a hosting panel: the additional nginx directives of the domain), above the other location blocks, and reload nginx. When nginx serves the files in front of Apache, it is needed there too.', 'arn-smart-site-utilities-for-elementor' ),
				'code' => self::nginx_rule( $path ),
			);
			$network = is_multisite() ? self::nginx_network_rule( $path ) : '';
			if ( '' !== $network ) {
				$solutions[] = array(
					'text' => __( 'nginx on a network: this one block covers the private folders of every site of the network. It is a regular expression, so it must come before the other regular expression location blocks.', 'arn-smart-site-utilities-for-elementor' ),
					'code' => $network,
				);
			}
		}
		if ( in_array( $server, array( 'apache', 'litespeed', '' ), true ) ) {
			$solutions[] = array(
				'text' => __( 'Apache or LiteSpeed: the folder has an .htaccess file that refuses every request, but the server does not apply it (AllowOverride None). Let the server read it, or add this to the configuration of the site and restart the server.', 'arn-smart-site-utilities-for-elementor' ),
				'code' => '<Directory "' . ARNSMESU_Protected_Files::base_dir() . "\">\n\tRequire all denied\n</Directory>",
			);
		}
		if ( in_array( $server, array( 'iis', '' ), true ) ) {
			$solutions[] = array(
				'text' => __( 'IIS: the web.config file of the folder needs the URL Authorization feature of IIS. Without it, add this to the web.config file of the site.', 'arn-smart-site-utilities-for-elementor' ),
				'code' => "<configuration>\n\t<system.webServer>\n\t\t<security>\n\t\t\t<requestFiltering>\n\t\t\t\t<hiddenSegments>\n\t\t\t\t\t<add segment=\"" . ARNSMESU_Protected_Files::BASE_DIR . "\" />\n\t\t\t\t</hiddenSegments>\n\t\t\t</requestFiltering>\n\t\t</security>\n\t</system.webServer>\n</configuration>",
			);
		}

		return $solutions;
	}

	/* Screens ---------------------------------------------------------------------------- */

	/**
	 * The address of "Check now".
	 *
	 * @return string
	 */
	public static function check_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	/**
	 * admin-post: "Check now" of an administrator; back to the page it came from.
	 *
	 * @return void
	 */
	public static function handle_check() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		self::run();
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'site-health.php' );
		}
		wp_safe_redirect( add_query_arg( self::ACTION . '_done', '1', remove_query_arg( self::ACTION . '_done', $back ) ) );
		exit;
	}

	/**
	 * admin_notices: the notice of the result for administrators. Right after "Check now", on the page it returned
	 * to; otherwise while the folder is open on the plugin's pages (its menu, ARN Utilities) and the dashboard, and on
	 * the plugin's pages while the result is unknown, old or missing (WP-Cron may not run).
	 *
	 * @return void
	 */
	public static function admin_notice() {
		if ( ! current_user_can( self::CAP ) || ! self::in_use() ) {
			return;
		}
		$state = self::state( self::result() );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses whether the stored result is shown.
		$done   = isset( $_GET[ self::ACTION . '_done' ] );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$own    = $screen instanceof WP_Screen && 'arn-smart-site-utilities-for-elementor' === $screen->parent_base;
		$home   = $screen instanceof WP_Screen && 'dashboard' === $screen->id;
		if ( ! $done && ! ( 'exposed' === $state && ( $own || $home ) ) && ! ( 'protected' !== $state && $own ) ) {
			return;
		}
		self::print_notice();
	}

	/**
	 * The notice of the stored result (admin_notice()).
	 *
	 * @return void
	 */
	public static function print_notice() {
		$result = self::result();
		$state  = self::state( $result );
		if ( 'protected' === $state ) {
			echo '<div class="notice notice-success"><p>' . esc_html( self::summary( $result ) ) . '</p></div>';
			return;
		}
		$class = 'exposed' === $state ? 'notice-error' : 'notice-warning';
		echo '<div class="notice ' . esc_attr( $class ) . '">';
		echo '<p><strong>' . esc_html( self::title( $result ) ) . '</strong> ' . esc_html( self::summary( $result ) ) . '</p>';
		self::print_solutions( $result );
		echo '<p><a class="button button-primary" href="' . esc_url( self::check_url() ) . '">' . esc_html( 'none' === $state ? __( 'Check now', 'arn-smart-site-utilities-for-elementor' ) : __( 'Check again', 'arn-smart-site-utilities-for-elementor' ) ) . '</a> <a class="button" href="' . esc_url( admin_url( 'site-health.php' ) ) . '">' . esc_html__( 'Site Health', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * The solutions of a result as paragraphs with a read-only text box to copy from.
	 *
	 * @param array $result A result (result()).
	 * @return void
	 */
	private static function print_solutions( array $result ) {
		foreach ( self::solutions( $result['server'] ) as $solution ) {
			$rows = substr_count( $solution['code'], "\n" ) + 1;
			echo '<p>' . esc_html( $solution['text'] ) . '</p>';
			echo '<p><textarea class="large-text code" readonly rows="' . (int) $rows . '" aria-label="' . esc_attr( $solution['text'] ) . '">' . esc_textarea( $solution['code'] ) . '</textarea></p>';
		}
	}

	/**
	 * The heading of a result.
	 *
	 * @param array $result A result (result()).
	 * @return string
	 */
	private static function title( array $result ) {
		switch ( self::state( $result ) ) {
			case 'protected':
				return __( 'The private files of ARN Smart Site Utilities are protected', 'arn-smart-site-utilities-for-elementor' );
			case 'old':
				return __( 'The last check of the private files of ARN Smart Site Utilities is old', 'arn-smart-site-utilities-for-elementor' );
			case 'exposed':
				return __( 'ARN Smart Site Utilities: private files can be opened from the web', 'arn-smart-site-utilities-for-elementor' );
			case 'unknown':
				return __( 'ARN Smart Site Utilities could not confirm that its private files are protected', 'arn-smart-site-utilities-for-elementor' );
			default:
				return __( 'The private files of ARN Smart Site Utilities have not been checked yet', 'arn-smart-site-utilities-for-elementor' );
		}
	}

	/**
	 * One or two sentences on a result: what was found, when and why.
	 *
	 * @param array $result A result (result()).
	 * @return string
	 */
	private static function summary( array $result ) {
		$when = $result['time'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $result['time'] ) : '';
		switch ( self::state( $result ) ) {
			case 'protected':
				/* translators: %s: date and time of the check. */
				return sprintf( __( 'No test file in the private folder (uploads/arnsmesu-private) opened from the web when it was checked on %s.', 'arn-smart-site-utilities-for-elementor' ), $when );
			case 'old':
				/* translators: %s: date and time of the check. */
				return sprintf( __( 'No test file in the private folder (uploads/arnsmesu-private) opened from the web when it was checked on %s, but that check is more than a week old and no newer check has run (WP-Cron may not run on this site). Check again.', 'arn-smart-site-utilities-for-elementor' ), $when );
			case 'exposed':
				/* translators: 1: date and time of the check, 2: file types, such as "pdf, jpg". */
				return sprintf( __( 'Files in uploads/arnsmesu-private, such as the résumés of job applications and listing import files, were served to a visitor who was not signed in when it was checked on %1$s (file types that opened: %2$s). Anyone who has the address of such a file can download it until the server refuses the folder.', 'arn-smart-site-utilities-for-elementor' ), $when, implode( ', ', $result['open'] ) );
			case 'unknown':
				return self::reason_text( $result ) . ' ' . __( 'Until a check succeeds, treat the folder as open and make sure the server refuses it.', 'arn-smart-site-utilities-for-elementor' );
			default:
				return __( 'The résumés of job applications and listing import files in uploads/arnsmesu-private have not been checked on this site and at this address yet. A check runs on its own when WP-Cron runs; it can also be run now. Until then, make sure the server refuses the folder.', 'arn-smart-site-utilities-for-elementor' );
		}
	}

	/**
	 * Why a result is unknown.
	 *
	 * @param array $result A result (result()).
	 * @return string
	 */
	private static function reason_text( array $result ) {
		switch ( $result['reason'] ) {
			case 'address':
				return __( 'The uploads folder is served from another address than this site, so its files were not asked for.', 'arn-smart-site-utilities-for-elementor' );
			case 'elsewhere':
				/* translators: %s: host name of the uploads address, such as static.example.com. */
				return sprintf( __( 'No test file opened from the address of this site, but visitors get the uploads from %s, which was not asked for.', 'arn-smart-site-utilities-for-elementor' ), $result['detail'] );
			case 'loopback':
				/* translators: %s: error message of the request. */
				return sprintf( __( 'This site could not reach its own address (%s).', 'arn-smart-site-utilities-for-elementor' ), $result['detail'] );
			case 'unclear':
				/* translators: %s: file types, such as "zip, csv". */
				return sprintf( __( 'The server refused the test files in the uploads folder too, so the private folder could not be compared (file types: %s).', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $result['unclear'] ) );
			default:
				return __( 'The test files could not be written to the uploads folder.', 'arn-smart-site-utilities-for-elementor' );
		}
	}

	/**
	 * site_status_tests: the Site Health test of the private folder.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function site_status_tests( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}
		$tests['direct']['arnsmesu_private_files'] = array(
			'label' => __( 'ARN Smart Site Utilities private files', 'arn-smart-site-utilities-for-elementor' ),
			'test'  => array( __CLASS__, 'site_health_test' ),
		);

		return $tests;
	}

	/**
	 * The Site Health test: the stored result, no request (the WP-Cron event and "Check now" make one). Only a fresh
	 * "protected" result is good.
	 *
	 * @return array
	 */
	public static function site_health_test() {
		$test = array(
			'label'       => __( 'ARN Smart Site Utilities keeps no private files on this site yet', 'arn-smart-site-utilities-for-elementor' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'arn-smart-site-utilities-for-elementor' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'The résumés of job applications and listing import files are kept in uploads/arnsmesu-private, which the web server must refuse to serve. That folder is not there yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>',
			'actions'     => '',
			'test'        => 'arnsmesu_private_files',
		);
		if ( ! self::in_use() ) {
			return $test;
		}
		$result         = self::result();
		$state          = self::state( $result );
		$test['label']  = self::title( $result );
		$test['status'] = 'protected' === $state ? 'good' : ( 'exposed' === $state ? 'critical' : 'recommended' );
		if ( 'good' !== $test['status'] ) {
			$test['badge']['color'] = 'exposed' === $state ? 'red' : 'orange';
		}
		ob_start();
		echo '<p>' . esc_html( self::summary( $result ) ) . '</p>';
		if ( 'protected' !== $state ) {
			self::print_solutions( $result );
		}
		$test['description'] = (string) ob_get_clean();
		$test['actions']     = '<p><a href="' . esc_url( self::check_url() ) . '">' . esc_html__( 'Check now', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';

		return $test;
	}
}
