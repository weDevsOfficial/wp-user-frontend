<?php
/**
 * The account profile card's social links: a user name or a full URL from the
 * `wpuf_social_*` fields, unsafe values dropped.
 *
 * @package WP_User_Frontend
 */

class AccountProfileSocialTest extends WP_UnitTestCase {

    public function test_social_links_from_names_and_urls() {
        $user = self::factory()->user->create();
        wp_set_current_user( $user );
        update_user_meta( $user, 'wpuf_social_facebook', 'wedevs' );
        update_user_meta( $user, 'wpuf_social_twitter', '@wedevs' );
        update_user_meta( $user, 'wpuf_social_linkedin', 'https://linkedin.com/company/wedevs' );
        update_user_meta( $user, 'wpuf_social_instagram', 'javascript:alert(1)' );

        $links = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->profile()['social'];

        $this->assertSame(
            [
                'facebook' => 'https://facebook.com/wedevs',
                'twitter'  => 'https://x.com/wedevs',
                'linkedin' => 'https://linkedin.com/company/wedevs',
            ],
            wp_list_pluck( $links, 'url', 'network' )
        );
    }
}
