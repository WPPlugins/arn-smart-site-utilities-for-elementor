<?php
/**
 * Header & Footer Builder: the layout model.
 *
 * A layout is rows → columns → elements. Every element type, row, column and
 * layout setting is described by a field schema here; the builder screen draws
 * its forms from these schemas and sanitize() checks a submitted model against
 * them, so nothing reaches the database or the page that the schema does not
 * allow.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF_Model {

	const VERSION      = 1;
	const MAX_ROWS     = 6;
	const MAX_COLUMNS  = 6;
	const MAX_ELEMENTS = 24;
	const DEVICES      = array( 'desktop', 'tablet', 'mobile' );

	/**
	 * Header elements that start hidden on phones (automatic mobile version):
	 * a phone header keeps the logo, the menu button and the icons. The user can
	 * show any of them again with "Hide on".
	 */
	const MOBILE_HIDDEN = array( 'button', 'contact', 'text', 'social', 'language', 'location', 'links', 'html', 'divider', 'wishlist' );

	/* Schemas ------------------------------------------------------------ */

	/** Weight choices shared by text-like elements. */
	private static function weights() {
		return array(
			'400' => __( 'Regular', 'arn-smart-site-utilities-for-elementor' ),
			'500' => __( 'Medium', 'arn-smart-site-utilities-for-elementor' ),
			'600' => __( 'Semi-bold', 'arn-smart-site-utilities-for-elementor' ),
			'700' => __( 'Bold', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The menu fields of an element that prints a WordPress menu (VDX-D-03): where the menu
	 * comes from, the chosen menu and the theme menu location. With a location WPML and
	 * Polylang give the menu of the visitor's language (Polylang does not translate menus, it
	 * gives each location a menu per language). Layouts saved before keep "A menu".
	 *
	 * @param string $label    Label of the menu choice.
	 * @param string $location The location chosen first (ARNSMESU_HF::LOCATION_*).
	 * @return array Fields menu_source, menu and menu_location.
	 */
	private static function menu_fields( $label, $location ) {
		return array(
			'menu_source'   => array( 'select', __( 'Menu source', 'arn-smart-site-utilities-for-elementor' ), 'menu', array( 'menu' => __( 'A menu', 'arn-smart-site-utilities-for-elementor' ), 'location' => __( 'Theme menu location', 'arn-smart-site-utilities-for-elementor' ) ) ),
			'menu'          => array( 'menu', $label, 0, array(), array( 'menu_source' => 'menu' ) ),
			'menu_location' => array( 'location', __( 'Location', 'arn-smart-site-utilities-for-elementor' ), $location, array(), array( 'menu_source' => 'location' ) ),
		);
	}

	/**
	 * Element types: label, where they can be used and their fields.
	 * Field: array( type, label, default, extra, shown with ) — extra holds min/max or
	 * options; shown with (optional) the values other fields need for it to show.
	 */
	public static function element_types() {
		$company_fields = array(
			'phone'    => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
			'phone2'   => __( 'Phone 2', 'arn-smart-site-utilities-for-elementor' ),
			'email'    => __( 'Email', 'arn-smart-site-utilities-for-elementor' ),
			'address'  => __( 'Address', 'arn-smart-site-utilities-for-elementor' ),
			'whatsapp' => __( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' ),
			'hours'    => __( 'Working hours', 'arn-smart-site-utilities-for-elementor' ),
		);
		return array(
			'logo'      => array(
				'label'  => __( 'Logo', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'source' => array( 'select', __( 'Logo source', 'arn-smart-site-utilities-for-elementor' ), 'site', array( 'site' => __( 'Site logo', 'arn-smart-site-utilities-for-elementor' ), 'company' => __( 'Company logo', 'arn-smart-site-utilities-for-elementor' ), 'custom' => __( 'Custom image', 'arn-smart-site-utilities-for-elementor' ), 'text' => __( 'Site name as text', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'image'  => array( 'media', __( 'Custom image', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'height' => array( 'number', __( 'Height (px)', 'arn-smart-site-utilities-for-elementor' ), 48, array( 16, 240 ) ),
					'color'  => array( 'color', __( 'Text color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'menu'      => array(
				'label'  => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => self::menu_fields( __( 'Menu', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_HF::LOCATION_HEADER ) + array(
					'size'         => array( 'number', __( 'Font size (px)', 'arn-smart-site-utilities-for-elementor' ), 15, array( 10, 32 ) ),
					'weight'       => array( 'select', __( 'Weight', 'arn-smart-site-utilities-for-elementor' ), '500', self::weights() ),
					'uppercase'    => array( 'toggle', __( 'Uppercase', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'gap'          => array( 'number', __( 'Space between items (px)', 'arn-smart-site-utilities-for-elementor' ), 28, array( 0, 96 ) ),
					'color'        => array( 'color', __( 'Text color', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'active_color' => array( 'color', __( 'Current page color', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'dropdown_bg'  => array( 'color', __( 'Dropdown background', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'collapse'     => array( 'toggle', __( 'Turn into a menu button on small screens', 'arn-smart-site-utilities-for-elementor' ), 1 ),
				),
			),
			'search'    => array(
				'label'  => __( 'Search', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'style'       => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'icon', array( 'icon' => __( 'Icon (opens a search layer)', 'arn-smart-site-utilities-for-elementor' ), 'field' => __( 'Search field', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'placeholder' => array( 'text', __( 'Placeholder', 'arn-smart-site-utilities-for-elementor' ), __( 'Search…', 'arn-smart-site-utilities-for-elementor' ) ),
					'width'       => array( 'number', __( 'Field width (px)', 'arn-smart-site-utilities-for-elementor' ), 280, array( 120, 900 ) ),
					'radius'      => array( 'number', __( 'Corner radius (px)', 'arn-smart-site-utilities-for-elementor' ), 6, array( 0, 40 ) ),
					'products'    => array( 'toggle', __( 'Search products only (WooCommerce)', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'color'       => array( 'color', __( 'Icon color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'button'    => array(
				'label'  => __( 'Button', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'text'       => array( 'text', __( 'Text', 'arn-smart-site-utilities-for-elementor' ), __( 'Get started', 'arn-smart-site-utilities-for-elementor' ) ),
					'url'        => array( 'url', __( 'Link', 'arn-smart-site-utilities-for-elementor' ), '#' ),
					'style'      => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'filled', array( 'filled' => __( 'Filled', 'arn-smart-site-utilities-for-elementor' ), 'outline' => __( 'Outline', 'arn-smart-site-utilities-for-elementor' ), 'gradient' => __( 'Gradient', 'arn-smart-site-utilities-for-elementor' ), 'link' => __( 'Text link', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'color'      => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-primary)' ),
					'color2'     => array( 'color', __( 'Second gradient color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-accent)' ),
					'text_color' => array( 'color', __( 'Text color', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'radius'     => array( 'number', __( 'Corner radius (px)', 'arn-smart-site-utilities-for-elementor' ), 6, array( 0, 60 ) ),
					'new_tab'    => array( 'toggle', __( 'Open in a new tab', 'arn-smart-site-utilities-for-elementor' ), 0 ),
				),
			),
			'text'      => array(
				'label'  => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'content'   => array( 'textarea', __( 'Text ({phone}, {email}, {address}, {company}, {year})', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'size'      => array( 'number', __( 'Font size (px)', 'arn-smart-site-utilities-for-elementor' ), 14, array( 10, 160 ) ),
					'weight'    => array( 'select', __( 'Weight', 'arn-smart-site-utilities-for-elementor' ), '400', self::weights() ),
					'uppercase' => array( 'toggle', __( 'Uppercase', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'color'     => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'contact'   => array(
				'label'  => __( 'Contact item', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'field'      => array( 'select', __( 'Company field', 'arn-smart-site-utilities-for-elementor' ), 'phone', $company_fields ),
					'title'      => array( 'text', __( 'Title above the value', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'icon_style' => array( 'select', __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'plain', array( 'none' => __( 'No icon', 'arn-smart-site-utilities-for-elementor' ), 'plain' => __( 'Plain', 'arn-smart-site-utilities-for-elementor' ), 'circle' => __( 'In a circle', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'icon_color' => array( 'color', __( 'Icon color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-primary)' ),
					'color'      => array( 'color', __( 'Text color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'social'    => array(
				'label'  => __( 'Social links', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'networks' => array( 'text', __( 'Networks (in order)', 'arn-smart-site-utilities-for-elementor' ), 'facebook,instagram,linkedin,x,youtube,tiktok' ),
					'style'    => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'plain', array( 'plain' => __( 'Icons', 'arn-smart-site-utilities-for-elementor' ), 'circle' => __( 'Icons in circles', 'arn-smart-site-utilities-for-elementor' ), 'pill' => __( 'Icon and name', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'size'     => array( 'number', __( 'Icon size (px)', 'arn-smart-site-utilities-for-elementor' ), 18, array( 12, 48 ) ),
					'color'    => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'language'  => array(
				'label'  => __( 'Language switch', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'items'  => array( 'textarea', __( 'Languages, one per line: label|link (WPML or Polylang languages are used when active)', 'arn-smart-site-utilities-for-elementor' ), "EN|/\nAR|/ar/" ),
					// The names and flags come from WPML or Polylang (VDX-D-03); on phones the names give way to the codes.
					'labels' => array(
						'select',
						__( 'Labels', 'arn-smart-site-utilities-for-elementor' ),
						'codes',
						array(
							'codes'       => __( 'Language codes (EN)', 'arn-smart-site-utilities-for-elementor' ),
							'names'       => __( 'Native names (English)', 'arn-smart-site-utilities-for-elementor' ),
							'flags-names' => __( 'Flags and native names', 'arn-smart-site-utilities-for-elementor' ),
							'flags'       => __( 'Flags only', 'arn-smart-site-utilities-for-elementor' ),
						),
					),
					'style'  => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'pill', array( 'pill' => __( 'Pill', 'arn-smart-site-utilities-for-elementor' ), 'text' => __( 'Text links', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'color'  => array( 'color', __( 'Active color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-primary)' ),
				),
			),
			'location'  => array(
				'label'  => __( 'Location', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'icon' => array( 'select', __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'pin', array( 'pin' => __( 'Pin', 'arn-smart-site-utilities-for-elementor' ), 'send' => __( 'Arrow', 'arn-smart-site-utilities-for-elementor' ), 'none' => __( 'No icon', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'text' => array( 'text', __( 'Text', 'arn-smart-site-utilities-for-elementor' ), 'London' ),
					'url'  => array( 'url', __( 'Link (optional)', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'uppercase' => array( 'toggle', __( 'Uppercase', 'arn-smart-site-utilities-for-elementor' ), 1 ),
				),
			),
			'account'   => array(
				'label'  => __( 'Account icon', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'style' => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'plain', array( 'plain' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'circle' => __( 'Icon in a circle', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'color' => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'cart'      => array(
				'label'  => __( 'Cart icon', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'icon'  => array( 'select', __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'cart', array( 'cart' => __( 'Cart', 'arn-smart-site-utilities-for-elementor' ), 'bag' => __( 'Bag', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'style' => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'plain', array( 'plain' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'circle' => __( 'Icon in a circle', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'count' => array( 'toggle', __( 'Show item count', 'arn-smart-site-utilities-for-elementor' ), 1 ),
					'color' => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'wishlist'  => array(
				'label'  => __( 'Wishlist icon', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'url'   => array( 'url', __( 'Link', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'style' => array( 'select', __( 'Style', 'arn-smart-site-utilities-for-elementor' ), 'plain', array( 'plain' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'circle' => __( 'Icon in a circle', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'color' => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'hamburger' => array(
				'label'  => __( 'Menu button', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => self::menu_fields( __( 'Menu in the side panel', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_HF::LOCATION_HEADER ) + array(
					'label' => array( 'text', __( 'Label next to the icon', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'side'  => array( 'select', __( 'Panel side', 'arn-smart-site-utilities-for-elementor' ), 'right', array( 'left' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'right' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'color' => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'links'     => array(
				'label'  => __( 'Link list', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'title'       => array( 'text', __( 'Heading', 'arn-smart-site-utilities-for-elementor' ), __( 'Company', 'arn-smart-site-utilities-for-elementor' ) ),
				) + self::menu_fields( __( 'Menu (or the links below)', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_HF::LOCATION_FOOTER ) + array(
					'items'       => array( 'textarea', __( 'Links, one per line: label|link', 'arn-smart-site-utilities-for-elementor' ), "About|/about/\nContact|/contact/" ),
					'title_size'  => array( 'number', __( 'Heading size (px)', 'arn-smart-site-utilities-for-elementor' ), 16, array( 10, 48 ) ),
					'title_color' => array( 'color', __( 'Heading color', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'size'        => array( 'number', __( 'Link size (px)', 'arn-smart-site-utilities-for-elementor' ), 15, array( 10, 48 ) ),
					'gap'         => array( 'number', __( 'Space between links (px)', 'arn-smart-site-utilities-for-elementor' ), 10, array( 0, 48 ) ),
					'color'       => array( 'color', __( 'Link color', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'inline'      => array( 'toggle', __( 'Links side by side', 'arn-smart-site-utilities-for-elementor' ), 0 ),
				),
			),
			'copyright' => array(
				'label'  => __( 'Copyright', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'content' => array( 'text', __( 'Text ({year}, {company})', 'arn-smart-site-utilities-for-elementor' ), '© {year} {company}. All rights reserved.' ),
					'size'    => array( 'number', __( 'Font size (px)', 'arn-smart-site-utilities-for-elementor' ), 13, array( 10, 32 ) ),
					'color'   => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'image'     => array(
				'label'  => __( 'Image', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'image' => array( 'media', __( 'Image', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'width' => array( 'number', __( 'Width (px)', 'arn-smart-site-utilities-for-elementor' ), 160, array( 16, 1600 ) ),
					'url'   => array( 'url', __( 'Link (optional)', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'html'      => array(
				'label'  => __( 'HTML', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'content' => array( 'textarea', __( 'HTML', 'arn-smart-site-utilities-for-elementor' ), '' ),
				),
			),
			'spacer'    => array(
				'label'  => __( 'Space', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'size' => array( 'number', __( 'Size (px)', 'arn-smart-site-utilities-for-elementor' ), 24, array( 0, 400 ) ),
				),
			),
			'divider'   => array(
				'label'  => __( 'Divider', 'arn-smart-site-utilities-for-elementor' ),
				'fields' => array(
					'direction' => array( 'select', __( 'Direction', 'arn-smart-site-utilities-for-elementor' ), 'vertical', array( 'vertical' => __( 'Vertical', 'arn-smart-site-utilities-for-elementor' ), 'horizontal' => __( 'Horizontal', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'length'    => array( 'number', __( 'Length (px, 0 = full)', 'arn-smart-site-utilities-for-elementor' ), 24, array( 0, 1600 ) ),
					'color'     => array( 'color', __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-border)' ),
				),
			),
		);
	}

	/** Row fields. */
	public static function row_fields() {
		return array(
			'height_desktop' => array( 'number', __( 'Height on desktop (px, 0 = automatic)', 'arn-smart-site-utilities-for-elementor' ), 80, array( 0, 600 ) ),
			'height_tablet'  => array( 'number', __( 'Height on tablet (px, 0 = automatic)', 'arn-smart-site-utilities-for-elementor' ), 0, array( 0, 600 ) ),
			'height_mobile'  => array( 'number', __( 'Height on mobile (px, 0 = automatic)', 'arn-smart-site-utilities-for-elementor' ), 0, array( 0, 600 ) ),
			'height_sticky'  => array( 'number', __( 'Height while sticky (px, 0 = same)', 'arn-smart-site-utilities-for-elementor' ), 0, array( 0, 600 ) ),
			'bg_type'        => array( 'select', __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'none', array( 'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ), 'solid' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'gradient' => __( 'Gradient', 'arn-smart-site-utilities-for-elementor' ) ) ),
			'bg'             => array( 'color', __( 'Background color', 'arn-smart-site-utilities-for-elementor' ), '' ),
			'bg2'            => array( 'color', __( 'Second gradient color', 'arn-smart-site-utilities-for-elementor' ), '' ),
			'bg_angle'       => array( 'number', __( 'Gradient angle', 'arn-smart-site-utilities-for-elementor' ), 90, array( 0, 360 ) ),
			'text'           => array( 'color', __( 'Text color', 'arn-smart-site-utilities-for-elementor' ), '' ),
			'width'          => array( 'select', __( 'Content width', 'arn-smart-site-utilities-for-elementor' ), 'boxed', array( 'boxed' => __( 'Boxed', 'arn-smart-site-utilities-for-elementor' ), 'full' => __( 'Full width', 'arn-smart-site-utilities-for-elementor' ) ) ),
			'padding_y'      => array( 'number', __( 'Space above and below (px)', 'arn-smart-site-utilities-for-elementor' ), 0, array( 0, 200 ) ),
			'gap'            => array( 'number', __( 'Space between columns (px)', 'arn-smart-site-utilities-for-elementor' ), 24, array( 0, 160 ) ),
			'border_top'     => array( 'color', __( 'Line above', 'arn-smart-site-utilities-for-elementor' ), '' ),
			'border_bottom'  => array( 'color', __( 'Line below', 'arn-smart-site-utilities-for-elementor' ), '' ),
		);
	}

	/** Column fields. */
	public static function column_fields() {
		return array(
			'width'  => array( 'select', __( 'Width', 'arn-smart-site-utilities-for-elementor' ), 'auto', array( 'auto' => __( 'Fit content', 'arn-smart-site-utilities-for-elementor' ), 'fill' => __( 'Fill the space', 'arn-smart-site-utilities-for-elementor' ), '20' => '20%', '25' => '25%', '33' => '33%', '40' => '40%', '50' => '50%', '60' => '60%', '66' => '66%', '75' => '75%' ) ),
			'align'  => array( 'select', __( 'Align', 'arn-smart-site-utilities-for-elementor' ), 'start', array( 'start' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'center' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'end' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'between' => __( 'Spread', 'arn-smart-site-utilities-for-elementor' ) ) ),
			'stack'  => array( 'toggle', __( 'Stack elements vertically', 'arn-smart-site-utilities-for-elementor' ), 0 ),
			'gap'    => array( 'number', __( 'Space between elements (px)', 'arn-smart-site-utilities-for-elementor' ), 20, array( 0, 120 ) ),
			'bg'     => array( 'color', __( 'Background color', 'arn-smart-site-utilities-for-elementor' ), '' ),
		);
	}

	/** Layout fields (header and footer). */
	public static function layout_fields( $type ) {
		$fields = array(
			'width'       => array( 'number', __( 'Boxed content width (px)', 'arn-smart-site-utilities-for-elementor' ), 1280, array( 640, 2400 ) ),
			'padding_x'   => array( 'number', __( 'Side space (px)', 'arn-smart-site-utilities-for-elementor' ), 24, array( 0, 120 ) ),
			'bg'          => array( 'color', __( 'Background color', 'arn-smart-site-utilities-for-elementor' ), 'header' === $type ? '#ffffff' : 'var(--vendix-color-bg-light)' ),
			'text'        => array( 'color', __( 'Text color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-text)' ),
			'link_hover'  => array( 'color', __( 'Link hover color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-primary)' ),
			'collapse_at' => array( 'number', __( 'Small screen below (px)', 'arn-smart-site-utilities-for-elementor' ), 1024, array( 0, 1600 ) ),
			'on_canvas'   => array( 'toggle', __( 'Also on blank page templates (Elementor Canvas and others without the theme header and footer)', 'arn-smart-site-utilities-for-elementor' ), 0 ),
		);
		if ( 'header' === $type ) {
			$fields = array_merge(
				$fields,
				array(
					'sticky'      => array( 'select', __( 'Sticky', 'arn-smart-site-utilities-for-elementor' ), 'none', array( 'none' => __( 'No', 'arn-smart-site-utilities-for-elementor' ), 'sticky' => __( 'Always on top', 'arn-smart-site-utilities-for-elementor' ), 'smart' => __( 'Hide on scroll down, show on scroll up', 'arn-smart-site-utilities-for-elementor' ) ) ),
					'transparent' => array( 'toggle', __( 'Transparent over the page top', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'scroll_bg'   => array( 'color', __( 'Background after scrolling', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'scroll_text' => array( 'color', __( 'Text color after scrolling', 'arn-smart-site-utilities-for-elementor' ), '' ),
					'shadow'      => array( 'toggle', __( 'Shadow after scrolling', 'arn-smart-site-utilities-for-elementor' ), 1 ),
					'aside'       => array( 'toggle', __( 'Logo block beside all rows', 'arn-smart-site-utilities-for-elementor' ), 0 ),
					'aside_width' => array( 'number', __( 'Logo block width (px)', 'arn-smart-site-utilities-for-elementor' ), 280, array( 80, 800 ) ),
					'aside_bg'    => array( 'color', __( 'Logo block color', 'arn-smart-site-utilities-for-elementor' ), 'var(--vendix-color-primary)' ),
					'aside_skew'  => array( 'number', __( 'Logo block slanted edge (px)', 'arn-smart-site-utilities-for-elementor' ), 0, array( 0, 200 ) ),
				)
			);
		}
		return $fields;
	}

	/* Defaults ----------------------------------------------------------- */

	public static function new_id() {
		return strtolower( wp_generate_password( 8, false ) );
	}

	/** Field defaults of a schema. */
	public static function defaults( array $fields ) {
		$out = array();
		foreach ( $fields as $key => $field ) {
			$out[ $key ] = $field[2];
		}
		return $out;
	}

	/** @var array<string,array<string,string>>|null Kinds of the element fields, built once per request by field_types(). */
	private static $field_types = null;

	/**
	 * The kind of every element field (text, textarea, url, menu…) by element type,
	 * for printing a layout in the visitor's language on a multilingual site
	 * (ARNSMESU_HF::in_language(), VDX-D-03). Built once per request.
	 *
	 * @return array<string,array<string,string>> Element type => field => kind.
	 */
	public static function field_types() {
		if ( null === self::$field_types ) {
			self::$field_types = array();
			foreach ( self::element_types() as $type => $definition ) {
				self::$field_types[ $type ] = wp_list_pluck( $definition['fields'], 0 );
			}
		}
		return self::$field_types;
	}

	/** A new element with its defaults; in a header, wide elements start hidden on phones. */
	public static function element( $type, array $settings = array(), $layout_type = 'footer' ) {
		$types = self::element_types();
		return array(
			'id'       => self::new_id(),
			'type'     => $type,
			'settings' => array_merge( self::defaults( $types[ $type ]['fields'] ), $settings ),
			'hide_on'  => 'header' === $layout_type && in_array( $type, self::MOBILE_HIDDEN, true ) ? array( 'mobile' ) : array(),
		);
	}

	public static function column( array $settings = array(), array $elements = array() ) {
		return array(
			'id'       => self::new_id(),
			'settings' => array_merge( self::defaults( self::column_fields() ), $settings ),
			'elements' => $elements,
		);
	}

	public static function row( array $settings = array(), array $columns = array() ) {
		return array(
			'id'       => self::new_id(),
			'settings' => array_merge( self::defaults( self::row_fields() ), $settings ),
			'hide_on'  => array(),
			'columns'  => $columns,
		);
	}

	/** A simple starting layout: logo, menu and a button; or four link columns and a copyright row. */
	public static function starter( $type ) {
		if ( 'footer' === $type ) {
			$columns = array(
				self::column( array( 'width' => 'fill', 'stack' => 1, 'gap' => 16 ), array( self::element( 'logo' ), self::element( 'text', array( 'content' => '{company}' ) ), self::element( 'social' ) ) ),
			);
			foreach ( array( __( 'Company', 'arn-smart-site-utilities-for-elementor' ), __( 'Resources', 'arn-smart-site-utilities-for-elementor' ), __( 'Support', 'arn-smart-site-utilities-for-elementor' ) ) as $title ) {
				$columns[] = self::column( array( 'width' => '20', 'stack' => 1 ), array( self::element( 'links', array( 'title' => $title ) ) ) );
			}
			return array(
				'version'  => self::VERSION,
				'type'     => 'footer',
				'settings' => self::defaults( self::layout_fields( 'footer' ) ),
				'rows'     => array(
					self::row( array( 'height_desktop' => 0, 'padding_y' => 64, 'gap' => 40 ), $columns ),
					self::row(
						array( 'height_desktop' => 64, 'border_top' => 'var(--vendix-color-border)' ),
						array(
							self::column( array( 'width' => 'fill' ), array( self::element( 'copyright' ) ) ),
							self::column( array( 'align' => 'end' ), array( self::element( 'links', array( 'title' => '', 'inline' => 1, 'size' => 13, 'items' => "Privacy Policy|/privacy-policy/\nTerms|/terms/" ) ) ) ),
						)
					),
				),
			);
		}
		return array(
			'version'  => self::VERSION,
			'type'     => 'header',
			'settings' => self::defaults( self::layout_fields( 'header' ) ),
			'rows'     => array(
				self::row(
					array( 'height_desktop' => 84, 'height_mobile' => 64, 'border_bottom' => 'var(--vendix-color-border)' ),
					array(
						self::column( array(), array( self::element( 'logo', array(), 'header' ) ) ),
						self::column( array( 'width' => 'fill', 'align' => 'center' ), array( self::element( 'menu', array(), 'header' ) ) ),
						self::column( array( 'align' => 'end' ), array( self::element( 'search', array(), 'header' ), self::element( 'button', array(), 'header' ) ) ),
					)
				),
			),
		);
	}

	/**
	 * The plain form of a layout, for a page that keeps the visitor on one task
	 * (the plain checkout of the Vendix theme, ARNSMESU_HF_Front::prepare()), as
	 * the theme's own plain header and footer: a header keeps only its logos, a
	 * footer only its copyright lines. Rows left without an element go, the rows
	 * kept keep their look and devices, and an aside left empty is turned off.
	 *
	 * @param array $model Sanitized layout model.
	 * @return array|null The plain model, or null when the layout has no such element.
	 */
	public static function plain( array $model ) {
		$keep  = 'footer' === $model['type'] ? 'copyright' : 'logo';
		$found = false;
		$rows  = array();
		foreach ( $model['rows'] as $row ) {
			$row_found = false;
			foreach ( $row['columns'] as $index => $column ) {
				$elements                             = self::elements_of_type( $column['elements'], $keep );
				$row['columns'][ $index ]['elements'] = $elements;
				$row_found                            = $row_found || array() !== $elements;
			}
			if ( $row_found ) {
				$rows[] = $row;
			}
			$found = $found || $row_found;
		}
		$model['rows'] = $rows;
		if ( isset( $model['aside'] ) ) {
			$model['aside'] = self::elements_of_type( $model['aside'], $keep );
			$found          = $found || ( ! empty( $model['settings']['aside'] ) && array() !== $model['aside'] );
			if ( array() === $model['aside'] ) {
				$model['settings']['aside'] = 0;
			}
		}
		return $found ? $model : null;
	}

	/**
	 * The elements of one type, in their order.
	 *
	 * @param array  $elements Elements of a column or of the aside.
	 * @param string $type     Element type.
	 * @return array
	 */
	private static function elements_of_type( array $elements, $type ) {
		return array_values(
			array_filter(
				$elements,
				static function ( $element ) use ( $type ) {
					return isset( $element['type'] ) && $type === $element['type'];
				}
			)
		);
	}

	/* Sanitizing --------------------------------------------------------- */

	/** A color: hex, rgb/rgba, a design token (--vendix-color-*, set by the Vendix theme), transparent, or empty. */
	public static function clean_color( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || 'transparent' === $value ) {
			return $value;
		}
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d+)\s*)?\)$/', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^var\(--vendix-color-[a-z0-9-]+\)$/', $value ) ) {
			return $value;
		}
		return '';
	}

	/** One value checked against its field. */
	public static function clean_field( array $field, $value ) {
		list( $type, , $default ) = $field;
		$extra = isset( $field[3] ) ? $field[3] : array();
		switch ( $type ) {
			case 'number':
				$number = is_numeric( $value ) ? (int) $value : (int) $default;
				return max( $extra[0], min( $extra[1], $number ) );
			case 'toggle':
				return empty( $value ) ? 0 : 1;
			case 'select':
				$value = (string) $value;
				return array_key_exists( $value, $extra ) ? $value : $default;
			case 'color':
				return self::clean_color( $value );
			case 'url':
				$value = trim( (string) $value );
				return '' === $value || '#' === $value || '/' === $value[0] ? sanitize_text_field( $value ) : esc_url_raw( $value );
			case 'media':
			case 'menu':
				return absint( $value );
			case 'location':
				// A theme menu location key; kept while the theme or the plugin that registers it is off, so a saved choice survives.
				$value = is_scalar( $value ) ? (string) $value : '';
				return preg_match( '/^[A-Za-z0-9_-]{1,100}$/', $value ) ? $value : $default;
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	public static function clean_settings( array $fields, $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( $fields as $key => $field ) {
			$out[ $key ] = self::clean_field( $field, array_key_exists( $key, $raw ) ? $raw[ $key ] : $field[2] );
		}
		return $out;
	}

	private static function clean_id( $raw ) {
		$raw = is_string( $raw ) ? strtolower( $raw ) : '';
		return preg_match( '/^[a-z0-9]{4,16}$/', $raw ) ? $raw : self::new_id();
	}

	private static function clean_devices( $raw ) {
		return array_values( array_intersect( self::DEVICES, array_map( 'strval', is_array( $raw ) ? $raw : array() ) ) );
	}

	/**
	 * A submitted model checked against the schemas. HTML elements keep their
	 * markup only for users who may post unfiltered HTML; others get wp_kses_post().
	 */
	public static function sanitize( $raw, $type ) {
		$type  = 'footer' === $type ? 'footer' : 'header';
		$raw   = is_array( $raw ) ? $raw : array();
		$types = self::element_types();
		$rows  = array();
		foreach ( array_slice( isset( $raw['rows'] ) && is_array( $raw['rows'] ) ? $raw['rows'] : array(), 0, self::MAX_ROWS ) as $raw_row ) {
			if ( ! is_array( $raw_row ) ) {
				continue;
			}
			$columns = array();
			foreach ( array_slice( isset( $raw_row['columns'] ) && is_array( $raw_row['columns'] ) ? $raw_row['columns'] : array(), 0, self::MAX_COLUMNS ) as $raw_column ) {
				if ( ! is_array( $raw_column ) ) {
					continue;
				}
				$columns[] = array(
					'id'       => self::clean_id( isset( $raw_column['id'] ) ? $raw_column['id'] : '' ),
					'settings' => self::clean_settings( self::column_fields(), isset( $raw_column['settings'] ) ? $raw_column['settings'] : array() ),
					'elements' => self::clean_elements( isset( $raw_column['elements'] ) ? $raw_column['elements'] : array(), $types ),
				);
			}
			$rows[] = array(
				'id'       => self::clean_id( isset( $raw_row['id'] ) ? $raw_row['id'] : '' ),
				'settings' => self::clean_settings( self::row_fields(), isset( $raw_row['settings'] ) ? $raw_row['settings'] : array() ),
				'hide_on'  => self::clean_devices( isset( $raw_row['hide_on'] ) ? $raw_row['hide_on'] : array() ),
				'columns'  => $columns,
			);
		}
		$model = array(
			'version'  => self::VERSION,
			'type'     => $type,
			'settings' => self::clean_settings( self::layout_fields( $type ), isset( $raw['settings'] ) ? $raw['settings'] : array() ),
			'rows'     => $rows,
		);
		if ( 'header' === $type ) {
			$model['aside'] = self::clean_elements( isset( $raw['aside'] ) ? $raw['aside'] : array(), $types );
		}
		return $model;
	}

	private static function clean_elements( $raw, array $types ) {
		$out = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, self::MAX_ELEMENTS ) as $raw_element ) {
			$type = is_array( $raw_element ) && isset( $raw_element['type'] ) ? (string) $raw_element['type'] : '';
			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}
			$settings = self::clean_settings( $types[ $type ]['fields'], isset( $raw_element['settings'] ) ? $raw_element['settings'] : array() );
			if ( 'html' === $type ) {
				$content             = isset( $raw_element['settings']['content'] ) ? (string) $raw_element['settings']['content'] : '';
				$settings['content'] = current_user_can( 'unfiltered_html' ) ? $content : wp_kses_post( $content );
			}
			$out[] = array(
				'id'       => self::clean_id( isset( $raw_element['id'] ) ? $raw_element['id'] : '' ),
				'type'     => $type,
				'settings' => $settings,
				'hide_on'  => self::clean_devices( isset( $raw_element['hide_on'] ) ? $raw_element['hide_on'] : array() ),
			);
		}
		return $out;
	}
}
