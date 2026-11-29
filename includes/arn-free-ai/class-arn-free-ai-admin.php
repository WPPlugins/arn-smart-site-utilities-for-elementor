<?php
/**
 * ARN Free AI settings screen (Settings → ARN Free AI), its form handlers and AJAX; on a multisite network also the
 * network screen (Network Admin → Settings → ARN Free AI, 1.0.8) that shares one AI connection with chosen sites.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Admin { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const PAGE         = 'arn-free-ai-settings';
	const NETWORK_PAGE = 'arn-free-ai-network';

	/**
	 * Most sites the network screen lists (1.0.8): one screen of check boxes stays usable on very large networks. The
	 * list shows each site's address, a field of the site row itself, so listing does not switch to every site to read
	 * its name. Sites after the first 1000 of the network cannot be chosen there.
	 */
	const SITE_LIMIT = 1000;

	/**
	 * A pasted API key: printable ASCII without spaces, at most 1024 characters, with
	 * surrounding white space allowed. The key is validated, never rewritten.
	 */
	const KEY_PATTERN = '/^\s*[\x21-\x7E]{0,1024}\s*$/D';

	/**
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Network settings page hook suffix (1.0.8).
	 *
	 * @var string
	 */
	private static $network_hook = '';

	/**
	 * Registers the admin hooks; the network screen's hooks only on a multisite network (1.0.8).
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'upgrade' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_arn_free_ai_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_arn_free_ai_cleanup', array( __CLASS__, 'confirm_cleanup' ) );
		add_action( 'admin_post_arn_free_ai_delete_all', array( __CLASS__, 'delete_all' ) );
		add_action( 'wp_ajax_arn_free_ai_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_arn_free_ai_models', array( __CLASS__, 'ajax_models' ) );
		add_action( 'wp_ajax_arn_free_ai_remove_key', array( __CLASS__, 'ajax_remove_key' ) );
		add_action( 'wp_ajax_arn_free_ai_clear_usage', array( __CLASS__, 'ajax_clear_usage' ) );
		add_filter( 'wpmu_drop_tables', array( 'ARN_Free_AI_Usage', 'drop_tables' ), 10, 2 );

		if ( is_multisite() ) {
			add_action( 'network_admin_menu', array( __CLASS__, 'network_menu' ) );
			add_action( 'admin_post_arn_free_ai_network_save', array( __CLASS__, 'network_save' ) );
			add_action( 'admin_post_arn_free_ai_network_delete', array( __CLASS__, 'network_delete' ) );
			add_action( 'wp_ajax_arn_free_ai_network_test', array( __CLASS__, 'ajax_network_test' ) );
			add_action( 'wp_ajax_arn_free_ai_network_models', array( __CLASS__, 'ajax_network_models' ) );
			add_action( 'wp_ajax_arn_free_ai_network_remove_key', array( __CLASS__, 'ajax_network_remove_key' ) );
		}
	}

	/**
	 * Settings → ARN Free AI, only while at least one ARN Free plugin is registered
	 * (a plugin that steps aside for its Pro version does not register).
	 */
	public static function menu() {
		if ( ! ARN_Free_AI::products() ) {
			return;
		}

		self::$hook = (string) add_options_page(
			'ARN Free AI',
			'ARN Free AI',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);

		if ( '' !== self::$hook ) {
			add_action( 'load-' . self::$hook, array( 'ARN_Free_AI_Usage', 'cleanup' ) );
		}
	}

	/**
	 * Network Admin → Settings → ARN Free AI (1.0.8), by the same rule as the site menu: only while an ARN Free
	 * plugin is registered, which in the network admin means one is network-active.
	 */
	public static function network_menu() {
		if ( ! ARN_Free_AI::products() ) {
			return;
		}

		self::$network_hook = (string) add_submenu_page(
			'settings.php',
			'ARN Free AI',
			'ARN Free AI',
			'manage_network_options',
			self::NETWORK_PAGE,
			array( __CLASS__, 'render_network' )
		);
	}

	/**
	 * Address of the network screen (1.0.8).
	 *
	 * @return string
	 */
	public static function network_url() {
		return network_admin_url( 'settings.php?page=' . self::NETWORK_PAGE );
	}

	/**
	 * Creates the ledger table, moves keys saved by 1.0.6 and earlier to the site key and runs
	 * pending migrations on an administrator's wp-admin screen (never during AJAX).
	 */
	public static function upgrade() {
		if ( wp_doing_ajax() || ! ARN_Free_AI::products() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		ARN_Free_AI_Usage::ready();
		ARN_Free_AI_Vault::upgrade();
		ARN_Free_AI_Migration::maybe_run();
	}

	/**
	 * Loads the screen's own CSS and JavaScript on the settings page and the network settings page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		$network = '' !== self::$network_hook && $hook === self::$network_hook;
		if ( ! $network && ( '' === self::$hook || $hook !== self::$hook ) ) {
			return;
		}

		// The network screen's AJAX actions and nonces are its own (1.0.8); it has no usage history to clear.
		$prefix = $network ? 'arn_free_ai_network_' : 'arn_free_ai_';
		$nonces = array(
			'test'       => wp_create_nonce( $prefix . 'test' ),
			'models'     => wp_create_nonce( $prefix . 'models' ),
			'remove_key' => wp_create_nonce( $prefix . 'remove_key' ),
		);
		if ( ! $network ) {
			$nonces['clear_usage'] = wp_create_nonce( 'arn_free_ai_clear_usage' );
		}

		wp_enqueue_style( 'arn-free-ai-admin', plugins_url( 'admin.css', __FILE__ ), array(), ARN_Free_AI::VERSION );
		wp_enqueue_script( 'arn-free-ai-admin', plugins_url( 'admin.js', __FILE__ ), array(), ARN_Free_AI::VERSION, true );
		wp_localize_script(
			'arn-free-ai-admin',
			'arnFreeAi',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'network' => $network ? '1' : '',
				'nonces'  => $nonces,
				'text'    => array(
					'working'     => __( 'Working…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'      => __( 'The request failed. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
					'removeKey'   => __( 'Remove the saved key for this provider?', 'arn-smart-site-utilities-for-elementor' ),
					'clearUsage'  => __( 'Delete the whole AI usage history of this site?', 'arn-smart-site-utilities-for-elementor' ),
					'keySource'   => array(
						'none'     => __( 'No key yet', 'arn-smart-site-utilities-for-elementor' ),
						'constant' => __( 'Key from wp-config.php', 'arn-smart-site-utilities-for-elementor' ),
					),
					'modelsFound' => __( 'Pick a model from the list in the Model ID box.', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/**
	 * Draws the settings screen. A site that uses the network's connection (1.0.8) shows it read-only.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = isset( $_GET['arn_free_ai_notice'] ) ? sanitize_key( wp_unslash( $_GET['arn_free_ai_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: picks one fixed message after a redirect.
		$view   = require __DIR__ . '/view-admin.php';

		$view( ARN_Free_AI::effective(), ARN_Free_AI_Providers::all(), ARN_Free_AI::products(), $notice, ARN_Free_AI::shared() ? 'shared' : 'site' );
	}

	/**
	 * Draws the network screen (1.0.8). The registered plugins are not listed there: "AI allowed" stays a site setting.
	 */
	public static function render_network() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		$notice = isset( $_GET['arn_free_ai_notice'] ) ? sanitize_key( wp_unslash( $_GET['arn_free_ai_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: picks one fixed message after a redirect.
		$view   = require __DIR__ . '/view-admin.php';

		$view( ARN_Free_AI::network_settings(), ARN_Free_AI_Providers::all(), array(), $notice, 'network' );
	}

	/**
	 * Sites of the current network for the network screen's list, at most SITE_LIMIT, without sites marked deleted.
	 *
	 * @return WP_Site[]
	 */
	public static function network_sites() {
		return get_sites(
			array(
				'network_id' => get_current_network_id(),
				'deleted'    => 0,
				'number'     => self::SITE_LIMIT,
			)
		);
	}

	/**
	 * Saves the settings form. On a site that uses the network's connection (1.0.8) the form has only the "AI allowed"
	 * switches, and only they are saved: the site's own connection settings stay as they are.
	 */
	public static function save() {
		self::require_manager();
		check_admin_referer( 'arn_free_ai_save' );

		$revision = self::posted_revision();
		if ( ARN_Free_AI::shared() ) {
			$products = isset( $_POST['arn_free_ai']['products'] ) ? map_deep( wp_unslash( $_POST['arn_free_ai']['products'] ), 'sanitize_key' ) : array();
			if ( ! self::scalar_list( $products ) ) {
				self::back( 'arn_free_ai_input' );
			}

			$saved = ARN_Free_AI::update(
				static function ( $settings ) use ( $products, $revision ) {
					if ( (string) $settings['revision'] !== $revision ) {
						return new WP_Error( 'arn_free_ai_stale', '' );
					}

					return self::apply_products( $settings, array( 'products' => $products ) );
				}
			);

			self::back( is_wp_error( $saved ) ? $saved->get_error_code() : 'saved' );
		}

		$input = self::posted_connection( 'site' );
		$saved = ARN_Free_AI::update(
			static function ( $settings ) use ( $input, $revision ) {
				if ( (string) $settings['revision'] !== $revision ) {
					return new WP_Error( 'arn_free_ai_stale', '' );
				}

				return self::apply( $settings, $input );
			}
		);

		self::back( is_wp_error( $saved ) ? $saved->get_error_code() : 'saved' );
	}

	/**
	 * Saves the network screen (1.0.8): sharing on or off, the sites given the connection and the connection itself,
	 * with the network administrator's capability, the network nonce, the revision check and the network lock.
	 */
	public static function network_save() {
		self::require_network_manager();
		check_admin_referer( 'arn_free_ai_network_save' );

		$revision = self::posted_revision();
		$input    = self::posted_connection( 'network' );
		if ( ( isset( $input['enabled'] ) && ! is_scalar( $input['enabled'] ) ) || ( isset( $input['sites'] ) && ! self::scalar_list( $input['sites'] ) ) ) {
			self::back( 'arn_free_ai_input', 'network' );
		}
		$sites = self::existing_sites( (array) ( $input['sites'] ?? array() ) );

		$saved = ARN_Free_AI::update_network(
			static function ( $record ) use ( $input, $revision, $sites ) {
				if ( (string) $record['revision'] !== $revision ) {
					return new WP_Error( 'arn_free_ai_stale', '' );
				}

				$config = self::apply_connection( $record['config'], $input );
				if ( is_wp_error( $config ) ) {
					return $config;
				}

				$record['config']  = $config;
				$record['enabled'] = ! empty( $input['enabled'] );
				$record['sites']   = $sites;

				return $record;
			}
		);

		self::back( is_wp_error( $saved ) ? $saved->get_error_code() : 'saved', 'network' );
	}

	/**
	 * "Delete network AI settings" (1.0.8): the network option and the network key, after the confirmation box.
	 */
	public static function network_delete() {
		self::require_network_manager();
		check_admin_referer( 'arn_free_ai_network_delete' );

		// Only the box's own value confirms; "0", an empty value or a list does not.
		$confirm = isset( $_POST['confirm'] ) && is_string( $_POST['confirm'] ) ? filter_var( wp_unslash( $_POST['confirm'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^1$/D' ) ) ) : '';
		if ( '1' !== $confirm ) {
			self::back( 'arn_free_ai_network_confirm', 'network' );
		}

		$deleted = ARN_Free_AI::delete_network();
		self::back( is_wp_error( $deleted ) ? $deleted->get_error_code() : 'network_deleted', 'network' );
	}

	/**
	 * The posted connection form of the site or network screen, read and checked field by field. A form that cannot
	 * be read goes back to its screen with a notice.
	 *
	 * @param string $scope site or network.
	 * @return array Posted values.
	 */
	private static function posted_connection( $scope ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called by save() and network_save() after check_admin_referer().
		// The screen always sends the text provider. The engine may be missing (no engine chosen yet and WordPress AI
		// not available, 1.0.7): then the saved one is kept.
		if ( ! is_array( $_POST['arn_free_ai'] ?? null ) || ! is_string( $_POST['arn_free_ai']['text_provider'] ?? null ) || ( isset( $_POST['arn_free_ai']['engine'] ) && ! is_string( $_POST['arn_free_ai']['engine'] ) ) ) {
			self::back( 'arn_free_ai_input', $scope );
		}

		$input = map_deep( wp_unslash( $_POST['arn_free_ai'] ), 'sanitize_text_field' );

		// API keys are validated instead: sanitize_text_field() would silently change a key (it removes "%41" and similar).
		foreach ( array_keys( ARN_Free_AI_Providers::all() ) as $provider ) {
			if ( ! isset( $_POST['arn_free_ai']['providers'][ $provider ]['key'] ) ) {
				continue;
			}

			$key = filter_var(
				wp_unslash( $_POST['arn_free_ai']['providers'][ $provider ]['key'] ),
				FILTER_VALIDATE_REGEXP,
				array( 'options' => array( 'regexp' => self::KEY_PATTERN ) )
			);
			if ( false === $key ) {
				self::back( 'arn_free_ai_key_format', $scope );
			}

			$input['providers'][ $provider ]['key'] = trim( $key );
		}

		if ( ! self::valid_form( $input ) ) {
			self::back( 'arn_free_ai_input', $scope );
		}

		// URL sanitization preserves the encoded path the provider expects.
		if ( isset( $_POST['arn_free_ai']['providers']['compatible']['endpoint'] ) ) {
			$entered_endpoint = filter_var(
				wp_unslash( $_POST['arn_free_ai']['providers']['compatible']['endpoint'] ),
				FILTER_VALIDATE_REGEXP,
				array( 'options' => array( 'regexp' => '/^\s*[^\x00-\x1f\x7f<>]*\s*$/D' ) )
			);
			if ( false === $entered_endpoint ) {
				self::back( 'arn_free_ai_endpoint', $scope );
			}
			$entered_endpoint = trim( $entered_endpoint );
			$endpoint = esc_url_raw( $entered_endpoint );
			if ( '' === $endpoint && '' !== $entered_endpoint ) {
				self::back( 'arn_free_ai_endpoint', $scope );
			}
			$input['providers']['compatible']['endpoint'] = $endpoint;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $input;
	}

	/**
	 * The revision the posted form was drawn with.
	 *
	 * @return string
	 */
	private static function posted_revision() {
		return isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? sanitize_text_field( wp_unslash( $_POST['revision'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called by the form handlers after check_admin_referer().
	}

	/**
	 * The posted site IDs that are existing sites of the current network, not marked deleted (1.0.8). IDs of another
	 * network, of a deleted site or of no site at all are dropped.
	 *
	 * @param array $posted Posted IDs.
	 * @return int[]
	 */
	private static function existing_sites( array $posted ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $posted ) ) ) );
		// get_sites() reads an empty "site__in" as "every site", so it is not asked without IDs.
		if ( ! $ids ) {
			return array();
		}

		$found = get_sites(
			array(
				'fields'     => 'ids',
				'network_id' => get_current_network_id(),
				'site__in'   => $ids,
				'deleted'    => 0,
				'number'     => count( $ids ),
			)
		);

		return array_values( array_intersect( $ids, array_map( 'intval', (array) $found ) ) );
	}

	/**
	 * Removes a plugin's old settings after a key conflict, when the administrator confirms.
	 */
	public static function confirm_cleanup() {
		self::require_manager();
		check_admin_referer( 'arn_free_ai_cleanup' );

		$product  = isset( $_POST['product'] ) && is_string( $_POST['product'] ) ? sanitize_key( wp_unslash( $_POST['product'] ) ) : '';
		$products = ARN_Free_AI::products();
		if ( ! isset( $products[ $product ] ) ) {
			self::back( 'arn_free_ai_migration' );
		}

		// Without a callback the plugin keeps no old data any more: only the notice is closed.
		$state = empty( $products[ $product ]['migration'] )
			? ARN_Free_AI_Migration::close( $product )
			: ARN_Free_AI_Migration::run( $product, $products[ $product ]['migration'], true );
		self::back( is_wp_error( $state ) ? $state->get_error_code() : 'cleaned' );
	}

	/**
	 * Deletes every ARN Free AI setting, key and usage row on this site. The network's connection and the network key
	 * (1.0.8, on the main site) are not touched; they are removed only from the network screen.
	 */
	public static function delete_all() {
		self::require_manager();
		check_admin_referer( 'arn_free_ai_delete_all' );

		// Only the box's own value confirms; "0", an empty value or a list does not.
		$confirm = isset( $_POST['confirm'] ) && is_string( $_POST['confirm'] ) ? filter_var( wp_unslash( $_POST['confirm'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^1$/D' ) ) ) : '';
		if ( '1' !== $confirm ) {
			self::back( 'arn_free_ai_confirm' );
		}

		// Each plugin's migration record stays (1.0.6): a migration that finished, or that keeps the plugin's old key
		// because of a key conflict, does not run again on the next admin screen, so it cannot bring the old key and
		// route back right after the deletion. The settings go back to the defaults: no engine chosen, which is
		// WordPress AI on WordPress 7.0+ (1.0.7) and off on older WordPress until an administrator sets it up.
		$deleted = ARN_Free_AI::update(
			static function ( $settings ) {
				return array_merge( ARN_Free_AI::defaults(), array( 'migrated' => (array) $settings['migrated'] ) );
			}
		);
		if ( is_wp_error( $deleted ) ) {
			self::back( $deleted->get_error_code() );
		}
		if ( ! $deleted['migrated'] ) {
			delete_option( ARN_Free_AI::OPTION );
		}
		ARN_Free_AI_Usage::drop();
		ARN_Free_AI::forget();
		self::back( 'deleted' );
	}

	/**
	 * Test connection with the values typed on the screen. Refused on a site that uses the network's connection.
	 */
	public static function ajax_test() {
		self::require_ajax( 'arn_free_ai_test' );
		self::refuse_shared();
		self::answer_test( 'site' );
	}

	/**
	 * Test connection on the network screen (1.0.8): not recorded in any usage table and not held by a monthly limit.
	 */
	public static function ajax_network_test() {
		self::require_ajax( 'arn_free_ai_network_test', true );
		self::answer_test( 'network' );
	}

	/**
	 * Load models: the provider's own list for the typed or saved key. Refused on a site that uses the network's
	 * connection.
	 */
	public static function ajax_models() {
		self::require_ajax( 'arn_free_ai_models' );
		self::refuse_shared();
		self::answer_models( 'site' );
	}

	/**
	 * Load models on the network screen, with the network's saved key when none is typed (1.0.8).
	 */
	public static function ajax_network_models() {
		self::require_ajax( 'arn_free_ai_network_models', true );
		self::answer_models( 'network' );
	}

	/**
	 * Remove saved key for one provider. Refused on a site that uses the network's connection.
	 */
	public static function ajax_remove_key() {
		self::require_ajax( 'arn_free_ai_remove_key' );
		self::refuse_shared();
		self::answer_remove_key( 'site' );
	}

	/**
	 * Remove saved key of the network's connection for one provider (1.0.8).
	 */
	public static function ajax_network_remove_key() {
		self::require_ajax( 'arn_free_ai_network_remove_key', true );
		self::answer_remove_key( 'network' );
	}

	/**
	 * Runs Test connection with the typed values for the site or the network screen and answers.
	 *
	 * @param string $scope site or network.
	 */
	private static function answer_test( $scope ) {
		self::require_text_fields( array( 'engine', 'provider', 'model', 'endpoint', 'key' ) );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in require_ajax().
		$draft = array(
			'engine'   => isset( $_POST['engine'] ) ? sanitize_key( wp_unslash( $_POST['engine'] ) ) : ARN_Free_AI::engine( ARN_Free_AI::scope_settings( $scope ) ),
			'provider' => isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '',
			'model'    => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
			'endpoint' => isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint'] ) ) : '',
			'key'      => isset( $_POST['key'] ) ? filter_var( wp_unslash( $_POST['key'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => self::KEY_PATTERN ) ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( false === $draft['key'] ) {
			self::key_format_error();
		}
		$draft['key'] = trim( $draft['key'] );

		$started = microtime( true );
		$result  = ARN_Free_AI::test( $draft, $scope );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		$message = sprintf(
			/* translators: 1: milliseconds, 2: provider and model. */
			__( 'Connection works. The AI answered in %1$d ms (%2$s).', 'arn-smart-site-utilities-for-elementor' ),
			(int) round( ( microtime( true ) - $started ) * 1000 ),
			trim( $result['provider'] . ' ' . $result['model'] )
		);
		$message .= ' ' . sprintf(
			/* translators: 1: input tokens, 2: output tokens. */
			__( 'Tokens: %1$s in / %2$s out.', 'arn-smart-site-utilities-for-elementor' ),
			number_format_i18n( (int) $result['input_tokens'] ),
			number_format_i18n( (int) $result['output_tokens'] )
		);
		if ( $result['estimated'] ) {
			$message .= ' ' . __( '(estimated)', 'arn-smart-site-utilities-for-elementor' );
		}

		wp_send_json_success( array( 'message' => $message ) );
	}

	/**
	 * Lists the provider's models for the typed or saved key of the site or the network and answers.
	 *
	 * @param string $scope site or network.
	 */
	private static function answer_models( $scope ) {
		self::require_text_fields( array( 'provider', 'key', 'endpoint' ) );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in require_ajax().
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$key      = isset( $_POST['key'] ) ? filter_var( wp_unslash( $_POST['key'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => self::KEY_PATTERN ) ) ) : '';
		$endpoint = isset( $_POST['endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( false === $key ) {
			self::key_format_error();
		}
		$key = trim( $key );

		$settings       = ARN_Free_AI::scope_settings( $scope );
		$saved_endpoint = (string) ( $settings['providers'][ $provider ]['endpoint'] ?? '' );
		if ( '' === $endpoint ) {
			$endpoint = $saved_endpoint;
		}
		if ( '' === $key ) {
			// A saved key is only sent to the endpoint it was saved with.
			if ( 'compatible' === $provider && $endpoint !== $saved_endpoint ) {
				wp_send_json_error( array( 'message' => __( 'Enter the API key again to use it with a new endpoint.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
			}
			$key = ARN_Free_AI_Vault::provider_key( $provider, $settings );
		}
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Enter the API key for this provider first.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}

		$models = ARN_Free_AI_Providers::list_models( $provider, $key, $endpoint );
		if ( is_wp_error( $models ) ) {
			wp_send_json_error( array( 'message' => $models->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'models'  => $models,
				/* translators: %d: number of models. */
				'message' => sprintf( _n( '%d model found.', '%d models found.', count( $models ), 'arn-smart-site-utilities-for-elementor' ), count( $models ) ),
			)
		);
	}

	/**
	 * Removes one provider's saved key of the site or the network, checks the result and answers.
	 *
	 * @param string $scope site or network.
	 */
	private static function answer_remove_key( $scope ) {
		self::require_text_fields( array( 'provider' ) );

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in require_ajax().
		if ( ! ARN_Free_AI_Providers::get( $provider ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown provider.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}

		$remove = static function ( $settings ) use ( $provider ) {
			unset( $settings['providers'][ $provider ]['secret'] );

			return $settings;
		};
		if ( 'network' === $scope ) {
			$record = ARN_Free_AI::update_network(
				static function ( $record ) use ( $remove ) {
					$record['config'] = $remove( $record['config'] );

					return $record;
				}
			);
			$saved = is_wp_error( $record ) ? $record : ARN_Free_AI::network_settings();
		} else {
			$saved = ARN_Free_AI::update( $remove );
		}
		if ( is_wp_error( $saved ) || '' !== (string) ( $saved['providers'][ $provider ]['secret'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'The saved key could not be removed.', 'arn-smart-site-utilities-for-elementor' ) ), 500 );
		}

		$message = __( 'The saved key was removed.', 'arn-smart-site-utilities-for-elementor' );
		if ( 'constant' === ARN_Free_AI_Vault::key_source( $provider, $saved ) ) {
			/* translators: %s: constant name. */
			$message .= ' ' . sprintf( __( 'The key in wp-config.php (%s) is still used; remove that line to stop it.', 'arn-smart-site-utilities-for-elementor' ), ARN_Free_AI_Vault::constant_name( $provider ) );
		}

		wp_send_json_success(
			array(
				'message'  => $message,
				'revision' => $saved['revision'],
				'source'   => ARN_Free_AI_Vault::key_source( $provider, $saved ),
			)
		);
	}

	/**
	 * Clear usage history.
	 */
	public static function ajax_clear_usage() {
		self::require_ajax( 'arn_free_ai_clear_usage' );

		if ( ! ARN_Free_AI_Usage::clear() ) {
			wp_send_json_error( array( 'message' => __( 'The usage history could not be deleted.', 'arn-smart-site-utilities-for-elementor' ) ), 500 );
		}

		wp_send_json_success( array( 'message' => __( 'The usage history was deleted.', 'arn-smart-site-utilities-for-elementor' ) ) );
	}

	/**
	 * Applies the posted form to the settings; every field is validated here.
	 *
	 * @param array $settings Fresh settings.
	 * @param array $input    Posted values.
	 * @return array|WP_Error
	 */
	public static function apply( array $settings, array $input ) {
		$settings = self::apply_connection( $settings, $input );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		return self::apply_products( $settings, $input );
	}

	/**
	 * Applies the posted connection fields (engine, providers, prices, limits) to the site settings or to the
	 * network's connection (1.0.8); a typed key is encrypted with the key of the settings' scope.
	 *
	 * @param array $settings Fresh settings, or the network's connection.
	 * @param array $input    Posted values.
	 * @return array|WP_Error
	 */
	private static function apply_connection( array $settings, array $input ) {
		if ( ! self::valid_form( $input ) ) {
			return new WP_Error( 'arn_free_ai_input', '' );
		}

		$all = ARN_Free_AI_Providers::all();
		// A form without an engine keeps the saved one (1.0.7, AI-031); "Off" and an unknown value save "off".
		if ( isset( $input['engine'] ) ) {
			$engine = sanitize_key( (string) $input['engine'] );
			if ( ! in_array( $engine, array( 'direct', 'wordpress' ), true ) ) {
				$engine = 'off';
			}
			if ( 'wordpress' === $engine && ! ARN_Free_AI_WordPress::available() ) {
				return new WP_Error( 'arn_free_ai_wordpress', '' );
			}
			$settings['engine']        = $engine;
			$settings['engine_origin'] = '';
		}

		$text                       = sanitize_key( (string) ( $input['text_provider'] ?? '' ) );
		$image                      = sanitize_key( (string) ( $input['image_provider'] ?? 'same' ) );
		$settings['text_provider']  = isset( $all[ $text ] ) ? $text : '';
		$settings['image_provider'] = isset( $all[ $image ] ) ? $image : 'same';

		foreach ( $all as $id => $info ) {
			$posted  = (array) ( $input['providers'][ $id ] ?? array() );
			$current = (array) ( $settings['providers'][ $id ] ?? array() );

			$current['model']       = ARN_Free_AI::clean_model( $posted['model'] ?? '' );
			$current['image_model'] = ARN_Free_AI::clean_model( $posted['image_model'] ?? '' );
			if ( 'model' === $info['image'] ) {
				$current['image_supported'] = ! empty( $posted['image_supported'] );
			}
			$key = self::clean_key( $posted['key'] ?? '' );
			if ( '' !== trim( (string) ( $posted['key'] ?? '' ) ) && '' === $key ) {
				return new WP_Error( 'arn_free_ai_key_format', '' );
			}
			if ( 'compatible' === $id ) {
				$entered_endpoint = trim( (string) ( $posted['endpoint'] ?? '' ) );
				$endpoint = esc_url_raw( $entered_endpoint );
				if ( '' !== $entered_endpoint && ( '' === $endpoint || is_wp_error( ARN_Free_AI_Providers::check_url( $endpoint ) ) ) ) {
					return new WP_Error( 'arn_free_ai_endpoint', '' );
				}
				if ( $endpoint !== ( $current['endpoint'] ?? '' ) ) {
					// A key in wp-config.php goes only to the address it was saved with (1.0.6): while the constant is
					// defined, a saved address is not changed from here, also when a key is typed (the constant wins).
					if ( '' !== ( $current['endpoint'] ?? '' ) && 'constant' === ARN_Free_AI_Vault::key_source( $id, $settings ) ) {
						return new WP_Error( 'arn_free_ai_endpoint_constant', '' );
					}
					if ( ! empty( $current['secret'] ) && '' === $key ) {
						return new WP_Error( 'arn_free_ai_endpoint_key', '' );
					}
				}
				$current['endpoint'] = $endpoint;
			}
			if ( '' !== $key ) {
				$secret = ARN_Free_AI_Vault::encrypt( $key, ARN_Free_AI_Vault::scope( $settings ) );
				if ( is_wp_error( $secret ) ) {
					return $secret;
				}
				$current['secret'] = $secret;
			}

			$settings['providers'][ $id ] = array_filter(
				$current,
				static function ( $value ) {
					return '' !== $value && false !== $value;
				}
			);
		}

		$prices = array();
		foreach ( (array) ( $input['prices'] ?? array() ) as $pair => $price ) {
			$pair = sanitize_text_field( (string) $pair );
			if ( false === strpos( $pair, ':' ) || ! is_array( $price ) ) {
				continue;
			}
			$in  = self::number( $price['input'] ?? '', 1000000 );
			$out = self::number( $price['output'] ?? '', 1000000 );
			if ( '' !== $in || '' !== $out ) {
				$prices[ $pair ] = array(
					'input'  => $in,
					'output' => $out,
				);
			}
		}
		$settings['prices'] = $prices;

		$settings['limits'] = array(
			'tokens' => (int) self::number( preg_replace( '/[^0-9]/', '', (string) ( $input['limits']['tokens'] ?? '' ) ), 1000000000 ),
			'usd'    => (float) self::number( $input['limits']['usd'] ?? '', 1000000 ),
		);

		return $settings;
	}

	/**
	 * Applies the posted "AI allowed" switches of the registered plugins.
	 *
	 * @param array $settings Fresh site settings.
	 * @param array $input    Posted values.
	 * @return array
	 */
	private static function apply_products( array $settings, array $input ) {
		foreach ( array_keys( ARN_Free_AI::products() ) as $product ) {
			$settings['products'][ $product ] = array( 'allowed' => ! empty( $input['products'][ $product ] ) );
		}

		return $settings;
	}

	/**
	 * Whether the posted form has the expected shape: single values where the screen
	 * sends single values, and lists only for providers, prices, limits and plugins.
	 *
	 * @param array $input Posted values.
	 * @return bool
	 */
	private static function valid_form( array $input ) {
		foreach ( array( 'engine', 'text_provider', 'image_provider' ) as $field ) {
			if ( isset( $input[ $field ] ) && ! is_scalar( $input[ $field ] ) ) {
				return false;
			}
		}

		foreach ( array( 'limits', 'products' ) as $group ) {
			if ( isset( $input[ $group ] ) && ! self::scalar_list( $input[ $group ] ) ) {
				return false;
			}
		}

		foreach ( array( 'providers', 'prices' ) as $group ) {
			if ( ! isset( $input[ $group ] ) ) {
				continue;
			}
			if ( ! is_array( $input[ $group ] ) ) {
				return false;
			}
			foreach ( $input[ $group ] as $row ) {
				if ( ! self::scalar_list( $row ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Whether a value is a list of single values.
	 *
	 * @param mixed $value Posted value.
	 * @return bool
	 */
	private static function scalar_list( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A pasted API key, or an empty string when it has an unexpected form.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		return 1 === preg_match( self::KEY_PATTERN, $value ) ? $value : '';
	}

	/**
	 * A decimal between zero and a maximum, or an empty string when none was entered.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Upper bound.
	 * @return string
	 */
	private static function number( $value, $max ) {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '';
		}

		return (string) min( $max, max( 0, (float) $value ) );
	}

	/**
	 * Stops a form handler without the right capability.
	 */
	private static function require_manager() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Stops a network form handler unless a network administrator sends it on a multisite network (1.0.8).
	 */
	private static function require_network_manager() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Checks the nonce and capability of an AJAX action.
	 *
	 * @param string $action  Nonce action.
	 * @param bool   $network A network screen action (1.0.8): only a network administrator on a multisite network.
	 */
	private static function require_ajax( $action, $network = false ) {
		if ( ! check_ajax_referer( $action, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Reload it and try again.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		$allowed = $network ? is_multisite() && current_user_can( 'manage_network_options' ) : current_user_can( 'manage_options' );
		if ( ! $allowed ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
	}

	/**
	 * Stops a connection action of the site screen while the site uses the network's connection (1.0.8): only the
	 * network administrator tests or changes it.
	 */
	private static function refuse_shared() {
		if ( ARN_Free_AI::shared() ) {
			wp_send_json_error( array( 'message' => __( 'This site uses the AI connection of the network administrator, so it cannot be tested or changed here.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
	}

	/**
	 * Stops an AJAX action when a field that must be one value arrives as a list.
	 *
	 * @param string[] $fields Posted field names.
	 */
	private static function require_text_fields( array $fields ) {
		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after require_ajax(); only the type is checked here.
				wp_send_json_error( array( 'message' => __( 'The request contained unexpected values. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
			}
		}
	}

	/**
	 * Stops an AJAX action when the typed API key has an unexpected form.
	 */
	private static function key_format_error() {
		wp_send_json_error( array( 'message' => self::notice( 'arn_free_ai_key_format' )[1] ), 400 );
	}

	/**
	 * Returns to the settings screen, or the network screen, with one fixed notice.
	 *
	 * @param string $notice Notice code.
	 * @param string $scope  site or network.
	 */
	private static function back( $notice, $scope = 'site' ) {
		wp_safe_redirect( add_query_arg( 'arn_free_ai_notice', sanitize_key( $notice ), 'network' === $scope ? self::network_url() : arn_free_ai_url() ) );
		exit;
	}

	/**
	 * Message for a notice code.
	 *
	 * @param string $code Notice code.
	 * @return array Type (success or error) and message, or an empty array.
	 */
	public static function notice( $code ) {
		$messages = array(
			'saved'                  => array( 'success', __( 'Settings saved.', 'arn-smart-site-utilities-for-elementor' ) ),
			'cleaned'                => array( 'success', __( 'The old AI settings of the plugin were removed.', 'arn-smart-site-utilities-for-elementor' ) ),
			'deleted'                => array( 'success', __( 'All ARN Free AI settings, keys and usage were deleted.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_stale'      => array( 'error', __( 'The settings were changed in another window. Nothing was saved; check the values below and save again.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_busy'       => array( 'error', __( 'The settings are being saved elsewhere. Try again in a moment.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_vault'      => array( 'error', __( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing). Nothing was saved. You can put the key in wp-config.php instead.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_key_format' => array( 'error', __( 'An API key has an unexpected form (spaces, characters other than letters, digits and symbols, or more than 1024 characters). Nothing was saved.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_input'      => array( 'error', __( 'The form contained unexpected values. Nothing was saved; reload the page and save again.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_endpoint'   => array( 'error', __( 'The compatible provider address must be a public HTTPS address. Nothing was saved.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_wordpress'  => array( 'error', __( 'WordPress AI needs WordPress 7.0 or later. Nothing was saved.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_endpoint_key' => array( 'error', __( 'Enter the API key again or remove the saved key before changing the compatible provider address. Nothing was saved.', 'arn-smart-site-utilities-for-elementor' ) ),
			/* translators: %s: constant name. */
			'arn_free_ai_endpoint_constant' => array( 'error', sprintf( __( 'The compatible provider key comes from wp-config.php (%s), so it is sent only to the saved address. To use another address, remove that line from wp-config.php, change the address, then add the key for the new address. Nothing was saved.', 'arn-smart-site-utilities-for-elementor' ), ARN_Free_AI_Vault::constant_name( 'compatible' ) ) ),
			'arn_free_ai_confirm'    => array( 'error', __( 'Tick the confirmation box to delete all ARN Free AI data.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_migration'  => array( 'error', __( 'The old AI settings could not be removed. Try again, or contact support.', 'arn-smart-site-utilities-for-elementor' ) ),
			'network_deleted'        => array( 'success', __( 'The network AI settings and the network key were deleted. Every site uses its own AI settings again.', 'arn-smart-site-utilities-for-elementor' ) ),
			'arn_free_ai_network_confirm' => array( 'error', __( 'Tick the confirmation box to delete the network AI settings.', 'arn-smart-site-utilities-for-elementor' ) ),
		);

		return $messages[ $code ] ?? array();
	}
}
