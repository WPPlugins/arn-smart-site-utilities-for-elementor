<?php
/**
 * Listings (VDX-F-072 b): what uninstall.php removes for the module (arnsmesu_uninstall_site_module(),
 * the list format of the site-type modules). On every uninstall:
 *   cron          cron hooks (also stopped when the plugin is deactivated);
 *   temp_options  locks and short-lived state.
 * Only with the full cleanup (ARN Utilities → Settings):
 *   options       option names;
 *   tables        table names without the site's prefix;
 *   user_options  user options (update_user_option(): stored under the site's prefix);
 *   user_meta     user meta shared by the sites of a network (none);
 *   post_meta     meta keys of the module. The listings and the values of their fields stay:
 *                 they are the site's content;
 *   folders       folders directly under the uploads folder, with everything in them: the
 *                 résumés of job applications (arnsmesu-private/applications/, LF4), the
 *                 CSV files that wait for their import (arnsmesu-private/imports/, LF5) and
 *                 the demo image pack of the setup wizard (arnsmesu-private/demo-media/);
 *   shared        data kept under the same names by another plugin (none).
 * A package adds its own names in its own block.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'         => array(
		// L1 core.
		'arnsmesu_listings_expiry',
		// LF5 CSV import.
		'arnsmesu_listings_import',
	),
	'temp_options' => array(
		// LF5 CSV import (the lock of an import step).
		'arnsmesu_listings_import_lock',
		// Report and takedown (the lock of the strike list of visitors' e-mail addresses).
		'arnsmesu_lst_lock_guest_strikes',
		// L1 core (the last run of the daily event; the panel warns when WP-Cron stopped running it).
		'arnsmesu_listings_cron_last',
	),
	'options'      => array(
		// L1 core.
		'arnsmesu_listings_rewrite',
		// LF4 report and takedown, careers mode (versions of their tables).
		'arnsmesu_listing_reports_db',
		'arnsmesu_job_applications_db',
		// Report and takedown (strikes of the e-mail addresses of listings sent without an account).
		'arnsmesu_listing_guest_strikes',
		// LF3 owner side (the pages found for the listings page, submission and saved listings).
		'arnsmesu_listings_pages',
		// LF5 CSV import (the import, the keys of a dry run).
		'arnsmesu_listings_import_run',
		'arnsmesu_listings_import_seen',
		// The setup wizard's demo installer (includes/setup-demo/: the journal of the last demo, the kept image pack).
		'arnsmesu_setup_demo',
		'arnsmesu_setup_demo_pack',
	),
	'tables'       => array(
		// LF4 report and takedown, careers mode.
		'arnsmesu_listing_reports',
		'arnsmesu_job_applications',
	),
	'user_options' => array(
		// LF2 front.
		'arnsmesu_listing_favorites',
		'arnsmesu_listing_compare',
		// LF4 report and takedown.
		'arnsmesu_listing_strikes',
		'arnsmesu_listing_suspended_until',
		// The setup wizard's demo installer (the listing types Undo setup kept on, for its notice).
		'arnsmesu_listing_demo_kept',
	),
	'user_meta'    => array(),
	'post_meta'    => array(
		// L1 core.
		'_arnsmesu_lst_state',
		'_arnsmesu_lst_state_at',
		'_arnsmesu_lst_expires',
		'_arnsmesu_lst_reminded',
		'_arnsmesu_lst_rank',
		'_arnsmesu_lst_sort',
		'_arnsmesu_lst_source',
		'_arnsmesu_lst_guest_email',
		'_arnsmesu_lst_guest_key',
		'_arnsmesu_lst_reject_reason',
		// LF5 CSV import (row key, waiting images, old address of the 301; the source address of an imported image).
		'_arnsmesu_lst_import_key',
		'_arnsmesu_lst_import_media',
		'_arnsmesu_lst_old_path',
		'_arnsmesu_lst_import_src',
		// Paid listing (the listing fee is paid).
		'_arnsmesu_lst_paid',
		// The setup wizard's demo installer (the demo key of a made post, its image slots, the demo image of an
		// imported attachment, the image placeholders of a demo page).
		'_arnsmesu_demo_key',
		'_arnsmesu_demo_media',
		'_arnsmesu_demo_image',
		'_arnsmesu_demo_images',
	),
	'folders'      => array(
		// LF4 résumés, LF5 import files, the demo image pack the setup wizard keeps (demo-media/).
		'arnsmesu-private',
	),
	'shared'       => array(),
);
