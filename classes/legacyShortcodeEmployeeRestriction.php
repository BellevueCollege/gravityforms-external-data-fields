<?php
/**
 * Temporary shortcode-based employee restriction.
 *
 * Dual-read support while forms migrate to Form Settings. Delete this file
 * (and GFEDF_RESTRICT_ATTR / GFEDF_RESTRICT_FAIL_REDIRECT_ATTR) only after
 * every shortcode-restricted form uses Form Settings — see README Migration path.
 */

defined( 'ABSPATH' ) || exit;

class GFEDF_Legacy_Shortcode_Employee_Restriction {

	/**
	 * Form IDs on the current page restricted to employees via shortcode.
	 *
	 * @var int[]
	 */
	protected $pageEmployeeOnlyFormIds = array();

	/**
	 * True when a page employee shortcode names a form by title and cannot be matched by ID.
	 *
	 * @var bool
	 */
	protected $restrictsEveryForm = false;

	/**
	 * Failure redirect URL from the first employee-only shortcode on the page, if set.
	 *
	 * @var string
	 */
	protected $failureRedirectUrl = '';

	/**
	 * Scan post content for Gravity Forms shortcodes and apply employee restriction attributes.
	 *
	 * @param string $content Post or page content.
	 * @return void
	 */
	public function apply_from_content( $content ) {
		$shortcode = new GFEDF_Shortcode();
		$shortcode->get_shortcode_from_content( $content );
		$this->apply_from_shortcodes( $shortcode );
	}

	/**
	 * Read employee restriction and failure redirect from parsed Gravity Forms shortcodes.
	 *
	 * @param GFEDF_Shortcode $shortcode Shortcode helper with content already scanned.
	 * @return void
	 */
	protected function apply_from_shortcodes( GFEDF_Shortcode $shortcode ) {
		$this->pageEmployeeOnlyFormIds = array();
		$this->restrictsEveryForm = false;
		$this->failureRedirectUrl = '';
		$redirect_attr = strtolower( GFEDF_Config::get_restrict_fail_redirect_attr() );

		foreach ( $shortcode->get_shortcodes() as $attributes ) {
			if ( ! $this->shortcode_restricts_to_employees( $attributes ) ) {
				continue;
			}

			$form_id = $shortcode->get_form_id( $attributes );
			if ( $form_id ) {
				$this->pageEmployeeOnlyFormIds[] = $form_id;
			} else {
				$this->restrictsEveryForm = true;
			}

			if ( $this->failureRedirectUrl === '' && ! empty( $attributes[ $redirect_attr ] ) ) {
				$this->failureRedirectUrl = trim( $attributes[ $redirect_attr ] );
			}
		}

		if ( $this->page_requires_employee_access() ) {
			$this->log_deprecated_usage();
		}
	}

	/**
	 * Log that shortcode employee restriction is deprecated, with page and form identifiers.
	 *
	 * @return void
	 */
	protected function log_deprecated_usage() {
		$page_url = '';
		if ( function_exists( 'get_permalink' ) ) {
			$permalink = get_permalink();
			if ( is_string( $permalink ) && $permalink !== '' ) {
				$page_url = $permalink;
			}
		}

		if ( $page_url === '' && ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$page_url = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}

		$form_ids = array_map( 'strval', $this->pageEmployeeOnlyFormIds );
		$form_label = ! empty( $form_ids )
			? 'form IDs ' . implode( ', ', $form_ids )
			: 'title-only shortcode (no numeric form ID)';

		$message = sprintf(
			'GFEDF: Shortcode allow="employees" is deprecated (%s on %s). Use Form Settings > Bellevue College > Restrict to employees instead.',
			$form_label,
			$page_url !== '' ? $page_url : 'unknown page'
		);
		debug_log( $message );
		error_log( $message );
	}

	/**
	 * Whether the current page shortcodes restrict this form to employees.
	 *
	 * @param array $form Gravity Forms form object.
	 * @return bool
	 */
	public function form_requires_employee_access( $form ) {
		if ( $this->restrictsEveryForm ) {
			return true;
		}

		$form_id = absint( rgar( $form, 'id' ) );
		return in_array( $form_id, $this->pageEmployeeOnlyFormIds, true );
	}

	/**
	 * Whether any shortcode on the current page restricts access to employees.
	 *
	 * @return bool
	 */
	public function page_requires_employee_access() {
		return ! empty( $this->pageEmployeeOnlyFormIds ) || $this->restrictsEveryForm;
	}

	/**
	 * Failure redirect URL from the first employee-only shortcode on the page.
	 *
	 * @return string
	 */
	public function get_failure_redirect_url() {
		return $this->failureRedirectUrl;
	}

	/**
	 * Whether shortcode attributes restrict the form to employees.
	 *
	 * @param array $attributes Parsed shortcode attributes.
	 * @return bool
	 */
	protected function shortcode_restricts_to_employees( $attributes ) {
		$restrict_attr = strtolower( GFEDF_Config::get_restrict_attr() );
		$restrict_value = isset( $attributes[ $restrict_attr ] ) ? $attributes[ $restrict_attr ] : '';

		return strtolower( trim( (string) $restrict_value ) ) === 'employees';
	}
}
