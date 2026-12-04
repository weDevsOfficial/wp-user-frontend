<?php
/**
 * The classic tax settings save (on init) needs the settings form's nonce
 * and an admin. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProClassicTaxSaveTest extends WP_UnitTestCase {

    private $saver;

    public function set_up() {
        parent::set_up();

        if ( ! trait_exists( '\WeDevs\Wpuf\Pro\Legacy\Frontend\TaxableTrait' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $this->saver = new class() {
            use \WeDevs\Wpuf\Pro\Legacy\Frontend\TaxableTrait;
        };

        set_current_screen( 'dashboard' );
        delete_option( 'wpuf_tax_rates' );
        $_REQUEST = [
            'option_page'    => 'wpuf_payment_tax',
            'wpuf_tax_rates' => [ [ 'country' => 'US', 'state' => '', 'rate' => '5' ] ],
        ];
    }

    public function tear_down() {
        $_REQUEST = [];
        set_current_screen( 'front' );
        parent::tear_down();
    }

    public function test_subscriber_with_a_nonce_cannot_save() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_payment_tax-options' );

        $this->saver->wpuf_save_tax_options();

        $this->assertFalse( get_option( 'wpuf_tax_rates' ) );
    }

    public function test_admin_without_the_nonce_cannot_save() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $this->saver->wpuf_save_tax_options();

        $this->assertFalse( get_option( 'wpuf_tax_rates' ) );
    }

    public function test_admin_with_the_settings_nonce_saves() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_payment_tax-options' );

        $this->saver->wpuf_save_tax_options();

        $this->assertSame( '5', get_option( 'wpuf_tax_rates' )[0]['rate'] );
    }
}
