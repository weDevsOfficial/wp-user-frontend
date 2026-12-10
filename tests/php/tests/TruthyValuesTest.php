<?php
/**
 * Toggles are stored as 'on'/'off', 'yes'/'no', 'true'/'false', '1'/'0' or
 * real booleans, depending on the screen that saved them (classic editor,
 * Vue / React editor, REST, imports). Every reader must give the same answer
 * for every "on" shape and every "off" shape (truthy/falsy pass 2026-12-10).
 *
 * @package WP_User_Frontend
 */

class TruthyValuesTest extends WP_UnitTestCase {

    const ON  = [ 'on', 'yes', 'true', '1', true, 1 ];
    const OFF = [ 'off', 'no', 'false', '0', '', false, 0, null ];

    public function test_the_toggle_helper_reads_every_shape() {
        foreach ( self::ON as $value ) {
            $this->assertTrue( wpuf_is_checkbox_or_toggle_on( $value ), var_export( $value, true ) );
        }

        foreach ( self::OFF as $value ) {
            $this->assertFalse( wpuf_is_checkbox_or_toggle_on( $value ), var_export( $value, true ) );
        }
    }

    /**
     * The plans page lists recurring billing, trial, post expiry and expiry
     * mails for packs saved by the React editor ('on') as for the classic one ('yes').
     */
    public function test_pack_features_follow_every_shape() {
        $features = function ( $value ) {
            $pack             = new stdClass();
            $pack->ID         = 1;
            $pack->meta_value = [
                '_enable_post_expiration'    => $value,
                '_post_expiration_time'      => '7 day',
                '_recurring_pay'             => $value,
                '_billing_cycle_number'      => 1,
                '_cycle_period'              => 'month',
                '_trial_status'              => $value,
                '_trial_duration'            => 3,
                '_trial_duration_type'       => 'day',
                '_enable_mail_after_expired' => $value,
            ];

            return count( wpuf_subscription_pack_features( $pack ) );
        };

        $off = $features( 'off' );

        foreach ( [ 'on', 'yes' ] as $value ) {
            $this->assertGreaterThan( $off, $features( $value ), $value . ' lists more than off' );
            $this->assertSame( $features( 'yes' ), $features( $value ) );
        }

        foreach ( [ 'no', '', 'false' ] as $value ) {
            $this->assertSame( $off, $features( $value ), var_export( $value, true ) );
        }
    }
}
