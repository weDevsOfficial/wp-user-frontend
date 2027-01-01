<?php
/**
 * The pricing-field cost is computed from the form's field settings, not from
 * the posted number alone: a fixed price field costs its default, a user input
 * stays inside price_min / price_max and never goes negative, and a quantity
 * counts only when the field shows the quantity input. Both the new UI and the
 * classic UI copies. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Pricing_Field_Payment;
use WeDevs\Wpuf\Pro\Legacy\Frontend\Pricing_Field_Payment as Legacy_Pricing_Field_Payment;

class ProPricingFieldCostTest extends WP_UnitTestCase {

    private $form_id;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Pricing_Field_Payment::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $this->form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );

        $fields = [
            [
                'input_type'       => 'price_field',
                'template'         => 'price_field',
                'name'             => 'amount',
                'price_input_mode' => 'user_input',
                'price_min'        => '5',
                'price_max'        => '50',
                'default'          => '10',
            ],
            [
                'input_type'       => 'price_field',
                'template'         => 'price_field',
                'name'             => 'fee',
                'price_input_mode' => 'fixed',
                'default'          => '20',
            ],
            [
                'input_type' => 'pricing_radio',
                'template'   => 'pricing_radio',
                'name'       => 'plan',
                'options'    => [ 'a' => 'A' ],
                'prices'     => [ 'a' => '3' ],
            ],
            [
                'input_type'      => 'pricing_radio',
                'template'        => 'pricing_radio',
                'name'            => 'seats',
                'options'         => [ 'a' => 'A' ],
                'prices'          => [ 'a' => '2' ],
                'enable_quantity' => 'yes',
            ],
        ];

        foreach ( $fields as $i => $field ) {
            self::factory()->post->create(
                [
                    'post_type'    => 'wpuf_input',
                    'post_parent'  => $this->form_id,
                    'post_status'  => 'publish',
                    'menu_order'   => $i,
                    'post_content' => maybe_serialize( array_merge( $field, [ 'label' => $field['name'], 'is_meta' => 'yes', 'id' => $i + 1 ] ) ),
                ]
            );
        }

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

    private function cost( $class, array $data ) {
        // The form always sends its two price inputs; empty they cost 5 (the minimum) and 20 (fixed).
        $_POST = array_merge( [ 'form_id' => $this->form_id, 'amount' => '', 'fee' => '' ], $data );

        return ( new $class() )->calculate_pricing_cost( 0, $_POST );
    }

    /**
     * @dataProvider copies
     */
    public function test_valid_amounts_are_charged_as_entered( $class ) {
        $this->assertEqualsWithDelta( 32.5, $this->cost( $class, [ 'amount' => '12.5' ] ), 0.001 );
        $this->assertEqualsWithDelta( 25.0, $this->cost( $class, [ 'fee' => '20' ] ), 0.001 );
        $this->assertEqualsWithDelta( 28.0, $this->cost( $class, [ 'plan' => 'a' ] ), 0.001 );
        $this->assertEqualsWithDelta( 33.0, $this->cost( $class, [ 'seats' => 'a', 'seats_qty' => '4' ] ), 0.001, 'quantity input on' );
    }

    /**
     * @dataProvider copies
     */
    public function test_posted_amounts_stay_inside_the_field_settings( $class ) {
        $this->assertEqualsWithDelta( 25.0, $this->cost( $class, [ 'fee' => '0.01' ] ), 0.001, 'fixed mode costs the default' );
        $this->assertEqualsWithDelta( 25.0, $this->cost( $class, [ 'amount' => '1' ] ), 0.001, 'below min' );
        $this->assertEqualsWithDelta( 25.0, $this->cost( $class, [ 'amount' => '-100' ] ), 0.001, 'negative' );
        $this->assertEqualsWithDelta( 70.0, $this->cost( $class, [ 'amount' => '9999' ] ), 0.001, 'above max' );
        $this->assertEqualsWithDelta( 28.0, $this->cost( $class, [ 'plan' => 'a', 'plan_qty' => '0' ] ), 0.001 );
        $this->assertEqualsWithDelta( 28.0, $this->cost( $class, [ 'plan' => 'a', 'plan_qty' => '50' ] ), 0.001, 'no quantity input, quantity 1' );
    }
}
