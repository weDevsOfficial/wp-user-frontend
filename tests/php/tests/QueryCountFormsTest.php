<?php
/**
 * Form lists run in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

/**
 * @coversNothing
 */
class QueryCountFormsTest extends WP_UnitTestCase {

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
     * Seeds forms of a type, each by its own author with settings and a field.
     *
     * @param string $type Form post type
     *
     * @return callable
     */
    private function forms( $type ) {
        return function ( $n ) use ( $type ) {
            for ( $i = 0; $i < $n; $i++ ) {
                $author = self::factory()->user->create( [ 'role' => 'editor' ] );
                $form   = self::factory()->post->create( [ 'post_type' => $type, 'post_status' => 'publish', 'post_author' => $author ] );

                update_post_meta( $form, 'wpuf_form_settings', [ 'post_type' => 'post', 'payment_options' => 'true', 'choose_payment_option' => 'force_pack_purchase', 'post_status' => 'publish' ] );
                self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_content' => serialize( [ 'input_type' => 'text', 'name' => 'f' . $i, 'label' => 'F' ] ) ] );

                foreach ( [ 'post', 'page' ] as $page_type ) {
                    $page = self::factory()->post->create( [ 'post_type' => $page_type, 'post_status' => 'publish', 'post_content' => '[wpuf_form id="' . $form . '"] [wpuf_profile type="registration" id="' . $form . '"]' ] );
                    unset( $page );
                }
            }
        };
    }

    /**
     * Seeds submissions of one form by different authors, with terms and comments.
     *
     * @param int $form Form
     *
     * @return callable
     */
    private function submissions( $form ) {
        return function ( $n ) use ( $form ) {
            for ( $i = 0; $i < $n; $i++ ) {
                $author = self::factory()->user->create( [ 'role' => 'author' ] );
                $post   = self::factory()->post->create( [ 'post_author' => $author, 'post_status' => 'publish' ] );

                update_post_meta( $post, '_wpuf_form_id', $form );
                wp_set_post_terms( $post, [ 'tag-' . $i ], 'post_tag' );
                wp_set_post_categories( $post, [ self::factory()->category->create() ] );
                self::factory()->comment->create( [ 'comment_post_ID' => $post ] );
                set_post_thumbnail( $post, self::factory()->attachment->create_object( 'img' . $i . '.jpg', $post, [ 'post_mime_type' => 'image/jpeg' ] ) );
            }
        };
    }

    private function form() {
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        update_post_meta( $form, 'wpuf_form_settings', [ 'post_type' => 'post' ] );

        return $form;
    }

    public function test_post_forms_list() {
        $this->assertConstantQueries( $this->forms( 'wpuf_forms' ), function () { $this->assertSame( 200, $this->rest_get( 'wpuf_form', [ 'post_type' => 'wpuf_forms', 'per_page' => 50 ] )->get_status() ); } );
    }

    public function test_profile_forms_list() {
        $this->assertConstantQueries( $this->forms( 'wpuf_profile' ), function () { $this->assertSame( 200, $this->rest_get( 'wpuf_form', [ 'post_type' => 'wpuf_profile', 'per_page' => 50 ] )->get_status() ); } );
    }

    public function test_form_submissions_list() {
        $form = $this->form();
        $this->assertConstantQueries( $this->submissions( $form ), function () use ( $form ) { $this->assertSame( 200, $this->rest_get( "wpuf_form/{$form}/submissions", [ 'per_page' => 50 ] )->get_status() ); } );
    }

    public function test_form_overview() {
        $form = $this->form();
        $this->assertConstantQueries( $this->submissions( $form ), function () use ( $form ) { $this->assertSame( 200, $this->rest_get( "wpuf_form/{$form}/overview" )->get_status() ); } );
    }

    public function test_tools_forms_list() {
        $this->assertConstantQueries( $this->forms( 'wpuf_forms' ), function () { $this->assertSame( 200, $this->rest_get( 'admin/tools/forms', [ 'type' => 'wpuf_forms' ] )->get_status() ); } );
    }

    public function test_tools_export() {
        // One fields read per form stays (wpuf_get_form_fields); the rest of a form is primed.
        list( $small, $large ) = $this->query_growth( $this->forms( 'wpuf_forms' ), function () { $this->assertSame( 200, $this->rest_get( 'admin/tools/export', [ 'type' => 'wpuf_forms' ] )->get_status() ); } );

        $this->assertLessThanOrEqual( 20 + 2, $large - $small );
    }

    public function test_tools_shortcodes_list() {
        $this->assertConstantQueries( $this->forms( 'wpuf_forms' ), function () { $this->assertSame( 200, $this->rest_get( 'admin/tools/shortcodes' )->get_status() ); } );
    }

    public function test_form_pages_list() {
        $this->assertConstantQueries(
            $this->forms( 'wpuf_forms' ),
            function () {
                $ids = get_posts( [ 'post_type' => 'wpuf_forms', 'fields' => 'ids', 'numberposts' => -1 ] );
                $this->assertSame( 200, $this->rest_get( 'admin/forms/pages', [ 'ids' => $ids ] )->get_status() );
            }
        );
    }

    public function test_setup_pages_list() {
        $this->assertConstantQueries( $this->forms( 'wpuf_forms' ), function () { $this->assertSame( 200, $this->rest_get( 'admin/setup/pages' )->get_status() ); } );
    }
}
