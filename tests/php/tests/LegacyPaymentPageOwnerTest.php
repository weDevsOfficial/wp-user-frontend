<?php
/**
 * The classic payment page shows and offers a post's payment to its author
 * only, as the new UI's checkout does: another member gets the page content.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Legacy\Frontend\Payment;

class LegacyPaymentPageOwnerTest extends WP_UnitTestCase {

    private $gateway_filter;

    private $page_id;

    private $author;

    private $post_id;

    public function set_up() {
        parent::set_up();

        $this->gateway_filter = function ( $gateways ) {
            $gateways['test'] = [
                'admin_label'    => 'Test',
                'checkout_label' => 'Test',
            ];

            return $gateways;
        };
        add_filter( 'wpuf_payment_gateways', $this->gateway_filter );

        $this->page_id = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => 'PAGE CONTENT' ] );
        update_option(
            'wpuf_payment',
            [
                'payment_page'    => $this->page_id,
                'active_gateways' => [ 'test' => 'test' ],
            ]
        );

        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );
        update_post_meta(
            $form,
            'wpuf_form_settings',
            [
                'post_type'             => 'post',
                'payment_options'       => 'true',
                'choose_payment_option' => 'enable_pay_per_post',
                'pay_per_post_cost'     => '5',
            ]
        );

        $this->author  = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $this->post_id = self::factory()->post->create(
            [
                'post_author' => $this->author,
                'post_status' => 'pending',
                'post_title'  => 'Unpublished Title Of The Author',
            ]
        );
        update_post_meta( $this->post_id, '_wpuf_form_id', $form );
        update_post_meta( $this->post_id, '_wpuf_payment_status', 'pending' );
    }

    public function tear_down() {
        remove_filter( 'wpuf_payment_gateways', $this->gateway_filter );
        delete_option( 'wpuf_payment' );
        $_GET     = [];
        $_REQUEST = [];
        unset( $GLOBALS['post'] );
        parent::tear_down();
    }

    private function payment_page_as( $user_id, array $link = [ 'type' => 'post' ] ) {
        wp_set_current_user( $user_id );
        $GLOBALS['post'] = get_post( $this->page_id );
        $_GET            = $link + [
            'action'  => 'wpuf_pay',
            'post_id' => $this->post_id,
        ];
        $_REQUEST        = $_GET;

        // The render only, without the class's hooks.
        return ( new ReflectionClass( Payment::class ) )->newInstanceWithoutConstructor()->payment_page( 'PAGE CONTENT' );
    }

    public function test_the_author_gets_the_payment_form_for_the_post() {
        $html = $this->payment_page_as( $this->author );

        $this->assertStringContainsString( 'Unpublished Title Of The Author', $html );
        $this->assertStringContainsString( 'wpuf_payment_submit', $html );
    }

    public function test_another_member_gets_the_page_content_only_whatever_type_the_link_carries() {
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        foreach ( [ [ 'type' => 'post' ], [], [ 'type' => 'pack' ] ] as $link ) {
            $this->assertSame( 'PAGE CONTENT', $this->payment_page_as( $member, $link ), 'link: ' . wp_json_encode( $link ) );
        }
    }

    public function test_an_editor_of_the_post_still_gets_the_form() {
        $html = $this->payment_page_as( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $this->assertStringContainsString( 'Unpublished Title Of The Author', $html );
    }
}
