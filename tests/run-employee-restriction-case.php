<?php
/**
 * Runs one employee-restriction request and prints a JSON result.
 *
 * The plugin calls exit() after wp_safe_redirect(). The shutdown function
 * still prints the result, including a redirect that ended the request.
 */

ini_set( 'display_errors', 'stderr' );
error_reporting( E_ALL );

$case = json_decode( stream_get_contents( STDIN ), true );
if ( ! is_array( $case ) ) {
	fwrite( STDERR, "Case JSON is missing.\n" );
	exit( 2 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'GFEDF_DATA_API_URL', 'https://data-api.test/' );
define( 'GFEDF_DATA_API_CLIENT_ID', 'placeholder-client-id' );
define( 'GFEDF_DATA_API_CLIENT_KEY', 'placeholder-client-key' );
define( 'GFEDF_DEFAULT_REDIRECT_URL', 'https://www.bellevuecollege.edu/employees-only' );

$GLOBALS['gfedf_test_result'] = array(
	'redirected' => false,
	'location' => null,
	'rendered' => null,
	'validation' => array(),
	'allow_seen' => array(),
	'completed' => false,
	'error' => null,
);

register_shutdown_function(
	function () {
		$result = $GLOBALS['gfedf_test_result'];
		$last_error = error_get_last();
		$fatal_types = array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_USER_ERROR );
		if ( is_array( $last_error ) && in_array( $last_error['type'], $fatal_types, true ) ) {
			$result['error'] = $last_error['message'];
		}

		echo json_encode( $result );
	}
);

require_once __DIR__ . '/support/harness.php';

try {
	gfedf_test_run( $case );
} catch ( Throwable $error ) {
	$GLOBALS['gfedf_test_result']['error'] = $error->getMessage();
	$GLOBALS['gfedf_test_result']['completed'] = true;
}
