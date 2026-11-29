<?php
/**
 * Setup wizard: the Apply steps of the site type demos (VDX-F-072 b).
 *
 * The data files of the site types (includes/setup-types/*.php, with the steps of
 * includes/setup-demo/wizard-steps.php) name their step callbacks as "Class::method" strings
 * of the setup wizard; this class is that name: each step hands over to the demo installer
 * (ARNSMESU_Setup_Demo::step()), which runs only inside ARNSMESU_Setup_Wizard_Apply (an
 * administrator, ARN Smart Vendix not active).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Demo {

	/**
	 * Step "demo_setup": the writer's content types and settings.
	 *
	 * @param array $state Setup state.
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function setup( array $state ) {
		return ARNSMESU_Setup_Demo::step( 'setup', $state );
	}

	/**
	 * Step "demo_records": terms and sample records.
	 *
	 * @param array $state Setup state.
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function records( array $state ) {
		return ARNSMESU_Setup_Demo::step( 'records', $state );
	}

	/**
	 * Step "demo_media": demo images from a kept pack, or placeholders.
	 *
	 * @param array $state Setup state.
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function media( array $state ) {
		return ARNSMESU_Setup_Demo::step( 'media', $state );
	}

	/**
	 * Step "demo_pages": pages, forms and menus.
	 *
	 * @param array $state Setup state.
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function pages( array $state ) {
		return ARNSMESU_Setup_Demo::step( 'pages', $state );
	}
}
