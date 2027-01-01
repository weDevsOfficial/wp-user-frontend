<?php
/**
 * User Directory scope: public files, login search, search rate limit, tag suggest taxonomies.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\MemberContentStore;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

/**
 * @covers \WeDevs\Wpuf\Platform\Stores\MemberContentStore
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\MemberService
 */
class UserDirectoryPrivacyScopeTest extends WP_UnitTestCase {

    public function tear_down() {
        remove_all_filters( 'wpuf_ud_member_hidden_file_ids' );
        remove_all_filters( 'wpuf_rate_limit' );
        parent::tear_down();
    }

    private function attachment( $user, $parent ) {
        return self::factory()->attachment->create(
            [
                'post_author'    => $user,
                'post_parent'    => $parent,
                'post_mime_type' => 'image/png',
                'file'           => 'a.png',
            ]
        );
    }

    public function test_files_are_only_the_ones_on_published_posts_and_not_hidden() {
        $user      = self::factory()->user->create();
        $published = self::factory()->post->create( [ 'post_author' => $user ] );
        $draft     = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft' ] );

        $public   = $this->attachment( $user, $published );
        $hidden   = $this->attachment( $user, $published );
        $on_draft = $this->attachment( $user, $draft );
        $loose    = $this->attachment( $user, 0 );

        add_filter(
            'wpuf_ud_member_hidden_file_ids',
            function () use ( $hidden ) {
                return [ $hidden ];
            }
        );

        $ids = wp_list_pluck( ( new MemberContentStore() )->files( $user ), 'ID' );

        $this->assertSame( [ $public ], array_map( 'intval', $ids ) );
        $this->assertNotContains( $on_draft, $ids );
        $this->assertNotContains( $loose, $ids );
    }

    public function test_login_is_searchable_only_where_the_directory_shows_it() {
        $this->assertTrue( MemberService::shows_login( [ 'profile_base' => 'username' ] ) );
        $this->assertFalse( MemberService::shows_login( [ 'profile_base' => 'user_id' ] ) );
        $this->assertTrue( MemberService::shows_login( [ 'profile_base' => 'user_id', 'columns' => 'display_name,user_login' ] ) );
        $this->assertTrue( MemberService::shows_login( [ 'profile_base' => 'user_id', 'name_format' => 'user_login' ] ) );
    }

    public function test_tag_suggest_skips_internal_taxonomies() {
        register_taxonomy( 'wpuf_internal_tax', 'post', [ 'public' => false, 'show_ui' => false ] );
        register_taxonomy( 'wpuf_open_tax', 'post', [ 'public' => true ] );
        self::factory()->term->create( [ 'taxonomy' => 'wpuf_internal_tax', 'name' => 'Secret Term' ] );
        self::factory()->term->create( [ 'taxonomy' => 'wpuf_open_tax', 'name' => 'Secret Open' ] );

        wp_set_current_user( 0 );

        $this->assertSame( [], wpuf_tag_suggestions( 'wpuf_internal_tax', 'Secret' ) );
        $this->assertSame( [ 'Secret Open' ], wpuf_tag_suggestions( 'wpuf_open_tax', 'Secret' ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $this->assertSame( [ 'Secret Term' ], wpuf_tag_suggestions( 'wpuf_internal_tax', 'Secret' ) );
    }

    public function test_classic_search_is_rate_limited() {
        // With Pro loaded the free module (and its API class) does not boot.
        if ( ! class_exists( \WeDevs\Wpuf\Modules\User_Directory\Api\Directory::class ) ) {
            $this->markTestSkipped( 'The free User Directory module is not loaded.' );
        }

        $controller = new \WeDevs\Wpuf\Modules\User_Directory\Api\Directory();

        add_filter(
            'wpuf_rate_limit',
            function () {
                return 1;
            }
        );

        $request = new WP_REST_Request( 'GET', '/wpuf/v1/user_directory/search' );
        $request->set_param( 'search', 'jo' );

        // First search passes the limit (no directory: 400), the next one is refused.
        $this->assertSame( 'directory_required', $controller->search_users( $request )->get_error_code() );
        $this->assertSame( 'too_many_requests', $controller->search_users( $request )->get_error_code() );
    }

    /**
     * The classic directory's search answers without the e-mail when its "Show email" setting is off,
     * also for a logged-in member.
     */
    public function test_classic_search_leaves_out_the_email_the_directory_hides() {
        if ( ! class_exists( \WeDevs\Wpuf\Modules\User_Directory\Api\Directory::class ) ) {
            $this->markTestSkipped( 'The free User Directory module is not loaded.' );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber', 'user_email' => 'listed-member@example.test' ] ) );

        foreach ( [ true, false ] as $shown ) {
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/user_directory/search' );
            $request->set_param(
                'directory_id',
                self::factory()->post->create( [ 'post_type' => \WeDevs\Wpuf\Modules\User_Directory\User_Directory::POST_TYPE, 'post_status' => 'publish', 'post_content' => wp_json_encode( [ 'show_email' => $shown ] ) ] )
            );

            $answer = ( new \WeDevs\Wpuf\Modules\User_Directory\Api\Directory() )->search_users( $request );
            $this->assertSame( $shown, false !== strpos( wp_json_encode( $answer ), 'listed-member@example.test' ) );
        }
    }
}
