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

        // A draft that was submitted before keeps its choice, so it is not charged, also when the request says it is new.
        $again = self::factory()->post->create( [ 'post_status' => 'draft' ] );
        $_POST = [ 'form_id' => $this->form_id, 'post_id' => $again, 'wpuf_form_status' => 'new', 'extras' => [ 'a' ] ];
        $this->assertSame( 'publish', $payment->hold_until_paid( [ 'ID' => $again, 'post_status' => 'publish' ], $this->form_id, $settings, [] )['post_status'] );
        $this->assertSame( '', $payment->redirect_to_payment( [ 'redirect_to' => '' ], $again, $this->form_id, $settings )['redirect_to'] );
        $this->assertSame( '', get_post_meta( $again, '_wpuf_pricing_field_cost', true ) );

        // An edit of a published post is not charged again.
        $live = self::factory()->post->create( [ 'post_status' => 'publish' ] );
        $_POST = [ 'form_id' => $this->form_id, 'post_id' => $live, 'extras' => [ 'a' ] ];
        $this->assertSame( 'publish', $payment->hold_until_paid( [ 'ID' => $live, 'post_status' => 'publish' ], $this->form_id, $settings, [] )['post_status'] );
    }

    /**
     * Pay per post and pricing fields on one form: a saved draft asked for the pay-per-post price only, could not be
     * edited before, and went live with the dearer choice. It stays a draft now and is charged when it is submitted.
     */
    public function test_a_saved_draft_with_pricing_fields_is_paid_when_it_is_submitted() {
        do_action( 'rest_api_init' );
        $settings = [ 'post_type' => 'post', 'post_status' => 'publish', 'post_permission' => 'everyone', 'draft_post' => 'on', 'payment_options' => 'true', 'choose_payment_option' => 'enable_pay_per_post', 'pay_per_post_cost' => '10' ];
        update_option( 'wpuf_dashboard', [ 'enable_post_edit' => 'yes', 'disable_publish_edit' => 'off', 'disable_pending_edit' => 'off' ] );
        $this->add_field( [ 'input_type' => 'text', 'template' => 'post_title', 'name' => 'post_title', 'is_meta' => 'no' ] );
        $this->add_field( [ 'input_type' => 'pricing_radio', 'template' => 'pricing_radio', 'name' => 'plan', 'is_meta' => 'yes', 'inline' => 'no', 'required' => 'yes', 'help' => '', 'css' => '', 'label' => 'Plan', 'options' => [ 'basic' => 'Basic', 'gold' => 'Gold' ], 'prices' => [ 'basic' => '5', 'gold' => '50' ], 'wpuf_visibility' => [ 'selected' => 'everyone', 'choices' => [] ] ] );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

        $send  = function ( $method, $path, array $values ) {
            $request = new WP_REST_Request( $method, '/wpuf/v1/forms/' . $this->form_id . $path );
            $request->set_body_params( $values + [ 'post_title' => 'Listing', 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] );

            return rest_do_request( $request );
        };
        $state = function ( $post ) {
            return [ get_post_status( $post ), (string) get_post_meta( $post, '_wpuf_payment_status', true ), (string) get_post_meta( $post, '_wpuf_pricing_field_cost', true ), (string) get_post_meta( $post, 'plan', true ) ];
        };

        update_post_meta( $this->form_id, 'wpuf_form_settings', $settings + [ 'enable_pricing_payment' => 'on' ] );
        $draft = $send( 'POST', '/drafts', [ 'plan' => 'gold' ] )->get_data()['post_id'];
        $this->assertSame( [ 'draft', '', '', 'gold' ], $state( $draft ), 'nothing to pay yet' );

        // The member may go on with it, and a required price field can not be left out.
        $this->assertSame( 200, $send( 'POST', '/drafts', [ 'plan' => 'basic', 'post_id' => $draft ] )->get_status() );
        $this->assertSame( [ 'draft', '', '', 'basic' ], $state( $draft ) );
        $this->assertGreaterThanOrEqual( 400, $send( 'PUT', '/submissions/' . $draft, [ 'plan' => '' ] )->get_status() );
        $this->assertSame( 'draft', get_post_status( $draft ) );

        $response = $send( 'PUT', '/submissions/' . $draft, [ 'plan' => 'gold' ] );
        $this->assertStringContainsString( 'wpuf_pay', (string) wp_json_encode( $response->get_data() ) );
        $this->assertSame( [ 'pending', 'pending', '50', 'gold' ], $state( $draft ) );

        // Paid: live with what was paid for.
        wpuf()->subscription->payment_received( [ 'post_id' => $draft, 'pack_id' => 0 ], false );
        $this->assertSame( [ 'publish', 'completed', '50', 'gold' ], $state( $draft ) );

        // A form without this payment asks for the draft as before.
        update_post_meta( $this->form_id, 'wpuf_form_settings', $settings );
        $plain = $send( 'POST', '/drafts', [ 'plan' => 'basic' ] )->get_data()['post_id'];
        $this->assertSame( 'pending', $state( $plain )[1] );
    }

    /**
     * The quantity is stored with the choice: a saved draft opens with it, in both designs, is charged for it, and a
     * submitted post keeps it.
     */
    public function test_the_quantity_of_a_pricing_field_is_kept() {
        do_action( 'rest_api_init' );
        update_post_meta( $this->form_id, 'wpuf_form_settings', [ 'post_type' => 'post', 'post_status' => 'publish', 'edit_post_status' => 'publish', 'post_permission' => 'everyone', 'draft_post' => 'on', 'enable_pricing_payment' => 'on' ] );
        update_option( 'wpuf_dashboard', [ 'enable_post_edit' => 'yes', 'disable_publish_edit' => 'off', 'disable_pending_edit' => 'off' ] );
        $common = [ 'is_meta' => 'yes', 'inline' => 'no', 'required' => 'no', 'help' => '', 'css' => '', 'enable_quantity' => 'yes', 'show_price_label' => 'yes', 'first' => '', 'selected' => '', 'options' => [ 'basic' => 'Basic', 'gold' => 'Gold', "men's" => "Men's" ], 'prices' => [ 'basic' => '5', 'gold' => '50', "men's" => '7' ], 'wpuf_visibility' => [ 'selected' => 'everyone', 'choices' => [] ], 'wpuf_cond' => null, 'width' => 'large' ];
        $field  = function ( $type, $name ) use ( $common ) {
            return [ 'input_type' => 'pricing_' . $type, 'template' => 'pricing_' . $type, 'name' => $name, 'label' => $name, 'id' => 9 ] + $common;
        };
        $this->add_field( [ 'input_type' => 'text', 'template' => 'post_title', 'name' => 'post_title', 'is_meta' => 'no' ] );
        $this->add_field( $field( 'radio', 'plan' ) );
        $this->add_field( $field( 'checkbox', 'more' ) );
        $this->add_field( [ 'input_type' => 'column_field', 'template' => 'column_field', 'name' => 'columns', 'is_meta' => 'no', 'inner_fields' => [ 'column-1' => [ $field( 'dropdown', 'size' ) ], 'column-2' => [ $field( 'multiselect', 'kinds' ) ] ] ] );

        $member = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $member );
        $send = function ( $method, $path, array $values ) {
            $request = new WP_REST_Request( $method, '/wpuf/v1/forms/' . $this->form_id . $path );
            $request->set_body_params( $values + [ 'post_title' => 'Listing', 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] );
            $response = rest_do_request( $request );
            $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

            return $response->get_data();
        };
        $picks = [ 'plan' => 'gold', 'plan_qty' => '3', 'more' => [ 'basic', "men's" ], 'more_qty' => [ 'basic' => '2', 'gold' => '1', "men's" => '4' ], 'size' => 'basic', 'size_qty' => '6', 'kinds' => [ 'gold' ], 'kinds_qty' => [ 'basic' => '1', 'gold' => '2' ] ];
        $kept  = [ 'plan' => 3, 'more' => [ 'basic' => 2, "men's" => 4 ], 'size' => 6, 'kinds' => [ 'gold' => 2 ] ];
        $draft = $send( 'POST', '/drafts', $picks )['post_id'];
        $this->assertEquals( $kept, get_post_meta( $draft, '_wpuf_pricing_qty', true ) );

        // What the new design gets.
        $facts = ( new WeDevs\Wpuf\Pro\Frontend\Field_Facts() )->add_facts( [ 'form_type' => 'post', 'post_id' => $draft, 'fields' => [ $field( 'radio', 'plan' ) + [ 'value' => 'gold' ], $field( 'checkbox', 'more' ) + [ 'value' => [ 'basic', "men's" ] ] ] ] )['fields'];
        $this->assertSame( [ '3', $kept['more'] ], [ $facts[0]['qty_values'], $facts[1]['qty_values'] ] );

        // What the classic markup shows, new copy and classic copy.
        foreach ( [ 'WeDevs\Wpuf\Pro\Fields\\', 'WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\\' ] as $space ) {
            foreach ( [ [ 'Radio', 'radio', 'plan', [ 1, 3, 1 ] ], [ 'Checkbox', 'checkbox', 'more', [ 2, 1, 4 ] ], [ 'Dropdown', 'dropdown', 'size', [ 6 ] ], [ 'MultiSelect', 'multiselect', 'kinds', [ 1, 2, 1 ] ] ] as list( $class, $type, $name, $boxes ) ) {
                $class = $space . 'Field_Pricing_' . $class;

                if ( ! class_exists( $class ) ) {
                    continue;
                }

                ob_start();
                ( new $class() )->render( $field( $type, $name ), $this->form_id, 'post', $draft );
                preg_match_all( '/class="wpuf-pricing-quantity".*?value="(\d+)"/s', $html = ob_get_clean(), $found );
                $this->assertSame( $boxes, array_map( 'intval', $found[1] ), $class );

                if ( 'radio' === $type ) {
                    $this->assertSame( 2, preg_match_all( '/disabled=/', $html ), 'only the box of the picked option is open' );
                    // The classic submit turns disabled inputs on: every option's quantity was sent, the last one counted.
                    $this->assertSame( 1, preg_match_all( '/\sname="plan_qty"/', $html ), 'only this box has a name' );
                }
            }
        }

        // Saved again with other quantities, then submitted: charged for what is stored.
        $send( 'POST', '/drafts', [ 'post_id' => $draft, 'plan_qty' => '1' ] + $picks );
        $this->assertArrayNotHasKey( 'plan', get_post_meta( $draft, '_wpuf_pricing_qty', true ) );
        $send( 'PUT', '/submissions/' . $draft, $picks );
        $this->assertEquals( $kept, get_post_meta( $draft, '_wpuf_pricing_qty', true ) );
        $this->assertEquals( 3 * 50 + 2 * 5 + 4 * 7 + 6 * 5 + 2 * 50, get_post_meta( $draft, '_wpuf_pricing_field_cost', true ) );

        // The price of a submitted post is fixed, its quantities too.
        update_post_meta( $draft, '_wpuf_payment_status', 'completed' );
        wp_update_post( [ 'ID' => $draft, 'post_status' => 'publish' ] );
        $send( 'PUT', '/submissions/' . $draft, [ 'plan_qty' => '9', 'more_qty' => [ 'basic' => '9' ], 'size_qty' => '9' ] + $picks );
        $this->assertEquals( $kept, get_post_meta( $draft, '_wpuf_pricing_qty', true ) );

        // The edit screen of WordPress has no script: every radio option has its own box, the picked one counts.
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        set_current_screen( 'post' );

        foreach ( [ 'WeDevs\Wpuf\Pro\Fields\Field_Pricing_Radio', 'WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\Field_Pricing_Radio' ] as $class ) {
            if ( class_exists( $class ) ) {
                ob_start();
                ( new $class() )->render( $field( 'radio', 'plan' ), $this->form_id, 'post', $draft );
                $html = ob_get_clean();
                $this->assertSame( [ 3, 0 ], [ preg_match_all( '/\sname="plan_qty\[[^\]]+\]"/', $html ), preg_match_all( '/disabled=/', $html ) ], $class );
            }
        }

        $posting = new WeDevs\Wpuf\Admin\Posting();
        $save    = function ( $plan, array $boxes ) use ( $posting, $draft ) {
            $_POST = wp_slash( [ 'wpuf_cf_update' => wp_create_nonce( plugin_basename( WPUF_ROOT . '/includes/Admin/Posting.php' ) ), 'wpuf_cf_form_id' => $this->form_id, 'plan' => $plan, 'plan_qty' => $boxes ] );
            $posting->save_meta( $draft );
            $this->assertSame( $plan, get_post_meta( $draft, 'plan', true ) );

            return get_post_meta( $draft, '_wpuf_pricing_qty', true )['plan'] ?? 1;
        };
        $boxes = [ 'basic' => '1', 'gold' => '3', "men's" => '1' ];
        $this->assertSame( 3, $save( 'gold', $boxes ), 'saved without a change' );
        $this->assertSame( 1, $save( 'basic', $boxes ), 'another option does not take the quantity of the one before' );
        $this->assertSame( 1, $save( 'basic', $boxes ), 'nor when it is saved again without a reload' );
        $this->assertSame( 4, $save( "men's", [ "men's" => '4' ] + $boxes ) );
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
        $this->assertEquals( 12, get_post_meta( $post_id, '_wpuf_pricing_field_cost', true ), 'the payment page asks for it' );

        // A form that also charges per post has already marked it unpaid.
        $charged = self::factory()->post->create( [ 'post_status' => 'pending' ] );
        update_post_meta( $charged, '_wpuf_payment_status', 'pending' );
        $payment->hold_guest_post_payment( $charged, $this->form_id, $settings );
        $this->assertEquals( 12, get_post_meta( $charged, '_wpuf_pricing_field_cost', true ) );
    }

    /**
     * The whole submit of a guest who has to confirm the e-mail address: the payment page shows the price.
     */
    public function test_a_guest_with_mail_verification_is_asked_for_the_price() {
        do_action( 'rest_api_init' );
        update_post_meta( $this->form_id, 'wpuf_form_settings', [ 'post_type' => 'post', 'post_status' => 'publish', 'post_permission' => 'guest_post', 'guest_details' => 'true', 'guest_email_verify' => 'true', 'name_label' => 'Name', 'email_label' => 'E-Mail', 'enable_pricing_payment' => 'on' ] );
        $this->add_field( [ 'input_type' => 'text', 'template' => 'post_title', 'name' => 'post_title', 'is_meta' => 'no' ] );
        wp_set_current_user( 0 );

        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $this->form_id . '/submissions' );
        $request->set_body_params( [ 'post_title' => 'Guest entry', 'guest_name' => 'Guest', 'guest_email' => 'guest@example.org', 'extras' => [ 'a' ], 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] );
        $response = rest_do_request( $request );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $posts = get_posts( [ 'title' => 'Guest entry', 'post_status' => 'any' ] );
        $this->assertCount( 1, $posts );
        $this->assertNotSame( 'publish', $posts[0]->post_status );

        $bill = apply_filters( 'wpuf_billing_data', [ 'type' => 'post', 'id' => $posts[0]->ID, 'subtotal' => 0, 'billing_amount' => 0 ] );
        $this->assertEquals( 12, $bill['subtotal'] );
    }

    /**
     * The price of a submitted post is fixed: an edit through the form keeps the paid choice, also when it is
     * sent with another form. A draft and an admin can still change it.
     */
    public function test_an_edit_does_not_change_the_price_of_a_submitted_post() {
        do_action( 'rest_api_init' );
        $settings = [ 'post_type' => 'post', 'post_status' => 'publish', 'edit_post_status' => 'publish', 'post_permission' => 'everyone', 'enable_pricing_payment' => 'on' ];
        update_post_meta( $this->form_id, 'wpuf_form_settings', $settings );
        $this->add_field( [ 'input_type' => 'text', 'template' => 'post_title', 'name' => 'post_title', 'is_meta' => 'no' ] );
        $this->add_field( [ 'input_type' => 'column_field', 'template' => 'column_field', 'name' => 'columns', 'is_meta' => 'no', 'inner_fields' => [ 'column-1' => [ [ 'input_type' => 'pricing_radio', 'template' => 'pricing_radio', 'name' => 'plan', 'is_meta' => 'yes', 'inline' => 'no', 'required' => 'yes', 'help' => '', 'css' => '', 'label' => 'Plan', 'options' => [ 'basic' => 'Basic', 'gold' => 'Gold' ], 'prices' => [ 'basic' => '5', 'gold' => '50' ], 'wpuf_visibility' => [ 'selected' => 'everyone', 'choices' => [] ] ] ] ] ] );
        update_option( 'wpuf_dashboard', [ 'enable_post_edit' => 'yes', 'disable_publish_edit' => 'off', 'disable_pending_edit' => 'off' ] );

        $member = self::factory()->user->create( [ 'role' => 'author' ] );
        $edit   = function ( $status, $user, $post_id = 0, $more = [] ) use ( $member ) {
            $post_id = $post_id ? $post_id : self::factory()->post->create( [ 'post_status' => $status, 'post_author' => $member, 'post_title' => 'Listing' ] );
            update_post_meta( $post_id, '_wpuf_form_id', $this->form_id );
            update_post_meta( $post_id, 'plan', 'basic' );
            update_post_meta( $post_id, 'extras', '' );
            wp_set_current_user( $user );

            $request = new WP_REST_Request( 'PUT', '/wpuf/v1/forms/' . $this->form_id . '/submissions/' . $post_id );
            $request->set_body_params( [ 'post_title' => 'New title', 'plan' => 'gold', 'extras' => [ 'a' ], 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] + $more );
            $response = rest_do_request( $request );
            $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
            $this->assertSame( 'New title', get_post( $post_id )->post_title );

            return [ get_post_meta( $post_id, 'plan', true ), get_post_meta( $post_id, 'extras', true ) ];
        };

        $this->assertSame( [ 'basic', '' ], $edit( 'publish', $member ) );
        $this->assertSame( [ 'basic', '' ], $edit( 'pending', $member ) );

        // Submitted once, a draft again: expired, set back in wp-admin, or by the status after an edit.
        $expired = self::factory()->post->create( [ 'post_status' => 'publish', 'post_author' => $member ] );
        wp_update_post( [ 'ID' => $expired, 'post_status' => 'draft' ] );
        $this->assertSame( [ 'basic', '' ], $edit( 'draft', $member, $expired ) );

        // An old tab still says that the post is new: what is stored is what was paid.
        wp_update_post( [ 'ID' => $expired, 'post_status' => 'draft' ] );
        $this->assertSame( [ 'basic', '' ], $edit( 'draft', $member, $expired, [ 'wpuf_form_status' => 'new' ] ) );
        $this->assertSame( '', get_post_meta( $expired, '_wpuf_payment_status', true ) . get_post_meta( $expired, '_wpuf_pricing_field_cost', true ) );

        update_post_meta( $this->form_id, 'wpuf_form_settings', [ 'edit_post_status' => 'draft' ] + $settings );
        $twice = self::factory()->post->create( [ 'post_status' => 'publish', 'post_author' => $member ] );
        $this->assertSame( [ 'basic', '' ], $edit( 'publish', $member, $twice ) );
        $this->assertSame( 'draft', get_post_status( $twice ) );
        $this->assertSame( [ 'basic', '' ], $edit( 'draft', $member, $twice ) );
        update_post_meta( $this->form_id, 'wpuf_form_settings', $settings );

        // A draft that was never submitted takes the new choice, and is charged for it.
        $draft = self::factory()->post->create( [ 'post_status' => 'draft', 'post_author' => $member ] );
        update_post_meta( $draft, '_wpuf_draft_pending', 1 );
        $this->assertSame( 'gold', $edit( 'draft', $member, $draft )[0] );
        $this->assertSame( 'pending', get_post_status( $draft ) );
        $this->assertSame( 'pending', get_post_meta( $draft, '_wpuf_payment_status', true ) );
        $this->assertSame( 'gold', $edit( 'publish', self::factory()->user->create( [ 'role' => 'administrator' ] ) )[0] );

        // The fields the edit gets, from this form and from another one that asks no payment.
        wp_set_current_user( $member );
        // Paid already. 4.3.12 to 4.3.16 flagged a live post on Save Draft, and a post paid before its first
        // submit keeps the flag as well: neither is asked to pay again, nor may it take a dearer choice.
        foreach ( [ [ 'draft', '' ], [ 'draft', '2026-01-01 10:00:00' ], [ 'pending', '' ] ] as list( $status, $date ) ) {
            $paid = self::factory()->post->create( [ 'post_status' => $status, 'post_author' => $member ] + ( $date ? [ 'post_date' => $date, 'post_date_gmt' => $date ] : [] ) );
            update_post_meta( $paid, '_wpuf_draft_pending', 1 );
            update_post_meta( $paid, '_wpuf_payment_status', 'completed' );
            update_post_meta( $paid, '_wpuf_pricing_field_cost', 5 );

            $this->assertSame( [ 'basic', '' ], $edit( $status, $member, $paid ) );
            $this->assertSame( [ 'publish', 'completed', '5' ], [ get_post_status( $paid ), get_post_meta( $paid, '_wpuf_payment_status', true ), get_post_meta( $paid, '_wpuf_pricing_field_cost', true ) ] );
        }

        // A date the member gave the draft in WordPress does not make it a submitted post.
        foreach ( [ '2020-01-01 10:00:00', gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) ] as $date ) {
            foreach ( [ [], [ 'wpuf_form_status' => 'new' ] ] as $more ) {
                $dated = self::factory()->post->create( [ 'post_status' => 'draft', 'post_author' => $member ] );
                update_post_meta( $dated, '_wpuf_draft_pending', 1 );
                wp_set_current_user( $member );
                $request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $dated );
                $request->set_body_params( [ 'date' => str_replace( ' ', 'T', $date ) ] );
                $this->assertSame( 200, rest_do_request( $request )->get_status() );
                $this->assertNotSame( '0000-00-00 00:00:00', get_post( $dated )->post_date_gmt );

                $this->assertSame( 'gold', $edit( 'draft', $member, $dated, $more )[0] );
                $this->assertSame( [ 'pending', 'pending', '62' ], [ get_post_status( $dated ), get_post_meta( $dated, '_wpuf_payment_status', true ), get_post_meta( $dated, '_wpuf_pricing_field_cost', true ) ] );
            }
        }

        $fields = function ( $status, $form_id, $saved_draft = false ) use ( $member ) {
            $post_id = self::factory()->post->create( [ 'post_status' => $status, 'post_author' => $member ] );
            update_post_meta( $post_id, '_wpuf_draft_pending', $saved_draft ? 1 : '' );
            update_post_meta( $post_id, '_wpuf_form_id', $this->form_id );
            $fields = wpuf_edit_form_fields( $form_id === $this->form_id ? wpuf_get_form_fields( $form_id ) : [ [ 'template' => 'text_field', 'name' => 'plan' ], [ 'template' => 'text_field', 'name' => 'city' ] ], $post_id, $form_id );

            return array_map( fn( $field ) => ! empty( $field['inner_fields'] ) ? ! empty( $field['inner_fields']['column-1'][0]['locked'] ) : ! empty( $field['locked'] ), $fields );
        };
        $other = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );

        $this->assertSame( [ true, false, true ], $fields( 'publish', $this->form_id ) );
        $this->assertSame( [ true, false ], $fields( 'publish', $other ) );
        $this->assertSame( [ false, false, false ], $fields( 'draft', $this->form_id, true ) );
        $this->assertSame( [ true, false, true ], $fields( 'draft', $this->form_id ) );
        $this->assertSame( [ true, false, true ], $fields( 'publish', $this->form_id, true ), 'a flag left over on a live post opens nothing' );

        update_post_meta( $this->form_id, 'wpuf_form_settings', [ 'enable_pricing_payment' => 'off' ] + $settings );
        $this->assertSame( [ false, false, false ], $fields( 'publish', $this->form_id ) );
    }

    /**
     * One-value price fields charge a choice that comes as a list too.
     *
     * @dataProvider copies
     */
    public function test_a_choice_sent_as_a_list_costs_its_price( $class ) {
        foreach ( [ 'pricing_radio', 'pricing_dropdown' ] as $type ) {
            $this->add_field( [ 'input_type' => $type, 'template' => $type, 'name' => $type, 'enable_quantity' => 'yes', 'options' => [ 'big' => 'Big' ], 'prices' => [ 'big' => '7' ] ] );
        }

        $_POST = [ 'form_id' => $this->form_id, 'pricing_radio' => [ 'big' ], 'pricing_dropdown' => [ 'big', [ 'big' ] ], 'pricing_radio_qty' => '2' ];

        $this->assertEquals( 21, ( new $class() )->calculate_pricing_cost( 0, $_POST ) );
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
     * A choice costs the price of the option it is saved as, whatever came around it.
     *
     * @dataProvider copies
     */
    public function test_a_choice_costs_the_option_it_is_saved_as( $class ) {
        $prices = [ 'Gold' => '10', '1' => '1', '1.5' => '15' ];
        $this->add_field( [ 'input_type' => 'pricing_radio', 'template' => 'pricing_radio', 'name' => 'size', 'options' => $prices, 'prices' => $prices ] );
        $payment = new $class();

        foreach ( [ [ 'Gold<b></b>', 10 ], [ 'Go<i>ld', 10 ], [ '[gallery]Gold', 10 ], [ 1.5, 15 ], [ 1, 1 ], [ 'Silver', 0 ], [ '', 0 ] ] as list( $choice, $cost ) ) {
            $this->assertEquals( $cost, $payment->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id, 'size' => $choice ] ), (string) $choice );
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
        $this->add_field( [ 'input_type' => 'price_field', 'template' => 'price_field', 'name' => 'gift', 'wpuf_cond' => [ 'condition_status' => 'yes' ] ] );
        $this->assertEquals( 35, $payment->calculate_pricing_cost( 0, [ 'form_id' => $this->form_id, 'gift' => ' 10<b></b> ' ] ), 'an amount as it is saved' );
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
