<?php
/**
 * Site type extension of the setup wizard: Fitness & Beauty, memberships (VDX-F-072 e, wave e6;
 * ARNSMESU_Setup_Wizard_Types merges it into fitness-beauty.php, whose keys are described in that
 * class).
 *
 * A studio, gym or salon sells a membership: the feature "memberships" switches the memberships
 * module on (member sign-up with WordPress accounts, one plan paid once for a set time, pages only
 * members read). The Simple level lists it as a switch, off. The type itself comes from another
 * stage (4.0.0-c); while it is not in this copy, this file adds nothing.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends' => 'fitness-beauty',
	'catalog' => array(
		'memberships' => array(
			'group'   => 'site',
			'label'   => __( 'Memberships', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Member sign-up with one plan, paid once for a set time or free, and pages only members read. Paid plans need WooCommerce.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'memberships' => array(
						'enabled' => true,
					),
				),
			),
		),
	),
	'levels'  => array(
		'simple' => array(
			'offer' => array( 'memberships' ),
		),
	),
);
