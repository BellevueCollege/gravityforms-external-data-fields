<?php
/**
 * Front-end request harness for the external-identity submission tests.
 *
 * WordPress and Gravity Forms are not bundled with this plugin. The functions
 * below follow the source that was read for the versions this harness targets:
 * WordPress 6.7.1 and Gravity Forms 2.4.20 (wp-premium/gravityforms tag 2.4.20).
 * Each step that changes a submitted value is kept, in the same order as that
 * source. The remote Data API is the only stand-in: HTTP responses are built
 * in the shape DataApi::get_url() parses.
 */

define( 'ABSPATH', '/tmp/gfedf-wordpress/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'GFEDF_DATA_API_URL', 'https://data-api.test/' );
define( 'GFEDF_DATA_API_CLIENT_ID', 'test-client-id' );
define( 'GFEDF_DATA_API_CLIENT_KEY', 'test-client-key' );

$GLOBALS['gfedf_hooks'] = array();
$GLOBALS['shortcode_tags'] = array();
$GLOBALS['gfedf_transients'] = array();
$GLOBALS['gfedf_options'] = array();
$GLOBALS['gfedf_current_user'] = null;
$GLOBALS['gfedf_http_directory'] = array(
	'students'  => array(),
	'employees' => array(),
);
$GLOBALS['gfedf_active_form'] = null;
$GLOBALS['gfedf_last_submission'] = null;
$GLOBALS['gfedf_sent_mail'] = array();

/**
 * @param string   $hook_name     Hook name.
 * @param callable $callback      Callback.
 * @param int      $priority      Priority.
 * @param int      $accepted_args Accepted argument count.
 * @return void
 */
function add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['gfedf_hooks'][ $hook_name ][ $priority ][] = array(
		'callback'      => $callback,
		'accepted_args' => $accepted_args,
	);
}

/**
 * @param string   $hook_name     Hook name.
 * @param callable $callback      Callback.
 * @param int      $priority      Priority.
 * @param int      $accepted_args Accepted argument count.
 * @return void
 */
function add_action( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
	add_filter( $hook_name, $callback, $priority, $accepted_args );
}

/**
 * @param string $hook_name Hook name.
 * @param mixed  $value     First argument, returned to the next callback.
 * @return mixed
 */
function apply_filters( $hook_name, $value ) {
	$args    = func_get_args();
	$current = $args;
	if ( empty( $GLOBALS['gfedf_hooks'][ $hook_name ] ) ) {
		return $value;
	}

	$priorities = $GLOBALS['gfedf_hooks'][ $hook_name ];
	ksort( $priorities );
	foreach ( $priorities as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$accepted    = (int) $callback['accepted_args'];
			$call_args   = array_slice( $current, 1, $accepted );
			$current[1]  = call_user_func_array( $callback['callback'], $call_args );
		}
	}

	return $current[1];
}

/**
 * @param string $hook_name Hook name.
 * @return void
 */
function do_action( $hook_name ) {
	$args = func_get_args();
	if ( empty( $GLOBALS['gfedf_hooks'][ $hook_name ] ) ) {
		return;
	}

	$priorities = $GLOBALS['gfedf_hooks'][ $hook_name ];
	ksort( $priorities );
	foreach ( $priorities as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$accepted  = (int) $callback['accepted_args'];
			$call_args = array_slice( $args, 1, $accepted );
			call_user_func_array( $callback['callback'], $call_args );
		}
	}
}

/**
 * @param string $tag      Shortcode name.
 * @param mixed  $callback Callback.
 * @return void
 */
function add_shortcode( $tag, $callback ) {
	$GLOBALS['shortcode_tags'][ $tag ] = $callback;
}

/**
 * @param string $tag Shortcode name.
 * @return bool
 */
function shortcode_exists( $tag ) {
	return array_key_exists( $tag, $GLOBALS['shortcode_tags'] );
}

/**
 * WordPress 6.7.1 wp-includes/shortcodes.php get_shortcode_regex().
 *
 * @param array|null $tag_names Tag names.
 * @return string
 */
function get_shortcode_regex( $tag_names = null ) {
	if ( empty( $tag_names ) ) {
		$tag_names = array_keys( $GLOBALS['shortcode_tags'] );
	}
	$tag_regexp = implode( '|', array_map( 'preg_quote', $tag_names ) );

	return '\\['
		. '(\\[?)'
		. "($tag_regexp)"
		. '(?![\\w-])'
		. '('
		. '[^\\]\\/]*'
		. '(?:'
		. '\\/(?!\\])'
		. '[^\\]\\/]*'
		. ')*?'
		. ')'
		. '(?:'
		. '(\\/)'
		. '\\]'
		. '|'
		. '\\]'
		. '(?:'
		. '('
		. '[^\\[]*+'
		. '(?:'
		. '\\[(?!\\/\\2\\])'
		. '[^\\[]*+'
		. ')*+'
		. ')'
		. '\\[\\/\\2\\]'
		. ')?'
		. ')'
		. '(\\]?)';
}

/**
 * WordPress 6.7.1 wp-includes/shortcodes.php has_shortcode().
 *
 * @param string $content Post content.
 * @param string $tag     Shortcode tag.
 * @return bool
 */
function has_shortcode( $content, $tag ) {
	if ( ! str_contains( $content, '[' ) ) {
		return false;
	}

	if ( ! shortcode_exists( $tag ) ) {
		return false;
	}

	preg_match_all( '/' . get_shortcode_regex() . '/', $content, $matches, PREG_SET_ORDER );
	if ( empty( $matches ) ) {
		return false;
	}

	foreach ( $matches as $shortcode ) {
		if ( $tag === $shortcode[2] ) {
			return true;
		}
		if ( ! empty( $shortcode[5] ) && has_shortcode( $shortcode[5], $tag ) ) {
			return true;
		}
	}

	return false;
}

/**
 * @param string $block_name Block name.
 * @param mixed  $content    Post content.
 * @return bool
 */
function has_block( $block_name, $content = null ) {
	return is_string( $content ) && str_contains( $content, '<!-- wp:' . $block_name );
}

/**
 * @return bool
 */
function is_admin() {
	return false;
}

/**
 * @param string $file Plugin file.
 * @return string
 */
function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

/**
 * @param mixed $value Value that might be a WP_Error.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * @param mixed $value Integer-like value.
 * @return int
 */
function absint( $value ) {
	return abs( (int) $value );
}

/**
 * WordPress 6.7.1 wp-includes/http.php wp_remote_retrieve_response_code().
 *
 * @param array|WP_Error $response HTTP response.
 * @return int|string
 */
function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['response'] ) || ! is_array( $response['response'] ) ) {
		return '';
	}

	return $response['response']['code'];
}

/**
 * WordPress 6.7.1 wp-includes/http.php wp_remote_retrieve_body().
 *
 * @param array|WP_Error $response HTTP response.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['body'] ) ) {
		return '';
	}

	return $response['body'];
}

/**
 * @param string $scheme Salt scheme.
 * @return string
 */
function wp_salt( $scheme = 'auth' ) {
	return 'test-salt-' . $scheme;
}

/**
 * WordPress 6.7.1 wp-includes/pluggable.php wp_hash().
 *
 * @param string $data   Data to hash.
 * @param string $scheme Salt scheme.
 * @return string
 */
function wp_hash( $data, $scheme = 'auth' ) {
	return hash_hmac( 'md5', $data, wp_salt( $scheme ) );
}

/**
 * @return string
 */
function wp_get_session_token() {
	return 'test-session-token';
}

/**
 * WordPress 6.7.1 wp-includes/pluggable.php wp_nonce_tick().
 *
 * @param int|string $action Nonce action.
 * @return float
 */
function wp_nonce_tick( $action = -1 ) {
	$nonce_life = apply_filters( 'nonce_life', DAY_IN_SECONDS, $action );

	return ceil( time() / ( $nonce_life / 2 ) );
}

/**
 * @return object|null
 */
function wp_get_current_user() {
	return $GLOBALS['gfedf_current_user'];
}

/**
 * @return bool
 */
function is_user_logged_in() {
	$user = wp_get_current_user();

	return is_object( $user ) && ! empty( $user->ID );
}

/**
 * WordPress 6.7.1 wp-includes/pluggable.php wp_verify_nonce().
 * The hash covers tick, action, user id, and session token. It does not cover other POST fields.
 *
 * @param string     $nonce  Posted nonce.
 * @param int|string $action Nonce action.
 * @return int|false
 */
function wp_verify_nonce( $nonce, $action = -1 ) {
	$nonce = (string) $nonce;
	$user  = wp_get_current_user();
	$uid   = (int) $user->ID;
	if ( ! $uid ) {
		$uid = apply_filters( 'nonce_user_logged_out', $uid, $action );
	}

	if ( '' === $nonce ) {
		return false;
	}

	$token = wp_get_session_token();
	$tick  = wp_nonce_tick( $action );

	$expected = substr( wp_hash( $tick . '|' . $action . '|' . $uid . '|' . $token, 'nonce' ), -12, 10 );
	if ( hash_equals( $expected, $nonce ) ) {
		return 1;
	}

	$expected = substr( wp_hash( ( $tick - 1 ) . '|' . $action . '|' . $uid . '|' . $token, 'nonce' ), -12, 10 );
	if ( hash_equals( $expected, $nonce ) ) {
		return 2;
	}

	return false;
}

/**
 * WordPress 6.7.1 wp-includes/pluggable.php wp_create_nonce().
 *
 * @param int|string $action Nonce action.
 * @return string
 */
function wp_create_nonce( $action = -1 ) {
	$user  = wp_get_current_user();
	$uid   = (int) $user->ID;
	if ( ! $uid ) {
		$uid = apply_filters( 'nonce_user_logged_out', $uid, $action );
	}

	$token = wp_get_session_token();
	$tick  = wp_nonce_tick( $action );

	return substr( wp_hash( $tick . '|' . $action . '|' . $uid . '|' . $token, 'nonce' ), -12, 10 );
}

/**
 * WordPress 6.7.1 wp-includes/pluggable.php check_admin_referer().
 *
 * @param int|string $action    Nonce action.
 * @param string     $query_arg Request key that carries the nonce.
 * @return int|false
 */
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$result = isset( $_REQUEST[ $query_arg ] ) ? wp_verify_nonce( wp_unslash( $_REQUEST[ $query_arg ] ), $action ) : false;
	do_action( 'check_admin_referer', $action, $result );

	if ( ! $result ) {
		throw new RuntimeException( 'Gravity Forms submit nonce was rejected.' );
	}

	return $result;
}

/**
 * @param string $key     Transient key.
 * @param mixed  $value   Value.
 * @param int    $expires TTL, unused by the harness.
 * @return bool
 */
function set_transient( $key, $value, $expires ) {
	$GLOBALS['gfedf_transients'][ $key ] = $value;
	unset( $expires );

	return true;
}

/**
 * @param string $key Transient key.
 * @return mixed
 */
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['gfedf_transients'] ) ? $GLOBALS['gfedf_transients'][ $key ] : false;
}

/**
 * @param string $key Option name.
 * @return void
 */
function delete_option( $key ) {
	unset( $GLOBALS['gfedf_options'][ $key ] );
}

/**
 * @param string $url  Request URL.
 * @param array  $args Request arguments.
 * @return array
 */
function wp_remote_post( $url, $args = array() ) {
	return gfedf_http_response( 'POST', $url, $args );
}

/**
 * @param string $url  Request URL.
 * @param array  $args Request arguments.
 * @return array
 */
function wp_remote_get( $url, $args = array() ) {
	return gfedf_http_response( 'GET', $url, $args );
}

/**
 * @param mixed $value Value.
 * @return mixed
 */
function stripslashes_deep( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'stripslashes_deep', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * @param string $value Raw request value.
 * @return string
 */
function wp_unslash( $value ) {
	return stripslashes_deep( $value );
}

/**
 * @param string $text Text.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * @param string $text Text.
 * @return string
 */
function esc_attr( $text ) {
	return esc_html( $text );
}

/**
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	return (string) $url;
}

/**
 * @param string $url Redirect target.
 * @return void
 */
function wp_safe_redirect( $url ) {
	$GLOBALS['gfedf_redirect'] = $url;
}

/**
 * Gravity Forms 2.4.20 gravityforms.php rgpost().
 *
 * @param string $name            Posted key.
 * @param bool   $do_stripslashes Whether to unslash.
 * @return mixed
 */
function rgpost( $name, $do_stripslashes = true ) {
	if ( isset( $_POST[ $name ] ) ) {
		return $do_stripslashes ? stripslashes_deep( $_POST[ $name ] ) : $_POST[ $name ];
	}

	return '';
}

/**
 * Gravity Forms 2.4.20 gravityforms.php rgget().
 *
 * @param string     $name  Key.
 * @param array|null $array Source array. Defaults to $_GET.
 * @return mixed
 */
function rgget( $name, $array = null ) {
	if ( ! isset( $array ) ) {
		$array = $_GET;
	}

	if ( ! is_array( $array ) ) {
		return '';
	}

	return isset( $array[ $name ] ) ? $array[ $name ] : '';
}

/**
 * Gravity Forms 2.4.20 gravityforms.php rgar().
 *
 * @param array|ArrayAccess $array   Source.
 * @param string|int        $prop    Key.
 * @param mixed             $default Default when missing or empty.
 * @return mixed
 */
function rgar( $array, $prop, $default = null ) {
	if ( ! is_array( $array ) && ! ( is_object( $array ) && $array instanceof ArrayAccess ) ) {
		return $default;
	}

	$value = isset( $array[ $prop ] ) ? $array[ $prop ] : '';

	return empty( $value ) && null !== $default ? $default : $value;
}

/**
 * Gravity Forms 2.4.20 gravityforms.php rgblank().
 *
 * @param mixed $text Value.
 * @return bool
 */
function rgblank( $text ) {
	return empty( $text ) && ! is_array( $text ) && strval( $text ) != '0';
}

/**
 * Gravity Forms 2.4.20 gravityforms.php gf_apply_filters().
 *
 * @param string|array $filter Filter name, or array( name, modifier... ).
 * @param mixed        $value  Value being filtered.
 * @return mixed
 */
function gf_apply_filters( $filter, $value ) {
	$args = func_get_args();

	if ( is_array( $filter ) ) {
		$modifiers = array_splice( $filter, 1, count( $filter ) );
		$filter    = $filter[0];
		$args      = array_slice( $args, 2 );
	} else {
		$modifiers = ! is_array( $value ) ? array( $value ) : $value;
		$value     = $args[2];
		$args      = array_slice( $args, 3 );
	}

	array_unshift( $modifiers, '' );
	$args = array_pad( $args, 10, null );

	foreach ( $modifiers as $modifier ) {
		$modifier = rgblank( $modifier ) ? '' : sprintf( '_%s', $modifier );
		$filter  .= $modifier;
		$value    = apply_filters( $filter, $value, $args[0], $args[1], $args[2], $args[3], $args[4], $args[5], $args[6], $args[7], $args[8], $args[9] );
	}

	return $value;
}

/**
 * Gravity Forms 2.4.20 gravityforms.php gf_do_action().
 *
 * @param string|array $action Action name, or array( name, modifier... ).
 * @return void
 */
function gf_do_action( $action ) {
	$args = func_get_args();

	if ( is_array( $action ) ) {
		$modifiers = array_splice( $action, 1, count( $action ) );
		$action    = $action[0];
		$args      = array_slice( $args, 1 );
	} else {
		$modifiers = ! is_array( $args[1] ) ? array( $args[1] ) : $args[1];
		$args      = array_slice( $args, 2 );
	}

	array_unshift( $modifiers, '' );
	$args = array_pad( $args, 10, null );

	foreach ( $modifiers as $modifier ) {
		$modifier = rgblank( $modifier ) ? '' : sprintf( '_%s', $modifier );
		$action  .= $modifier;
		do_action( $action, $args[0], $args[1], $args[2], $args[3], $args[4], $args[5], $args[6], $args[7], $args[8], $args[9] );
	}
}

/**
 * Minimal field used by the submission path. Methods follow GF_Field in
 * Gravity Forms 2.4.20 includes/fields/class-gf-field.php.
 */
class GfedfHarnessField {

	/** @var int */
	public $id;

	/** @var int */
	public $formId;

	/** @var string */
	public $type = 'text';

	/** @var string */
	public $inputName = '';

	/** @var bool */
	public $allowsPrepopulate = true;

	/** @var string */
	public $visibility = 'visible';

	/** @var array|null */
	public $inputs = null;

	/** @var string */
	public $inputType = '';

	/** @var mixed */
	public $conditionalLogic = null;

	/** @var int */
	public $pageNumber = 1;

	/** @var bool */
	public $displayOnly = false;

	/** @var bool */
	public $enableCopyValuesOption = false;

	/** @var bool */
	public $enablePrice = false;

	/** @var bool */
	public $isRequired = false;

	/** @var bool */
	public $failed_validation = false;

	/** @var string */
	public $validation_message = '';

	/** @var string */
	public $defaultValue = '';

	/**
	 * @param int    $id         Field id.
	 * @param int    $form_id    Form id.
	 * @param string $input_name Dynamic population parameter.
	 * @param string $visibility visible, hidden, or administrative.
	 */
	public function __construct( $id, $form_id, $input_name, $visibility = 'visible' ) {
		$this->id         = $id;
		$this->formId     = $form_id;
		$this->inputName  = $input_name;
		$this->visibility = $visibility;
	}

	/**
	 * @return array|null
	 */
	public function get_entry_inputs() {
		return $this->inputs;
	}

	/**
	 * @return string
	 */
	public function get_input_type() {
		return '' === $this->inputType ? $this->type : $this->inputType;
	}

	/**
	 * @return bool
	 */
	public function is_administrative() {
		return 'administrative' === $this->visibility;
	}

	/**
	 * @return bool
	 */
	public function allow_html() {
		return false;
	}

	/**
	 * @param int|null $form_id Form id.
	 * @return bool
	 */
	public function get_allowable_tags( $form_id = null ) {
		return apply_filters( 'gform_allowable_tags', $this->allow_html(), $this, absint( $form_id ) );
	}

	/**
	 * class-gf-field.php sanitize_entry_value(). HTML is not allowed, so the value is kept.
	 *
	 * @param string $value   Submitted value.
	 * @param int    $form_id Form id.
	 * @return string
	 */
	public function sanitize_entry_value( $value, $form_id ) {
		if ( is_array( $value ) ) {
			return '';
		}

		$allowable_tags = $this->get_allowable_tags( $form_id );
		if ( false === $allowable_tags ) {
			return $value;
		}

		return $value;
	}

	/**
	 * class-gf-field.php get_value_save_entry().
	 *
	 * @param string $value      Posted value.
	 * @param array  $form       Form.
	 * @param string $input_name Input name.
	 * @param int    $lead_id    Entry id.
	 * @param array  $lead       Entry.
	 * @return string
	 */
	public function get_value_save_entry( $value, $form, $input_name, $lead_id, $lead ) {
		unset( $input_name, $lead_id, $lead );
		if ( rgblank( $value ) ) {
			return '';
		}

		return $this->sanitize_entry_value( $value, $form['id'] );
	}

	/**
	 * class-gf-field.php get_input_value_submission().
	 * A posted submission reads $_POST and does not apply gform_field_value_*.
	 *
	 * @param string $standard_name            POST key.
	 * @param string $custom_name              Dynamic population parameter.
	 * @param array  $field_values             Supplied population values.
	 * @param bool   $get_from_post_global_var Whether to read $_POST.
	 * @return string|null
	 */
	public function get_input_value_submission( $standard_name, $custom_name = '', $field_values = array(), $get_from_post_global_var = true ) {
		$form_id = $this->formId;
		if ( ! empty( $_POST[ 'is_submit_' . $form_id ] ) && $get_from_post_global_var ) {
			$value = rgpost( $standard_name );

			return gfedf_gf_maybe_trim_input( $value, $form_id, $this );
		}

		if ( $this->allowsPrepopulate ) {
			return gfedf_gf_get_parameter_value( $custom_name, $field_values, $this );
		}

		return null;
	}

	/**
	 * class-gf-field.php get_value_submission().
	 *
	 * @param array $field_values             Population values.
	 * @param bool  $get_from_post_global_var Whether to read $_POST.
	 * @return string|null
	 */
	public function get_value_submission( $field_values, $get_from_post_global_var = true ) {
		return $this->get_input_value_submission(
			'input_' . $this->id,
			$this->inputName,
			$field_values,
			$get_from_post_global_var
		);
	}

	/**
	 * class-gf-field.php get_value_merge_tag() for a non-HTML notification.
	 *
	 * @param string $value    Field value.
	 * @param string $input_id Input id.
	 * @param array  $entry    Entry.
	 * @param array  $form     Form.
	 * @param string $modifier Merge-tag modifier.
	 * @param string $raw_value Raw value.
	 * @param bool   $url_encode Unused.
	 * @param bool   $esc_html Unused.
	 * @param string $format   html or text.
	 * @param bool   $nl2br    Unused for text.
	 * @return string
	 */
	public function get_value_merge_tag( $value, $input_id, $entry, $form, $modifier, $raw_value, $url_encode, $esc_html, $format, $nl2br ) {
		unset( $input_id, $entry, $form, $modifier, $raw_value, $url_encode, $esc_html, $nl2br );
		if ( 'html' === $format ) {
			return esc_html( $value );
		}

		return $value;
	}
}

/**
 * @param string               $value   Input value.
 * @param int                  $form_id Form id.
 * @param GfedfHarnessField    $field   Field.
 * @return string
 */
function gfedf_gf_maybe_trim_input( $value, $form_id, $field ) {
	$trim_value = apply_filters( 'gform_trim_input_value', true, $form_id, $field );
	if ( $trim_value && is_string( $value ) ) {
		return trim( $value );
	}

	return $value;
}

/**
 * Gravity Forms 2.4.20 forms_model.php get_parameter_value(), without list-field parsing.
 * Dynamic population filters run here. Submission save does not call this when is_submit is set.
 *
 * @param string            $name         Parameter name.
 * @param array             $field_values Supplied values.
 * @param GfedfHarnessField $field        Field.
 * @return mixed
 */
function gfedf_gf_get_parameter_value( $name, $field_values, $field ) {
	$value = stripslashes_deep( rgget( $name ) );
	if ( rgblank( $value ) ) {
		$value = rgget( $name, $field_values );
	}

	return gf_apply_filters( array( 'gform_field_value', $name ), $value, $field, $name );
}

/**
 * form_display.php text-field prepopulation used while rendering, after the wp action.
 *
 * @param GfedfHarnessField $field Field.
 * @return mixed
 */
function gfedf_displayed_population_value( $field ) {
	if ( ! $field->allowsPrepopulate ) {
		return '';
	}

	return gfedf_gf_get_parameter_value( $field->inputName, array(), $field );
}

/**
 * forms_model.php is_field_hidden() for a field with no conditional logic and no section.
 *
 * @param array             $form   Form.
 * @param GfedfHarnessField $field  Field.
 * @param array             $field_values Population values.
 * @return bool
 */
function gfedf_gf_is_field_hidden( $form, $field, $field_values ) {
	unset( $form, $field_values );
	if ( empty( $field ) || empty( $field->conditionalLogic ) ) {
		return false;
	}

	return false;
}

/**
 * form_display.php is_field_validation_supported().
 * Administrative and hidden fields skip field validation. They are still saved from POST.
 *
 * @param GfedfHarnessField $field Field.
 * @return bool
 */
function gfedf_gf_is_field_validation_supported( $field ) {
	$is_valid_type = ! in_array( $field->type, array( 'html', 'page', 'section' ), true );
	if ( ! $is_valid_type ) {
		return false;
	}

	return ! ( $field->is_administrative() || 'hidden' === $field->visibility );
}

/**
 * form_display.php failed_state_validation(). Dynamic population disables state validation.
 *
 * @param GfedfHarnessField $field Field.
 * @return bool
 */
function gfedf_gf_failed_state_validation( $field ) {
	if ( $field->allowsPrepopulate ) {
		return false;
	}

	return false;
}

/**
 * forms_model.php save_input() plus queue_batch_field_operation() for a single text input.
 * The value written to the entry is the POST value after gform_save_field_value.
 *
 * @param array             $form  Form.
 * @param GfedfHarnessField $field Field.
 * @param array             $entry Entry being built.
 * @return void
 */
function gfedf_gf_save_input( $form, $field, &$entry ) {
	if ( $field->displayOnly || 'honeypot' === $field->type ) {
		return;
	}

	if ( gfedf_gf_is_field_hidden( $form, $field, array() ) ) {
		return;
	}

	$input_id   = $field->id;
	$input_name = 'input_' . str_replace( '.', '_', (string) $input_id );
	$value      = rgpost( $input_name );
	$value      = gfedf_gf_maybe_trim_input( $value, $form['id'], $field );

	$is_admin = false;
	if ( empty( $value ) && $field->is_administrative() && ! $is_admin ) {
		$value = $field->defaultValue;
	}

	$value = $field->get_value_save_entry( $value, $form, $input_name, rgar( $entry, 'id' ), $entry );

	$value = apply_filters( 'gform_save_field_value', $value, $entry, $field, $form, $input_id );
	$value = apply_filters( "gform_save_field_value_{$form['id']}", $value, $entry, $field, $form, $input_id );
	$value = apply_filters( "gform_save_field_value_{$form['id']}_{$field->id}", $value, $entry, $field, $form, $input_id );

	if ( is_array( $value ) ) {
		return;
	}

	$entry[ (string) $input_id ] = $value;
}

/**
 * common.php replace_variables() field-merge-tag step, then get_value_merge_tag().
 * Notification text uses the entry value, not the dynamic-population filter.
 *
 * @param string $text   Message.
 * @param array  $form   Form.
 * @param array  $lead   Entry.
 * @param string $format html or text.
 * @return string
 */
function gfedf_gf_replace_field_merge_tags( $text, $form, $lead, $format ) {
	$lead = apply_filters( 'gform_merge_tag_data', array( 'entry' => $lead ), $text, $form, $lead );
	$lead = $lead['entry'];
	$text = apply_filters( 'gform_pre_replace_merge_tags', $text, $form, $lead, false, false, false, $format );

	if ( false === strpos( $text, '{' ) ) {
		return $text;
	}

	preg_match_all( '/{[^{]*?:(\d+(\.\d+)?)(:(.*?))?}/mi', $text, $matches, PREG_SET_ORDER );
	foreach ( $matches as $match ) {
		$input_id = $match[1];
		$field    = gfedf_gf_get_field( $form, $input_id );
		if ( ! $field ) {
			continue;
		}

		$value     = isset( $lead[ (string) $field->id ] ) ? $lead[ (string) $field->id ] : '';
		$value     = apply_filters( 'gform_get_field_value', $value, $lead, $field );
		$raw_value = $value;
		$value     = $field->get_value_merge_tag( $value, $input_id, $lead, $form, '', $raw_value, false, false, $format, false );
		$value     = apply_filters( 'gform_merge_tag_filter', $value, $input_id, '', $field, $raw_value, $format );
		if ( false === $value ) {
			$value = '';
		}
		$text = str_replace( $match[0], (string) $value, $text );
	}

	return $text;
}

/**
 * @param array      $form     Form.
 * @param string|int $field_id Field id.
 * @return GfedfHarnessField|null
 */
function gfedf_gf_get_field( $form, $field_id ) {
	foreach ( $form['fields'] as $field ) {
		if ( (string) $field->id === (string) $field_id ) {
			return $field;
		}
	}

	return null;
}

/**
 * includes/api.php GFAPI::send_notifications() and common.php send_notification()
 * through the message replacement. Mail is recorded instead of delivered.
 *
 * @param array $form  Form.
 * @param array $entry Entry after gform_entry_post_save.
 * @return void
 */
function gfedf_gf_send_form_submission_notifications( $form, $entry ) {
	if ( rgblank( rgar( $form, 'notifications' ) ) || ! is_array( $form['notifications'] ) ) {
		return;
	}

	foreach ( $form['notifications'] as $notification_id => $notification ) {
		if ( rgar( $notification, 'event' ) != 'form_submission' ) {
			continue;
		}

		if ( gf_apply_filters( array( 'gform_disable_notification', $form['id'] ), false, $notification, $form, $entry, array() ) ) {
			continue;
		}

		if ( isset( $notification['isActive'] ) && ! $notification['isActive'] ) {
			continue;
		}

		$notification = gf_apply_filters( array( 'gform_notification', $form['id'] ), $notification, $form, $entry );
		$format       = rgblank( rgar( $notification, 'message_format' ) ) ? 'html' : rgar( $notification, 'message_format' );
		$message      = gfedf_gf_replace_field_merge_tags( rgar( $notification, 'message' ), $form, $entry, $format );

		$GLOBALS['gfedf_sent_mail'][] = array(
			'id'      => $notification_id,
			'to'      => rgar( $notification, 'to' ),
			'message' => $message,
			'entry'   => $entry,
		);
	}
}

/**
 * Gravity Forms 2.4.20 form_display.php process_form(), limited to a one-page
 * logged-in submission. Hook order matches gravityforms.php: the processor is
 * registered on wp at priority 9, before this plugin's lookup on wp at priority 10.
 *
 * @return void
 */
function gfedf_gf_maybe_process_form() {
	if ( empty( $_POST['gform_submit'] ) ) {
		return;
	}

	$form_id = absint( $_POST['gform_submit'] );
	if ( 0 === $form_id || rgpost( 'is_submit_' . $form_id ) !== '1' ) {
		return;
	}

	$form_row = gfedf_gf_form_row( $form_id );
	if ( ! $form_row || ! $form_row->is_active || $form_row->is_trash ) {
		return;
	}

	$form = GFAPI::get_form( $form_id );
	if ( empty( $form ) ) {
		return;
	}

	$filtered_form = gf_apply_filters( array( 'gform_pre_process', $form['id'] ), $form );
	if ( null !== $filtered_form ) {
		$form = $filtered_form;
	}

	if ( empty( $form['is_active'] ) || ! empty( $form['is_trash'] ) ) {
		return;
	}

	$require_login = gf_apply_filters( array( 'gform_require_login', $form['id'] ), rgar( $form, 'requireLogin' ), $form );
	if ( $require_login ) {
		if ( ! is_user_logged_in() ) {
			$GLOBALS['gfedf_last_submission'] = gfedf_submission_result( false, null, array() );
			return;
		}

		check_admin_referer( 'gform_submit_' . $form_id, '_gform_submit_nonce_' . $form_id );
	}

	$is_valid = gfedf_gf_validate( $form );
	if ( ! $is_valid ) {
		$GLOBALS['gfedf_last_submission'] = gfedf_submission_result( false, null, array() );
		return;
	}

	gf_do_action( array( 'gform_pre_submission', $form['id'] ), $form );
	$form = gf_apply_filters( array( 'gform_pre_submission_filter', $form['id'] ), $form );

	$entry = array(
		'id'      => '1',
		'form_id' => (string) $form['id'],
		'status'  => 'active',
	);
	foreach ( $form['fields'] as $field ) {
		gfedf_gf_save_input( $form, $field, $entry );
	}

	do_action( 'gform_entry_created', $entry, $form );
	$entry = gf_apply_filters( array( 'gform_entry_post_save', $form['id'] ), $entry, $form );

	gfedf_gf_send_form_submission_notifications( $form, $entry );

	$GLOBALS['gfedf_last_submission'] = gfedf_submission_result( true, $entry, $GLOBALS['gfedf_sent_mail'] );
}

/**
 * form_display.php validate(), without schedule, entry-limit, or upgrade checks.
 *
 * @param array $form Form.
 * @return bool
 */
function gfedf_gf_validate( &$form ) {
	$form = gf_apply_filters( array( 'gform_pre_validation', $form['id'] ), $form );

	if ( empty( $_POST[ 'is_submit_' . $form['id'] ] ) ) {
		return false;
	}

	$is_valid = true;
	foreach ( $form['fields'] as $field ) {
		if ( ! gfedf_gf_is_field_validation_supported( $field ) ) {
			continue;
		}

		if ( gfedf_gf_is_field_hidden( $form, $field, array() ) ) {
			continue;
		}

		$value = $field->get_value_submission( array() );
		if ( gfedf_gf_failed_state_validation( $field ) ) {
			$field->failed_validation = true;
			$is_valid                 = false;
			continue;
		}

		$custom = gf_apply_filters(
			array( 'gform_field_validation', $form['id'], $field->id ),
			array(
				'is_valid' => $field->failed_validation ? false : true,
				'message'  => $field->validation_message,
			),
			$value,
			$form,
			$field
		);
		$field->failed_validation = rgar( $custom, 'is_valid' ) ? false : true;
		if ( $field->failed_validation ) {
			$is_valid = false;
		}
	}

	$validation_result = gf_apply_filters(
		array( 'gform_validation', $form['id'] ),
		array(
			'is_valid'               => $is_valid,
			'form'                   => $form,
			'failed_validation_page' => 1,
		)
	);
	$is_valid = $validation_result['is_valid'];
	$form     = $validation_result['form'];

	return (bool) $is_valid;
}

/**
 * @param int $form_id Form id.
 * @return object|null
 */
function gfedf_gf_form_row( $form_id ) {
	$form = GFAPI::get_form( $form_id );
	if ( empty( $form ) ) {
		return null;
	}

	$row            = new stdClass();
	$row->is_active = ! empty( $form['is_active'] );
	$row->is_trash  = ! empty( $form['is_trash'] );

	return $row;
}

/**
 * @param bool       $saved         Whether an entry was saved.
 * @param array|null $entry         Saved entry, including values after gform_entry_post_save.
 * @param array      $notifications Messages that would be emailed.
 * @return array
 */
function gfedf_submission_result( $saved, $entry, $notifications ) {
	return array(
		'saved'         => $saved,
		'entry'         => $entry,
		'notifications' => $notifications,
	);
}

/**
 * HTTP stand-in. Response shape matches what DataApi::get_url() reads.
 *
 * @param string $method GET or POST.
 * @param string $url    URL.
 * @param array  $args   Request args.
 * @return array
 */
function gfedf_http_response( $method, $url, $args ) {
	unset( $args );
	if ( 'POST' === $method && str_contains( $url, 'auth/login' ) ) {
		return gfedf_http_json(
			200,
			array( 'access_token' => 'placeholder-token' )
		);
	}

	$path = (string) parse_url( $url, PHP_URL_PATH );
	if ( preg_match( '#/(student|employee)/([^/]+)$#', $path, $matches ) ) {
		$kind     = 'student' === $matches[1] ? 'students' : 'employees';
		$username = rawurldecode( $matches[2] );
		$record   = isset( $GLOBALS['gfedf_http_directory'][ $kind ][ $username ] )
			? $GLOBALS['gfedf_http_directory'][ $kind ][ $username ]
			: null;

		if ( null === $record ) {
			return gfedf_http_json( 404, array() );
		}

		return gfedf_http_json( 200, array( 'data' => $record ) );
	}

	return gfedf_http_json( 404, array() );
}

/**
 * @param int   $code HTTP status.
 * @param array $body JSON body.
 * @return array
 */
function gfedf_http_json( $code, $body ) {
	return array(
		'body'     => json_encode( $body ),
		'response' => array(
			'code'    => $code,
			'message' => 'OK',
		),
	);
}

/**
 * Error type used by is_wp_error().
 */
class WP_Error {
	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	/**
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}
}

/**
 * Form API used by the plugin and by submission processing.
 */
class GFAPI {
	/**
	 * @param int $form_id Form id.
	 * @return array|null
	 */
	public static function get_form( $form_id ) {
		$form = $GLOBALS['gfedf_active_form'];
		if ( empty( $form ) || (int) $form['id'] !== (int) $form_id ) {
			return null;
		}

		return $form;
	}
}

// Gravity Forms registers these shortcodes on init (gravityforms.php GFForms::init).
add_action(
	'init',
	function () {
		add_shortcode( 'gravityform', '__return_empty_string' );
		add_shortcode( 'gravityforms', '__return_empty_string' );
	}
);

// gravityforms.php registers submission handling on wp before this plugin's lookup.
add_action( 'wp', 'gfedf_gf_maybe_process_form', 9 );

/**
 * @param string $value Unused.
 * @return string
 */
function __return_empty_string( $value = '' ) {
	unset( $value );
	return '';
}

require_once dirname( __DIR__, 2 ) . '/gravityforms-external-data-fields.php';

/**
 * Each HTTP request constructs a new plugin object. Reset the lookup state the constructor starts with.
 *
 * @return void
 */
function gfedf_reset_request_state() {
	global $gfedf_obj;

	$reflection = new ReflectionClass( $gfedf_obj );
	$properties = array(
		'studentdata'            => new StudentData(),
		'empdata'                => null,
		'externalDataStatus'     => null,
		'requiresEmployeeAccess' => false,
	);
	foreach ( $properties as $name => $value ) {
		$property = $reflection->getProperty( $name );
		$property->setAccessible( true );
		$property->setValue( $gfedf_obj, $value );
	}

	$GLOBALS['gfedf_last_submission'] = null;
	$GLOBALS['gfedf_sent_mail']       = array();
	$GLOBALS['gfedf_redirect']        = null;
	$_POST                            = array();
	$_GET                             = array();
	$_REQUEST                         = array();
}

/**
 * @param string $login WordPress user_login.
 * @param int    $user_id User id.
 * @return void
 */
function gfedf_sign_in( $login, $user_id = 42 ) {
	$user             = new stdClass();
	$user->ID         = $user_id;
	$user->user_login = $login;
	$GLOBALS['gfedf_current_user'] = $user;
}

/**
 * @return void
 */
function gfedf_sign_out() {
	$GLOBALS['gfedf_current_user'] = new stdClass();
	$GLOBALS['gfedf_current_user']->ID = 0;
	$GLOBALS['gfedf_current_user']->user_login = '';
}

/**
 * @param array $students  Username => Data API student payload.
 * @param array $employees Username => Data API employee payload.
 * @return void
 */
function gfedf_set_directory( $students, $employees ) {
	$GLOBALS['gfedf_http_directory'] = array(
		'students'  => $students,
		'employees' => $employees,
	);
}

/**
 * @param array $form Form array.
 * @return void
 */
function gfedf_set_form_page( $form ) {
	$GLOBALS['gfedf_active_form'] = $form;
	$post                         = new stdClass();
	$post->post_content           = '[gravityform id="' . (int) $form['id'] . '" title="false"]';
	$GLOBALS['post']              = $post;
}

/**
 * Run init, then wp. Submission processing is priority 9. The plugin lookup is priority 10.
 *
 * @return array|null
 */
function gfedf_dispatch_front_end_request() {
	do_action( 'init' );
	do_action( 'wp' );

	return $GLOBALS['gfedf_last_submission'];
}

/**
 * @param int    $form_id    Form id.
 * @param string $visibility visible, hidden, or administrative.
 * @return array
 */
function gfedf_identity_form( $form_id, $visibility ) {
	$parameters = array(
		1 => 'bc_sid',
		2 => 'bc_first_name',
		3 => 'bc_last_name',
		4 => 'bc_email',
		5 => 'bc_dayphone',
		6 => 'bc_evephone',
	);
	$fields = array();
	foreach ( $parameters as $id => $name ) {
		$fields[] = new GfedfHarnessField( $id, $form_id, $name, $visibility );
	}

	return array(
		'id'            => $form_id,
		'is_active'     => true,
		'is_trash'      => false,
		'requireLogin'  => true,
		'fields'        => $fields,
		'notifications' => array(
			'staff' => array(
				'id'             => 'staff',
				'name'           => 'Staff notice',
				'isActive'       => true,
				'event'          => 'form_submission',
				'to'             => 'staff@example.com',
				'toType'         => 'email',
				'subject'        => 'Form submission',
				'message_format' => 'text',
				'message'        => 'SID:{SID:1} FIRST:{First:2} LAST:{Last:3} EMAIL:{Email:4} DAY:{Day:5} EVE:{Eve:6}',
			),
		),
	);
}

/**
 * @param int   $form_id Form id.
 * @param array $values  Field id => posted value.
 * @return void
 */
function gfedf_post_submission( $form_id, $values ) {
	$_POST = array(
		'gform_submit'                         => (string) $form_id,
		'is_submit_' . $form_id                => '1',
		'gform_source_page_number_' . $form_id => '1',
		'gform_target_page_number_' . $form_id => '0',
		'_gform_submit_nonce_' . $form_id      => wp_create_nonce( 'gform_submit_' . $form_id ),
	);
	foreach ( $values as $field_id => $value ) {
		$_POST[ 'input_' . $field_id ] = $value;
	}
	$_REQUEST = $_POST;
}
