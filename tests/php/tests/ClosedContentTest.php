<?php
/**
 * What Pro limits to members stays closed while one of the two plugins waits for the update of the other
 * (wpuf-pro#2113): free's class for a stopped older Pro, Pro's class for an older free.
 *
 * @package WP_User_Frontend
 */

/**
 * Closed content tests.
 */
class ClosedContentTest extends WP_UnitTestCase {

    public function guards() {
        $guards = [ 'free, an older Pro is stopped' => [ '\WeDevs\Wpuf\Platform\ClosedContent' ] ];

        if ( getenv( 'WPUF_TESTS_WITH_PRO' ) ) {
            $guards['Pro, free is older'] = [ '\WeDevs\Wpuf\Pro\Closed_Content' ];
        }

        return $guards;
    }

    public function tear_down() {
        unset( $GLOBALS['post'] );
        parent::tear_down();
    }

    /**
     * Who reads a post: v visitor, s subscriber, e editor, a administrator.
     *
     * @dataProvider guards
     */
    public function test_limited_posts_stay_closed( $guard ) {
        $users = [ 'v' => 0 ];

        foreach ( [ 's' => 'subscriber', 'e' => 'editor', 'a' => 'administrator' ] as $key => $role ) {
            $users[ $key ] = self::factory()->user->create( [ 'role' => $role ] );
        }

        // An active pack does not open a post: only a running Pro can check it.
        update_user_meta( $users['s'], '_wpuf_subscription_pack', [ 'pack_id' => 5, 'expire' => 'unlimited' ] );

        $readers = function ( array $meta, array $form = [], array $terms = [] ) use ( $guard, $users ) {
            $post = self::factory()->post->create();

            foreach ( $meta as $key => $value ) {
                update_post_meta( $post, $key, $value );
            }

            if ( $form ) {
                $form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );
                update_post_meta( $form_id, 'wpuf_form_settings', $form );
                update_post_meta( $post, '_wpuf_form_id', $form_id );
            }

            wp_set_object_terms( $post, $terms, 'category' );
            $GLOBALS['post'] = get_post( $post );
            $open            = '';

            foreach ( $users as $key => $user ) {
                wp_set_current_user( $user );
                $open .= $this->can_view( $guard, $post ) ? $key : '';
            }

            return $open;
        };

        $this->assertSame( 'vsea', $readers( [] ), 'no limit' );
        $this->assertSame( 'vsea', $readers( [ '_wpuf_res_display' => 'all' ] ) );
        $this->assertSame( 'sea', $readers( [ '_wpuf_res_display' => 'loggedin' ] ) );
        $this->assertSame( 'ea', $readers( [ '_wpuf_res_display' => 'loggedin', '_wpuf_res_loggedin' => [ 'editor' ] ] ) );
        $this->assertSame( 'a', $readers( [ '_wpuf_res_display' => 'subscription', '_wpuf_res_subscription' => [ 5 ] ] ) );

        // View Control of the form.
        $this->assertSame( 'vsea', $readers( [], [ 'view_control_role_enabled' => 'off', 'view_control_roles' => [ 'editor' ] ] ) );
        $this->assertSame( 'ea', $readers( [], [ 'view_control_role_enabled' => 'on', 'view_control_roles' => [ 'editor' ] ] ) );
        $this->assertSame( 'a', $readers( [], [ 'view_control_role_enabled' => 'yes' ] ), 'no role ticked refuses everybody' );
        $this->assertSame( 'a', $readers( [], [ 'view_control_subscription_enabled' => true, 'view_control_subscriptions' => [ 5 ] ] ) );
        $this->assertSame( 'a', $readers( [], [ 'view_control_role_enabled' => 'on', 'view_control_roles' => [ 'editor' ], 'view_control_subscription_enabled' => 'on' ] ), 'both are needed' );
        $this->assertSame( 'e' . 'a', $readers( [ '_wpuf_res_display' => 'loggedin' ], [ 'view_control_role_enabled' => 'on', 'view_control_roles' => [ 'editor' ] ] ), 'the stricter one counts' );

        // Categories of a pack.
        $paid = self::factory()->category->create();
        $open = self::factory()->category->create();
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        update_post_meta( $pack, '_sub_view_allowed_term_ids', [ $paid ] );
        $this->assertSame( 'vsea', $readers( [], [], [ $paid ] ), 'the feature is off' );
        update_option( 'wpuf_taxonomy_view_restrictions_enabled', 'yes' );
        $this->assertSame( 'a', $readers( [], [], [ $paid ] ) );
        $this->assertSame( 'vsea', $readers( [], [], [ $open ] ) );
    }

    private function can_view( $guard, $post_id ) {
        $method = new ReflectionMethod( $guard, 'can_view' );
        $method->setAccessible( true );

        return $method->invoke( null, $post_id );
    }

    /**
     * An older free has no stand-ins for Pro's shortcodes: they would print their tag and the text they protect.
     */
    public function test_pro_closes_content_and_shortcodes_on_an_older_free() {
        if ( ! getenv( 'WPUF_TESTS_WITH_PRO' ) ) {
            $this->markTestSkipped( 'Needs WP User Frontend Pro.' );
        }

        global $shortcode_tags;

        $before = $shortcode_tags;
        remove_shortcode( 'wpuf_profile' );
        \WeDevs\Wpuf\Pro\Closed_Content::register();

        $paid = self::factory()->post->create( [ 'post_content' => 'PAID TEXT' ] );
        update_post_meta( $paid, '_wpuf_res_display', 'subscription' );
        $GLOBALS['post'] = get_post( $paid );

        foreach ( [ '' => false, 'subscriber' => false, 'editor' => false, 'administrator' => true ] as $role => $open ) {
            wp_set_current_user( $role ? self::factory()->user->create( [ 'role' => $role ] ) : 0 );

            $this->assertSame( $open, false !== strpos( \WeDevs\Wpuf\Pro\Closed_Content::filter_content( 'PAID TEXT' ), 'PAID TEXT' ), $role );

            foreach ( [ '[wpuf_restrict type="subscription"]SECRET[/wpuf_restrict]', '[wpuf_partial_restriction roles="editor"]SECRET[/wpuf_partial_restriction]' ] as $text ) {
                $html = do_shortcode( $text );
                $this->assertSame( $open, false !== strpos( $html, 'SECRET' ), $role . ' ' . $text );
                $this->assertStringNotContainsString( '[wpuf', $html );
            }
        }

        $this->assertStringContainsString( 'not available right now', do_shortcode( '[wpuf_profile type="registration" id="5"]' ) );

        unset( $GLOBALS['post'] );
        $this->assertSame( 'BODY', \WeDevs\Wpuf\Pro\Closed_Content::filter_content( 'BODY' ), 'no post' );

        remove_filter( 'the_content', [ '\WeDevs\Wpuf\Pro\Closed_Content', 'filter_content' ], 99 );
        remove_filter( 'the_content', [ 'WeDevs\Wpuf\Pro\Closed_Content', 'filter_content' ], 99 );
        $shortcode_tags = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }
}
