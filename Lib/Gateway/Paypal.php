<?php

namespace WeDevs\Wpuf\Lib\Gateway;

use WeDevs\Wpuf\Platform\Stores\Stores;

use WeDevs\Wpuf\Frontend\Payment;

/**
 * WP User Frontend PayPal gateway
 *
 * @since 0.8
 * @updated 4.1.5
 */
class Paypal {

    private $test_mode;
    private $webhook_id;
    private $api_version = '2.0';
    private $settings_url;
    private $setup_guide_url;
    private $paypal_icon_url;

    /**
     * The md5 of the webhook body this request verified (handle_webhook_request()), so
     * process_webhook() does not ask PayPal a second time.
     *
     * @var string
     */
    private $verified_input = '';

    public function __construct() {
        $this->test_mode = 'test' === wpuf_get_option( 'paypal_test_mode', 'wpuf_payment' );
        $this->webhook_id = wpuf_get_option( 'paypal_webhook_id', 'wpuf_payment' );

        // Initialize URL properties
        $this->settings_url = admin_url( 'admin.php?page=wpuf-settings#wpuf_payment' );
        $this->setup_guide_url = 'https://wedevs.com/docs/wp-user-frontend-pro/settings/paypal-payement-gateway/';
        $this->paypal_icon_url = WPUF_ASSET_URI . '/images/wpuf_paypal.png';

        // Initialize hooks
        add_action( 'init', [ $this, 'check_paypal_return' ], 20 );
        add_action( 'init', [ $this, 'handle_pending_payment' ] );
        add_action( 'init', [ $this, 'register_webhook_endpoint' ] );
        add_action( 'wpuf_gateway_paypal', [ $this, 'prepare_to_send' ] );
        add_filter( 'wpuf_options_payment', [ $this, 'payment_options' ] );
        add_action( 'wpuf_cancel_payment_paypal', [ $this, 'cancel_subscription' ] );
        add_action( 'wpuf_cancel_subscription_paypal', [ $this, 'cancel_subscription' ] );
        add_action( 'wpuf_superseded_subscription_payment', [ $this, 'cancel_superseded_subscription' ] );
        add_action( 'wpuf_paypal_webhook', [ $this, 'process_webhook' ] );
        add_action( 'template_redirect', [ $this, 'handle_webhook_request' ] );

        // The "WPUF PayPal Integration Enhanced" notice is no longer shown (owner request);
        // paypal_settings_update_notice() stays for extensions that call it.

        // Add CSS for webhook configuration section
        add_action( 'admin_head', [ $this, 'inject_webhook_css' ] );
    }

    /**
     * Inject CSS for webhook configuration
     */
    public function inject_webhook_css() {
        // Only inject on WPUF settings page
        $screen = get_current_screen();
        if ( ! $screen || false === strpos( $screen->base, 'wpuf' ) ) {
            return;
        }
        ?>
        <style>
        .wpuf-paypal-webhook-container {
            padding: 10px 15px 15px 15px !important;
            border: 1px solid #ddd !important;
            background-color: #f9f9f9 !important;
            border-radius: 4px !important;
            box-sizing: border-box !important;
        }
        </style>
        <?php
    }

    /**
     * Display admin notice for PayPal settings update
     */
    public function paypal_settings_update_notice() {
        // Only show to administrators
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Check if notice has been dismissed
        if ( get_option( 'wpuf_paypal_settings_notice_dismissed' ) ) {
            return;
        }

        // Only show in admin area
        if ( ! is_admin() ) {
            return;
        }

        ?>
        <div class="notice notice-info is-dismissible wpuf-paypal-notice" id="wpuf-paypal-settings-notice">
            <div class="wpuf-notice-content" style="display: flex; align-items: center; padding: 10px 0;">
                <div class="wpuf-notice-icon" style="margin-right: 15px;">
                    <img src="<?php echo esc_url( $this->paypal_icon_url ); ?>" alt="PayPal" style="width: 45px; height: 45px;">
                </div>
                <div class="wpuf-notice-message" style="flex: 1;">
                    <h3 style="margin: 0 0 5px 0;"><?php esc_html_e( 'WPUF PayPal Integration Enhanced', 'wp-user-frontend' ); ?></h3>
                    <p style="margin: 0;">
                        <?php
                        echo wp_kses_post(
                            sprintf(
                                /* translators: %s: PayPal setup guide URL */
                                __( "We've enhanced <strong>WPUF's PayPal integration</strong> to be more secure and reliable with webhook support. If you're using PayPal, please follow our %s to update your settings and ensure uninterrupted payments.", 'wp-user-frontend' ),
                                '<a href="' . esc_url( $this->setup_guide_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'PayPal setup guide', 'wp-user-frontend' ) . '</a>'
                            )
                        );
                        ?>
                    </p>
                </div>
                <div class="wpuf-notice-action" style="margin-left: 15px;">
                    <a href="<?php echo esc_url( $this->settings_url ); ?>" class="button button-primary">
                        <?php esc_html_e( 'Update PayPal Settings', 'wp-user-frontend' ); ?>
                    </a>
                </div>
            </div>
        </div>

        <script type="text/javascript">
        jQuery(document).ready(function($) {
            $(document).on('click', '.wpuf-paypal-notice .notice-dismiss', function() {
                <?php echo wpuf_rest_post_js( 'admin/notices/paypal/dismiss' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded JS. ?>.catch(function(error) {
                    console.error('Failed to dismiss notice:', error);
                });
            });
        });
        </script>

        <style>
        .wpuf-paypal-notice {
            border-left-color: #0073aa;
        }
        .wpuf-paypal-notice .wpuf-notice-content {
            padding: 10px 0;
        }
        .wpuf-paypal-notice h3 {
            color: #23282d;
            font-size: 14px;
            font-weight: 600;
        }
        .wpuf-paypal-notice p {
            color: #666;
            font-size: 13px;
            line-height: 1.5;
        }
        .wpuf-paypal-notice a {
            color: #0073aa;
            text-decoration: none;
        }
        .wpuf-paypal-notice a:hover {
            text-decoration: underline;
        }
        .wpuf-paypal-notice strong {
            font-weight: 600;
            color: #23282d;
        }
        </style>
        <?php
    }

    /**
     * Main webhook processor
     */
    public function process_webhook( $raw_input ) {
        try {
            // Set headers for webhook acknowledgment
            header( 'HTTP/1.1 200 OK' );
            header( 'Content-Type: application/json' );

            // Verify webhook signature (once: handle_webhook_request() may have verified this body already).
            if ( ! $this->is_verified_input( $raw_input ) && ! $this->verify_webhook_signature_from_input( $raw_input ) ) {
                wpuf_log_webhook( 'paypal', '', 'failed', 'Signature check failed' );
                http_response_code( 401 );
                echo wp_json_encode(
                    [
						'status'  => 'error',
						'message' => 'Unauthorized',
					]
                );
                exit;
            }

            // Decode the webhook data
            $event = json_decode( $raw_input, true );
            if ( JSON_ERROR_NONE !== json_last_error() ) {
                throw new \Exception( 'Invalid JSON in webhook data' );
            }

            // A signed event is handled once. A recorded event sent again (an old
            // ACTIVATED would re-grant a cancelled pack) is acknowledged and skipped;
            // so is one older than the dedupe window (wpuf-pro#2014).
            $event_key  = 'wpuf_paypal_event_' . md5( isset( $event['id'] ) ? (string) $event['id'] : $raw_input );
            $event_time = isset( $event['create_time'] ) ? strtotime( (string) $event['create_time'] ) : false;

            $event_type = isset( $event['event_type'] ) ? (string) $event['event_type'] : '';
            $reference  = isset( $event['resource']['id'] ) ? (string) $event['resource']['id'] : ( isset( $event['id'] ) ? (string) $event['id'] : '' );

            if ( ( $event_time && $event_time < time() - 30 * DAY_IN_SECONDS ) || ! $this->claim_event( $event_key ) ) {
                wpuf_log_webhook( 'paypal', $event_type, 'ignored', 'Already handled or older than 30 days', $reference );
                echo wp_json_encode(
                    [
                        'status'  => 'success',
                        'message' => 'Webhook already processed',
                    ]
                );

                return;
            }

            switch ( $event['event_type'] ) {
                case 'BILLING.SUBSCRIPTION.CANCELLED':
                    if ( isset( $event['resource'] ) ) {
                        $this->handle_subscription_cancelled( $event['resource'] );
                    }
                    break;

                // A subscription that PayPal expires or suspends is no longer
                // paying. Previously only an explicit CANCELLED event revoked the
                // local pack, so these states left the entitlement active. Revoke
                // it here too; a later ACTIVATED / PAYMENT.SALE.COMPLETED re-grants
                // it if the buyer reactivates.
                case 'BILLING.SUBSCRIPTION.EXPIRED':
                case 'BILLING.SUBSCRIPTION.SUSPENDED':
                    if ( isset( $event['resource'] ) ) {
                        $this->handle_subscription_revoked( $event['resource'], $event['event_type'] );
                    }
                    break;

                case 'BILLING.SUBSCRIPTION.CREATED':
                    if ( isset( $event['resource'] ) ) {
                        $this->handle_subscription_created( $event['resource'] );
                    }
                    break;

                case 'BILLING.SUBSCRIPTION.ACTIVATED':
                    if ( isset( $event['resource'] ) ) {
                        $this->handle_subscription_activated( $event['resource'] );
                    }
                    break;

                case 'PAYMENT.SALE.COMPLETED':
                    if ( isset( $event['resource'] ) ) {
                        $payment = $event['resource'];
                        if ( isset( $payment['billing_agreement_id'] ) ) {
                            $this->process_subscription_payment( $payment );
                        }
                    }
                    break;

                case 'PAYMENT.CAPTURE.COMPLETED':
                    if ( isset( $event['resource'] ) ) {
                        $this->process_payment_capture( $event['resource'] );
                    }
                    break;

                // Refunds made in PayPal (one-time captures and subscription sales).
                case 'PAYMENT.CAPTURE.REFUNDED':
                case 'PAYMENT.SALE.REFUNDED':
                    if ( isset( $event['resource'] ) && is_array( $event['resource'] ) ) {
                        $this->process_refund( $event['resource'], $event['event_type'] );
                    }
                    break;
            }

            wpuf_log_webhook( 'paypal', $event_type, 'processed', '', $reference );

            echo wp_json_encode(
                [
					'status' => 'success',
					'message' => 'Webhook processed successfully',
				]
            );
        } catch ( \Exception $e ) {
            // A failed event is not marked handled, so PayPal's retry runs it again.
            if ( ! empty( $event_key ) ) {
                delete_option( $event_key );
            }

            wpuf_log_webhook( 'paypal', $event_type ?? '', 'failed', $e->getMessage(), $reference ?? '' );

            echo wp_json_encode(
                [
					'status' => 'error',
					'message' => $e->getMessage(),
				]
            );
        }
    }

    /**
     * Claim a webhook event so that only one request handles it
     *
     * INSERT IGNORE on the unique option name is atomic, so two deliveries of one
     * event at the same moment cannot both run it (a transient check and set could).
     * Claims older than the 30-day window are pruned on the way.
     *
     * @since WPUF_SINCE
     *
     * @param string $event_key Option name of the event
     *
     * @return bool True when this request owns the event
     */
    private function claim_event( $event_key ) {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic insert is the point; the options API cannot do it.
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d LIMIT 50", $wpdb->esc_like( 'wpuf_paypal_event_' ) . '%', time() - 30 * DAY_IN_SECONDS ) );
        $claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $event_key, time() ) );
        // phpcs:enable

        return (bool) $claimed;
    }

    /**
     * Process payment capture
     */
    private function process_payment_capture( $payment ) {
        global $wpdb;

        $claimed = false;

        try {
            // Get custom data from custom_id
            if ( ! isset( $payment['custom_id'] ) ) {
                throw new \Exception( 'Missing custom_id in payment' );
            }

            $custom_data = json_decode( $payment['custom_id'], true );
            if ( ! $custom_data ) {
                throw new \Exception( 'Invalid custom data' );
            }

            // An order of another site on a shared PayPal account carries that site's key (wpuf-pro#2011).
            if ( isset( $custom_data['s'] ) && ! hash_equals( $this->site_key(), (string) $custom_data['s'] ) ) {
                wpuf_log( sprintf( 'PayPal capture %s ignored: the order carries another site key (a staging copy of this site should clear the wpuf_paypal_site_key option)', isset( $payment['id'] ) ? $payment['id'] : '' ), 'info' );

                return;
            }

            // Verify payment amount
            // Payment amount verification is handled via breakdown calculation hook
            $payment_amount = number_format( $payment['amount']['value'], 2, '.', '' );

            if ( $payment['amount']['value'] < 0 ) {
                throw new \Exception( 'Invalid payment amount: negative value' );
            }

            // The captured amount must be the amount this site put on the order (prepare_to_send()).
            // shortcut: an order with neither a stored amount nor this site's key (made before 5.0.0) is not compared.
            $order_id = isset( $payment['supplementary_data']['related_ids']['order_id'] ) ? (string) $payment['supplementary_data']['related_ids']['order_id'] : '';
            $stored   = preg_match( '/^[A-Z0-9]+$/', $order_id ) ? get_transient( 'wpuf_paypal_order_amount_' . $order_id ) : false;
            $expected = is_array( $stored ) ? ( isset( $stored['amount'] ) ? $stored['amount'] : false ) : $stored;

            // Without a stored amount (an object cache dropped it), an order that carries this
            // site's key is checked against the amounts this site wrote into it (wpuf-pro#2014).
            if ( false === $expected && isset( $custom_data['s'], $custom_data['subtotal'] ) ) {
                $expected = round( floatval( $custom_data['subtotal'] ) - floatval( $custom_data['discount'] ?? 0 ) + floatval( $custom_data['tax'] ?? 0 ), 2 );
            }

            // The currency must be the order's (stored with its amount), or the site's for
            // an order without one (wpuf-pro#2014).
            $currency          = isset( $payment['amount']['currency_code'] ) ? strtoupper( (string) $payment['amount']['currency_code'] ) : '';
            $expected_currency = is_array( $stored ) && ! empty( $stored['currency'] ) ? $stored['currency'] : wpuf_get_option( 'currency', 'wpuf_payment', 'USD' );

            if ( strtoupper( (string) $expected_currency ) !== $currency ) {
                wpuf_log( sprintf( 'PayPal capture %s refused: currency %s, order currency %s', isset( $payment['id'] ) ? $payment['id'] : '', $currency, $expected_currency ), 'error' );

                throw new \Exception( 'Payment currency does not match the site currency' );
            }

            // Whole-unit currencies (JPY, HUF, TWD) were sent rounded: compare at that precision.
            if ( false !== $expected && $this->is_zero_decimal( $currency ) ) {
                $expected = round( floatval( $expected ) );
            }

            if ( false !== $expected && abs( floatval( $expected ) - floatval( $payment['amount']['value'] ) ) >= 0.01 ) {
                wpuf_log( sprintf( 'PayPal capture %s refused: captured %s, order amount %s', isset( $payment['id'] ) ? $payment['id'] : '', $payment_amount, $expected ), 'error' );

                throw new \Exception( 'Payment amount does not match the order' );
            }

            // The browser return and the webhook both land here and can arrive together:
            // only the request that claims the capture id goes on to record it.
            $claimed = $this->claim_transaction( $payment['id'] );

            if ( ! $claimed ) {
                return;
            }

            // Check if transaction already exists
            $existing = Stores::transactions()->find_by_transaction_id( $payment['id'] );

            if ( $existing ) {
                $this->release_transaction( $payment['id'] );

                return; // Exit if transaction already processed
            }

            // Get user
            $user = get_user_by( 'id', $custom_data['user_id'] );
            if ( ! $user ) {
                throw new \Exception( 'Invalid user' );
            }

            // Extract tax and subtotal from PayPal's breakdown
            // PayPal returns the breakdown we sent during order creation
            $total_amount = floatval( $payment['amount']['value'] );
            $subtotal = $total_amount; // Default to total
            $tax = 0;

            if ( isset( $payment['amount']['breakdown'] ) ) {
                // Extract item_total (subtotal) from breakdown
                if ( isset( $payment['amount']['breakdown']['item_total']['value'] ) ) {
                    $subtotal = floatval( $payment['amount']['breakdown']['item_total']['value'] );
                }

                // Extract tax_total from breakdown
                if ( isset( $payment['amount']['breakdown']['tax_total']['value'] ) ) {
                    $tax = floatval( $payment['amount']['breakdown']['tax_total']['value'] );
                }

                // Validate breakdown: item_total + tax_total should equal total (within rounding)
                $breakdown_total = $subtotal + $tax;
                $difference = abs( $breakdown_total - $total_amount );

                // If breakdown doesn't add up correctly, recalculate from total
                // This handles cases where PayPal returns incorrect breakdown values
                if ( $difference > 0.01 ) {
                    // Breakdown is incorrect, try to fix it
                    // If we have custom_data, use that instead
                    if ( isset( $custom_data['subtotal'] ) && isset( $custom_data['tax'] ) ) {
                        $subtotal = floatval( $custom_data['subtotal'] );
                        $tax = floatval( $custom_data['tax'] );
                        // Recalculate: assume tax is correct, adjust subtotal.
                        // Or if subtotal seems wrong (equals total), calculate from total - tax.
                    } elseif ( abs( $subtotal - $total_amount ) < 0.01 && $tax > 0 ) {
                        // Subtotal equals total, which is wrong - recalculate
                        $subtotal = $total_amount - $tax;
                    } elseif ( $tax > 0 && $subtotal > 0 ) {
                        // Both exist but don't add up - trust the total and recalculate
                        $subtotal = $total_amount - $tax;
                    }
                }
            } elseif ( isset( $custom_data['subtotal'] ) && isset( $custom_data['tax'] ) ) {
                // Fallback: Use custom_id data if breakdown not available
                $subtotal = floatval( $custom_data['subtotal'] );
                $tax = floatval( $custom_data['tax'] );
                // If no breakdown and no custom_data, try to recalculate from subscription pack.
                // This ensures accurate tax calculation based on current settings.
            } elseif ( 'pack' === $custom_data['type'] && ! empty( $custom_data['item_number'] ) ) {
                    /**
                     * Filter: wpuf_recalculate_tax_from_pack
                     *
                     * Allows extensions (like WPUF Pro Tax) to recalculate tax from subscription pack
                     * when PayPal breakdown data is missing or incorrect.
                     *
                     * @since WPUF_PRO_SINCE
                     *
                     * @param false|array $tax_data Array with 'subtotal', 'tax', and 'cost' keys, or false
                     * @param int          $pack_id  Subscription pack ID
                     * @param int          $user_id  User ID
                     * @param float        $total_amount Total amount from PayPal (for validation)
                     * @param string      $payment_type Payment type ('pack' or 'post')
                     *
                     * @return array|false Array with tax breakdown or false if unable to calculate
                     */
                    $recalculated = apply_filters(
                        'wpuf_recalculate_tax_from_pack',
                        false,
                        $custom_data['item_number'],
                        $custom_data['user_id'],
                        $total_amount,
                        $custom_data['type']
                    );

                if ( $recalculated && is_array( $recalculated ) ) {
                    $subtotal = isset( $recalculated['subtotal'] ) ? floatval( $recalculated['subtotal'] ) : $subtotal;
                    $tax = isset( $recalculated['tax'] ) ? floatval( $recalculated['tax'] ) : $tax;
                }
            }

            // Ensure cost is always subtotal + tax (for consistency)
            // Use total_amount as fallback if calculation seems off
            $calculated_cost = $subtotal + $tax;
            $cost = abs( $calculated_cost - $total_amount ) < 0.01 ? $calculated_cost : $total_amount;

            // Create payment record
            $data = [
                'user_id'          => $custom_data['user_id'],
                'status'           => 'completed',
                'subtotal'         => $subtotal,
                'discount'         => ! empty( $custom_data['discount'] ) ? floatval( $custom_data['discount'] ) : 0,
                'coupon_id'        => ! empty( $custom_data['coupon_id'] ) ? absint( $custom_data['coupon_id'] ) : null,
                'tax'              => $tax,
                // Cost is stored before tax (subtotal - discount), like every gateway; tax has its own column.
                'cost'             => round( $cost - $tax, 2 ),
                'post_id'          => ( 'post' === $custom_data['type'] ) ? $custom_data['item_number'] : 0,
                'pack_id'          => ( 'pack' === $custom_data['type'] ) ? $custom_data['item_number'] : 0,
                'payer_first_name' => $user->first_name,
                'payer_last_name'  => $user->last_name,
                'payer_email'      => $user->user_email,
                'payment_type'     => 'paypal',
                'transaction_id'   => $payment['id'],
                'created'          => gmdate( 'Y-m-d H:i:s' ),
            ];

            // Insert payment record
            Payment::insert_payment( $data, $payment['id'], false );

            if ( false !== $expected ) {
                delete_transient( 'wpuf_paypal_order_amount_' . $order_id );
            }

            // Handle coupon if present
            if ( ! empty( $custom_data['coupon_id'] ) ) {
                $this->update_coupon_usage( $custom_data['coupon_id'] );
            }

            $this->release_transaction( $payment['id'] );
        } catch ( \Exception $e ) {
            if ( $claimed ) {
                $this->release_transaction( $payment['id'] );
            }

            throw $e;
        }
    }

    /**
     * Claim a capture id so that only one request records it
     *
     * Two requests (browser return and webhook) can check "recorded?" and insert at the same
     * moment. INSERT IGNORE on the unique option name is atomic; add_option() is not, because it
     * upserts. A claim older than ten minutes belongs to a request that died: one request takes
     * it over with a conditional UPDATE, so a webhook retry still records the payment.
     *
     * @since WPUF_SINCE
     *
     * @param string $transaction_id PayPal capture id
     *
     * @return bool True when this request owns the id
     */
    private function claim_transaction( $transaction_id ) {
        global $wpdb;

        $name = 'wpuf_txn_lock_' . md5( 'paypal' . $transaction_id );
        $now  = time();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic insert/update is the point; the options API cannot do it.
        $claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $now ) )
            || $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value < %d", $now, $name, $now - 10 * MINUTE_IN_SECONDS ) );
        // phpcs:enable

        return (bool) $claimed;
    }

    /**
     * Release a capture id claimed by claim_transaction()
     *
     * @since WPUF_SINCE
     *
     * @param string $transaction_id PayPal capture id
     *
     * @return void
     */
    private function release_transaction( $transaction_id ) {
        delete_option( 'wpuf_txn_lock_' . md5( 'paypal' . $transaction_id ) );
    }

    /**
     * Get payer information
     */
    private function get_payer_info( $payment, $user ) {
        $payer_info = [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->user_email,
        ];

        if ( isset( $payment['payer'] ) ) {
            if ( isset( $payment['payer']['name'] ) ) {
                $name_parts = explode( ' ', $payment['payer']['name'] );
                $payer_info['first_name'] = $name_parts[0];
                $payer_info['last_name'] = count( $name_parts ) > 1 ? implode( ' ', array_slice( $name_parts, 1 ) ) : '';
            }
            if ( isset( $payment['payer']['email_address'] ) ) {
                $payer_info['email'] = $payment['payer']['email_address'];
            }
        }

        return $payer_info;
    }

    /**
     * Handle additional payment features
     */
    private function handle_payment_features( $custom_data, $payment ) {
        // Handle coupon
        if ( ! empty( $custom_data['coupon_id'] ) ) {
            $this->update_coupon_usage( $custom_data['coupon_id'] );
        }
    }


    /**
     * Register webhook endpoint
     */
    public function register_webhook_endpoint() {
        // Add rewrite rule for webhook endpoint
        add_rewrite_rule(
            '^webhook_triggered/?$',
            'index.php?wpuf_paypal_action=webhook_triggered',
            'top'
        );

        // Add query var filter
        add_filter(
            'query_vars', function ( $vars ) {
				$vars[] = 'wpuf_paypal_action';
				return $vars;
			}
        );

        // Flush rewrite rules only once
        if ( ! get_option( 'wpuf_paypal_webhook_flushed' ) ) {
            flush_rewrite_rules();
            update_option( 'wpuf_paypal_webhook_flushed', true );
        }
    }

    /**
     * Handle webhook request
     */
    public function handle_webhook_request() {
        // The saved webhook URL uses a plain `?action=webhook_triggered` query string, which
        // WordPress never exposes as a query var, so read the superglobal as well as the
        // rewritten `wpuf_paypal_action` var. The payload is authenticated below by
        // verify_webhook_signature_from_input(), so no nonce applies to this endpoint.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

        if ( 'webhook_triggered' !== $action ) {
            $action = get_query_var( 'wpuf_paypal_action' );
        }

        if ( 'webhook_triggered' === $action &&
            isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] &&
            isset( $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ) ) {
            $raw_input = file_get_contents( 'php://input' );
            $acknowledged = false;

            try {
                // Log and basic checks
                if ( empty( $raw_input ) ) {
                    throw new \Exception( 'Empty webhook payload' );
                }

                // Verify signature
                if ( ! $this->verify_webhook_signature_from_input( $raw_input ) ) {
                    throw new \Exception( 'Invalid webhook signature' );
                }

                $this->verified_input = md5( $raw_input );

                // Decode and validate
                $webhook_data = json_decode( $raw_input, true );
                if ( JSON_ERROR_NONE !== json_last_error() ) {
                    throw new \Exception( 'Invalid JSON' );
                }
                if ( ! isset( $webhook_data['event_type'] ) ) {
                    throw new \Exception( 'Missing event type' );
                }

                // Log the event type

                // Process the webhook
                $this->process_webhook( $raw_input );

                $acknowledged = true;
            } catch ( \Exception $e ) {
                // Never re-throw here: an uncaught exception would return a 500 HTML page to
                // PayPal instead of the acknowledgement below, and PayPal would keep retrying.
                $data = json_decode( (string) $raw_input, true );
                wpuf_log_webhook( 'paypal', is_array( $data ) && isset( $data['event_type'] ) ? (string) $data['event_type'] : '', 'failed', $e->getMessage(), is_array( $data ) && isset( $data['id'] ) ? (string) $data['id'] : '' );
                if ( defined( 'WPUF_DEBUG' ) && WPUF_DEBUG ) {
                    error_log( 'WPUF Debug: PayPal webhook processing failed: ' . $e->getMessage() );
                }
            }

            // Always acknowledge to PayPal
            http_response_code( 200 );
            echo wp_json_encode( [ 'status' => $acknowledged ? 'ok' : 'error' ] );
            exit;
        }
    }

    /**
     * Whether this request already verified this webhook body
     *
     * @since WPUF_SINCE
     *
     * @param string $raw_input Webhook body
     *
     * @return bool
     */
    private function is_verified_input( $raw_input ) {
        return '' !== $this->verified_input && hash_equals( $this->verified_input, md5( (string) $raw_input ) );
    }

    /**
     * Verify webhook signature from raw input
     */
    private function verify_webhook_signature_from_input( $raw_input ) {
        try {
            // Get all headers, lowercased
            $headers = function_exists( 'getallheaders' ) ?
                array_change_key_case( getallheaders(), CASE_LOWER ) :
                array_change_key_case( $_SERVER, CASE_LOWER );

            // Required PayPal webhook headers
            $required_headers = [
                'paypal-transmission-id',
                'paypal-transmission-time',
                'paypal-transmission-sig',
                'paypal-cert-url',
                'paypal-auth-algo',
            ];

            foreach ( $required_headers as $header ) {
                if ( empty( $headers[ $header ] ) ) {
                    wpuf_log( 'PayPal webhook verification failed: missing required header ' . $header, 'error' );
                    return false;
                }
            }

            $access_token = $this->get_access_token();
            if ( ! $access_token ) {
                wpuf_log( 'PayPal webhook verification failed: could not retrieve access token', 'error' );
                return false;
            }

            $verification_url = $this->test_mode ?
                'https://api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' :
                'https://api-m.paypal.com/v1/notifications/verify-webhook-signature';

            $webhook_id = $this->webhook_id;
            if ( empty( $webhook_id ) ) {
                wpuf_log( 'PayPal webhook verification failed: webhook ID is not configured', 'error' );
                return false;
            }

            $verification_data = [
                'transmission_id'    => $headers['paypal-transmission-id'],
                'transmission_time'  => $headers['paypal-transmission-time'],
                'cert_url'           => $headers['paypal-cert-url'],
                'webhook_id'         => $webhook_id,
                'webhook_event'      => json_decode( $raw_input, false ),
                'transmission_sig'   => $headers['paypal-transmission-sig'],
                'auth_algo'          => $headers['paypal-auth-algo'],
            ];

            $response = wp_remote_post(
                $verification_url, [
					'headers' => [
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $access_token,
					],
					'body'    => wp_json_encode( $verification_data ),
					'timeout' => 30,
				]
            );

            if ( is_wp_error( $response ) ) {
                wpuf_log( 'PayPal webhook verification request failed: ' . $response->get_error_message(), 'error' );
                return false;
            }

            $body = json_decode( wp_remote_retrieve_body( $response ), true );

            $is_verified = isset( $body['verification_status'] ) && $body['verification_status'] === 'SUCCESS';

            if ( ! $is_verified ) {
                $status = isset( $body['verification_status'] ) ? $body['verification_status'] : 'unknown';
                wpuf_log( 'PayPal webhook signature verification failed with status: ' . $status, 'warning' );
            }

            return $is_verified;
        } catch ( \Exception $e ) {
            wpuf_log( 'PayPal webhook verification exception: ' . $e->getMessage(), 'error' );
            return false;
        }
    }

    /**
     * Whether a subscription event belongs to this site (wpuf-pro#2011)
     *
     * Subscriptions carry this site's key in their custom_id. One started before
     * the key existed is taken only when this site knows its subscription id, for
     * the same user.
     *
     * @since WPUF_SINCE
     *
     * @param array  $custom_data     Decoded custom_id
     * @param string $subscription_id PayPal subscription id
     *
     * @return bool
     */
    private function is_event_for_this_site( $custom_data, $subscription_id ) {
        $custom_data = is_array( $custom_data ) ? $custom_data : [];

        if ( isset( $custom_data['s'] ) ) {
            return hash_equals( $this->site_key(), (string) $custom_data['s'] );
        }

        if ( '' === (string) $subscription_id ) {
            return false;
        }

        $pending = get_transient( 'wpuf_paypal_pending_' . $subscription_id );
        $known   = is_array( $pending ) && ! empty( $pending['user_id'] ) ? $pending['user_id'] : $this->get_user_id_by_subscription( $subscription_id );

        return $known && ( ! isset( $custom_data['user_id'] ) || (int) $known === (int) $custom_data['user_id'] );
    }

    /**
     * This site's PayPal key, made once and kept in the `wpuf_paypal_site_key` option
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    private function site_key() {
        $key = (string) get_option( 'wpuf_paypal_site_key', '' );

        if ( '' === $key ) {
            global $wpdb;

            // INSERT IGNORE, not add_option() (it upserts): two first checkouts at once keep one key.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic insert is the point.
            $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('wpuf_paypal_site_key', %s, 'no')", wp_generate_password( 10, false, false ) ) );
            wp_cache_delete( 'wpuf_paypal_site_key', 'options' );
            wp_cache_delete( 'notoptions', 'options' );
            $key = (string) get_option( 'wpuf_paypal_site_key', '' );
        }

        return $key;
    }

    /**
     * The custom_id of a one-time order: its data plus this site's key (wpuf-pro#2011)
     *
     * PayPal takes at most 127 characters; when the key would not fit, the order
     * goes without it and the capture is checked as before (its stored amount).
     *
     * @since WPUF_SINCE
     *
     * @param array $data Order data.
     *
     * @return string JSON
     */
    private function one_time_custom_id( array $data ) {
        $with_key = wp_json_encode( $data + [ 's' => $this->site_key() ] );

        return strlen( (string) $with_key ) <= 127 ? $with_key : wp_json_encode( $data );
    }

    /**
     * Get PayPal access token
     */
    private function get_access_token() {
        $client_id = wpuf_get_option( 'paypal_client_id', 'wpuf_payment' );
        $client_secret = wpuf_get_option( 'paypal_client_secret', 'wpuf_payment' );

        $token_url = $this->test_mode ?
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' :
            'https://api-m.paypal.com/v1/oauth2/token';

        $response = wp_remote_post(
            $token_url, [
				'headers' => [
					'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $client_secret ),
					'Content-Type' => 'application/x-www-form-urlencoded',
				],
				'body' => 'grant_type=client_credentials',
			]
        );

        if ( is_wp_error( $response ) ) {
            throw new \Exception( 'Failed to get access token: ' . esc_html( $response->get_error_message() ) );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        return ! empty( $body['access_token'] ) ? $body['access_token'] : '';
    }

    /**
     * Handle subscription creation
     */
    private function handle_subscription_created( $subscription ) {
        try {
            // Extract custom data
            $custom_data = [];
            if ( isset( $subscription['custom_id'] ) ) {
                $custom_data = json_decode( $subscription['custom_id'], true );
            }

            if ( ! $custom_data || ! isset( $custom_data['user_id'] ) ) {
                throw new \Exception( 'Invalid custom data in subscription' );
            }

            // Another site's subscription on a shared PayPal account (wpuf-pro#2011).
            if ( ! $this->is_event_for_this_site( $custom_data, isset( $subscription['id'] ) ? $subscription['id'] : '' ) ) {
                return;
            }

            // BILLING.SUBSCRIPTION.CREATED only means the merchant created the
            // subscription. Until the buyer approves it, PayPal keeps it in
            // APPROVAL_PENDING with no payment, so an attacker can start checkout,
            // abandon the approval page and still receive this signed event.
            // Granting the pack here handed out the entitlement for free. Only act
            // once PayPal reports the subscription genuinely ACTIVE; every other
            // state waits for ACTIVATED / PAYMENT.SALE.COMPLETED to grant it.
            $paypal_status = isset( $subscription['status'] ) ? strtoupper( $subscription['status'] ) : '';

            if ( 'ACTIVE' !== $paypal_status ) {
                return;
            }

            $user_id = $custom_data['user_id'];
            $subscription_id = $subscription['id']; // This is the PayPal subscription ID
            $trial_period_days = isset( $custom_data['trial_period_days'] ) ? $custom_data['trial_period_days'] : 0;
            $is_trial = $trial_period_days > 0;

            // Check if we're in a trial period
            $is_in_trial = $this->is_subscription_in_trial( $subscription );

            // Get the pack details
            $pack = get_post( $custom_data['item_number'] );
            $pack_meta = array_map(
                function ( $value ) {
					return maybe_unserialize( $value[0] );
				}, get_post_meta( $pack->ID )
            );

            // Get subscription period and interval from pack meta
            $period = isset( $pack_meta['_cycle_period'] ) ? $pack_meta['_cycle_period'] : 'month';
            $interval = isset( $pack_meta['_billing_cycle_number'] ) ? intval( $pack_meta['_billing_cycle_number'] ) : 1;

            // WPUF stores per-post-type quotas under _post_type_name (+ any
            // additional_cpt_options), not _post_types. Reading the wrong key left
            // this empty and fell through to the unlimited (-1) default below, so a
            // limited pack silently became unlimited. Read the real keys, matching
            // User_Subscription::add_pack().
            $pack_post_types = isset( $pack_meta['_post_type_name'] ) && is_array( $pack_meta['_post_type_name'] )
                ? $pack_meta['_post_type_name'] : [];
            $pack_additional_cpt = isset( $pack_meta['additional_cpt_options'] ) && is_array( $pack_meta['additional_cpt_options'] )
                ? $pack_meta['additional_cpt_options'] : [];
            $pack_quota = array_merge( $pack_post_types, $pack_additional_cpt );

            // Create subscription data structure with all necessary meta
            $subscription_data = [
                'pack_id' => $custom_data['item_number'],
                'posts' => $pack_quota,
                'total_feature_item' => isset( $pack_meta['_total_feature_item'] ) ? $pack_meta['_total_feature_item'] : '-1',
                'remove_feature_item' => isset( $pack_meta['_remove_feature_item'] ) ? $pack_meta['_remove_feature_item'] : '-1',
                'status' => 'completed',
                'expire' => isset( $pack_meta['expire'] ) ? $pack_meta['expire'] : '',
                'profile_id' => $subscription_id,
                'recurring' => 'yes',
                'cycle_period' => $period,
                'cycle_number' => $interval,
                'postnum_rollback_on_delete' => isset( $pack_meta['postnum_rollback_on_delete'] ) ? $pack_meta['postnum_rollback_on_delete'] : '',
                '_enable_post_expiration' => isset( $pack_meta['_enable_post_expiration'] ) ? $pack_meta['_enable_post_expiration'] : 'no',
                '_post_expiration_time' => isset( $pack_meta['_post_expiration_time'] ) ? $pack_meta['_post_expiration_time'] : '',
                '_expired_post_status' => isset( $pack_meta['_expired_post_status'] ) ? $pack_meta['_expired_post_status'] : 'publish',
                '_enable_mail_after_expired' => isset( $pack_meta['_enable_mail_after_expired'] ) ? $pack_meta['_enable_mail_after_expired'] : 'no',
                '_post_expiration_message' => isset( $pack_meta['_post_expiration_message'] ) ? $pack_meta['_post_expiration_message'] : '',
                'subscription_id' => $subscription_id,
                'trial' => $is_trial ? 'yes' : 'no',
                'created' => gmdate( 'Y-m-d H:i:s' ),
            ];

            // If posts meta is empty, set default values
            if ( empty( $subscription_data['posts'] ) ) {
                $subscription_data['posts'] = [
                    'post' => '-1',
                    'page' => '-1',
                    'user_request' => '-1',
                    'wp_block' => '-1',
                    'wp_template' => '-1',
                    'wp_template_part' => '-1',
                    'wp_global_styles' => '-1',
                    'wp_navigation' => '-1',
                    'wp_font_family' => '-1',
                    'wp_font_face' => '-1',
                ];
            }

            // Update user meta with complete subscription data
            Stores::user_packs()->write( $user_id, $subscription_data );

            // Create a trial payment record if this is a trial
            if ( $is_in_trial ) {
                $this->create_trial_payment_record( $user_id, $custom_data['item_number'], $subscription_id );
            }
        } catch ( \Exception $e ) {
            throw $e;
        }
    }

    /**
     * Check whether a PayPal subscription resource is inside its trial cycle
     *
     * @since 4.3.12
     *
     * @param array $subscription PayPal subscription resource.
     *
     * @return bool
     */
    private function is_subscription_in_trial( $subscription ) {
        if ( empty( $subscription['billing_info']['cycle_executions'] ) || ! is_array( $subscription['billing_info']['cycle_executions'] ) ) {
            return false;
        }

        foreach ( $subscription['billing_info']['cycle_executions'] as $cycle ) {
            if ( ! isset( $cycle['tenure_type'], $cycle['cycles_completed'], $cycle['cycles_remaining'] ) ) {
                continue;
            }

            if ( 'TRIAL' === $cycle['tenure_type'] && $cycle['cycles_completed'] < $cycle['cycles_remaining'] ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Create a trial payment record with zero cost
     */
    private function create_trial_payment_record( $user_id, $pack_id, $subscription_id ) {
        $user = get_user_by( 'id', $user_id );

        if ( ! $user ) {
            return;
        }

        // The buyer approved the subscription: the trial is used now (wpuf-pro#2014).
        if ( ! get_user_meta( $user_id, '_wpuf_used_trial', true ) ) {
            update_user_meta( $user_id, '_wpuf_used_trial', 'yes' );
        }

        // Create payment data with zero cost for trial
        $payment_data = [
            'user_id' => $user_id,
            'status' => 'completed',
            'tax' => 0,         // the payment record structure in the database expects a tax field
            'subtotal' => 0,
            'cost' => 0,
            'post_id' => 0,
            'pack_id' => $pack_id,
            'payer_first_name' => $user->first_name,
            'payer_last_name' => $user->last_name,
            'payer_email' => $user->user_email,
            'payment_type' => 'PayPal',
            'transaction_id' => $subscription_id . '_trial',
            'profile_id' => $subscription_id,
            'created' => gmdate( 'Y-m-d H:i:s' ),
        ];

        Payment::insert_payment( $payment_data, $subscription_id . '_trial', true );
    }

    /**
     * Handle subscription cancellation
     */
    public function cancel_subscription( $data ) {
        try {
            global $wpdb;
            // Extract user_id from the input
            $user_id = null;

            // Get user ID from form data or current user
            if ( isset( $data['user_id'] ) ) {
                $user_id = $data['user_id'];
            } else {
                $user_id = get_current_user_id();
            }

            if ( ! $user_id || ! is_numeric( $user_id ) ) {
                throw new \Exception( 'Invalid user ID provided for cancellation' );
            }

            $subscription = Stores::user_packs()->read( $user_id );
            $subscription_id = Stores::user_packs()->paypal_subscription_id( $user_id );

            // If we have a profile ID and subscription is recurring
            // No pack left (or an old string value) means nothing recurring to cancel, not a TypeError.
            if ( ! empty( $subscription_id ) && is_array( $subscription ) && isset( $subscription['recurring'] ) && wpuf_is_checkbox_or_toggle_on( $subscription['recurring'] ) ) {
                try {
                    // Get access token
                    $access_token = $this->get_access_token();

                    // Cancel this buyer's subscription only. The billing plan is shared by every
                    // buyer of the pack, so deactivating it would stop the other subscribers too.
                    $cancel_url = ( $this->test_mode ?
                        'https://api-m.sandbox.paypal.com' :
                        'https://api-m.paypal.com' ) . '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) . '/cancel';

                    $response = wp_remote_post(
                        $cancel_url, [
							'headers' => [
								'Authorization' => 'Bearer ' . $access_token,
								'Content-Type' => 'application/json',
								'Prefer' => 'return=representation',
							],
							'body' => wp_json_encode(
                                [
									'reason' => 'Customer requested cancellation',
                                ]
                            ),
						]
                    );

                    if ( is_wp_error( $response ) ) {
                        throw new \Exception( 'Failed to cancel subscription in PayPal: ' . $response->get_error_message() );
                    }

                    $response_code = wp_remote_retrieve_response_code( $response );
                    $response_body = wp_remote_retrieve_body( $response );

                    if ( $response_code !== 204 ) {
                        throw new \Exception( 'Unexpected response from PayPal: ' . $response_body );
                    }
                } catch ( \Exception $e ) {
                    throw new \Exception( 'PayPal cancellation failed: ' . $e->getMessage() );
                }
            }

            // Update local subscription status regardless of PayPal API result
            $updated_subscription = [
                'profile_id' => $subscription_id,
                'status' => 'cancel',
                'updated' => gmdate( 'Y-m-d H:i:s' ),
            ];

            Stores::user_packs()->write( $user_id, $updated_subscription );
            update_user_meta( $user_id, '_wpuf_paypal_subscription_status', 'cancel' );

            // Update subscriber table
            $update_result = $wpdb->update(
                $wpdb->prefix . 'wpuf_subscribers',
                [
                    'subscribtion_status' => 'cancel',
                    'expire' => gmdate( 'd-m-Y' ),
                ],
                [
                    'user_id' => $user_id,
                    'gateway' => 'paypal',
                ],
                [ '%s', '%s' ],
                [ '%d', '%s' ]
            );

            return true;
        } catch ( \Exception $e ) {
            throw $e;
        }
    }

    /**
     * Handle subscription payment
     */
    private function process_subscription_payment( $payment ) {
        global $wpdb;

        try {
            // Get transaction ID - could be in different locations based on event type
            $transaction_id = isset( $payment['id'] ) ? $payment['id'] : '';

            // Get subscription ID
            $subscription_id = isset( $payment['billing_agreement_id'] ) ? $payment['billing_agreement_id'] : '';

            // If no subscription ID or transaction ID, exit
            if ( empty( $subscription_id ) || empty( $transaction_id ) ) {
                wpuf_log( 'PayPal subscription payment skipped: missing subscription_id or transaction_id', 'warning' );
                return;
            }

            // Check if transaction already exists
            $existing = Stores::transactions()->find_by_transaction_id( $transaction_id );

            if ( $existing ) {
                // Even if transaction exists, clean up any transients
                $this->clean_up_transients( $subscription_id );
                return; // Exit if transaction already processed
            }

            // Get payment amount
            $amount = 0;
            if ( isset( $payment['amount']['total'] ) ) {
                $amount = $payment['amount']['total'];
            } elseif ( isset( $payment['amount']['value'] ) ) {
                $amount = $payment['amount']['value'];
            }

            // Get currency
            $currency = '';
            if ( isset( $payment['amount']['currency'] ) ) {
                $currency = $payment['amount']['currency'];
            } elseif ( isset( $payment['amount']['currency_code'] ) ) {
                $currency = $payment['amount']['currency_code'];
            }

            // Initialize custom data
            $custom_data = [];

            // Get custom data
            if ( isset( $payment['custom'] ) ) {
                $custom_data = json_decode( $payment['custom'], true );
            } elseif ( isset( $payment['custom_id'] ) ) {
                $custom_data = json_decode( $payment['custom_id'], true );
            }

            // If JSON decode failed, initialize as empty array
            if ( ! is_array( $custom_data ) ) {
                $custom_data = [];
            }

            // Another site's subscription on a shared PayPal account (wpuf-pro#2011).
            if ( ! $this->is_event_for_this_site( $custom_data, $subscription_id ) ) {
                return;
            }

            // Check for pending subscription in transient
            $pending_subscription = get_transient( 'wpuf_paypal_pending_' . $subscription_id );
            $user_id = null;
            $pack_id = 0;

            // If we have pending subscription data, use it
            if ( $pending_subscription && isset( $pending_subscription['user_id'] ) ) {
                $user_id = $pending_subscription['user_id'];

                if ( isset( $pending_subscription['pack_id'] ) ) {
                    $pack_id = $pending_subscription['pack_id'];
                }
            } else {
                // Get user ID from subscription if not found in transient
                $user_id = $this->get_user_id_by_subscription( $subscription_id );
            }

            // Try to get user ID from custom data if still not found
            if ( ! $user_id && isset( $custom_data['user_id'] ) ) {
                $user_id = $custom_data['user_id'];
            }

            if ( ! $user_id ) {
                wpuf_log( 'PayPal subscription payment failed: could not resolve user for subscription ' . $subscription_id, 'error' );
                // Clean up any transients even if user not found
                $this->clean_up_transients( $subscription_id );
                return;
            }

            // Get user data
            $user = get_user_by( 'id', $user_id );
            if ( ! $user ) {
                wpuf_log( 'PayPal subscription payment failed: user ID ' . $user_id . ' does not exist for subscription ' . $subscription_id, 'error' );
                $this->clean_up_transients( $subscription_id );
                return;
            }

            // If pack ID not found in transient, try to get it from custom data or meta
            if ( 0 === $pack_id ) {
                if ( isset( $custom_data['item_number'] ) && isset( $custom_data['type'] ) && $custom_data['type'] === 'pack' ) {
                    $pack_id = $custom_data['item_number'];
                } else {
                    // Try to get pack ID from user meta
                    $pack_id = $this->get_pack_id_by_subscription( $user_id, $subscription_id );
                }
            }

            // Check if a subscriber record already exists for this subscription
            $existing_subscriber = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}wpuf_subscribers
                WHERE user_id = %d AND transaction_id = %s",
                    $user_id, $subscription_id
                )
            );

            // If no subscriber record exists yet and we have all the data, create one
            if ( ! $existing_subscriber && $pack_id > 0 ) {
                // Update user subscription status in WordPress - this should be the only record
                wpuf_get_user( $user_id )->subscription()->add_pack( $pack_id, $subscription_id, true, 'recurring' );
                update_user_meta( $user_id, '_wpuf_paypal_subscription_status', 'completed' );
            }

            // Extract tax and subtotal from PayPal's breakdown if available
            // For subscription payments, PayPal may include breakdown
            $total_amount = floatval( $amount );
            $subtotal = $total_amount; // Default to total amount
            $tax = 0;

            if ( isset( $payment['amount']['breakdown'] ) ) {
                // Extract item_total (subtotal) from breakdown
                if ( isset( $payment['amount']['breakdown']['item_total']['value'] ) ) {
                    $subtotal = floatval( $payment['amount']['breakdown']['item_total']['value'] );
                }

                // Extract tax_total from breakdown
                if ( isset( $payment['amount']['breakdown']['tax_total']['value'] ) ) {
                    $tax = floatval( $payment['amount']['breakdown']['tax_total']['value'] );
                }

                // Validate breakdown: item_total + tax_total should equal total (within rounding)
                $breakdown_total = $subtotal + $tax;
                $difference = abs( $breakdown_total - $total_amount );

                // If breakdown doesn't add up correctly, recalculate from total
                // This handles cases where PayPal returns incorrect breakdown values
                if ( $difference > 0.01 ) {
                    // Breakdown is incorrect, try to fix it
                    // If we have custom_data, use that instead
                    if ( isset( $custom_data['subtotal'] ) && isset( $custom_data['tax'] ) ) {
                        $subtotal = floatval( $custom_data['subtotal'] );
                        $tax = floatval( $custom_data['tax'] );
                        // Recalculate: assume tax is correct, adjust subtotal.
                        // Or if subtotal seems wrong (equals total), calculate from total - tax.
                    } elseif ( abs( $subtotal - $total_amount ) < 0.01 && $tax > 0 ) {
                        // Subtotal equals total, which is wrong - recalculate
                        $subtotal = $total_amount - $tax;
                    } elseif ( $tax > 0 && $subtotal > 0 ) {
                        // Both exist but don't add up - trust the total and recalculate
                        $subtotal = $total_amount - $tax;
                    }
                }
            } elseif ( isset( $custom_data['subtotal'] ) && isset( $custom_data['tax'] ) ) {
                // Fallback: Use custom_id data if breakdown not available
                $subtotal = floatval( $custom_data['subtotal'] );
                $tax = floatval( $custom_data['tax'] );
                // Fallback: Try to recalculate from subscription pack.
                // This ensures accurate tax calculation based on current settings.
            } elseif ( $pack_id > 0 ) {
                    /**
                     * Filter: wpuf_recalculate_tax_from_pack
                     *
                     * Allows extensions (like WPUF Pro Tax) to recalculate tax from subscription pack
                     * when PayPal breakdown data is missing or incorrect.
                     *
                     * @since WPUF_PRO_SINCE
                     *
                     * @param false|array $tax_data Array with 'subtotal', 'tax', and 'cost' keys, or false
                     * @param int          $pack_id  Subscription pack ID
                     * @param int          $user_id  User ID
                     * @param float        $total_amount Total amount from PayPal (for validation)
                     * @param string      $payment_type Payment type ('pack' or 'post')
                     *
                     * @return array|false Array with tax breakdown or false if unable to calculate
                     */
                    $recalculated = apply_filters(
                        'wpuf_recalculate_tax_from_pack',
                        false,
                        $pack_id,
                        $user_id,
                        $total_amount,
                        'pack'
                    );

                if ( $recalculated && is_array( $recalculated ) ) {
                    $subtotal = isset( $recalculated['subtotal'] ) ? floatval( $recalculated['subtotal'] ) : $subtotal;
                    $tax = isset( $recalculated['tax'] ) ? floatval( $recalculated['tax'] ) : $tax;
                } else {
                    // If recalculation failed, try subscription plan tax percentage
                    $tax_percentage = $this->get_subscription_tax_percentage( $subscription_id );
                    if ( $tax_percentage > 0 ) {
                        // Reverse calculate: subtotal = total / (1 + tax_percentage/100)
                        $subtotal = $total_amount / ( 1 + ( $tax_percentage / 100 ) );
                        $tax = $total_amount - $subtotal;
                    }
                }
            } else {
                // If no pack_id, try subscription plan tax percentage
                $tax_percentage = $this->get_subscription_tax_percentage( $subscription_id );
                if ( $tax_percentage > 0 ) {
                    // Reverse calculate: subtotal = total / (1 + tax_percentage/100)
                    $subtotal = $total_amount / ( 1 + ( $tax_percentage / 100 ) );
                    $tax = $total_amount - $subtotal;
                }
            }

            // Ensure cost is always subtotal + tax (for consistency)
            // Use total_amount as fallback if calculation seems off
            $calculated_cost = $subtotal + $tax;
            $cost = abs( $calculated_cost - $total_amount ) < 0.01 ? $calculated_cost : $total_amount;

            // Prepare payment data
            $data = [
                'user_id'           => $user_id,
                'status'            => 'completed',
                'subtotal'          => $subtotal,
                'profile_id'        => $subscription_id,
                'tax'               => $tax,
                // Cost is stored before tax, like every gateway; tax has its own column.
                'cost'              => round( $cost - $tax, 2 ),
                'post_id'           => 0,
                'pack_id'           => $pack_id,
                'payer_first_name'  => $user->first_name,
                'payer_last_name'   => $user->last_name,
                'payer_email'       => $user->user_email,
                'payment_type'      => 'paypal',
                'transaction_id'    => $transaction_id,
                'created'           => gmdate( 'Y-m-d H:i:s' ),
            ];

            // Add custom meta information if available
            if ( isset( $payment['time'] ) ) {
                $data['created'] = gmdate( 'Y-m-d H:i:s', strtotime( $payment['time'] ) );
            }

            // Insert payment record
            Payment::insert_payment( $data, $transaction_id, true );

            // Final cleanup of any transients after successful processing
            $this->clean_up_transients( $subscription_id );
        } catch ( \Exception $e ) {
            // Even in case of error, try to clean up transients
            if ( isset( $subscription_id ) ) {
                $this->clean_up_transients( $subscription_id );
            }
        }
    }

    /**
     * Clean up all transients related to a subscription
     */
    private function clean_up_transients( $subscription_id ) {
        // Delete the specific transient
        delete_transient( 'wpuf_paypal_pending_' . $subscription_id );
    }

    /**
     * Get pack ID by subscription ID
     */
    private function get_pack_id_by_subscription( $user_id, $subscription_id ) {
        global $wpdb;

        // First try to get from subscribers table
        $pack_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT subscribtion_id FROM {$wpdb->prefix}wpuf_subscribers
            WHERE user_id = %d AND transaction_id = %s",
                $user_id, $subscription_id
            )
        );

        if ( $pack_id ) {
            return $pack_id;
        }

        // Then try to get from user meta
        $subscription = Stores::user_packs()->read( $user_id );
        if ( $subscription && isset( $subscription['pack_id'] ) ) {
            return $subscription['pack_id'];
        }

        return 0;
    }

    /**
     * Update payment options
     */
    public function payment_options( $options ) {
        // Existing options
        $options[] = [
            'name'  => 'paypal_email',
            'label' => __( 'PayPal Email', 'wp-user-frontend' ),
        ];

        $options[] = [
            'name'    => 'gate_instruct_paypal',
            'label'   => __( 'PayPal Instruction', 'wp-user-frontend' ),
            'type'    => 'wysiwyg',
            'default' => "Pay via PayPal. You can pay with your credit card if you don't have a PayPal account",
        ];

        // New REST API options
        $options[] = [
            'name' => 'paypal_client_id',
            'label' => __( 'PayPal Client ID', 'wp-user-frontend' ),
            'desc' => __( 'Enter your PayPal Client ID from your PayPal developer dashboard.', 'wp-user-frontend' ),
        ];

        $options[] = [
            'name' => 'paypal_client_secret',
            'label' => __( 'PayPal Client Secret', 'wp-user-frontend' ),
            'desc' => __( 'Enter your PayPal Client Secret from your PayPal developer dashboard.', 'wp-user-frontend' ),
        ];

        // Webhook URL field (read-only, auto-generated)
        $webhook_url = home_url( '/?action=webhook_triggered' );
        $options[] = [
            'name' => 'paypal_webhook_url',
            'label' => __( 'PayPal Webhook URL', 'wp-user-frontend' ),
            'type' => 'text',
            'default' => $webhook_url,
            'attr' => 'disabled',
            'readonly' => true,
            'desc' => sprintf(
                /* translators: %s: webhook URL */
                __( 'Copy this URL and add it to your PayPal webhook configuration in your PayPal developer dashboard. This URL is: <code>%s</code>. Include the payment refunded events (Payment capture refunded, Payment sale refunded) so refunds show on the Transactions screen.', 'wp-user-frontend' ),
                esc_html( $webhook_url )
            ),
            'css' => 'background-color: #f9f9f9; color: #666;',
        ];

        $options[] = [
            'name' => 'paypal_webhook_id',
            'label' => __( 'PayPal Webhook ID', 'wp-user-frontend' ),
            'desc' => sprintf(
                /* translators: %1$s: live dashboard link, %2$s: sandbox dashboard link */
                __( 'Enter the Webhook ID provided by PayPal after creating the webhook. This is required for webhook verification. Find your webhook ID in your <a href="%1$s" target="_blank" rel="noopener noreferrer">PayPal dashboard</a>', 'wp-user-frontend' ),
                'https://developer.paypal.com/'
            ),
        ];

        // Legacy API options (keep for backward compatibility)
        $options[] = [
            'name'  => 'paypal_api_username',
            'label' => __( 'PayPal API username', 'wp-user-frontend' ),
            'desc' => sprintf(
                /* translators: %1$s: live dashboard link, %2$s: sandbox dashboard link */
                __( '(Legacy) <a href="%1$s" target="_blank" rel="noopener noreferrer">PayPal API username</a> for older integrations.', 'wp-user-frontend' ),
                'https://developer.paypal.com/'
            ),
        ];
        $options[] = [
            'name'  => 'paypal_api_password',
            'label' => __( 'PayPal API password', 'wp-user-frontend' ),
            'desc' => __( '(Legacy) PayPal API password for older integrations.', 'wp-user-frontend' ),
        ];
        $options[] = [
            'name'  => 'paypal_api_signature',
            'label' => __( 'PayPal API signature', 'wp-user-frontend' ),
            'desc' => __( '(Legacy) PayPal API signature for older integrations.', 'wp-user-frontend' ),
        ];

        // Replace sandbox mode checkbox with test mode radio button
        $options[] = [
            'name' => 'paypal_test_mode',
            'label' => __( 'PayPal Mode', 'wp-user-frontend' ),
            'type' => 'radio',
            'default' => 'live',
            'options' => [
                'live' => __( 'Live Mode', 'wp-user-frontend' ),
                'test' => __( 'Test Mode (Sandbox)', 'wp-user-frontend' ),
            ],
            'desc' => __( 'Choose whether to process real payments or test payments. Test mode uses PayPal Sandbox environment. Make sure to configure separate webhook URLs for each environment.', 'wp-user-frontend' ),
        ];

        // Add error page setting
        $options[] = [
            'name' => 'paypal_error_page',
            'label' => __( 'Payment Error Page', 'wp-user-frontend' ),
            'type' => 'select',
            'options' => $this->get_pages_dropdown(),
            'desc' => __( 'Select the page where users will be redirected when payment errors occur. If not set, users will be redirected to home page with error message.', 'wp-user-frontend' ),
        ];

        // Add webhook events information
        $options[] = [
            'name' => 'paypal_webhook_events_info',
            'label' => '', // Empty label since we have both headings in the description
            'type' => 'html',
            'desc' => $this->get_webhook_events_notice(),
        ];

        return $options;
    }

    /**
     * Get pages dropdown for settings
     */
    private function get_pages_dropdown() {
        $pages = get_pages();
        $options = [ '' => __( 'Select a page', 'wp-user-frontend' ) ];

        foreach ( $pages as $page ) {
            $options[ $page->ID ] = $page->post_title;
        }

        return $options;
    }

    /**
     * Get error page URL
     */
    private function get_error_page_url( $error_message = '' ) {
        $error_page_id = wpuf_get_option( 'paypal_error_page', 'wpuf_payment' );

        if ( ! empty( $error_page_id ) && is_numeric( $error_page_id ) ) {
            $error_url = get_permalink( $error_page_id );
            if ( ! empty( $error_message ) ) {
                $error_url = add_query_arg( 'wpuf_paypal_error', rawurlencode( $error_message ), $error_url );
            }
            return $error_url;
        }

        // Fallback to home URL with error parameter
        if ( ! empty( $error_message ) ) {
            return home_url( '/?wpuf_paypal_error=' . rawurlencode( $error_message ) );
        }

        return home_url();
    }

    /**
     * Get webhook events notice HTML
     */
    private function get_webhook_events_notice() {
        ob_start();
        ?>
        <div class="wpuf-paypal-webhook-container">
            <p><?php esc_html_e( 'Setup Guide:', 'wp-user-frontend' ); ?>
            <a href="<?php echo esc_url( $this->setup_guide_url ); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Follow our PayPal integration guide', 'wp-user-frontend' ); ?>
            </a>
            <?php esc_html_e( 'for step-by-step webhook configuration instructions.', 'wp-user-frontend' ); ?></p>
        </div>

        <?php
        return ob_get_clean();
    }

    public function subscription_cancel( $user_id ) {
        try {
            $this->cancel_subscription( [ 'user_id' => $user_id ] );
        } catch ( \Exception $e ) {
            // Update local meta even if PayPal API call fails
            $sub_meta = 'cancel';
            wpuf_get_user( $user_id )->subscription()->update_meta( $sub_meta );
        }
    }

    /**
     * Get PayPal allowed redirect hosts
     *
     * @return array Array of PayPal domains
     */
    private function get_paypal_allowed_hosts() {
        return [
            'www.paypal.com',
            'paypal.com',
            'www.sandbox.paypal.com',
            'sandbox.paypal.com',
        ];
    }

    /**
     * Update coupon usage count
     *
     * @param int $coupon_id
     */
    private function update_coupon_usage( $coupon_id ) {
        if ( empty( $coupon_id ) ) {
            return;
        }

        Stores::transactions()->record_coupon_use( $coupon_id );
    }



    /**
     * Prepare and send payment to PayPal
     *
     * @param array $data Payment data
     */
    public function prepare_to_send( $data ) {
        try {
            $user_id = $data['user_info']['id'];
            $return_url = add_query_arg(
                [
					'action' => 'wpuf_paypal_success',
					'type' => $data['type'],
					'item_number' => $data['item_number'],
					'wpuf_payment_method' => 'paypal',
					'_wpnonce' => wp_create_nonce( 'wpuf_paypal_return' ),
                ], wpuf_payment_success_page(
                    [
						'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
						'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
						'wpuf_payment_method' => 'paypal',
					]
                )
            );

            $cancel_url = $return_url;

            $billing_amount = empty( $data['price'] ) ? 0 : $data['price'];

            // Check if pricing fields payment is enabled and update price accordingly
            $post_id = isset( $data['item_number'] ) && $data['type'] === 'post' ? $data['item_number'] : 0;
            if ( $post_id && $data['type'] === 'post' ) {
                $form_id = Stores::submissions()->form_id( $post_id );
                if ( $form_id ) {
                    $form_settings = wpuf_get_form_settings( $form_id );
                    $pricing_enabled = isset( $form_settings['enable_pricing_payment'] ) && wpuf_is_checkbox_or_toggle_on( $form_settings['enable_pricing_payment'] );
                    if ( $pricing_enabled ) {
                        $pricing_cost = get_post_meta( $post_id, '_wpuf_pricing_field_cost', true );
                        if ( $pricing_cost && is_numeric( $pricing_cost ) ) {
                            $billing_amount = floatval( $pricing_cost );
                        }
                    }
                }
            }

            // Handle coupon if present. Coupons are a Pro feature, so only run when Pro is
            // available to avoid a fatal on wpuf_pro() in free-only installs.
            $coupon_discount = 0;
            if ( wpuf_is_pro_active() && function_exists( 'wpuf_pro' ) && wpuf_pro() && ! empty( wpuf_pro()->coupon ) &&
                isset( $_POST['coupon_id'] ) && ! empty( $_POST['coupon_id'] ) &&
                isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'wpuf_payment_gateway' ) &&
                is_numeric( sanitize_text_field( wp_unslash( $_POST['coupon_id'] ) ) ) ) {
                $coupon_id       = absint( sanitize_text_field( wp_unslash( $_POST['coupon_id'] ) ) );
                $original_amount = floatval( $billing_amount );
                $discounted      = wpuf_pro()->coupon->discount( $billing_amount, $coupon_id, $data['item_number'] );
                // discount() formats the price for the site (space before or after, comma decimals): make it a plain number.
                $discounted = str_replace( [ '&nbsp;', "\xC2\xA0", ' ', wpuf_get_price_decimal_separator() ], [ '', '', '', '.' ], (string) $discounted );

                // A refused coupon returns a message instead of an amount: keep the full price and drop the coupon.
                if ( is_numeric( $discounted ) ) {
                    $billing_amount  = $discounted;
                    $coupon_discount = $original_amount - floatval( $billing_amount );
                } else {
                    $coupon_id = '';
                }
            } else {
                $coupon_id = '';
            }

            // Build standardized payment data structure
            $payment_data = [
                'amount'   => $billing_amount,  // Base amount before modifications
                'currency' => $data['currency'],
                'type'     => $data['type'],
                'item_number' => $data['item_number'],
                'item_name'   => $data['item_name'],
                'user_id'  => $user_id,
                'post_id'  => $post_id,
                'coupon_id' => $coupon_id,
                'custom'   => isset( $data['custom'] ) ? $data['custom'] : [],
            ];

            /**
             * Filter: wpuf_payment_data_before_gateway
             *
             * Allows extensions to modify payment data before sending to gateway.
             * Extensions can add breakdown items (tax, fees, discounts) and calculate total.
             *
             * Expected structure after modifications:
             * [
             *     'amount' => 100.00,           // Original amount
             *     'total' => 110.00,            // Final amount (set by extensions)
             *     'currency' => 'USD',
             *     'breakdown' => [              // Optional: detailed breakdown
             *         'item_total' => 100.00,
             *         'tax_total' => 10.00,
             *         'discount' => 0.00,
             *         // Extensions can add more
             *     ],
             *     'metadata' => [...],          // Optional: additional data
             * ]
             *
             * @param array $payment_data Standardized payment data structure
             * @param array $original_data Original payment data from form submission
             *
             * @return array Modified payment data with 'total' set
             *
             * @since WPUF_PRO_SINCE
             */
            $payment_data = apply_filters( 'wpuf_payment_data_before_gateway', $payment_data, $data );

            // Get final amount (use 'total' if set by extensions, otherwise use 'amount')
            $billing_amount = isset( $payment_data['total'] ) ? $payment_data['total'] : $payment_data['amount'];

            // Apply legacy payment amount filter ONLY if total wasn't set by new system
            // This prevents double tax application
            if ( ! isset( $payment_data['total'] ) ) {
                $billing_amount = apply_filters( 'wpuf_payment_amount', $billing_amount, $post_id );
            }

            // Update payment data with final amount
            $payment_data['total'] = $billing_amount;

            // Handle free payments
            if ( 0.0 === floatval( $billing_amount ) ) {
                // a free checkout may only grant a real subscription pack, never an id sent as another type
                if ( 'pack' === $data['type'] && 'wpuf_subscription' === get_post_type( $data['item_number'] ) ) {
                    wpuf_get_user( $user_id )->subscription()->add_pack( $data['item_number'], null, false, 'Free' );

                    // A 100% coupon is a use like any other: count it, or its usage limit never bites.
                    $this->update_coupon_usage( $coupon_id );
                }
                wp_safe_redirect( $return_url );
                exit();
            }

            // Get access token
            $access_token = $this->get_access_token();

            // Check if this is a recurring payment
            if ( 'pack' === $data['type'] && isset( $data['custom']['recurring_pay'] ) && wpuf_is_checkbox_or_toggle_on( $data['custom']['recurring_pay'] ) ) {
                // Get subscription details from pack
                $pack = get_post( $data['item_number'] );

                $flattened_subscription_meta = array_map(
                    function ( $value ) {
						return maybe_unserialize( $value[0] );
					}, get_post_meta( $pack->ID )
                );

                if ( empty( $flattened_subscription_meta ) ) {
                    throw new \Exception( 'Invalid subscription pack' );
                }

                // Get subscription period and interval
                $period = isset( $flattened_subscription_meta['_cycle_period'] ) ? $flattened_subscription_meta['_cycle_period'] : 'month';
                $interval = isset( $flattened_subscription_meta['_billing_cycle_number'] ) ? intval( $flattened_subscription_meta['_billing_cycle_number'] ) : 1;

                // Handle trial period
                $trial_period_days = 0;

                if ( isset( $data['custom']['trial_status'] ) && wpuf_is_checkbox_or_toggle_on( $data['custom']['trial_status'] ) ) {
                    $trial_duration_type = $data['custom']['trial_duration_type'];
                    $trial_duration = absint( $data['custom']['trial_duration'] );

                    switch ( $trial_duration_type ) {
                        case 'week':
                            $trial_period_days = $trial_duration * 7;
                            break;
                        case 'month':
                            $trial_period_days = $trial_duration * 30;
                            break;
                        case 'year':
                            $trial_period_days = $trial_duration * 365;
                            break;
                        case 'day':
                        default:
                            $trial_period_days = $trial_duration;
                            break;
                    }

                    // The trial counts as used once PayPal reports the subscription active
                    // (create_trial_payment_record()), not when the buyer only opens the
                    // approval page and leaves (wpuf-pro#2014).
                }

                // Create a plan with base amount (without tax, as tax will be added via subscription override)
                $plan_base_amount = isset( $payment_data['breakdown']['item_total'] ) ? $payment_data['breakdown']['item_total'] : $billing_amount;

                $plan_id = $this->get_or_create_plan( $pack, $plan_base_amount, $period, $interval, $trial_period_days );

                if ( ! $plan_id ) {
                    throw new \Exception( 'Failed to create or get subscription plan' );
                }

                // Prepare subscription data
                $subscription_data = [
                    'plan_id' => $plan_id,
                    // Subscriptions v1 marks application_context deprecated but documents
                    // no replacement yet, so it stays (return_url / cancel_url are required).
                    'application_context' => [
                        'brand_name' => get_bloginfo( 'name' ),
                        'shipping_preference' => 'NO_SHIPPING',
                        'user_action' => 'SUBSCRIBE_NOW',
                        'return_url' => $return_url,
                        'cancel_url' => $cancel_url,
                    ],
                    'custom_id' => wp_json_encode(
                        [
							'type'        => $data['type'],
							'user_id'     => $user_id,
							'item_number' => $data['item_number'],
							'coupon_id'   => $coupon_id,
							'discount'    => $coupon_discount,
							// This site's key: events of another site on the same PayPal account are ignored (wpuf-pro#2011).
							's'           => $this->site_key(),
						]
                    ),
                ];

                // Add tax override if tax is included in payment_data
                if ( isset( $payment_data['breakdown']['tax_total'] ) && $payment_data['breakdown']['tax_total'] > 0 ) {
                    $tax_amount = $payment_data['breakdown']['tax_total'];
                    $subtotal = $payment_data['breakdown']['item_total'] ?? $payment_data['amount'];

                    // Calculate tax percentage
                    $tax_percentage = ( $tax_amount / $subtotal ) * 100;

                    // Add plan override with tax
                    $subscription_data['plan'] = [
                        'taxes' => [
                            'percentage' => number_format( $tax_percentage, 2, '.', '' ),
                            'inclusive' => false,
                        ],
                    ];
                }

                /**
                 * Filter: wpuf_paypal_subscription_data
                 *
                 * Modify PayPal subscription data before sending to API.
                 * Allows adding/removing/modifying subscription parameters.
                 *
                 * @param array $subscription_data PayPal subscription API payload
                 * @param array $data Original payment data
                 *
                 * @return array Modified subscription data
                 *
                 * @since WPUF_PRO_SINCE
                 */
                $subscription_data = apply_filters( 'wpuf_paypal_subscription_data', $subscription_data, $data );

                // Create subscription
                $response = wp_remote_post(
                    ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) . '/v1/billing/subscriptions',
                    [
                        'headers' => [
                            'Authorization' => 'Bearer ' . $access_token,
                            'Content-Type' => 'application/json',
                            'Prefer' => 'return=representation',
                        ],
                        'body' => wp_json_encode( $subscription_data ),
                    ]
                );

                if ( is_wp_error( $response ) ) {
                    throw new \Exception( 'Failed to create PayPal subscription: ' . $response->get_error_message() );
                }

                $response_code = wp_remote_retrieve_response_code( $response );
                $body = json_decode( wp_remote_retrieve_body( $response ), true );

                if ( ! isset( $body['id'] ) ) {
                    throw new \Exception( 'Invalid response from PayPal - no subscription ID' );
                }

                // Store subscription details in transient instead of creating initial record
                set_transient(
                    'wpuf_paypal_pending_' . $body['id'],
                    [
                        'user_id'           => $user_id,
                        'pack_id'           => $data['item_number'],
                        'subscription_id'   => $body['id'],
                        'status'            => 'pending',
                        'created'           => gmdate( 'Y-m-d H:i:s' ),
                        'trial_period_days' => $trial_period_days,
                    ],
                    HOUR_IN_SECONDS * 24 // Expire after 24 hours
                );

                $approval_url = $this->approval_url( $body );

                if ( empty( $approval_url ) ) {
                    throw new \Exception( 'Approval URL not found in PayPal response' );
                }

                // Add PayPal to allowed hosts just before redirect
                add_filter(
                    'allowed_redirect_hosts',
                    function ( $hosts ) {
                        return array_merge( $hosts, $this->get_paypal_allowed_hosts() );
                    },
                    10,
                    1
                );

                // Redirect to PayPal
                wp_safe_redirect( $approval_url );
                exit();
            } else {
                // Build PayPal order data
                $paypal_order_data = [
                    'intent' => 'CAPTURE',
                    'purchase_units' => [
						[
							'amount' => $this->build_paypal_amount( $payment_data ),
							'description' => isset( $data['custom']['post_title'] ) ? $data['custom']['post_title'] : $data['item_name'],
							'custom_id' => $this->one_time_custom_id(
                                [
									'type'        => $payment_data['type'],
									'user_id'     => $payment_data['user_id'],
									'coupon_id'   => $payment_data['coupon_id'],
									'item_number' => $payment_data['item_number'],
									// Rounded: raw floats (0.30000000000000004) would push the JSON past PayPal's 127 characters.
									'subtotal'    => round( ( isset( $payment_data['breakdown']['item_total'] ) ? floatval( $payment_data['breakdown']['item_total'] ) : floatval( $payment_data['amount'] ) ) + $coupon_discount, 2 ),
									'tax'         => round( isset( $payment_data['breakdown']['tax_total'] ) ? floatval( $payment_data['breakdown']['tax_total'] ) : 0, 2 ),
									'discount'    => round( floatval( $coupon_discount ), 2 ),
								]
                            ),
						],
					],
                    // Orders v2 deprecated application_context: the buyer experience
                    // lives in payment_source.paypal.experience_context.
                    'payment_source' => [
                        'paypal' => [
                            'experience_context' => [
                                'return_url'          => $return_url,
                                'cancel_url'          => $cancel_url,
                                'brand_name'          => get_bloginfo( 'name' ),
                                'user_action'         => 'PAY_NOW',
                                'shipping_preference' => 'NO_SHIPPING',
                            ],
                        ],
                    ],
                ];

                /**
                 * Filter: wpuf_paypal_order_data
                 *
                 * Modify PayPal order/payment data before sending to API.
                 * Allows adding/removing/modifying order parameters.
                 *
                 * @param array $paypal_order_data PayPal order API payload
                 * @param array $data Original payment data
                 *
                 * @return array Modified order data
                 *
                 * @since WPUF_PRO_SINCE
                 */
                $paypal_order_data = apply_filters( 'wpuf_paypal_order_data', $paypal_order_data, $data );

                // Back compat: a filter written for the old shape still edits application_context.
                // Its values win, moved to experience_context, so PayPal never gets both objects.
                if ( ! empty( $paypal_order_data['application_context'] ) && is_array( $paypal_order_data['application_context'] ) ) {
                    $paypal_order_data['payment_source']['paypal']['experience_context'] = array_merge(
                        (array) ( $paypal_order_data['payment_source']['paypal']['experience_context'] ?? [] ),
                        $paypal_order_data['application_context']
                    );
                    unset( $paypal_order_data['application_context'] );
                }

                // Create order
                $response = wp_remote_post(
                    $this->test_mode ? 'https://api-m.sandbox.paypal.com/v2/checkout/orders' : 'https://api-m.paypal.com/v2/checkout/orders',
                    [
                        'headers' => [
                            'Authorization' => 'Bearer ' . $access_token,
                            'Content-Type' => 'application/json',
                        ],
                        'body' => wp_json_encode( $paypal_order_data ),
                    ]
                );

                if ( is_wp_error( $response ) ) {
                    throw new \Exception( 'Failed to create PayPal order: ' . $response->get_error_message() );
                }

                $response_code = wp_remote_retrieve_response_code( $response );
                $body = json_decode( wp_remote_retrieve_body( $response ), true );

                if ( ! isset( $body['id'] ) ) {
                    throw new \Exception( 'Invalid response from PayPal - no order ID' );
                }

                // Kept for process_payment_capture(), which refuses a capture of another amount.
                if ( isset( $paypal_order_data['purchase_units'][0]['amount']['value'] ) ) {
                    set_transient(
                        'wpuf_paypal_order_amount_' . $body['id'],
                        [
                            'amount'   => (string) $paypal_order_data['purchase_units'][0]['amount']['value'],
                            'currency' => isset( $paypal_order_data['purchase_units'][0]['amount']['currency_code'] ) ? (string) $paypal_order_data['purchase_units'][0]['amount']['currency_code'] : '',
                        ],
                        30 * DAY_IN_SECONDS
                    );
                }

                $approval_url = $this->approval_url( $body );

                if ( empty( $approval_url ) ) {
                    throw new \Exception( 'Approval URL not found in PayPal response' );
                }

                // Add PayPal to allowed hosts just before redirect
                add_filter(
                    'allowed_redirect_hosts',
                    function ( $hosts ) {
                        return array_merge( $hosts, $this->get_paypal_allowed_hosts() );
                    },
                    10,
                    1
                );

                wp_safe_redirect( $approval_url );
                exit();
            }
        } catch ( \Exception $e ) {
            // The reason is for the site owner (credentials, PayPal's answer): logged,
            // the customer goes back to the checkout with a caution.
            wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Checkout\Checkout_Service::class )->return_with_error( 'paypal', $e->getMessage() );
        }
    }

    /**
     * Whether a cached PayPal plan still matches the pack's current terms
     *
     * Compares the plan's REGULAR billing cycle price, currency and
     * period/interval against the pack settings the current checkout is using.
     *
     * @since 4.3.12
     *
     * @param array      $plan     Plan representation returned by PayPal.
     * @param int|float  $amount   Current pack amount.
     * @param string     $period   Current billing period (day|week|month|year).
     * @param int        $interval Current billing interval count.
     *
     * @return bool
     */
    private function plan_matches_pack( $plan, $amount, $period, $interval, $cycles = 0 ) {
        if ( empty( $plan['billing_cycles'] ) || ! is_array( $plan['billing_cycles'] ) ) {
            return false;
        }

        $regular = null;

        foreach ( $plan['billing_cycles'] as $cycle ) {
            if ( isset( $cycle['tenure_type'] ) && 'REGULAR' === $cycle['tenure_type'] ) {
                $regular = $cycle;
                break;
            }
        }

        if ( null === $regular ) {
            return false;
        }

        $expected_currency = wpuf_get_option( 'currency', 'wpuf_payment', 'USD' );
        $expected_value    = number_format( (float) $amount, 2, '.', '' );
        $expected_unit     = strtoupper( (string) $period );
        $expected_count    = max( 1, intval( $interval ) );

        $plan_value    = isset( $regular['pricing_scheme']['fixed_price']['value'] )
            ? number_format( (float) $regular['pricing_scheme']['fixed_price']['value'], 2, '.', '' ) : '';
        $plan_currency = isset( $regular['pricing_scheme']['fixed_price']['currency_code'] )
            ? $regular['pricing_scheme']['fixed_price']['currency_code'] : '';
        $plan_unit     = isset( $regular['frequency']['interval_unit'] )
            ? strtoupper( $regular['frequency']['interval_unit'] ) : '';
        $plan_count    = isset( $regular['frequency']['interval_count'] )
            ? intval( $regular['frequency']['interval_count'] ) : 0;
        // The number of payments too: a plan made before the pack had a billing limit bills forever.
        $plan_cycles = isset( $regular['total_cycles'] ) ? intval( $regular['total_cycles'] ) : 0;

        return $plan_value === $expected_value
            && $plan_currency === $expected_currency
            && $plan_unit === $expected_unit
            && $plan_count === $expected_count
            && $plan_cycles === (int) $cycles;
    }

    /**
     * Get or create a PayPal subscription plan
     */
    private function get_or_create_plan( $pack, $amount, $period, $interval, $trial_period_days = 0 ) {
        try {
            $access_token = $this->get_access_token();

            if ( ! $access_token ) {
                return false;
            }

            // Create plan name (tax will be added separately via subscription override)
            $plan_name = 'WPUF-' . $pack->post_title . '-' . uniqid();
            $plan_id = get_post_meta( $pack->ID, '_paypal_plan_id', true );

            // If plan exists and is active, return it
            if ( $plan_id ) {
                $plan_url = ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) .
                            '/v1/billing/plans/' . $plan_id;

                $response = wp_remote_get(
                    $plan_url, [
						'headers' => [
							'Authorization' => 'Bearer ' . $access_token,
							'Content-Type' => 'application/json',
						],
					]
                );

                if ( ! is_wp_error( $response ) ) {
                    $body = json_decode( wp_remote_retrieve_body( $response ), true );

                    // Reuse the cached plan only when it still matches the pack's
                    // current price, currency and billing period/interval. The id
                    // is cached pack-wide and never invalidated on a pack edit,
                    // currency change or a first buyer's coupon, so a later buyer
                    // could otherwise be billed an old/discounted amount on a stale
                    // ACTIVE plan. On any mismatch fall through and mint a fresh
                    // plan bound to the current settings.
                    if ( isset( $body['status'] ) && 'ACTIVE' === $body['status']
                        && $this->plan_matches_pack( $body, $amount, $period, $interval, $this->billing_cycles( $pack ) ) ) {
                        return $plan_id;
                    }
                }
            }

            // Create new plan (tax will be added separately via subscription override)
            // Ensure interval_count is at least 1 (PayPal doesn't accept 0 or negative values)
            $interval_count = max( 1, intval( $interval ) );

            $plan_data = [
                'product_id' => $this->get_or_create_product( $pack ),
                'name' => $plan_name,
                'description' => $pack->post_title,
                'status' => 'ACTIVE',
                'billing_cycles' => [
					[
						'frequency' => [
							'interval_unit' => strtoupper( $period ),
							'interval_count' => $interval_count,
						],
						'tenure_type' => 'REGULAR',
						'sequence' => 1,
						// The pack's billing limit ("for N installments"), 0 = until cancelled.
						'total_cycles' => $this->billing_cycles( $pack ),
						'pricing_scheme' => [
							'fixed_price' => [
								'value' => $this->money( $amount, wpuf_get_option( 'currency', 'wpuf_payment', 'USD' ) ),
								'currency_code' => wpuf_get_option( 'currency', 'wpuf_payment', 'USD' ),
							],
						],
					],
				],
                'payment_preferences' => [
                    'auto_bill_outstanding' => true,
                    'setup_fee' => [
                        'value' => '0',
                        'currency_code' => wpuf_get_option( 'currency', 'wpuf_payment', 'USD' ),
                    ],
                    'setup_fee_failure_action' => 'CONTINUE',
                    'payment_failure_threshold' => 3,
                ],
            ];

            // Add trial period if specified
            if ( $trial_period_days > 0 ) {
                $plan_data['payment_preferences']['setup_fee_failure_action'] = 'CONTINUE';

                // Add trial period as a billing cycle before the regular one
                array_unshift(
                    $plan_data['billing_cycles'], [
						'frequency' => [
							'interval_unit' => 'DAY',
							'interval_count' => $trial_period_days,
						],
						'tenure_type' => 'TRIAL',
						'sequence' => 1,
						'total_cycles' => 1,
						'pricing_scheme' => [
							'fixed_price' => [
								'value' => '0',
								'currency_code' => wpuf_get_option( 'currency', 'wpuf_payment', 'USD' ),
							],
						],
					]
                );

                // Update the regular billing cycle sequence
                $plan_data['billing_cycles'][1]['sequence'] = 2;
            }

            $response = wp_remote_post(
                ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) . '/v1/billing/plans',
                [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $access_token,
                        'Content-Type' => 'application/json',
                        'Prefer' => 'return=representation',
                    ],
                    'body' => wp_json_encode( $plan_data ),
                ]
            );

            if ( is_wp_error( $response ) ) {
                throw new \Exception( 'Failed to create PayPal plan: ' . $response->get_error_message() );
            }

            $response_code = wp_remote_retrieve_response_code( $response );
            $body = json_decode( wp_remote_retrieve_body( $response ), true );

            if ( ! isset( $body['id'] ) ) {
                throw new \Exception( 'Invalid response from PayPal - no plan ID' );
            }

            // Store plan ID
            update_post_meta( $pack->ID, '_paypal_plan_id', $body['id'] );

            return $body['id'];
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Get or create a PayPal product
     */
    private function get_or_create_product( $pack ) {
        try {
            $access_token = $this->get_access_token();
            $product_id = get_post_meta( $pack->ID, '_paypal_product_id', true );

            // If product exists, return it
            if ( $product_id ) {
                return $product_id;
            }

            // Create new product
            $product_data = [
                'name' => $pack->post_title,
                'description' => $pack->post_excerpt ? $pack->post_excerpt : $pack->post_title,
                'type' => 'SERVICE',
                'category' => 'SERVICES',
            ];

            $response = wp_remote_post(
                ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) . '/v1/catalogs/products',
                [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $access_token,
                        'Content-Type' => 'application/json',
                    ],
                    'body' => wp_json_encode( $product_data ),
                ]
            );

            if ( is_wp_error( $response ) ) {
                throw new \Exception( 'Failed to create PayPal product: ' . $response->get_error_message() );
            }

            $body = json_decode( wp_remote_retrieve_body( $response ), true );

            if ( ! isset( $body['id'] ) ) {
                throw new \Exception( 'Invalid response from PayPal - no product ID' );
            }

            // Store product ID
            update_post_meta( $pack->ID, '_paypal_product_id', $body['id'] );

            return $body['id'];
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Get user ID by subscription ID
     */
    private function get_user_id_by_subscription( $subscription_id ) {
        global $wpdb;

        // First try from subscribers table
        $user_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT user_id FROM {$wpdb->prefix}wpuf_subscribers
            WHERE transaction_id = %s",
                $subscription_id
            )
        );

        if ( $user_id ) {
            return $user_id;
        }

        // Then try from usermeta table
        $user_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta}
            WHERE meta_key = '_wpuf_subscription_pack'
            AND meta_value LIKE %s",
                '%' . $wpdb->esc_like( $subscription_id ) . '%'
            )
        );

        return $user_id;
    }

    /**
     * Handle subscription return from PayPal
     */
    public function handle_subscription_return() {
        try {
            $subscription_id = isset( $_GET['subscription_id'] ) ? sanitize_text_field( wp_unslash( $_GET['subscription_id'] ) ) : '';
            $ba_token = isset( $_GET['ba_token'] ) ? sanitize_text_field( wp_unslash( $_GET['ba_token'] ) ) : '';
            $token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';

            // If we have a token but no subscription_id, the token might be the subscription ID
            if ( empty( $subscription_id ) && ! empty( $token ) ) {
                $subscription_id = $token;
            }

            // Redirect to success page for subscriptions without requiring nonce
            $success_url = add_query_arg(
                [
                    'action' => 'wpuf_paypal_success',
                    'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
                    'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
                    'wpuf_payment_method' => 'paypal',
                    'payment_status' => 'subscription_created',
                    'subscription_id' => $subscription_id,
                    'skip_nonce_check' => '1', // Skip nonce check for subscription success page
                ], wpuf_payment_success_page(
                    [
                        'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
                        'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
                        'wpuf_payment_method' => 'paypal',
                    ]
                )
            );

            wp_safe_redirect( $success_url );
            exit;
        } catch ( \Exception $e ) {
            wp_safe_redirect( $this->get_error_page_url( $e->getMessage() ) );
            exit;
        }
    }

    /**
     * Handle PayPal return
     */
    public function handle_paypal_return() {
        //nonce check
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wpuf_paypal_return' ) ) {
            wp_safe_redirect( $this->get_error_page_url( 'Invalid nonce' ) );
            exit;
        }

        $token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
        $payer_id = isset( $_GET['PayerID'] ) ? sanitize_text_field( wp_unslash( $_GET['PayerID'] ) ) : '';

        if ( empty( $token ) || empty( $payer_id ) ) {
            if ( isset( $_GET['payment_status'] ) ) {
                return; // Just show success page
            }
            // Redirect to subscription page with error message
            $error_url = add_query_arg(
                [
					'action' => 'wpuf_paypal_success',
					'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
					'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
					'wpuf_payment_method' => 'paypal',
					'payment_status' => 'failed',
					'error' => rawurlencode( 'Invalid payment session. Please try again.' ),
                ], wpuf_payment_success_page(
                    [
						'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
						'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
						'wpuf_payment_method' => 'paypal',
					]
                )
            );

            wp_safe_redirect( $error_url );
            exit;
        }

        try {
            // PayPal order IDs are upper-case letters and digits; refuse anything else before it reaches the API path.
            if ( ! preg_match( '/^[A-Z0-9]+$/', $token ) ) {
                throw new \Exception( 'Invalid payment token' );
            }

            // Get access token and capture payment
            $access_token = $this->get_access_token();
            $capture_url = ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) .
                            '/v2/checkout/orders/' . $token . '/capture';

            $response = wp_remote_post(
                $capture_url, [
					'headers' => [
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type' => 'application/json',
					],
				]
            );

            if ( is_wp_error( $response ) ) {
                throw new \Exception( 'Failed to capture PayPal payment' );
            }

            $body = json_decode( wp_remote_retrieve_body( $response ), true );

            if ( ! isset( $body['status'] ) || $body['status'] !== 'COMPLETED' ) {
                throw new \Exception( 'Payment not completed' );
            }

            // Payment captured. Record the transaction and publish the post
            // (or activate the pack) synchronously, so it does not depend solely
            // on the PayPal webhook — which may be blocked or misconfigured on
            // some hosts. process_payment_capture() is idempotent (it skips when
            // the transaction already exists), so the webhook can still fire
            // afterwards without creating a duplicate record.
            // The order can be COMPLETED while its capture is still PENDING (e.g. an
            // eCheck or a payment review); leave those to the webhook, as before.
            if (
                isset( $body['purchase_units'][0]['payments']['captures'][0]['status'] )
                && 'COMPLETED' === $body['purchase_units'][0]['payments']['captures'][0]['status']
            ) {
                $capture = $body['purchase_units'][0]['payments']['captures'][0];

                // PayPal usually copies custom_id onto the capture resource;
                // fall back to the purchase unit's custom_id when it is absent.
                if ( empty( $capture['custom_id'] ) && ! empty( $body['purchase_units'][0]['custom_id'] ) ) {
                    $capture['custom_id'] = $body['purchase_units'][0]['custom_id'];
                }

                // The order this capture belongs to, for the amount check (the webhook carries it already).
                if ( empty( $capture['supplementary_data']['related_ids']['order_id'] ) ) {
                    $capture['supplementary_data']['related_ids']['order_id'] = $token;
                }

                try {
                    $this->process_payment_capture( $capture );
                } catch ( \Exception $e ) {
                    // Do not block the success redirect if local processing
                    // fails; the webhook remains as a fallback. Emit a hook so the
                    // "paid but not published" path leaves a diagnostic trail.
                    do_action(
                        'wpuf_paypal_return_processing_failed',
                        [
                            'token'      => $token,
                            'capture_id' => isset( $capture['id'] ) ? $capture['id'] : '',
                            'message'    => $e->getMessage(),
                        ]
                    );
                }
            }

            // Redirect to success page
            $success_url = add_query_arg(
                [
					'action' => 'wpuf_paypal_success',
					'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
					'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
					'wpuf_payment_method' => 'paypal',
					'payment_status' => 'completed',
					'payment_completed' => '1',
					'_wpnonce' => wp_create_nonce( 'wpuf_paypal_return' ),
                ], wpuf_payment_success_page(
                    [
						'type' => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'pack',
						'item_number' => isset( $_GET['item_number'] ) ? sanitize_text_field( wp_unslash( $_GET['item_number'] ) ) : '',
						'wpuf_payment_method' => 'paypal',
					]
                )
            );

            wp_safe_redirect( $success_url );
            exit;
        } catch ( \Exception $e ) {
            wp_safe_redirect( $this->get_error_page_url( $e->getMessage() ) );
            exit;
        }
    }

    /**
     * Check PayPal return
     */
    public function check_paypal_return() {
        // Only check nonce if this is actually a PayPal return request
        if ( ! isset( $_GET['action'] ) || 'wpuf_paypal_success' !== sanitize_text_field( wp_unslash( $_GET['action'] ) ) ) {
            return;
        }

        // Check if we're already on the success page to prevent redirect loops
        if ( isset( $_GET['skip_nonce_check'] ) || isset( $_GET['payment_completed'] ) || isset( $_GET['payment_status'] ) ) {
            // We're already on the success page, don't process again
            return;
        }

        // Check if this is a subscription return (has subscription_id parameter or type is pack with recurring)
        $return_type  = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '';
        $return_token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';

        $is_subscription_return = isset( $_GET['subscription_id'] ) || isset( $_GET['ba_token'] ) ||
                                ( 'pack' === $return_type && 0 === strpos( $return_token, 'I-' ) );

        // Subscription returns use the same return_url as one-time payments, and PayPal keeps
        // its query args (it only appends its own), so the nonce is checked for both.
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wpuf_paypal_return' ) ) {
            wp_safe_redirect( $this->get_error_page_url( 'Invalid nonce' ) );
            exit;
        }

        // Handle subscription return differently
        if ( $is_subscription_return ) {
            $this->handle_subscription_return();
        } else {
            $this->handle_paypal_return();
        }
    }

    /**
     * Add pending payment page handler
     */
    public function handle_pending_payment() {
        // Only check nonce if this is actually a PayPal pending request
        if ( ! isset( $_GET['action'] ) || 'wpuf_paypal_pending' !== sanitize_text_field( wp_unslash( $_GET['action'] ) ) ) {
            return;
        }

        // Now check nonce since we know this is a PayPal pending request
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wpuf_paypal_return' ) ) {
            wp_safe_redirect( $this->get_error_page_url( 'Invalid nonce' ) );
            exit;
        }

        $capture_id = isset( $_GET['capture_id'] ) ? sanitize_text_field( wp_unslash( $_GET['capture_id'] ) ) : '';
        if ( empty( $capture_id ) ) {
            wp_safe_redirect( $this->get_error_page_url( 'Invalid capture ID' ) );
            exit;
        }

        // Show pending payment page
        include WPUF_ROOT . '/templates/payment-pending.php';
        exit;
    }

    /**
     * Handle subscription cancellation from webhook
     */
    private function handle_subscription_cancelled( $subscription ) {
        try {
            $subscription_id = isset( $subscription['id'] ) ? $subscription['id'] : 'UNKNOWN';

            // Extract custom data
            $custom_data = [];
            if ( isset( $subscription['custom_id'] ) ) {
                $custom_data = json_decode( $subscription['custom_id'], true );
            }

            if ( ! $custom_data || ! isset( $custom_data['user_id'] ) ) {
                throw new \Exception( 'Invalid custom data in subscription' );
            }

            $user_id = $custom_data['user_id'];
            $subscription_id = $subscription['id'];

            // Another site's subscription on a shared PayPal account (wpuf-pro#2011).
            if ( ! $this->is_event_for_this_site( $custom_data, $subscription_id ) ) {
                return;
            }

            // Update subscription status in user meta, unless the user holds another pack now
            // (an old subscription's cancel wiped the pack bought after it).
            $subscription_data = [
                'profile_id' => $subscription_id,
                'status' => 'cancel',
                'updated' => gmdate( 'Y-m-d H:i:s' ),
            ];

            if ( $this->is_current_subscription( $user_id, $subscription_id ) ) {
                Stores::user_packs()->write( $user_id, $subscription_data );
            }

            // Update subscriber table
            global $wpdb;
            $result = $wpdb->update(
                $wpdb->prefix . 'wpuf_subscribers',
                [
                    'subscribtion_status' => 'cancel',
                    'expire' => gmdate( 'd-m-Y' ),
                ],
                [
                    'user_id' => $user_id,
                    'transaction_id' => $subscription_id,
                    'gateway' => 'PayPal',
                ],
                [ '%s', '%s' ],
                [ '%d', '%s', '%s' ]
            );

            // Trigger action for other plugins
            do_action( 'wpuf_paypal_subscription_cancelled', $user_id, $subscription_id );
        } catch ( \Exception $e ) {
            throw $e;
        }
    }

    /**
     * Revoke a subscription that PayPal expired or suspended
     *
     * Mirrors the CANCELLED path: the local pack is reduced to a terminal record
     * with no pack_id, so the subscription-based posting gate treats the user as
     * having no active pack. A later reactivation re-grants it through the
     * ACTIVATED / PAYMENT.SALE.COMPLETED handlers.
     *
     * @since 4.3.12
     *
     * @param array  $subscription PayPal subscription resource.
     * @param string $event_type   Originating webhook event type.
     *
     * @return void
     */
    private function handle_subscription_revoked( $subscription, $event_type ) {
        try {
            $custom_data = [];

            if ( isset( $subscription['custom_id'] ) ) {
                $custom_data = json_decode( $subscription['custom_id'], true );
            }

            if ( ! $custom_data || ! isset( $custom_data['user_id'] ) ) {
                throw new \Exception( 'Invalid custom data in subscription' );
            }

            $user_id         = $custom_data['user_id'];
            $subscription_id = isset( $subscription['id'] ) ? $subscription['id'] : '';
            $status          = 'BILLING.SUBSCRIPTION.EXPIRED' === $event_type ? 'expired' : 'suspended';

            // Another site's subscription on a shared PayPal account (wpuf-pro#2011).
            if ( ! $this->is_event_for_this_site( $custom_data, $subscription_id ) ) {
                return;
            }

            // Only the pack this subscription pays for (see is_current_subscription()).
            if ( $this->is_current_subscription( $user_id, $subscription_id ) ) {
                Stores::user_packs()->write(
                    $user_id,
                    [
                        'profile_id' => $subscription_id,
                        'status'     => $status,
                        'updated'    => gmdate( 'Y-m-d H:i:s' ),
				    ]
                );
            }

            global $wpdb;
            $wpdb->update(
                $wpdb->prefix . 'wpuf_subscribers',
                [
                    'subscribtion_status' => $status,
                    'expire'              => gmdate( 'd-m-Y' ),
                ],
                [
                    'user_id'        => $user_id,
                    'transaction_id' => $subscription_id,
                    'gateway'        => 'PayPal',
                ],
                [ '%s', '%s' ],
                [ '%d', '%s', '%s' ]
            );

            /**
             * Fires after a PayPal subscription is revoked on expiry or suspension.
             *
             * @since 4.3.12
             *
             * @param int    $user_id
             * @param string $subscription_id
             * @param string $event_type
             */
            do_action( 'wpuf_paypal_subscription_revoked', $user_id, $subscription_id, $event_type );
        } catch ( \Exception $e ) {
            throw $e;
        }
    }

    /**
     * Handle subscription activation (after trial period)
     */
    private function handle_subscription_activated( $subscription ) {
        try {
            $subscription_id = isset( $subscription['id'] ) ? $subscription['id'] : 'UNKNOWN';

            // Extract custom data
            $custom_data = [];
            if ( isset( $subscription['custom_id'] ) ) {
                $custom_data = json_decode( $subscription['custom_id'], true );
            }

            // Get pack_id from custom_data (item_number is the subscription pack ID)
            $pack_id = 0;
            if ( isset( $custom_data['item_number'] ) && 'pack' === $custom_data['type'] ) {
                $pack_id = intval( $custom_data['item_number'] );
            }

            if ( ! $pack_id ) {
                throw new \Exception( 'No subscription pack ID found in custom_data' );
            }

            // Another site's subscription on a shared PayPal account (wpuf-pro#2011).
            if ( ! $this->is_event_for_this_site( $custom_data, $subscription_id ) ) {
                return;
            }

            // Get the subscription pack directly by pack ID
            $subscription_pack = wpuf()->subscription->get_subscription( $pack_id );

            if ( ! $subscription_pack || ! isset( $subscription_pack->meta_value ) ) {
                throw new \Exception( sprintf( 'No subscription pack found for pack ID: %d', $pack_id ) );
            }

            // Get user_id from custom_data or try to find by subscription ID
            $user_id = 0;
            if ( isset( $custom_data['user_id'] ) ) {
                $user_id = intval( $custom_data['user_id'] );
            } else {
                // Try to find the user based on subscription ID
                $user_id = $this->get_user_id_by_subscription( $subscription_id );
            }

            if ( ! $user_id ) {
                throw new \Exception( 'Could not find user for subscription: ' . $subscription_id );
            }

            // Get user pack to check status and trial
            $user_pack = Stores::user_packs()->read( $user_id );
            $user_pack = is_array( $user_pack ) ? $user_pack : [];

            // PayPal only ever sends BILLING.SUBSCRIPTION.CREATED while the
            // subscription is still APPROVAL_PENDING, so the ACTIVE gate in
            // handle_subscription_created() leaves ACTIVATED as the first event
            // that may grant the pack. Writing a bare pack_id/status pair here left
            // the user with no quota and no expiry, which current_pack() reads as
            // expired. Packs without a trial were repaired moments later by
            // PAYMENT.SALE.COMPLETED, but a free trial sends no sale event until it
            // ends. Grant through the canonical path so quota, expiry and the
            // recurring flags land whichever event arrives first.
            $has_usable_pack = isset( $user_pack['pack_id'] )
                && (int) $user_pack['pack_id'] === $pack_id
                && ! empty( $user_pack['posts'] );

            $trial_days = isset( $custom_data['trial_period_days'] ) ? intval( $custom_data['trial_period_days'] ) : 0;
            $is_trial   = $trial_days > 0 || $this->is_subscription_in_trial( $subscription );

            // The trial counts as used once its subscription is active, also when the pack was already granted.
            if ( $is_trial && ! get_user_meta( $user_id, '_wpuf_used_trial', true ) ) {
                update_user_meta( $user_id, '_wpuf_used_trial', 'yes' );
            }

            if ( ! $has_usable_pack ) {
                if ( $is_trial ) {
                    // Zero-cost trial transaction: wpuf_payment_received grants the
                    // pack through User_Subscription::add_pack().
                    $this->create_trial_payment_record( $user_id, $pack_id, $subscription_id );
                } else {
                    wpuf_get_user( $user_id )->subscription()->add_pack( $pack_id, $subscription_id, true, 'completed' );
                }

                $user_pack = Stores::user_packs()->read( $user_id );
                $user_pack = is_array( $user_pack ) ? $user_pack : [];

                if ( $is_trial && ! empty( $user_pack ) ) {
                    $user_pack['trial'] = 'yes';
                }
            }

            if ( empty( $user_pack ) ) {
                // Nothing could be granted; keep the previous minimal record so the
                // status handling below still has something to work with.
                $user_pack = [
                    'pack_id' => $pack_id,
                    'status'  => 'completed',
                ];
            }

            if ( isset( $user_pack['status'] ) && 'completed' !== $user_pack['status'] ) {
                $user_pack['status'] = 'completed';
            }

            // Update user meta with subscription pack and PayPal subscription ID
            Stores::user_packs()->write( $user_id, $user_pack );
            Stores::user_packs()->set_paypal_subscription_id( $user_id, $subscription_id );

            // The first payment after a trial is recorded by PAYMENT.SALE.COMPLETED
            // (process_subscription_payment()) with its sale id and the tax in its own
            // column. Recording billing_info.last_payment here too gave a second row with
            // no transaction id and the tax inside the cost (wpuf-pro#2014).
        } catch ( \Exception $e ) {
            $message = 'Error handling subscription activation: ' . $e->getMessage();

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the chained previous exception, not output; the message is escaped above.
            throw new \Exception( esc_html( $message ), 0, $e );
        }
    }

    /**
     * Get tax percentage from subscription plan
     *
     * @since WPUF_PRO_SINCE
     *
     * @param string $subscription_id PayPal subscription ID
     *
     * @return float Tax percentage (0 if not found)
     */
    private function get_subscription_tax_percentage( $subscription_id ) {
        if ( empty( $subscription_id ) ) {
            return 0;
        }

        try {
            $access_token = $this->get_access_token();
            $subscription_url = ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) .
                                '/v1/billing/subscriptions/' . $subscription_id;

            $response = wp_remote_get(
                $subscription_url, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $access_token,
                        'Content-Type' => 'application/json',
                    ],
                ]
            );

            if ( ! is_wp_error( $response ) ) {
                $subscription_details = json_decode( wp_remote_retrieve_body( $response ), true );
                if ( isset( $subscription_details['plan']['taxes']['percentage'] ) ) {
                    return floatval( $subscription_details['plan']['taxes']['percentage'] );
                }
            }
        } catch ( \Exception $e ) {
            // The tax percentage is optional; fall through to the default below.
            unset( $e );
        }

        return 0;
    }

    /**
     * Build PayPal amount structure from payment data
     *
     * Supports breakdown for tax, discounts, fees, etc.
     *
     * @since WPUF_PRO_SINCE
     *
     * @param array $payment_data Payment data with optional breakdown
     *
     * @return array PayPal amount structure
     */
    private function build_paypal_amount( $payment_data ) {
        $amount = [
            'currency_code' => $payment_data['currency'],
            'value'         => $this->money( $payment_data['total'], $payment_data['currency'] ),
        ];

        // Add breakdown if provided by extensions
        if ( isset( $payment_data['breakdown'] ) && is_array( $payment_data['breakdown'] ) ) {
            $breakdown = $this->build_paypal_breakdown( $payment_data['breakdown'], $payment_data['currency'] );

            // Only add breakdown if it has items
            if ( ! empty( $breakdown ) ) {
                $amount['breakdown'] = $breakdown;

                // Whole-unit currencies: each part is rounded, so the total is their sum
                // (PayPal refuses an order whose total and breakdown differ).
                if ( $this->is_zero_decimal( $payment_data['currency'] ) ) {
                    $sum = 0;

                    foreach ( $breakdown as $key => $part ) {
                        $sum += in_array( $key, [ 'discount', 'shipping_discount' ], true ) ? - (int) $part['value'] : (int) $part['value'];
                    }

                    $amount['value'] = (string) max( 0, $sum );
                }
            }
        }

        return $amount;
    }

    /**
     * Build PayPal breakdown structure
     *
     * Converts WPUF breakdown format to PayPal API format.
     * PayPal supports: item_total, tax_total, shipping, handling, insurance, shipping_discount, discount
     *
     * @since WPUF_PRO_SINCE
     *
     * @param array  $breakdown Breakdown data from payment_data
     * @param string $currency  Currency code
     *
     * @return array PayPal breakdown structure
     */
    private function build_paypal_breakdown( $breakdown, $currency ) {
        $paypal_breakdown = [];

        // Map of WPUF breakdown keys to PayPal breakdown keys
        $breakdown_map = [
            'item_total'        => 'item_total',
            'tax_total'         => 'tax_total',
            'shipping'          => 'shipping',
            'handling'          => 'handling',
            'insurance'         => 'insurance',
            'shipping_discount' => 'shipping_discount',
            'discount'          => 'discount',
        ];

        foreach ( $breakdown_map as $wpuf_key => $paypal_key ) {
            if ( isset( $breakdown[ $wpuf_key ] ) && $breakdown[ $wpuf_key ] > 0 ) {
                $paypal_breakdown[ $paypal_key ] = [
                    'currency_code' => $currency,
                    'value'         => $this->money( $breakdown[ $wpuf_key ], $currency ),
                ];
            }
        }

        // Handle custom fees or other breakdown items not directly supported by PayPal
        // Add them to item_total
        $supported_keys = array_keys( $breakdown_map );
        foreach ( $breakdown as $key => $value ) {
            if ( ! in_array( $key, $supported_keys, true ) && is_numeric( $value ) && $value > 0 ) {
                // Add unsupported breakdown items to item_total
                if ( ! isset( $paypal_breakdown['item_total'] ) ) {
                    $paypal_breakdown['item_total'] = [
                        'currency_code' => $currency,
                        'value'         => $this->money( 0, $currency ),
                    ];
                }

                $current_item_total = (float) $paypal_breakdown['item_total']['value'];
                $paypal_breakdown['item_total']['value'] = $this->money( $current_item_total + (float) $value, $currency );
            }
        }

        return $paypal_breakdown;
    }

    /**
     * How many payments a recurring pack takes: its billing limit when one is
     * set (the plans page says "for N installments"), else 0 (until cancelled).
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Post $pack Pack
     *
     * @return int
     */
    private function billing_cycles( $pack ) {
        $pack_id = isset( $pack->ID ) ? (int) $pack->ID : 0;
        $enabled = $pack_id ? get_post_meta( $pack_id, '_enable_billing_limit', true ) : '';
        $limit   = $pack_id ? (int) get_post_meta( $pack_id, '_billing_limit', true ) : 0;

        return wpuf_is_checkbox_or_toggle_on( $enabled ) && $limit > 0 ? $limit : 0;
    }

    /**
     * A renewal of a PayPal subscription the member replaced by another pack:
     * cancel that subscription at PayPal by its own id, so it stops billing.
     * The member's current subscription is never touched.
     *
     * @since WPUF_SINCE
     *
     * @param array $info Payment info (Payment_Flow::payment_received())
     *
     * @return void
     */
    public function cancel_superseded_subscription( $info ) {
        $subscription_id = isset( $info['profile_id'] ) ? (string) $info['profile_id'] : '';

        if ( '' === $subscription_id || 'paypal' !== strtolower( (string) ( $info['payment_type'] ?? '' ) ) ) {
            return;
        }

        $access_token = $this->get_access_token();

        if ( ! $access_token ) {
            return;
        }

        $response = wp_remote_post(
            ( $this->test_mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com' ) . '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) . '/cancel',
            [
                'headers' => [
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type'  => 'application/json',
                ],
                'body'    => wp_json_encode( [ 'reason' => 'Replaced by another plan' ] ),
            ]
        );

        $code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

        wpuf_log( sprintf( 'Replaced PayPal subscription %s cancel: %s', $subscription_id, 204 === $code ? 'done' : 'failed (' . $code . ')' ), 204 === $code ? 'info' : 'error' );
    }

    /**
     * The buyer approval link of a PayPal order or subscription response:
     * "payer-action" when the order carries payment_source.paypal, "approve"
     * otherwise.
     *
     * @since WPUF_SINCE
     *
     * @param array $body Decoded PayPal response
     *
     * @return string
     */
    private function approval_url( $body ) {
        foreach ( [ 'payer-action', 'approve' ] as $rel ) {
            foreach ( (array) ( $body['links'] ?? [] ) as $link ) {
                if ( isset( $link['rel'], $link['href'] ) && $rel === $link['rel'] ) {
                    return (string) $link['href'];
                }
            }
        }

        return '';
    }

    /**
     * Currencies PayPal takes in whole units only (a decimal amount is refused).
     *
     * @since WPUF_SINCE
     *
     * @param string $currency Currency code
     *
     * @return bool
     */
    private function is_zero_decimal( $currency ) {
        return in_array( strtoupper( (string) $currency ), [ 'HUF', 'JPY', 'TWD' ], true );
    }

    /**
     * An amount as PayPal expects it: two decimals, or whole units for HUF,
     * JPY and TWD.
     *
     * @since WPUF_SINCE
     *
     * @param float|string $value    Amount
     * @param string       $currency Currency code
     *
     * @return string
     */
    private function money( $value, $currency ) {
        $decimals = $this->is_zero_decimal( $currency ) ? 0 : 2;

        return number_format( round( (float) $value, $decimals ), $decimals, '.', '' );
    }

    /**
     * Whether a PayPal subscription is the one behind the user's current pack.
     * A user who bought another pack since holds a different profile id: an
     * event of the old subscription must not overwrite the new pack. With no
     * pack left, the event applies, as before.
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id         User
     * @param string $subscription_id PayPal subscription id of the event
     *
     * @return bool
     */
    /**
     * A refund made in PayPal: the payment row of this site with the refunded
     * capture (one-time payment) or sale (subscription payment) is marked
     * `refunded` once fully refunded (Payment::record_refund()). Only a
     * completed refund counts; an id no row carries (another site on the same
     * PayPal account) is ignored.
     *
     * @since WPUF_SINCE
     *
     * @param array  $refund     Webhook resource (a refund)
     * @param string $event_type PAYMENT.CAPTURE.REFUNDED or PAYMENT.SALE.REFUNDED
     *
     * @return void
     */
    private function process_refund( array $refund, $event_type ) {
        $state = strtoupper( (string) ( $refund['status'] ?? ( $refund['state'] ?? '' ) ) );

        if ( 'COMPLETED' !== $state ) {
            return;
        }

        if ( 'PAYMENT.SALE.REFUNDED' === $event_type ) {
            $paid_id  = (string) ( $refund['sale_id'] ?? '' );
            $refunded = $refund['total_refunded_amount']['value'] ?? ( $refund['amount']['total'] ?? 0 );
        } else {
            $paid_id = '';

            // The refunded capture is the refund's "up" link (.../v2/payments/captures/{id}).
            foreach ( (array) ( $refund['links'] ?? [] ) as $link ) {
                if ( isset( $link['rel'], $link['href'] ) && 'up' === $link['rel'] && preg_match( '#/captures/([A-Za-z0-9-]+)#', $link['href'], $match ) ) {
                    $paid_id = $match[1];
                }
            }

            $refunded = $refund['seller_payable_breakdown']['total_refunded_amount']['value'] ?? ( $refund['amount']['value'] ?? 0 );
        }

        if ( '' === $paid_id ) {
            wpuf_log( 'PayPal refund skipped: the refunded payment id is missing', 'warning' );

            return;
        }

        Payment::record_refund( $paid_id, 'paypal', (float) $refunded );
    }

    private function is_current_subscription( $user_id, $subscription_id ) {
        $pack = Stores::user_packs()->read( $user_id );

        // No pack left: nothing to protect, the event applies as before.
        if ( ! is_array( $pack ) || empty( $pack['pack_id'] ) ) {
            return true;
        }

        // A pack bought another way (no profile id) or through another subscription is not this one's.
        return ! empty( $pack['profile_id'] ) && (string) $subscription_id === (string) $pack['profile_id'];
    }
}
