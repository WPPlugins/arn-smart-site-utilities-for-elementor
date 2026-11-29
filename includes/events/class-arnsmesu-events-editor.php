<?php
/**
 * Events: the "Event details" box of the event edit screen (bilet-e/ONERI.md K4).
 *
 * Start and end (local time) with the time zone and "whole day", attendance (at the venue,
 * online, both) and the online link, organizer and performers, and the tickets: the switch
 * "Take tickets or registrations", the event's whole pool of places and the ticket type
 * (name, description, price, places, sale start and end, least and most per order; its
 * key is kept in a hidden field and never changes). An event made with ARN Smart Vendix
 * may have more types: the box edits the first one and keeps the others with their tickets.
 * The venue is the Venues box of the screen.
 *
 * Saving (nonce, edit_post) writes the fields on the post and, for the post of the default
 * language, its date row and places (ARNSMESU_Events_Occurrences::sync()). A translation
 * keeps its own type names and descriptions; prices, places and times are the original's.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Editor {

	/** Nonce action and field of the box. */
	const NONCE = 'arnsmesu_tk_event';

	/**
	 * Hooks of the box (admin, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . ARNSMESU_Events_Post_Types::POST_TYPE, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . ARNSMESU_Events_Post_Types::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Adds the box.
	 *
	 * @return void
	 */
	public static function add_box() {
		add_meta_box( 'arnsmesu-tk-event', __( 'Event details', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render' ), ARNSMESU_Events_Post_Types::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Event.
	 * @return void
	 */
	public static function render( $post ) {
		$id       = (int) $post->ID;
		$original = ARNSMESU_Events_Post_Types::original_id( $id );
		$meta     = static function ( $key ) use ( $id ) {
			return (string) get_post_meta( $id, $key, true );
		};
		// A translation shows the original's types with its own names.
		$types    = $original === $id ? ARNSMESU_Events_Post_Types::stored_types( $id ) : ARNSMESU_Events_Post_Types::types( $id );
		$zone     = $meta( ARNSMESU_Events_Post_Types::META_TIMEZONE );
		$mode     = $meta( ARNSMESU_Events_Post_Types::META_MODE );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<div class="arnsmesu-tk-editor">
			<?php if ( $original !== $id ) : ?>
				<p class="description"><?php esc_html_e( 'This is a translation: times, prices and places come from the event in the default language. Here you translate the names and descriptions of the ticket types.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<fieldset>
				<legend><?php esc_html_e( 'When', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<label><span><?php esc_html_e( 'Starts', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="datetime-local" name="arnsmesu_tk[start]" value="<?php echo esc_attr( str_replace( ' ', 'T', $meta( ARNSMESU_Events_Post_Types::META_START ) ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Ends', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="datetime-local" name="arnsmesu_tk[end]" value="<?php echo esc_attr( str_replace( ' ', 'T', $meta( ARNSMESU_Events_Post_Types::META_END ) ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Time zone', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="arnsmesu_tk[timezone]">
						<option value=""><?php esc_html_e( 'The site\'s time zone', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( timezone_identifiers_list() as $name ) : ?>
							<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $name, $zone ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label class="arnsmesu-tk-check"><input type="checkbox" name="arnsmesu_tk[all_day]" value="1" <?php checked( '1', $meta( ARNSMESU_Events_Post_Types::META_ALL_DAY ) ); ?>> <span><?php esc_html_e( 'Whole day', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Where and who', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<label><span><?php esc_html_e( 'Attendance', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="arnsmesu_tk[mode]">
						<option value="offline" <?php selected( 'offline', '' === $mode ? 'offline' : $mode ); ?>><?php esc_html_e( 'At the venue', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="online" <?php selected( 'online', $mode ); ?>><?php esc_html_e( 'Online', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="mixed" <?php selected( 'mixed', $mode ); ?>><?php esc_html_e( 'At the venue and online', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select></label>
				<label><span><?php esc_html_e( 'Online link', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="url" class="regular-text" name="arnsmesu_tk[online_url]" value="<?php echo esc_attr( $meta( ARNSMESU_Events_Post_Types::META_ONLINE_URL ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Organizer', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" class="regular-text" name="arnsmesu_tk[organizer]" value="<?php echo esc_attr( $meta( ARNSMESU_Events_Post_Types::META_ORGANIZER ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Performers or speakers (one per line)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<textarea name="arnsmesu_tk[performers]" rows="3" class="large-text"><?php echo esc_textarea( $meta( ARNSMESU_Events_Post_Types::META_PERFORMERS ) ); ?></textarea></label>
				<p class="description"><?php esc_html_e( 'Choose or add the venue in the Venues box.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Tickets', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<label class="arnsmesu-tk-check"><input type="checkbox" name="arnsmesu_tk[tickets]" value="1" <?php checked( '1', $meta( ARNSMESU_Events_Post_Types::META_TICKETS ) ); ?>> <span><?php esc_html_e( 'Take tickets or registrations for this event', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
				<label><span><?php esc_html_e( 'Places in total (empty: no limit)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="number" min="0" name="arnsmesu_tk[capacity]" value="<?php echo esc_attr( $meta( ARNSMESU_Events_Post_Types::META_CAPACITY ) ); ?>"></label>
				<?php if ( ! class_exists( 'WooCommerce', false ) ) : ?>
					<p class="description"><?php esc_html_e( 'WooCommerce is not active: only free tickets can be taken. Ticket types with a price are shown but cannot be bought.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php endif; ?>
				<table class="widefat arnsmesu-tk-types">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Ticket type', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Description', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Price (0: free)', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Places', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Sale starts', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Sale ends', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Least', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Most', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$first = $types ? reset( $types ) : array(
							'key'        => '',
							'name'       => '',
							'desc'       => '',
							'price'      => '',
							'cap'        => null,
							'sale_start' => '',
							'sale_end'   => '',
							'min'        => 0,
							'max'        => 10,
						);
						self::type_row( 0, $first );
						?>
					</tbody>
				</table>
				<?php if ( count( $types ) > 1 ) : ?>
					<p class="description">
						<?php
						/* translators: %d: number of other ticket types. */
						echo esc_html( sprintf( _n( 'This event has %d more ticket type. It is kept with its tickets but not sold here.', 'This event has %d more ticket types. They are kept with their tickets but not sold here.', count( $types ) - 1, 'arn-smart-site-utilities-for-elementor' ), count( $types ) - 1 ) );
						?>
					</p>
				<?php endif; ?>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Saves the box (save_post of the type; nonce and edit_post checked).
	 *
	 * @param int     $post_id Event.
	 * @param WP_Post $post    Event.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$input = isset( $_POST['arnsmesu_tk'] ) && is_array( $_POST['arnsmesu_tk'] ) ? wp_unslash( $_POST['arnsmesu_tk'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by write().
		self::write( (int) $post_id, $input );
	}

	/**
	 * Writes the fields of an event and its date row (the box's save, the setup wizard's demo, tests).
	 *
	 * @param int   $post_id Event.
	 * @param array $input   Fields: start, end, timezone, all_day, mode, online_url, organizer,
	 *                       performers, tickets, capacity, types (rows).
	 * @return void
	 */
	public static function write( $post_id, array $input ) {
		$text = static function ( $key, $length = 190 ) use ( $input ) {
			return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? substr( sanitize_text_field( (string) $input[ $key ] ), 0, $length ) : '';
		};
		$original = ARNSMESU_Events_Post_Types::original_id( $post_id ) === $post_id;
		$values   = array(
			ARNSMESU_Events_Post_Types::META_ORGANIZER  => $text( 'organizer' ),
			ARNSMESU_Events_Post_Types::META_PERFORMERS => isset( $input['performers'] ) && is_scalar( $input['performers'] ) ? substr( sanitize_textarea_field( (string) $input['performers'] ), 0, 2000 ) : '',
		);
		if ( $original ) {
			$zone = $text( 'timezone', 64 );
			$mode = $text( 'mode', 10 );
			$cap  = isset( $input['capacity'] ) && is_scalar( $input['capacity'] ) && '' !== trim( (string) $input['capacity'] ) ? (string) max( 0, (int) $input['capacity'] ) : '';
			$values += array(
				ARNSMESU_Events_Post_Types::META_START      => ARNSMESU_Events_Post_Types::clean_local( isset( $input['start'] ) ? $input['start'] : '' ),
				ARNSMESU_Events_Post_Types::META_END        => ARNSMESU_Events_Post_Types::clean_local( isset( $input['end'] ) ? $input['end'] : '' ),
				ARNSMESU_Events_Post_Types::META_TIMEZONE   => in_array( $zone, timezone_identifiers_list(), true ) ? $zone : '',
				ARNSMESU_Events_Post_Types::META_ALL_DAY    => empty( $input['all_day'] ) ? '' : '1',
				ARNSMESU_Events_Post_Types::META_MODE       => in_array( $mode, ARNSMESU_Events_Post_Types::MODES, true ) ? $mode : 'offline',
				ARNSMESU_Events_Post_Types::META_ONLINE_URL => isset( $input['online_url'] ) && is_scalar( $input['online_url'] ) ? esc_url_raw( (string) $input['online_url'] ) : '',
				ARNSMESU_Events_Post_Types::META_TICKETS    => empty( $input['tickets'] ) ? '' : '1',
				ARNSMESU_Events_Post_Types::META_CAPACITY   => $cap,
			);
		}
		foreach ( $values as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
		$rows  = isset( $input['types'] ) && is_array( $input['types'] ) ? array_values( $input['types'] ) : array();
		$types = self::merge_types( $post_id, ARNSMESU_Events_Post_Types::clean_types( $rows ), $original );
		if ( $types ) {
			update_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_TYPES, array_values( $types ) );
		} else {
			delete_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_TYPES );
		}
		if ( $original ) {
			ARNSMESU_Events_Occurrences::sync( $post_id );
		}
	}

	/**
	 * The types to store: on the original the submitted type first, then the other stored
	 * types (made with ARN Smart Vendix; their tickets keep their type); on a translation the
	 * original's types (keys, prices, places, sale window) with the translation's names and
	 * descriptions.
	 *
	 * @param int     $post_id  Event.
	 * @param array[] $types    Cleaned submitted type (none or one).
	 * @param bool    $original Whether the post is the original.
	 * @return array[]
	 */
	private static function merge_types( $post_id, array $types, $original ) {
		if ( $original ) {
			$types  = array_slice( $types, 0, 1, true );
			$stored = ARNSMESU_Events_Post_Types::stored_types( $post_id );
			// The first stored type is the one the box showed; it is replaced (or removed when its name was emptied).
			array_shift( $stored );
			foreach ( $stored as $key => $type ) {
				if ( ! isset( $types[ $key ] ) ) {
					$types[ $key ] = $type;
				}
			}
			return $types;
		}
		$merged = array();
		foreach ( ARNSMESU_Events_Post_Types::stored_types( ARNSMESU_Events_Post_Types::original_id( $post_id ) ) as $key => $type ) {
			$merged[ $key ] = array_merge(
				$type,
				array(
					'name' => isset( $types[ $key ] ) ? $types[ $key ]['name'] : $type['name'],
					'desc' => isset( $types[ $key ] ) ? $types[ $key ]['desc'] : $type['desc'],
				)
			);
		}
		return $merged;
	}

	/**
	 * The row of the ticket type table.
	 *
	 * @param int   $index Row number.
	 * @param array $type  Ticket type.
	 * @return void
	 */
	private static function type_row( $index, array $type ) {
		$name = static function ( $field ) use ( $index ) {
			return 'arnsmesu_tk[types][' . $index . '][' . $field . ']';
		};
		?>
		<tr>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name( 'key' ) ); ?>" value="<?php echo esc_attr( (string) $type['key'] ); ?>">
				<input type="text" name="<?php echo esc_attr( $name( 'name' ) ); ?>" value="<?php echo esc_attr( (string) $type['name'] ); ?>" aria-label="<?php esc_attr_e( 'Ticket type', 'arn-smart-site-utilities-for-elementor' ); ?>">
			</td>
			<td><input type="text" name="<?php echo esc_attr( $name( 'desc' ) ); ?>" value="<?php echo esc_attr( (string) $type['desc'] ); ?>" aria-label="<?php esc_attr_e( 'Description', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="number" min="0" step="0.01" name="<?php echo esc_attr( $name( 'price' ) ); ?>" value="<?php echo esc_attr( '' === $type['price'] ? '' : (string) (float) $type['price'] ); ?>" aria-label="<?php esc_attr_e( 'Price', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="number" min="0" name="<?php echo esc_attr( $name( 'cap' ) ); ?>" value="<?php echo esc_attr( null === $type['cap'] ? '' : (string) (int) $type['cap'] ); ?>" aria-label="<?php esc_attr_e( 'Places', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="datetime-local" name="<?php echo esc_attr( $name( 'sale_start' ) ); ?>" value="<?php echo esc_attr( str_replace( ' ', 'T', (string) $type['sale_start'] ) ); ?>" aria-label="<?php esc_attr_e( 'Sale starts', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="datetime-local" name="<?php echo esc_attr( $name( 'sale_end' ) ); ?>" value="<?php echo esc_attr( str_replace( ' ', 'T', (string) $type['sale_end'] ) ); ?>" aria-label="<?php esc_attr_e( 'Sale ends', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="number" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Events_Post_Types::MAX_PER_ORDER ); ?>" name="<?php echo esc_attr( $name( 'min' ) ); ?>" value="<?php echo esc_attr( (string) (int) $type['min'] ); ?>" aria-label="<?php esc_attr_e( 'Least per order', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="number" min="1" max="<?php echo esc_attr( (string) ARNSMESU_Events_Post_Types::MAX_PER_ORDER ); ?>" name="<?php echo esc_attr( $name( 'max' ) ); ?>" value="<?php echo esc_attr( (string) (int) $type['max'] ); ?>" aria-label="<?php esc_attr_e( 'Most per order', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
		</tr>
		<?php
	}
}
