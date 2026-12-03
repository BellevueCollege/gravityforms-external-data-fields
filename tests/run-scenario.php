<?php
/**
 * Runs one submission scenario in its own process.
 *
 * REST scenarios define REST_REQUEST the way wp-includes/rest-api.php rest_api_loaded() does,
 * before the submission is processed. The redirect scenario may exit inside the plugin.
 */

$scenario_name = $argv[1] ?? '';

if ( str_starts_with( $scenario_name, 'rest-' ) ) {
	define( 'REST_REQUEST', true );
}

require_once __DIR__ . '/bootstrap.php';

$result = gfedf_run_named_scenario( $scenario_name );
echo wp_json_encode( $result );
