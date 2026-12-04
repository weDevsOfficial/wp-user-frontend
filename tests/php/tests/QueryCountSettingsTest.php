<?php
/**
 * Settings and config screens that list pages, forms and plans as choices
 * run in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

/**
 * @coversNothing
 */
class QueryCountSettingsTest extends WP_UnitTestCase {

    use WPUF_Query_Count;

    public function set_up() {
        parent::set_up();

        if ( ! post_type_exists( 'wpuf_forms' ) ) {
            ( new \WeDevs\Wpuf\Admin\Forms\Admin_Form() )->register_post_type();
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server with every route.
    }

    /**
     * Seeds pages, post and profile forms and plans.
     *
     * @param int $n How many of each
     *
     * @return void
     */
    public function seed( $n ) {
        for ( $i = 0; $i < $n; $i++ ) {
            self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => self::factory()->user->create() ] );

            foreach ( [ 'wpuf_forms', 'wpuf_profile' ] as $type ) {
                $form = self::factory()->post->create( [ 'post_type' => $type, 'post_status' => 'publish' ] );
                update_post_meta( $form, 'wpuf_form_settings', [ 'post_type' => 'post' ] );
            }

            $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
            update_post_meta( $pack, '_sort_order', 1 );
            update_post_meta( $pack, '_billing_amount', '5' );
        }
    }

    /**
     * @dataProvider routes
     */
    public function test_route( $route ) {
        $this->assertConstantQueries(
            [ $this, 'seed' ],
            function () use ( $route ) {
                $this->assertSame( 200, $this->rest_get( $route )->get_status(), $route );
            }
        );
    }

    public function routes() {
        $routes = [ [ 'settings' ], [ 'subscription-settings' ], [ 'wpuf_subscription/count' ], [ 'admin/dashboard' ], [ 'admin/tools/onboarding' ], [ 'onboarding' ] ];

        if ( getenv( 'WPUF_TESTS_WITH_PRO' ) ) {
            $routes = array_merge( $routes, [ [ 'admin/modules' ], [ 'integrations' ], [ 'admin/coupons/fields' ] ] );
        }

        return $routes;
    }
}
