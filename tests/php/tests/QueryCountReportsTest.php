<?php
/**
 * Pro Reports tabs run in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Modules\Report\Report_Data;

/**
 * @coversNothing
 */
class QueryCountReportsTest extends WP_UnitTestCase {

    use WPUF_Query_Count;

    public static function set_up_before_class() {
        parent::set_up_before_class();

        $module = dirname( WPUF_TESTS_PLUGIN_DIR ) . '/wpuf-pro/modules/report/includes/';

        if ( ! class_exists( Report_Data::class ) && file_exists( $module . 'Report_Data.php' ) ) {
            require_once $module . 'Report_Data.php';
            require_once $module . 'Report_Controller.php';
        }
    }

    public function set_up() {
        global $wpdb;

        parent::set_up();

        if ( ! class_exists( Report_Data::class ) ) {
            $this->markTestSkipped( 'The Pro Reports module is not next to this plugin.' );
        }

        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        register_post_type( 'book', [ 'public' => true ] );
    }

    public function tear_down() {
        unregister_post_type( 'book' );

        parent::tear_down();
    }

    /**
     * Seeds authors with posts and books, and pack sales.
     *
     * @param int $n How many
     *
     * @return void
     */
    public function seed( $n ) {
        global $wpdb;

        for ( $i = 0; $i < $n; $i++ ) {
            $user = self::factory()->user->create( [ 'role' => 'author' ] );
            $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

            self::factory()->post->create( [ 'post_author' => $user ] );
            self::factory()->post->create( [ 'post_author' => $user, 'post_type' => 'book' ] );

            $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => $user, 'status' => 'completed', 'cost' => '10', 'tax' => '0', 'post_id' => 0, 'pack_id' => $pack, 'payer_email' => 'p@example.com', 'payment_type' => 'Paypal', 'transaction_id' => 'TX' . $user, 'created' => current_time( 'mysql' ) ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * @dataProvider tabs
     */
    public function test_tab( $tab ) {
        $data  = new Report_Data();
        $range = $data->range( 'this_month' );

        $this->assertConstantQueries( [ $this, 'seed' ], function () use ( $data, $tab, $range ) { $data->$tab( $range ); } );
    }

    public function tabs() {
        return [ [ 'registrations' ], [ 'posts' ], [ 'subscriptions' ], [ 'transactions' ] ];
    }

    public function test_author_counts_match_count_user_posts() {
        $this->seed( 3 );

        $data = new Report_Data();

        foreach ( $data->posts( $data->range( 'this_month' ) )['authors']['rows'] as $row ) {
            foreach ( $row['counts'] as $type => $count ) {
                $this->assertSame( (int) count_user_posts( $row['id'], $type, true ), $count, $type );
            }
        }
    }
}
