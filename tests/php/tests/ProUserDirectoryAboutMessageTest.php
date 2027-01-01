<?php
/**
 * Pro About tab: a restricted field's custom message turns {login} into a
 * log in link on every path (#1933); an item's role rules (who may see it,
 * on whose profiles) use every role of the viewer and of the profile owner.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\MemberContentStore;

class ProUserDirectoryAboutMessageTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! defined( 'WPUF_PRO_ROOT' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $ud = WPUF_PRO_ROOT . '/modules/user-directory/';

        if ( ! function_exists( 'wpuf_ud_check_field_viewer_access' ) ) {
            require_once $ud . 'functions/users.php';
        }

        if ( ! class_exists( '\WPUF\UserDirectory\ShortCode' ) ) {
            require_once $ud . 'includes/ShortCode.php';
        }

        wp_set_current_user( 0 );
    }

    public function test_role_gated_message_has_a_log_in_link_not_a_placeholder() {
        $member = self::factory()->user->create_and_get( [ 'role' => 'subscriber' ] );
        $field  = [
            'type'            => 'meta_field',
            'meta_key'        => 'wpuf_profile_phone',
            'label'           => 'Phone',
            'viewer_roles'    => [ 'logged_in' ],
            'field_view_type' => 'show_custom_message',
            'custom_message'  => 'Please {login} to see the phone number.',
        ];

        $about   = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\ProfileAbout( wpuf()->platform()->get( MemberContentStore::class ) );
        $profile = $about->add( [], $member, [ 'about_tabs_content' => [ $field ] ] );
        $html    = $profile['about']['items'][0]['html'];

        $this->assertStringNotContainsString( '{login}', $html );
        $this->assertStringContainsString( 'class="wpuf-ud-login-link"', $html );
        $this->assertStringContainsString( '>Log in</a>', $html );
    }

    /**
     * An Image/File section tied to a field shows all of the field's files, not
     * the first 8 (#2055), and an empty field shows nothing (#2056).
     */
    public function test_image_file_section_shows_every_file_of_its_field_and_nothing_when_empty() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        for ( $i = 0; $i < 10; $i++ ) {
            $id = self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/jpeg', 'file' => "gallery-$i.jpg" ] );
            add_user_meta( $member, 'artist_gallery', $id );
        }

        // An upload outside the field must not show up under it.
        self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/jpeg', 'file' => 'avatar.jpg' ] );

        $about = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\ProfileAbout( wpuf()->platform()->get( MemberContentStore::class ) );
        $user  = get_userdata( $member );

        $profile = $about->add( [], $user, [ 'about_tabs_content' => [ [ 'type' => 'image_file', 'meta_key' => 'artist_gallery', 'label' => 'Gallery' ] ] ] );
        $this->assertCount( 10, $profile['about']['items'][0]['files'] );

        $empty = $about->add( [], $user, [ 'about_tabs_content' => [ [ 'type' => 'image_file', 'meta_key' => 'empty_gallery', 'label' => 'Empty' ] ] ] );
        $this->assertEmpty( $empty['about']['items'] ?? [] );
    }

    /**
     * The labels of the About items a viewer sees on a member's profile.
     *
     * @param int   $member Profile owner
     * @param array $rules  Role rules of the Contact section
     *
     * @return string[]
     */
    private function about_labels( $member, array $rules ) {
        $about   = new \WeDevs\Wpuf\Pro\Platform\UserDirectory\ProfileAbout( wpuf()->platform()->get( MemberContentStore::class ) );
        $profile = $about->add( [], get_userdata( $member ), [ 'about_tabs_content' => [ [ 'type' => 'section', 'label' => 'Contact' ] + $rules ] ] );

        return wp_list_pluck( $profile['about']['items'], 'label' );
    }

    /**
     * An item for editors shows to a viewer whose second role is editor; an
     * item for signed-in users shows to a signed-in user without a role, not
     * to a visitor.
     */
    public function test_an_about_item_shows_to_a_viewer_allowed_by_any_of_their_roles() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        $viewer = new WP_User( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $viewer->add_role( 'editor' );
        wp_set_current_user( $viewer->ID );
        $this->assertSame( [ 'Contact' ], $this->about_labels( $member, [ 'viewer_roles' => [ 'editor' ] ] ), 'second role allowed' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertSame( [], $this->about_labels( $member, [ 'viewer_roles' => [ 'editor' ] ] ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => '' ] ) );
        $this->assertSame( [ 'Contact' ], $this->about_labels( $member, [ 'viewer_roles' => [ 'logged_in' ] ] ), 'signed in without a role' );

        wp_set_current_user( 0 );
        $this->assertSame( [], $this->about_labels( $member, [ 'viewer_roles' => [ 'logged_in' ] ] ), 'visitor' );
    }

    /**
     * An item shown only on authors' profiles shows on the profile of a member
     * whose second role is author.
     */
    public function test_an_about_item_for_some_profiles_follows_every_role_of_the_profile_owner() {
        $author_too = new WP_User( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $author_too->add_role( 'author' );

        $this->assertSame( [ 'Contact' ], $this->about_labels( $author_too->ID, [ 'profile_user_roles' => [ 'author' ] ] ) );
        $this->assertSame( [], $this->about_labels( self::factory()->user->create( [ 'role' => 'subscriber' ] ), [ 'profile_user_roles' => [ 'author' ] ] ) );
    }

    /**
     * A theme's copy of the classic About template passes the viewer's one
     * role, as before: that still works.
     */
    public function test_a_classic_template_passing_one_role_still_works() {
        $this->assertTrue( \WPUF\UserDirectory\ShortCode::can_user_see_field( 'subscriber', [ 'viewer_role' => [ 'editor' ] ], 'editor' ) );
        $this->assertFalse( \WPUF\UserDirectory\ShortCode::can_user_see_field( 'subscriber', [ 'viewer_role' => [ 'editor' ] ], 'subscriber' ) );
    }
}
