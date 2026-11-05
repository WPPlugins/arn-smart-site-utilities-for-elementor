<?php
/**
 * Multilingual sites (VDX-D-03): the language a WooCommerce e-mail of this plugin is written in.
 *
 * - An e-mail to a customer is written in the customer's language: the language of
 *   the page the customer asked on (the lang column of the question rows). A
 *   customer whose language is not known (a question from before the site had
 *   languages) gets the site's default language.
 * - An e-mail to the store is written in the site's default language.
 *
 * WooCommerce reads an e-mail's settings (subject, heading, additional content) once,
 * when it builds its mailer; WPML and Polylang translate them from wpml-config.xml
 * (admin-texts, woocommerce_<id>_settings) in the language of that moment. The
 * e-mail therefore reads its settings again inside the language it is written in,
 * and once more afterwards, in the language of the request. Without WPML or Polylang
 * the e-mail is sent as before.
 *
 * Used by the e-mail classes, which load this file themselves: they are loaded only
 * while WooCommerce builds its mailer.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ARNSMESU_Woo_Email_Language {

	/**
	 * Sends the e-mail in a language and comes back to the language of the request.
	 *
	 * @param string   $language Language of the customer (a language code); not used for an e-mail to the store.
	 * @param callable $deliver  Sends the e-mail; called without arguments.
	 * @return mixed What $deliver returns.
	 */
	protected function send_in_language( $language, callable $deliver ) {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) || ! ARNSMESU_Multilingual::active() ) {
			return call_user_func( $deliver );
		}

		$default  = ARNSMESU_Multilingual::default_language();
		$language = $this->is_customer_email() ? ARNSMESU_Multilingual::normalize( $language ) : '';
		$language = '' !== $language ? $language : $default;
		$home     = ARNSMESU_Multilingual::current_language();
		$email    = $this;

		// A request without a language (a background job) is sent through the default language,
		// so it does not stay in the last customer's language afterwards (Polylang keeps the
		// language of the callback there); in_language() also restores the request's locale.
		$sent = ARNSMESU_Multilingual::in_language(
			'' !== $home ? $home : $default,
			static function () use ( $email, $language, $deliver ) {
				return ARNSMESU_Multilingual::in_language(
					$language,
					static function () use ( $email, $deliver ) {
						$email->init_settings();
						return call_user_func( $deliver );
					}
				);
			}
		);

		// The next e-mail of this request starts from the settings of the request's language.
		$this->init_settings();

		return $sent;
	}
}
