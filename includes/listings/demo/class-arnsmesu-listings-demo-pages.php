<?php
/**
 * Listings demo (VDX-F-072 b): the listings writer's part of the demo step "pages" — the
 * listings widgets and forms the installer's pages take (ARNSMESU_Setup_Demo_Pages and _Forms
 * call these writer callbacks):
 *
 * - part(): the "new:" parts as the listings widgets of the module: search (with the link
 *   next to it and the section's image), results (with a button to all of them), categories,
 *   the mortgage and finance calculators with the plan's note, submission, the owner's
 *   listings page, saved listings and compare;
 * - form(): a form to the owner of the listing shown ({listing_author_email},
 *   {listing_agent_email}) and the job application stay on the listing itself — the module
 *   prints its contact form and its apply form with résumé there (never an ARN Form that
 *   shows an owner's address or takes files) — so a page gets neither.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Demo_Pages {

	/** Recipients that come from the listing shown. */
	const OWNER_RECIPIENTS = array( '{listing_author_email}', '{listing_agent_email}', '{job_employer_email}' );

	/* Parts ------------------------------------------------------------------------------------ */

	/**
	 * Writer "parts": the elements of a "new:" part (the installer adds the section's heading
	 * above them).
	 *
	 * @param array $section Plan section.
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return array|null Elementor elements, null when it cannot be built.
	 */
	public static function part( array $section, array $texts, array $context ) {
		$name     = substr( (string) $section['free_source'], 4 );
		$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		$type     = ARNSMESU_Setup_Demo_Pages::post_type_of( $settings, $context );
		$elements = array();
		switch ( $name ) {
			case 'listing-search':
				$elements[] = ARNSMESU_Setup_Demo_Pages::widget(
					'arnsmesu-listing-search',
					array(
						'type'   => $type,
						'action' => '',
					)
				);
				if ( ! empty( $texts['secondary_link'] ) ) {
					$url = ARNSMESU_Setup_Demo_Pages::link( (string) $texts['secondary_link'], $context );
					if ( '' !== $url ) {
						$elements[] = ARNSMESU_Setup_Demo_Pages::button( (string) $texts['secondary_link'], $url, 'outline' );
					}
				}
				if ( ! empty( $settings['background_image'] ) ) {
					$elements[] = ARNSMESU_Setup_Demo_Pages::image( (string) $settings['background_image'], $context );
				}
				return $elements;
			case 'listing-results':
				$elements[] = ARNSMESU_Setup_Demo_Pages::widget(
					'arnsmesu-listing-results',
					array(
						'type'     => $type,
						'per_page' => isset( $settings['per_page'] ) ? max( 1, min( ARNSMESU_Listings_Query::PER_PAGE_MAX, (int) $settings['per_page'] ) ) : 12,
						'heading'  => 'h3',
					)
				);
				if ( ! empty( $texts['button'] ) ) {
					$url = ARNSMESU_Setup_Demo_Pages::link( (string) $texts['button'], $context );
					if ( '' === $url && post_type_exists( $type ) ) {
						$archive = get_post_type_archive_link( $type );
						$url     = $archive ? (string) $archive : '';
					}
					if ( '' !== $url ) {
						$elements[] = ARNSMESU_Setup_Demo_Pages::button( (string) $texts['button'], $url, 'outline' );
					}
				}
				return $elements;
			case 'term-cards':
			case 'listing-categories':
				return array(
					ARNSMESU_Setup_Demo_Pages::widget(
						'arnsmesu-listing-terms',
						array(
							'taxonomy'   => isset( $settings['taxonomy'] ) ? sanitize_key( (string) $settings['taxonomy'] ) : '',
							'parent'     => isset( $settings['parent'] ) ? sanitize_title( (string) $settings['parent'] ) : '',
							'limit'      => 24,
							'hide_empty' => 'yes',
							'heading'    => 'h3',
						)
					),
				);
			case 'mortgage-calculator':
			case 'finance-calculator':
				$elements[] = ARNSMESU_Setup_Demo_Pages::widget(
					'arnsmesu-listing-calculator',
					array(
						'mode'    => 'finance-calculator' === $name ? 'finance' : 'mortgage',
						'price'   => '',
						'heading' => 'h3',
					)
				);
				if ( ! empty( $texts['disclaimer'] ) ) {
					$elements[] = ARNSMESU_Setup_Demo_Pages::text( '<p>' . esc_html( (string) $texts['disclaimer'] ) . '</p>' );
				}
				return $elements;
			case 'listing-submit':
				return array( ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-listing-submit', array( 'type' => $type ) ) );
			case 'listing-dashboard':
				return array( ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-listing-dashboard', array() ) );
			case 'favorites':
				return array( ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-listing-favorites', array() ) );
			case 'listing-compare':
				return array( ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-listing-compare', array() ) );
		}
		return null;
	}

	/* Forms -------------------------------------------------------------------------------- */

	/**
	 * Writer "forms": a form to the owner of a listing and a job application are the module's
	 * own forms on the listing (none on a page); null for any other form (the installer makes an
	 * ARN Form of it).
	 *
	 * @param array $form Plan form.
	 * @return array|null
	 */
	public static function form( array $form ) {
		$to = isset( $form['email_to'] ) ? (string) $form['email_to'] : '';
		if ( isset( $form['id'] ) && 'job-application' === $form['id'] ) {
			return array();
		}
		foreach ( self::OWNER_RECIPIENTS as $recipient ) {
			if ( false !== strpos( $to, $recipient ) ) {
				return array();
			}
		}
		return null;
	}
}
