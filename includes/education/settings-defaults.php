<?php
/**
 * Education: defaults of arnsmesu_settings[education] (read by ARNSMESU_Education::settings()
 * and by the settings schema through ARNSMESU_Education::default_settings()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// The module is off until the site switches it on (an update changes nothing).
	'enabled'          => false,
	// Days after an enrolment ended before the student's name and e-mail are erased; 0 keeps them.
	'retention_days'   => 0,
	// The page that holds the course application form (an ARN Form); 0: courses show no "Apply" link.
	'application_form' => 0,
);
