<?php
/**
 * Run the external-identity submission tests.
 *
 * Usage, from the plugin root:
 * php tests/run-external-identity-submission-tests.php
 */

require_once __DIR__ . '/ExternalIdentitySubmissionTest.php';

$tests = array(
	'test_display_populates_student_identity_from_the_data_api',
	'test_display_populates_employee_identity_when_the_user_has_no_student_record',
	'test_display_prefers_the_student_record_when_both_records_exist',
	'test_matching_student_post_is_stored_and_emailed',
	'test_visible_student_fields_reject_or_replace_attacker_identity',
	'test_hidden_student_fields_reject_or_replace_attacker_identity',
	'test_administrative_student_fields_reject_or_replace_attacker_identity',
	'test_employee_fields_reject_or_replace_attacker_identity',
	'test_both_records_keep_the_student_identity_when_the_post_is_changed',
	'test_user_without_a_college_record_cannot_store_a_chosen_id',
	'test_logged_out_visitor_does_not_store_an_entry',
);

$failed = 0;
foreach ( $tests as $test ) {
	try {
		$test();
		echo 'PASS ' . $test . PHP_EOL;
	} catch ( Throwable $error ) {
		$failed++;
		echo 'FAIL ' . $test . PHP_EOL;
		echo '     ' . $error->getMessage() . PHP_EOL;
	}
}

echo PHP_EOL . ( count( $tests ) - $failed ) . ' passed, ' . $failed . ' failed.' . PHP_EOL;
exit( $failed > 0 ? 1 : 0 );
