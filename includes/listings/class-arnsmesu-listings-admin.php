<?php
/**
 * Listings (VDX-F-072 b): the settings of the module — cleaning arnsmesu_settings['listings']
 * and the Smart Features → Listings tab (tab_label(); views/panel.php draws the panel of
 * views/settings.php through render_panel()).
 *
 * ARNSMESU_Admin::sanitize_settings() calls sanitize( $input, $old ) for the Smart Features
 * section and for a whole-option write (setup wizard): a missing section (null) keeps the
 * saved value; a key missing from the input keeps its saved value, so a writer may send
 * only what it changes. The panel sends a hidden "0" before each checkbox, so an unticked
 * box arrives as 0.
 *
 * A type's profile is saved as the values that differ from its definition, cleaned by
 * sanitize_profile(): roles and filters must name fields or taxonomies of the type,
 * numbers are kept in their ranges, unknown keys are dropped.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Admin {

	/** Panel slug (ARNSMESU_Tool_UI::panel_open(); the tab of the Smart Features screen). */
	const PANEL = 'smart-features-listings';

	/** Visitor filter kinds of a profile. */
	const FILTER_MODES = array( 'range', 'select', 'multi', 'toggle', 'keyword' );

	/** Most filters of one type. */
	const MAX_FILTERS = 30;

	/** Structured data a profile may print. */
	const SCHEMAS = array( '', 'JobPosting', 'Vehicle', 'Product' );

	/** Highest listing fee of a type (store currency). */
	const FEE_MAX = 1000000;

	/**
	 * The name of the module's tab under Smart Features (ARNSMESU_Admin::SITE_MODULES).
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Listings', 'arn-smart-site-utilities-for-elementor' );
	}

	/* Sanitize ----------------------------------------------------------------- */

	/**
	 * The keys of arnsmesu_settings['listings'].
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_keys( ARNSMESU_Listings::default_settings() );
	}

	/**
	 * Cleans the submitted listings settings.
	 *
	 * @param mixed $input Submitted arnsmesu_settings['listings']; null when the form had none.
	 * @param mixed $old   Saved value.
	 * @return array
	 */
	public static function sanitize( $input, $old ) {
		$old = is_array( $old ) ? $old : array();
		if ( null === $input ) {
			return $old;
		}
		$input   = is_array( $input ) ? $input : array();
		$current = ARNSMESU_Listings::merge( ARNSMESU_Listings::default_settings(), $old );
		$clean   = array();

		foreach ( self::keys() as $key ) {
			$value = array_key_exists( $key, $input ) ? $input[ $key ] : null;
			switch ( $key ) {
				case 'enabled':
					$clean[ $key ] = null === $value ? (int) $current[ $key ] : self::flag( $value );
					break;
				case 'types':
					$clean[ $key ] = self::sanitize_types( $value, $current[ $key ] );
					break;
				case 'guest_owner':
					$clean[ $key ] = null === $value ? (int) $current[ $key ] : self::guest_owner( $value );
					break;
				case 'currency':
					$code          = is_scalar( $value ) ? strtoupper( trim( (string) $value ) ) : '';
					$clean[ $key ] = null === $value ? $current[ $key ] : ( preg_match( '/^[A-Z]{3}$/', $code ) ? $code : '' );
					break;
				case 'area_unit':
					$clean[ $key ] = self::choice( $value, array( 'sqft', 'sqm' ), $current[ $key ] );
					break;
				case 'distance_unit':
					$clean[ $key ] = self::choice( $value, array( 'mi', 'km' ), $current[ $key ] );
					break;
				case 'map':
					$clean[ $key ] = self::sanitize_map( is_array( $value ) ? $value : array(), $current[ $key ] );
					break;
				case 'favorites':
					$value         = is_array( $value ) ? $value : array();
					$clean[ $key ] = array(
						'guests' => array_key_exists( 'guests', $value ) ? self::flag( $value['guests'] ) : (int) $current[ $key ]['guests'],
					);
					break;
				case 'compare_max':
					$clean[ $key ] = self::number( $value, $current[ $key ], 2, 4 );
					break;
				case 'reports':
					$clean[ $key ] = self::sanitize_reports( is_array( $value ) ? $value : array(), $current[ $key ] );
					break;
				case 'jobs':
					$value         = is_array( $value ) ? $value : array();
					$clean[ $key ] = array(
						'resume_access'    => self::choice( isset( $value['resume_access'] ) ? $value['resume_access'] : null, array( 'admin', 'employer' ), $current[ $key ]['resume_access'] ),
						'file_mb'          => self::number( isset( $value['file_mb'] ) ? $value['file_mb'] : null, $current[ $key ]['file_mb'], 1, 10 ),
						'notify_candidate' => array_key_exists( 'notify_candidate', $value ) ? self::flag( $value['notify_candidate'] ) : (int) $current[ $key ]['notify_candidate'],
					);
					break;
			}
		}
		return $clean;
	}

	/**
	 * The saved profile values of the built-in types with the submitted ones over them.
	 * Other post types are dropped.
	 *
	 * @param mixed $input Submitted types (post type => profile values) or null.
	 * @param mixed $old   Saved types.
	 * @return array
	 */
	private static function sanitize_types( $input, $old ) {
		$old   = is_array( $old ) ? $old : array();
		$input = is_array( $input ) ? $input : array();
		$clean = array();
		foreach ( ARNSMESU_Listings::post_types() as $post_type ) {
			$saved = isset( $old[ $post_type ] ) && is_array( $old[ $post_type ] ) ? $old[ $post_type ] : array();
			if ( isset( $input[ $post_type ] ) && is_array( $input[ $post_type ] ) ) {
				$saved = ARNSMESU_Listings::merge( $saved, self::sanitize_profile( $post_type, $input[ $post_type ] ) );
			}
			if ( array() !== $saved ) {
				$clean[ $post_type ] = $saved;
			}
		}
		return $clean;
	}

	/**
	 * Cleans submitted profile values of a built-in type; only the keys given come back.
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $raw       Submitted profile values.
	 * @return array
	 */
	public static function sanitize_profile( $post_type, $raw ) {
		$definition = ARNSMESU_Listings::definition( $post_type );
		if ( null === $definition || ! is_array( $raw ) ) {
			return array();
		}
		$fields     = array_keys( $definition['fields'] );
		$taxonomies = array_keys( $definition['taxonomies'] );
		$clean      = array();

		foreach ( array( 'enabled', 'report', 'map', 'favorites' ) as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = self::flag( $raw[ $key ] );
			}
		}
		if ( array_key_exists( 'compare', $raw ) ) {
			// Compare is a vehicle feature.
			$clean['compare'] = 'vehicle' === $definition['family'] ? self::flag( $raw['compare'] ) : 0;
		}
		if ( isset( $raw['roles'] ) && is_array( $raw['roles'] ) ) {
			foreach ( $raw['roles'] as $role => $key ) {
				if ( ! in_array( $role, ARNSMESU_Listings::ROLES, true ) || ! is_string( $key ) ) {
					continue;
				}
				$key   = sanitize_key( $key );
				$names = 'make_tax' === $role ? $taxonomies : $fields;
				if ( '' === $key || in_array( $key, $names, true ) ) {
					$clean['roles'][ $role ] = $key;
				}
			}
		}
		if ( isset( $raw['card'] ) ) {
			$clean['card'] = array_slice( self::keys_of( $raw['card'], $fields ), 0, 4 );
		}
		if ( isset( $raw['facts'] ) ) {
			$clean['facts'] = self::keys_of( $raw['facts'], $fields );
		}
		if ( isset( $raw['filters'] ) ) {
			$clean['filters'] = self::sanitize_filters( $raw['filters'], $fields, $taxonomies );
		}
		if ( isset( $raw['submission'] ) && is_array( $raw['submission'] ) ) {
			$clean['submission'] = self::sanitize_submission( $raw['submission'], $fields, $taxonomies );
		}
		if ( isset( $raw['expiry'] ) && is_array( $raw['expiry'] ) ) {
			$limits = array(
				'days'   => array( 0, 365 ),
				'remind' => array( 0, 30 ),
			);
			foreach ( $limits as $key => $range ) {
				if ( array_key_exists( $key, $raw['expiry'] ) ) {
					$clean['expiry'][ $key ] = self::number( $raw['expiry'][ $key ], $range[0], $range[0], $range[1] );
				}
			}
			if ( array_key_exists( 'renew', $raw['expiry'] ) ) {
				$clean['expiry']['renew'] = self::flag( $raw['expiry']['renew'] );
			}
		}
		if ( isset( $raw['states'] ) ) {
			$clean['states'] = self::keys_of( $raw['states'], ARNSMESU_Listings_Status::STATES );
		}
		if ( array_key_exists( 'sold_days', $raw ) ) {
			$clean['sold_days'] = self::number( $raw['sold_days'], 0, 0, 365 );
		}
		if ( array_key_exists( 'contact', $raw ) ) {
			$clean['contact'] = self::choice( $raw['contact'], array( 'owner', 'site', 'none' ), 'owner' );
		}
		if ( array_key_exists( 'schema', $raw ) ) {
			$clean['schema'] = self::choice( $raw['schema'], self::SCHEMAS, '' );
		}
		return $clean;
	}

	/**
	 * Cleans the submission values of a profile; only the keys given come back.
	 *
	 * @param array    $raw        Submitted values.
	 * @param string[] $fields     Field keys of the type.
	 * @param string[] $taxonomies Taxonomies of the type.
	 * @return array
	 */
	private static function sanitize_submission( array $raw, array $fields, array $taxonomies ) {
		$clean = array();
		foreach ( array( 'enabled', 'edit_moderation' ) as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = self::flag( $raw[ $key ] );
			}
		}
		if ( array_key_exists( 'who', $raw ) ) {
			$clean['who'] = self::choice( $raw['who'], array( 'members', 'anyone' ), 'members' );
		}
		if ( array_key_exists( 'approval', $raw ) ) {
			$clean['approval'] = self::choice( $raw['approval'], array( 'manual', 'auto' ), 'manual' );
		}
		if ( array_key_exists( 'photos_max', $raw ) ) {
			$clean['photos_max'] = self::number( $raw['photos_max'], 10, 1, 30 );
		}
		if ( array_key_exists( 'photo_mb', $raw ) ) {
			$clean['photo_mb'] = self::number( $raw['photo_mb'], 5, 1, 20 );
		}
		if ( array_key_exists( 'fee', $raw ) ) {
			// The listing fee in the store currency (ARNSMESU_Listings_Payments), two decimals, at most FEE_MAX.
			$fee          = is_scalar( $raw['fee'] ) && is_numeric( trim( (string) $raw['fee'] ) ) ? (float) $raw['fee'] : 0;
			$clean['fee'] = min( self::FEE_MAX, max( 0, round( $fee, 2 ) ) );
		}
		if ( isset( $raw['taxonomies'] ) ) {
			$clean['taxonomies'] = self::keys_of( $raw['taxonomies'], $taxonomies );
		}
		if ( isset( $raw['fields'] ) ) {
			$clean['fields'] = self::keys_of( $raw['fields'], $fields );
		}
		if ( array_key_exists( 'terms_page', $raw ) ) {
			$clean['terms_page'] = is_scalar( $raw['terms_page'] ) ? absint( $raw['terms_page'] ) : 0;
		}
		return $clean;
	}

	/**
	 * Cleans the visitor filters of a profile: a field of the type, "tax:<taxonomy of the
	 * type>" or "state", once each; "parent" names another filter of the list.
	 *
	 * @param mixed    $raw        Submitted filters.
	 * @param string[] $fields     Field keys of the type.
	 * @param string[] $taxonomies Taxonomies of the type.
	 * @return array[]
	 */
	private static function sanitize_filters( $raw, array $fields, array $taxonomies ) {
		$allowed = array_merge( $fields, array( 'state' ) );
		foreach ( $taxonomies as $taxonomy ) {
			$allowed[] = 'tax:' . $taxonomy;
		}
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $filter ) {
			if ( ! is_array( $filter ) || ! isset( $filter['key'] ) || ! is_string( $filter['key'] ) ) {
				continue;
			}
			$key = trim( $filter['key'] );
			if ( ! in_array( $key, $allowed, true ) || isset( $clean[ $key ] ) || count( $clean ) >= self::MAX_FILTERS ) {
				continue;
			}
			$clean[ $key ] = array(
				'key'    => $key,
				'mode'   => self::choice( isset( $filter['mode'] ) ? $filter['mode'] : null, self::FILTER_MODES, 'select' ),
				'label'  => isset( $filter['label'] ) && is_string( $filter['label'] ) ? sanitize_text_field( $filter['label'] ) : '',
				'parent' => isset( $filter['parent'] ) && is_string( $filter['parent'] ) ? trim( $filter['parent'] ) : '',
			);
		}
		foreach ( $clean as $key => $filter ) {
			if ( '' !== $filter['parent'] && ( $filter['parent'] === $key || ! isset( $clean[ $filter['parent'] ] ) ) ) {
				$clean[ $key ]['parent'] = '';
			}
		}
		return array_values( $clean );
	}

	/**
	 * Cleans the map settings.
	 *
	 * @param array $raw     Submitted values.
	 * @param array $current Saved values.
	 * @return array
	 */
	private static function sanitize_map( array $raw, array $current ) {
		$defaults = ARNSMESU_Listings::default_settings();
		$clean    = $current;
		if ( array_key_exists( 'tiles', $raw ) ) {
			$tiles          = is_string( $raw['tiles'] ) ? trim( $raw['tiles'] ) : '';
			$clean['tiles'] = self::valid_tiles( $tiles ) ? $tiles : $defaults['map']['tiles'];
		}
		if ( array_key_exists( 'attribution', $raw ) ) {
			$text                 = is_string( $raw['attribution'] ) ? sanitize_text_field( $raw['attribution'] ) : '';
			$clean['attribution'] = '' !== $text ? $text : $defaults['map']['attribution'];
		}
		if ( array_key_exists( 'click_to_load', $raw ) ) {
			$clean['click_to_load'] = self::flag( $raw['click_to_load'] );
		}
		if ( array_key_exists( 'zoom', $raw ) ) {
			$clean['zoom'] = self::number( $raw['zoom'], $current['zoom'], 1, 19 );
		}
		return $clean;
	}

	/**
	 * Whether a tile address is an https address with {z}, {x} and {y} and nothing that
	 * could leave an attribute or a URL (esc_url_raw() would remove the braces).
	 *
	 * @param string $tiles Address template.
	 * @return bool
	 */
	private static function valid_tiles( $tiles ) {
		return 1 === preg_match( '#^https://[A-Za-z0-9.\-]+(?::\d+)?/[A-Za-z0-9\-._~/{}@%&=+,;:!$*()?]*$#', $tiles )
			&& false !== strpos( $tiles, '{z}' )
			&& false !== strpos( $tiles, '{x}' )
			&& false !== strpos( $tiles, '{y}' );
	}

	/**
	 * Cleans the report settings.
	 *
	 * @param array $raw     Submitted values.
	 * @param array $current Saved values.
	 * @return array
	 */
	private static function sanitize_reports( array $raw, array $current ) {
		$clean = $current;
		if ( array_key_exists( 'enabled', $raw ) ) {
			$clean['enabled'] = self::flag( $raw['enabled'] );
		}
		if ( array_key_exists( 'notify', $raw ) ) {
			$email           = is_string( $raw['notify'] ) ? sanitize_email( $raw['notify'] ) : '';
			$clean['notify'] = '' !== $email && is_email( $email ) ? $email : '';
		}
		$limits = array(
			'strikes'      => array( 1, 10 ),
			'strike_days'  => array( 30, 3650 ),
			'suspend_days' => array( 1, 3650 ),
			// A removal can be appealed for at least six months (EU Digital Services Act, Article 20).
			'appeal_days'  => array( 180, 3650 ),
			'abuse_limit'  => array( 0, 20 ),
		);
		foreach ( $limits as $key => $range ) {
			if ( array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = self::number( $raw[ $key ], $current[ $key ], $range[0], $range[1] );
			}
		}
		if ( array_key_exists( 'reasons', $raw ) ) {
			$lines = is_array( $raw['reasons'] ) ? $raw['reasons'] : preg_split( '/\r\n|\r|\n/', is_string( $raw['reasons'] ) ? $raw['reasons'] : '' );
			$texts = array();
			foreach ( $lines as $line ) {
				$line = is_scalar( $line ) ? sanitize_text_field( (string) $line ) : '';
				if ( '' !== $line && ! in_array( $line, $texts, true ) ) {
					$texts[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 100 ) : substr( $line, 0, 100 );
				}
			}
			$clean['reasons'] = array_slice( $texts, 0, 20 );
		}
		return $clean;
	}

	/**
	 * A user who may own visitors' listings (one who may edit others' posts), or 0.
	 *
	 * @param mixed $value Submitted user ID.
	 * @return int
	 */
	private static function guest_owner( $value ) {
		$user_id = is_scalar( $value ) ? absint( $value ) : 0;
		return $user_id > 0 && user_can( $user_id, 'edit_others_posts' ) ? $user_id : 0;
	}

	/**
	 * 1 for a ticked box ("1", "on", true), 0 otherwise.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	private static function flag( $value ) {
		return is_scalar( $value ) && '' !== (string) $value && '0' !== (string) $value ? 1 : 0;
	}

	/**
	 * A whole number in a range; the fallback when none was submitted or it is no number.
	 *
	 * @param mixed $value    Submitted value.
	 * @param int   $fallback Value without a number.
	 * @param int   $min      Smallest.
	 * @param int   $max      Largest.
	 * @return int
	 */
	private static function number( $value, $fallback, $min, $max ) {
		if ( ! is_scalar( $value ) || ! is_numeric( trim( (string) $value ) ) ) {
			return (int) $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * One of the allowed values; the fallback otherwise.
	 *
	 * @param mixed    $value    Submitted value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Value otherwise.
	 * @return string
	 */
	private static function choice( $value, array $allowed, $fallback ) {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : (string) $fallback;
	}

	/**
	 * The allowed keys of a submitted list, once each, in the submitted order.
	 *
	 * @param mixed    $raw     Submitted list.
	 * @param string[] $allowed Allowed keys.
	 * @return string[]
	 */
	private static function keys_of( $raw, array $allowed ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key ) {
			if ( is_string( $key ) && in_array( $key, $allowed, true ) && ! in_array( $key, $clean, true ) ) {
				$clean[] = $key;
			}
		}
		return $clean;
	}

	/* Panel -------------------------------------------------------------------- */

	/**
	 * Smart Features → Listings (views/panel.php, which the Smart Features screen requires
	 * inside its form): the panel of views/settings.php.
	 *
	 * @return void
	 */
	public static function render_panel() {
		$settings = ARNSMESU_Listings::settings();
		$families = ARNSMESU_Listings::definitions();
		$taken    = ARNSMESU_Pro_Handover::handles( 'listings' );
		include __DIR__ . '/views/settings.php';
	}

	/**
	 * The form name of a listings setting.
	 *
	 * @param string[] $path Keys below arnsmesu_settings[listings], e.g. array( 'types', 'cl_listing', 'enabled' ).
	 * @return string
	 */
	private static function name( array $path ) {
		return ARNSMESU_Admin::OPTION_KEY . '[listings][' . implode( '][', $path ) . ']';
	}

	/**
	 * The element ID of a listings setting.
	 *
	 * @param string[] $path Keys (name()).
	 * @return string
	 */
	private static function id( array $path ) {
		return 'arnsmesu-lst-' . str_replace( '_', '-', implode( '-', $path ) );
	}

	/**
	 * A checkbox; the hidden "0" before it is sent when it is not ticked.
	 *
	 * @param string[] $path    Keys (name()).
	 * @param mixed    $checked Saved value.
	 * @param string   $label   Label.
	 * @return void
	 */
	private static function checkbox( array $path, $checked, $label ) {
		?>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<input type="hidden" name="<?php echo esc_attr( self::name( $path ) ); ?>" value="0">
			<label for="<?php echo esc_attr( self::id( $path ) ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( self::id( $path ) ); ?>" name="<?php echo esc_attr( self::name( $path ) ); ?>" value="1" <?php checked( ! empty( $checked ) ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * A number field.
	 *
	 * @param string[]  $path  Keys (name()).
	 * @param int|float $value Saved value.
	 * @param int       $min   Smallest.
	 * @param int       $max   Largest.
	 * @param string    $label Label.
	 * @param string    $help  Description under the field.
	 * @param string    $step  Step of the input: "1" for whole numbers, "0.01" for an amount.
	 * @return void
	 */
	private static function number_field( array $path, $value, $min, $max, $label, $help = '', $step = '1' ) {
		$id = self::id( $path );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
			<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $path ) ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( (string) $value ); ?>"<?php echo '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : ''; ?>>
			<?php if ( '' !== $help ) : ?>
				<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A text field.
	 *
	 * @param string[] $path  Keys (name()).
	 * @param string   $value Saved value.
	 * @param string   $label Label.
	 * @param string   $help  Description under the field.
	 * @param string   $type  Input type.
	 * @return void
	 */
	private static function text_field( array $path, $value, $label, $help = '', $type = 'text' ) {
		$id = self::id( $path );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
			<input type="<?php echo esc_attr( $type ); ?>" class="regular-text" dir="ltr" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $path ) ); ?>" value="<?php echo esc_attr( (string) $value ); ?>"<?php echo '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : ''; ?>>
			<?php if ( '' !== $help ) : ?>
				<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A select field.
	 *
	 * @param string[]             $path    Keys (name()).
	 * @param string               $value   Saved value.
	 * @param array<string,string> $options Value => label.
	 * @param string               $label   Label.
	 * @return void
	 */
	private static function select_field( array $path, $value, array $options, $label ) {
		$id = self::id( $path );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $path ) ); ?>">
				<?php foreach ( $options as $option => $text ) : ?>
					<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( (string) $value, (string) $option ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}
}
