<?php
/**
 * Query counting for the N+1 regression tests.
 *
 * @package WP_User_Frontend
 */

/**
 * Counts database queries of a call at two list sizes.
 */
trait WPUF_Query_Count {

    /**
     * Queries a call runs on a cold object cache.
     *
     * @param callable $call Call
     *
     * @return int
     */
    protected function queries( callable $call ) {
        global $wpdb;

        wp_cache_flush();

        $before = $wpdb->num_queries;

        $call();

        return $wpdb->num_queries - $before;
    }

    /**
     * Queries of a call with 5 rows and with 25 rows seeded.
     *
     * @param callable $seed Seeds this many more rows
     * @param callable $call The list call
     *
     * @return int[] [ at 5, at 25 ]
     */
    protected function query_growth( callable $seed, callable $call ) {
        $seed( 5 );
        $call(); // Warm the one-off work (static caches, table checks, transients).

        $small = $this->queries( $call );

        $seed( 20 );
        $call(); // Same again: rebuild what the new rows invalidated (transients).

        if ( getenv( 'WPUF_QC_LOG' ) ) {
            $log = function ( $sql ) { fwrite( STDERR, '  SQL ' . preg_replace( '/\s+/', ' ', substr( $sql, 0, 220 ) ) . ( getenv( 'WPUF_QC_TRACE' ) && false !== strpos( $sql, getenv( 'WPUF_QC_TRACE' ) ) ? ' <= ' . wp_debug_backtrace_summary() : '' ) . "\n" ); return $sql; }; // phpcs:ignore
            add_filter( 'query', $log );
        }

        $large = $this->queries( $call );

        if ( getenv( 'WPUF_QC_LOG' ) ) {
            remove_filter( 'query', $log );
        }

        if ( getenv( 'WPUF_QC_PRINT' ) ) {
            fwrite( STDERR, sprintf( "%s: %d -> %d\n", $this->getName(), $small, $large ) ); // phpcs:ignore
        }

        return [ $small, $large ];
    }

    /**
     * Assert a list call does not run more queries per row.
     *
     * @param callable $seed  Seeds this many more rows
     * @param callable $call  The list call
     * @param int      $slack Queries allowed on top
     *
     * @return void
     */
    protected function assertConstantQueries( callable $seed, callable $call, $slack = 2 ) {
        list( $small, $large ) = $this->query_growth( $seed, $call );

        $this->assertLessThanOrEqual( $slack, $large - $small, "Queries grow with the rows: {$small} at 5, {$large} at 25" );
    }

    /**
     * A REST GET under wpuf/v1.
     *
     * @param string $route  Route
     * @param array  $params Query params
     *
     * @return WP_REST_Response
     */
    protected function rest_get( $route, array $params = [] ) {
        $request = new WP_REST_Request( 'GET', '/wpuf/v1/' . $route );
        $request->set_query_params( $params );

        return rest_do_request( $request );
    }
}
