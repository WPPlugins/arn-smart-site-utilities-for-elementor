<?php
/**
 * Setup wizard: the plugins a site type needs (WooCommerce for a store).
 *
 * A plugin is installed from WordPress.org with WordPress's own installer and
 * activated only when the administrator clicks for it, with the install_plugins
 * and activate_plugins capabilities. WooCommerce's own setup wizard is skipped
 * after it is activated here: this wizard goes on, and the WooCommerce setup can
 * still be opened later from WooCommerce → Home.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Plugins {

	/** Plugins the wizard may install and activate: slug => name. */
	const INSTALLABLE = array(
		'woocommerce' => 'WooCommerce',
	);

	/** Least PHP memory the demo content is tested with (256 MB, WordPress's own limit for wp-admin). */
	const MIN_MEMORY = 268435456;

	/** Least time a request may run, in seconds: below it a long Apply step may stop half way. */
	const MIN_TIME = 60;

	/** Oldest Elementor the setup's pages are built for (its containers). */
	const MIN_ELEMENTOR = '3.16.0';

	/** Oldest WooCommerce the store features are built for. */
	const MIN_WOOCOMMERCE = '8.0.0';

	/**
	 * What the server and the plugins bring for an apply (PZ-TF-02), for the "Before you
	 * apply" box: id => label, the value found, status (ok or warn) and the note of a
	 * warning. Only warnings, never a stop: the Plugins step already needs Elementor and the
	 * plugins of the site type. The memory limit is this request's (Apply raises its own to
	 * WordPress's wp-admin limit too); WooCommerce has a row only for a site type that needs
	 * it, ZIP only when the server cannot open the demo image packs.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant ('' for the type itself).
	 * @return array<string,array{label:string,value:string,status:string,note:string}>
	 */
	public static function system_check( $type, $variant = '' ) {
		$memory  = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$time    = (int) ini_get( 'max_execution_time' );
		$uploads = wp_upload_dir( null, false );
		$rows    = array(
			'php'    => self::check_row( __( 'PHP', 'arn-smart-site-utilities-for-elementor' ), PHP_VERSION, true, '' ),
			'memory' => self::check_row(
				__( 'Memory limit', 'arn-smart-site-utilities-for-elementor' ),
				$memory < 0 ? __( 'No limit', 'arn-smart-site-utilities-for-elementor' ) : size_format( $memory ),
				$memory < 0 || $memory >= self::MIN_MEMORY,
				/* translators: %s: memory size, for example "256 MB". */
				sprintf( __( 'Below %s a large demo may stop half way. Ask your host for more memory, or apply again: nothing is added twice.', 'arn-smart-site-utilities-for-elementor' ), size_format( self::MIN_MEMORY ) )
			),
			'time'   => self::check_row(
				__( 'Time limit of a request', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: seconds. */
				$time > 0 ? sprintf( _n( '%d second', '%d seconds', $time, 'arn-smart-site-utilities-for-elementor' ), $time ) : __( 'No limit', 'arn-smart-site-utilities-for-elementor' ),
				$time <= 0 || $time >= self::MIN_TIME,
				/* translators: %d: seconds. */
				sprintf( __( 'Below %d seconds a long step may stop half way; the setup then tries it again.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_TIME )
			),
		);
		$elementor = defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '';
		$rows['elementor'] = self::check_row(
			'Elementor',
			'' !== $elementor ? $elementor : __( 'Not active', 'arn-smart-site-utilities-for-elementor' ),
			'' !== $elementor && version_compare( $elementor, self::MIN_ELEMENTOR, '>=' ),
			/* translators: %s: version number. */
			sprintf( __( 'The pages are built for Elementor %s or later: update Elementor first.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_ELEMENTOR )
		);
		if ( isset( ARNSMESU_Setup_Wizard_Profiles::required_plugins( $type, $variant )['woocommerce'] ) ) {
			$woocommerce         = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
			$rows['woocommerce'] = self::check_row(
				'WooCommerce',
				'' !== $woocommerce ? $woocommerce : __( 'Not active', 'arn-smart-site-utilities-for-elementor' ),
				'' !== $woocommerce && version_compare( $woocommerce, self::MIN_WOOCOMMERCE, '>=' ),
				/* translators: %s: version number. */
				sprintf( __( 'The store features are built for WooCommerce %s or later: update WooCommerce first.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_WOOCOMMERCE )
			);
		}
		$writable        = empty( $uploads['error'] ) && wp_is_writable( $uploads['basedir'] );
		$rows['uploads'] = self::check_row(
			__( 'Uploads folder', 'arn-smart-site-utilities-for-elementor' ),
			$writable ? __( 'Writable', 'arn-smart-site-utilities-for-elementor' ) : __( 'Not writable', 'arn-smart-site-utilities-for-elementor' ),
			$writable,
			__( 'Images cannot be added: the demo shows placeholders and the logo stays as it is.', 'arn-smart-site-utilities-for-elementor' )
		);
		if ( ! class_exists( 'ZipArchive' ) ) {
			$rows['zip'] = self::check_row(
				__( 'ZIP files', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Not supported', 'arn-smart-site-utilities-for-elementor' ),
				false,
				__( 'The server cannot open a demo image pack: the demo keeps its placeholders.', 'arn-smart-site-utilities-for-elementor' )
			);
		}

		return $rows;
	}

	/**
	 * One row of system_check().
	 *
	 * @param string $label Label.
	 * @param string $value The value found.
	 * @param bool   $ok    Whether it is enough.
	 * @param string $note  What a warning means (left out when it is enough).
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private static function check_row( $label, $value, $ok, $note ) {
		return array(
			'label'  => (string) $label,
			'value'  => (string) $value,
			'status' => $ok ? 'ok' : 'warn',
			'note'   => $ok ? '' : (string) $note,
		);
	}

	/**
	 * Whether a plugin is active, installed but inactive, or not installed.
	 *
	 * @param string $slug Plugin folder name (woocommerce, elementor).
	 * @return string active, inactive or missing
	 */
	public static function status( $slug ) {
		$file = self::plugin_file( $slug );
		if ( '' === $file ) {
			return 'missing';
		}
		return is_plugin_active( $file ) ? 'active' : 'inactive';
	}

	/**
	 * Install the plugin from WordPress.org when it is missing, then activate it.
	 *
	 * @param string $slug A slug of installable().
	 * @return true|WP_Error
	 */
	public static function install_activate( $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( ! isset( self::installable()[ $slug ] ) ) {
			return new WP_Error( 'arnsmesu_setup_plugin_unknown', __( 'The setup cannot install this plugin.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$status = self::status( $slug );
		if ( 'active' === $status ) {
			return true;
		}
		if ( ! current_user_can( 'activate_plugins' ) || ( 'missing' === $status && ! current_user_can( 'install_plugins' ) ) ) {
			return new WP_Error( 'arnsmesu_setup_plugin_forbidden', __( 'You are not allowed to install or activate plugins.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'missing' === $status ) {
			$installed = self::install( $slug );
			if ( is_wp_error( $installed ) ) {
				return $installed;
			}
		}
		$file = self::plugin_file( $slug );
		if ( '' === $file ) {
			return new WP_Error( 'arnsmesu_setup_plugin_missing', __( 'The plugin was installed but its main file was not found.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$activated = activate_plugin( $file );
		if ( is_wp_error( $activated ) ) {
			return $activated;
		}
		if ( 'woocommerce' === $slug ) {
			// WooCommerce asks to open its own setup on the next admin page; this setup goes on instead.
			delete_transient( '_wc_activation_redirect' );
		}
		return true;
	}

	/**
	 * Plugins the wizard may install: slug => name. The list can be changed with
	 * the arnsmesu_setup_installable_plugins filter (a test plugin, for example).
	 *
	 * @return array<string,string>
	 */
	public static function installable() {
		$plugins = apply_filters( 'arnsmesu_setup_installable_plugins', self::INSTALLABLE );
		return is_array( $plugins ) ? $plugins : self::INSTALLABLE;
	}

	/**
	 * Install a plugin from WordPress.org with WordPress's installer, quietly.
	 *
	 * @param string $slug Plugin slug.
	 * @return true|WP_Error
	 */
	private static function install( $slug ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';

		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections' => false,
				),
			)
		);
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		if ( empty( $api->download_link ) ) {
			return new WP_Error( 'arnsmesu_setup_plugin_download', __( 'WordPress.org did not give a download address for this plugin.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $api->download_link );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_wp_error( $skin->result ) ) {
			return $skin->result;
		}
		if ( $skin->get_errors()->has_errors() ) {
			return new WP_Error( 'arnsmesu_setup_plugin_install', $skin->get_error_messages() );
		}
		if ( ! $result ) {
			// WordPress could not write the plugin folder (it would need FTP details).
			return new WP_Error( 'arnsmesu_setup_plugin_filesystem', __( 'WordPress could not write the plugin files. Install the plugin in Plugins → Add New, then continue.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		wp_clean_plugins_cache();
		return true;
	}

	/**
	 * Main file of an installed plugin (folder/file.php), '' when it is not installed.
	 *
	 * @param string $slug Plugin folder name.
	 * @return string
	 */
	private static function plugin_file( $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug ) {
			return '';
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		$main    = $slug . '/' . $slug . '.php';
		if ( isset( $plugins[ $main ] ) ) {
			return $main;
		}
		foreach ( array_keys( $plugins ) as $file ) {
			if ( 0 === strpos( $file, $slug . '/' ) ) {
				return $file;
			}
		}
		return '';
	}
}
