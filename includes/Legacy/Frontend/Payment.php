<?php

namespace WeDevs\Wpuf\Legacy\Frontend;

// Classic UI (ADR 0010): develop's includes/Frontend/Payment.php (4.3.x) as it was; namespace and class references moved to the legacy copy. Removed with the classic UI.

use stdClass;
use WeDevs\Wpuf\Admin;
use WeDevs\Wpuf\Legacy\Frontend\Ajax;
use WeDevs\Wpuf\WPUF_User;
use WP_Post;

/**
 * WP User Frontend payment gateway handler
 *
 * @since 0.8
 */
class Payment {

    public function __construct() {
        add_action( 'init', [ $this, 'send_to_gateway' ] );
        add_action( 'wpuf_payment_received', [ $this, 'payment_notify_admin' ] );
        add_action( 'wpuf_payment_received', [ $this, 'payment_notify_user' ] );
        add_filter( 'the_content', [ $this, 'payment_page' ] );
        add_action( 'init', [ $this, 'handle_cancel_payment' ] );
    }

    public static function get_payment_gateways() {
        /**
         * Filter payment gateways
         *
         * This filter now works with the new Gateway Manager architecture.
         * Gateways registered via Gateway_Manager will be automatically included.
         *
         * For backward compatibility, you can still add gateways using this filter:
         *
         * add_filter( 'wpuf_payment_gateways', function( $gateways ) {
         *     $gateways['custom_gateway'] = [
         *         'admin_label'    => 'Custom Gateway',
         *         'checkout_label' => 'Custom Gateway',
         *         'icon'           => 'url-to-icon',
         *     ];
         *     return $gateways;
         * });
         *
         * @since 0.8
         * @since WPUF_PRO_SINCE Updated to work with Gateway Manager
         *
         * @param array $gateways Array of gateway configurations
         */
        $gateways = apply_filters( 'wpuf_payment_gateways', [] );

        return $gateways;
    }

    /**
     * Get active payment gateways
     *
     * @return array
     */
    public function get_active_gateways() {
        $all_gateways    = wpuf_get_gateways( 'checkout' );
        $active_gateways = wpuf_get_option( 'active_gateways', 'wpuf_payment' );
        $active_gateways = is_array( $active_gateways ) ? $active_gateways : [];
        $gateways        = [];
        foreach ( $all_gateways as $id => $label ) {
            // Skip pro-preview gateways — they are upsell placeholders for the
            // admin settings UI and must never appear on the checkout page.
            if ( ! empty( $label['is_pro_preview'] ) ) {
                continue;
            }
            if ( array_key_exists( $id, $active_gateways ) ) {
                $gateways [ $id ] = $label;
            }
        }

        return $gateways;
    }

    /**
     * Show the payment page
     *
     * @param string $content
     *
     * @return string|void
     */
    public function payment_page( $content ) {
        global $post;

        if ( ! ( $post instanceof WP_Post ) ) {
            return $content;
        }

        $pay_page = intval( wpuf_get_option( 'payment_page', 'wpuf_payment' ) );

        $billing_amount = 0;
        $action   = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
        $get_type = isset( $_REQUEST['type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['type'] ) ) : '';
        $type     = ( $get_type === 'post' ) ? 'post' : 'pack';
        if ( ! is_user_logged_in() && $action === 'wpuf_pay' && $type !== 'post' ) {
            printf(
                /* translators: %s: login url */
                esc_html__( 'This page is restricted. Please %s to view this page.', 'wp-user-frontend' ),
                wp_loginout( '', false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress builds this login link.
            );

            return;
        }
        if ( $action === 'wpuf_pay' && 0 === intval( $pay_page ) ) {
            esc_html_e( 'Please select your payment page from admin panel', 'wp-user-frontend' );

            return;
        }
        if ( $post->ID === $pay_page && 'wpuf_pay' === $action ) {
            $post_id = isset( $_REQUEST['post_id'] ) ? intval( wp_unslash( $_REQUEST['post_id'] ) ) : 0;
            $pack_id = isset( $_REQUEST['pack_id'] ) ? intval( wp_unslash( $_REQUEST['pack_id'] ) ) : 0;

            // Validate that both post_id and pack_id are not set simultaneously
            // Payment should be for either a pack OR a post, not both
            if ( $post_id > 0 && $pack_id > 0 ) {
                return $content;
            }

            $is_free = false;
            if ( $pack_id ) {
                $pack_detail = wpuf()->subscription->get_subscription( $pack_id );
                if ( ! $pack_detail ) {
                    ?>
                    <div class="wpuf-info">
                    <?php
                    esc_html_e(
                        'No subscription pack found.',
                        'wp-user-frontend'
                    );
                    ?>
                                                            </div>
                    <?php
                    return;
                }
                $recurring_pay = isset( $pack_detail->meta_value['recurring_pay'] ) ? $pack_detail->meta_value['recurring_pay'] : 'no';
                // A free pack is only given away while it is published; drafts, private and trashed packs are not offered.
                if ( ( empty( $pack_detail->meta_value['billing_amount'] ) || $pack_detail->meta_value['billing_amount'] <= 0 ) && 'publish' === $pack_detail->post_status ) {
                    $is_free = true;
                }
            }
            $gateways = $this->get_active_gateways();
            if ( isset( $_REQUEST['wpuf_payment_submit'] ) ) {
                $selected_gateway = isset( $_REQUEST['wpuf_payment_method'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['wpuf_payment_method'] ) ) : '';
            } else {
                $selected_gateway = 'paypal';
            }
            if ( ! is_user_logged_in() ) {
                return $content;
            }

            $current_user  = wp_get_current_user();
            $user_id_param = isset( $_GET['user_id'] ) ? intval( wp_unslash( $_GET['user_id'] ) ) : 0;
            if ( $user_id_param > 0 && $user_id_param !== get_current_user_id() ) {
                return $content;
            }

            // Added to develop's copy (as the new UI's checkout): another user's post is not shown or paid here; its title may be a draft's or a private post's.
            if ( $post_id > 0 && (int) get_post_field( 'post_author', $post_id ) !== get_current_user_id() && ! current_user_can( 'edit_post', $post_id ) ) {
                return $content;
            }

            ob_start();
            if ( $pack_id && $is_free ) {
                $wpuf_subscription = wpuf()->subscription;
                $wpuf_user         = new WPUF_User( $current_user->ID );
                if ( ! wpuf_free_pack_switch_allowed( $pack_id ) ) {
                    // Changed in develop's copy: a link alone does not replace a member's active pack.
                    $message = __( 'You already have an active subscription. Choose this free plan from the plans page to switch to it.', 'wp-user-frontend' );
                } elseif ( ! $wpuf_user->subscription()->used_free_pack( $pack_id ) ) {
                    wpuf_get_user( $current_user->ID )->subscription()->add_pack( $pack_id, null, false, 'Free' );
                    $wpuf_user->subscription()->add_free_pack( $current_user->ID, $pack_id );
                    $message = apply_filters(
                        'wpuf_fp_activated_msg',
                        __(
                            'Your Free package has been activated. Enjoy!',
                            'wp-user-frontend'
                        )
                    );
                } else {
                    $message = apply_filters(
                        'wpuf_fp_activated_error',
                        __(
                            'You already have activated a Free package previously.',
                            'wp-user-frontend'
                        )
                    );
                }
                ?>
                <div class="wpuf-info"><?php echo esc_html( $message ); ?></div>
                <?php
            } else {
                ?>
                <?php
                if ( count( $gateways ) ) {
                    // Prepare order summary data before rendering
                    $order_title  = '';
                    $billing_data = [];
                    if ( $pack_id ) {
                        $pack         = wpuf()->subscription->get_subscription( $pack_id );
                        $details_meta = wpuf()->subscription->get_details_meta_value();
                        $currency     = wpuf_get_currency( 'symbol' );

                        $pack_cost      = $pack->meta_value['billing_amount'];
                        $billing_amount = apply_filters( 'wpuf_payment_amount', $pack->meta_value['billing_amount'] );

                        $order_title = $pack->post_title;

                        $billing_data = apply_filters(
                            'wpuf_billing_data', [
                                'type'           => 'pack',
                                'id'             => $pack_id,
                                'title'          => $order_title,
                                'subtotal'       => $pack_cost,
                                'billing_amount' => $billing_amount,
                                'recurring_pay'  => isset( $pack->meta_value['recurring_pay'] ) ? $pack->meta_value['recurring_pay'] : 'no',
                            ]
                        );
                    } elseif ( $post_id ) {
                        $form              = new Admin\Forms\Form(
                            get_post_meta( $post_id, '_wpuf_form_id', true )
                        );
                        $force_pack        = $form->is_enabled_force_pack();
                        $pay_per_post      = $form->is_enabled_pay_per_post();
                        $fallback_enabled  = $form->is_enabled_fallback_cost();
                        $fallback_cost     = (float) $form->get_subs_fallback_cost();
                        $pay_per_post_cost = (float) $form->get_pay_per_post_cost();
                        $current_user      = wpuf_get_user();
                        $current_pack      = $current_user->subscription()->current_pack();

                        if ( $force_pack && ! is_wp_error( $current_pack ) && $fallback_enabled ) {
                            $post_cost      = $fallback_cost;
                            $billing_amount = apply_filters( 'wpuf_payment_amount', $fallback_cost, $post_id );
                        } else {
                            $post_cost      = $pay_per_post_cost;
                            $billing_amount = apply_filters( 'wpuf_payment_amount', $pay_per_post_cost, $post_id );
                        }

                        $post_obj    = get_post( $post_id );
                        $order_title = $post_obj ? $post_obj->post_title : __( 'Post Submission', 'wp-user-frontend' );

                        $billing_data = apply_filters(
                            'wpuf_billing_data', [
                                'type'           => 'post',
                                'id'             => $post_id,
                                'title'          => $order_title,
                                'subtotal'       => $post_cost,
                                'billing_amount' => $billing_amount,
                            ]
                        );
                    }
                    ?>
                    <form id="wpuf-payment-gateway" action="" method="POST">
                    <div class="wpuf-checkout-wrap">
                        <?php
                        // Billing address section (above the two columns)
                        if ( wpuf_get_option( 'show_address', 'wpuf_address_options', false ) && is_user_logged_in() ) {
                            ?>
                            <div class="wpuf-checkout-billing">
                                <h3><?php esc_html_e( 'Billing Address', 'wp-user-frontend' ); ?></h3>
                                <div class="wpuf-bill_addr-inner">
                                    <?php
                                    $add_form = new Address_Form_Ajax(); // Added to develop's copy: develop's relative name pointed to no class.
                                    $add_form->wpuf_ajax_address_form();
                                    ?>
                                </div>
                            </div>
                            <?php
                        }
                        ?>

                        <div class="wpuf-checkout-columns">
                            <!-- Left column: Payment gateways -->
                            <div class="wpuf-checkout-left">
                                <?php do_action( 'wpuf_before_payment_gateway' ); ?>

                                <ul class="wpuf-payment-gateways">
                                    <?php
                                    foreach ( $gateways as $gateway_id => $gateway ) {
                                        $instruction = wpuf_get_option( 'gate_instruct_' . $gateway_id, 'wpuf_payment' );
                                        ?>
                                        <li class="wpuf-gateway-<?php echo esc_attr( $gateway_id ); ?>">
                                            <label class="wpuf-gateway-card">
                                                <span class="wpuf-gateway-card-main">
                                                    <?php if ( ! empty( $gateway['icon'] ) ) { ?>
                                                        <span class="wpuf-gateway-icon">
                                                            <img src="<?php echo esc_url( $gateway['icon'] ); ?>" alt="<?php echo esc_attr( $gateway['label'] ); ?>">
                                                        </span>
                                                    <?php } ?>
                                                    <span class="wpuf-gateway-info">
                                                        <span class="wpuf-gateway-label"><?php echo esc_html( $gateway['label'] ); ?></span>
                                                        <?php if ( ! empty( $instruction ) ) { ?>
                                                            <span class="wpuf-gateway-desc"><?php echo esc_html( wp_strip_all_tags( $instruction ) ); ?></span>
                                                        <?php } ?>
                                                    </span>
                                                    <input name="wpuf_payment_method" type="radio"
                                                            value="<?php echo esc_attr( $gateway_id ); ?>"
                                                            <?php checked( $selected_gateway, $gateway_id ); ?>>
                                                </span>

                                                <div class="wpuf-payment-instruction" style="display: none;">
                                                    <?php do_action( 'wpuf_gateway_form_' . $gateway_id, $type, $post_id, $pack_id ); ?>
                                                </div>
                                            </label>
                                        </li>
                                    <?php } ?>
                                </ul>

                                <?php do_action( 'wpuf_after_payment_gateway' ); ?>
                            </div>

                            <!-- Right column: Order summary -->
                            <div class="wpuf-checkout-right">
                                <div class="wpuf-order-summary">
                                    <?php
                                    if ( $pack_id ) {
                                        if ( is_user_logged_in() ) {
                                            ?>
                                            <input type="hidden" name="user_id" value="<?php echo esc_attr( $current_user->ID ); ?>">
                                            <?php
                                        }
                                    }
                                    ?>

                                    <div class="wpuf-pack-inner">
                                        <?php $this->render_order_summary( $billing_data ); ?>
                                    </div><!-- .wpuf-pack-inner -->

                                    <?php
                                    // Coupon UI. Rendered here rather than by Pro so the
                                    // field keeps working on any Pro version, since Pro
                                    // only supplies the Ajax handlers.
                                    // A pay-per-post item only gets the box from a Pro that prices post coupons
                                    // (it has get_payment_object()); older Pro priced every coupon from a pack.
                                    $coupon_item_id = $pack_id ? $pack_id : ( method_exists( 'WeDevs\Wpuf\Pro\Coupons', 'get_payment_object' ) ? $post_id : 0 );

                                    if ( $coupon_item_id && wpuf_is_pro_active() && class_exists( 'WeDevs\Wpuf\Pro\Coupons' ) ) {
                                        ?>
                                        <a href="#" class="wpuf-coupon-show"><?php esc_html_e( 'Have a discount code?', 'wp-user-frontend' ); ?></a>

                                        <div class="wpuf-coupon-wrap" style="display:none;">
                                            <div class="wpuf-coupon-error"></div>
                                            <input type="text" name="coupon_code" size="20" class="wpuf-coupon-field" placeholder="<?php esc_attr_e( 'Coupon code', 'wp-user-frontend' ); ?>">
                                            <input type="hidden" name="coupon_id" size="20" class="wpuf-coupon-id-field">
                                            <div class="wpuf-coupon-actions">
                                                <a href="#" data-pack_id="<?php echo esc_attr( $coupon_item_id ); ?>" class="wpuf-apply-coupon"><?php esc_html_e( 'Apply Coupon', 'wp-user-frontend' ); ?></a>
                                                <a href="#" data-pack_id="<?php echo esc_attr( $coupon_item_id ); ?>" class="wpuf-coupon-cancel"><?php esc_html_e( 'Cancel', 'wp-user-frontend' ); ?></a>
                                            </div>
                                        </div>
                                        <?php
                                    }
                                    ?>

                                    <?php do_action( 'wpuf_checkout_after_order_summary', $billing_data ); ?>

                                    <?php
                                    if ( $pack_id ) {
                                        ?>
                                        <div id="wpuf_type" style="display: none"><?php echo 'pack'; ?></div>
                                        <div id="wpuf_id" style="display: none"><?php echo esc_attr( $pack_id ); ?></div>
                                        <?php
                                    } elseif ( $post_id ) {
                                        ?>
                                        <div id="wpuf_type" style="display: none"><?php echo 'post'; ?></div>
                                        <div id="wpuf_id" style="display: none"><?php echo esc_attr( $post_id ); ?></div>
                                        <?php
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>

                        <?php wp_nonce_field( 'wpuf_payment_gateway' ); ?>

                        <!-- Hidden fields and submit button -->
                        <div class="wpuf-checkout-footer">
                            <input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>"/>
                            <input type="hidden" name="action" value="wpuf_pay"/>
                            <?php if ( $post_id ) { ?>
                                <input type="hidden" name="post_id" value="<?php echo esc_attr( $post_id ); ?>"/>
                            <?php } ?>

                            <?php if ( $pack_id ) { ?>
                                <input type="hidden" name="pack_id" value="<?php echo esc_attr( $pack_id ); ?>"/>
                                <input type="hidden" name="recurring_pay" value="<?php echo esc_attr( $recurring_pay ); ?>"/>
                            <?php } ?>
                            <div id="wpuf-checkout-errors" class="wpuf-checkout-errors" role="alert" aria-live="polite" style="display:none;"></div>
                            <button type="submit" name="wpuf_payment_submit" class="wpuf-btn wpuf-checkout-btn">
                                <?php esc_html_e( 'Continue to Payment', 'wp-user-frontend' ); ?>
                            </button>
                        </div>
                    </div>
                    </form>
                    <?php
                } else {
                    ?>
                    <?php esc_html_e( 'No Payment gateway found', 'wp-user-frontend' ); ?>
                <?php } ?>

                <?php
            }

            // Changed in develop's copy: the page's shortcodes run after this filter, a post title or an address must not bring its own.
            return wpuf_escape_output_shortcodes( ob_get_clean() );
        }

        return $content;
    }

    /**
     * Render the order item row
     *
     * @since 4.3.9
     *
     * @param array $billing_data Billing data array with keys: title, subtotal, billing_amount, type, id
     *
     * @return void
     */
    private function render_order_item( $billing_data ) {
        $recurring_pay = isset( $billing_data['recurring_pay'] ) ? $billing_data['recurring_pay'] : '';
        ?>
        <div class="wpuf-order-row wpuf-order-item">
            <span class="wpuf-order-label"><?php echo esc_html( $billing_data['title'] ); ?></span>
            <span class="wpuf-order-value" id="wpuf_pay_page_cost"><?php echo esc_html( wpuf_format_price( $billing_data['subtotal'] ) ); ?></span>
        </div>
        <?php if ( 'pack' === $billing_data['type'] ) { ?>
        <div class="wpuf-order-subtitle">
            <?php echo ( 'yes' === $recurring_pay || 'on' === $recurring_pay ) ? esc_html__( 'Recurring payment', 'wp-user-frontend' ) : esc_html__( 'One time payment', 'wp-user-frontend' ); ?>
        </div>
            <?php
        }
    }

    /**
     * Render the order total row
     *
     * @since 4.3.9
     *
     * @param array $billing_data Billing data array with keys: title, subtotal, billing_amount, type, id
     *
     * @return void
     */
    private function render_order_total( $billing_data ) {
        ?>
        <div class="wpuf-order-divider"></div>
        <div class="wpuf-order-row wpuf-order-total">
            <span class="wpuf-order-label"><?php esc_html_e( 'Total', 'wp-user-frontend' ); ?></span>
            <span class="wpuf-order-value" id="wpuf_pay_page_total"><?php echo esc_html( wpuf_format_price( $billing_data['billing_amount'] ) ); ?></span>
        </div>
        <?php
    }

    /**
     * Render the tax rate row when Pro has tax enabled
     *
     * The previous checkout markup got this row from Pro's
     * Coupons::after_apply_coupon(). The redesigned summary renders it here so
     * the tax line keeps showing on first paint, before any coupon is applied.
     *
     * @since 4.3.9
     *
     * @return void
     */
    private function render_tax_row() {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Coupons' ) || ! function_exists( 'wpuf_pro' ) ) {
            return;
        }

        $coupons = wpuf_pro()->coupons;

        if (
            ! is_object( $coupons )
            || ! method_exists( $coupons, 'wpuf_tax_enabled' )
            || ! method_exists( $coupons, 'wpuf_current_tax_rate' )
            || ! $coupons->wpuf_tax_enabled()
        ) {
            return;
        }
        ?>
        <div class="wpuf-order-row wpuf-order-tax">
            <span class="wpuf-order-label"><?php esc_html_e( 'Tax', 'wp-user-frontend' ); ?></span>
            <span class="wpuf-order-value" id="wpuf_pay_page_tax"><?php echo esc_html( $coupons->wpuf_current_tax_rate() . '%' ); ?></span>
        </div>
        <?php
    }

    /**
     * Render the full order summary using a hookable sequence
     *
     * Hook sequence:
     * - wpuf_order_summary_before     — before the item row
     * - wpuf_order_summary_after_item — after item row, before total (Pro injects coupon/tax rows here)
     * - wpuf_before_pack_payment_total — existing hook, kept for back-compat
     * - wpuf_order_summary_after_total — after the total row
     *
     * @since 4.3.9
     *
     * @param array $billing_data Billing data array with keys: title, subtotal, billing_amount, type, id
     *
     * @return void
     */
    private function render_order_summary( $billing_data ) {
        if ( empty( $billing_data ) ) {
            return;
        }

        do_action( 'wpuf_order_summary_before', $billing_data );
        $this->render_order_item( $billing_data );
        do_action( 'wpuf_order_summary_after_item', $billing_data );
        $this->render_tax_row();
        do_action( 'wpuf_before_pack_payment_total' );
        $this->render_order_total( $billing_data );
        do_action( 'wpuf_order_summary_after_total', $billing_data );
    }

    /**
     * Send payment handler to the gateway
     *
     * This function sends the payment handler mechanism to the selected
     * gateway. If 'paypal' is selected, then a particular action is being
     * called. A  listener function can be invoked for that gateway to handle
     * the request and send it to the gateway.
     *
     * Need to use `wpuf_gateway_{$gateway_name}
     */
    public function send_to_gateway() {
        $action = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '';
        $nonce  = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';

        if ( $action !== 'wpuf_pay' || empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wpuf_payment_gateway' ) ) {
            return;
        }

        $post_id      = isset( $_REQUEST['post_id'] ) ? intval( wp_unslash( $_REQUEST['post_id'] ) ) : 0;
        $pack_id      = isset( $_REQUEST['pack_id'] ) ? intval( wp_unslash( $_REQUEST['pack_id'] ) ) : 0;
        $gateway      = isset( $_REQUEST['wpuf_payment_method'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['wpuf_payment_method'] ) ) : '';
        $type         = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';

        // Changed in develop's copy: only a post or a pack is paid for, and only a gateway the checkout offers takes it; any posted name fired wpuf_gateway_<name> (wpuf-pro#2005).
        if ( ! in_array( $type, [ 'post', 'pack' ], true ) ) {
            wp_die( esc_html__( 'Invalid payment request.', 'wp-user-frontend' ) );
        }

        if ( ! array_key_exists( $gateway, $this->get_active_gateways() ) ) {
            wp_die( esc_html__( 'This payment method is not available.', 'wp-user-frontend' ) );
        }

        $current_user = wpuf_get_user();
        $current_pack = $current_user->subscription()->current_pack();
        $cost         = 0;
        if ( is_user_logged_in() ) {
            $userdata = wp_get_current_user();
        } elseif ( 'post' === $type ) {
            // Guest pay per post: the beneficiary is the post's own author, never a value
            // taken from the request, which could name any user.
            $post     = get_post( $post_id );
            $userdata = $post ? get_userdata( $post->post_author ) : false;

            if ( ! $userdata ) {
                $userdata             = new stdClass();
                $userdata->ID         = 0;
                $userdata->user_email = '';
                $userdata->first_name = '';
                $userdata->last_name  = '';
            }
        } else {
            // A subscription pack is always bought by the logged-in buyer. Without this a
            // logged-out request could name another user and hand them a free pack.
            wp_die( esc_html__( 'Invalid payment request.', 'wp-user-frontend' ) );
        }

        switch ( $type ) {
            case 'post':
                $post          = get_post( $post_id );
                $form_id       = get_post_meta( $post_id, '_wpuf_form_id', true );
                // only a post made by a WPUF form can be paid for here, never a pack or another object
                if (
                    ! $post
                    || 'wpuf_subscription' === $post->post_type
                    || 'wpuf_forms' !== get_post_type( $form_id )
                    || ( is_user_logged_in() && (int) $post->post_author !== get_current_user_id() )
                    // Changed in develop's copy: only a post that waits for its payment (as Stripe): a paid or admin-unpublished post is not republished by paying again.
                    || 'pending' !== get_post_meta( $post_id, '_wpuf_payment_status', true )
                ) {
                    wp_die( esc_html__( 'Invalid payment request.', 'wp-user-frontend' ) );
                }
                $form          = new Admin\Forms\Form( $form_id );
                $form_settings = $form->get_settings();
                $force_pack    = $form->is_enabled_force_pack();
                $fallback_on   = $form->is_enabled_fallback_cost();
                $post_count    = $current_user->subscription()->has_post_count( $form_settings['post_type'] ?? '' );
                if ( $force_pack && $fallback_on && ! is_wp_error( $current_pack ) && ! $post_count ) {
                    $amount = $form->get_subs_fallback_cost();
                } else {
                    $amount = $form->get_pay_per_post_cost();
                }
                $item_number = $post->ID;
                $item_name   = $post->post_title;
                break;
            case 'pack':
                $pack        = wpuf()->subscription->get_purchasable_subscription( $pack_id );

                if ( ! $pack ) {
                    wp_die( esc_html__( 'This subscription pack is not available.', 'wp-user-frontend' ) );
                }

                // Added to develop's copy: a free plan is activated once, from the plans page (Checkout's free pack rules), never through a gateway.
                if ( (float) $pack->meta_value['billing_amount'] <= 0 ) {
                    wp_die( esc_html__( 'This plan is free: choose it from the plans page.', 'wp-user-frontend' ) );
                }

                $custom      = $pack->meta_value;
                $cost        = $pack->meta_value['billing_amount'];
                $amount      = $cost;
                $item_name   = $pack->post_title;
                $item_number = $pack->ID;
                break;
        }
        // Keep the submitted request for the gateways, but never carry the raw payment
        // method with it: only the sanitized gateway name routes the payment, so storing
        // the raw value would let markup survive into the admin transaction list.
        $post_data                        = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce verified at the top of this method; the array is handed to the gateways unchanged, as before.
        $post_data['wpuf_payment_method'] = $gateway;

        $payment_vars = [
            'currency'            => wpuf_get_option( 'currency', 'wpuf_payment' ),
            'price'               => $amount,
            'item_number'         => $item_number,
            'item_name'           => $item_name,
            'type'                => $type,
            'user_info'           => [
                'id'         => $userdata->ID,
                'email'      => $userdata->user_email,
                'first_name' => $userdata->first_name,
                'last_name'  => $userdata->last_name,
            ],
            'date'                => gmdate( 'Y-m-d H:i:s' ),
            'post_data'           => $post_data,
            'custom'              => isset( $custom ) ? $custom : '',
            'wpuf_payment_method' => $gateway,
        ];
        // Changed in develop's copy: the address must be a list of parts, and only the signed-in payer's own address is stored, never a post author's (wpuf-pro#2005).
        if ( isset( $_POST['billing_address'] ) && is_array( $_POST['billing_address'] ) ) {
            $address_fields = array_map( 'sanitize_text_field', wp_unslash( $_POST['billing_address'] ) );
        } else {
            $address_fields = wpuf_get_user_address();
        }
        if ( ! empty( $address_fields ) && is_user_logged_in() && (int) $userdata->ID === get_current_user_id() ) {
            update_user_meta( $userdata->ID, 'wpuf_address_fields', $address_fields );
        }
        /**
         * Filter: wpuf_payment_vars
         *
         * @since 3.1.13
         */
        $payment_vars = apply_filters( 'wpuf_payment_vars', $payment_vars );
        do_action( 'wpuf_gateway_' . $gateway, $payment_vars );
    }

    /**
     * Insert payment info to database
     *
     * @param array   $data           payment data to insert
     * @param int     $transaction_id the transaction id in case of update
     *
     * @global object $wpdb
     */
    public static function insert_payment( $data, $transaction_id = 0, $recurring = false ) {
        global $wpdb;

        $user_id = get_current_user_id();
        //check if it's already there
        $result = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT transaction_id
            FROM ' . $wpdb->prefix . 'wpuf_transaction
            WHERE transaction_id = %s LIMIT 1', $transaction_id
            )
        );

        // Store profile_id separately if it exists (needed for wpuf_payment_received action)
        // but don't insert it into database as the column doesn't exist
        $profile_id = isset( $data['profile_id'] ) ? $data['profile_id'] : null;

        if ( wpuf_get_option( 'show_address', 'wpuf_address_options', false ) && ! empty( $data['user_id'] ) ) {
            $data['payer_address'] = wpuf_get_user_address( $data['user_id'] );
        }
        if ( ! empty( $data['payer_address'] ) ) {
            $data['payer_address'] = maybe_serialize( $data['payer_address'] );
        }

        // Create a copy of data for database insert (without profile_id)
        $db_data = $data;
        if ( isset( $db_data['profile_id'] ) ) {
            unset( $db_data['profile_id'] );
        }

        if ( ! $result ) {
            $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', $db_data );

            do_action( 'wpuf_payment_received', $data, $recurring );
        } else {
            $wpdb->update( $wpdb->prefix . 'wpuf_transaction', $db_data, [ 'transaction_id' => $transaction_id ] );
        }
        //workaround for subscriptions can't be assigned from user profile regression
        if ( ! did_action( 'wpuf_payment_received' ) ) {
            do_action( 'wpuf_payment_received', $data, $recurring );
        }
    }

    /**
     * Send payment received mail
     *
     * @param array $info payment information
     */
    public function payment_notify_admin( $info ) {
        $headers = 'From: ' . get_bloginfo( 'name' ) . ' <' . get_bloginfo( 'admin_email' ) . '>' . "\r\n\\";
        // translators: %s is site title name
        $subject = sprintf( __( '[%s] Payment Received', 'wp-user-frontend' ), get_bloginfo( 'name' ) );
        // translators: %s is site title name
        $msg = sprintf( __( 'New payment received at %s', 'wp-user-frontend' ), get_bloginfo( 'name' ) );
        $receiver = get_bloginfo( 'admin_email' );
        wp_mail( $receiver, $subject, $msg, $headers );
    }

    /**
     * Send payment confirmation mail to user
     *
     * @since 4.1.8
     *
     * @param array $info payment information
     */
    public function payment_notify_user( $info ) {
        // Validate user_id exists and is numeric
        if ( ! isset( $info['user_id'] ) || ! is_numeric( $info['user_id'] ) ) {
            return;
        }

        // Get user data
        $user = get_userdata( $info['user_id'] );

        if ( ! $user ) {
            return;
        }

        // Create a unique key for this notification to prevent duplicates
        $notification_key = 'wpuf_payment_notification_' . $info['user_id'] . '_' . $info['transaction_id'];

        // Check if notification has already been sent for this transaction
        if ( get_transient( $notification_key ) ) {
            return;
        }

        // Set transient to prevent duplicate notifications (expires in 1 hour)
        set_transient( $notification_key, true, HOUR_IN_SECONDS );

        // Check if Pro is available and invoices are enabled
        $enable_invoices = wpuf_get_option( 'enable_invoices', 'wpuf_payment_invoices', 'on' ); // Changed in develop's copy: the setting's default, as the new UI.
        $pro_available = class_exists( 'WeDevs\Wpuf\Pro\Admin\Invoice' );

        if ( $pro_available && wpuf_is_checkbox_or_toggle_on( $enable_invoices ) ) {
            // Pro is available and invoices are enabled - send invoice email only
            $this->wpuf_send_invoice( $info, $user );
        } else {
            // Pro not available or invoices disabled - send normal payment confirmation email
            $payment_type = $this->determine_user_payment_type( $info );
            $subject_msg = $this->get_user_notification_content( $payment_type, $user, $info );

            $subject = $subject_msg['subject'];
            $message = $subject_msg['message'];

            // Set proper headers
            $headers = 'From: ' . get_bloginfo( 'name' ) . ' <' . get_bloginfo( 'admin_email' ) . '>' . "\r\n";
            $headers .= 'Content-Type: text/html; charset=UTF-8' . "\r\n";

            wp_mail( $user->user_email, $subject, $message, $headers );
        }
    }

    /**
     * Determine the payment type for user notification
     *
     * @since 4.1.8
     *
     * @param array $info payment information
     *
     * @return string payment type
     */
    private function determine_user_payment_type( $info ) {
        // Check if it's a trial payment (zero cost)
        if ( isset( $info['cost'] ) && 0 === intval( $info['cost'] ) ) {
            return 'trial';
        }

        // Check if it's a subscription/pack payment
        if ( isset( $info['pack_id'] ) && $info['pack_id'] > 0 ) {
            return 'subscription';
        }

        // Check if it's a post payment
        if ( isset( $info['post_id'] ) && $info['post_id'] > 0 ) {
            return 'post';
        }

        return 'general';
    }

    /**
     * Get notification content for user
     *
     * @since 4.1.8
     *
     * @param string $payment_type type of payment
     * @param \WP_User $user user object
     * @param array $info payment information
     *
     * @return array subject and message
     */
    private function get_user_notification_content( $payment_type, $user, $info ) {
        $site_name = get_bloginfo( 'name' );
        $amount = isset( $info['cost'] ) ? wpuf_format_price( $info['cost'] ) : '';

        switch ( $payment_type ) {
            case 'trial':
                // translators: %s is the site name
                $subject = sprintf( __( '[%s] Your Trial Subscription is Active', 'wp-user-frontend' ), $site_name );
                $message = sprintf(
                    // translators: %1$s is the user display name, %2$s is the site name
                    __( 'Hello %1$s,<br><br>Your trial subscription has been activated successfully at %2$s.<br><br>Thank you!', 'wp-user-frontend' ),
                    $user->display_name,
                    $site_name
                );
                break;

            case 'subscription':
                // translators: %s is the site name
                $subject = sprintf( __( '[%s] Payment Confirmation - Subscription', 'wp-user-frontend' ), $site_name );
                $message = sprintf(
                    // translators: %1$s is the user display name, %2$s is the payment amount, %3$s is the site name
                    __( 'Hello %1$s,<br><br>Thank you for your payment of %2$s for your subscription at %3$s.<br><br>Your subscription is now active.<br><br>Thank you!', 'wp-user-frontend' ),
                    $user->display_name,
                    $amount,
                    $site_name
                );
                break;

            case 'post':
                // translators: %s is the site name
                $subject = sprintf( __( '[%s] Payment Confirmation - Post Submission', 'wp-user-frontend' ), $site_name );
                $message = sprintf(
                    // translators: %1$s is the user display name, %2$s is the payment amount, %3$s is the site name
                    __( 'Hello %1$s,<br><br>Thank you for your payment of %2$s for post submission at %3$s.<br><br>Your post has been submitted successfully.<br><br>Thank you!', 'wp-user-frontend' ),
                    $user->display_name,
                    $amount,
                    $site_name
                );
                break;

            default:
                // translators: %s is the site name
                $subject = sprintf( __( '[%s] Payment Confirmation', 'wp-user-frontend' ), $site_name );
                $message = sprintf(
                    // translators: %1$s is the user display name, %2$s is the payment amount, %3$s is the site name
                    __( 'Hello %1$s,<br><br>Thank you for your payment of %2$s at %3$s.<br><br>Thank you!', 'wp-user-frontend' ),
                    $user->display_name,
                    $amount,
                    $site_name
                );
                break;
        }

        return [
            'subject' => $subject,
            'message' => $message,
        ];
    }

    /**
     * Send invoice if invoices are enabled
     *
     * @since 4.1.8
     *
     * @param array $info payment information
     * @param \WP_User $user user object
     */
    private function wpuf_send_invoice( $info, $user ) {
        // Create a unique key for this invoice to prevent duplicates
        $invoice_key = 'wpuf_invoice_sent_' . $info['user_id'] . '_' . $info['transaction_id'];

        // Check if invoice has already been sent for this transaction
        if ( get_transient( $invoice_key ) ) {
            return;
        }

        try {
            // Generate and send invoice using the Pro Invoice class
            $this->generate_and_send_invoice( $info, $user );

            // Set transient to prevent duplicate invoices (expires in 24 hours)
            set_transient( $invoice_key, true, DAY_IN_SECONDS );
        } catch ( \Exception $e ) {
            return;
        }
    }

    /**
     * Generate and send invoice
     *
     * @since 4.1.8
     *
     * @param array $info payment information
     * @param \WP_User $user user object
     */
    private function generate_and_send_invoice( $info, $user ) {

        $invoicr_path = WP_CONTENT_DIR . '/plugins/wp-user-frontend-pro/lib/invoicr/invoicr.php';

        if ( ! file_exists( $invoicr_path ) ) {
            return;
        }

        require_once $invoicr_path;

        // Get invoice settings
        $inv_logo = wpuf_get_option( 'set_logo', 'wpuf_payment_invoices' );
        $inv_color = wpuf_get_option( 'set_color', 'wpuf_payment_invoices', '#e43522' ); // Changed in develop's copy: 7-digit typo.
        $inv_from_addr = wpuf_get_option( 'set_from_address', 'wpuf_payment_invoices' );
        $inv_from_addr = explode( '<br>', $inv_from_addr );
        $inv_title = wpuf_get_option( 'set_title', 'wpuf_payment_invoices' );
        $inv_para = wpuf_get_option( 'set_paragraph', 'wpuf_payment_invoices' );
        $inv_foot = wpuf_get_option( 'set_footernote', 'wpuf_payment_invoices' );
        $inv_filename = wpuf_get_option( 'set_filename', 'wpuf_payment_invoices', 'invoice' );

        // Prepare invoice data
        $inv_u_id = $info['user_id'];
        $inv_status = ! empty( $info['status'] ) ? $info['status'] : 'completed';
        $inv_subtotal = ! empty( $info['subtotal'] ) ? $info['subtotal'] : $info['cost'];
        $inv_cost = $info['cost'];
        $inv_id = ! empty( $info['transaction_id'] ) ? $info['transaction_id'] : uniqid();
        $inv_date = ! empty( $info['created'] ) ? wp_date( 'Y-m-d', strtotime( $info['created'] ) ) : wp_date( 'Y-m-d' );
        $inv_payment_type = ! empty( $info['payment_type'] ) ? $info['payment_type'] : 'Unknown';

        $currency = wpuf_get_option( 'currency', 'wpuf_payment', 'USD' );

        // Create invoice instance
        $invoice = new \invoicr( 'A4', $currency, 'en' );
        $invoice->setNumberFormat( '.', ',' );

        // Set logo if exists
        if ( $inv_logo && $this->is_invoice_image_exists( $inv_logo ) ) {
            $invoice->setLogo( $inv_logo, 100, 88 );
        }

        // Prepare "To" address
        $inv_to_addr = array();
        $inv_to_addr[] = $user->display_name;
        $inv_to_addr[] = $user->user_email;

        // Get item name based on payment type
        $item_name = $this->get_invoice_item_name( $info );

        // Set invoice details
        $invoice->setColor( $inv_color );
        $invoice->setType( __( 'Invoice', 'wp-user-frontend' ) );
        $invoice->setReference( $inv_id );
        $invoice->setDate( $inv_date );
        $invoice->setFrom( $inv_from_addr );
        $invoice->setTo( $inv_to_addr );
        $invoice->addItem( $item_name, false, $inv_subtotal, '0%', $inv_cost, false, $inv_subtotal );
        $invoice->addTotal( __( 'Subtotal', 'wp-user-frontend' ), $inv_subtotal );
        $invoice->addTotal( __( 'Payment Type', 'wp-user-frontend' ), $inv_payment_type );
        $invoice->addTotal( __( 'Total due', 'wp-user-frontend' ), $inv_cost, true );
        $invoice->addBadge( ucfirst( $inv_status ) );

        if ( $inv_title ) {
            $invoice->addTitle( $inv_title );
        }

        if ( $inv_para ) {
            $invoice->addParagraph( $inv_para );
        }

        if ( $inv_foot ) {
            $invoice->setFooternote( $inv_foot );
        }

        // Create invoice directory
        $inv_dir = WP_CONTENT_DIR . '/uploads/wpuf-invoices/';
        if ( ! file_exists( $inv_dir ) ) {
            wp_mkdir_p( $inv_dir );
        }

        // Generate PDF file. The random part keeps the public file name from being guessed.
        $pdf_name = "{$inv_u_id}_{$inv_filename}_{$inv_id}_" . wp_generate_password( 20, false, false ) . '.pdf';
        $pdf_file = $inv_dir . $pdf_name;
        $invoice->render( $pdf_file, 'F' );

        // Save download link
        $dl_link = content_url() . '/uploads/wpuf-invoices/' . $pdf_name;
        update_user_meta( $inv_u_id, '_invoice_link' . $inv_id, $dl_link );

        // Send invoice via email
        $this->send_invoice_email( $pdf_file, $user->user_email, $info );
    }

    /**
     * Get invoice item name based on payment info
     *
     * @since 4.1.8
     *
     * @param array $info payment information
     *
     * @return string item name
     */
    private function get_invoice_item_name( $info ) {
        if ( isset( $info['post_id'] ) && $info['post_id'] > 0 ) {
            $post = get_post( $info['post_id'] );
            if ( $post ) {
                $item_name = mb_strimwidth( $post->post_title, 0, 40, '...' );
                // translators: %s is the post title
                return sprintf( __( 'Payment for post submission (%s)', 'wp-user-frontend' ), $item_name );
            }
        }

        if ( isset( $info['pack_id'] ) && $info['pack_id'] > 0 ) {
            $pack = get_post( $info['pack_id'] );
            if ( $pack ) {
                // translators: %s is the subscription pack title
                return sprintf( __( 'Subscription: %s', 'wp-user-frontend' ), $pack->post_title );
            }
        }

        return __( 'Payment', 'wp-user-frontend' );
    }

    /**
     * Send invoice via email
     *
     * @since 4.1.8
     *
     * @param string $pdf_file path to PDF file
     * @param string $user_email user email address
     * @param array $data payment data for placeholder replacement
     */
    private function send_invoice_email( $pdf_file, $user_email, $data = array() ) {
        if ( ! file_exists( $pdf_file ) ) {
            return false;
        }

        $subj = wpuf_get_option( 'set_mail_sub', 'wpuf_payment_invoices' );
        $text_body = wpuf_get_option( 'set_mail_body', 'wpuf_payment_invoices' );
        $send_attachment = wpuf_get_option( 'send_attachment', 'wpuf_payment_invoices', 'on' );

        if ( empty( $subj ) ) {
            // translators: %s is the site name
            $subj = sprintf( __( '[%s] Your Payment Invoice', 'wp-user-frontend' ), get_bloginfo( 'name' ) );
        }

        if ( empty( $text_body ) ) {
            $text_body = 'Hi {username},<br><br>Thank you for your recent payment.<br><br>Please find your invoice details below:<br>Invoice ID: {invoice_id}<br>Payment Amount: {payment_amount}<br>Payment Method: {payment_type} ({payment_type_label})<br><br>We appreciate doing business with you!<br><br>Best regards,<br>Admin.';
        }

        // Add payment_type_label for template
        if ( ! empty( $data ) ) {
            $subj = $this->replace_email_placeholders( $subj, $data );
            $text_body = $this->replace_email_placeholders( $text_body, $data );
        }

        // If not HTML, convert newlines to <br>
        if ( strpos( $text_body, '<' ) === false ) {
            $text_body = nl2br( $text_body );
        }

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= 'From: ' . get_bloginfo( 'name' ) . ' <' . get_bloginfo( 'admin_email' ) . ">\r\n";
        $headers .= 'Content-Type: text/html; charset=UTF-8' . "\r\n";

        $attach = ( wpuf_is_checkbox_or_toggle_on( $send_attachment ) ) ? array( $pdf_file ) : array();

        $mail_body = function_exists( 'get_formatted_mail_body' ) ? get_formatted_mail_body( $text_body, $subj ) : $text_body;

        $sent = wp_mail( $user_email, $subj, $mail_body, $headers, $attach );

        return $sent;
    }

    /**
     * Replace email placeholders with actual values
     *
     * @since 4.1.8
     *
     * @param string $content The email content with placeholders
     * @param array $data The payment data
     *
     * @return string The content with placeholders replaced
     */
    private function replace_email_placeholders( $content, $data ) {
        if ( empty( $data ) || empty( $content ) ) {
            return $content;
        }

        // Get user information
        $user_id = isset( $data['user_id'] ) ? $data['user_id'] : 0;
        if ( $user_id ) {
            $user = get_userdata( $user_id );
            $username = $user ? $user->user_login : '';
            $user_email = $user ? $user->user_email : '';
            $display_name = $user ? $user->display_name : '';
        } else {
            $username = isset( $data['payer_first_name'] ) ? $data['payer_first_name'] : '';
            $user_email = isset( $data['payer_email'] ) ? $data['payer_email'] : '';
            $display_name = '';
            if ( isset( $data['payer_first_name'] ) && isset( $data['payer_last_name'] ) ) {
                $display_name = $data['payer_first_name'] . ' ' . $data['payer_last_name'];
            }
        }

        // Get payment information
        $invoice_id = isset( $data['transaction_id'] ) ? $data['transaction_id'] : '';
        $payment_amount = isset( $data['cost'] ) ? wpuf_format_price( $data['cost'] ) : '';
        $payment_type = isset( $data['payment_type'] ) ? $data['payment_type'] : '';

        // Define replacements
        $replacements = [
            '{username}'           => $username,
            '{user_email}'         => $user_email,
            '{display_name}'       => $display_name,
            '{invoice_id}'         => $invoice_id,
            '{payment_amount}'     => $payment_amount,
            '{payment_type}'       => $payment_type,
        ];

        // Replace placeholders
        foreach ( $replacements as $placeholder => $value ) {
            $content = str_replace( $placeholder, $value, $content );
        }

        return $content;
    }

    /**
     * Check if invoice image file exists
     *
     * @since 4.1.8
     *
     * @param string $url The url to the remote image
     *
     * @return bool Whether the remote image exists
     */
    private function is_invoice_image_exists( $url ) {
        if ( empty( $url ) ) {
            return false;
        }

        $response = wp_remote_head( $url );
        return 200 === wp_remote_retrieve_response_code( $response );
    }

    /**
     * Handle the cancel payment
     *
     * @since  2.4.1
     *
     * @return void
     */
    public function handle_cancel_payment() {
        $nonce  = isset( $_POST['wpuf_payment_cancel'] ) ? sanitize_text_field( wp_unslash( $_POST['wpuf_payment_cancel'] ) ) : '';
        $action = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '';
        // Changed in develop's copy: own nonce action and only the owner or an admin may cancel (wpuf-pro#1997).
        if ( ! isset( $_POST['wpuf_payment_cancel_submit'] ) || $action !== 'wpuf_cancel_pay' || ! wp_verify_nonce(
            $nonce,
            'wpuf_cancel_pay'
        ) ) {
            return;
        }
        $owner_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;

        if ( $owner_id && $owner_id !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $gateway = isset( $_POST['gateway'] ) ? sanitize_text_field( wp_unslash( $_POST['gateway'] ) ) : '';
        do_action( "wpuf_cancel_payment_{$gateway}", $_POST );
    }
}
