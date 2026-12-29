<?php
/**
 * Pro 5.0.0 pre-release fixes (wpuf-pro#1994): a tax rate below 1% and the
 * fallback rate apply, a zero-amount coupon goes through every check, and
 * Stripe keeps the cents. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProPreReleaseFixesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->markTestSkipped( 'Needs wpuf-pro (WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    public function tear_down() {
        delete_option( 'wpuf_tax_rates' );
        delete_option( 'wpuf_payment_tax' );
        parent::tear_down();
    }

    private function taxes() {
        return new class() {
            use \WeDevs\Wpuf\Pro\Traits\TaxableTrait;
        };
    }

    /**
     * wpuf-pro#2016
     */
    public function test_tax_rate_below_one_percent_is_kept() {
        update_option( 'wpuf_payment_tax', [ 'enable_tax' => 'on', 'fallback_tax_rate' => '10' ] );
        update_option(
            'wpuf_tax_rates',
            [
                [ 'country' => 'US', 'state' => 'CA', 'rate' => '0.5' ],
                [ 'country' => 'DE', 'state' => 'country_wide', 'rate' => '0.25' ],
            ]
        );

        $this->assertSame( 0.5, (float) $this->taxes()->wpuf_tax_rate_country_state( 'US', 'CA' ) );
        $this->assertSame( 0.25, (float) $this->taxes()->wpuf_tax_rate_country_state( 'DE', 'BE' ) );
    }

    /**
     * wpuf-pro#2031
     */
    public function test_fallback_rate_applies_without_a_rate_table() {
        update_option( 'wpuf_payment_tax', [ 'enable_tax' => 'on', 'fallback_tax_rate' => '10' ] );
        delete_option( 'wpuf_tax_rates' );

        $this->assertSame( 10.0, (float) $this->taxes()->wpuf_tax_rate_country_state( 'US', 'CA' ) );
    }

    /**
     * wpuf-pro#2018
     */
    public function test_zero_amount_coupon_is_still_checked() {
        $pack   = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon', 'post_status' => 'publish' ] );

        update_post_meta( $coupon, '_package', [ 'all' ] );
        update_post_meta( $coupon, '_type', 'amount' );
        update_post_meta( $coupon, '_amount', '0' );
        update_post_meta( $coupon, '_end_date', gmdate( 'Y-m-d', strtotime( '-3 days' ) ) );

        $coupons = ( new ReflectionClass( \WeDevs\Wpuf\Pro\Coupons::class ) )->newInstanceWithoutConstructor();

        $this->assertWPError( $coupons->coupon_validation( 10, $coupon, $pack ), 'an expired zero coupon is refused' );

        delete_post_meta( $coupon, '_end_date' );
        $this->assertSame( 10.0, (float) $coupons->coupon_validation( 10, $coupon, $pack ), 'a valid zero coupon keeps the price' );
    }

    /**
     * wpuf-pro#2013, both copies (each loaded under a test-only class name, without booting it)
     */
    public function test_stripe_keeps_the_cents() {
        $pro = dirname( WPUF_TESTS_PLUGIN_DIR ) . '/wpuf-pro';

        foreach ( [ 'WPUF_Gateway_Stripe_Zzfix_New' => '/modules/stripe/includes/stripe.php', 'WPUF_Gateway_Stripe_Zzfix_Classic' => '/includes/Legacy/modules/stripe/includes/stripe.php' ] as $class => $path ) {
            $file = $pro . $path;

            if ( ! class_exists( $class, false ) ) {
                $source = str_replace(
                    [ '__DIR__', 'class WPUF_Gateway_Stripe {', 'new WPUF_Gateway_Stripe();' ],
                    [ var_export( dirname( $file ), true ), 'class ' . $class . ' {', '' ],
                    file_get_contents( $file ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                );
                eval( '?>' . $source ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the module under a test-only name.
            }

            $stripe = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
            $method = new ReflectionMethod( $class, 'handle_decimal' );
            $method->setAccessible( true );

            $this->assertSame( 1999, $method->invoke( $stripe, 'USD', 19.99, true ), $class );
            $this->assertSame( 19.99, $method->invoke( $stripe, 'USD', 1999, false ), $class );
            $this->assertSame( 500, $method->invoke( $stripe, 'JPY', 500, true ), $class );
        }
    }

    /**
     * wpuf-pro#2009: mail lists get a sign-up only once the account is active.
     */
    public function test_mail_subscription_waits_for_an_active_account() {
        $calls  = new ArrayObject();
        $module = new class( $calls ) {
            public $calls;

            public function __construct( $calls ) {
                $this->calls = $calls;
            }

            public function subscribe( $user_id ) {
                $this->calls[] = $user_id;
            }
        };
        $class  = get_class( $module );
        $only   = function () use ( $class ) {
            return [ $class ];
        };

        add_filter( 'wpuf_pro_mail_subscribe_modules', $only );
        add_action( 'wpuf_after_register', [ $module, 'subscribe' ], 10, 1 );
        $gate = new \WeDevs\Wpuf\Pro\Mail_Subscribe_Gate();
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile' ] );

        $active = self::factory()->user->create();
        do_action( 'wpuf_after_register', $active, $form, [], [], [], [] );
        $this->assertSame( [ $active ], $calls->getArrayCopy(), 'an active account is subscribed at once' );

        $pending = self::factory()->user->create();
        update_user_meta( $pending, 'wpuf_user_status', 'pending' );
        do_action( 'wpuf_after_register', $pending, $form, [], [], [], [] );
        $this->assertSame( [ $active ], $calls->getArrayCopy(), 'a pending account waits' );
        $this->assertNotFalse( has_action( 'wpuf_after_register', [ $module, 'subscribe' ] ), 'the callback is back for the next sign-up' );

        update_user_meta( $pending, 'wpuf_user_status', 'approved' );
        $this->assertSame( [ $active, $pending ], $calls->getArrayCopy(), 'approval subscribes it' );

        update_user_meta( $pending, 'wpuf_user_status', 'approved' );
        $this->assertCount( 2, $calls, 'once' );

        $denied = self::factory()->user->create();
        update_user_meta( $denied, 'wpuf_user_status', 'pending' );
        do_action( 'wpuf_after_register', $denied, $form, [], [], [], [] );
        update_user_meta( $denied, 'wpuf_user_status', 'denied' );
        $this->assertCount( 2, $calls, 'a denied account never joins' );

        remove_action( 'wpuf_after_register', [ $module, 'subscribe' ], 10 );
        remove_action( 'wpuf_after_register', [ $gate, 'hold' ], 9 );
        remove_action( 'wpuf_after_register', [ $gate, 'put_back' ], 11 );
        remove_action( 'wpuf_user_activated', [ $gate, 'release' ] );
        remove_action( 'updated_user_meta', [ $gate, 'status_changed' ], 10 );
        remove_action( 'added_user_meta', [ $gate, 'status_changed' ], 10 );
        remove_filter( 'wpuf_pro_mail_subscribe_modules', $only );
    }

    /**
     * A math captcha with a visibility rule is still required: an empty answer fails (wpuf-pro#2008).
     */
    public function test_math_captcha_visibility_rule_does_not_skip_an_empty_answer() {
        $field = [
            'template'        => 'math_captcha',
            'input_type'      => 'text',
            'required'        => 'yes',
            'wpuf_visibility' => [ 'selected' => 'logged_in', 'choices' => [] ],
        ];

        unset( $_POST['wpuf_math_captcha'], $_POST['wpuf_math_captcha_token'] );

        $this->assertNotSame( '', \WeDevs\Wpuf\Pro\Fields\Field_Math_Captcha::validate_submission( 0, [ $field ] ), 'an empty answer is refused' );

        $field['required'] = 'no';
        $this->assertSame( '', \WeDevs\Wpuf\Pro\Fields\Field_Math_Captcha::validate_submission( 0, [ $field ] ), 'an optional captcha may stay empty' );
    }

    /**
     * An admin-approval form writes the pending status after the gate runs, and the
     * subscription on approval sees the registration's posted condition values (wpuf-pro#2009).
     */
    public function test_mail_subscription_waits_for_approval_and_keeps_posted_values() {
        $calls  = new ArrayObject();
        $module = new class( $calls ) {
            public $calls;

            public function __construct( $calls ) {
                $this->calls = $calls;
            }

            public function subscribe( $user_id ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- test double of a module's condition read.
                $this->calls[] = [ $user_id, isset( $_POST['newsletter'] ) ? wp_unslash( $_POST['newsletter'] ) : '' ];
            }
        };
        $class  = get_class( $module );
        $only   = function () use ( $class ) {
            return [ $class ];
        };
        // Stands in for New_User_Approve::insert_user_status() at its priority.
        $status = function ( $user_id ) {
            update_user_meta( $user_id, 'wpuf_user_status', 'pending' );
        };

        add_filter( 'wpuf_pro_mail_subscribe_modules', $only );
        add_action( 'wpuf_after_register', [ $module, 'subscribe' ], 10, 1 );
        add_action( 'wpuf_after_register', $status, 10, 1 );
        $gate = new \WeDevs\Wpuf\Pro\Mail_Subscribe_Gate();
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile' ] );
        update_post_meta(
            $form,
            'wpuf_form_settings',
            [
                'wpuf_user_status' => 'pending',
                'integrations'     => [ 'mailchimp' => [ 'wpuf_cond' => [ 'conditions' => [ [ 'name' => 'newsletter', 'operator' => '=', 'option' => 'yes' ] ] ] ] ],
            ]
        );

        $user                = self::factory()->user->create();
        $_POST['newsletter'] = 'yes';
        do_action( 'wpuf_after_register', $user, $form, [], [], [], [] );
        unset( $_POST['newsletter'] );
        $this->assertCount( 0, $calls, 'an account waiting for approval is not subscribed at registration' );

        update_user_meta( $user, 'wpuf_user_status', 'approved' );
        $this->assertSame( [ [ $user, 'yes' ] ], $calls->getArrayCopy(), 'approval subscribes it with the posted condition value' );
        $this->assertArrayNotHasKey( 'newsletter', $_POST, 'the request is left as it was' );

        remove_action( 'wpuf_after_register', [ $module, 'subscribe' ], 10 );
        remove_action( 'wpuf_after_register', $status, 10 );
        remove_action( 'wpuf_after_register', [ $gate, 'hold' ], 9 );
        remove_action( 'wpuf_after_register', [ $gate, 'put_back' ], 11 );
        remove_action( 'wpuf_user_activated', [ $gate, 'release' ] );
        remove_action( 'updated_user_meta', [ $gate, 'status_changed' ], 10 );
        remove_action( 'added_user_meta', [ $gate, 'status_changed' ], 10 );
        remove_filter( 'wpuf_pro_mail_subscribe_modules', $only );
    }

    public function test_a_profile_form_without_saved_settings_is_shown() {
        $form = \WeDevs\Wpuf\Platform\Stores\Stores::forms()->create(
            [
                'post_title' => 'No settings',
                'post_type'  => 'wpuf_profile',
                'fields'     => [ [ 'template' => 'text_field', 'input_type' => 'text', 'name' => 'nick', 'label' => 'Nick', 'required' => 'no', 'is_meta' => 'yes' ] ],
            ]
        );
        delete_post_meta( $form, 'wpuf_form_settings' );
        wp_set_current_user( self::factory()->user->create() );

        $this->assertNotSame( '', do_shortcode( '[wpuf_profile type="profile" id="' . $form . '"]' ) );
    }
}
