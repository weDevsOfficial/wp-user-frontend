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
     * @param array $settings Settings over the defaults
     *
     * @return int
     */
    private function directory( array $settings = [] ) {
        $store = wpuf()->platform()->get( UserDirectoryStore::class );
        $base  = wpuf()->platform()->get( DirectoryService::class )->defaults();

        return (int) $store->create( 'Members', array_merge( $base, [ 'roles' => [ 'all' ], 'social_fields' => [ 'facebook', 'twitter' ] ], $settings ) );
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

    public function test_draft_directory_is_not_public() {
        $directory = $this->directory();

        wp_update_post( [ 'ID' => $directory, 'post_status' => 'draft' ] );

        $this->assertSame( 404, $this->get( "user-directories/{$directory}/members" )->get_status() );
    }

    public function test_unlisted_and_excluded_members_are_unreachable() {
        $author    = self::factory()->user->create( [ 'role' => 'author' ] );
        $editor    = self::factory()->user->create( [ 'role' => 'editor' ] );
        $directory = $this->directory( [ 'roles' => [ 'author' ], 'exclude_users' => (string) $author ] );
        $other     = self::factory()->user->create( [ 'role' => 'author' ] );

        $this->assertSame( 200, $this->get( "user-directories/{$directory}/members/{$other}" )->get_status() );

        foreach ( [ $author, $editor ] as $user ) {
            $this->assertSame( 404, $this->get( "user-directories/{$directory}/members/{$user}" )->get_status() );
            $this->assertSame( 404, $this->get( "user-directories/{$directory}/members/{$user}/posts" )->get_status() );
        }
    }

    public function test_guests_get_no_email_and_the_table_only_chosen_columns() {
        $user      = self::factory()->user->create( [ 'role' => 'author', 'user_login' => 'secret-login', 'user_email' => 'jane@example.test' ] );
        $directory = $this->directory( [ 'directory_layout' => 'layout-1', 'columns' => [ 'display_name' ] ] );

        wp_set_current_user( 0 );

        $row = wp_list_filter( $this->get( "user-directories/{$directory}/members" )->get_data()['items'], [ 'id' => $user ] );
        $row = reset( $row );

        $this->assertSame( '', $row['email'] );

        // The table (Pro's layout-1) sends only the chosen columns: no username unless picked.
        $cells = new ReflectionMethod( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::class, 'cells' );
        $cells->setAccessible( true );
        $out = $cells->invoke( wpuf()->platform()->get( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::class ), get_userdata( $user ), [ 'directory_layout' => 'layout-1', 'columns' => [ 'display_name', 'role' ] ], false );

        $this->assertSame( [ 'role' ], array_keys( $out ) );
    }

    public function test_secret_user_fields_are_never_publishable() {
        foreach ( [ 'user_pass', 'user_activation_key', 'session_tokens', 'wp_capabilities', 'wp_user_level', 'community-events-location' ] as $key ) {
            $this->assertTrue( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::is_secret_key( $key ), $key );
        }

        $this->assertFalse( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::is_secret_key( 'first_name' ) );
    }
}
