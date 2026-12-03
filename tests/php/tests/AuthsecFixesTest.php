<?php
/**
 * Free fixes from the 5.0.0 deep review (auth / session): account
 * activation, lost password answers, AI field text, the edit grant.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\WPUF_User;

class AuthsecFixesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        add_filter( 'send_auth_cookies', '__return_false' );
    }

    public function tear_down() {
        $_GET = [];
        parent::tear_down();
    }

    private function activate( $class ) {
        $user_id = self::factory()->user->create();
        $user    = new WPUF_User( $user_id );

        $user->mark_unverified();
        $user->set_activation_key( 'key' . $user_id );

        $_GET = [
            'wpuf_registration_activation' => 'key' . $user_id,
            'id'                           => (string) $user_id,
        ];

        ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor()->activation_user_registration();

        return $user_id;
    }

    /** The activation link activates the account; it logs in only a browser with no session. */
    public function test_activation_logs_in_only_when_nobody_is_logged_in() {
        foreach ( [ \WeDevs\Wpuf\Free\Simple_Login::class, \WeDevs\Wpuf\Legacy\Frontend\Simple_Login::class ] as $class ) {
            $someone = self::factory()->user->create();
            wp_set_current_user( $someone );

            $activated = $this->activate( $class );

            $this->assertSame( $someone, get_current_user_id(), $class );
            $this->assertTrue( ( new WPUF_User( $activated ) )->is_verified(), $class );

            wp_set_current_user( 0 );

            $activated = $this->activate( $class );

            $this->assertSame( $activated, get_current_user_id(), $class );
        }
    }
}
