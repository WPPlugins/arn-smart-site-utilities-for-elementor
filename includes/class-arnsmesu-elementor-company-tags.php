<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

abstract class ARNSMESU_Elementor_Company_Tag_Base extends \Elementor\Core\DynamicTags\Tag {
	public function get_group() { return 'arn-smart-site-utilities-for-elementor-company'; }
	protected function fields() { return ARNSMESU_Global_Company_Information::field_labels(); }
	protected function register_controls() {
		$this->add_control( 'field', array( 'label' => __( 'Company field', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $this->fields(), 'default' => 'company_name' ) );
		$this->add_control( 'company_fallback', array( 'label' => __( 'Fallback', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT ) );
	}
}

final class ARNSMESU_Elementor_Company_Text_Tag extends ARNSMESU_Elementor_Company_Tag_Base {
	public function get_name() { return 'arn-smart-site-utilities-for-elementor-company-text'; }
	public function get_title() { return __( 'Company Value', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_categories() { return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY ); }
	public function render() {
		$settings = $this->get_settings();
		$fallback = ! empty( $settings['company_fallback'] ) ? $settings['company_fallback'] : ( $settings['fallback'] ?? '' );
		echo esc_html( ARNSMESU_Global_Company_Information::value( $settings['field'], $fallback ) );
	}
}

final class ARNSMESU_Elementor_Company_URL_Tag extends ARNSMESU_Elementor_Company_Tag_Base {
	public function get_name() { return 'arn-smart-site-utilities-for-elementor-company-url'; }
	public function get_title() { return __( 'Company Dynamic Link', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_categories() { return array( \Elementor\Modules\DynamicTags\Module::URL_CATEGORY ); }
	protected function register_controls() {
		$this->add_control( 'field', array( 'label' => __( 'Link type', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( 'phone' => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ), 'whatsapp' => __( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' ), 'email' => __( 'Email', 'arn-smart-site-utilities-for-elementor' ), 'map' => __( 'Map', 'arn-smart-site-utilities-for-elementor' ), 'website' => __( 'Website', 'arn-smart-site-utilities-for-elementor' ), 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'x' => 'X', 'youtube' => 'YouTube', 'tiktok' => 'TikTok' ), 'default' => 'whatsapp' ) );
		$this->add_control( 'company_fallback_url', array( 'label' => __( 'Fallback URL', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL ) );
	}
	public function render() {
		$settings = $this->get_settings();
		$fallback = ! empty( $settings['company_fallback_url'] ) ? $settings['company_fallback_url'] : ( $settings['fallback'] ?? array() );
		echo esc_url( ARNSMESU_Global_Company_Information::link( $settings['field'], is_array( $fallback ) ? ( $fallback['url'] ?? '' ) : '' ) );
	}
}

final class ARNSMESU_Elementor_Company_Logo_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
	public function get_name() { return 'arn-smart-site-utilities-for-elementor-company-logo'; }
	public function get_title() { return __( 'Company Logo', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_group() { return 'arn-smart-site-utilities-for-elementor-company'; }
	public function get_categories() { return array( \Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY, \Elementor\Modules\DynamicTags\Module::MEDIA_CATEGORY ); }
	public function get_value( array $options = array() ) { return array( 'id' => 0, 'url' => ARNSMESU_Global_Company_Information::value( 'company_logo' ) ); }
}
