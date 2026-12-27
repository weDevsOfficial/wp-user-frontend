<?php
/**
 * The Registration Form block (Pro) fills its fields from the request; the
 * page's shortcodes run over the block's markup afterwards. Runs with
 * WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Blocks\RegistrationForm;

class ProRegistrationBlockTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( RegistrationForm::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        update_option( 'users_can_register', 1 );
        wp_set_current_user( 0 );
    }

    public function tear_down() {
        $_GET = [];
        unset( $_REQUEST['reg_email'] );
        remove_shortcode( 'wpuf_test_canary' );

        parent::tear_down();
    }

    private function block() {
        return render_block(
            [
                'blockName'    => 'wpuf/registration-form',
                'attrs'        => [ 'blockId' => 'wpuf-reg-test' ],
                'innerBlocks'  => [],
                'innerHTML'    => '',
                'innerContent' => [],
            ]
        );
    }

    /**
     * A value from the URL is shown in its field and never runs as a shortcode of the page.
     */
    public function test_a_request_value_in_the_block_does_not_run_as_a_shortcode() {
        $runs = 0;
        add_shortcode(
            'wpuf_test_canary',
            function () use ( &$runs ) {
                ++$runs;

                return '';
            }
        );

        $_GET['reg_email'] = $_REQUEST['reg_email'] = 'someone@example.org';
        $plain             = do_shortcode( $this->block() );
        $this->assertStringContainsString( 'someone@example.org', $plain, 'the field is filled from the URL' );

        $_GET['reg_email'] = $_REQUEST['reg_email'] = '[wpuf_test_canary]';
        do_shortcode( $this->block() );
        $this->assertSame( 0, $runs );
    }
}
