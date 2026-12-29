<?php
/**
 * A post paid through its pricing fields ("Enable Pricing Fields Payment")
 * waits as pending with an order id and payment status pending until the
 * payment is received; with nothing to pay it is not held. Both the new UI
 * and the classic UI copies. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Pricing_Field_Payment;
use WeDevs\Wpuf\Pro\Legacy\Frontend\Pricing_Field_Payment as Legacy_Pricing_Field_Payment;

class ProPricingPaymentHoldTest extends WP_UnitTestCase {

    private $form_id;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Pricing_Field_Payment::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $this->form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );

        self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $this->form_id,
                'post_status'  => 'publish',
                'post_content' => maybe_serialize(
                    [
                        'input_type' => 'pricing_checkbox',
                        'template'   => 'pricing_checkbox',
                        'name'       => 'extras',
                        'label'      => 'Extras',
                        'is_meta'    => 'yes',
                        'options'    => [ 'a' => 'A' ],
                        'prices'     => [ 'a' => '12' ],
                        'id'         => 1,
                    ]
                ),
            ]
        );

        update_post_meta( $this->form_id, 'wpuf_form_settings', [ 'post_status' => 'publish', 'enable_pricing_payment' => 'on' ] );
    }

    public function tear_down() {
        $_POST = [];
        parent::tear_down();
    }

    public function copies() {
        return [
            'new UI'     => [ Pricing_Field_Payment::class ],
            'classic UI' => [ Legacy_Pricing_Field_Payment::class ],
        ];
    }

    /**
     * @dataProvider copies
     */
    public function test_a_post_with_a_price_waits_until_paid( $class ) {
        $payment  = new $class();
        $settings = wpuf_get_form_settings( $this->form_id );
        $_POST    = [ 'form_id' => $this->form_id, 'extras' => [ 'a' ] ];

        $args = $payment->hold_until_paid( [ 'post_status' => 'publish' ], $this->form_id, $settings, [] );

        $this->assertSame( 'pending', $args['post_status'] );

        $post_id  = self::factory()->post->create( [ 'post_status' => 'pending' ] );
        $response = $payment->redirect_to_payment( [ 'redirect_to' => '' ], $post_id, $this->form_id, $settings );

        $this->assertStringContainsString( 'wpuf_pay', $response['redirect_to'] );
        $this->assertSame( 'pending', get_post_meta( $post_id, '_wpuf_payment_status', true ) );
        $this->assertNotEmpty( get_post_meta( $post_id, '_wpuf_order_id', true ), 'the received payment finds it by order id' );
    }

    /**
     * The first submit of a saved draft is a new post (it carries the draft's id): it is held and sent to payment.
     *
     * @dataProvider copies
     */
    public function test_a_saved_draft_submitted_with_a_price_waits_until_paid( $class ) {
        $payment  = new $class();
        $settings = wpuf_get_form_settings( $this->form_id );
        $draft    = self::factory()->post->create( [ 'post_status' => 'draft' ] );
        update_post_meta( $draft, '_wpuf_draft_pending', '1' );
        $_POST = [ 'form_id' => $this->form_id, 'post_id' => $draft, 'extras' => [ 'a' ] ];

        $args = $payment->hold_until_paid( [ 'ID' => $draft, 'post_status' => 'publish' ], $this->form_id, $settings, [] );
        $this->assertSame( 'pending', $args['post_status'] );

        $response = $payment->redirect_to_payment( [ 'redirect_to' => '' ], $draft, $this->form_id, $settings );
        $this->assertStringContainsString( 'wpuf_pay', $response['redirect_to'] );
        $this->assertSame( 'pending', get_post_meta( $draft, '_wpuf_payment_status', true ) );

        // An edit of a published post is not charged again.
        $live = self::factory()->post->create( [ 'post_status' => 'publish' ] );
        $_POST = [ 'form_id' => $this->form_id, 'post_id' => $live, 'extras' => [ 'a' ] ];
        $this->assertSame( 'publish', $payment->hold_until_paid( [ 'ID' => $live, 'post_status' => 'publish' ], $this->form_id, $settings, [] )['post_status'] );
    }

    /**
     * A guest post on a form with e-mail verification gets no payment redirect: its order is recorded
     * at insert, and the verification link sends it to payment instead of publishing it.
     *
     * @dataProvider copies
     */
    public function test_a_verified_guest_post_with_a_price_waits_for_payment( $class ) {
        $payment  = new $class();
        $settings = wpuf_get_form_settings( $this->form_id );
        $post_id  = self::factory()->post->create( [ 'post_status' => 'pending' ] );
        wp_set_current_user( 0 );
        $_POST = [ 'form_id' => $this->form_id, 'extras' => [ 'a' ] ];

        $this->assertFalse( $payment->guest_post_awaits_payment( false, $post_id, $this->form_id ) );

        $payment->hold_guest_post_payment( $post_id, $this->form_id, $settings );

        $this->assertSame( 'pending', get_post_meta( $post_id, '_wpuf_payment_status', true ) );
        $this->assertNotEmpty( get_post_meta( $post_id, '_wpuf_order_id', true ) );
        $this->assertTrue( $payment->guest_post_awaits_payment( false, $post_id, $this->form_id ) );
    }

    /**
     * A padded option value is priced as the option it is stored as.
     *
     * @dataProvider copies
     */
    public function test_a_padded_option_is_still_priced( $class ) {
        $payment = new $class();
        $_POST   = [ 'form_id' => $this->form_id, 'extras' => [ ' a ' ] ];

        $this->assertSame( 'pending', $payment->hold_until_paid( [ 'post_status' => 'publish' ], $this->form_id, wpuf_get_form_settings( $this->form_id ), [] )['post_status'] );
    }

    /**
     * The price of the finished post, from the request as WordPress hands it over (slashed).
     *
     * @dataProvider copies
     */
    public function test_the_cost_of_options_with_special_text( $class ) {
        $prices = [ "Women's ticket" => '20', 'A "big" one' => '30', 'a\\b' => '40', 'Gold ' => '10', 'Gold' => '7' ];
        $this->add_field( [ 'input_type' => 'pricing_radio', 'template' => 'pricing_radio', 'name' => 'size', 'options' => $prices, 'prices' => $prices ] );

        foreach ( $prices as $option => $price ) {
            $post  = self::factory()->post->create();
            $_POST = wp_slash( [ 'form_id' => $this->form_id, 'size' => $option ] );
            ( new $class() )->redirect_to_payment( [], $post, $this->form_id, wpuf_get_form_settings( $this->form_id ) );

            $this->assertEquals( $price, get_post_meta( $post, '_wpuf_pricing_field_cost', true ), $option );
        }
    }

    /**
     * An option stored with an outer space costs its price, times its quantity.
     *
     * @dataProvider copies
     */
    public function test_an_option_stored_with_a_space_is_not_free( $class ) {
        $this->add_field( [ 'input_type' => 'pricing_radio', 'template' => 'pricing_radio', 'name' => 'size', 'options' => [ 'big ' => 'Big' ], 'prices' => [ 'big ' => '7' ] ] );
        $this->add_field( [ 'input_type' => 'pricing_multiselect', 'template' => 'pricing_multiselect', 'name' => 'more', 'enable_quantity' => 'yes', 'options' => [ 'gift ' => 'Gift' ], 'prices' => [ 'gift ' => '2' ] ] );
        $_POST = [ 'form_id' => $this->form_id, 'size' => 'big ', 'more' => [ 'gift ' ], 'more_qty' => [ 'gift ' => '3' ] ];

        $this->assertEquals( 13, ( new $class() )->calculate_pricing_cost( 0, $_POST ) );
    }

    /**
     * @dataProvider copies
     */
    public function test_nothing_to_pay_or_setting_off_is_not_held( $class ) {
        $payment  = new $class();
        $settings = wpuf_get_form_settings( $this->form_id );

        $_POST = [ 'form_id' => $this->form_id ];
        $this->assertSame( 'publish', $payment->hold_until_paid( [ 'post_status' => 'publish' ], $this->form_id, $settings, [] )['post_status'] );

        $_POST                              = [ 'form_id' => $this->form_id, 'extras' => [ 'a' ] ];
        $settings['enable_pricing_payment'] = 'off';
        $this->assertSame( 'publish', $payment->hold_until_paid( [ 'post_status' => 'publish' ], $this->form_id, $settings, [] )['post_status'] );
    }

    private function add_field( array $field ) {
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $this->form_id, 'post_status' => 'publish', 'menu_order' => 5, 'post_content' => wp_slash( maybe_serialize( $field + [ 'is_meta' => 'yes', 'label' => 'F' ] ) ) ] );
        clean_post_cache( $this->form_id );
    }

    /**
     * The price comes from the form's fields: a price field left out of the request still costs, unless
     * conditional logic may have hidden it.
     *
     * @dataProvider copies
     */
    public function test_a_price_field_left_out_of_the_request_still_costs( $class ) {
        $this->add_field( [ 'input_type' => 'price_field', 'template' => 'price_field', 'name' => 'fee', 'price_input_mode' => 'fixed', 'default' => '25' ] );
        $this->add_field( [ 'input_type' => 'price_field', 'template' => 'price_field', 'name' => 'maybe', 'price_input_mode' => 'fixed', 'default' => '7', 'wpuf_cond' => [ 'condition_status' => 'yes' ] ] );
        $payment = new $class();

        $this->assertEquals( 25, $payment->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id ] ) );
        $this->assertEquals( 44, $payment->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id, 'fee' => '0', 'maybe' => '0', 'extras' => [ 'a' ] ] ) );
    }

    /**
     * A pricing field inside a column is priced like any other.
     *
     * @dataProvider copies
     */
    public function test_a_pricing_field_inside_a_column_costs( $class ) {
        $this->add_field(
            [
                'input_type'   => 'column_field',
                'template'     => 'column_field',
                'name'         => 'cols',
                'inner_fields' => [
                    'column-1' => [ [ 'input_type' => 'pricing_radio', 'template' => 'pricing_radio', 'name' => 'plan', 'options' => [ 'gold' => 'Gold' ], 'prices' => [ 'gold' => '30' ] ] ],
                    'column-2' => [],
                ],
            ]
        );

        $this->assertEquals( 30, ( new $class() )->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id, 'plan' => 'gold' ] ) );
    }

    /**
     * A price field in a column hidden from the user by the column's visibility was never shown: no charge.
     *
     * @dataProvider copies
     */
    public function test_a_price_field_in_a_hidden_column_costs_nothing( $class ) {
        $this->add_field(
            [
                'input_type'      => 'column_field',
                'template'        => 'column_field',
                'name'            => 'cols',
                'css'             => '',
                'wpuf_visibility' => [ 'selected' => 'logged_in', 'choices' => [ 'administrator' ] ],
                'inner_fields'    => [ 'column-1' => [ [ 'input_type' => 'price_field', 'template' => 'price_field', 'name' => 'fee', 'price_input_mode' => 'fixed', 'default' => '25' ] ] ],
            ]
        );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $this->assertEquals( 0, ( new $class() )->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id ] ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertEquals( 25, ( new $class() )->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id ] ), 'shown to this user' );
    }
}
