<?php
/**
 * One-time move of the AI settings of releases up to 1.2.0 into ARN Free AI.
 *
 * Those releases kept the AI connection in the arnsmesu_settings option (engine,
 * provider, plain-text API keys, models, endpoint, prices, monthly limits) and the
 * monthly usage totals in the arnsmesu_ai_usage option. ARN Free AI calls legacy()
 * on an administrator's wp-admin screen: it encrypts the keys, imports the totals
 * and only then removes the old keys and the usage option (see the ARN Free AI
 * contract, section 12).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_AI_Migration {

	const USAGE_OPTION = 'arnsmesu_ai_usage';

	/** Providers of the old AI Connection screen; ARN Free AI uses the same IDs. */
	const PROVIDERS = array( 'openai', 'anthropic', 'gemini', 'xai', 'mistral', 'deepseek', 'compatible' );

	/** Providers whose image reading depends on the chosen model. */
	const MODEL_IMAGE_PROVIDERS = array( 'xai', 'mistral', 'compatible' );

	/**
	 * Whether old AI settings or old usage totals are still stored.
	 *
	 * The settings option is autoloaded and checked first; the usage option is read
	 * only when no old setting is left.
	 *
	 * @return bool
	 */
	public static function has_legacy_data() {
		if ( self::legacy_keys( self::stored_settings() ) ) {
			return true;
		}

		// Totals can be stored without settings, for example after a connection test that was never saved.
		return false !== get_option( self::USAGE_OPTION, false );
	}

	/**
	 * The old AI settings in the shape ARN Free AI imports.
	 *
	 * @return array
	 */
	public static function legacy() {
		$settings = self::stored_settings();
		$legacy   = array(
			'providers' => array(),
			'prices'    => array(),
			'limits'    => array(
				'tokens' => absint( $settings['media_ai_budget_tokens'] ?? 0 ),
				'usd'    => max( 0, (float) ( $settings['media_ai_budget_usd'] ?? 0 ) ),
			),
			'usage'     => self::usage_rows(),
			'cleanup'   => array(
				'options'        => array(
					ARNSMESU_Admin::OPTION_KEY => self::legacy_keys( $settings ),
				),
				'delete_options' => array( self::USAGE_OPTION ),
			),
			'constants' => array(),
		);

		$engine = (string) ( $settings['media_ai_engine'] ?? '' );
		if ( 'vendix' === $engine ) {
			$legacy['engine'] = 'direct';
		} elseif ( 'wordpress' === $engine && function_exists( 'wp_ai_client_prompt' ) ) {
			// WordPress AI is taken over only where it can run (WordPress 7.0 and later).
			$legacy['engine'] = 'wordpress';
		}

		$text_provider = sanitize_key( (string) ( $settings['media_ai_provider'] ?? '' ) );
		if ( in_array( $text_provider, self::PROVIDERS, true ) ) {
			$legacy['text_provider'] = $text_provider;
		}
		$image_provider = sanitize_key( (string) ( $settings['media_ai_image_provider'] ?? '' ) );
		if ( in_array( $image_provider, self::PROVIDERS, true ) && $image_provider !== $text_provider ) {
			$legacy['image_provider'] = $image_provider;
		}

		foreach ( self::PROVIDERS as $provider ) {
			$legacy['constants'][ $provider ] = 'ARNSMESU_' . strtoupper( $provider ) . '_API_KEY';

			$model = trim( (string) ( $settings[ 'media_' . $provider . '_model' ] ?? '' ) );
			if ( '' === $model && $provider === $text_provider ) {
				// Releases before per-provider models kept only the active provider's model.
				$model = trim( (string) ( $settings['media_ai_model'] ?? '' ) );
			}
			$image_model = trim( (string) ( $settings[ 'media_' . $provider . '_image_model' ] ?? '' ) );

			$old = array_filter(
				array(
					'key'         => trim( (string) ( $settings[ 'media_' . $provider . '_api_key' ] ?? '' ) ),
					'model'       => $model,
					'image_model' => $image_model,
					'endpoint'    => 'compatible' === $provider ? trim( (string) ( $settings['media_ai_endpoint'] ?? '' ) ) : '',
				)
			);
			if ( ! $old ) {
				continue;
			}

			// The old screen sent images to every provider except DeepSeek, unless the site changed that with this filter.
			if ( in_array( $provider, self::MODEL_IMAGE_PROVIDERS, true ) ) {
				$old['image_supported'] = (bool) apply_filters( 'arnsmesu_ai_provider_supports_image', true, $provider, '' !== $image_model ? $image_model : $model );
			}
			$legacy['providers'][ $provider ] = $old;

			// Prices were kept per provider; ARN Free AI keeps them per provider and model.
			$price_in  = trim( (string) ( $settings[ 'media_' . $provider . '_price_in' ] ?? '' ) );
			$price_out = trim( (string) ( $settings[ 'media_' . $provider . '_price_out' ] ?? '' ) );
			if ( '' === $price_in && '' === $price_out ) {
				continue;
			}
			foreach ( array_unique( array_filter( array( $model, $image_model ) ) ) as $priced_model ) {
				$legacy['prices'][ $provider . ':' . $priced_model ] = array(
					'input'  => $price_in,
					'output' => $price_out,
				);
			}
		}

		return $legacy;
	}

	/**
	 * The stored plugin settings, without defaults.
	 *
	 * @return array
	 */
	private static function stored_settings() {
		$settings = get_option( ARNSMESU_Admin::OPTION_KEY, array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Old AI connection keys found in the stored settings.
	 *
	 * @param array $settings Stored settings.
	 * @return array
	 */
	private static function legacy_keys( array $settings ) {
		$known = array(
			'media_ai_engine',
			'media_ai_provider',
			'media_ai_image_provider',
			'media_ai_model',
			'media_ai_endpoint',
			'media_ai_budget_tokens',
			'media_ai_budget_usd',
		);
		foreach ( self::PROVIDERS as $provider ) {
			foreach ( array( 'api_key', 'model', 'image_model', 'price_in', 'price_out' ) as $field ) {
				$known[] = 'media_' . $provider . '_' . $field;
			}
		}

		return array_values( array_intersect( $known, array_keys( $settings ) ) );
	}

	/**
	 * Monthly totals per provider as usage rows dated on the first day of the month.
	 *
	 * The old ledger counted only answered requests and did not record the model.
	 *
	 * @return array
	 */
	private static function usage_rows() {
		$data   = get_option( self::USAGE_OPTION, array() );
		$months = is_array( $data ) && isset( $data['months'] ) && is_array( $data['months'] ) ? $data['months'] : array();
		$rows   = array();

		foreach ( $months as $month => $totals ) {
			if ( ! preg_match( '/^\d{4}-\d{2}$/', (string) $month ) || ! is_array( $totals ) ) {
				continue;
			}

			$by_provider = isset( $totals['provider'] ) && is_array( $totals['provider'] ) ? $totals['provider'] : array();
			if ( ! $by_provider && isset( $totals['sum'] ) && is_array( $totals['sum'] ) ) {
				$by_provider = array( '' => $totals['sum'] );
			}

			foreach ( $by_provider as $provider => $row ) {
				if ( ! is_array( $row ) || empty( $row['calls'] ) ) {
					continue;
				}
				$rows[] = array(
					'day'           => $month . '-01',
					'engine'        => 'wordpress' === $provider ? 'wordpress' : 'direct',
					'provider'      => sanitize_key( (string) $provider ),
					'model'         => '',
					'requests'      => absint( $row['calls'] ),
					'failed'        => 0,
					'estimated'     => absint( $row['estimated'] ?? 0 ),
					'input_tokens'  => absint( $row['in'] ?? 0 ),
					'output_tokens' => absint( $row['out'] ?? 0 ),
					'cost'          => max( 0, (float) ( $row['cost'] ?? 0 ) ),
					'priced'        => absint( $row['priced'] ?? 0 ),
				);
			}
		}

		return $rows;
	}
}
