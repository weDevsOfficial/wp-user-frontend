<?php
/**
 * The icons of form fields and About fields: a set's stylesheet loads only
 * where one of its icons shows.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Icon_Sets;

/**
 * @covers \WeDevs\Wpuf\Icon_Sets
 */
class IconSetsTest extends WP_UnitTestCase {

    const HANDLES = [ 'wpuf-font-awesome', 'wpuf-icons-lucide', 'wpuf-icons-hugeicons' ];

    /**
     * Handles a call loads.
     *
     * @param mixed $shown Icon or data
     *
     * @return string[]
     */
    private function loaded( $shown ) {
        foreach ( self::HANDLES as $handle ) {
            wp_dequeue_style( $handle );
        }

        Icon_Sets::enqueue( $shown );

        return array_values( array_filter( self::HANDLES, 'wp_style_is' ) );
    }

    public function test_only_the_set_of_an_icon_that_shows_is_loaded() {
        $field = [ 'label' => 'Name', 'show_icon' => 'yes', 'field_icon' => 'wpuf-icon-lucide-user' ];

        $this->assertSame( [], $this->loaded( '' ) );
        $this->assertSame( [], $this->loaded( [ 'fields' => [ [ 'label' => 'Name' ] ] ] ) );
        $this->assertSame( [ 'wpuf-font-awesome' ], $this->loaded( 'fa-solid fa-user' ) );
        $this->assertSame( [ 'wpuf-icons-lucide' ], $this->loaded( [ 'fields' => [ $field ] ] ) );
        $this->assertSame( [ 'wpuf-icons-hugeicons' ], $this->loaded( 'wpuf-icon-hugeicons-user' ) );
        // Saved, and switched off.
        $this->assertSame( [], $this->loaded( [ 'fields' => [ [ 'show_icon' => 'no' ] + $field ] ] ) );
        $this->assertSame( [], $this->loaded( [ 'fields' => [ [ 'show_icon' => 'no', 'field_icon' => 'fas fa-user' ] ] ] ) );
        // An icon in the text of a field.
        $this->assertSame( [ 'wpuf-font-awesome' ], $this->loaded( [ 'fields' => [ [ 'html' => '<i class="fa fa-star"></i>' ] ] ] ) );
    }

    public function test_a_profile_names_the_sets_of_the_icons_it_shows() {
        $user    = self::factory()->user->create_and_get();
        $members = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\UserDirectory\MemberService::class );
        $value   = '';
        $about   = function ( $profile ) use ( &$value ) {
            $profile['about'] = [ 'items' => [ [ 'html' => $value ] ] ];

            return $profile;
        };

        add_filter( 'wpuf_ud_member_profile', $about, 99 );

        $this->assertSame( [], $members->profile( $user, [], 0 )['iconStyles'] );

        // A member wrote it into a field.
        $value = '<i class="fas fa-trophy"></i>';

        $this->assertSame( [ 'wpuf-font-awesome' ], array_keys( $members->profile( $user, [], 0 )['iconStyles'] ) );
    }

    public function test_every_icon_of_the_pickers_has_a_drawing_and_a_valid_name() {
        $list = json_decode( file_get_contents( WPUF_ROOT . '/assets/css/icons/icons.json' ), true )['icons'];
        $css  = file_get_contents( WPUF_ROOT . '/assets/css/icons/lucide.css' ) . file_get_contents( WPUF_ROOT . '/assets/css/icons/hugeicons.css' );

        $this->assertGreaterThan( 300, count( $list ) );
        $this->assertSame( count( $list ), count( array_unique( wp_list_pluck( $list, 'class' ) ) ) );

        foreach ( $list as $icon ) {
            $this->assertTrue( Icon_Sets::has( $icon['class'] ), $icon['class'] );
            $this->assertStringContainsString( '.' . $icon['class'] . '{--wpuf-icon:url("data:image/svg+xml,', $css );
        }

        $this->assertFalse( Icon_Sets::has( 'wpuf-icon-lucide-user" onclick="x' ) );
        $this->assertFalse( Icon_Sets::has( 'wpuf-icon-other-user' ) );
    }
}
