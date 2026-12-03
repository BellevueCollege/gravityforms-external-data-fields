<?php
/**
 * WordPress and Gravity Forms functions this plugin calls on the submission path.
 *
 * Each helper follows the source cited on the function. Hooks live in wp-hook.php.
 */

const HOUR_IN_SECONDS = 3600;

const ABSPATH = __DIR__ . '/';

if ( ! defined( 'GFEDF_DATA_API_URL' ) ) {
	define( 'GFEDF_DATA_API_URL', 'https://data.example.test/api/' );
}

if ( ! defined( 'GFEDF_DATA_API_CLIENT_ID' ) ) {
	define( 'GFEDF_DATA_API_CLIENT_ID', 'test-client-id' );
}

if ( ! defined( 'GFEDF_DATA_API_CLIENT_KEY' ) ) {
	define( 'GFEDF_DATA_API_CLIENT_KEY', 'test-client-key' );
}

class Gfedf_WP_Error {

	/** @var string */
	public $code;

	/** @var string */
	public $message;

	public function __construct( string $code, string $message ) {
		$this->code = $code;
		$this->message = $message;
	}

	public function get_error_message(): string {
		return $this->message;
	}
}

class Gfedf_Test_Field {

	/** @var int */
	public $id;

	/** @var string */
	public $type = 'text';

	/** @var string */
	public $inputName = '';

	/** @var bool */
	public $isRequired = false;

	/** @var int */
	public $pageNumber = 1;

	/** @var bool */
	public $failed_validation = false;

	/** @var string */
	public $validation_message = '';

	/** @var array|null */
	public $inputs = null;
}

class Gfedf_Test_User {

	/** @var int */
	public $ID = 0;

	/** @var string */
	public $user_login = '';
}

/**
 * admin-ajax.php defines WP_ADMIN before wp-load.php. Tests set the same flag
 * through $GLOBALS['gfedf_force_is_admin'] because a constant cannot be toggled.
 *
 * WordPress 6.7.1 wp-includes/load.php is_admin().
 */
function is_admin(): bool {
	if ( array_key_exists( 'gfedf_force_is_admin', $GLOBALS ) ) {
		return (bool) $GLOBALS['gfedf_force_is_admin'];
	}

	return defined( 'WP_ADMIN' ) && WP_ADMIN;
}

function is_user_logged_in(): bool {
	$user = wp_get_current_user();

	return $user->ID > 0;
}

function wp_get_current_user(): Gfedf_Test_User {
	if ( ! isset( $GLOBALS['gfedf_current_user'] ) || ! $GLOBALS['gfedf_current_user'] instanceof Gfedf_Test_User ) {
		$logged_out = new Gfedf_Test_User();
		$GLOBALS['gfedf_current_user'] = $logged_out;
	}

	return $GLOBALS['gfedf_current_user'];
}

/**
 * WordPress 6.7.1 wp-includes/functions.php absint().
 */
function absint( $maybeint ): int {
	return abs( (int) $maybeint );
}

/**
 * Gravity Forms 3.2.3.1 gravityforms.php rgar().
 *
 * @param array|ArrayAccess|mixed $array
 * @param mixed                   $default
 * @return mixed
 */
function rgar( $array, $prop, $default = null ) {
	if ( ! is_array( $array ) && ! ( is_object( $array ) && $array instanceof ArrayAccess ) ) {
		return $default;
	}

	$prop = $prop === null ? '' : (string) $prop;

	if ( isset( $array[ $prop ] ) ) {
		$value = $array[ $prop ];
	} else {
		$value = '';
	}

	return empty( $value ) && $default !== null ? $default : $value;
}

/**
 * Gravity Forms 3.2.3.1 gravityforms.php rgblank().
 *
 * @param mixed $text Value to test.
 */
function rgblank( $text ): bool {
	return empty( $text ) && ! is_array( $text ) && strval( $text ) != '0';
}

/**
 * Gravity Forms 3.2.3.1 gravityforms.php GFForms::post() via rgpost().
 *
 * @return mixed
 */
function rgpost( string $name, bool $do_stripslashes = true ) {
	if ( ! isset( $_POST[ $name ] ) ) {
		return '';
	}

	$value = $_POST[ $name ];

	return $do_stripslashes ? stripslashes_deep( $value ) : $value;
}

/**
 * @param mixed $value Value that may contain slashes.
 * @return mixed
 */
function stripslashes_deep( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'stripslashes_deep', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Gravity Forms 3.2.3.1 gravityforms.php gf_apply_filters().
 *
 * Applies the base hook and then each form-specific hook such as gform_validation_42.
 *
 * @param string|array $filter Filter name, or array( name, modifier, ... ).
 * @param mixed        $value  Value to filter.
 * @return mixed
 */
function gf_apply_filters( $filter, $value ) {
	$args = func_get_args();

	if ( is_array( $filter ) ) {
		$modifiers = array_splice( $filter, 1, count( $filter ) );
		$filter = $filter[0];
		$args = array_slice( $args, 2 );
	} else {
		$modifiers = ! is_array( $value ) ? array( $value ) : $value;
		$value = $args[2];
		$args = array_slice( $args, 3 );
	}

	array_unshift( $modifiers, '' );

	foreach ( $modifiers as $modifier ) {
		$modifier = rgblank( $modifier ) ? '' : sprintf( '_%s', $modifier );
		$filter .= $modifier;
		$value = apply_filters( $filter, $value, ...$args );
	}

	return $value;
}

/**
 * Gravity Forms 3.2.3.1 common.php GFCommon::form_requires_login().
 *
 * @param array $form Form meta.
 */
function gfedf_form_requires_login( array $form ): bool {
	$form_id = absint( rgar( $form, 'id' ) );

	return (bool) gf_apply_filters(
		array( 'gform_require_login', $form_id ),
		(bool) rgar( $form, 'requireLogin' ),
		$form
	);
}

/**
 * Gravity Forms 3.2.3.1 common.php GFCommon::whitelist().
 *
 * @param mixed $value
 * @param array $whitelist
 * @return mixed
 */
function gfedf_whitelist( $value, array $whitelist ) {
	if ( ! in_array( $value, $whitelist, true ) ) {
		return $whitelist[0];
	}

	return $value;
}

function plugin_dir_path( string $file ): string {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function add_shortcode( string $tag, $callback ): void {
	global $shortcode_tags;

	$shortcode_tags[ $tag ] = $callback;
}

function shortcode_exists( string $tag ): bool {
	global $shortcode_tags;

	return isset( $shortcode_tags[ $tag ] );
}

/**
 * WordPress 6.7.1 wp-includes/shortcodes.php get_shortcode_regex().
 *
 * @param array|null $tagnames Tags to include. Null uses registered tags.
 */
function get_shortcode_regex( $tagnames = null ): string {
	global $shortcode_tags;

	if ( empty( $tagnames ) ) {
		$tagnames = array_keys( $shortcode_tags );
	}

	$tagregexp = implode( '|', array_map( 'preg_quote', $tagnames ) );

	return '\\['
		. '(\\[?)'
		. "($tagregexp)"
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
 */
function has_shortcode( $content, string $tag ): bool {
	if ( ! is_string( $content ) || ! str_contains( $content, '[' ) ) {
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
 * WordPress 6.7.1 wp-includes/blocks.php has_block(), string-content branch.
 *
 * @param mixed $post Post content, post object, or null.
 */
function has_block( string $block_name, $post = null ): bool {
	if ( ! is_string( $post ) || ! str_contains( $post, '<!-- wp:' ) ) {
		return false;
	}

	if ( ! str_contains( $block_name, '/' ) ) {
		$block_name = 'core/' . $block_name;
	}

	return str_contains( $post, '<!-- wp:' . $block_name . ' ' );
}

/**
 * Enough of WordPress parse_blocks() for a self-closing gravityforms/form block.
 *
 * @return array<int, array<string, mixed>>
 */
function parse_blocks( string $content ): array {
	$blocks = array();
	$pattern = '/<!--\s+wp:([a-z0-9-\/]+)\s+(\{.*?\})\s+\/-->/';

	if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
		return $blocks;
	}

	foreach ( $matches as $match ) {
		$attrs = json_decode( $match[2], true );

		$blocks[] = array(
			'blockName' => $match[1],
			'attrs' => is_array( $attrs ) ? $attrs : array(),
			'innerBlocks' => array(),
		);
	}

	return $blocks;
}

/**
 * @param mixed $content
 * @param array $allowed_html Unused. The submission gate only needs a string back.
 */
function wp_kses( $content, $allowed_html ): string {
	return (string) $content;
}

function wp_safe_redirect( string $location, int $status = 302 ): bool {
	$GLOBALS['gfedf_redirects'][] = $location;

	return true;
}

/**
 * Nonces are bound to the current user id and the action name.
 * Gravity Forms 3.2.3.1 GF_Ajax_Handler::get_require_login_auth_data() mints these
 * for any logged-in user when the form requires login, with no prior nonce.
 *
 * @return string Empty when logged out.
 */
function wp_create_nonce( string $action ): string {
	$user = wp_get_current_user();

	if ( $user->ID <= 0 ) {
		return '';
	}

	return hash( 'sha256', $action . '|' . $user->ID . '|gfedf-test-nonce' );
}

/**
 * @param mixed $nonce Nonce from the request.
 * @return int|false
 */
function wp_verify_nonce( $nonce, string $action ) {
	$expected = wp_create_nonce( $action );

	if ( $expected === '' || ! is_string( $nonce ) || $nonce === '' ) {
		return false;
	}

	return hash_equals( $expected, $nonce ) ? 1 : false;
}

/**
 * WordPress check_admin_referer(). A failed nonce stops the submission.
 *
 * @param int|string $action
 * @return int
 */
function check_admin_referer( $action = -1, string $query_arg = '_wpnonce' ) {
	$nonce = $_REQUEST[ $query_arg ] ?? '';
	$result = wp_verify_nonce( $nonce, (string) $action );

	if ( ! $result ) {
		throw new RuntimeException( 'The login nonce did not verify.' );
	}

	return $result;
}

/**
 * WordPress check_ajax_referer(). $stop false matches the Gravity Forms ajax handler,
 * which checks the return value itself.
 *
 * @param int|string $action
 * @return int|false
 */
function check_ajax_referer( $action = -1, $query_arg = false, bool $stop = true ) {
	$nonce = '';

	if ( $query_arg && isset( $_REQUEST[ $query_arg ] ) ) {
		$nonce = $_REQUEST[ $query_arg ];
	}

	$result = wp_verify_nonce( $nonce, (string) $action );

	if ( $result ) {
		return $result;
	}

	if ( $stop ) {
		throw new RuntimeException( 'The ajax nonce did not verify.' );
	}

	return false;
}

/**
 * Same issuance rules as GF_Ajax_Handler::get_require_login_auth_data() in
 * Gravity Forms 3.2.3.1 includes/ajax/class-gf-ajax-handler.php.
 *
 * @return array{nonces: array<string, string>, ajax_submission_nonce: string}
 */
function gfedf_issue_login_form_nonces( int $form_id ): array {
	$empty = array(
		'nonces' => array(),
		'ajax_submission_nonce' => '',
	);

	if ( ! is_user_logged_in() ) {
		return $empty;
	}

	$form = GFAPI::get_form( $form_id );

	if ( ! is_array( $form ) || ! gfedf_form_requires_login( $form ) ) {
		return $empty;
	}

	return array(
		'nonces' => array(
			'_gform_submit_nonce_' . $form_id => wp_create_nonce( 'gform_submit_' . $form_id ),
		),
		'ajax_submission_nonce' => wp_create_nonce( 'gform_ajax_submission' ),
	);
}

function wp_salt( string $scheme = 'auth' ): string {
	return 'test-salt-' . $scheme;
}

function get_transient( string $key ) {
	return $GLOBALS['gfedf_transients'][ $key ] ?? false;
}

/**
 * @param mixed $value
 */
function set_transient( string $key, $value, int $expiration = 0 ): bool {
	$GLOBALS['gfedf_transients'][ $key ] = $value;

	return true;
}

function delete_option( string $key ): bool {
	unset( $GLOBALS['gfedf_options'][ $key ] );

	return true;
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>|Gfedf_WP_Error
 */
function wp_remote_post( string $url, array $args = array() ) {
	if ( str_contains( $url, 'auth/login' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body' => wp_json_encode( array( 'access_token' => 'placeholder-token' ) ),
		);
	}

	return new Gfedf_WP_Error( 'http_request_failed', 'Unexpected Data API URL.' );
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>|Gfedf_WP_Error
 */
function wp_remote_get( string $url, array $args = array() ) {
	$people = $GLOBALS['gfedf_people'] ?? array();

	foreach ( $people as $username => $record ) {
		$employee_url = GFEDF_DATA_API_URL . sprintf( 'employee/%s', rawurlencode( (string) $username ) );
		$student_url = GFEDF_DATA_API_URL . sprintf( 'student/%s', rawurlencode( (string) $username ) );

		if ( $url === $employee_url ) {
			return gfedf_directory_response( ! empty( $record['employee'] ), 'employee', (string) $username );
		}

		if ( $url === $student_url ) {
			return gfedf_directory_response( ! empty( $record['student'] ), 'student', (string) $username );
		}
	}

	return array(
		'response' => array( 'code' => 404 ),
		'body' => '',
	);
}

/**
 * @return array<string, mixed>
 */
function gfedf_directory_response( bool $found, string $kind, string $username ): array {
	if ( ! $found ) {
		return array(
			'response' => array( 'code' => 404 ),
			'body' => '',
		);
	}

	if ( $kind === 'employee' ) {
		$data = array(
			'EMPLID' => 'E-' . $username,
			'firstName' => 'Employed',
			'lastName' => 'Person',
			'aliasName' => '',
			'email' => $username . '@example.test',
			'phone' => '555-0100',
		);
	} else {
		$data = array(
			'EMPLID' => 'S-' . $username,
			'firstName' => 'Student',
			'lastName' => 'Person',
			'email' => $username . '@example.test',
			'phoneDaytime' => '555-0101',
			'phoneEvening' => '555-0102',
		);
	}

	return array(
		'response' => array( 'code' => 200 ),
		'body' => wp_json_encode( array( 'data' => $data ) ),
	);
}

/**
 * @param array<string, mixed>|Gfedf_WP_Error $response
 */
function wp_remote_retrieve_response_code( $response ): int {
	if ( ! is_array( $response ) ) {
		return 0;
	}

	return (int) ( $response['response']['code'] ?? 0 );
}

/**
 * @param array<string, mixed>|Gfedf_WP_Error $response
 */
function wp_remote_retrieve_body( $response ): string {
	if ( ! is_array( $response ) ) {
		return '';
	}

	return (string) ( $response['body'] ?? '' );
}

/**
 * @param mixed $thing
 */
function is_wp_error( $thing ): bool {
	return $thing instanceof Gfedf_WP_Error;
}

/**
 * @param mixed $data
 */
function wp_json_encode( $data ): string {
	$encoded = json_encode( $data );

	return $encoded === false ? '' : $encoded;
}

function admin_url( string $path = '' ): string {
	return 'https://www.example.test/wp-admin/' . ltrim( $path, '/' );
}

function wp_get_referer(): string {
	$referer = $_SERVER['HTTP_REFERER'] ?? '';

	return is_string( $referer ) ? $referer : '';
}

function sanitize_url( string $url ): string {
	if ( preg_match( '#^https://#', $url ) === 1 ) {
		return $url;
	}

	return '';
}

/**
 * Gravity Forms 3.2.3.1 forms_model.php GFFormsModel::get_current_page_url().
 *
 * admin-ajax.php requests use the referer, then the current_page_url input.
 */
function gfedf_current_page_url(): string {
	$page_url = 'http';

	if ( ( $_SERVER['HTTPS'] ?? '' ) === 'on' ) {
		$page_url .= 's';
	}

	$page_url .= '://' . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' );

	if ( ! str_starts_with( $page_url, admin_url( 'admin-ajax.php' ) ) ) {
		return $page_url;
	}

	$referer = wp_get_referer();

	if ( $referer !== '' ) {
		return $referer;
	}

	$url = rgpost( 'current_page_url' );

	if ( $url !== '' && is_string( $url ) ) {
		$url = sanitize_url( rawurldecode( $url ) );
	}

	return $url !== '' ? $url : $page_url;
}

/**
 * @param string $url Page URL carried on an ajax submission.
 * @return int
 */
function url_to_postid( string $url ): int {
	foreach ( gfedf_test_posts() as $post ) {
		if ( $post->url === $url ) {
			return (int) $post->ID;
		}
	}

	return 0;
}

/**
 * @param int|object|null $post Post id or object.
 * @return object|null
 */
function get_post( $post = null ) {
	if ( is_object( $post ) ) {
		return $post;
	}

	$post_id = $post === null && isset( $GLOBALS['post'] ) ? (int) ( $GLOBALS['post']->ID ?? 0 ) : (int) $post;

	foreach ( gfedf_test_posts() as $candidate ) {
		if ( (int) $candidate->ID === $post_id ) {
			return $candidate;
		}
	}

	return null;
}

/**
 * @return array<int, object>
 */
function get_posts(): array {
	return gfedf_test_posts();
}

/**
 * @return array<int, object>
 */
function gfedf_test_posts(): array {
	$posts = $GLOBALS['gfedf_posts'] ?? array();

	return array_values( $posts );
}

class GFAPI {

	/**
	 * @param int $form_id Form id.
	 * @return array|false
	 */
	public static function get_form( $form_id ) {
		$forms = $GLOBALS['gfedf_forms'] ?? array();

		return $forms[ (int) $form_id ] ?? false;
	}
}

class GFFormsModel {

	/**
	 * @return string
	 */
	public static function get_current_page_url() {
		return gfedf_current_page_url();
	}
}
