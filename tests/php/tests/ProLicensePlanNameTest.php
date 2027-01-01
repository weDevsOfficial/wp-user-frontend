<?php
/**
 * The License page shows a readable plan name, not the license server's
 * plan code. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Platform\License\LicenseController;

class ProLicensePlanNameTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( LicenseController::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    public function tear_down() {
        delete_option( 'wpuf_license' );
        parent::tear_down();
    }

    public function test_plan_codes_read_as_plan_names() {
        $cases = [
            'wpuf-pro-ltd-appsumo'       => 'AppSumo Lifetime Deal',
            'WPUF Pro Business'          => 'Business',
            'wpuf-pro-ltd-professional'  => 'Lifetime Professional',
            'Something the server added' => 'Something the server added',
        ];

        foreach ( $cases as $title => $name ) {
            update_option( 'wpuf_license', [ 'key' => 'abc1234', 'status' => 'activate', 'title' => $title ] );

            $state = ( new ReflectionClass( LicenseController::class ) )->newInstanceWithoutConstructor()->state();

            $this->assertSame( $name, $state['plan_name'], $title );
            $this->assertSame( $title, $state['title'], 'the raw title stays for other readers' );
        }
    }
}
