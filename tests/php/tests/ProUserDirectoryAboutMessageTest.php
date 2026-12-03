<?php
/**
 * Pro About tab: a restricted field's custom message turns {login} into a
 * log in link on every path (#1933). Runs with WPUF_TESTS_WITH_PRO=1.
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
        $this->assertStringContainsString( '>log in</a>', $html );
    }
}
