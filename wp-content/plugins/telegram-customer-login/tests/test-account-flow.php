<?php
/** Integration tests; run under WordPress PHPUnit with WooCommerce active. */

class TMC_Account_Flow_Test extends WP_UnitTestCase {
	public function set_up() {
		parent::set_up();
		TMC_Login::activate();
	}

	private function telegram_user( $id ) {
		return array( 'id' => (string) $id, 'first_name' => 'Mini', 'last_name' => 'App', 'username' => 'mini_app' );
	}

	public function test_creates_and_reuses_one_customer_mapping() {
		$this->assertTrue( class_exists( 'WooCommerce' ) );
		$reflection = new ReflectionClass( 'TMC_Login' );
		$method     = $reflection->getMethod( 'consume_and_get_user' );
		$method->setAccessible( true );
		$user = $method->invoke( null, $this->telegram_user( 900000001 ), hash( 'sha256', wp_generate_uuid4() ) );
		$this->assertNotWPError( $user );
		$this->assertContains( 'customer', $user->roles );
		$this->assertSame( '900000001', get_user_meta( $user->ID, '_telegram_user_id', true ) );
		$this->assertSame( 'Mini', get_user_meta( $user->ID, '_telegram_first_name', true ) );
		$again = $method->invoke( null, $this->telegram_user( 900000001 ), hash( 'sha256', wp_generate_uuid4() ) );
		$this->assertNotWPError( $again );
		$this->assertSame( $user->ID, $again->ID );
	}

	public function test_rejects_reused_init_data_hash() {
		$reflection = new ReflectionClass( 'TMC_Login' );
		$method     = $reflection->getMethod( 'consume_and_get_user' );
		$method->setAccessible( true );
		$hash       = hash( 'sha256', wp_generate_uuid4() );
		$first      = $method->invoke( null, $this->telegram_user( 900000002 ), $hash );
		$this->assertNotWPError( $first );
		$second = $method->invoke( null, $this->telegram_user( 900000003 ), $hash );
		$this->assertWPError( $second );
		$this->assertSame( 'tmc_replayed_init_data', $second->get_error_code() );
	}

	public function test_does_not_link_existing_user_by_email() {
		$email = 'telegram+900000004@users.invalid';
		$other = self::factory()->user->create( array( 'user_email' => $email, 'role' => 'customer' ) );
		$reflection = new ReflectionClass( 'TMC_Login' );
		$method     = $reflection->getMethod( 'create_customer' );
		$method->setAccessible( true );
		$result = $method->invoke( null, $this->telegram_user( 900000004 ) );
		$this->assertWPError( $result );
		$this->assertSame( $email, get_userdata( $other )->user_email );
	}
}
