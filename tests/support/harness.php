<?php
/**
 * Loads the WordPress and Gravity Forms functions this plugin calls while
 * deciding whether a visitor may see a form, then runs one front-end request.
 *
 * WordPress excerpts are from 6.7.1. Gravity Forms excerpts are from 2.4.20.
 * The HTTP transport stands in for the college Data API. Status mapping stays
 * in DataApi::get_url().
 */

require_once __DIR__ . '/wordpress/class-wp-hook.php';
require_once __DIR__ . '/wordpress/hooks.php';
require_once __DIR__ . '/wordpress/html-split.php';
require_once __DIR__ . '/wordpress/blocks-has-block.php';
require_once __DIR__ . '/wordpress/shortcodes.php';
require_once __DIR__ . '/gravityforms/gf-filters.php';

$wp_filter = array();
$wp_actions = array();
$wp_current_filter = array();

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Stand-in so is_wp_error() can use instanceof, matching wp-includes/load.php.
	 */
	class WP_Error {
	}
}

/**
 * Whether the value is a WP_Error.
 *
 * Copied from WordPress 6.7.1 wp-includes/load.php.
 *
 * @param mixed $thing Value returned by an HTTP helper.
 * @return bool
 */
function is_wp_error( $thing ) {
	$is_wp_error = ( $thing instanceof WP_Error );

	if ( $is_wp_error ) {
		do_action( 'is_wp_error_instance', $thing );
	}

	return $is_wp_error;
}

/**
 * @param string $text   Text to translate.
 * @param string $domain Text domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	return $text;
}

/**
 * @param string $function Function name.
 * @param string $message  Message.
 * @param string $version  Version the mistake was introduced.
 * @return void
 */
function _doing_it_wrong( $function, $message, $version ) {
}

/**
 * @param string $file Plugin file path.
 * @return string
 */
function plugin_dir_path( $file ) {
	return trailingslashit( dirname( $file ) );
}

/**
 * Converts a value to a non-negative integer.
 *
 * Copied from WordPress 6.7.1 wp-includes/load.php.
 *
 * @param mixed $maybeint Value to convert.
 * @return int
 */
function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

/**
 * @return bool
 */
function is_admin() {
	return false;
}

/**
 * @return bool
 */
function is_user_logged_in() {
	return ! empty( $GLOBALS['gfedf_test_user']['logged_in'] );
}

/**
 * @return object
 */
function wp_get_current_user() {
	return (object) array(
		'user_login' => $GLOBALS['gfedf_test_user']['username'],
	);
}

/**
 * @param string $scheme Salt scheme.
 * @return string
 */
function wp_salt( $scheme = 'auth' ) {
	return 'test-auth-salt';
}

/**
 * @param string $key Transient name.
 * @return mixed
 */
function get_transient( $key ) {
	if ( ! isset( $GLOBALS['gfedf_test_transients'][ $key ] ) ) {
		return false;
	}

	return $GLOBALS['gfedf_test_transients'][ $key ];
}

/**
 * @param string $key   Transient name.
 * @param mixed  $value Value to store.
 * @param int    $ttl   Lifetime in seconds.
 * @return bool
 */
function set_transient( $key, $value, $ttl ) {
	$GLOBALS['gfedf_test_transients'][ $key ] = $value;
	return true;
}

/**
 * @param string $key Option name.
 * @return bool
 */
function delete_option( $key ) {
	unset( $GLOBALS['gfedf_test_options'][ $key ] );
	return true;
}

/**
 * @param string $content     HTML to filter.
 * @param array  $allowed_html Allowed tags.
 * @return string
 */
function wp_kses( $content, $allowed_html ) {
	$allowed_tags = '';
	foreach ( array_keys( $allowed_html ) as $tag ) {
		$allowed_tags .= '<' . $tag . '>';
	}

	return strip_tags( $content, $allowed_tags );
}

/**
 * @return string
 */
function home_url() {
	return 'https://www.bellevuecollege.edu';
}

/**
 * Records a redirect instead of sending a Location header.
 *
 * Host checking follows WordPress 6.7.1 wp_validate_redirect(): the
 * allowed_redirect_hosts filter may add the destination host, and a host
 * that is still not allowed is replaced with the admin fallback.
 *
 * @param string       $location      Destination URL.
 * @param int          $status        HTTP status.
 * @param string|false $x_redirect_by Redirect source.
 * @return bool
 */
function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
	$fallback = home_url() . '/wp-admin/';
	$parts = parse_url( $location );
	$home = parse_url( home_url() );
	$host = isset( $parts['host'] ) ? $parts['host'] : '';
	$allowed_hosts = (array) apply_filters( 'allowed_redirect_hosts', array( $home['host'] ), $host );

	if ( $host !== '' && ! in_array( $host, $allowed_hosts, true ) && strtolower( $home['host'] ) !== $host ) {
		$location = $fallback;
	}

	$GLOBALS['gfedf_test_result']['redirected'] = true;
	$GLOBALS['gfedf_test_result']['location'] = $location;

	return true;
}

/**
 * Response code helper copied from WordPress 6.7.1 wp-includes/http.php.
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
 * Response body helper copied from WordPress 6.7.1 wp-includes/http.php.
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
 * @param int    $code HTTP status.
 * @param string $body Response body.
 * @return array
 */
function gfedf_test_http_response( $code, $body ) {
	return array(
		'response' => array(
			'code' => $code,
			'message' => '',
		),
		'body' => $body,
	);
}

/**
 * @param string $url  Request URL.
 * @param array  $args Request arguments.
 * @return array
 */
function wp_remote_post( $url, $args = array() ) {
	$body = json_encode( array( 'access_token' => 'placeholder-token' ) );
	return gfedf_test_http_response( 200, $body );
}

/**
 * Student lookups are not found. Employee lookups are found only for the
 * employee role. Every other lookup is a 404, which DataApi maps to not_found.
 *
 * @param string $url  Request URL.
 * @param array  $args Request arguments.
 * @return array
 */
function wp_remote_get( $url, $args = array() ) {
	$role = $GLOBALS['gfedf_test_user']['role'];
	$is_employee_lookup = strpos( $url, 'employee/' ) !== false;

	if ( $role === 'employee' && $is_employee_lookup ) {
		$payload = json_encode(
			array(
				'data' => array(
					'EMPLID' => '10001',
					'firstName' => 'Ada',
					'lastName' => 'Lovelace',
					'aliasName' => '',
					'email' => 'ada@example.com',
					'phone' => '5550100',
				),
			)
		);
		return gfedf_test_http_response( 200, $payload );
	}

	return gfedf_test_http_response( 404, '' );
}

/**
 * Gravity Forms shortcode callback.
 *
 * Mirrors GFForms::parse_shortcode() in Gravity Forms 2.4.20
 * (gravityforms.php): shortcode_atts() keeps only Gravity Forms' own
 * attributes, so allow is ignored, and the form is still displayed.
 * GFFormDisplay::get_form() then passes the markup through
 * gform_get_form_filter (form_display.php).
 *
 * @param array       $attributes Parsed shortcode attributes from do_shortcode_tag().
 * @param string|null $content    Enclosed content.
 * @param string      $tag        Shortcode name.
 * @return string
 */
function gfedf_test_gravityform_shortcode( $attributes, $content = null, $tag = '' ) {
	$parsed = shortcode_atts(
		array(
			'title' => true,
			'description' => true,
			'id' => 0,
			'name' => '',
			'field_values' => '',
			'ajax' => false,
			'tabindex' => 0,
			'action' => 'form',
		),
		$attributes,
		'gravityforms'
	);

	$action = $parsed['action'];
	if ( $action && $action !== 'form' ) {
		return '';
	}

	$form_id = $parsed['id'];
	if ( empty( $form_id ) ) {
		$form_id = $parsed['name'];
	}
	$form_id = (int) $form_id;

	if ( array_key_exists( 'allow', $attributes ) ) {
		$GLOBALS['gfedf_test_result']['allow_seen'][ (string) $form_id ] = $attributes['allow'];
	}

	$form_string = '<form id="gform_' . $form_id . '" class="gfedf-test-form"></form>';
	$form = gfedf_test_form_object( $form_id );

	return gf_apply_filters( array( 'gform_get_form_filter', $form_id ), $form_string, $form );
}

/**
 * @param int $form_id Gravity Forms form id.
 * @return array
 */
function gfedf_test_form_object( $form_id ) {
	return array(
		'id' => $form_id,
		'requireLogin' => false,
		'fields' => array(
			(object) array(
				'id' => 1,
				'failed_validation' => false,
				'validation_message' => '',
				'inputName' => '',
				'inputs' => array(),
			),
		),
	);
}

/**
 * Caption and gallery are core shortcodes (WordPress 6.7.1 wp-includes/media.php).
 * Their callbacks only need to be registered so get_shortcode_regex() matches
 * them ahead of a later form shortcode.
 *
 * @return void
 */
function gfedf_test_register_core_shortcodes() {
	add_shortcode(
		'caption',
		function () {
			return '<figure class="wp-caption">photo</figure>';
		}
	);
	add_shortcode(
		'wp_caption',
		function () {
			return '<figure class="wp-caption">photo</figure>';
		}
	);
	add_shortcode(
		'gallery',
		function () {
			return '<div class="gallery"></div>';
		}
	);
	add_shortcode( 'gravityform', 'gfedf_test_gravityform_shortcode' );
	add_shortcode( 'gravityforms', 'gfedf_test_gravityform_shortcode' );
}

/**
 * Runs the front-end request the plugin hooks on `wp`, then renders and
 * validates each embedded form the way Gravity Forms does after that hook.
 *
 * @param array $case Request description.
 * @return void
 */
function gfedf_test_run( $case ) {
	$GLOBALS['gfedf_test_user'] = array(
		'logged_in' => ! empty( $case['logged_in'] ),
		'username' => isset( $case['username'] ) ? $case['username'] : '',
		'role' => isset( $case['role'] ) ? $case['role'] : 'anonymous',
	);
	$GLOBALS['gfedf_test_transients'] = array();
	$GLOBALS['post'] = (object) array(
		'ID' => 1,
		'post_content' => $case['content'],
		'post_type' => 'page',
	);

	gfedf_test_register_core_shortcodes();

	require_once dirname( __DIR__, 2 ) . '/gravityforms-external-data-fields.php';

	do_action( 'wp' );

	if ( ! empty( $GLOBALS['gfedf_test_result']['redirected'] ) ) {
		$GLOBALS['gfedf_test_result']['completed'] = true;
		return;
	}

	$form_ids = isset( $case['form_ids'] ) ? $case['form_ids'] : array();
	foreach ( $form_ids as $form_id ) {
		$form_id = (int) $form_id;
		$validation = array(
			'is_valid' => true,
			'form' => gfedf_test_form_object( $form_id ),
			'failed_validation_page' => 0,
		);
		$validation = gf_apply_filters( array( 'gform_validation', $form_id ), $validation );
		$GLOBALS['gfedf_test_result']['validation'][ (string) $form_id ] = array(
			'is_valid' => ! empty( $validation['is_valid'] ),
		);
	}

	$GLOBALS['gfedf_test_result']['rendered'] = do_shortcode( $case['content'] );
	$GLOBALS['gfedf_test_result']['completed'] = true;
}
