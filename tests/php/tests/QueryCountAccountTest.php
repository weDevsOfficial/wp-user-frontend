<?php
/**
 * Account and dashboard lists run in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

/**
 * @coversNothing
 */
class QueryCountAccountTest extends WP_UnitTestCase {

    use WPUF_Query_Count;

    /**
     * The account owner.
     *
     * @var int
     */
    private $user;

    /**
     * A plan.
     *
     * @var int
     */
    private $pack;

    public function set_up() {
        global $wpdb;

        parent::set_up();

        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        $this->user = self::factory()->user->create( [ 'role' => 'author' ] );
        $this->pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

        update_post_meta( $this->pack, '_billing_amount', '10' );
        update_post_meta( $this->pack, '_sort_order', 1 );
        update_post_meta( $this->pack, '_post_type_name', [ 'post' => '-1', 'page' => '5' ] );
        update_user_meta( $this->user, '_wpuf_subscription_pack', [ 'pack_id' => $this->pack, 'posts' => [ 'post' => '-1', 'page' => '5' ], 'total_feature_item' => '1', 'expire' => '2030-01-01 00:00:00', 'status' => 'completed', 'recurring' => 'no' ] );

        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        update_post_meta( $form, 'wpuf_form_settings', [ 'post_type' => 'post' ] );
        $this->form = $form;

        wp_set_current_user( $this->user );
        $GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server with every route.
    }

    /**
     * Form of the seeded posts.
     *
     * @var int
     */
    private $form;

    /**
     * Seeds the user's posts (form, terms, thumbnail, comment) and payments.
     *
     * @param int $n How many
     *
     * @return void
     */
    public function seed( $n ) {
        global $wpdb;

        for ( $i = 0; $i < $n; $i++ ) {
            $post = self::factory()->post->create( [ 'post_author' => $this->user, 'post_status' => 0 === $i % 2 ? 'publish' : 'pending' ] );

            update_post_meta( $post, '_wpuf_form_id', $this->form );
            wp_set_post_terms( $post, [ 'tag-' . $i ], 'post_tag' );
            wp_set_post_categories( $post, [ self::factory()->category->create() ] );
            self::factory()->comment->create( [ 'comment_post_ID' => $post ] );
            set_post_thumbnail( $post, self::factory()->attachment->create_object( 'img' . $i . '.jpg', $post, [ 'post_mime_type' => 'image/jpeg' ] ) );

            $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
            $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => $this->user, 'status' => 'completed', 'cost' => '10', 'tax' => '1', 'post_id' => $post, 'pack_id' => $pack, 'payer_email' => 'p@example.com', 'payment_type' => 'Paypal', 'transaction_id' => 'TX' . $post, 'created' => current_time( 'mysql' ) ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * A GET that must answer 200.
     *
     * @param string $route  Route
     * @param array  $params Params
     *
     * @return callable
     */
    private function ok( $route, array $params = [] ) {
        return function () use ( $route, $params ) {
            $response = $this->rest_get( $route, $params );
            $this->assertSame( 200, $response->get_status(), $route . ': ' . wp_json_encode( $response->get_data() ) );
        };
    }

    public function test_account() {
        $this->assertConstantQueries( [ $this, 'seed' ], $this->ok( 'account' ) );
    }

    public function test_account_posts() {
        $this->assertConstantQueries( [ $this, 'seed' ], $this->ok( 'account/posts', [ 'per_page' => 50 ] ) );
    }

    public function test_account_subscription() {
        $this->assertConstantQueries( [ $this, 'seed' ], $this->ok( 'account/subscription' ) );
    }

    public function test_account_invoices() {
        if ( ! isset( rest_get_server()->get_routes()['/wpuf/v1/account/invoices'] ) ) {
            $this->markTestSkipped( 'Invoices are Pro' );
        }

        $this->assertConstantQueries( [ $this, 'seed' ], $this->ok( 'account/invoices', [ 'per_page' => 50 ] ) );
    }

    /**
     * @dataProvider sections
     */
    public function test_account_section( $slug ) {
        $this->assertConstantQueries( [ $this, 'seed' ], $this->ok( 'account/sections/' . $slug ) );
    }

    public function sections() {
        $sections = [ [ 'dashboard' ], [ 'post' ], [ 'subscription' ], [ 'edit-profile' ] ];

        // Invoices are a Pro section.
        return getenv( 'WPUF_TESTS_WITH_PRO' ) ? array_merge( $sections, [ [ 'invoices' ] ] ) : $sections;
    }

    public function test_dashboard_posts() {
        $service = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Service::class );
        $signed  = $service->sign( $service->attributes( [ 'category' => 'on', 'excerpt' => 'on', 'featured_image' => 'on', 'per_page' => 50 ] ) );

        $this->assertConstantQueries( [ $this, 'seed' ], $this->ok( 'dashboard/posts', $signed + [ 'overview' => true ] ) );
    }

    public function test_account_shortcode() {
        $this->assertConstantQueries( [ $this, 'seed' ], function () { do_shortcode( '[wpuf_account]' ); } );
    }

    public function test_dashboard_shortcode() {
        $this->assertConstantQueries( [ $this, 'seed' ], function () { do_shortcode( '[wpuf_dashboard]' ); } );
    }
}
