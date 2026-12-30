<?php
/**
 * Pro User Directory field privacy on the React directory: a field the member
 * set to "Only me" (and the admin lets members control) is blank for other
 * viewers in the card, table cells and profile, and cannot match a search;
 * the member and an administrator still see it, as on the classic directory.
 *
 * @package WP_User_Frontend
 */

class UserDirectoryMemberPrivacyTest extends WP_UnitTestCase {

    private static $member;
    private static $viewer;
    private static $admin;

    public static function wpSetUpBeforeClass( $factory ) {
        // The suite does not switch Pro modules on; load the two module classes the rules use.
        $module = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/user-directory/includes/' : '';

        foreach ( [ 'Admin/FieldPrivacy.php' => 'WPUF\UserDirectory\Admin\FieldPrivacy', 'FieldVisibility.php' => 'WPUF\UserDirectory\FieldVisibility' ] as $file => $class ) {
            if ( $module && ! class_exists( $class ) && file_exists( $module . $file ) ) {
                require_once $module . $file;
            }
        }

        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberPrivacy' ) || ! class_exists( 'WPUF\UserDirectory\FieldVisibility' ) ) {
            return;
        }

        // The admin lets members control these two fields (a profile form opts them in).
        $form = $factory->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );

        foreach ( [ 'wpuf_profile_phone', 'address', 'wpuf_social_linkedin' ] as $i => $name ) {
            $factory->post->create(
                [
                    'post_type'    => 'wpuf_input',
                    'post_parent'  => $form,
                    'post_status'  => 'publish',
                    'menu_order'   => $i,
                    'post_content' => maybe_serialize( [ 'template' => 'text_field', 'name' => $name, 'label' => $name, 'is_meta' => 'yes', 'user_controls_visibility' => 'yes' ] ),
                ]
            );
        }

        self::$member = $factory->user->create( [ 'role' => 'subscriber' ] );
        self::$viewer = $factory->user->create( [ 'role' => 'subscriber' ] );
        self::$admin  = $factory->user->create( [ 'role' => 'administrator' ] );

        update_user_meta( self::$member, 'wpuf_field_visibility_wpuf_profile_phone', 'only_me' );
        update_user_meta( self::$member, 'wpuf_field_visibility_address', 'only_me' );
        update_user_meta( self::$member, 'wpuf_field_visibility_wpuf_social_linkedin', 'only_me' );
    }

    public function set_up() {
        parent::set_up();

        if ( ! self::$member ) {
            $this->markTestSkipped( 'Field privacy is WP User Frontend Pro (User Directory)' );
        }
    }

    private function card() {
        return [
            'phone'   => '555-0101',
            'socials' => [ [ 'key' => 'linkedin', 'url' => 'https://linkedin.com/in/x' ], [ 'key' => 'facebook', 'url' => 'https://facebook.com/x' ] ],
            'cells' => [ 'meta:wpuf_profile_phone' => '555-0101', 'meta:city' => 'Dhaka', 'role' => 'Subscriber' ],
        ];
    }

    public function test_another_member_gets_the_hidden_fields_blank() {
        wp_set_current_user( self::$viewer );
        $privacy = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberPrivacy();
        $user    = get_user_by( 'id', self::$member );

        $row = $privacy->row( $this->card(), $user );
        $this->assertSame( '', $row['phone'] );
        $this->assertSame( '', $row['cells']['meta:wpuf_profile_phone'] );
        // A field the member did not hide stays.
        $this->assertSame( 'Dhaka', $row['cells']['meta:city'] );
        $this->assertSame( 'Subscriber', $row['cells']['role'] );
        // The hidden LinkedIn goes, the public Facebook stays.
        $this->assertSame( [ 'facebook' ], wp_list_pluck( $row['socials'], 'key' ) );

        $this->assertSame( '', $privacy->profile( [ 'address' => 'Secret Street 1' ], $user )['address'] );
    }

    public function test_the_member_and_an_administrator_still_see_them() {
        $privacy = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberPrivacy();
        $user    = get_user_by( 'id', self::$member );

        foreach ( [ self::$member, self::$admin ] as $viewer ) {
            wp_set_current_user( $viewer );
            $this->assertSame( '555-0101', $privacy->row( $this->card(), $user )['phone'] );
            $this->assertCount( 2, $privacy->row( $this->card(), $user )['socials'] );
            $this->assertSame( 'Secret Street 1', $privacy->profile( [ 'address' => 'Secret Street 1' ], $user )['address'] );
        }
    }

    public function test_a_search_on_a_hidden_field_skips_members_who_hid_it() {
        $args = ( new \WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberPrivacy() )->query(
            [ 'meta_query' => [ [ 'key' => 'wpuf_profile_phone', 'value' => '555-0101', 'compare' => 'LIKE' ] ] ]
        );

        $this->assertStringContainsString( 'wpuf_field_visibility_wpuf_profile_phone', wp_json_encode( $args['meta_query'] ) );
        $this->assertNotContains( self::$member, ( new WP_User_Query( $args + [ 'fields' => 'ID' ] ) )->get_results() );
    }

    public function test_a_list_sorted_by_a_hidden_field_leaves_out_members_who_hid_it() {
        update_user_meta( self::$member, 'wpuf_profile_phone', '555-0101' );

        $args = ( new \WeDevs\Wpuf\Pro\Platform\UserDirectory\MemberPrivacy() )->query( [ 'meta_key' => 'wpuf_profile_phone', 'orderby' => 'meta_value' ] );
        $ids  = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\Stores\UserStore::class )->sorted_query( $args + [ 'fields' => 'ID' ] )->get_results();

        // No value, and nothing hidden: listed.
        $this->assertContains( (string) self::$viewer, $ids );
        $this->assertNotContains( (string) self::$member, $ids );
    }
}
