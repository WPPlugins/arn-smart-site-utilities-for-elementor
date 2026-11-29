<?php
/**
 * Bookings: the tables of the booking engine.
 *
 * One set of {prefix}arnvx_bk_* tables, the same as ARN Smart Vendix's, so a site
 * keeps its bookings when it moves from this plugin to Vendix and back:
 * - bookings are time slots (sessions); the people in them are attendees;
 * - occupancy rows (booking_resources) are what the conflict check reads;
 * - times are stored in UTC and as local wall-clock time with the time zone;
 * - statuses are columns of these tables, never post statuses;
 * - rows that came from an import or the setup wizard carry import_source,
 *   import_id, import_run and import_hash, unique per source;
 * - the weekly program of group classes (programs) opens its sessions ahead;
 * - the columns of ARN Smart Vendix's waiting list, requests and no-show rule
 *   (services.waitlist, services.request_first, bookings.request,
 *   clients.no_show_reset_gmt, version 3) exist here with their defaults; this
 *   plugin offers none of them for appointments (a stay request, below, marks
 *   bookings.request);
 * - stays and rentals (version 6, konaklama-d/PLAN.md sections 3 and 8): the
 *   price rules (rates), the guests, stored price breakdown and unit label of
 *   a place (attendees), the sales channel of a booking (bookings.channel,
 *   external_ref) and exception kinds wide enough for no_checkin and
 *   no_checkout. This plugin writes only base and weekend rates; the rest of
 *   the version (extras, attendee_extras, fees, ical_feeds, routes, the stay
 *   columns of transfers and groups, services.settings) is ARN Smart Vendix's
 *   and stays empty here;
 * - how long a seat waiting for its payment is held once its order was placed
 *   (attendees.seat_hold_utc, version 8; ARNSMESU_Bookings_Engine::extend_seat_hold()).
 *
 * The schema version option is shared, and ARN Smart Vendix takes a version as
 * its own when the number matches. So every version this plugin writes makes
 * all of Vendix's tables and columns of that version, also those only Vendix
 * fills (its packages and credits, packs and credits, and the tip of a place,
 * attendees.tip, tip_state, tip_item_id, versions 4 and 5; the post a place is
 * about, attendees.subject_id, version 7): a site that moves to Vendix finds
 * every table of the version it reads.
 *
 * The schema is created and upgraded only on the admin path under a lock; a
 * visitor, AJAX or REST request never runs dbDelta, and until the tables of this
 * version (or of a later Vendix version, which only adds to them) exist, ready()
 * is false.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Schema {

	/** Schema version option and lock, shared with ARN Smart Vendix (same tables). */
	const DB_OPTION    = 'arnvx_bk_schema';
	const DB_VERSION   = '8';
	const LOCK         = 'arnvx_bk_schema_lock';
	const LOCK_SECONDS = 300;

	/** Table names without the site prefix, by short name. */
	const TABLES = array(
		'locations'         => 'arnvx_bk_locations',
		'resources'         => 'arnvx_bk_resources',
		'services'          => 'arnvx_bk_services',
		'resource_services' => 'arnvx_bk_resource_services',
		'schedules'         => 'arnvx_bk_schedules',
		'exceptions'        => 'arnvx_bk_exceptions',
		'programs'          => 'arnvx_bk_programs',
		'bookings'          => 'arnvx_bk_bookings',
		'booking_resources' => 'arnvx_bk_booking_resources',
		'attendees'         => 'arnvx_bk_attendees',
		'clients'           => 'arnvx_bk_clients',
		'messages'          => 'arnvx_bk_messages',
		'import_runs'       => 'arnvx_bk_import_runs',
		'locks'             => 'arnvx_bk_locks',
		'packs'             => 'arnvx_bk_packs',
		'credits'           => 'arnvx_bk_credits',
		'rates'             => 'arnvx_bk_rates',
		'extras'            => 'arnvx_bk_extras',
		'attendee_extras'   => 'arnvx_bk_attendee_extras',
		'fees'              => 'arnvx_bk_fees',
		'ical_feeds'        => 'arnvx_bk_ical_feeds',
		'routes'            => 'arnvx_bk_routes',
	);

	/**
	 * Full name of one table.
	 *
	 * @param string $name Short name (a key of TABLES).
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . self::TABLES[ $name ];
	}

	/** Whether the tables of this version exist (an autoloaded option, no query); a later Vendix schema counts. */
	public static function ready() {
		$installed = (string) get_option( self::DB_OPTION, '' );
		return '' !== $installed && version_compare( $installed, self::DB_VERSION, '>=' );
	}

	/** Creates or upgrades the tables once for a manager on the admin path, while no other request does the same. */
	public static function admin_upgrade() {
		if ( self::ready() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( (int) get_option( self::LOCK ) > time() - self::LOCK_SECONDS ) {
				return;
			}
			update_option( self::LOCK, time(), false );
		}
		self::install();
		delete_option( self::LOCK );
	}

	/**
	 * Creates or upgrades the tables (admin path only, see admin_upgrade()).
	 *
	 * @return bool Whether every table exists afterwards.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		foreach ( self::definitions() as $name => $columns ) {
			$table = self::table( $name );
			dbDelta( "CREATE TABLE {$table} (\n{$columns}\n) {$collate};" );
		}

		foreach ( array_keys( self::TABLES ) as $name ) {
			$table = self::table( $name );
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check on the admin path.
				return false;
			}
		}
		update_option( self::DB_OPTION, self::DB_VERSION, true );
		return true;
	}

	/**
	 * Column lists for dbDelta (one column per line, two spaces after PRIMARY KEY).
	 *
	 * @return string[] Short table name => column and key lines.
	 */
	private static function definitions() {
		$import  = "import_source varchar(20) DEFAULT NULL,\nimport_id varchar(64) DEFAULT NULL,\nimport_run bigint(20) unsigned DEFAULT NULL,\nimport_hash char(40) DEFAULT NULL,";
		$stamps  = "created_gmt datetime NOT NULL,\nupdated_gmt datetime NOT NULL,";
		$imports = "UNIQUE KEY import_ref (import_source,import_id),\nKEY import_run (import_run)";

		return array(
			'locations'         => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL DEFAULT '',
address text NULL,
timezone varchar(64) NOT NULL DEFAULT '',
post_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
sort int(11) NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY post_id (post_id),
{$imports}",
			'resources'         => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
kind varchar(20) NOT NULL DEFAULT 'staff',
name varchar(190) NOT NULL DEFAULT '',
user_id bigint(20) unsigned DEFAULT NULL,
post_id bigint(20) unsigned NOT NULL DEFAULT 0,
location_id bigint(20) unsigned NOT NULL DEFAULT 0,
timezone varchar(64) NOT NULL DEFAULT '',
capacity int(10) unsigned NOT NULL DEFAULT 1,
quantity int(10) unsigned NOT NULL DEFAULT 1,
status varchar(20) NOT NULL DEFAULT 'active',
sort int(11) NOT NULL DEFAULT 0,
settings longtext NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY user_id (user_id),
KEY kind_status (kind,status),
KEY post_id (post_id),
{$imports}",
			'services'          => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL DEFAULT '',
category varchar(190) NOT NULL DEFAULT '',
post_id bigint(20) unsigned NOT NULL DEFAULT 0,
unit varchar(10) NOT NULL DEFAULT 'slot',
duration int(10) unsigned NOT NULL DEFAULT 60,
buffer_before int(10) unsigned NOT NULL DEFAULT 0,
buffer_after int(10) unsigned NOT NULL DEFAULT 0,
capacity int(10) unsigned NOT NULL DEFAULT 1,
price decimal(19,4) NOT NULL DEFAULT 0,
min_notice int(10) unsigned NOT NULL DEFAULT 0,
max_ahead_days int(10) unsigned NOT NULL DEFAULT 0,
cancel_until int(10) unsigned NOT NULL DEFAULT 0,
waitlist tinyint(1) unsigned NOT NULL DEFAULT 0,
request_first tinyint(1) unsigned NOT NULL DEFAULT 0,
visibility varchar(20) NOT NULL DEFAULT 'public',
status varchar(20) NOT NULL DEFAULT 'active',
sort int(11) NOT NULL DEFAULT 0,
settings longtext NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY status (status),
KEY post_id (post_id),
{$imports}",
			'resource_services' => "resource_id bigint(20) unsigned NOT NULL,
service_id bigint(20) unsigned NOT NULL,
price decimal(19,4) DEFAULT NULL,
duration int(10) unsigned DEFAULT NULL,
capacity int(10) unsigned DEFAULT NULL,
PRIMARY KEY  (resource_id,service_id),
KEY service_id (service_id)",
			'schedules'         => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
owner_type varchar(20) NOT NULL DEFAULT 'resource',
owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
weekday tinyint(3) unsigned NOT NULL,
start_local time NOT NULL,
end_local time NOT NULL,
kind varchar(10) NOT NULL DEFAULT 'work',
valid_from date DEFAULT NULL,
valid_to date DEFAULT NULL,
PRIMARY KEY  (id),
KEY owner (owner_type,owner_id)",
			'exceptions'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
owner_type varchar(20) NOT NULL DEFAULT 'resource',
owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
date_from date NOT NULL,
date_to date NOT NULL,
start_local time DEFAULT NULL,
end_local time DEFAULT NULL,
kind varchar(20) NOT NULL DEFAULT 'off',
label varchar(190) NOT NULL DEFAULT '',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY owner_dates (owner_type,owner_id,date_from,date_to),
{$imports}",
			'programs'          => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
service_id bigint(20) unsigned NOT NULL DEFAULT 0,
resource_ids varchar(190) NOT NULL DEFAULT '',
location_id bigint(20) unsigned NOT NULL DEFAULT 0,
weekday tinyint(3) unsigned NOT NULL,
start_local time NOT NULL,
valid_from date DEFAULT NULL,
valid_to date DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'active',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY service_id (service_id),
{$imports}",
			'bookings'          => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
service_id bigint(20) unsigned NOT NULL DEFAULT 0,
location_id bigint(20) unsigned NOT NULL DEFAULT 0,
start_utc datetime NOT NULL,
end_utc datetime NOT NULL,
start_local datetime NOT NULL,
end_local datetime NOT NULL,
timezone varchar(64) NOT NULL DEFAULT '',
seats_capacity int(10) unsigned NOT NULL DEFAULT 1,
seats_taken int(10) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'pending',
hold_until_utc datetime DEFAULT NULL,
request tinyint(1) unsigned NOT NULL DEFAULT 0,
source varchar(10) NOT NULL DEFAULT 'front',
channel varchar(20) NOT NULL DEFAULT 'direct',
external_ref varchar(64) NOT NULL DEFAULT '',
conflict tinyint(1) unsigned NOT NULL DEFAULT 0,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
note_internal longtext NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY start_utc (start_utc),
KEY status_start (status,start_utc),
KEY service_start (service_id,start_utc),
KEY channel_ref (channel,external_ref),
{$imports}",
			'booking_resources' => "booking_id bigint(20) unsigned NOT NULL,
resource_id bigint(20) unsigned NOT NULL,
block_start_utc datetime NOT NULL,
block_end_utc datetime NOT NULL,
PRIMARY KEY  (booking_id,resource_id),
KEY resource_block (resource_id,block_start_utc,block_end_utc)",
			'attendees'         => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
booking_id bigint(20) unsigned NOT NULL,
client_id bigint(20) unsigned NOT NULL DEFAULT 0,
seats int(10) unsigned NOT NULL DEFAULT 1,
status varchar(20) NOT NULL DEFAULT 'booked',
price decimal(19,4) NOT NULL DEFAULT 0,
pay_state varchar(20) NOT NULL DEFAULT 'none',
seat_hold_utc datetime DEFAULT NULL,
balance decimal(19,4) NOT NULL DEFAULT 0,
pay_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
tip decimal(19,4) NOT NULL DEFAULT 0,
tip_state varchar(20) NOT NULL DEFAULT 'none',
tip_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
adults int(10) unsigned NOT NULL DEFAULT 0,
children int(10) unsigned NOT NULL DEFAULT 0,
bags int(10) unsigned NOT NULL DEFAULT 0,
price_lines longtext NULL,
extras_total decimal(19,4) NOT NULL DEFAULT 0,
fees_total decimal(19,4) NOT NULL DEFAULT 0,
pickup_location_id bigint(20) unsigned NOT NULL DEFAULT 0,
return_location_id bigint(20) unsigned NOT NULL DEFAULT 0,
route_id bigint(20) unsigned NOT NULL DEFAULT 0,
unit_label varchar(64) NOT NULL DEFAULT '',
group_id bigint(20) unsigned NOT NULL DEFAULT 0,
subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
token_hash char(64) NOT NULL DEFAULT '',
remind_at_utc datetime DEFAULT NULL,
reminded_gmt datetime DEFAULT NULL,
note longtext NULL,
fields longtext NULL,
consent_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY booking_id (booking_id),
KEY client_id (client_id),
KEY remind_at_utc (remind_at_utc),
KEY token_hash (token_hash),
KEY group_id (group_id),
KEY subject_id (subject_id),
{$imports}",
			'clients'           => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned DEFAULT NULL,
first_name varchar(190) NOT NULL DEFAULT '',
last_name varchar(190) NOT NULL DEFAULT '',
email varchar(190) NOT NULL DEFAULT '',
phone varchar(40) NOT NULL DEFAULT '',
phone_e164 varchar(20) NOT NULL DEFAULT '',
locale varchar(20) NOT NULL DEFAULT '',
sms_consent varchar(10) NOT NULL DEFAULT 'none',
sms_consent_gmt datetime DEFAULT NULL,
sms_consent_source varchar(40) NOT NULL DEFAULT '',
consent_info text NULL,
note longtext NULL,
no_show_reset_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY email (email),
KEY user_id (user_id),
{$imports}",
			'messages'          => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
attendee_id bigint(20) unsigned NOT NULL DEFAULT 0,
channel varchar(10) NOT NULL DEFAULT 'email',
template varchar(40) NOT NULL DEFAULT '',
provider varchar(40) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT '',
error_code varchar(60) NOT NULL DEFAULT '',
sent_gmt datetime NOT NULL,
expires_gmt datetime DEFAULT NULL,
PRIMARY KEY  (id),
KEY attendee_id (attendee_id),
KEY expires_gmt (expires_gmt)",
			'import_runs'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
source varchar(20) NOT NULL DEFAULT '',
state varchar(20) NOT NULL DEFAULT 'dry_run',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
started_gmt datetime NOT NULL,
finished_gmt datetime DEFAULT NULL,
cutoff_gmt datetime DEFAULT NULL,
counts longtext NULL,
options longtext NULL,
PRIMARY KEY  (id),
KEY source_state (source,state)",
			'locks'             => "name varchar(64) NOT NULL,
expires_gmt datetime NOT NULL,
PRIMARY KEY  (name)",
			'packs'             => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL DEFAULT '',
credits int(10) unsigned NOT NULL DEFAULT 1,
services text NULL,
price decimal(19,4) NOT NULL DEFAULT 0,
valid_days int(10) unsigned NOT NULL DEFAULT 90,
status varchar(20) NOT NULL DEFAULT 'active',
sort int(11) NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY status (status),
{$imports}",
			'credits'           => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
client_id bigint(20) unsigned NOT NULL DEFAULT 0,
pack_id bigint(20) unsigned NOT NULL DEFAULT 0,
lot_id bigint(20) unsigned NOT NULL DEFAULT 0,
credits_in int(10) unsigned NOT NULL DEFAULT 0,
credits_out int(10) unsigned NOT NULL DEFAULT 0,
used int(10) unsigned NOT NULL DEFAULT 0,
booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
attendee_id bigint(20) unsigned NOT NULL DEFAULT 0,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
order_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
label varchar(190) NOT NULL DEFAULT '',
services text NULL,
expires_gmt datetime DEFAULT NULL,
reason varchar(20) NOT NULL DEFAULT '',
state varchar(20) NOT NULL DEFAULT '',
{$stamps}
PRIMARY KEY  (id),
KEY client_lot (client_id,lot_id),
KEY lot_id (lot_id),
KEY attendee_id (attendee_id),
KEY order_item_id (order_item_id)",
			'rates'             => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
service_id bigint(20) unsigned NOT NULL DEFAULT 0,
name varchar(190) NOT NULL DEFAULT '',
date_from date DEFAULT NULL,
date_to date DEFAULT NULL,
repeat_yearly tinyint(1) unsigned NOT NULL DEFAULT 0,
weekdays varchar(20) NOT NULL DEFAULT '',
price decimal(19,4) NOT NULL DEFAULT 0,
base_guests int(10) unsigned NOT NULL DEFAULT 0,
adult_price decimal(19,4) NOT NULL DEFAULT 0,
child_price decimal(19,4) NOT NULL DEFAULT 0,
min_nights int(10) unsigned NOT NULL DEFAULT 0,
max_nights int(10) unsigned NOT NULL DEFAULT 0,
changeover_days varchar(20) NOT NULL DEFAULT '',
priority int(11) NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY owner_status (resource_id,service_id,status),
{$imports}",
			'extras'            => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL DEFAULT '',
price decimal(19,4) NOT NULL DEFAULT 0,
calc varchar(20) NOT NULL DEFAULT 'per_stay',
max_qty int(10) unsigned NOT NULL DEFAULT 1,
required tinyint(1) unsigned NOT NULL DEFAULT 0,
scope_resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
scope_service_id bigint(20) unsigned NOT NULL DEFAULT 0,
stock int(10) unsigned NOT NULL DEFAULT 0,
resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
settings longtext NULL,
sort int(11) NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY scope_status (scope_resource_id,scope_service_id,status),
KEY resource_id (resource_id),
{$imports}",
			'attendee_extras'   => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
attendee_id bigint(20) unsigned NOT NULL DEFAULT 0,
extra_id bigint(20) unsigned NOT NULL DEFAULT 0,
name varchar(190) NOT NULL DEFAULT '',
quantity int(10) unsigned NOT NULL DEFAULT 1,
unit_price decimal(19,4) NOT NULL DEFAULT 0,
amount decimal(19,4) NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY attendee_id (attendee_id),
KEY extra_id (extra_id),
{$imports}",
			'fees'              => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
kind varchar(10) NOT NULL DEFAULT 'fee',
name varchar(190) NOT NULL DEFAULT '',
calc varchar(20) NOT NULL DEFAULT 'per_stay',
amount decimal(19,4) NOT NULL DEFAULT 0,
applies varchar(20) NOT NULL DEFAULT 'always',
scope_resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
scope_service_id bigint(20) unsigned NOT NULL DEFAULT 0,
settings longtext NULL,
sort int(11) NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY scope_status (scope_resource_id,scope_service_id,status),
{$imports}",
			'ical_feeds'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
direction varchar(10) NOT NULL DEFAULT 'import',
name varchar(190) NOT NULL DEFAULT '',
url text NULL,
token_hash char(64) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'ok',
last_success_gmt datetime DEFAULT NULL,
last_attempt_gmt datetime DEFAULT NULL,
last_error varchar(190) NOT NULL DEFAULT '',
failures int(10) unsigned NOT NULL DEFAULT 0,
etag varchar(190) NOT NULL DEFAULT '',
last_modified varchar(64) NOT NULL DEFAULT '',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY resource_direction (resource_id,direction),
KEY status (status),
KEY token_hash (token_hash),
{$imports}",
			'routes'            => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL DEFAULT '',
origin varchar(190) NOT NULL DEFAULT '',
destination varchar(190) NOT NULL DEFAULT '',
origin_location_id bigint(20) unsigned NOT NULL DEFAULT 0,
destination_location_id bigint(20) unsigned NOT NULL DEFAULT 0,
resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
price decimal(19,4) NOT NULL DEFAULT 0,
person_price decimal(19,4) NOT NULL DEFAULT 0,
max_people int(10) unsigned NOT NULL DEFAULT 0,
max_bags int(10) unsigned NOT NULL DEFAULT 0,
duration int(10) unsigned NOT NULL DEFAULT 60,
return_discount decimal(7,4) NOT NULL DEFAULT 0,
settings longtext NULL,
sort int(11) NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY resource_id (resource_id),
KEY status (status),
{$imports}",
		);
	}
}
