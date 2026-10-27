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
