<?php
/**
 * A shortcode in a frontend submission never runs when the post is shown: the
 * submit and draft routes (the classic handler is in LegacySubmitChecksTest).
 *
 * @package WP_User_Frontend
 */

class SubmittedShortcodesTest extends WP_UnitTestCase {

    private $form_id;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        $this->form_id = wpuf_create_sample_form( 'Shortcode Form', 'wpuf_forms' );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $this->form_id ), [ 'draft_post' => 'true' ] ) );

        add_shortcode(
            'e2etest', function () {
                return 'SHORTCODE_RAN';
            }
        );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        kses_init();
    }

    public function tear_down() {
        remove_shortcode( 'e2etest' );
        unset( $GLOBALS['post'] );
        parent::tear_down();
    }

    private function values( $content ) {
        return [
            'form_id'      => $this->form_id,
            'post_title'   => 'Shortcodes',
            'post_content' => $content,
            'page_id'      => 0,
            'wpuf_nonce'   => wp_create_nonce( 'wpuf_form_add' ),
        ];
    }

    /**
     * Send the content the given way and return the id of the stored post.
     */
    private function store( $way, $content ) {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $this->form_id . '/' . $way );

        foreach ( $this->values( $content ) as $key => $value ) {
            $request->set_param( $key, $value );
        }

        $response = rest_do_request( $request );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $ids = get_posts(
            [
                'post_type'   => 'any',
                'post_status' => 'any',
                'title'       => 'Shortcodes',
                'fields'      => 'ids',
            ]
        );
        $this->assertCount( 1, $ids );

        return $ids[0];
    }

    private function shown( $post_id ) {
        $GLOBALS['post'] = get_post( $post_id );

        return apply_filters( 'the_content', $GLOBALS['post']->post_content );
    }

    public function hostile_submissions() {
        $contents = [
            'block label'         => '<!-- wp:search {"label":"[e2etest]","buttonText":"Go"} /-->',
            'JSON escaped label'  => '<!-- wp:search {"label":"\u005be2etest\u005d"} /-->',
            'nested block'        => '<!-- wp:group --><div class="wp-block-group"><!-- wp:search {"label":"[e2etest]"} /--></div><!-- /wp:group -->',
            'tag split by blocks' => 'a [e2e<!-- wp:spacer-x /-->test] b',
        ];

        foreach ( [ 'submissions', 'drafts' ] as $way ) {
            foreach ( $contents as $name => $content ) {
                yield "$name, $way" => [ $way, 'Text ' . $content ];
            }
        }
    }

    /**
     * @dataProvider hostile_submissions
     */
    public function test_a_shortcode_hidden_in_block_markup_does_not_run( $way, $content ) {
        $html = $this->shown( $this->store( $way, $content ) );

        $this->assertStringNotContainsString( 'SHORTCODE_RAN', $html );
        $this->assertStringContainsString( 'e2etest', $html, 'the text itself is still shown' );
    }

    public function test_block_markup_and_plain_brackets_stay_as_submitted() {
        $content = "<!-- wp:columns {\"style\":{\"spacing\":{\"padding\":[1,2,3]}},\"isStackedOnMobile\":false} -->\n"
            . "<div class=\"wp-block-columns\"><!-- wp:paragraph {\"dropCap\":true} -->\n<p>He wrote [sic] and x[0].</p>\n<!-- /wp:paragraph --></div>\n"
            . "<!-- /wp:columns -->\n\n<!--more-->\n\n<p>End</p>";

        $this->assertSame( $content, get_post( $this->store( 'submissions', $content ) )->post_content );
    }
}
