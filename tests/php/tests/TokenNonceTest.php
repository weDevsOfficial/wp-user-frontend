<?php
/**
 * Tokens get a fresh nonce each (the "v2." format), and old fixed-nonce
 * tokens are accepted only during the grace window after the update.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Encryption_Helper;

class TokenNonceTest extends WP_UnitTestCase {

    private $keys;

    public function set_up() {
        parent::set_up();
        Encryption_Helper::get_encryption_auth_keys();
        $this->keys = get_option( 'wpuf_auth_keys' );
        delete_option( 'wpuf_legacy_token_start' );
    }

    public function tear_down() {
        remove_all_filters( 'wpuf_legacy_token_grace_days' );
        parent::tear_down();
    }

    /**
     * An old-format token: the stored salt as a fixed nonce, or a form nonce.
     */
    private function legacy_token( $value, $nonce = null ) {
        $keys = Encryption_Helper::get_encryption_auth_keys();
        $iv   = $nonce ? base64_decode( $nonce ) : $keys['auth_salt'];

        return base64_encode( sodium_crypto_secretbox( (string) $value, $iv, $keys['auth_key'] ) );
    }

    public function test_new_tokens_round_trip_and_differ() {
        $first  = wpuf_encryption( 123 );
        $second = wpuf_encryption( 123 );

        $this->assertStringStartsWith( 'v2.', $first );
        $this->assertNotSame( $first, $second );
        $this->assertSame( '123', wpuf_decryption( $first ) );
        $this->assertSame( '123', wpuf_decryption( $second ) );

        // Registration still passes its form nonce: it is not needed any more.
        $nonce = base64_encode( random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) );
        $this->assertSame( 'contributor', wpuf_decryption( wpuf_encryption( 'contributor', $nonce ), $nonce ) );
        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    public function test_tampered_v2_token_is_refused() {
        $raw = base64_decode( substr( wpuf_encryption( 'subscriber' ), 3 ) );

        $raw[ strlen( $raw ) - 1 ] = chr( ord( $raw[ strlen( $raw ) - 1 ] ) ^ 1 );
        $this->assertFalse( wpuf_decryption( 'v2.' . base64_encode( $raw ) ) );

        $raw[0] = chr( ord( $raw[0] ) ^ 1 );
        $this->assertFalse( wpuf_decryption( 'v2.' . base64_encode( $raw ) ) );
        $this->assertFalse( wpuf_decryption( 'v2.' ) );
        $this->assertFalse( wpuf_decryption( 'v2.AA==' ) );
        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    public function test_old_tokens_work_inside_the_window_only() {
        $nonce = base64_encode( random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) );
        $link  = $this->legacy_token( 77 );
        $role  = $this->legacy_token( 'author', $nonce );

        $this->assertSame( '77', wpuf_decryption( $link ) );
        $this->assertSame( 'author', wpuf_decryption( $role, $nonce ) );

        // 31 days after the first request following the update.
        update_option( 'wpuf_legacy_token_start', time() - 31 * DAY_IN_SECONDS );

        $this->assertFalse( wpuf_decryption( $link ) );
        $this->assertFalse( wpuf_decryption( $role, $nonce ) );
        $this->assertSame( '77', wpuf_decryption( wpuf_encryption( 77 ) ) );

        // The window is filterable.
        add_filter(
            'wpuf_legacy_token_grace_days', function () {
                return 60;
            }
        );
        $this->assertSame( '77', wpuf_decryption( $link ) );
        $this->assertSame( $this->keys, get_option( 'wpuf_auth_keys' ) );
    }

    public function test_window_start_is_set_once() {
        $start = wpuf_legacy_token_window_start();

        update_option( 'wpuf_legacy_token_start', $start - 100 );

        $this->assertSame( $start - 100, wpuf_legacy_token_window_start() );
        $this->assertGreaterThan( 0, has_action( 'init', 'wpuf_legacy_token_window_start' ) );
    }
}
