<?php
/**
 * Review round: ordered subscriber queries and a user's transaction rows
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * Store and service methods added while putting the last raw queries on the platform.
 */
class ReviewRoundStoresTest extends WP_UnitTestCase {

    /**
     * The plugin tables exist in this test database.
     *
     * @return bool
     */
    private function has_tables() {
        global $wpdb;

        return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'wpuf_subscribers' ) ) && (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'wpuf_transaction' ) );
    }

    /**
     * SubscriberStore::query(): sort column allowlisted, order, page.
     */
    public function test_subscriber_query_sort_and_page() {
        if ( ! $this->has_tables() ) {
            $this->markTestSkipped( 'no plugin tables in this test database' );
        }

        global $wpdb;
        $store = Stores::subscribers();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_subscribers" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        foreach ( [ [ 5, 'Completed' ], [ 3, 'Cancel' ], [ 9, 'Completed' ] ] as $row ) {
            $store->insert( [ 'user_id' => $row[0], 'subscribtion_id' => 77, 'subscribtion_status' => $row[1], 'transaction_id' => 'T' . $row[0] ] );
        }

        $this->assertSame( [ '9', '3', '5' ], wp_list_pluck( $store->query( [ 'pack_id' => 77 ] ), 'user_id' ), 'default: newest first' );
        $this->assertSame( [ '3', '5', '9' ], wp_list_pluck( $store->query( [ 'pack_id' => 77, 'orderby' => 'user_id', 'order' => 'asc' ] ), 'user_id' ) );
        $this->assertSame( [ '9', '3' ], wp_list_pluck( $store->query( [ 'pack_id' => 77, 'number' => 2 ] ), 'user_id' ), 'first page' );
        $this->assertSame( [ '5' ], wp_list_pluck( $store->query( [ 'pack_id' => 77, 'number' => 2, 'offset' => 2 ] ), 'user_id' ), 'second page' );
        $this->assertSame( [ '9', '3', '5' ], wp_list_pluck( $store->query( [ 'pack_id' => 77, 'orderby' => 'id; DROP' ] ), 'user_id' ), 'unknown sort column falls back to id' );
        $this->assertSame( 2, $store->count( [ 'pack_id' => 77, 'status' => 'Completed' ] ) );
        $this->assertSame( 1, $store->count( [ 'pack_id' => 77, 'status' => 'Cancel' ] ) );
    }

    /**
     * TransactionStore: a user's rows (columns allowlisted, paged, arrays on request), their count, a row by gateway id.
     */
    public function test_transaction_rows_for_user() {
        if ( ! $this->has_tables() ) {
            $this->markTestSkipped( 'no plugin tables in this test database' );
        }

        global $wpdb;
        $store = Stores::transactions();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction WHERE user_id IN (808, 809)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => 808, 'status' => 'completed', 'cost' => '10', 'transaction_id' => 'GW-1', 'payer_address' => 'a:1:{s:4:"city";s:4:"Oslo";}', 'created' => '2026-01-01 00:00:00' ] );
        $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => 808, 'status' => 'pending', 'cost' => '20', 'transaction_id' => 'GW-2', 'created' => '2026-02-01 00:00:00' ] );
        $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => 809, 'status' => 'completed', 'cost' => '30', 'transaction_id' => 'GW-3', 'created' => '2026-03-01 00:00:00' ] );

        $rows = $store->rows_for_user( 808 );
        $this->assertSame( [ '20', '10' ], wp_list_pluck( $rows, 'cost' ), 'newest first, this user only' );
        $this->assertIsObject( $rows[0] );
        $this->assertSame( [ 'transaction_id', 'created', 'cost' ], array_keys( $store->rows_for_user( 808, [ 'transaction_id', 'created', 'cost', 'nope' ], 0, 0, true )[0] ), 'columns allowlisted, arrays' );
        $this->assertSame( [ '10' ], wp_list_pluck( $store->rows_for_user( 808, [], 1, 1 ), 'cost' ), 'paged' );
        $this->assertSame( 2, $store->count_for_user( 808 ) );
        $this->assertSame( 0, $store->count_for_user( 810 ) );
        $this->assertSame( 'a:1:{s:4:"city";s:4:"Oslo";}', $store->find_by_transaction_id( 'GW-1' )->payer_address );
        $this->assertNull( $store->find_by_transaction_id( 'GW-9' ) );
        $this->assertNull( $store->find_by_transaction_id( '' ) );

        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction WHERE user_id IN (808, 809)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
}
