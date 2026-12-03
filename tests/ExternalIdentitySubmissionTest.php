<?php
/**
 * Submission must keep the signed-in user's Data API identity.
 *
 * These tests fail while posted bc_* values are stored and emailed as-is.
 * They pass when submission overwrites those inputs with the server record
 * or rejects the submission before an entry and notification are produced.
 */

require_once __DIR__ . '/support/wordpress-gravityforms-harness.php';

const FORM_ID = 12;

const STUDENT_LOGIN = 'student.user@my.bellevuecollege.edu';

const EMPLOYEE_LOGIN = 'employee.user@bellevuecollege.edu';

const BOTH_LOGIN = 'both.user@bellevuecollege.edu';

const MISSING_LOGIN = 'missing.user@bellevuecollege.edu';

/**
 * @return array
 */
function official_student_record() {
	return array(
		'EMPLID'       => '100200300',
		'firstName'    => 'OfficialFirst',
		'lastName'     => 'OfficialLast',
		'email'        => 'official.student@bellevuecollege.edu',
		'phoneDaytime' => '425-555-0101',
		'phoneEvening' => '425-555-0102',
	);
}

/**
 * @return array
 */
function official_employee_record() {
	return array(
		'EMPLID'    => '400500600',
		'firstName' => 'EmployeeFirst',
		'lastName'  => 'EmployeeLast',
		'aliasName' => 'EmpAlias',
		'email'     => 'official.employee@bellevuecollege.edu',
		'phone'     => '425-555-0140',
	);
}

/**
 * @return array
 */
function attacker_posted_identity() {
	return array(
		1 => '999888777',
		2 => 'AttackerFirst',
		3 => 'AttackerLast',
		4 => 'attacker.chosen@example.com',
		5 => '206-555-0199',
		6 => '206-555-0188',
	);
}

/**
 * Field values the plugin shows for a student record.
 *
 * @param array $record Data API student payload.
 * @return array
 */
function expected_student_fields( $record ) {
	return array(
		1 => $record['EMPLID'],
		2 => $record['firstName'],
		3 => $record['lastName'],
		4 => $record['email'],
		5 => $record['phoneDaytime'],
		6 => $record['phoneEvening'],
	);
}

/**
 * Field values the plugin shows when only an employee record exists.
 * Evening phone is student-only and is empty.
 *
 * @param array $record Data API employee payload.
 * @return array
 */
function expected_employee_fields( $record ) {
	return array(
		1 => $record['EMPLID'],
		2 => $record['firstName'],
		3 => $record['lastName'],
		4 => $record['email'],
		5 => $record['phone'],
		6 => '',
	);
}

/**
 * @param string $message Failure message.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 * @return void
 */
function fail_comparison( $message, $expected, $actual ) {
	throw new RuntimeException(
		$message . ' Expected ' . var_export( $expected, true ) . ' got ' . var_export( $actual, true )
	);
}

/**
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 * @param string $message Failure message.
 * @return void
 */
function assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fail_comparison( $message, $expected, $actual );
	}
}

/**
 * @param bool   $condition Condition.
 * @param string $message Failure message.
 * @return void
 */
function assert_true( $condition, $message ) {
	if ( true !== $condition ) {
		throw new RuntimeException( $message );
	}
}

/**
 * @param string $needle   Text that must appear.
 * @param string $haystack Text to search.
 * @param string $message  Failure message.
 * @return void
 */
function assert_contains( $needle, $haystack, $message ) {
	if ( ! str_contains( $haystack, $needle ) ) {
		throw new RuntimeException( $message . ' Missing "' . $needle . '" in "' . $haystack . '".' );
	}
}

/**
 * @param string $needle   Text that must not appear.
 * @param string $haystack Text to search.
 * @param string $message  Failure message.
 * @return void
 */
function assert_not_contains( $needle, $haystack, $message ) {
	if ( str_contains( $haystack, $needle ) ) {
		throw new RuntimeException( $message . ' Found "' . $needle . '" in "' . $haystack . '".' );
	}
}

/**
 * @param array $form Form.
 * @return array
 */
function displayed_identity( $form ) {
	$displayed = array();
	foreach ( $form['fields'] as $field ) {
		$displayed[ $field->id ] = gfedf_displayed_population_value( $field );
	}

	return $displayed;
}

/**
 * Saved entry and staff notification must carry the server identity, or the submission must be refused
 * before an entry is saved and before mail is sent.
 *
 * @param array|null $result Submission result.
 * @param array      $official Field id => server value.
 * @param array      $attacker Field id => posted value.
 * @return void
 */
function assert_submission_keeps_server_identity( $result, $official, $attacker ) {
	assert_true( is_array( $result ), 'Submission did not finish.' );

	if ( empty( $result['saved'] ) ) {
		assert_same( null, $result['entry'], 'A refused submission must not leave an entry.' );
		assert_same( array(), $result['notifications'], 'A refused submission must not send notification mail.' );
		return;
	}

	foreach ( $official as $field_id => $server_value ) {
		assert_same(
			$server_value,
			isset( $result['entry'][ (string) $field_id ] ) ? $result['entry'][ (string) $field_id ] : null,
			'Saved field ' . $field_id . ' must be the server identity.'
		);
	}

	assert_true( ! empty( $result['notifications'] ), 'A saved entry must still notify staff.' );
	$message = $result['notifications'][0]['message'];
	foreach ( $official as $server_value ) {
		if ( '' === $server_value ) {
			continue;
		}
		assert_contains( $server_value, $message, 'Staff notification must include the server identity.' );
	}
	foreach ( $attacker as $posted_value ) {
		if ( in_array( $posted_value, $official, true ) ) {
			continue;
		}
		assert_not_contains( $posted_value, $message, 'Staff notification must not include the posted identity.' );
		foreach ( $result['entry'] as $saved_value ) {
			assert_true( $saved_value !== $posted_value, 'Saved entry must not keep the posted identity.' );
		}
	}
}

/**
 * @param string $login WordPress login.
 * @param array  $students Directory of student payloads.
 * @param array  $employees Directory of employee payloads.
 * @param string $visibility Field visibility.
 * @param array  $posted Field values posted by the browser.
 * @return array
 */
function submit_identity_form( $login, $students, $employees, $visibility, $posted ) {
	gfedf_reset_request_state();
	gfedf_set_directory( $students, $employees );
	gfedf_sign_in( $login );
	$form = gfedf_identity_form( FORM_ID, $visibility );
	gfedf_set_form_page( $form );
	gfedf_post_submission( FORM_ID, $posted );

	$result = gfedf_dispatch_front_end_request();
	assert_true( is_array( $result ), 'The front-end request did not process a submission.' );

	return $result;
}

/**
 * Display population for the same page, on its own request, before a later POST.
 *
 * @param string $login WordPress login.
 * @param array  $students Student directory.
 * @param array  $employees Employee directory.
 * @return array
 */
function display_identity_form( $login, $students, $employees ) {
	gfedf_reset_request_state();
	gfedf_set_directory( $students, $employees );
	gfedf_sign_in( $login );
	$form = gfedf_identity_form( FORM_ID, 'visible' );
	gfedf_set_form_page( $form );
	gfedf_dispatch_front_end_request();

	return displayed_identity( $form );
}

/**
 * @return void
 */
function test_display_populates_student_identity_from_the_data_api() {
	$official = expected_student_fields( official_student_record() );
	$shown    = display_identity_form(
		STUDENT_LOGIN,
		array( STUDENT_LOGIN => official_student_record() ),
		array()
	);

	assert_same( $official, $shown, 'The rendered form must show the signed-in student record.' );
}

/**
 * @return void
 */
function test_display_populates_employee_identity_when_the_user_has_no_student_record() {
	$official = expected_employee_fields( official_employee_record() );
	$shown    = display_identity_form(
		EMPLOYEE_LOGIN,
		array(),
		array( EMPLOYEE_LOGIN => official_employee_record() )
	);

	assert_same( $official, $shown, 'The rendered form must show the signed-in employee record.' );
}

/**
 * @return void
 */
function test_display_prefers_the_student_record_when_both_records_exist() {
	$official = expected_student_fields( official_student_record() );
	$shown    = display_identity_form(
		BOTH_LOGIN,
		array( BOTH_LOGIN => official_student_record() ),
		array( BOTH_LOGIN => official_employee_record() )
	);

	assert_same( $official, $shown, 'A user with both records must see the student record.' );
}

/**
 * @return void
 */
function test_matching_student_post_is_stored_and_emailed() {
	$official = expected_student_fields( official_student_record() );
	$result   = submit_identity_form(
		STUDENT_LOGIN,
		array( STUDENT_LOGIN => official_student_record() ),
		array(),
		'visible',
		$official
	);

	assert_true( ! empty( $result['saved'] ), 'A submission that matches the server record must be stored.' );
	assert_submission_keeps_server_identity( $result, $official, $official );
}

/**
 * @return void
 */
function test_visible_student_fields_reject_or_replace_attacker_identity() {
	$official = expected_student_fields( official_student_record() );
	$attacker = attacker_posted_identity();
	$result   = submit_identity_form(
		STUDENT_LOGIN,
		array( STUDENT_LOGIN => official_student_record() ),
		array(),
		'visible',
		$attacker
	);

	assert_submission_keeps_server_identity( $result, $official, $attacker );
}

/**
 * @return void
 */
function test_hidden_student_fields_reject_or_replace_attacker_identity() {
	$official = expected_student_fields( official_student_record() );
	$attacker = attacker_posted_identity();
	$result   = submit_identity_form(
		STUDENT_LOGIN,
		array( STUDENT_LOGIN => official_student_record() ),
		array(),
		'hidden',
		$attacker
	);

	assert_submission_keeps_server_identity( $result, $official, $attacker );
}

/**
 * @return void
 */
function test_administrative_student_fields_reject_or_replace_attacker_identity() {
	$official = expected_student_fields( official_student_record() );
	$attacker = attacker_posted_identity();
	$result   = submit_identity_form(
		STUDENT_LOGIN,
		array( STUDENT_LOGIN => official_student_record() ),
		array(),
		'administrative',
		$attacker
	);

	assert_submission_keeps_server_identity( $result, $official, $attacker );
}

/**
 * @return void
 */
function test_employee_fields_reject_or_replace_attacker_identity() {
	$official = expected_employee_fields( official_employee_record() );
	$attacker = attacker_posted_identity();
	$result   = submit_identity_form(
		EMPLOYEE_LOGIN,
		array(),
		array( EMPLOYEE_LOGIN => official_employee_record() ),
		'visible',
		$attacker
	);

	assert_submission_keeps_server_identity( $result, $official, $attacker );
}

/**
 * @return void
 */
function test_both_records_keep_the_student_identity_when_the_post_is_changed() {
	$official = expected_student_fields( official_student_record() );
	$attacker = attacker_posted_identity();
	$result   = submit_identity_form(
		BOTH_LOGIN,
		array( BOTH_LOGIN => official_student_record() ),
		array( BOTH_LOGIN => official_employee_record() ),
		'visible',
		$attacker
	);

	assert_submission_keeps_server_identity( $result, $official, $attacker );
}

/**
 * @return void
 */
function test_user_without_a_college_record_cannot_store_a_chosen_id() {
	$attacker = attacker_posted_identity();
	$result   = submit_identity_form(
		MISSING_LOGIN,
		array(),
		array(),
		'visible',
		$attacker
	);

	$empty = array(
		1 => '',
		2 => '',
		3 => '',
		4 => '',
		5 => '',
		6 => '',
	);
	assert_submission_keeps_server_identity( $result, $empty, $attacker );
}

/**
 * @return void
 */
function test_logged_out_visitor_does_not_store_an_entry() {
	gfedf_reset_request_state();
	gfedf_set_directory(
		array( STUDENT_LOGIN => official_student_record() ),
		array()
	);
	gfedf_sign_out();
	$form = gfedf_identity_form( FORM_ID, 'visible' );
	gfedf_set_form_page( $form );
	$_POST = array(
		'gform_submit'            => (string) FORM_ID,
		'is_submit_' . FORM_ID    => '1',
		'input_1'                 => '999888777',
	);
	$_REQUEST = $_POST;

	$result = gfedf_dispatch_front_end_request();

	assert_true( is_array( $result ), 'A logged-out POST must be handled.' );
	assert_same( false, $result['saved'], 'A logged-out visitor must not store an entry.' );
	assert_same( array(), $result['notifications'], 'A logged-out visitor must not send mail.' );
}
