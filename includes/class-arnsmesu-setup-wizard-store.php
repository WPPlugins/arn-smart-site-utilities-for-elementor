<?php
/**
 * Setup wizard: the choices of the run and the backup of the last apply.
 *
 *   arnsmesu_setup_state   (not autoloaded) the choices of every step, the step the
 *                          wizard is on, the apply progress and its result
 *   arnsmesu_setup_backup  (not autoloaded) what the last apply changed, for Undo
 *                          setup (ARNSMESU_Setup_Wizard_Apply)
 *
 * Every step's input is cleaned here against the site type registry and its lists
 * (ARNSMESU_Setup_Wizard_Types, ARNSMESU_Setup_Wizard_Profiles) before it is
 * kept.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Store {

	const OPTION          = 'arnsmesu_setup_state';
	const BACKUP_OPTION   = 'arnsmesu_setup_backup';
	const REDIRECT_OPTION = 'arnsmesu_setup_redirect';
	const NOTICE_META     = 'arnsmesu_setup_notice_dismissed';

	/** Version of the stored state (2: the variant of the site type; a version 1 state reads with none). */
	const VERSION = 2;

	/** Steps of the wizard, in their order (the Done screen is not a step). */
	const STEPS = array( 'welcome', 'type', 'plugins', 'features', 'look', 'company', 'apply' );

	/**
	 * Company fields of the company step: the Company Data details, the working hours and
	 * social profiles (social_<network>, ARNSMESU_Setup_Wizard_Profiles::SOCIAL), and the
	 * site title, tagline and site icon (an attachment ID) of WordPress.
	 */
	const COMPANY_FIELDS = array( 'name', 'logo', 'phone', 'whatsapp', 'email', 'address', 'hours', 'social_facebook', 'social_instagram', 'social_linkedin', 'social_x', 'social_youtube', 'social_tiktok', 'site_title', 'tagline', 'site_icon' );

	/** Longest text kept from a company field. */
	const MAX_TEXT = 200;

	/** The parts of a site type's demo content the Apply screen can leave out (PZ-TF-02): its pages and menus, and its sample records. */
	const DEMO_PARTS = array( 'pages', 'records' );

	/**
	 * The state of a new run.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version'      => self::VERSION,
			'step'         => 'welcome',
			'done'         => array(),
			'type'         => '',
			'variant'      => '',
			'level'        => '',
			'features'     => array(),
			'store_mode'   => 'mixed',
			'look'         => array(
				'skip'    => 0,
				'palette' => 'vendix',
				'fonts'   => 'system',
				'hf'      => 0,
			),
			'company'      => array_fill_keys( self::COMPANY_FIELDS, '' ),
			'sample_pages' => 0,
			'demo_scope'   => array_fill_keys( self::DEMO_PARTS, 1 ),
			'progress'     => array(),
			'result'       => array(),
			'completed'    => 0,
			'applied_at'   => 0,
		);
	}

	/**
	 * The whole state: the stored one over the defaults, every value in its
	 * allowed form.
	 *
	 * @return array
	 */
	public static function state() {
		$stored = get_option( self::OPTION, array() );
		return self::normalize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Keep the input of one step: it is cleaned, the step is marked done and
	 * becomes the step the wizard is on (the screen works out the next one).
	 *
	 * @param string $step Step from STEPS.
	 * @param array  $raw  Input of the step, in the keys of the state.
	 * @return array|WP_Error The state after saving.
	 */
	public static function save_step( $step, array $raw ) {
		$step = sanitize_key( (string) $step );
		if ( ! in_array( $step, self::STEPS, true ) ) {
			return new WP_Error( 'arnsmesu_setup_step', __( 'This setup step does not exist.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$state = self::state();
		$clean = self::sanitize_step( $step, $raw, $state );

		// A new site type, variant or level starts its feature list and its demo content again.
		if ( 'type' === $step && ( $clean['type'] !== $state['type'] || $clean['variant'] !== $state['variant'] || $clean['level'] !== $state['level'] ) ) {
			$clean['features']   = array();
			$clean['store_mode'] = 'mixed';
			$clean['demo_scope'] = self::defaults()['demo_scope'];
		}

		// A choice changed after an apply stopped half way: the next apply starts again from its
		// first step, which undoes the stopped one (its backup is kept until then), so every
		// step runs with the new choices from the site as it was before.
		if ( $state['progress'] && self::changes( $state, $clean ) ) {
			$state['progress'] = array();
			$state['result']   = array();
		}

		$state         = array_merge( $state, $clean );
		$state['step'] = $step;
		$state['done'] = array_values( array_unique( array_merge( $state['done'], array( $step ) ) ) );
		self::write( $state );
		return self::state();
	}

	/**
	 * The cleaned input of one step: only the keys the step owns.
	 *
	 * @param string $step  Step from STEPS.
	 * @param array  $raw   Input of the step.
	 * @param array  $state The state now (the site type, variant and level the lists depend on).
	 * @return array
	 */
	public static function sanitize_step( $step, array $raw, array $state ) {
		switch ( $step ) {
			case 'type':
				$types  = ARNSMESU_Setup_Wizard_Profiles::types();
				$type   = self::choice( $raw, 'type', array_keys( $types ) );
				$levels = '' !== $type ? ARNSMESU_Setup_Wizard_Profiles::free_levels( $type ) : array();
				return array(
					'type'    => $type,
					'variant' => '' !== $type ? self::choice( $raw, 'variant', array_keys( $types[ $type ]['variants'] ) ) : '',
					'level'   => self::choice( $raw, 'level', $levels ),
				);
			case 'features':
				return array(
					'features'   => self::clean_features( self::part( $raw, 'features' ), $state['type'], $state['level'], $state['variant'] ),
					'store_mode' => self::clean_store_mode( $raw ),
				);
			case 'look':
				return array(
					'look' => self::clean_look( self::part( $raw, 'look' ), $state['type'], $state['variant'] ),
				);
			case 'company':
				return array(
					'company' => self::clean_company( self::part( $raw, 'company' ) ),
				);
			case 'apply':
				return array(
					'sample_pages' => self::flag( $raw, 'sample_pages' ),
					// Without the demo boxes on the screen (a site type without a demo) every part stays chosen.
					'demo_scope'   => isset( $raw['demo_scope'] ) && is_array( $raw['demo_scope'] ) ? self::clean_scope( $raw['demo_scope'] ) : self::defaults()['demo_scope'],
				);
		}
		// welcome and plugins keep nothing.
		return array();
	}

	/**
	 * A new run: the choices are forgotten. The backup of the last apply stays,
	 * so it can still be undone; an apply that stopped half way is undone by the
	 * first step of the next one.
	 *
	 * @return void
	 */
	public static function reset() {
		delete_option( self::OPTION );
	}

	/**
	 * Write apply progress and results into the state (ARNSMESU_Setup_Wizard_Apply).
	 *
	 * @param array $changes State keys and their new values.
	 * @return array The state after writing.
	 */
	public static function update( array $changes ) {
		$state = array_merge( self::state(), $changes );
		self::write( $state );
		return self::state();
	}

	/**
	 * The backup of the last apply, or null when there is none.
	 *
	 * @return array|null
	 */
	public static function backup() {
		$backup = get_option( self::BACKUP_OPTION, null );
		if ( ! is_array( $backup ) || empty( $backup['created'] ) || ! array_key_exists( 'settings', $backup ) ) {
			return null;
		}
		return $backup;
	}

	/**
	 * Keep the backup of this apply (not autoloaded).
	 *
	 * @param array $backup Backup (ARNSMESU_Setup_Wizard_Apply).
	 * @return void
	 */
	public static function save_backup( array $backup ) {
		update_option( self::BACKUP_OPTION, $backup, false );
	}

	/** Forget the backup (after Undo setup). */
	public static function delete_backup() {
		delete_option( self::BACKUP_OPTION );
	}

	/**
	 * The features of a site type, variant and level that are on: the profile's
	 * choice, changed by the features step. The store type is on when the store
	 * sells physical or digital products only ("Both" changes nothing).
	 *
	 * @param array $state State.
	 * @return string[] Feature IDs.
	 */
	public static function features_on( array $state ) {
		$on = array();
		foreach ( ARNSMESU_Setup_Wizard_Profiles::features( $state['type'], $state['level'], $state['variant'] ) as $id => $feature ) {
			if ( 'choice' === $feature['kind'] ) {
				$value = 'mixed' !== $state['store_mode'];
			} else {
				$value = array_key_exists( $id, $state['features'] ) ? $state['features'][ $id ] : $feature['on'];
			}
			if ( $value ) {
				$on[] = $id;
			}
		}
		return $on;
	}

	/**
	 * Whether cleaned step input differs from the state.
	 *
	 * @param array $state State.
	 * @param array $clean Cleaned step input.
	 * @return bool
	 */
	private static function changes( array $state, array $clean ) {
		foreach ( $clean as $key => $value ) {
			if ( ! array_key_exists( $key, $state ) || $state[ $key ] !== $value ) {
				return true;
			}
		}
		return false;
	}

	/* Cleaning ---------------------------------------------------------------- */

	/**
	 * Stored state in its allowed form (an older or changed option included).
	 *
	 * @param array $stored Stored state.
	 * @return array
	 */
	private static function normalize( array $stored ) {
		$defaults = self::defaults();
		$state    = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );

		$state['version'] = self::VERSION;
		$state['step']    = in_array( $state['step'], self::STEPS, true ) ? $state['step'] : 'welcome';
		$state['done']    = array_values( array_intersect( self::STEPS, is_array( $state['done'] ) ? $state['done'] : array() ) );

		$types = ARNSMESU_Setup_Wizard_Profiles::types();
		if ( ! is_string( $state['type'] ) || ! isset( $types[ $state['type'] ] ) ) {
			$state['type'] = '';
		}
		// A version 1 state has no variant: the type itself.
		if ( '' === $state['type'] || ! is_string( $state['variant'] ) || ! isset( $types[ $state['type'] ]['variants'][ $state['variant'] ] ) ) {
			$state['variant'] = '';
		}
		if ( '' === $state['type'] || ! is_string( $state['level'] ) || ! in_array( $state['level'], ARNSMESU_Setup_Wizard_Profiles::free_levels( $state['type'] ), true ) ) {
			$state['level'] = '';
		}

		$state['features']     = self::clean_features( is_array( $state['features'] ) ? $state['features'] : array(), $state['type'], $state['level'], $state['variant'] );
		$state['store_mode']   = self::clean_store_mode( array( 'store_mode' => $state['store_mode'] ) );
		$state['look']         = self::clean_look( is_array( $state['look'] ) ? $state['look'] : array(), $state['type'], $state['variant'] );
		$state['company']      = self::clean_company( is_array( $state['company'] ) ? $state['company'] : array() );
		$state['sample_pages'] = empty( $state['sample_pages'] ) ? 0 : 1;
		// A state kept before the demo choice has every part (the defaults).
		$state['demo_scope']   = self::clean_scope( is_array( $state['demo_scope'] ) ? $state['demo_scope'] : $defaults['demo_scope'] );

		$progress = array();
		foreach ( is_array( $state['progress'] ) ? $state['progress'] : array() as $key => $value ) {
			if ( is_string( $key ) && '' !== sanitize_key( $key ) && ! empty( $value ) ) {
				$progress[ sanitize_key( $key ) ] = 1;
			}
		}
		$state['progress']   = $progress;
		$state['result']     = is_array( $state['result'] ) ? $state['result'] : array();
		$state['completed']  = empty( $state['completed'] ) ? 0 : 1;
		$state['applied_at'] = absint( $state['applied_at'] );
		return $state;
	}

	/**
	 * The on/off choice of every switch the site type, variant and level list (the
	 * store type is a choice of its own, store_mode).
	 *
	 * @param array  $raw     Feature ID => 0/1.
	 * @param string $type    Site type.
	 * @param string $level   Level.
	 * @param string $variant Variant.
	 * @return array<string,int>
	 */
	private static function clean_features( array $raw, $type, $level, $variant ) {
		$clean = array();
		foreach ( ARNSMESU_Setup_Wizard_Profiles::features( $type, $level, $variant ) as $id => $feature ) {
			if ( 'switch' !== $feature['kind'] || ! array_key_exists( $id, $raw ) ) {
				continue;
			}
			$clean[ $id ] = self::flag( $raw, $id );
		}
		return $clean;
	}

	/**
	 * What the store sells: physical, digital or mixed ("Both"; the default).
	 *
	 * @param array $raw Step input with store_mode.
	 * @return string
	 */
	private static function clean_store_mode( array $raw ) {
		$mode = self::choice( $raw, 'store_mode', array_keys( ARNSMESU_Setup_Wizard_Profiles::store_modes() ) );
		return '' !== $mode ? $mode : 'mixed';
	}

	/**
	 * The look choices: a known palette and font pair of the site type and variant
	 * (the first of each list when the choice is unknown) and whether the simple
	 * header and footer are added.
	 *
	 * @param array  $raw     Look input.
	 * @param string $type    Site type (its demo's colors are a palette).
	 * @param string $variant Variant.
	 * @return array
	 */
	private static function clean_look( array $raw, $type, $variant ) {
		$look  = ARNSMESU_Setup_Wizard_Profiles::look( $type, $variant );
		$clean = array(
			'skip'    => self::flag( $raw, 'skip' ),
			'palette' => self::choice( $raw, 'palette', wp_list_pluck( $look['palettes'], 'id' ) ),
			'fonts'   => self::choice( $raw, 'fonts', wp_list_pluck( $look['fonts'], 'id' ) ),
			'hf'      => self::flag( $raw, 'hf' ),
		);
		foreach ( array( 'palette' => 'palettes', 'fonts' => 'fonts' ) as $key => $list ) {
			if ( '' === $clean[ $key ] && $look[ $list ] ) {
				$clean[ $key ] = $look[ $list ][0]['id'];
			}
		}
		return $clean;
	}

	/**
	 * Company details as Company Data keeps them: texts, an address of the logo,
	 * an e-mail address, the working hours and the addresses of the social
	 * profiles; and the site title, tagline and the attachment ID of an image for
	 * the site icon ('' for none). The input is unslashed already (the screen
	 * unslashes the request; the stored state is cleaned again on every read), so a
	 * backslash in a name or address stays.
	 *
	 * @param array $raw Company input.
	 * @return array<string,string>
	 */
	private static function clean_company( array $raw ) {
		$text  = static function ( $field ) use ( $raw ) {
			return isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) ? (string) $raw[ $field ] : '';
		};
		$icon  = absint( $text( 'site_icon' ) );
		$clean = array(
			'name'       => self::shorten( sanitize_text_field( $text( 'name' ) ) ),
			'logo'       => esc_url_raw( $text( 'logo' ), array( 'http', 'https' ) ),
			'phone'      => self::shorten( sanitize_text_field( $text( 'phone' ) ) ),
			'whatsapp'   => self::shorten( sanitize_text_field( $text( 'whatsapp' ) ) ),
			'email'      => sanitize_email( $text( 'email' ) ),
			'address'    => self::shorten( sanitize_textarea_field( $text( 'address' ) ) ),
			'hours'      => self::shorten( sanitize_textarea_field( $text( 'hours' ) ) ),
			'site_title' => self::shorten( sanitize_text_field( $text( 'site_title' ) ) ),
			'tagline'    => self::shorten( sanitize_text_field( $text( 'tagline' ) ) ),
			'site_icon'  => $icon && wp_attachment_is_image( $icon ) ? (string) $icon : '',
		);
		foreach ( ARNSMESU_Setup_Wizard_Profiles::SOCIAL as $network ) {
			$clean[ 'social_' . $network ] = esc_url_raw( $text( 'social_' . $network ), array( 'http', 'https' ) );
		}
		return array_merge( array_fill_keys( self::COMPANY_FIELDS, '' ), $clean );
	}

	/**
	 * The demo choice of the Apply screen: 1 for each part of DEMO_PARTS that is ticked.
	 *
	 * @param array $raw Part => checkbox value.
	 * @return array<string,int>
	 */
	private static function clean_scope( array $raw ) {
		$clean = array();
		foreach ( self::DEMO_PARTS as $part ) {
			$clean[ $part ] = self::flag( $raw, $part );
		}
		return $clean;
	}

	/** A nested part of a step's input (features, look, company), empty when it is not an array. */
	private static function part( array $raw, $key ) {
		return isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
	}

	private static function shorten( $value ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_TEXT, 'UTF-8' ) : substr( $value, 0, self::MAX_TEXT );
	}

	/** A checkbox value: 1 for a set, non-empty scalar, 0 otherwise. */
	private static function flag( array $raw, $field ) {
		return isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) && ! in_array( (string) $raw[ $field ], array( '', '0' ), true ) ? 1 : 0;
	}

	/** A value from a fixed list, '' when it is not on the list. */
	private static function choice( array $raw, $field, array $allowed ) {
		$value = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) ? sanitize_key( (string) $raw[ $field ] ) : '';
		return in_array( $value, $allowed, true ) ? $value : '';
	}

	private static function write( array $state ) {
		update_option( self::OPTION, $state, false );
	}
}
