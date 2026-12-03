<?php
/**
 * Runs this plugin's hooks in the order Gravity Forms 3.2.3.1 and WordPress 6.7.1 use.
 *
 * Gravity Forms registers submission processing at file scope:
 *   add_action( 'wp', array( 'GFForms', 'maybe_process_form' ), 9 );
 *   add_action( 'admin_init', array( 'GFForms', 'maybe_process_form' ), 9 );
 * gravityforms.php lines 205-206 and GFForms::maybe_process_form() lines 932-948.
 *
 * True ajax is wp_ajax_gform_submit_form, registered from GF_Ajax_Service_Provider::init()
 * during plugins_loaded, and admin-ajax.php fires admin_init before that action
 * (wp-admin/admin-ajax.php lines 45 and 178-192).
 *
 * REST submissions are served from parse_request, which WP::main() runs before the wp
 * action (class-wp.php lines 813-830). rest_api_loaded() then exits
 * (wp-includes/rest-api.php, hooked from default-filters.php).
 * GF_REST_Form_Submissions_Controller::create_item_permissions_check() returns true and
 * create_item() calls GFAPI::submit_form().
 */

require_once __DIR__ . '/wp-hook.php';
require_once __DIR__ . '/wp-stubs.php';

const GFEDF_SUBMISSION_POSTBACK = 'postback';
const GFEDF_SUBMISSION_IFRAME = 'iframe';
const GFEDF_SUBMISSION_AJAX = 'ajax';

const GFEDF_FORM_EMPLOYEE = 42;
const GFEDF_FORM_EXTERNAL = 43;
const GFEDF_FORM_PUBLIC = 7;

const GFEDF_PAGE_EMPLOYEE = 'https://www.example.test/staff-request/';
const GFEDF_PAGE_EXTERNAL = 'https://www.example.test/student-request/';
const GFEDF_PAGE_EXTERNAL_BLOCK = 'https://www.example.test/student-request-block/';
const GFEDF_PAGE_PUBLIC = 'https://www.example.test/public-request/';

final class GfedfSubmissionHarness {

	/** @var array<int, array<string, mixed>> */
	public static $saved_entries = array();

	/** @var array<int, array<string, mixed>> */
	public static $notifications = array();

	/** @var bool */
	public static $reached_validation = false;

	/** @var bool */
	public static $nonce_rejected = false;

	public static function reset_runtime_state(): void {
		self::$saved_entries = array();
		self::$notifications = array();
		self::$reached_validation = false;
		self::$nonce_rejected = false;
		$GLOBALS['gfedf_redirects'] = array();
		$GLOBALS['gfedf_transients'] = array();
		$GLOBALS['post'] = null;
		$_POST = array();
		$_GET = array();
		$_REQUEST = array();
		$_SERVER['HTTPS'] = 'on';
		$_SERVER['HTTP_HOST'] = 'www.example.test';
		$_SERVER['REQUEST_URI'] = '/staff-request/';
		unset( $_SERVER['HTTP_REFERER'] );
	}

	/**
	 * Install the forms, pages, and directory the scenarios share.
	 */
	public static function install_catalog(): void {
		$GLOBALS['gfedf_forms'] = array(
			GFEDF_FORM_EMPLOYEE => self::form( GFEDF_FORM_EMPLOYEE, false, true ),
			GFEDF_FORM_EXTERNAL => self::form( GFEDF_FORM_EXTERNAL, true, true ),
			GFEDF_FORM_PUBLIC => self::form( GFEDF_FORM_PUBLIC, false, false ),
		);

		$GLOBALS['gfedf_posts'] = array(
			501 => self::page(
				501,
				GFEDF_PAGE_EMPLOYEE,
				'[gravityform id="' . GFEDF_FORM_EMPLOYEE . '" title="false" allow="employees"]'
			),
			502 => self::page(
				502,
				GFEDF_PAGE_EXTERNAL,
				'[gravityform id="' . GFEDF_FORM_EXTERNAL . '" title="false"]'
			),
			503 => self::page(
				503,
				GFEDF_PAGE_EXTERNAL_BLOCK,
				'<!-- wp:gravityforms/form {"formId":' . GFEDF_FORM_EXTERNAL . '} /-->'
			),
			504 => self::page(
				504,
				GFEDF_PAGE_PUBLIC,
				'[gravityform id="' . GFEDF_FORM_PUBLIC . '" title="false"]'
			),
		);

		$GLOBALS['gfedf_people'] = array(
			'employee.user' => array(
				'employee' => true,
				'student' => false,
			),
			'student.user@my.bellevuecollege.edu' => array(
				'employee' => false,
				'student' => true,
			),
			'nonemployee.user' => array(
				'employee' => false,
				'student' => false,
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function front_end( array $scenario ): array {
		self::prepare( $scenario, false );
		$_SERVER['REQUEST_URI'] = (string) ( wp_parse_url( $scenario['page_url'], PHP_URL_PATH ) ?: '/' );

		do_action( 'init' );
		do_action( 'wp' );

		return self::outcome();
	}

	/**
	 * admin-ajax.php does not set up the main query post and does not fire wp.
	 *
	 * @return array<string, mixed>
	 */
	public static function admin_ajax( array $scenario ): array {
		self::prepare( $scenario, true );
		$GLOBALS['post'] = null;
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php';
		$_SERVER['HTTP_REFERER'] = $scenario['page_url'];
		$_POST['action'] = 'gform_submit_form';
		$_POST['form_id'] = (string) $scenario['form_id'];
		$_POST['gform_submission_method'] = GFEDF_SUBMISSION_AJAX;
		$_POST['current_page_url'] = $scenario['page_url'];
		$_REQUEST = $_POST;

		do_action( 'init' );
		do_action( 'admin_init' );

		if ( is_user_logged_in() && has_action( 'wp_ajax_gform_submit_form' ) ) {
			do_action( 'wp_ajax_gform_submit_form' );
		}

		return self::outcome();
	}

	/**
	 * REST is dispatched from parse_request and then exits, so the wp action does not run.
	 *
	 * @return array<string, mixed>
	 */
	public static function rest( array $scenario ): array {
		self::prepare( $scenario, false );
		$GLOBALS['post'] = null;
		$input = (string) ( $_POST['input_1'] ?? '' );
		$_SERVER['REQUEST_URI'] = '/wp-json/gf/v2/forms/' . (int) $scenario['form_id'] . '/submissions';
		unset( $_SERVER['HTTP_REFERER'] );
		// The form id is on the route. The JSON body is not in $_POST until the controller hydrates it.
		$_POST = array();
		$_REQUEST = array();
		$form_id = (int) $scenario['form_id'];
		$GLOBALS['wp'] = (object) array(
			'query_vars' => array(
				'rest_route' => '/gf/v2/forms/' . $form_id . '/submissions',
			),
		);

		add_action(
			'parse_request',
			static function () use ( $form_id, $input ) {
				$_POST['input_1'] = $input;
				// create_item_permissions_check() returns true for this route.
				self::submit_via_api( $form_id );
			},
			10
		);

		do_action( 'init' );
		do_action( 'parse_request' );

		return self::outcome();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function outcome(): array {
		return array(
			'saved_entries' => self::$saved_entries,
			'notifications' => self::$notifications,
			'reached_validation' => self::$reached_validation,
			'nonce_rejected' => self::$nonce_rejected,
			'redirects' => $GLOBALS['gfedf_redirects'],
		);
	}

	/**
	 * Gravity Forms file-scope hooks, shortcode registration on init, and the ajax action.
	 */
	public static function register_gravity_forms_hooks(): void {
		add_action( 'wp', array( self::class, 'maybe_process_form' ), 9 );
		add_action( 'admin_init', array( self::class, 'maybe_process_form' ), 9 );
		add_action( 'init', array( self::class, 'register_shortcodes' ) );
		add_action( 'wp_ajax_gform_submit_form', array( self::class, 'ajax_submit_form' ) );
		add_action( 'wp_ajax_nopriv_gform_submit_form', array( self::class, 'ajax_submit_form' ) );
	}

	public static function register_shortcodes(): void {
		add_shortcode( 'gravityform', static function () {
			return '';
		} );
		add_shortcode( 'gravityforms', static function () {
			return '';
		} );
	}

	/**
	 * GFForms::maybe_process_form() in Gravity Forms 3.2.3.1.
	 */
	public static function maybe_process_form(): void {
		if ( self::submission_method() === GFEDF_SUBMISSION_AJAX ) {
			return;
		}

		if ( ! isset( $_POST['gform_submit'] ) ) {
			return;
		}

		$form_id = self::is_submit_form_id_valid();

		if ( $form_id ) {
			self::process_form( $form_id );
		}
	}

	/**
	 * GF_Ajax_Handler::submit_form(), then GFAPI::submit_form().
	 */
	public static function ajax_submit_form(): void {
		$nonce_result = check_ajax_referer( 'gform_ajax_submission', 'gform_ajax_nonce', false );

		if ( ! $nonce_result ) {
			self::$nonce_rejected = true;
			return;
		}

		$form_id = absint( rgpost( 'form_id' ) );
		self::hydrate_post( $form_id, array(), 0, 1 );
		self::process_form( $form_id );
	}

	/**
	 * GFAPI::submit_form() as called by the REST submissions controller.
	 */
	public static function submit_via_api( int $form_id ): void {
		$input_values = array(
			'input_1' => (string) ( $_POST['input_1'] ?? '' ),
		);
		self::hydrate_post( $form_id, $input_values, 0, 1 );
		self::process_form( $form_id );
	}

	/**
	 * GFFormDisplay::is_submit_form_id_valid().
	 *
	 * @return int|false
	 */
	public static function is_submit_form_id_valid() {
		if ( empty( $_POST['gform_submit'] ) ) {
			return false;
		}

		$form_id = absint( $_POST['gform_submit'] );

		if ( $form_id === 0 || (string) rgpost( 'is_submit_' . $form_id ) !== '1' ) {
			return false;
		}

		$form = GFAPI::get_form( $form_id );

		if ( ! is_array( $form ) || empty( $form['is_active'] ) || ! empty( $form['is_trash'] ) ) {
			return false;
		}

		return $form_id;
	}

	/**
	 * The part of GFFormDisplay::process_form() that decides whether to validate,
	 * save an entry, and send notifications.
	 */
	public static function process_form( int $form_id ): void {
		$form = GFAPI::get_form( $form_id );

		if ( ! is_array( $form ) || empty( $form['is_active'] ) || ! empty( $form['is_trash'] ) ) {
			return;
		}

		if ( gfedf_form_requires_login( $form ) ) {
			if ( ! is_user_logged_in() ) {
				return;
			}

			$is_rest_request = defined( 'REST_REQUEST' ) && REST_REQUEST;
			$skip_form_nonce = apply_filters( 'gform_skip_form_login_nonce_' . $form_id, false );

			if ( ! $is_rest_request && ! $skip_form_nonce ) {
				try {
					check_admin_referer( 'gform_submit_' . $form_id, '_gform_submit_nonce_' . $form_id );
				} catch ( RuntimeException $exception ) {
					self::$nonce_rejected = true;
					return;
				}
			}
		}

		$source_page = self::source_page( $form_id );
		$target_page = self::target_page( $form_id );
		$is_valid = true;

		if ( empty( $target_page ) || $target_page >= $source_page ) {
			$is_valid = self::validate( $form, $source_page );
		}

		if ( ! $is_valid ) {
			return;
		}

		$page_number = $target_page;

		if ( $page_number !== 0 ) {
			return;
		}

		$abort = gf_apply_filters(
			array( 'gform_abort_submission_with_confirmation', $form_id ),
			false,
			$form
		);

		if ( $abort ) {
			return;
		}

		self::handle_submission( $form );
	}

	/**
	 * GFFormDisplay::validate() through the gform_validation filter.
	 *
	 * Field-required failures happen before that filter. These forms have no required
	 * fields, and the posted input is non-empty, so the filter is what can reject them.
	 *
	 * @param array $form Form being submitted.
	 */
	public static function validate( array $form, int $source_page ): bool {
		$form_id = absint( rgar( $form, 'id' ) );

		if ( (string) ( $_POST[ 'is_submit_' . $form_id ] ?? '' ) === '' ) {
			return false;
		}

		$is_valid = true;

		foreach ( $form['fields'] as $field ) {
			if ( empty( $field->isRequired ) ) {
				continue;
			}

			$posted = rgpost( 'input_' . $field->id );

			if ( $posted === '' ) {
				$field->failed_validation = true;
				$is_valid = false;
			}
		}

		self::$reached_validation = true;

		$validation_result = array(
			'is_valid' => $is_valid,
			'form' => $form,
			'failed_validation_page' => $source_page,
		);

		$validation_result = gf_apply_filters(
			array( 'gform_validation', $form_id ),
			$validation_result,
			'form-submit'
		);

		return ! empty( $validation_result['is_valid'] );
	}

	/**
	 * GFFormDisplay::handle_submission(): the entry is saved, then notifications
	 * are sent when the entry is not spam. These forms leave the honeypot disabled,
	 * which is a supported form setting, so the spam filter does not run.
	 *
	 * @param array $form Form being saved.
	 */
	public static function handle_submission( array $form ): void {
		$user = wp_get_current_user();
		$form_id = absint( rgar( $form, 'id' ) );
		$entry = array(
			'form_id' => $form_id,
			'user_id' => (int) $user->ID,
			'user_login' => (string) $user->user_login,
			'input_1' => (string) rgpost( 'input_1' ),
		);

		self::$saved_entries[] = $entry;
		self::append_save_log( $entry );

		$is_spam = ! empty( $form['enableHoneypot'] );

		if ( $is_spam ) {
			return;
		}

		$notification = array(
			'form_id' => $form_id,
			'user_id' => (int) $user->ID,
			'user_login' => (string) $user->user_login,
			'event' => 'form_submission',
		);
		self::$notifications[] = $notification;
	}

	/**
	 * GFFormDisplay::get_submission_method(). An unknown value becomes postback,
	 * the first whitelisted method.
	 */
	public static function submission_method(): string {
		$method = rgpost( 'gform_submission_method' );

		return (string) gfedf_whitelist(
			$method,
			array( GFEDF_SUBMISSION_POSTBACK, GFEDF_SUBMISSION_IFRAME, GFEDF_SUBMISSION_AJAX )
		);
	}

	public static function source_page( int $form_id ): int {
		$page_number = rgpost( 'gform_source_page_number_' . $form_id );

		return is_numeric( $page_number ) ? (int) $page_number : 1;
	}

	/**
	 * GFFormDisplay::get_target_page() for a single-page form: a target past the
	 * last page, including the default, becomes 0 and completes the submission.
	 */
	public static function target_page( int $form_id ): int {
		$page_number = rgpost( 'gform_target_page_number_' . $form_id );
		$page_number = is_numeric( $page_number ) ? absint( $page_number ) : 1;
		$max_page_number = 0;

		if ( $page_number > $max_page_number ) {
			return 0;
		}

		return $page_number;
	}

	/**
	 * GFAPI::hydrate_post().
	 *
	 * @param array<string, mixed> $input_values Submitted field values.
	 */
	public static function hydrate_post( int $form_id, array $input_values, int $target_page, int $source_page ): void {
		if ( $input_values !== array() ) {
			$_POST = array_merge( $_POST, $input_values );
		}

		$_POST[ 'is_submit_' . $form_id ] = '1';
		$_POST['gform_submit'] = $form_id;
		$_POST[ 'gform_target_page_number_' . $form_id ] = absint( $target_page );
		$_POST[ 'gform_source_page_number_' . $form_id ] = absint( $source_page );
		$_REQUEST = array_merge( $_REQUEST, $_POST );
	}

	/**
	 * @param array<string, mixed> $entry Saved entry.
	 */
	private static function append_save_log( array $entry ): void {
		$path = getenv( 'GFEDF_SAVE_LOG' );

		if ( ! is_string( $path ) || $path === '' ) {
			return;
		}

		$existing = array();

		if ( is_file( $path ) ) {
			$decoded = json_decode( (string) file_get_contents( $path ), true );
			$existing = is_array( $decoded ) ? $decoded : array();
		}

		$existing[] = $entry;
		file_put_contents( $path, wp_json_encode( $existing ) );
	}

	/**
	 * @param array<string, mixed> $scenario Scenario definition.
	 */
	private static function prepare( array $scenario, bool $is_admin ): void {
		self::reset_runtime_state();
		self::install_catalog();
		gfedf_reset_hooks();
		$GLOBALS['gfedf_force_is_admin'] = $is_admin;
		self::boot_plugin();
		self::register_gravity_forms_hooks();
		self::sign_in( $scenario['user_login'] );

		$page = get_post( self::post_id_for_url( $scenario['page_url'] ) );
		$GLOBALS['post'] = $page;

		$_POST = self::posted_submission( (int) $scenario['form_id'], (string) $scenario['submission_method'] );

		if ( ! empty( $scenario['failure_redirect_url'] ) ) {
			$content = $GLOBALS['post']->post_content;
			$GLOBALS['post']->post_content = str_replace(
				']',
				' failure_redirect_url="' . $scenario['failure_redirect_url'] . '"]',
				$content
			);
		}

		if ( ! empty( $scenario['mint_nonce'] ) ) {
			$nonces = gfedf_issue_login_form_nonces( (int) $scenario['form_id'] );
			$_POST = array_merge( $_POST, $nonces['nonces'] );

			if ( $nonces['ajax_submission_nonce'] !== '' ) {
				$_POST['gform_ajax_nonce'] = $nonces['ajax_submission_nonce'];
			}
		}

		// GF_Ajax_Config::data() prints this nonce for whoever can view the form scripts.
		if ( $scenario['submission_method'] === GFEDF_SUBMISSION_AJAX && is_user_logged_in() ) {
			$_POST['gform_ajax_nonce'] = wp_create_nonce( 'gform_ajax_submission' );
		}

		$_REQUEST = $_POST;
	}

	private static function boot_plugin(): void {
		if ( ! class_exists( 'GFEDF', false ) ) {
			require_once dirname( __DIR__, 2 ) . '/gravityforms-external-data-fields.php';
			return;
		}

		$GLOBALS['gfedf_obj'] = new GFEDF();
	}

	private static function sign_in( string $user_login ): void {
		$user = new Gfedf_Test_User();

		if ( $user_login === '' ) {
			$GLOBALS['gfedf_current_user'] = $user;
			return;
		}

		$user->ID = self::user_id( $user_login );
		$user->user_login = $user_login;
		$GLOBALS['gfedf_current_user'] = $user;
	}

	private static function user_id( string $user_login ): int {
		$ids = array(
			'employee.user' => 11,
			'student.user@my.bellevuecollege.edu' => 22,
			'nonemployee.user' => 33,
		);

		return $ids[ $user_login ] ?? 99;
	}

	/**
	 * @return array<string, string>
	 */
	private static function posted_submission( int $form_id, string $method ): array {
		return array(
			'gform_submit' => (string) $form_id,
			'is_submit_' . $form_id => '1',
			'gform_target_page_number_' . $form_id => '0',
			'gform_source_page_number_' . $form_id => '1',
			'gform_submission_method' => $method,
			'input_1' => 'Request text from the signed-in user',
			'form_id' => (string) $form_id,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function form( int $form_id, bool $uses_external_data, bool $require_login ): array {
		$field = new Gfedf_Test_Field();
		$field->id = 1;
		$field->inputName = $uses_external_data ? 'bc_email' : '';

		return array(
			'id' => $form_id,
			'is_active' => true,
			'is_trash' => false,
			'requireLogin' => $require_login,
			'enableHoneypot' => false,
			'fields' => array( $field ),
		);
	}

	private static function page( int $post_id, string $url, string $content ): object {
		return (object) array(
			'ID' => $post_id,
			'url' => $url,
			'post_content' => $content,
			'post_status' => 'publish',
		);
	}

	private static function post_id_for_url( string $url ): int {
		$post_id = url_to_postid( $url );

		if ( $post_id === 0 ) {
			throw new RuntimeException( 'The scenario page is not in the catalog.' );
		}

		return $post_id;
	}
}

/**
 * @param string $url
 * @return array|false|int|string|null
 */
function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}

/**
 * Scenarios that must run in a separate process (REST_REQUEST, or exit after a redirect).
 *
 * @return array<string, mixed>
 */
function gfedf_run_named_scenario( string $name ): array {
	$scenarios = array(
		'rest-external-no-record' => array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL,
			'submission_method' => GFEDF_SUBMISSION_POSTBACK,
			'mint_nonce' => false,
		),
		'rest-external-student' => array(
			'user_login' => 'student.user@my.bellevuecollege.edu',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL,
			'submission_method' => GFEDF_SUBMISSION_POSTBACK,
			'mint_nonce' => false,
		),
		'rest-employee-non-employee' => array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
			'submission_method' => GFEDF_SUBMISSION_POSTBACK,
			'mint_nonce' => false,
		),
		'rest-employee-allowed' => array(
			'user_login' => 'employee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
			'submission_method' => GFEDF_SUBMISSION_POSTBACK,
			'mint_nonce' => false,
		),
		'redirect-non-employee' => array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
			'submission_method' => GFEDF_SUBMISSION_POSTBACK,
			'mint_nonce' => true,
			'failure_redirect_url' => 'https://www.bellevuecollege.edu/denied',
		),
	);

	if ( ! isset( $scenarios[ $name ] ) ) {
		throw new RuntimeException( 'Unknown scenario.' );
	}

	if ( str_starts_with( $name, 'rest-' ) ) {
		return GfedfSubmissionHarness::rest( $scenarios[ $name ] );
	}

	return GfedfSubmissionHarness::front_end( $scenarios[ $name ] );
}
