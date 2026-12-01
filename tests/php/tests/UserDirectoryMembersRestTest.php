<?php
/**
 * Public User Directory member routes: module gate and social links.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

/**
 * @covers \WeDevs\Wpuf\Platform\REST\Controllers\UserDirectoryMembersController
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\MemberService
 */
class UserDirectoryMembersRestTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        // The free module registers the post type on a normal request.
        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }

        do_action( 'rest_api_init' );
    }

    public function tear_down() {
        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }

        parent::tear_down();
    }

    /**
     * A published directory listing every role.
     *
     * @return int
     */
    private function directory() {
        $store = wpuf()->platform()->get( UserDirectoryStore::class );
        $base  = wpuf()->platform()->get( DirectoryService::class )->defaults();

        return (int) $store->create( 'Members', array_merge( $base, [ 'roles' => [ 'all' ], 'social_fields' => [ 'facebook', 'twitter' ] ] ) );
    }

    /**
     * GET a public route.
     *
     * @param string $route Route under wpuf/v1
     *
     * @return WP_REST_Response
     */
    private function get( $route ) {
        return rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/' . $route ) );
    }

    public function test_members_are_gone_while_no_directory_module_runs() {
        $open   = $this->directory();
        $closed = $this->directory();

        $this->assertSame( 200, $this->get( "user-directories/{$open}/members" )->get_status() );

        // Free's module off and Pro's absent: develop has no directory routes then.
        unregister_post_type( UserDirectoryStore::POST_TYPE );

        $this->assertSame( 404, $this->get( "user-directories/{$closed}/members" )->get_status() );
    }

    public function test_full_social_url_is_linked_as_typed() {
        $directory = $this->directory();
        $user      = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        update_user_meta( $user, 'wpuf_social_facebook', 'https://facebook.com/jane.doe' );
        update_user_meta( $user, 'wpuf_social_twitter', '@janedoe' );

        $response = $this->get( "user-directories/{$directory}/members/{$user}" );
        $urls     = wp_list_pluck( $response->get_data()['socials'], 'url', 'key' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'https://facebook.com/jane.doe', $urls['facebook'] );
        $this->assertSame( 'https://x.com/janedoe', $urls['twitter'] );
    }
}
