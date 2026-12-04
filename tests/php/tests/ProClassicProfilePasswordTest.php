<?php
/**
 * The classic password field is not required on a profile edit (an empty
 * password keeps the current one), and stays required on registration.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\Field_Password;

class ProClassicProfilePasswordTest extends WP_UnitTestCase {

    private function render( $user_id ) {
        if ( ! class_exists( Field_Password::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $field = array_merge( ( new Field_Password() )->get_field_props(), [ 'name' => 'password', 'required' => 'yes', 'id' => 4 ] );

        ob_start();
        ( new Field_Password() )->render( $field, 0, 'user', $user_id );

        return ob_get_clean();
    }

    public function test_required_only_when_registering() {
        $this->assertStringContainsString( 'data-required="yes"', $this->render( 0 ) );

        $html = $this->render( self::factory()->user->create() );
        $this->assertStringContainsString( 'data-required="no"', $html );
        $this->assertStringNotContainsString( 'data-required="yes"', $html );
    }
}
