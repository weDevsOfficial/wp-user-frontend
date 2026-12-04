<?php
/**
 * The User Directory's extension points for Pro on the React directory: the
 * settings sanitize filter, the members route's extra query parameters (into
 * the member query and the page), and the directory's Show Email / Show
 * Phone settings on the list.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

/**
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\DirectoryService
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\MemberService
 * @covers \WeDevs\Wpuf\Platform\REST\Controllers\UserDirectoryMembersController
 */
class UserDirectoryExtensionPointsTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }
    }

    /**
     * A published directory listing every role.
     *
     * @param array $settings Settings over the defaults
     *
     * @return int
     */
    private function directory( array $settings = [] ) {
        $base = wpuf()->platform()->get( DirectoryService::class )->defaults();

        return (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Members', array_merge( $base, [ 'roles' => [ 'all' ] ], $settings ) );
    }

    public function test_the_sanitize_filter_decides_the_pro_keys() {
        // Pro's screen (the class check is Pro's module; the options filter stands in for it).
        add_filter(
            'wpuf_ud_admin_options',
            function ( $options ) {
                $options['pro'] = true;

                return $options;
            }
        );
        add_filter(
            'wpuf_ud_sanitize_settings',
            function ( $out, $input, $stored ) {
                $out['az_index'] = (bool) rest_sanitize_boolean( $input['az_index'] ?? $stored['az_index'] ?? false );

                return $out;
            },
            10,
            3
        );

        $service = new DirectoryService( wpuf()->platform()->get( UserDirectoryStore::class ), wpuf()->platform()->get( UserStore::class ) );
        $out     = $service->sanitize( [ 'az_index' => '1', 'not_a_setting' => 'x' ], [] );

        $this->assertTrue( $out['az_index'] );
        $this->assertArrayNotHasKey( 'not_a_setting', $out );
    }

    public function test_extra_query_params_reach_the_member_query_and_the_page() {
        $seen = null;

        add_filter(
            'wpuf_ud_member_query_params',
            function ( $params ) {
                $params['az_letter'] = [
                    'type'              => 'string',
                    'default'           => '',
                    'validate_callback' => 'rest_validate_request_arg',
                    'sanitize_callback' => function ( $value ) {
                        return preg_match( '/^[a-z]$/i', $value ) ? strtoupper( $value ) : '';
                    },
                ];

                return $params;
            }
        );
        add_filter(
            'wpuf_ud_free_user_query_args',
            function ( $args, $settings, $id, $query = [] ) use ( &$seen ) {
                $seen = $query;

                return $args;
            },
            10,
            4
        );
        add_filter(
            'wpuf_ud_members_page',
            function ( $page, $settings, $id, $query ) {
                $page['letter'] = $query['az_letter'] ?? null;

                return $page;
            },
            10,
            4
        );
        // A fresh server, so the routes register again with the params added above
        // (an earlier test may have built the server already).
        $GLOBALS['wp_rest_server'] = null;
        rest_get_server();

        $directory = $this->directory();
        $request   = new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members" );

        $request->set_query_params( [ 'az_letter' => 'm' ] );
        $response = rest_do_request( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'M', $seen['az_letter'] );
        $this->assertSame( 'M', $response->get_data()['letter'] );

        // A parameter no filter registered never reaches the query.
        $request->set_query_params( [ 'az_letter' => 'q', 'unknown' => 'x' ] );
        rest_do_request( $request );
        $this->assertArrayNotHasKey( 'unknown', $seen );
    }

    public function test_show_email_and_phone_settings_hide_them_on_the_list_only() {
        $member    = self::factory()->user->create( [ 'role' => 'author', 'user_email' => 'jane@example.test' ] );
        $viewer    = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $members   = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::class );
        $base      = wpuf()->platform()->get( DirectoryService::class )->defaults();
        $hidden    = array_merge( $base, [ 'roles' => [ 'all' ], 'show_email' => false, 'show_phone' => '0' ] );
        $shown     = array_merge( $base, [ 'roles' => [ 'all' ] ] );

        update_user_meta( $member, 'wpuf_profile_phone', '555-0101' );
        wp_set_current_user( $viewer );

        $row = $members->row( get_userdata( $member ), $hidden, 1 );
        $this->assertSame( '', $row['email'] );
        $this->assertSame( '', $row['phone'] );

        // Unset: shown (the classic default), as before.
        $row = $members->row( get_userdata( $member ), $shown, 1 );
        $this->assertSame( 'jane@example.test', $row['email'] );
        $this->assertSame( '555-0101', $row['phone'] );

        // The classic profile does not read them.
        $profile = $members->profile( get_userdata( $member ), $hidden, 1 );
        $this->assertSame( 'jane@example.test', $profile['email'] );
    }
}
