<?php
/**
 * User Directory sort choices: an About field the visitor may not see is no
 * sort choice (its order would tell its values); the directory's own order
 * field stays. Nor does the list show it, in the table of either design.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\MemberContentStore;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

class ProUserDirectorySortChoicesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! defined( 'WPUF_PRO_ROOT' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        if ( ! function_exists( 'wpuf_ud_check_field_viewer_access' ) ) {
            require_once WPUF_PRO_ROOT . '/modules/user-directory/functions/users.php';
        }
    }

    private function choices() {
        $field = function ( $key, $label, $roles ) {
            return [ 'type' => 'meta_field', 'meta_key' => $key, 'label' => $label, 'viewer_roles' => $roles ];
        };
        $settings = [
            'orderby'            => 'wpuf_team_order',
            'about_tabs_content' => [
                $field( 'wpuf_job_title', 'Title', [ 'all' ] ),
                $field( 'wpuf_work_email', 'Work e-mail', [ 'logged_in' ] ),
                $field( 'wpuf_salary', 'Salary', [ 'administrator' ] ),
                $field( 'wpuf_team_order', 'Team order', [ 'administrator' ] ),
            ],
        ];

        return wp_list_pluck( $this->members()->browse( $settings )['sort'], 'label', 'value' );
    }

    private function members() {
        $c = wpuf()->platform();
        // The tests do not boot Pro's directory module; a directory service that says Pro is on.
        $directories = new class( $c->get( UserDirectoryStore::class ), $c->get( UserStore::class ) ) extends DirectoryService {
            public function is_pro() {
                return true;
            }
        };

        return new MemberService( $directories, $c->get( UserDirectoryStore::class ), $c->get( UserStore::class ), $c->get( MemberContentStore::class ) );
    }

    public function test_members_without_a_value_in_the_sorted_field_come_last() {
        $ids = [];

        foreach ( [ 'd' => 'delta', 'none' => null, 'b' => 'bravo', 'blank' => '', 'a' => 'alpha' ] as $name => $value ) {
            $ids[ $name ] = self::factory()->user->create( [ 'role' => 'author', 'display_name' => $name ] );

            if ( null !== $value ) {
                add_user_meta( $ids[ $name ], 'wpuf_team', $value );
            }
        }

        // Stored twice: still one row.
        add_user_meta( $ids['a'], 'wpuf_team', 'zulu' );

        $settings = [
            'roles'              => [ 'author' ],
            'users_per_page'     => 2,
            'orderby'            => 'wpuf_team',
            'about_tabs_content' => [ [ 'type' => 'meta_field', 'meta_key' => 'wpuf_team', 'label' => 'Team' ] ],
        ];
        $names    = function ( $order, $search = '' ) use ( $settings ) {
            $names = [];

            foreach ( [ 1, 2, 3 ] as $page ) {
                $data  = $this->members()->members( 0, $settings, [ 'order' => $order, 'page' => $page, 'search' => $search ] );
                $names = array_merge( $names, wp_list_pluck( $data['items'], 'name' ) );
            }

            $this->assertSame( count( $names ), $data['total'] );

            return $names;
        };

        $this->assertSame( [ 'a', 'b', 'd', 'none', 'blank' ], $names( 'asc' ) );
        $this->assertSame( [ 'd', 'b', 'a', 'none', 'blank' ], $names( 'desc' ) );
        $this->assertSame( [ 'none' ], $names( 'asc', 'none' ) );
    }

    public function test_a_visitor_sorts_only_by_fields_they_can_see_and_the_directory_order() {
        wp_set_current_user( 0 );
        $choices = $this->choices();

        $this->assertArrayHasKey( 'wpuf_job_title', $choices );
        $this->assertArrayHasKey( 'wpuf_team_order', $choices, 'The directory\'s own order stays a choice.' );
        $this->assertArrayNotHasKey( 'wpuf_work_email', $choices );
        $this->assertArrayNotHasKey( 'wpuf_salary', $choices );
    }

    public function test_a_logged_in_member_and_an_admin_see_their_fields() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $choices = $this->choices();
        $this->assertArrayHasKey( 'wpuf_work_email', $choices );
        $this->assertArrayNotHasKey( 'wpuf_salary', $choices );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertArrayHasKey( 'wpuf_salary', $this->choices() );
    }

    /**
     * An About field ticked for the list shows only to the viewers it is meant for: column and value.
     */
    public function test_the_list_shows_a_limited_field_only_to_its_viewers() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        update_user_meta( $member, 'wpuf_salary', '4200' );
        update_user_meta( $member, 'wpuf_job_title', 'Pilot' );
        $settings = function ( array $limit ) {
            $listed = [ 'type' => 'meta_field', 'show_in_listing' => true ];

            return [
                'directory_layout'   => 'layout-1',
                'about_tabs_content' => [ $listed + [ 'meta_key' => 'wpuf_job_title', 'label' => 'Title' ], $listed + [ 'meta_key' => 'wpuf_salary', 'label' => 'Salary' ] + $limit ],
            ];
        };
        $members = wpuf()->platform()->get( MemberService::class );
        $sees    = function ( array $limit ) use ( $members, $member, $settings ) {
            $columns = wp_list_pluck( $members->columns( $settings( $limit ) ), 'key' );
            $cells   = $members->row( get_userdata( $member ), $settings( $limit ), 0 )['cells'];

            $this->assertSame( 'Pilot', $cells['meta:wpuf_job_title'] );
            $this->assertSame( in_array( 'meta:wpuf_salary', $columns, true ), isset( $cells['meta:wpuf_salary'] ) );

            return '4200' === ( $cells['meta:wpuf_salary'] ?? '' );
        };

        wp_set_current_user( 0 );
        $this->assertTrue( $sees( [] ) );
        $this->assertTrue( $sees( [ 'viewer_roles' => [ 'guest' ] ] ) );
        $this->assertFalse( $sees( [ 'viewer_roles' => [ 'logged_in' ] ] ) );
        $this->assertFalse( $sees( [ 'viewer_role' => 'administrator' ] ), 'older settings' );
        $this->assertFalse( $sees( [ 'viewer_subscription_packs' => [ '7' ] ] ) );
        $this->assertFalse( $sees( [ 'viewer_roles' => [ 'administrator' ], 'viewer_access_logic' => 'or' ] ), 'the role rule holds, as in the profile' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertTrue( $sees( [ 'viewer_roles' => [ 'administrator' ] ] ) );
    }

    /**
     * The same for the columns of the classic table, first page and search, also for a list saved before 4.2.
     */
    public function test_the_classic_table_has_no_column_of_a_limited_field() {
        $ud = WPUF_PRO_ROOT . '/modules/user-directory/';

        foreach ( [ 'WPUF\\UserDirectory\\ShortCode' => 'ShortCode.php', 'WPUF\\UserDirectory\\Api\\WPUF_Pro_REST_Controller' => 'Api/WPUF_Pro_REST_Controller.php', 'WPUF\\UserDirectory\\Api\\User_Listing' => 'Api/User_Listing.php' ] as $class => $file ) {
            if ( ! class_exists( $class ) ) {
                require_once $ud . 'includes/' . $file;
            }
        }

        $listed = [ 'type' => 'meta_field', 'show_in_listing' => true ];
        $id     = self::factory()->post->create(
            [
                'post_type'    => 'wpuf_user_listing',
                'post_content' => wp_slash( wp_json_encode( [ 'about_tabs_content' => [ $listed + [ 'meta_key' => 'wpuf_job_title' ], $listed + [ 'meta_key' => 'wpuf_salary', 'viewer_roles' => [ 'administrator' ] ] ] ] ) ),
            ]
        );
        update_option( 'wpuf_userlisting', [ 'fields' => [ [ 'type' => 'meta', 'meta' => 'old_title', 'label' => 'Title', 'in_table' => 'yes', 'current_user_role' => 'all' ], [ 'type' => 'meta', 'meta' => 'old_salary', 'label' => 'Salary', 'in_table' => 'yes', 'current_user_role' => 'administrator' ] ] ] );
        $columns = function ( $class, $method, ...$args ) {
            $call = new ReflectionMethod( $class, $method );
            $call->setAccessible( true );

            return array_keys( $call->invoke( ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor(), ...$args ) );
        };

        foreach ( [ [ 0, [ 'wpuf_job_title' ], [ 'old_title' ] ], [ self::factory()->user->create( [ 'role' => 'administrator' ] ), [ 'wpuf_job_title', 'wpuf_salary' ], [ 'old_title', 'old_salary' ] ] ] as $case ) {
            wp_set_current_user( $case[0] );
            $this->assertSame( $case[1], $columns( 'WPUF\\UserDirectory\\ShortCode', 'get_meta_field_columns', $id ) );
            $this->assertSame( $case[1], $columns( 'WPUF\\UserDirectory\\Api\\User_Listing', 'get_meta_field_columns_for_directory', $id ) );
            $this->assertSame( $case[2], $columns( 'WPUF\\UserDirectory\\ShortCode', 'get_legacy_meta_field_columns' ) );
            $this->assertSame( $case[2], $columns( 'WPUF\\UserDirectory\\Api\\User_Listing', 'get_legacy_meta_field_columns' ) );
        }
    }
}
