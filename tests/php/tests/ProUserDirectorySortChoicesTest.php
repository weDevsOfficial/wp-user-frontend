<?php
/**
 * User Directory sort choices: an About field the visitor may not see is no
 * sort choice (its order would tell its values); the directory's own order
 * field stays. Runs with WPUF_TESTS_WITH_PRO=1.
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

        $c = wpuf()->platform();
        // The tests do not boot Pro's directory module; a directory service that says Pro is on.
        $directories = new class( $c->get( UserDirectoryStore::class ), $c->get( UserStore::class ) ) extends DirectoryService {
            public function is_pro() {
                return true;
            }
        };
        $members = new MemberService( $directories, $c->get( UserDirectoryStore::class ), $c->get( UserStore::class ), $c->get( MemberContentStore::class ) );

        return wp_list_pluck( $members->browse( $settings )['sort'], 'label', 'value' );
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
}
