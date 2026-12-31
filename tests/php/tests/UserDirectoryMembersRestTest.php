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

    /**
     * A role that is gone (deleted, or its plugin is off) stays chosen and lists nobody. An empty choice means
     * everybody, so dropping the role opened the directory and its limited fields (wpuf-pro#2117).
     */
    public function test_a_missing_role_never_turns_into_everybody() {
        $service = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\UserDirectory\DirectoryService::class );
        $stored  = function ( $id ) {
            return json_decode( get_post( $id )->post_content, true );
        };

        add_filter( 'wpuf_ud_skip_free_limits', '__return_true' );
        self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $id    = $service->save( 0, 'Gone', [ 'roles' => [ 'zgone' ] ] );
        $saved = $stored( $id );
        $this->assertSame( [ 'zgone' ], $saved['roles'] );
        $this->assertSame( 0, $service->member_count( $saved ) );

        // Saved again for another reason, as the screen sends it.
        $service->save( $id, 'Gone', [ 'primary_color' => '#111111', 'color_source' => 'custom' ] + $saved );
        $this->assertSame( [ 'zgone' ], $stored( $id )['roles'] );

        $response = rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/user-directories/' . $id . '/members' ) );
        $this->assertSame( [], $response->get_data()['items'] ?? null );

        // The count on the setup screen.
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $count = function ( array $roles ) {
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/admin/user-directories/member-count' );
            $request->set_query_params( [ 'roles' => $roles ] );

            return rest_do_request( $request )->get_data()['count'];
        };
        $this->assertSame( 0, $count( [ 'zgone' ] ) );
        $this->assertSame( $count( [ 'administrator' ] ), $count( [ 'administrator', 'zgone' ] ) );
        $this->assertSame( (int) count_users()['total_users'], $count( [ 'all' ] ) );

        // The role is back, with a key that has capital letters too.
        add_role( 'zgone', 'Gone' );
        add_role( 'zCapital', 'Capital' );
        self::factory()->user->create( [ 'role' => 'zgone' ] );
        self::factory()->user->create( [ 'role' => 'zCapital' ] );
        $this->assertSame( 1, $service->member_count( $stored( $id ) ) );

        // Deleted while a member still holds it: WordPress leaves it on the member.
        $holder  = get_users( [ 'role' => 'zgone' ] )[0];
        $shown   = function () use ( $id, $holder ) {
            $list    = rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/user-directories/' . $id . '/members' ) )->get_data()['items'];
            $profile = rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/user-directories/' . $id . '/members/' . $holder->ID ) );

            return [ wp_list_pluck( $list, 'id' ), $profile->get_status() ];
        };
        $this->assertSame( [ [ $holder->ID ], 200 ], $shown() );
        remove_role( 'zgone' );
        $service->save( $id, 'Gone', $stored( $id ) );
        $this->assertSame( [ [], 404 ], $shown(), 'the list and the profile say the same' );
        $this->assertSame( [ [ 'zgone' ], 0 ], [ $stored( $id )['roles'], $service->member_count( $stored( $id ) ) ] );
        $this->assertSame( [ 'editor' ], $service->roles_of( [ 'roles' => [ 'zgone', 'editor' ] ] ) );
        $this->assertSame( [ [], [], [] ], [ $service->roles_of( [] ), $service->roles_of( [ 'roles' => '' ] ), $service->roles_of( [ 'roles' => [ 'zgone', 'all' ] ] ) ] );
        add_role( 'zgone', 'Gone' );
        $this->assertSame( [ [ $holder->ID ], 200 ], $shown(), 'the role is back' );
        $service->save( $id, 'Gone', [ 'roles' => [ 'zCapital' ] ] + $saved );
        $this->assertSame( [ [ 'zCapital' ], 1 ], [ $stored( $id )['roles'], $service->member_count( $stored( $id ) ) ] );
        remove_role( 'zgone' );
        remove_role( 'zCapital' );

        // Who may see an About field (saved with Pro's module only, so asked directly).
        $clean = new ReflectionMethod( $service, 'sanitize_about' );
        $clean->setAccessible( true );
        $roles = function ( $viewers, $members ) use ( $clean, $service ) {
            $item = $clean->invoke( $service, [ [ 'id' => 1, 'type' => 'meta_field', 'label' => 'Phone', 'meta_key' => 'zphone', 'viewer_roles' => $viewers, 'profile_user_roles' => $members ] ] )[0]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key

            return [ $item['viewer_roles'], $item['profile_user_roles'] ];
        };
        $this->assertSame( [ [ 'zgone' ], [ 'zgone', 'editor' ] ], $roles( [ 'zgone' ], [ 'zgone', 'editor' ] ) );
        $this->assertSame( [ [ 'guest' ], [ 'all' ] ], $roles( [ 'guest' ], [] ) );
        $this->assertSame( [ [ 'all' ], [ 'all' ] ], $roles( [], [ '', [ 'x' ] ] ), 'nothing chosen is everybody' );
        $this->assertSame( [ '12' ], $service->role_keys( [ 12, null, [ 'x' ], '' ] ), 'a key sent as a number' );

        // No role picked lists everybody, as before.
        $service->save( $id, 'Gone', [ 'roles' => [] ] + $saved );
        $this->assertSame( [ 'all' ], $stored( $id )['roles'] );
        $service->save( $id, 'Gone', [ 'roles' => [ 'all', 'editor' ] ] + $saved );
        $this->assertSame( [ 'all' ], $stored( $id )['roles'] );
        remove_filter( 'wpuf_ud_skip_free_limits', '__return_true' );
    }
}
