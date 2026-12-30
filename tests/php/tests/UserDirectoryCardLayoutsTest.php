<?php
/**
 * The card layouts of Pro's newer designs (layout-11 to 18): which About fields
 * a card gets and for whom, and that the older layouts and the free plugin stay
 * as they are. Expert Card's tags are in UserDirectoryProFiltersTest.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

/**
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\MemberService
 */
class UserDirectoryCardLayoutsTest extends WP_UnitTestCase {

    private $member;

    public function set_up() {
        parent::set_up();

        $this->member = self::factory()->user->create_and_get( [ 'role' => 'subscriber', 'description' => 'Tea &amp; <b>code</b>' ] );
        update_user_meta( $this->member->ID, 'job', 'Pilot' );
        update_user_meta( $this->member->ID, 'pay', '4200' );
        wp_set_current_user( 0 );
    }

    private function settings( $layout ) {
        $field = function ( $key, $label, array $more = [] ) {
            return [ 'type' => 'meta_field', 'meta_key' => $key, 'label' => $label ] + $more;
        };

        return [
            'directory_layout'   => $layout,
            'about_tabs_content' => [
                $field( 'job', 'Title', [ 'show_in_listing' => true ] ),
                $field( 'description', 'Bio', [ 'show_in_listing' => true ] ),
                $field( 'pay', 'Pay', [ 'show_in_listing' => true, 'viewer_roles' => [ 'administrator' ] ] ),
                $field( 'hidden', 'Not ticked' ),
            ],
        ];
    }

    private function members() {
        return wpuf()->platform()->get( MemberService::class );
    }

    public function test_a_card_gets_the_ticked_fields_the_viewer_may_see_in_their_order_as_text() {
        foreach ( MemberService::FIELD_LAYOUTS as $layout ) {
            $settings = $this->settings( $layout );

            $this->assertSame( [ [ 'key' => 'meta:job', 'label' => 'Title' ], [ 'key' => 'meta:description', 'label' => 'Bio' ] ], $this->members()->fields( $settings ), $layout );
            $this->assertSame( [ 'meta:job' => 'Pilot', 'meta:description' => 'Tea & code' ], $this->members()->row( $this->member, $settings, 0 )['cells'], $layout );
            $this->assertSame( [], $this->members()->columns( $settings ), $layout );
        }
    }

    public function test_the_list_view_of_a_card_layout_is_the_table() {
        $settings = $this->members()->for_view( $this->settings( 'layout-18' ), [ 'view' => 'list' ] );

        $this->assertSame( [], $this->members()->fields( $settings ) );
        $this->assertContains( 'meta:job', wp_list_pluck( $this->members()->columns( $settings ), 'key' ) );
        $this->assertNotContains( 'meta:pay', wp_list_pluck( $this->members()->columns( $settings ), 'key' ) );
    }

    public function test_the_older_card_layouts_get_no_fields() {
        foreach ( range( 2, 10 ) as $n ) {
            $settings = $this->settings( 'layout-' . $n );

            $this->assertSame( [], $this->members()->fields( $settings ) );
            $this->assertArrayNotHasKey( 'cells', $this->members()->row( $this->member, $settings, 0 ) );
        }
    }

    public function test_free_shows_its_one_layout_for_a_directory_saved_with_a_pro_design() {
        if ( wpuf()->platform()->get( DirectoryService::class )->is_pro() ) {
            $this->markTestSkipped( 'Free only.' );
        }

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }

        $id       = (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Members', [ 'roles' => [ 'all' ], 'profile_layout' => 'layout-8' ] + $this->settings( 'layout-18' ) );
        $settings = $this->members()->settings( $id );

        if ( null === $settings ) {
            $this->markTestSkipped( 'No directory module in this run.' );
        }

        $this->assertSame( [ 'layout-3', 'layout-2' ], [ $settings['directory_layout'], $settings['profile_layout'] ] );
        $this->assertSame( [], $this->members()->fields( $settings ) );
    }
}
