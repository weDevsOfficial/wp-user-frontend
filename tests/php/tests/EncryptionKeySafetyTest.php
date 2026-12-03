<?php
/**
 * A malformed token must never delete or rotate the site key: wpuf_decryption()
 * returns false, valid tokens keep working, and the registration handlers on
 * both UIs treat a bad role token as invalid input.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Encryption_Helper;

class EncryptionKeySafetyTest extends WP_UnitTestCase {

    private $keys;

    public function set_up() {
        parent::set_up();
        Encryption_Helper::get_encryption_auth_keys();
        $this->keys = get_option( 'wpuf_auth_keys' );
        update_option( 'users_can_register', 1 );
        update_option( 'default_role', 'subscriber' );
    }

    public function tear_down() {
        $_POST = [];
        remove_all_filters( 'wpuf_registration_redirect' );
        parent::tear_down();
    }

    public function test_malformed_input_returns_false_and_keeps_key() {
        $good_nonce = base64_encode( random_bytes( Encryption_Helper::get_encryption_nonce_length() ) );

        $this->assertFalse( wpuf_decryption( 'AA==', 'AA==' ) );
        $this->assertFalse( wpuf_decryption( 'AA==', $good_nonce ) );
        $this->assertFalse( wpuf_decryption( 'AA==' ) );
        $this->assertFalse( wpuf_decryption( [ 'x' ], $good_nonce ) );
        $this->assertFalse( wpuf_decryption( 'AA==', [ 'x' ] ) );
        $this->assertFalse( wpuf_encryption( 'editor', 'AA==' ) );

        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    public function test_valid_round_trip_still_works() {
        $nonce = base64_encode( random_bytes( Encryption_Helper::get_encryption_nonce_length() ) );

        $this->assertSame( 'contributor', wpuf_decryption( wpuf_encryption( 'contributor', $nonce ), $nonce ) );
        $this->assertSame( '42', wpuf_decryption( wpuf_encryption( 42 ) ) );
        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    public function registration_classes() {
        return [
            'new UI'     => [ \WeDevs\Wpuf\Frontend\Registration::class ],
            'classic UI' => [ \WeDevs\Wpuf\Legacy\Frontend\Registration::class ],
        ];
    }

    /**
     * @dataProvider registration_classes
     */
    public function test_malformed_role_token_gets_default_role_and_keeps_key( $class ) {
        $this->post_registration( 'newbie' . wp_rand(), 'AA==', 'AA==' );

        add_filter(
            'wpuf_registration_redirect', function ( $redirect, $user_id ) {
                throw new RuntimeException( (string) $user_id );
            }, 10, 2
        );

        try {
            $this->handler( $class )->process_registration();
            $this->fail( 'Registration did not finish.' );
        } catch ( RuntimeException $e ) {
            $user = get_user_by( 'id', (int) $e->getMessage() );
        }

        $this->assertSame( [ 'subscriber' ], $user->roles );
        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    /**
     * @dataProvider registration_classes
     */
    public function test_existing_username_is_refused_before_decryption( $class ) {
        $login = 'taken' . wp_rand();
        self::factory()->user->create( [ 'user_login' => $login ] );
        $this->post_registration( $login, 'AA==', 'AA==' );

        $handler = $this->handler( $class );
        $handler->process_registration();

        $errors = ( new ReflectionProperty( $class, 'registration_errors' ) );
        $errors->setAccessible( true );

        $this->assertStringContainsString( 'same username already exists', implode( ' ', $errors->getValue( $handler ) ) );
        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    private function handler( $class ) {
        return ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
    }

    private function post_registration( $login, $urhidden, $user_nonce ) {
        $_POST = [
            'wpuf_registration' => 'true',
            '_wpnonce'          => wp_create_nonce( 'wpuf_registration_action' ),
            'reg_fname'         => 'A',
            'reg_lname'         => 'B',
            'reg_email'         => $login . '@example.com',
            'log'               => $login,
            'pwd1'              => 'Passw0rd!x',
            'pwd2'              => 'Passw0rd!x',
            'urhidden'          => $urhidden,
            'user_nonce'        => $user_nonce,
        ];
    }
}
