<?php
/**
 * Employee-only Gravity Forms shortcodes must be enforced for the form the
 * page actually renders.
 *
 * WordPress renders every registered shortcode and accepts double quotes,
 * single quotes, and unquoted attributes. A visitor who is not an employee
 * must not receive a form whose own allow value is employees, and must still
 * receive a form on the same page that does not set that restriction.
 *
 * Run:
 *   php tests/employee-form-restriction-test.php
 */

ini_set( 'display_errors', 'stderr' );

const PUBLIC_FORM_ID = 10;
const EMPLOYEE_FORM_ID = 20;
const SECOND_EMPLOYEE_FORM_ID = 21;

const STUDENT_USERNAME = 'student@my.bellevuecollege.edu';
const EMPLOYEE_USERNAME = 'employee@bellevuecollege.edu';
const OTHER_USERNAME = 'visitor@bellevuecollege.edu';

/**
 * @return array
 */
function employee_restriction_cases() {
	$public = '[gravityform id="' . PUBLIC_FORM_ID . '" title="true"]';
	$employee_double = '[gravityform id="' . EMPLOYEE_FORM_ID . '" allow="employees"]';
	$caption = '[caption id="attachment_1" align="alignnone" width="300"]photo[/caption]';
	$gallery = '[gallery ids="1,2,3"]';

	return array(
		array(
			'name' => 'double quoted allow on the only shortcode blocks an anonymous visitor',
			'content' => $employee_double,
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array(),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'double quoted allow on the only shortcode redirects a logged-in student',
			'content' => $employee_double,
			'logged_in' => true,
			'username' => STUDENT_USERNAME,
			'role' => 'student',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'redirected' => true,
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
			'shown_forms' => array(),
		),
		array(
			'name' => 'a logged-in employee still receives the employee form',
			'content' => $employee_double,
			'logged_in' => true,
			'username' => EMPLOYEE_USERNAME,
			'role' => 'employee',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array( EMPLOYEE_FORM_ID ),
			'withheld_forms' => array(),
		),
		array(
			'name' => 'a form without allow is shown to an anonymous visitor',
			'content' => $public,
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( PUBLIC_FORM_ID ),
			'redirected' => false,
			'shown_forms' => array( PUBLIC_FORM_ID ),
			'withheld_forms' => array(),
		),
		array(
			'name' => 'a form without allow does not redirect a logged-in student',
			'content' => $public,
			'logged_in' => true,
			'username' => STUDENT_USERNAME,
			'role' => 'student',
			'form_ids' => array( PUBLIC_FORM_ID ),
			'redirected' => false,
			'shown_forms' => array( PUBLIC_FORM_ID ),
			'withheld_forms' => array(),
		),
		array(
			'name' => 'allow after a caption shortcode still blocks an anonymous visitor',
			'content' => $caption . "\n" . $employee_double,
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array(),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'allow after a gallery shortcode still blocks the gravityforms shortcode',
			'content' => $gallery . "\n" . '[gravityforms id="' . SECOND_EMPLOYEE_FORM_ID . '" allow="employees"]',
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( SECOND_EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( SECOND_EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array(),
			'withheld_forms' => array( SECOND_EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'single quoted allow blocks an anonymous visitor',
			'content' => "[gravityform id='20' allow='employees']",
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array(),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'unquoted allow blocks an anonymous visitor',
			'content' => '[gravityform id=20 allow=employees]',
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array(),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'capitalized Employees after a caption is still employee-only',
			'content' => $caption . '[gravityform id="20" allow="Employees"]',
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'Employees' ),
			'redirected' => false,
			'shown_forms' => array(),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'a later employee form is withheld and an earlier public form is shown',
			'content' => $public . "\n" . "[gravityform id='20' allow='employees']",
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( PUBLIC_FORM_ID, EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array( PUBLIC_FORM_ID ),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'an earlier employee form does not withhold a later public form',
			'content' => $employee_double . "\n" . $public,
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( EMPLOYEE_FORM_ID, PUBLIC_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array( PUBLIC_FORM_ID ),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
		array(
			'name' => 'a logged-in student is redirected when the employee form is not first',
			'content' => $caption . "\n" . $public . "\n" . '[gravityform allow="employees" id="20"]',
			'logged_in' => true,
			'username' => STUDENT_USERNAME,
			'role' => 'student',
			'form_ids' => array( PUBLIC_FORM_ID, EMPLOYEE_FORM_ID ),
			'redirected' => true,
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
			'shown_forms' => array(),
		),
		array(
			'name' => 'a logged-in non-employee account is redirected for a single quoted allow',
			'content' => $gallery . "\n" . "[gravityforms id='20' allow='employees' failure_redirect_url='https://www.bellevuecollege.edu/staff-only']",
			'logged_in' => true,
			'username' => OTHER_USERNAME,
			'role' => 'not_employee',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'redirected' => true,
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
			'shown_forms' => array(),
		),
		array(
			'name' => 'an employee still receives a form whose allow value is single quoted',
			'content' => "[gravityform id='20' allow='employees']",
			'logged_in' => true,
			'username' => EMPLOYEE_USERNAME,
			'role' => 'employee',
			'form_ids' => array( EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array( EMPLOYEE_FORM_ID ),
			'withheld_forms' => array(),
		),
		array(
			'name' => 'unquoted allow on a later form withholds only that form from submission',
			'content' => '[gravityform id=10 title=true][gravityform id=20 allow=employees]',
			'logged_in' => false,
			'role' => 'anonymous',
			'form_ids' => array( PUBLIC_FORM_ID, EMPLOYEE_FORM_ID ),
			'wordpress_saw_allow' => array( EMPLOYEE_FORM_ID => 'employees' ),
			'redirected' => false,
			'shown_forms' => array( PUBLIC_FORM_ID ),
			'withheld_forms' => array( EMPLOYEE_FORM_ID ),
		),
	);
}

/**
 * @param array $case Case description.
 * @return array
 */
function run_employee_restriction_case( $case ) {
	$runner = __DIR__ . '/run-employee-restriction-case.php';
	$command = array( PHP_BINARY, $runner );
	$pipes = array();
	$process = proc_open(
		$command,
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		dirname( __DIR__ )
	);

	if ( ! is_resource( $process ) ) {
		return array( 'error' => 'Could not start the case runner.' );
	}

	fwrite( $pipes[0], json_encode( $case ) );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );

	$decoded = json_decode( $stdout, true );
	if ( ! is_array( $decoded ) ) {
		return array(
			'error' => 'Case runner did not return JSON.',
			'stdout' => $stdout,
			'stderr' => $stderr,
		);
	}

	$decoded['stderr'] = $stderr;
	return $decoded;
}

/**
 * @param int   $form_id Form id.
 * @param array $result  Runner result.
 * @return bool
 */
function rendered_contains_form( $form_id, $result ) {
	$rendered = isset( $result['rendered'] ) ? $result['rendered'] : '';
	return strpos( $rendered, 'id="gform_' . (int) $form_id . '"' ) !== false;
}

/**
 * @param int   $form_id Form id.
 * @param array $result  Runner result.
 * @return bool|null
 */
function submission_is_valid( $form_id, $result ) {
	$key = (string) (int) $form_id;
	if ( ! isset( $result['validation'][ $key ] ) ) {
		return null;
	}

	return ! empty( $result['validation'][ $key ]['is_valid'] );
}

/**
 * @param array $case   Expected request.
 * @param array $result Runner result.
 * @return string[]
 */
function employee_restriction_failures( $case, $result ) {
	$failures = array();

	if ( ! empty( $result['error'] ) ) {
		$failures[] = 'runner error: ' . $result['error'];
		if ( ! empty( $result['stderr'] ) ) {
			$failures[] = 'stderr: ' . trim( $result['stderr'] );
		}
		return $failures;
	}

	$redirected = ! empty( $result['redirected'] );
	if ( $case['redirected'] !== $redirected ) {
		$failures[] = $case['redirected']
			? 'expected the non-employee to be redirected'
			: 'expected this request not to redirect, location=' . (string) $result['location'];
	}

	if ( $redirected && $case['redirected'] ) {
		$location = (string) $result['location'];
		$host = parse_url( $location, PHP_URL_HOST );
		if ( $host !== 'www.bellevuecollege.edu' ) {
			$failures[] = 'redirect left bellevuecollege.edu: ' . $location;
		}
		foreach ( $case['withheld_forms'] as $form_id ) {
			if ( rendered_contains_form( $form_id, $result ) ) {
				$failures[] = 'form ' . $form_id . ' was rendered after the redirect';
			}
		}
	}

	if ( ! $redirected ) {
		foreach ( $case['withheld_forms'] as $form_id ) {
			if ( rendered_contains_form( $form_id, $result ) ) {
				$failures[] = 'form ' . $form_id . ' markup was shown';
			}
			$is_valid = submission_is_valid( $form_id, $result );
			if ( $is_valid !== false ) {
				$failures[] = 'form ' . $form_id . ' submission was accepted';
			}
		}

		foreach ( $case['shown_forms'] as $form_id ) {
			if ( ! rendered_contains_form( $form_id, $result ) ) {
				$failures[] = 'form ' . $form_id . ' markup was withheld';
			}
			$is_valid = submission_is_valid( $form_id, $result );
			if ( $is_valid !== true ) {
				$failures[] = 'form ' . $form_id . ' submission was rejected';
			}
		}
	}

	if ( isset( $case['wordpress_saw_allow'] ) && ! $redirected ) {
		foreach ( $case['wordpress_saw_allow'] as $form_id => $allow_value ) {
			$seen = isset( $result['allow_seen'][ (string) $form_id ] )
				? $result['allow_seen'][ (string) $form_id ]
				: null;
			if ( $seen !== $allow_value ) {
				$failures[] = 'WordPress did not render form ' . $form_id . ' with allow=' . $allow_value;
			}
		}
	}

	return $failures;
}

$failed_cases = 0;
foreach ( employee_restriction_cases() as $case ) {
	$result = run_employee_restriction_case( $case );
	$failures = employee_restriction_failures( $case, $result );
	if ( $failures === array() ) {
		echo 'PASS ' . $case['name'] . PHP_EOL;
		continue;
	}

	$failed_cases++;
	echo 'FAIL ' . $case['name'] . PHP_EOL;
	foreach ( $failures as $failure ) {
		echo '  - ' . $failure . PHP_EOL;
	}
}

if ( $failed_cases > 0 ) {
	echo $failed_cases . " case(s) failed.\n";
	exit( 1 );
}

echo "All employee restriction cases passed.\n";
exit( 0 );
