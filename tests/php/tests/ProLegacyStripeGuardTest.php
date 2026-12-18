<?php
/**
 * Classic UI Stripe payment (wpuf_create_stripe_payment_intent): only a post
 * or a published pack bought by a signed-in user can be paid for, and only a
 * pack is handed out for free. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProLegacyStripeGuardTest extends WP_Ajax_UnitTestCase {

    private $gateway;

    public function set_up() {
        parent::set_up();

        $file = dirname( WPUF_TESTS_PLUGIN_DIR ) . '/wpuf-pro/includes/Legacy/modules/stripe/includes/stripe.php';

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) || ! file_exists( $file ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        // The new UI's module declares the same class name, so the classic file is loaded
        // under a test-only name, without its trailing `new WPUF_Gateway_Stripe();` (no hooks).
        if ( ! class_exists( 'WPUF_Gateway_Stripe_Classic_Test', false ) ) {
            $source = str_replace(
                [ '__DIR__', 'class WPUF_Gateway_Stripe {', 'new WPUF_Gateway_Stripe();' ],
                [ var_export( dirname( $file ), true ), 'class WPUF_Gateway_Stripe_Classic_Test {', '' ],
                file_get_contents( $file ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            );
            eval( '?>' . $source ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
        }

        ( new \WeDevs\Wpuf\Installer() )->create_tables();

        // The handler only, without its hooks (no Stripe API).
        $this->gateway = ( new ReflectionClass( 'WPUF_Gateway_Stripe_Classic_Test' ) )->newInstanceWithoutConstructor();
    }

    public function tear_down() {
        $_POST = [];
        parent::tear_down();
    }

    private function pay( array $form ) {
        $_POST = [
            'nonce'     => wp_create_nonce( 'wpuf_nonce' ),
            'form_data' => http_build_query( $form ),
        ];

        $this->_last_response = '';
        ob_start(); // The ajax die handler collects it into _last_response.

        try {
            $this->gateway->process_payment();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        }

        return json_decode( $this->_last_response, true );
    }

    private function pack( $status, $amount ) {
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => $status ] );
        update_post_meta( $pack, '_billing_amount', $amount );
        update_post_meta( $pack, '_expiration_number', '1' );
        update_post_meta( $pack, '_expiration_period', 'month' );

        return $pack;
    }

    /**
     * A free plan is activated once, from the plans page: the pay route granted it again on
     * every call (resetting its post count and expiry).
     */
    public function test_free_published_pack_is_not_granted_by_the_pay_route() {
        $user = self::factory()->user->create();
        wp_set_current_user( $user );

        $response = $this->pay( [ 'type' => 'pack', 'pack_id' => $this->pack( 'publish', '0' ) ] );

        $this->assertFalse( $response['success'] );
        $this->assertEmpty( get_user_meta( get_current_user_id(), '_wpuf_subscription_pack', true ) );
    }

    public function test_unpayable_requests_are_refused() {
        $pack  = $this->pack( 'publish', '0' );
        $draft = $this->pack( 'draft', '0' );

        $this->assertFalse( $this->pay( [ 'type' => 'pack', 'pack_id' => $pack ] )['success'], 'signed out' );

        wp_set_current_user( self::factory()->user->create() );

        $this->assertFalse( $this->pay( [ 'type' => 'pack', 'pack_id' => $draft ] )['success'], 'unpublished pack' );
        $this->assertFalse( $this->pay( [ 'type' => 'other', 'pack_id' => $pack ] )['success'], 'unknown type' );

        $post = self::factory()->post->create();
        $this->assertFalse( $this->pay( [ 'type' => 'post', 'post_id' => $post ] )['success'], 'a post at 0 is not a free pack' );
        $this->assertEmpty( get_user_meta( get_current_user_id(), '_wpuf_subscription_pack', true ) );
    }
}
