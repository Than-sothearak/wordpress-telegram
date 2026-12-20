<?php
/** Unit tests for Telegram initData validation. Run with the WordPress PHPUnit test suite. */

class TMC_Init_Data_Test extends WP_UnitTestCase {
	private $token = '123456:unit-test-secret';

	private function signed_data( $auth_date, $user_json = '{"id":987654321,"first_name":"Test"}' ) {
		$params = array(
			'auth_date' => (string) $auth_date,
			'query_id'  => 'AAE-test-query',
			'user'      => $user_json,
		);
		ksort( $params, SORT_STRING );
		$lines  = array();
		foreach ( $params as $key => $value ) {
			$lines[] = $key . '=' . $value;
		}
		$secret         = hash_hmac( 'sha256', $this->token, 'WebAppData', true );
		$params['hash'] = hash_hmac( 'sha256', implode( "\n", $lines ), $secret );
		return http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	public function test_accepts_valid_telegram_hmac() {
		$result = TMC_Login::verify_init_data( $this->signed_data( 1000 ), $this->token, 1100 );
		$this->assertNotWPError( $result );
		$this->assertSame( '987654321', $result['id'] );
	}

	public function test_rejects_tampered_data() {
		$data   = $this->signed_data( 1000 );
		$data   = str_replace( 'Test', 'Evil', $data );
		$result = TMC_Login::verify_init_data( $data, $this->token, 1100 );
		$this->assertWPError( $result );
	}

	public function test_rejects_expired_data() {
		$result = TMC_Login::verify_init_data( $this->signed_data( 1000 ), $this->token, 1301 );
		$this->assertWPError( $result );
		$this->assertSame( 'tmc_expired_init_data', $result->get_error_code() );
	}

	public function test_rejects_future_auth_date_beyond_clock_skew() {
		$result = TMC_Login::verify_init_data( $this->signed_data( 1061 ), $this->token, 1000 );
		$this->assertWPError( $result );
	}

	public function test_rejects_duplicate_query_keys() {
		$data   = $this->signed_data( 1000 ) . '&auth_date=1000';
		$result = TMC_Login::verify_init_data( $data, $this->token, 1100 );
		$this->assertWPError( $result );
	}

	public function test_rejects_invalid_user_payload() {
		$result = TMC_Login::verify_init_data( $this->signed_data( 1000, '{"first_name":"Missing ID"}' ), $this->token, 1100 );
		$this->assertWPError( $result );
	}
}
