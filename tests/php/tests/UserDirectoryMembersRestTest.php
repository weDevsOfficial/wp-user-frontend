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
        $out = $cells->invoke( wpuf()->platform()->get( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::class ), get_userdata( $user ), [ 'directory_layout' => 'layout-1', 'columns' => [ 'display_name', 'role' ] ], [] );

        $this->assertSame( [ 'role' ], array_keys( $out ) );
    }

    public function test_a_numeric_login_is_that_user_not_the_id() {
        $members = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::class );
        $other   = self::factory()->user->create( [ 'role' => 'author' ] );
        $digits  = self::factory()->user->create( [ 'role' => 'author', 'user_login' => (string) $other ] );
        $base    = wpuf()->platform()->get( DirectoryService::class )->defaults();
        $by_name = array_merge( $base, [ 'roles' => [ 'all' ], 'profile_base' => 'username' ] );
        $by_id   = array_merge( $by_name, [ 'profile_base' => 'user_id' ] );

        $this->assertSame( $digits, $members->member( $by_name, (string) $other )->ID, 'username links: the login wins' );
        $this->assertSame( $other, $members->member( $by_id, (string) $other )->ID, 'id links: the id wins' );
    }

    public function test_a_page_past_the_cap_keeps_the_capped_total() {
        self::factory()->user->create_many( 4, [ 'role' => 'author' ] );
        $directory = $this->directory( [ 'roles' => [ 'author' ], 'max_item' => 3, 'users_per_page' => 2, 'per_page' => 2 ] );

        $request = new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members" );
        $request->set_query_params( [ 'page' => 3 ] );
        $page = rest_do_request( $request )->get_data();

        $this->assertSame( [], $page['items'] );
        $this->assertSame( 3, $page['total'] );
    }

    public function test_a_number_field_sorts_by_number_and_leaves_other_user_queries_alone() {
        $ids = self::factory()->user->create_many( 3, [ 'role' => 'author' ] );

        add_user_meta( $ids[0], 'team_order', '10' );
        add_user_meta( $ids[1], 'team_order', '9' );

        $args  = [ 'role' => 'author', 'meta_key' => 'team_order', 'orderby' => 'meta_value_num', 'order' => 'ASC', 'fields' => 'ID' ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $store = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\Stores\UserStore::class );
        $other = null;
        $same  = null;
        $nest  = function () use ( &$other, &$same, &$nest, $store, $args ) {
            remove_action( 'pre_user_query', $nest, 1 );
            $other = ( new WP_User_Query( [ 'role' => 'author', 'number' => 1 ] ) )->request;
            $same  = $store->sorted_query( $args )->get_results();
        };

        add_action( 'pre_user_query', $nest, 1 );

        $this->assertEquals( [ $ids[1], $ids[0], $ids[2] ], $store->sorted_query( $args )->get_results() );
        $this->assertEquals( [ $ids[1], $ids[0], $ids[2] ], $same, 'the same sort inside another one' );
        $this->assertStringNotContainsString( 'wpuf_sort', $other );
        $this->assertStringNotContainsString( 'wpuf_sort', ( new WP_User_Query( [ 'role' => 'author' ] ) )->request );
    }

    public function test_comments_on_password_protected_posts_stay_hidden() {
        $user      = self::factory()->user->create( [ 'role' => 'author' ] );
        $open      = self::factory()->post->create( [ 'post_status' => 'publish' ] );
        $locked    = self::factory()->post->create( [ 'post_status' => 'publish', 'post_password' => 'secret' ] );
        $directory = $this->directory();

        self::factory()->comment->create( [ 'comment_post_ID' => $open, 'user_id' => $user, 'comment_approved' => 1, 'comment_content' => 'visible one' ] );
        self::factory()->comment->create( [ 'comment_post_ID' => $locked, 'user_id' => $user, 'comment_approved' => 1, 'comment_content' => 'hidden one' ] );

        $text = wp_json_encode( $this->get( "user-directories/{$directory}/members/{$user}/comments" )->get_data() );

        $this->assertStringContainsString( 'visible one', $text );
        $this->assertStringNotContainsString( 'hidden one', $text );
    }

    public function test_secret_user_fields_are_never_publishable() {
        foreach ( [ 'user_pass', 'user_activation_key', 'session_tokens', 'wp_capabilities', 'wp_user_level', 'community-events-location' ] as $key ) {
            $this->assertTrue( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::is_secret_key( $key ), $key );
        }

        $this->assertFalse( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::is_secret_key( 'first_name' ) );
    }
}
