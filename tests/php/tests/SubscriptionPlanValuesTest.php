<?php
/**
 * The plan save refuses what the editor refuses (direct REST calls too): an
 * empty name, a negative price, a recurring plan without a price or with a
 * billing cycle under 1, an empty sort order, a post limit that is not a whole number from -1 (a
 * limit the plan already has stays).
 *
 * @package WP_User_Frontend
 */

class SubscriptionPlanValuesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        do_action( 'rest_api_init' );
    }

    private function save( $title, $meta, $id = 0 ) {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/wpuf_subscription' );
        $request->set_param( 'subscription', [ 'ID' => $id, 'post_title' => $title, 'post_status' => 'publish', 'meta_value' => $meta ] );

        return rest_get_server()->dispatch( $request )->get_data();
    }

    public function test_bad_plan_values_are_refused() {
        $cases = [
            [ '', [ '_billing_amount' => '10' ], 'Plan name is required.' ],
            [ 'Neg', [ '_billing_amount' => '-5' ], 'Enter a price of 0 or more.' ],
            [ 'Rec free', [ '_billing_amount' => '0', '_recurring_pay' => 'on', '_billing_cycle_number' => '1' ], 'A recurring plan needs a price above 0.' ],
            [ 'Rec cycle', [ '_billing_amount' => '9', '_recurring_pay' => true, '_billing_cycle_number' => '-1' ], 'Enter a billing cycle of 1 or more.' ],
            [ 'Expiry', [ '_billing_amount' => '9', '_expiration_number' => '-5' ], 'Enter an expiry of 1 or more, or -1 for no expiry.' ],
            [ 'Limit', [ '_billing_amount' => '9', '_recurring_pay' => 'on', '_billing_cycle_number' => '1', '_enable_billing_limit' => 'on', '_billing_limit' => '0' ], 'Enter a billing limit of 1 or more.' ],
            [ 'Trial', [ '_billing_amount' => '9', '_recurring_pay' => 'on', '_billing_cycle_number' => '1', '_trial_status' => 'yes', '_trial_duration' => 'abc' ], 'Enter a trial length of 1 or more.' ],
            [ 'Sort', [ '_billing_amount' => '9', '_sort_order' => ' ' ], 'Sort order is required.' ],
            [ 'Posts', [ '_billing_amount' => '9', '_post_type_name' => [ 'post' => '-2' ] ], 'Enter each post limit as a whole number of 0 or more, or -1 for unlimited.' ],
            [ 'Pages', [ '_billing_amount' => '9', '_post_type_name' => [ 'post' => '5', 'page' => '2.5' ] ], 'Enter each post limit as a whole number of 0 or more, or -1 for unlimited.' ],
            [ 'CPT', [ '_billing_amount' => '9', 'additional_cpt_options' => [ 'product' => 'ten' ] ], 'Enter each post limit as a whole number of 0 or more, or -1 for unlimited.' ],
            [ 'Featured', [ '_billing_amount' => '9', '_total_feature_item' => '-3' ], 'Enter each post limit as a whole number of 0 or more, or -1 for unlimited.' ],
        ];

        foreach ( $cases as $case ) {
            $data = $this->save( $case[0], $case[1] );

            $this->assertFalse( $data['success'], $case[0] );
            $this->assertSame( $case[2], $data['message'] );
        }
    }

    public function test_valid_plans_still_save() {
        $this->assertNotSame( false, $this->save( 'One time', [ '_billing_amount' => '10', '_recurring_pay' => 'no', '_billing_cycle_number' => '-1' ] )['success'] ?? null );
        $this->assertNotSame( false, $this->save( 'Monthly', [ '_billing_amount' => '9', '_recurring_pay' => 'on', '_billing_cycle_number' => '1' ] )['success'] ?? null );
        $this->assertNotSame( false, $this->save( 'Forever', [ '_billing_amount' => '9', '_expiration_number' => '-1', '_recurring_pay' => 'on', '_billing_cycle_number' => '1', '_enable_billing_limit' => 'off', '_billing_limit' => '0', '_trial_status' => 'on', '_trial_duration' => '7' ] )['success'] ?? null );
    }

    public function test_post_limits_take_whole_numbers_and_a_saved_limit_stays() {
        $this->assertNotSame( false, $this->save( 'Limits', [ '_billing_amount' => '9', '_post_type_name' => [ 'post' => '-1', 'page' => '0', 'user_request' => '' ], '_total_feature_item' => '3' ] )['success'] ?? null );

        // A plan saved before the check, with a limit the editor now refuses.
        $old = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        update_post_meta( $old, '_post_type_name', [ 'post' => '-5' ] );

        $this->assertNotSame( false, $this->save( 'Old plan', [ '_billing_amount' => '9', '_post_type_name' => [ 'post' => '-5' ] ], $old )['success'] ?? null, 'an unchanged saved limit does not block the save' );
        $this->assertFalse( $this->save( 'Old plan', [ '_billing_amount' => '9', '_post_type_name' => [ 'post' => '-6' ] ], $old )['success'], 'a changed limit is checked' );
    }
}
