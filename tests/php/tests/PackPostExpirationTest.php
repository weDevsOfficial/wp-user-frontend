<?php
/**
 * A pack with "Enable Post Expiration" gives a new post its expiration date, also when the pack itself does not end.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler;

/**
 * @covers \WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler
 */
class PackPostExpirationTest extends WP_UnitTestCase {

    const DATE = 'wpuf-post_expiration_date';

    /**
     * The expiration date a submission gives a post.
     *
     * @param string $expire   When the member's pack ends
     * @param bool   $is_new   First submission
     * @param array  $settings Form settings
     * @param string $enabled  The pack's switch
     *
     * @return string
     */
    private function date_of( $expire, $is_new, array $settings = [], $enabled = 'on' ) {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );

        update_user_meta(
            $user,
            '_wpuf_subscription_pack',
            [
                'pack_id'                    => 7,
                'expire'                     => $expire,
                '_enable_post_expiration'    => $enabled,
                '_post_expiration_time'      => '5 day',
                '_expired_post_status'       => 'draft',
                '_enable_mail_after_expired' => 'off',
            ]
        );
        wp_set_current_user( $user );

        $post = self::factory()->post->create( [ 'post_author' => $user ] );
        ( new ReflectionClass( Post_Form_Handler::class ) )->newInstanceWithoutConstructor()->wpuf_user_subscription_pack( $settings, $post, $is_new );

        return get_post_meta( $post, self::DATE, true );
    }

    public function test_a_new_post_expires_with_every_active_pack() {
        $later = gmdate( 'Y-m-d H:i:s', time() + MONTH_IN_SECONDS );
        $date  = gmdate( 'Y-m-d', strtotime( '+5 day' ) );

        // Unlimited, recurring and with an end.
        foreach ( [ 'unlimited', 'Unlimited', '', $later ] as $expire ) {
            $this->assertSame( $date, $this->date_of( $expire, true ), $expire );
        }

        $this->assertSame( '', $this->date_of( '2020-01-01 00:00:00', true ) );
        $this->assertSame( '', $this->date_of( 'unlimited', true, [], 'off' ) );
    }

    public function test_a_post_that_is_online_does_not_start_to_expire() {
        $this->assertSame( '', $this->date_of( 'unlimited', false ) );
        $this->assertSame( '', $this->date_of( '', false ) );
        // As before for a pack with an end.
        $this->assertNotSame( '', $this->date_of( gmdate( 'Y-m-d H:i:s', time() + MONTH_IN_SECONDS ), false ) );
    }

    public function test_the_pack_goes_before_the_form_on_a_new_post() {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Post_Expiration' ) ) {
            $this->markTestSkipped( 'The expiration of a form is WP User Frontend Pro.' );
        }

        $form = [ 'expiration_settings' => [ 'enable_post_expiration' => 'on', 'expiration_time_value' => 9, 'expiration_time_type' => 'day' ] ];

        $this->assertSame( gmdate( 'Y-m-d', strtotime( '+5 day' ) ), $this->date_of( 'unlimited', true, $form ) );
        // An edit keeps what the form does today.
        $this->assertSame( gmdate( 'Y-m-d', strtotime( '+9 day' ) ), $this->date_of( 'unlimited', false, $form ) );
    }
}
