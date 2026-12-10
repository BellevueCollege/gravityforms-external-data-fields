<?php
/*
Plugin Name: Gravity Forms External Data Fields
Plugin URI: https://github.com/BellevueCollege/gravityforms-external-data-fields
Description: Extend Gravity Forms with Bellevue College data api data
Author: Bellevue College Integration Team
Version: 3.0.2
Author URI: http://www.bellevuecollege.edu
GitHub Plugin URI: bellevuecollege/gravityforms-external-data-fields
*/

defined ( 'ABSPATH' ) OR exit;

require_once( plugin_dir_path( __FILE__ ) . 'classes/config.php' );
require_once( plugin_dir_path( __FILE__ ) . 'classes/shortcode.php' );
require_once( plugin_dir_path( __FILE__ ) . 'classes/legacyShortcodeEmployeeRestriction.php' );
require_once( plugin_dir_path( __FILE__ ) . 'classes/studentData.php' );
require_once( plugin_dir_path( __FILE__ ) . 'classes/employeeData.php' );
//error_reporting ( E_ALL ^ E_NOTICE ); // Report all errors except E_NOTICE

class GFEDF {

    const STATUS_OK = 'ok';

    protected $studentdata;
    protected $empdata;
    protected $shortcode;

    /**
     * Temporary shortcode-based employee restriction (see README Migration path).
     *
     * @var GFEDF_Legacy_Shortcode_Employee_Restriction
     */
    protected $legacyShortcodeEmployeeRestriction;

    /**
     * Aggregated external data lookup status for the current request.
     * null | ok | not_found | unavailable
     *
     * @var string|null
     */
    protected $externalDataStatus = null;

    /**
     * Whether the current page restricts access to employees.
     *
     * @var bool
     */
    protected $requiresEmployeeAccess = false;

    /**
     * WordPress user ID whose college records are loaded. null until the first lookup.
     *
     * @var int|null
     */
    protected $externalDataUserId = null;

    /**
     * Dynamic population parameter names provided by this plugin.
     *
     * @var array
     */
    protected $externalDataParameters = array(
        'bc_sid',
        'bc_first_name',
        'bc_last_name',
        'bc_email',
        'bc_dayphone',
        'bc_evephone',
    );

    function __construct() {
        $this->studentdata = new StudentData();
        $this->empdata = null;
        $this->shortcode = new GFEDF_Shortcode();
        $this->legacyShortcodeEmployeeRestriction = new GFEDF_Legacy_Shortcode_Employee_Restriction();

        // This action needs to run AFTER the user has been authenticated
        //don't run this if user is on admin/backend page
        if ( !is_admin() ) {
            add_action ( 'wp', array( $this, 'after_auth_action' ), 10 );
        }

        //autofill function filters
        add_filter( 'gform_field_value_bc_sid', array( $this, 'populate_bc_sid' ) );
        add_filter( 'gform_field_value_bc_first_name', array( $this, 'populate_bc_first_name' ) );
        add_filter( 'gform_field_value_bc_last_name', array( $this, 'populate_bc_last_name' ) );
        add_filter( 'gform_field_value_bc_email', array( $this, 'populate_bc_email' ) );
        add_filter( 'gform_field_value_bc_dayphone', array( $this, 'populate_bc_dayphone' ) );
        add_filter( 'gform_field_value_bc_evephone', array( $this, 'populate_bc_evephone' ) );

        add_filter( 'gform_get_form_filter', array( $this, 'maybe_block_form_display' ), 10, 2 );
        add_filter( 'gform_validation', array( $this, 'maybe_block_form_submission' ) );
        add_action( 'gform_after_submission', array( $this, 'maybe_add_college_record_entry_notes' ), 10, 2 );
        add_filter( 'allowed_redirect_hosts', array( $this, 'allow_bellevue_redirect_host' ), 10, 2 );
        add_filter( 'gform_form_settings_fields', array( $this, 'add_form_settings_fields' ), 10, 2 );

        //shortcode filters
        add_shortcode( 'gfedf_redirect_to_login', array( $this, 'gfedf_login_redirect' ) );
    }

    /**
     * Add Bellevue College employee restriction fields to Gravity Forms form settings.
     *
     * @param array $fields Form settings fields.
     * @param array $form   Gravity Forms form object.
     * @return array
     */
    function add_form_settings_fields( $fields, $form ) {
        $fields['gfedf'] = array(
            'title'       => 'Bellevue College External Data Fields (Login Control)',
            'description' => 'Limit who can open this form based on Bellevue College employee records. Only applies if "Require user to be logged in" is enabled.',
            'fields'      => array(
                array(
                    'type'    => 'checkbox',
                    'name'    => 'gfedfEmployeesOnly',
                    'label'   => 'Employee restriction',
                    'choices' => array(
                        array(
                            'name'  => 'gfedfEmployeesOnly',
                            'label' => 'Restrict to employees',
                        ),
                    ),
                ),
                array(
                    'type'                 => 'text',
                    'name'                 => 'gfedfFailureRedirectUrl',
                    'label'                => 'Failure redirect URL',
                    'class'                => 'large',
                    'description'          => 'Used when Restrict to employees is enabled. Enter a full URL (https://…) or a site-relative path (/page/). Same site, or any bellevuecollege.edu host.',
                    'validation_callback'  => array( $this, 'validate_failure_redirect_url_setting' ),
                ),
            ),
        );

        return $fields;
    }

    /**
     * Reject invalid Failure redirect URL values on form settings save.
     *
     * Empty is allowed. Otherwise require a site-relative path, or an http(s) URL
     * that wp_validate_redirect accepts (same site, or bellevuecollege.edu via
     * allow_bellevue_redirect_host). Matches the failure-time redirect check.
     *
     * @param object $field Settings field object.
     * @param mixed  $value Posted field value.
     * @return void
     */
    function validate_failure_redirect_url_setting( $field, $value ) {
        $url = trim( (string) $value );
        if ( $url === '' ) {
            return;
        }

        $is_site_relative = str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' );
        if ( ! $is_site_relative && ! wp_http_validate_url( $url ) ) {
            $field->set_error( 'Enter a full URL starting with http:// or https://, or a site-relative path starting with /.' );
            return;
        }

        if ( wp_validate_redirect( $url, false ) === false ) {
            $field->set_error( 'URL must be on this site or a bellevuecollege.edu host.' );
        }
    }

    /**
     * Whether the form has the employees-only form setting enabled.
     *
     * @param array $form Gravity Forms form object.
     * @return bool
     */
    protected function form_has_employees_only_setting( $form ) {
        return ! empty( rgar( $form, 'gfedfEmployeesOnly' ) );
    }

    /**
     * Whether Gravity Forms requires the user to be logged in for this form.
     *
     * Prefers GFCommon::form_requires_login() so the gform_require_login filter applies.
     *
     * @param array $form Gravity Forms form object.
     * @return bool
     */
    protected function form_requires_login( $form ) {
        if ( class_exists( 'GFCommon' ) && method_exists( 'GFCommon', 'form_requires_login' ) ) {
            return (bool) GFCommon::form_requires_login( $form );
        }

        return ! empty( rgar( $form, 'requireLogin' ) );
    }

    /**
     * Whether any embedded form on the page has the employees-only form setting.
     *
     * @param string $content Post content.
     * @return bool
     */
    protected function page_has_employee_only_form_setting( $content ) {
        if ( ! class_exists( 'GFAPI' ) ) {
            return false;
        }

        foreach ( $this->get_embedded_form_ids( $content ) as $form_id ) {
            $form = GFAPI::get_form( $form_id );
            if (
                ! empty( $form )
                && ! is_wp_error( $form )
                && $this->form_has_employees_only_setting( $form )
                && $this->form_requires_login( $form )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Failure redirect for the current page: form setting, then shortcode, then default.
     *
     * @param string $content Post content.
     * @return string
     */
    protected function get_page_failure_redirect_url( $content ) {
        if ( class_exists( 'GFAPI' ) ) {
            foreach ( $this->get_embedded_form_ids( $content ) as $form_id ) {
                $form = GFAPI::get_form( $form_id );
                if ( empty( $form ) || is_wp_error( $form ) || ! $this->form_has_employees_only_setting( $form ) ) {
                    continue;
                }

                $setting_url = trim( (string) rgar( $form, 'gfedfFailureRedirectUrl' ) );
                if ( $setting_url !== '' ) {
                    return $setting_url;
                }
            }
        }

        $legacy_url = $this->legacyShortcodeEmployeeRestriction->get_failure_redirect_url();
        if ( $legacy_url !== '' ) {
            return $legacy_url;
        }

        return GFEDF_Config::get_default_redirect_url();
    }

    // Add shortcode for redirect to login
    // allows attribute 'class' that will be used to style returned element
    function gfedf_login_redirect( $atts , $content = null ) {
        $redirect_url = wp_login_url( get_permalink() );

        $attrs = shortcode_atts( array( 'class' => '' ), $atts );

        $class_attr = "";
        $content_val = "Log in";
        if ( !empty( $attrs["class"] ) ){
            $class_attr = "class='" . esc_attr( $attrs["class"] ) . "'";
        }
        if ( !empty( $content ) ) {
            $content_val = esc_html( $content ); 
        }
        return "<a href='" . esc_url( $redirect_url ) . "' title='Log in' $class_attr>" . $content_val . "</a>";
    }

    ###########################################
    // Filter functions to pre-populate fields
    ###########################################
    // To use: add the string after gform_field_value_
    // Ex. bc_sid or bc_first_name
    // Add desired string to "Allow field to be populated automatically" field in advanced tab of the Gravity Forms Form Editor
    function populate_bc_sid( $value ) {
        debug_log ( "(= gform_field_value_bc_sid =) Setting SID..." );

        $bc_sid = '';
        if ( $this->studentdata->has_student_record() )
            $bc_sid = $this->studentdata->get_student_id();
        else {
            if ( $this->empdata != null )
                $bc_sid = $this->empdata->get_sid();
        }

        debug_log( "...'$bc_sid'" );
        return $bc_sid;
    }

    // First name
    function populate_bc_first_name( $value ) {
        debug_log ( "(= gform_field_value_bc_first_name =) Setting first name..." );

        $bc_first_name = '';
        if ( $this->studentdata->has_student_record() )
            $bc_first_name = $this->studentdata->get_first_name();
        else {
            if ( $this->empdata != null )
                $bc_first_name = $this->empdata->get_first_name();
        }

        debug_log( "...'$bc_first_name'" );
        return $bc_first_name;
    }

    // Last name
    function populate_bc_last_name( $value ) {
        debug_log ( "(= gform_field_value_bc_last_name =) Setting last name..." );

        $bc_last_name = '';
        if ( $this->studentdata->has_student_record() )
            $bc_last_name = $this->studentdata->get_last_name();
        else {
            if ( $this->empdata != null )
                $bc_last_name = $this->empdata->get_last_name();
        }

        debug_log( "...'$bc_last_name'" );
        return $bc_last_name;
    }

    // BC email
    function populate_bc_email( $value ) {
        debug_log ( "(= gform_field_value_bc_email =) Setting email..." );

        $bc_email = '';
        if ( $this->studentdata->has_student_record() )
            $bc_email = $this->studentdata->get_email();
        else {
            if ( $this->empdata != null )
                $bc_email = $this->empdata->get_email();
        }

        debug_log( "...'$bc_email'" );
        return $bc_email;
    }

    // Day phone
    function populate_bc_dayphone( $value ) {
        debug_log ( "(= gform_field_value_bc_dayphone =) Setting daytime phone..." );

        $bc_dayphone = '';
        if ( $this->studentdata->has_student_record() )
            $bc_dayphone = $this->studentdata->get_daytime_phone();
        else {
            if ( $this->empdata != null )
                $bc_dayphone = $this->empdata->get_phone();
        }

        debug_log( "...'$bc_dayphone'" );
        return $bc_dayphone;
    }

    // Evening phone
    function populate_bc_evephone( $value ) {
        debug_log ( "(= gform_field_value_bc_evephone =) Setting evening phone..." );

        $bc_evephone = $this->studentdata->get_evening_phone();

        debug_log( "...'$bc_evephone'" );
        return $bc_evephone;
    }

    /**
     * Whether the form uses any plugin external-data population parameters.
     *
     * @param array $form Gravity Forms form object.
     * @return bool
     */
    protected function form_uses_external_data_fields( $form ) {
        return ! empty( $this->get_external_data_inputs( $form ) );
    }

    /**
     * Map of Gravity Forms input IDs to this plugin's population parameter names.
     *
     * @param array $form Gravity Forms form object.
     * @return array<string, string> Input ID => parameter name (for example bc_sid).
     */
    protected function get_external_data_inputs( $form ) {
        $external_inputs = array();
        $fields = rgar( $form, 'fields' );
        if ( empty( $fields ) || ! is_array( $fields ) ) {
            return $external_inputs;
        }

        foreach ( $fields as $field ) {
            // Only check fields that are allowed to be populated dynamically
            if ( empty( $field->allowsPrepopulate ) ) {
                continue;
            }

            if ( ! empty( $field->inputName ) && in_array( $field->inputName, $this->externalDataParameters, true ) ) {
                $external_inputs[ (string) $field->id ] = $field->inputName;
            }

            if ( empty( $field->inputs ) || ! is_array( $field->inputs ) ) {
                continue;
            }

            foreach ( $field->inputs as $input ) {
                $input_name = rgar( $input, 'name' );
                if ( ! empty( $input_name ) && in_array( $input_name, $this->externalDataParameters, true ) ) {
                    $external_inputs[ (string) rgar( $input, 'id' ) ] = $input_name;
                }
            }
        }

        return $external_inputs;
    }

    /**
     * Whether post content embeds a Gravity Forms shortcode or block.
     *
     * @param string $content Post content.
     * @return bool
     */
    protected function content_has_gravity_form( $content ) {
        return has_shortcode( $content, 'gravityform' )
            || has_shortcode( $content, 'gravityforms' )
            || has_block( 'gravityforms/form', $content );
    }

    /**
     * Form IDs from a gravityforms/form block tree.
     *
     * @param array $blocks Parsed blocks from parse_blocks().
     * @return int[]
     */
    protected function find_gravity_forms_block_form_id( $blocks ) {
        $form_ids = array();

        foreach ( $blocks as $block ) {
            $block_name = isset( $block['blockName'] ) ? $block['blockName'] : '';
            if ( $block_name === 'gravityforms/form' && ! empty( $block['attrs']['formId'] ) ) {
                $form_ids[] = absint( $block['attrs']['formId'] );
            }

            if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
                $form_ids = array_merge(
                    $form_ids,
                    $this->find_gravity_forms_block_form_id( $block['innerBlocks'] )
                );
            }
        }

        return $form_ids;
    }

    /**
     * Resolve embedded Gravity Forms form IDs from shortcodes and blocks.
     *
     * @param string $content Post content.
     * @return int[]
     */
    protected function get_embedded_form_ids( $content ) {
        $form_ids = array();
        foreach ( $this->shortcode->get_shortcodes() as $attributes ) {
            $form_ids[] = $this->shortcode->get_form_id( $attributes );
        }

        if ( has_block( 'gravityforms/form', $content ) ) {
            $form_ids = array_merge(
                $form_ids,
                $this->find_gravity_forms_block_form_id( parse_blocks( $content ) )
            );
        }

        return array_unique( array_filter( $form_ids ) );
    }

    /**
     * Whether this page needs a Data API lookup for the current request.
     *
     * @param string $content Post content.
     * @return bool
     */
    protected function page_needs_external_data_lookup( $content ) {
        if ( $this->requiresEmployeeAccess ) {
            return true;
        }

        if ( ! class_exists( 'GFAPI' ) ) {
            return false;
        }

        foreach ( $this->get_embedded_form_ids( $content ) as $form_id ) {
            $form = GFAPI::get_form( $form_id );
            if ( ! empty( $form ) && ! is_wp_error( $form ) && $this->form_uses_external_data_fields( $form ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this form restricts access to employees.
     *
     * Only when Gravity Forms requires login (matches Form Settings help text).
     * Form setting first; shortcode allow="employees" remains as dual-read legacy.
     *
     * @param array $form Gravity Forms form object.
     * @return bool
     */
    protected function form_requires_employee_access( $form ) {
        if ( ! $this->form_requires_login( $form ) ) {
            return false;
        }

        if ( $this->form_has_employees_only_setting( $form ) ) {
            return true;
        }

        return $this->legacyShortcodeEmployeeRestriction->form_requires_employee_access( $form );
    }

    /**
     * Aggregate student/employee lookup results into a single status.
     *
     * @return string ok|not_found|unavailable
     */
    protected function aggregate_external_data_status() {
        $has_employee = $this->empdata && $this->empdata->is_employee();

        if ( $this->studentdata->has_student_record() || $has_employee ) {
            return self::STATUS_OK;
        }

        $employee_unavailable = $this->empdata && ! $this->empdata->is_lookup_available();
        if ( ! $this->studentdata->is_lookup_available() || $employee_unavailable ) {
            return DataApi::STATUS_UNAVAILABLE;
        }

        return DataApi::STATUS_NOT_FOUND;
    }

    /**
     * Human-readable message for the current blocking status.
     *
     * @return string
     */
    protected function get_external_data_error_message() {
        $service_desk_link = '<a href="https://www.bellevuecollege.edu/servicedesk">Bellevue College ITS Service Desk</a>';

        if ( $this->externalDataStatus === DataApi::STATUS_UNAVAILABLE ) {
            return "We are temporarily unable to load your information from college systems, so this form cannot be loaded. Please try again later. If the problem continues, contact the {$service_desk_link}.";
        }

        return "We could not find a matching student or employee record for your account, so this form cannot be loaded. If you believe this is an error, please contact the {$service_desk_link}.";
    }

    /**
     * Whether this form should be blocked for the current user.
     *
     * Loads college records when needed so the decision does not depend on earlier hooks.
     *
     * @param array $form                     Gravity Forms form object.
     * @param bool  $requires_employee_access Whether only employees may use this form.
     * @return bool
     */
    protected function should_block_external_data_form( $form, $requires_employee_access ) {
        if ( ! $requires_employee_access && ! $this->form_uses_external_data_fields( $form ) ) {
            return false;
        }

        // bc_* identity enforcement only applies when the form requires login.
        if ( ! $requires_employee_access && ! $this->form_requires_login( $form ) ) {
            return false;
        }

        if ( ! is_user_logged_in() ) {
            return true;
        }

        $this->load_external_data_for_current_user();

        if ( $requires_employee_access ) {
            return ! ( $this->empdata && $this->empdata->is_employee() );
        }

        return $this->externalDataStatus !== self::STATUS_OK;
    }

    /**
     * Replace form markup when external data is missing or unavailable.
     *
     * @param string $form_string Generated form HTML.
     * @param array  $form        Form object.
     * @return string
     */
    function maybe_block_form_display( $form_string, $form ) {
        // Viewing the form in wp-admin / block editor is not sensitive; submissions stay gated on the front end.
        // Block editor preview renders over REST, where is_admin() is false.
        if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return $form_string;
        }

        $requires_employee_access = $this->form_requires_employee_access( $form );

        // Logged-out visitors still see non-employee forms so the login prompt can show.
        if ( ! is_user_logged_in() && ! $requires_employee_access ) {
            return $form_string;
        }

        if ( ! $this->should_block_external_data_form( $form, $requires_employee_access ) ) {
            return $form_string;
        }

        // Reuse Gravity Forms validation styling for a familiar error presentation.
        if ( $requires_employee_access && $this->externalDataStatus !== DataApi::STATUS_UNAVAILABLE ) {
            $message = 'This form is available to Bellevue College employees only.';
        } else {
            $message = wp_kses(
                $this->get_external_data_error_message(),
                array( 'a' => array( 'href' => true ) )
            );
        }

        return "<div class='validation_error alert alert-danger'>" . $message . '</div>';
    }

    /**
     * Reject submissions when external data is missing or unavailable.
     *
     * @param array $validation_result Gravity Forms validation result.
     * @return array
     */
    function maybe_block_form_submission( $validation_result ) {
        $form = $validation_result['form'];

        $requires_employee_access = $this->form_requires_employee_access( $form );
        if ( ! $this->should_block_external_data_form( $form, $requires_employee_access ) ) {
            return $validation_result;
        }

        $validation_result['is_valid'] = false;

        // Standard Gravity Forms pattern: mark a field failed so the form-level error is shown.
        if ( ! empty( $form['fields'][0] ) ) {
            $form['fields'][0]->failed_validation  = true;
            if ( $requires_employee_access && $this->externalDataStatus !== DataApi::STATUS_UNAVAILABLE ) {
                $form['fields'][0]->validation_message = 'This form is available to Bellevue College employees only.';
            } else {
                $form['fields'][0]->validation_message = wp_kses(
                    $this->get_external_data_error_message(),
                    array( 'a' => array( 'href' => true ) )
                );
            }
        }

        $validation_result['form'] = $form;
        return $validation_result;
    }

    /**
     * Allow bellevuecollege.edu and its subdomains for wp_validate_redirect.
     *
     * @param string[] $hosts Allowed hosts.
     * @param string   $host  Host being redirected to.
     * @return string[]
     */
    public function allow_bellevue_redirect_host( $hosts, $host ) {
        if ( preg_match( '/(^|\.)bellevuecollege\.edu$/i', $host ) ) {
            $hosts[] = $host;
        }
        return $hosts;
    }

    /**
     * Add entry notes with the college record and SID/email mismatches after submit.
     *
     * Prefills stay editable; staff use the notes to compare posted values to the API record.
     *
     * @param array $entry Gravity Forms entry.
     * @param array $form  Gravity Forms form object.
     * @return void
     */
    function maybe_add_college_record_entry_notes( $entry, $form ) {
        if ( ! class_exists( 'GFAPI' ) || ! method_exists( 'GFAPI', 'add_note' ) ) {
            return;
        }

        $external_inputs = $this->get_external_data_inputs( $form );
        if ( empty( $external_inputs ) ) {
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        $this->load_external_data_for_current_user();
        if ( $this->externalDataStatus !== self::STATUS_OK ) {
            return;
        }

        $entry_id = absint( rgar( $entry, 'id' ) );
        if ( empty( $entry_id ) ) {
            return;
        }

        $college_sid = (string) $this->populate_bc_sid( '' );
        $college_email = (string) $this->populate_bc_email( '' );
        $college_first_name = (string) $this->populate_bc_first_name( '' );
        $college_last_name = (string) $this->populate_bc_last_name( '' );
        $college_dayphone = (string) $this->populate_bc_dayphone( '' );
        $college_evephone = (string) $this->populate_bc_evephone( '' );

        $snapshot = sprintf(
            "College record on file for signed-in user:\nSID: %s\nName: %s %s\nEmail: %s\nDay phone: %s\nEvening phone: %s",
            $college_sid,
            $college_first_name,
            $college_last_name,
            $college_email,
            $college_dayphone,
            $college_evephone
        );

        GFAPI::add_note( $entry_id, 0, 'GFEDF', $snapshot, 'gfedf', 'info' );

        $mismatches = array();
        foreach ( $external_inputs as $input_id => $parameter ) {
            if ( $parameter !== 'bc_sid' && $parameter !== 'bc_email' ) {
                continue;
            }

            $posted_value = trim( (string) rgar( $entry, $input_id ) );
            $college_value = $parameter === 'bc_sid' ? $college_sid : $college_email;

            if ( strcasecmp( $posted_value, trim( $college_value ) ) === 0 ) {
                continue;
            }

            $label = $parameter === 'bc_sid' ? 'SID' : 'Email';
            $mismatches[] = sprintf(
                "%s posted as \"%s\" but college record has \"%s\".",
                $label,
                $posted_value,
                $college_value
            );
        }

        if ( empty( $mismatches ) ) {
            return;
        }

        $mismatch_note = "Posted identity fields differ from the college record:\n" . implode( "\n", $mismatches );
        GFAPI::add_note( $entry_id, 0, 'GFEDF', $mismatch_note, 'gfedf', 'warning' );
    }

    /**
     * Look up the signed-in user's student and employee records once per user per request.
     *
     * @return void
     */
    protected function load_external_data_for_current_user() {
        $current_user = wp_get_current_user();
        $user_id = (int) $current_user->ID;
        if ( $this->externalDataUserId === $user_id ) {
            return;
        }

        $this->externalDataUserId = $user_id;
        $username = $current_user->user_login;
        //$username = 'student.test@bellevuecollege.edu'; // DEBUGGING ONLY -- TEST ACCOUNT USERNAME
        $student_only_domain = '@my.bellevuecollege.edu';
        $is_student_only_account = substr_compare(
            $username,
            $student_only_domain,
            -strlen( $student_only_domain ),
            strlen( $student_only_domain ),
            true
        ) === 0;
        // $is_student_only_account = true; // DEBUGGING ONLY — treat every login as student-only (skips employee lookup; use to test employee-only forms)
        // Always query students first; my.bellevuecollege.edu accounts are student-only.
        $this->studentdata = new StudentData( $username );

        $this->empdata = null;
        if ( ! $is_student_only_account ) {
            $this->empdata = new EmployeeData( $username );
        }

        $this->externalDataStatus = $this->aggregate_external_data_status();
        debug_log( "GFEDF :: aggregated external data status: " . $this->externalDataStatus );
    }

    /*******
    * Check if user authenticated, then gather data for user.
    * Also checks if 'allow' is set to restrict type of user and redirects as necessary
    * This function must be in 'wp' action so that global WP variables (i.e. $post) are available
    *******/
    function after_auth_action () {
        
        debug_log ( "(wp) GF External Data Fields plugin :: after_auth_action" );

        global $post;
        if ( empty( $post ) || empty( $post->post_content ) ) {
            return;
        }

        $content = $post->post_content;

        if ( ! $this->content_has_gravity_form( $content ) ) {
            return;
        }

        $this->shortcode->get_shortcode_from_content( $content );

        $this->legacyShortcodeEmployeeRestriction->apply_from_content( $content );
        $this->requiresEmployeeAccess = $this->page_has_employee_only_form_setting( $content )
            || $this->legacyShortcodeEmployeeRestriction->page_requires_employee_access();

        if ( ! is_user_logged_in() ) {
            return;
        }

        // Skip remote Data API calls when the page does not use this plugin's features.
        if ( ! $this->page_needs_external_data_lookup( $content ) ) {
            return;
        }

        $this->load_external_data_for_current_user();
        $isEmp = $this->empdata && $this->empdata->is_employee();

        /*
         * Limited access for employees (form setting and/or shortcode).
         * Redirect only when the lookup completed and the user is not an employee.
         * During an API outage, fail closed via maybe_block_* instead of redirecting.
         */
        if ( $this->requiresEmployeeAccess && ! $isEmp
            && $this->externalDataStatus !== DataApi::STATUS_UNAVAILABLE ) {
            $redirect_url = $this->get_page_failure_redirect_url( $content );
            if ( ! empty( $redirect_url ) ) {
                // Rejected hosts fall back to the site homepage.
                wp_redirect( wp_validate_redirect( $redirect_url, home_url( '/' ) ) );
                exit;
            }
        }
    }
}

if ( class_exists( 'GFEDF' ) ) {
    //instantiate class
    $gfedf_obj = new GFEDF();
}
