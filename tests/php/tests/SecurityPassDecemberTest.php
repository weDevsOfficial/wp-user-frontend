<?php
/**
 * Security pass of 2026-12-10 (5.0.0): one test per fixed finding, each
 * failing on the code before the fix. Finding ids follow
 * docs/audit/security-2026-12-10.md (local).
 *
 * @package WP_User_Frontend
 */

class SecurityPassDecemberTest extends WP_UnitTestCase {

    /**
     * C1: a registration shortcode on a post by a user who cannot promote
     * users hands out the default role, whatever its role attribute says.
     */
    public function test_registration_shortcode_role_needs_an_author_who_may_promote_users() {
        $author = self::factory()->user->create( [ 'role' => 'author' ] );
        $admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );

        $GLOBALS['post'] = get_post( self::factory()->post->create( [ 'post_author' => $author ] ) );
        $this->assertSame( '', wpuf_registration_shortcode_role( 'editor' ), 'author page' );

        $GLOBALS['post'] = get_post( self::factory()->post->create( [ 'post_author' => $admin ] ) );
        $this->assertSame( 'editor', wpuf_registration_shortcode_role( 'editor' ), 'admin page' );

        $GLOBALS['post'] = null;
        $this->assertSame( 'editor', wpuf_registration_shortcode_role( 'editor' ), 'template output' );

        // The shortcode really uses it: the role in the form is the encrypted ''.
        $GLOBALS['post'] = get_post( self::factory()->post->create( [ 'post_author' => $author ] ) );
        update_option( 'users_can_register', 1 );
        update_option( 'wpuf_profile', [ 'reg_override_page' => $GLOBALS['post']->ID, 'register_link_override' => 'on' ] );
        $html = ( new \WeDevs\Wpuf\Frontend\Registration() )->registration_form( [ 'role' => 'editor' ] );

        $this->assertMatchesRegularExpression( '/name="urhidden" value="([^"]*)"/', $html );
        preg_match( '/name="urhidden" value="([^"]*)"/', $html, $role );
        preg_match( '/name="user_nonce" value="([^"]*)"/', $html, $nonce );
        $this->assertSame( '', wpuf_decryption( html_entity_decode( $role[1] ), html_entity_decode( $nonce[1] ) ) );
    }

    /**
     * C2: a coupon id sent with a payment counts only after this buyer applied
     * its code; the id alone gives the full price.
     */
    public function test_coupon_counts_only_after_its_code_was_applied() {
        if ( ! class_exists( 'WP_User_Frontend_Pro' ) || ! class_exists( '\\WeDevs\\Wpuf\\Pro\\Coupons' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

        $pack   = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        update_post_meta( $pack, '_billing_amount', 100 );
        $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon', 'post_status' => 'publish', 'post_title' => 'ZZHALF' ] );
        update_post_meta( $coupon, '_type', 'percent' );
        update_post_meta( $coupon, '_amount', 50 );
        update_post_meta( $coupon, '_package', [ $pack ] );

        $coupons = new \WeDevs\Wpuf\Pro\Coupons();
        $this->assertFalse( is_numeric( $coupons->discount( 100, $coupon, $pack ) ), 'id alone is refused' );

        $coupons->remember_applied( $coupon, $pack );
        $this->assertTrue( $coupons->was_applied( $coupon, $pack ) );
        $this->assertFalse( $coupons->was_applied( $coupon, $pack + 1 ), 'only for that item' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertFalse( $coupons->was_applied( $coupon, $pack ), 'only for that buyer' );
    }

    /** REST submit helper (the React form's path). */
    private function submit( $form_id, array $params ) {
        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions' );

        foreach ( array_merge( [ 'post_title' => 'Sec pass', 'post_content' => 'Body', 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ], $params ) as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    /** The newest post of a user. */
    private function last_post( $user_id ) {
        return get_posts( [ 'author' => $user_id, 'post_status' => 'any', 'numberposts' => 1, 'orderby' => 'ID' ] )[0];
    }

    /**
     * B1 + B3: a form without category / tags / publish-time fields ignores
     * those values from the request (no hidden category, no junk tags, no
     * chosen date); an array publish-time key is no fatal error.
     */
    public function test_submit_ignores_category_tags_and_date_the_form_does_not_have() {
        $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user );
        $form_id  = wpuf_create_sample_form( 'Sec form', 'wpuf_forms' );
        $featured = self::factory()->category->create( [ 'name' => 'Featured' ] );

        $response = $this->submit(
            $form_id, [
                'category'             => [ $featured ],
                'tags'                 => 'spam1,spam2',
                'wpuf_is_publish_time' => [ 'x' ],
                'post_date'            => '2001-01-01 00:00:00',
            ]
        );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $post = $this->last_post( $user );
        $this->assertNotContains( $featured, wp_get_post_categories( $post->ID ) );
        $this->assertSame( [], wp_get_post_tags( $post->ID, [ 'fields' => 'names' ] ) );
        $this->assertNotSame( '2001-01-01 00:00:00', $post->post_date );
        $this->assertEmpty( term_exists( 'spam1', 'post_tag' ) );
    }

    /**
     * B3 (edit) + B5: an edit keeps the post's date and comment status, and a
     * published post sent with wpuf_form_status=new is still an update.
     */
    public function test_edit_keeps_date_and_comment_status_and_is_no_new_post() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = wpuf_create_sample_form( 'Sec edit form', 'wpuf_forms' );
        $this->assertSame( 200, $this->submit( $form_id, [] )->get_status() );
        $post = $this->last_post( $user );
        update_post_meta( $post->ID, '_wpuf_form_id', $form_id );

        $new_post_mails = 0;
        // The new-post branch (mail, wpuf_add_post_redirect); wpuf_add_post_after_insert fires on edits too (4.x).
        add_filter(
            'wpuf_add_post_redirect', function ( $response ) use ( &$new_post_mails ) {
                $new_post_mails++;

                return $response;
            }
        );

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post->ID );

        foreach ( [ 'post_title' => 'Edited', 'post_content' => 'Body', 'post_id' => $post->ID, 'post_date' => '2001-01-01 00:00:00', 'comment_status' => 'open', 'wpuf_form_status' => 'new', 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] as $k => $v ) {
            $request->set_param( $k, $v );
        }

        $response = rest_do_request( $request );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $edited = get_post( $post->ID );
        $this->assertSame( 'Edited', $edited->post_title );
        $this->assertSame( $post->post_date, $edited->post_date );
        $this->assertSame( $post->comment_status, $edited->comment_status );
        $this->assertSame( 0, $new_post_mails, 'an edit is no new post' );
    }

    /**
     * B2: a taxonomy list takes only the terms its field offers.
     */
    public function test_validator_refuses_terms_the_field_does_not_offer() {
        $shown  = self::factory()->category->create( [ 'name' => 'Shown' ] );
        $hidden = self::factory()->category->create( [ 'name' => 'Hidden' ] );
        $field  = [ 'template' => 'taxonomy', 'input_type' => 'taxonomy', 'type' => 'select', 'name' => 'category', 'label' => 'Category', 'exclude_type' => 'exclude', 'exclude' => [ $hidden ], 'required' => 'no', 'wpuf_cond' => [ 'condition_status' => 'no' ] ];
        $validator = new \WeDevs\Wpuf\Frontend\Forms\Submission_Validator();

        $this->assertSame( '', $validator->validate( [ $field ], [ 'category' => (string) $shown ] ) );
        $this->assertNotSame( '', $validator->validate( [ $field ], [ 'category' => (string) $hidden ] ) );
        $this->assertNotSame( '', $validator->validate( [ $field ], [ 'category' => [ (string) $shown, (string) $hidden ] ] ) );
        $this->assertSame( '', $validator->validate( [ $field ], [ 'category' => '-1' ] ), 'none chosen' );
    }

    /**
     * A3: no uploads to a draft or unknown form, even for a signed-in user.
     */
    public function test_uploads_need_a_published_form() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = wpuf_create_sample_form( 'Sec upload form', 'wpuf_forms' );
        $service = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Forms\Upload_Service::class );

        $this->assertTrue( $service->can_upload( $form_id ) );
        wp_update_post( [ 'ID' => $form_id, 'post_status' => 'draft' ] );
        $this->assertFalse( $service->can_upload( $form_id ) );
        $this->assertFalse( $service->can_upload( self::factory()->post->create() ), 'not a form' );
    }

    /**
     * C4: a link alone does not switch a member with another active pack to a free pack.
     */
    public function test_free_pack_switch_needs_the_plans_list_nonce() {
        $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user );
        $paid = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        $free = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

        $this->assertTrue( wpuf_free_pack_switch_allowed( $free ), 'no active pack' );

        update_user_meta( $user, '_wpuf_subscription_pack', [ 'pack_id' => $paid, 'expire' => '' ] );
        $this->assertFalse( wpuf_free_pack_switch_allowed( $free ), 'link alone' );

        $_GET['_wpuf_free'] = wpuf_free_pack_link_args( $free )['_wpuf_free'];
        $this->assertTrue( wpuf_free_pack_switch_allowed( $free ), 'from the plans list' );
        unset( $_GET['_wpuf_free'] );
    }

    /**
     * D4: Custom HTML keeps raw markup only for users with unfiltered_html.
     */
    public function test_custom_html_is_filtered_without_unfiltered_html() {
        $fields = [ [ 'template' => 'custom_html', 'html' => '<p>Hi</p><script>alert(1)</script>' ] ];

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        $user = wp_get_current_user();
        $user->remove_cap( 'unfiltered_html' );
        add_filter( 'map_meta_cap', $deny = function ( $caps, $cap ) { return 'unfiltered_html' === $cap ? [ 'do_not_allow' ] : $caps; }, 10, 2 );

        $out = wpuf_kses_custom_html_fields( $fields );
        remove_filter( 'map_meta_cap', $deny, 10 );

        $this->assertStringContainsString( '<p>Hi</p>', $out[0]['html'] );
        $this->assertStringNotContainsString( '<script', $out[0]['html'] );
    }

    /**
     * The publish-time date is read in the field's own format; before, a
     * month-first date was dated 1970.
     */
    public function test_publish_time_is_read_in_the_fields_format() {
        $this->assertSame( '2024-08-20 02:07:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( '08/20/2024 02:07', 'mm/dd/yy' ) ) );
        $this->assertSame( '2024-08-20 14:07:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( '08/20/2024 2:07 pm', 'mm/dd/yy' ) ) );
        $this->assertSame( '2024-08-20 00:07:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( '20/08/2024 12:07 am', 'dd/mm/yy' ) ) );
        $this->assertSame( '2024-08-20 00:00:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( '20-08-2024' ) ), 'no format: dd-mm-yyyy as before' );
        $this->assertSame( '2024-08-20 00:00:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( 'August 20, 2024', 'MM d, yy' ) ) );
        $this->assertFalse( wpuf_publish_time_timestamp( 'not a date 02:07', 'mm/dd/yy' ) );
    }
}
