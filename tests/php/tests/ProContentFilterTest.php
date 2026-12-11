<?php
/**
 * Pro content filtering: a post whose title holds a blocked keyword is
 * refused with the blocked words named; an empty keyword list, or one with
 * an empty item ("spam,"), blocks nothing else. Runs with
 * WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProContentFilterTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Admin\Content_Filter' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        // Hooks the filter for this test: Pro builds it once per request and the suite restores hooks between tests.
        new \WeDevs\Wpuf\Pro\Admin\Content_Filter();

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
    }

    /**
     * Submit a post with a title while the keyword list is set.
     *
     * @param string $keywords Keyword list as the settings screen stores it
     * @param string $title    Post title
     *
     * @return WP_REST_Response
     */
    private function submit( $keywords, $title ) {
        update_option(
            'wpuf_content_restriction',
            [
                'enable_content_filtering' => 'on',
                'keyword_dictionary'       => $keywords,
                'filter_contents'          => [ 'post_title' => 'post_title' ],
            ]
        );

        $form_id = wpuf_create_sample_form( 'Filtered form', 'wpuf_forms' );
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions' );

        foreach ( [ 'post_title' => $title, 'post_content' => 'Body', 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    public function test_a_title_with_a_blocked_keyword_is_refused() {
        foreach ( [ 'spam', 'spam,' ] as $keywords ) {
            $response = $this->submit( $keywords, 'A spam title' );

            $this->assertSame( 400, $response->get_status(), $keywords );
            $this->assertStringContainsString( '<strong>spam</strong>', $response->get_data()['message'] );
        }
    }

    public function test_an_empty_keyword_list_or_an_empty_item_blocks_nothing_else() {
        foreach ( [ '', 'spam,' ] as $keywords ) {
            $response = $this->submit( $keywords, 'A normal title' );

            $this->assertSame( 200, $response->get_status(), var_export( $keywords, true ) . ' ' . wp_json_encode( $response->get_data() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
        }
    }
}
