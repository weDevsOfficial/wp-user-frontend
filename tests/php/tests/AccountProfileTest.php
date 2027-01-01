<?php
/**
 * The React account's profile: the logout link is a plain URL (no &amp;), so
 * the browser sends the nonce and the member is logged out; the profile
 * card's social links come from a user name or a full URL in the
 * `wpuf_social_*` fields, unsafe values dropped.
 *
 * @package WP_User_Frontend
 */

class AccountProfileTest extends WP_UnitTestCase {

    public function test_logout_url_is_not_html_escaped() {
        wp_set_current_user( self::factory()->user->create() );

        $url = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->profile()['logout_url'];

        $this->assertStringNotContainsString( '&amp;', $url );

        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

        $this->assertSame( 'logout', $query['action'] );
        $this->assertSame( 1, wp_verify_nonce( $query['_wpnonce'], 'log-out' ) );
    }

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
