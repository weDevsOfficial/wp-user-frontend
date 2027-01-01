<?php
/**
 * The mails before and after the end of a pack (wpuf-pro#2115).
 *
 * @package WP_User_Frontend
 */

/**
 * Pack expiry mail tests.
 */
class ProPackExpiryMailTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Admin\Subscription' ) ) {
            $this->markTestSkipped( 'Needs WP User Frontend Pro.' );
        }

        reset_phpmailer_instance();
        update_option( 'wpuf_mails', [ 'enable_subs_notification' => 'on', 'pre_sub_notification_date' => 7, 'post_sub_notification_date' => 3, 'pre_sub_exp_subject' => 'Ends soon', 'post_sub_exp_subject' => 'Ended', 'pre_sub_exp_body' => '{username}|{sub_pack_name}|{sub_pack_price}|{sub_end_date}|', 'post_sub_exp_body' => '{username}|{sub_pack_name}|{sub_pack_price}|{sub_end_date}|' ] );
    }

    private function pack( array $meta = [] ) {
        $id = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_title' => 'Gold' ] );

        foreach ( $meta + [ '_billing_amount' => '25', '_expiration_number' => '30', '_expiration_period' => 'day' ] as $key => $value ) {
            update_post_meta( $id, $key, $value );
        }

        return $id;
    }

    private function member( $login, $pack, $sub, $paid_days_ago = null ) {
        global $wpdb;

        $id = self::factory()->user->create( [ 'user_login' => $login, 'user_email' => $login . '@example.org' ] );
        update_user_meta( $id, '_wpuf_subscription_pack', $sub );

        if ( null !== $paid_days_ago ) {
            $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => $id, 'status' => 'completed', 'cost' => 25, 'pack_id' => $pack, 'created' => gmdate( 'Y-m-d H:i:s', time() - $paid_days_ago * DAY_IN_SECONDS ) ] );
        }

        return $id;
    }

    private function run_job() {
        reset_phpmailer_instance();
        ( new ReflectionClass( '\WeDevs\Wpuf\Pro\Admin\Subscription' ) )->newInstanceWithoutConstructor()->wpuf_send_subs_notification();
        $mails = [];

        foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $mail ) {
            $mails[ strstr( $mail['to'][0][0], '@', true ) ] = $mail['subject'] . ' ' . ( preg_match( '/\w+\|Gold\|[\d.]*\|[^|]*\|/', $mail['body'], $m ) ? $m[0] : $mail['body'] );
        }

        ksort( $mails );

        return $mails;
    }

    public function test_every_member_gets_the_right_mail_once() {
        $pack = $this->pack();
        $day  = function ( $days ) {
            return gmdate( 'Y-m-d 00:00:00', time() + $days * DAY_IN_SECONDS );
        };
        $sub  = function ( $expire ) use ( $pack ) {
            return [ 'pack_id' => $pack, 'expire' => $expire, 'recurring' => 'no' ];
        };

        // The ones that stopped the job come first.
        $this->member( 'a_cancelled', $pack, 'Cancel', 35 );
        $this->member( 'b_no_payment', $pack, 'cancel' );
        $this->member( 'c_no_end', $pack, $sub( 'unlimited' ), 40 );
        $this->member( 'd_recurring', $pack, [ 'pack_id' => $pack, 'expire' => '', 'recurring' => 'yes' ], 400 );
        $this->member( 'e_deleted_pack', 999999, [ 'pack_id' => 999999, 'expire' => $day( -5 ) ], 35 );
        $this->member( 'f_cancelled_no_end', $this->pack( [ '_expiration_number' => '-1' ] ), 'Cancel', 35 );
        $this->member( 'g_empty', $pack, '', 35 );
        $this->member( 'h_ends_soon', $pack, $sub( $day( 5 ) ), 25 );
        $this->member( 'i_ends_later', $pack, $sub( $day( 20 ) ), 10 );
        $this->member( 'j_ended', $pack, $sub( $day( -5 ) ), 35 );
        $this->member( 'k_ended_yesterday', $pack, $sub( $day( -1 ) ), 31 );
        $this->member( 'l_ended_long_ago', $pack, $sub( $day( -400 ) ), 430 );
        $this->member( 'm_cancelled_still_running', $pack, 'Cancel', 27 );

        $end   = function ( $days ) {
            return gmdate( 'l\,d F Y', time() + $days * DAY_IN_SECONDS );
        };
        $first = $this->run_job();

        $this->assertSame( [ 'a_cancelled', 'h_ends_soon', 'j_ended' ], array_keys( $first ) );
        $this->assertSame( 'Ended a_cancelled|Gold|25|' . $end( -5 ) . '|', $first['a_cancelled'] );
        $this->assertSame( 'Ends soon h_ends_soon|Gold|25|' . $end( 5 ) . '|', $first['h_ends_soon'] );
        $this->assertSame( 'Ended j_ended|Gold|25|' . $end( -5 ) . '|', $first['j_ended'] );
        $this->assertSame( [], $this->run_job(), 'each mail once' );

        // A new pack starts again.
        $member = get_user_by( 'login', 'j_ended' )->ID;
        \WeDevs\Wpuf\Platform\Stores\Stores::user_packs()->clear_expiry_notices( $member );
        update_user_meta( $member, '_wpuf_subscription_pack', $sub( $day( 2 ) ) );
        $this->assertSame( [ 'j_ended' ], array_keys( $this->run_job() ) );
    }

    public function test_no_mail_while_the_setting_is_off() {
        $pack = $this->pack();
        $this->member( 'off_member', $pack, [ 'pack_id' => $pack, 'expire' => gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ) ], 28 );
        update_option( 'wpuf_mails', [ 'enable_subs_notification' => 'off' ] + get_option( 'wpuf_mails' ) );

        $this->assertSame( [], $this->run_job() );
    }
}
