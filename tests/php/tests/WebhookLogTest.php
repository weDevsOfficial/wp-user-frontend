<?php
/**
 * Payment webhook log: rows through wpuf_log_webhook(), the 30-day keep, the
 * failed-row cap and the admin-only REST route.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * Webhook log tests.
 */
class WebhookLogTest extends WP_UnitTestCase {

    public function set_up() {
        global $wpdb;

        parent::set_up();
        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_webhook_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        delete_transient( 'wpuf_webhook_failed_count' );
    }

    public function test_events_are_stored_paged_and_counted_by_status() {
        wpuf_log_webhook( 'paypal', 'PAYMENT.CAPTURE.COMPLETED', 'processed', '', 'CAP1' );
        wpuf_log_webhook( 'stripe', 'charge.refunded', 'ignored', 'Event type not handled', 'ch_1' );
        wpuf_log_webhook( 'stripe', '', 'failed', 'Signature check failed' );
        wpuf_log_webhook( 'stripe', '', 'bogus', '<b>x</b>' );

        $page = Stores::transactions()->webhook_events( [ 'status' => 'failed' ] );

        $this->assertSame( [ 'all' => 4, 'processed' => 2, 'ignored' => 1, 'failed' => 1 ], $page['counts'], 'an unknown status is stored as processed' );
        $this->assertSame( 1, $page['total'] );
        $this->assertSame( 'Signature check failed', $page['rows'][0]->message );

        $stripe = Stores::transactions()->webhook_events( [ 'gateway' => 'stripe' ] );
        $this->assertSame( 3, $stripe['counts']['all'], 'counts follow the gateway filter' );
        $this->assertSame( [ 'paypal', 'stripe' ], $stripe['gateways'] );

        $all = Stores::transactions()->webhook_events( [ 'per_page' => 2, 'page' => 2 ] );
        $this->assertCount( 2, $all['rows'] );
        $this->assertSame( 'CAP1', $all['rows'][1]->reference, 'newest first' );
    }

    public function test_old_events_are_pruned_and_failed_rows_are_capped() {
        global $wpdb;

        $wpdb->insert( $wpdb->prefix . 'wpuf_webhook_log', [ 'gateway' => 'paypal', 'status' => 'processed', 'created' => '2000-01-01 00:00:00' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        for ( $i = 0; $i < 65; $i++ ) {
            wpuf_log_webhook( 'stripe', '', 'failed', 'Signature check failed' );
        }

        $counts = Stores::transactions()->webhook_events( [] )['counts'];
        $this->assertSame( 60, $counts['failed'] );
        $this->assertSame( 0, $counts['processed'], 'the 2000 row is gone' );
    }

    public function test_rest_route_is_for_payment_managers_only() {
        do_action( 'rest_api_init' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $denied = rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/admin/transactions/webhooks' ) );
        $this->assertSame( 403, $denied->get_status() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        wpuf_log_webhook( 'paypal', 'PAYMENT.CAPTURE.COMPLETED', 'processed', '', 'CAP1' );
        $ok = rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/admin/transactions/webhooks' ) );
        $this->assertSame( 200, $ok->get_status() );
        $this->assertSame( 'PAYMENT.CAPTURE.COMPLETED', $ok->get_data()['items'][0]['event'] );
    }

    public function test_outgoing_calls_are_kept_apart_and_listed_on_tools() {
        wpuf_log_webhook( 'paypal', 'PAYMENT.CAPTURE.COMPLETED', 'processed', '', 'CAP1' );
        wpuf_log_outgoing_webhook( 'zapier', 'form submitted', [ 'response' => [ 'code' => 200 ] ], 'hooks.zapier.com' );
        wpuf_log_outgoing_webhook( 'n8n', 'post submitted', [ 'response' => [ 'code' => 500 ] ], 'Post #5 (form #2)' );
        wpuf_log_outgoing_webhook( 'n8n', 'user registered', new WP_Error( 'x', 'cURL error 28' ), 'User #7 (form #3)' );

        $in  = Stores::transactions()->webhook_events( [] );
        $out = Stores::transactions()->webhook_events( [ 'direction' => 'out' ] );

        $this->assertSame( 1, $in['counts']['all'], 'payments see only incoming events' );
        $this->assertSame( [ 'all' => 3, 'processed' => 1, 'ignored' => 0, 'failed' => 2 ], $out['counts'] );
        $this->assertSame( [ 'n8n', 'zapier' ], $out['gateways'] );
        $this->assertSame( 'cURL error 28', $out['rows'][0]->message );
        $this->assertSame( 'The service answered HTTP 500', $out['rows'][1]->message );

        do_action( 'rest_api_init' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        $this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/admin/tools/logs' ) )->get_status() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $request = new WP_REST_Request( 'GET', '/wpuf/v1/admin/tools/logs' );
        $request->set_param( 'reference', 'Post #5' );
        $data = rest_do_request( $request )->get_data();
        $this->assertSame( 1, $data['total'] );
        $this->assertSame( 'n8n', $data['items'][0]['gateway'] );
    }
}
