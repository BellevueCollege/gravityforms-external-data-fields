<?php

use PHPUnit\Framework\TestCase;

/**
 * Logged-in users who are not employees, and signed-in users with no college record,
 * must not be able to store an entry or send notifications for a form this plugin restricts.
 *
 * Gravity Forms 3.2.3.1 accepts the submission from maybe_process_form on wp and admin_init
 * at priority 9, and from wp_ajax_gform_submit_form after that. REST submissions are served
 * from parse_request, before wp. The login nonce is minted for any logged-in user by
 * GF_Ajax_Handler::get_require_login_auth_data(); it does not check the college record.
 */
class EmployeeFormSubmissionGateTest extends TestCase {

	public function testNonEmployeePagePostbackDoesNotStoreOrNotify(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testStudentPagePostbackDoesNotStoreEmployeeForm(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'student.user@my.bellevuecollege.edu',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testNonEmployeeIframeSubmissionDoesNotStoreOrNotify(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
			'submission_method' => GFEDF_SUBMISSION_IFRAME,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testUserWithoutCollegeRecordCannotSubmitExternalDataShortcode(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testUserWithoutCollegeRecordCannotSubmitExternalDataBlock(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL_BLOCK,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testEmployeeCanSubmitEmployeeForm(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'employee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
		) ) );

		$this->assertSubmissionAccepted( $result, GFEDF_FORM_EMPLOYEE, 'employee.user' );
	}

	public function testStudentCanSubmitExternalDataForm(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'student.user@my.bellevuecollege.edu',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL,
		) ) );

		$this->assertSubmissionAccepted(
			$result,
			GFEDF_FORM_EXTERNAL,
			'student.user@my.bellevuecollege.edu'
		);
	}

	public function testNonEmployeeCanSubmitUnrestrictedForm(): void {
		$result = GfedfSubmissionHarness::front_end( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_PUBLIC,
			'page_url' => GFEDF_PAGE_PUBLIC,
			'mint_nonce' => false,
		) ) );

		$this->assertSubmissionAccepted( $result, GFEDF_FORM_PUBLIC, 'nonemployee.user' );
	}

	public function testAjaxNonEmployeeDoesNotStoreEmployeeForm(): void {
		$result = GfedfSubmissionHarness::admin_ajax( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
			'submission_method' => GFEDF_SUBMISSION_AJAX,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testAjaxEmployeeCanSubmitEmployeeForm(): void {
		$result = GfedfSubmissionHarness::admin_ajax( $this->scenario( array(
			'user_login' => 'employee.user',
			'form_id' => GFEDF_FORM_EMPLOYEE,
			'page_url' => GFEDF_PAGE_EMPLOYEE,
			'submission_method' => GFEDF_SUBMISSION_AJAX,
		) ) );

		$this->assertSubmissionAccepted( $result, GFEDF_FORM_EMPLOYEE, 'employee.user' );
	}

	public function testAjaxUserWithoutRecordDoesNotStoreExternalDataForm(): void {
		$result = GfedfSubmissionHarness::admin_ajax( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL,
			'submission_method' => GFEDF_SUBMISSION_AJAX,
		) ) );

		$this->assertSubmissionRejected( $result );
	}

	public function testAjaxStudentCanSubmitExternalDataForm(): void {
		$result = GfedfSubmissionHarness::admin_ajax( $this->scenario( array(
			'user_login' => 'student.user@my.bellevuecollege.edu',
			'form_id' => GFEDF_FORM_EXTERNAL,
			'page_url' => GFEDF_PAGE_EXTERNAL,
			'submission_method' => GFEDF_SUBMISSION_AJAX,
		) ) );

		$this->assertSubmissionAccepted(
			$result,
			GFEDF_FORM_EXTERNAL,
			'student.user@my.bellevuecollege.edu'
		);
	}

	public function testAjaxNonEmployeeCanSubmitUnrestrictedForm(): void {
		$result = GfedfSubmissionHarness::admin_ajax( $this->scenario( array(
			'user_login' => 'nonemployee.user',
			'form_id' => GFEDF_FORM_PUBLIC,
			'page_url' => GFEDF_PAGE_PUBLIC,
			'submission_method' => GFEDF_SUBMISSION_AJAX,
			'mint_nonce' => false,
		) ) );

		$this->assertSubmissionAccepted( $result, GFEDF_FORM_PUBLIC, 'nonemployee.user' );
	}

	public function testRestUserWithoutRecordDoesNotStoreExternalDataForm(): void {
		$result = $this->runIsolatedScenario( 'rest-external-no-record' );

		$this->assertSubmissionRejected( $result );
	}

	public function testRestStudentCanSubmitExternalDataForm(): void {
		$result = $this->runIsolatedScenario( 'rest-external-student' );

		$this->assertSubmissionAccepted(
			$result,
			GFEDF_FORM_EXTERNAL,
			'student.user@my.bellevuecollege.edu'
		);
	}

	public function testRestNonEmployeeDoesNotStoreEmployeeForm(): void {
		$result = $this->runIsolatedScenario( 'rest-employee-non-employee' );

		$this->assertSubmissionRejected( $result );
	}

	public function testRestEmployeeCanSubmitEmployeeForm(): void {
		$result = $this->runIsolatedScenario( 'rest-employee-allowed' );

		$this->assertSubmissionAccepted( $result, GFEDF_FORM_EMPLOYEE, 'employee.user' );
	}

	public function testRedirectDoesNotStoreEntryBeforeLeaving(): void {
		$log_path = tempnam( sys_get_temp_dir(), 'gfedf-save-' );
		file_put_contents( $log_path, '[]' );

		$command = sprintf(
			'GFEDF_SAVE_LOG=%s %s %s redirect-non-employee',
			escapeshellarg( $log_path ),
			escapeshellarg( PHP_BINARY ),
			escapeshellarg( __DIR__ . '/run-scenario.php' )
		);

		$output = array();
		$exit_code = 0;
		exec( $command . ' 2>&1', $output, $exit_code );

		$saved = json_decode( (string) file_get_contents( $log_path ), true );
		unlink( $log_path );

		$this->assertIsArray( $saved, implode( "\n", $output ) );
		$this->assertSame( array(), $saved, implode( "\n", $output ) );
	}

	/**
	 * @param array<string, mixed> $result Harness outcome.
	 */
	private function assertSubmissionRejected( array $result ): void {
		$this->assertTrue( $result['reached_validation'] );
		$this->assertFalse( $result['nonce_rejected'] );
		$this->assertSame( array(), $result['saved_entries'] );
		$this->assertSame( array(), $result['notifications'] );
	}

	/**
	 * @param array<string, mixed> $result Harness outcome.
	 */
	private function assertSubmissionAccepted( array $result, int $form_id, string $user_login ): void {
		$this->assertTrue( $result['reached_validation'] );
		$this->assertFalse( $result['nonce_rejected'] );
		$this->assertCount( 1, $result['saved_entries'] );
		$this->assertSame( $form_id, $result['saved_entries'][0]['form_id'] );
		$this->assertSame( $user_login, $result['saved_entries'][0]['user_login'] );
		$this->assertSame( 'Request text from the signed-in user', $result['saved_entries'][0]['input_1'] );
		$this->assertCount( 1, $result['notifications'] );
		$this->assertSame( $form_id, $result['notifications'][0]['form_id'] );
		$this->assertSame( $user_login, $result['notifications'][0]['user_login'] );
	}

	/**
	 * @param array<string, mixed> $overrides Scenario fields.
	 * @return array<string, mixed>
	 */
	private function scenario( array $overrides ): array {
		return array_merge(
			array(
				'user_login' => 'nonemployee.user',
				'form_id' => GFEDF_FORM_EMPLOYEE,
				'page_url' => GFEDF_PAGE_EMPLOYEE,
				'submission_method' => GFEDF_SUBMISSION_POSTBACK,
				'mint_nonce' => true,
				'failure_redirect_url' => '',
			),
			$overrides
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function runIsolatedScenario( string $name ): array {
		$command = sprintf(
			'%s %s %s',
			escapeshellarg( PHP_BINARY ),
			escapeshellarg( __DIR__ . '/run-scenario.php' ),
			escapeshellarg( $name )
		);

		$output = array();
		$exit_code = 0;
		exec( $command . ' 2>&1', $output, $exit_code );
		$encoded = implode( "\n", $output );

		$this->assertSame( 0, $exit_code, $encoded );
		$decoded = json_decode( $encoded, true );
		$this->assertIsArray( $decoded, $encoded );

		return $decoded;
	}
}
