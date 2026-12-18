<?php
/**
 * Frontend renderers (form schema, plan cards) run in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Subscriptions\Subscription_Schema;

/**
 * @coversNothing
 */
class QueryCountFrontendTest extends WP_UnitTestCase {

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
     * A post form.
     *
     * @return int
     */
    private function form() {
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );

        update_post_meta( $form, 'wpuf_form_settings', [ 'post_type' => 'post', 'post_status' => 'publish', 'guest_post' => 'false' ] );
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_status' => 'publish', 'post_content' => serialize( [ 'input_type' => 'text', 'template' => 'post_title', 'name' => 'post_title', 'label' => 'Title', 'is_meta' => 'no' ] ) ] );

        return $form;
    }

    /**
     * Seeds fields of many kinds on a form, and their values on a post.
     *
     * @param int $form Form
     * @param int $post Post with values (0: none)
     *
     * @return callable
     */
    private function fields( $form, $post = 0 ) {
        return function ( $n ) use ( $form, $post ) {
            static $order = 1;

            $kinds = [
                [ 'input_type' => 'text', 'template' => 'text_field' ],
                [ 'input_type' => 'select', 'template' => 'dropdown_field', 'options' => [ 'a' => 'A', 'b' => 'B' ] ],
                [ 'input_type' => 'checkbox', 'template' => 'checkbox_field', 'options' => [ 'a' => 'A', 'b' => 'B' ] ],
                [ 'input_type' => 'image_upload', 'template' => 'image_upload', 'count' => '1', 'max_size' => '1024' ],
                [ 'input_type' => 'file_upload', 'template' => 'file_upload', 'count' => '1', 'max_size' => '1024', 'extension' => [ 'images' ] ],
            ];

            for ( $i = 0; $i < $n; $i++ ) {
                $name  = 'f' . $order;
                $field = $kinds[ $order % count( $kinds ) ] + [ 'name' => $name, 'label' => 'F' . $order, 'is_meta' => 'yes' ];

                self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_status' => 'publish', 'menu_order' => $order, 'post_content' => serialize( $field ) ] );

                if ( $post ) {
                    $value = in_array( $field['input_type'], [ 'image_upload', 'file_upload' ], true )
                        ? self::factory()->attachment->create_object( $name . '.jpg', $post, [ 'post_mime_type' => 'image/jpeg' ] )
                        : 'a';

                    add_post_meta( $post, $name, $value );
                }

                ++$order;
            }
        };
    }

    public function test_form_schema() {
        $form = $this->form();

        $this->assertConstantQueries( $this->fields( $form ), function () use ( $form ) { $this->assertSame( 200, $this->rest_get( "forms/{$form}/schema" )->get_status() ); } );
    }

    public function test_edit_form_schema() {
        $form = $this->form();
        $post = self::factory()->post->create( [ 'post_author' => get_current_user_id() ] );

        update_post_meta( $post, '_wpuf_form_id', $form );

        $this->assertConstantQueries(
            $this->fields( $form, $post ),
            function () use ( $form, $post ) {
                $response = $this->rest_get( "forms/{$form}/schema", [ 'post_id' => $post ] );
                $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
            }
        );
    }

    public function test_plan_cards() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

                    update_post_meta( $pack, '_billing_amount', '10' );
                    update_post_meta( $pack, '_sort_order', 1 );
                    update_post_meta( $pack, '_post_type_name', [ 'post' => '10' ] );
                    update_post_meta( $pack, '_expiration_number', '1' );
                    update_post_meta( $pack, '_expiration_period', 'month' );
                }
            },
            function () {
                $this->assertNotEmpty( wpuf()->platform()->get( Subscription_Schema::class )->packs()['cards'] );
            }
        );
    }

    public function test_plans_shortcode() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

                    update_post_meta( $pack, '_billing_amount', '10' );
                    update_post_meta( $pack, '_sort_order', 1 );
                }
            },
            function () { do_shortcode( '[wpuf_sub_pack]' ); }
        );
    }
}
