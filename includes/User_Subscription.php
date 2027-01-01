<?php declare(strict_types=1);

namespace WeDevs\Wpuf;

use WeDevs\Wpuf\Platform\Stores\Stores;
use WeDevs\Wpuf\Platform\Stores\UserPackStore;

use WP_Error;/**
 * User Subscription Class
 *
 * @since 2.6.0
 */
class User_Subscription {

    /**
     * User meta: gateway ids of recurring subscriptions the member replaced by another pack.
     *
     * @since WPUF_SINCE
     */
    const SUPERSEDED = '_wpuf_superseded_subscriptions';

    /**
     * The user object
     *
     * @var WPUF_User
     */
    private $user;

    /**
     * The current subscription package
     *
     * @var array
     */
    private $pack;

    /**
     * Constructor
     *
     * @param WPUF_User $user
     */
    public function __construct( $user ) {
        $this->user = $user;

        $this->populate_data();
    }

    /**
     * Populate the subscription info into the class
     *
     * @return void
     */
    public function populate_data() {
        if ( ! $this->pack ) {
            $this->pack = Stores::user_packs()->read( $this->user->id );
        }
    }

    /**
     * Get the current pack of the user
     *
     * @return array|WP_Error
     */
    public function current_pack() {
        $pack = $this->pack;

        if ( ! isset( $this->pack['pack_id'] ) ) {
            $pack_page = get_permalink( wpuf_get_option( 'subscription_page', 'wpuf_payment' ) );

            return new WP_Error(
                'no-pack', sprintf(
                // translators: %s is the user pack page url
                    __( 'You must <a href="%s">purchase a subscription package</a> before posting', 'wp-user-frontend' ), $pack_page
                )
            );
        }

        // seems like the user has a pack, now check expiration
        if ( $this->expired() ) {
            return new WP_Error( 'expired', __( 'The subscription pack has expired. Please buy a pack.', 'wp-user-frontend' ) );
        }

        return $pack;
    }

    /**
     * Check if the current pack is expired
     *
     * @return bool
     */
    public function expired() {

        // if no data found, take it as expired
        if ( ! isset( $this->pack['expire'] ) ) {
            return true;
        }

        $expire_date = isset( $this->pack['expire'] ) ? $this->pack['expire'] : 0;
        $expired     = true;

        // phpcs:disable
        if ( 'unlimited' === strtolower( $expire_date ) || empty( $expire_date ) || -1 === intval( $expire_date ) ) {
            $expired = false;
        } elseif ( strtotime( date( 'Y-m-d', strtotime( $expire_date ) ) ) >= strtotime( date( 'Y-m-d', time() ) ) ) {
            $expired = false;
        } else {
            $expired = true;
        }
        // phpcs:disable

        return $expired;
    }

    /**
     * Check if a pack is recurring
     *
     * @return bool
     */
    public function recurring() {
        $current_pack = $this->current_pack();

        if ( is_wp_error( $current_pack ) ) {
            return false;
        }

        return 'yes' == $current_pack['recurring'];
    }

    /**
     * Check if the user has posts left on a post type
     *
     * @param string $post_type
     *
     * @return bool
     */
    public function has_post_count( $post_type ) {
        if ( isset( $this->pack['posts'] ) && isset( $this->pack['posts'][ $post_type ] ) ) {
            $count = (int) $this->pack['posts'][ $post_type ];

            if ( $count > 0 || $count === -1 ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a user has a subscription pack
     *
     * @param int $pack_id
     *
     * @return bool
     */
    public function has_pack( $pack_id ) {
        return $pack_id == $this->current_pack_id();
    }

    /**
     * update user meta
     *
     * @return string
     */
    public function update_meta( $user_meta, $key = '_wpuf_subscription_pack' ) {
        if ( UserPackStore::PACK === $key ) {
            Stores::user_packs()->write( $this->user->id, $user_meta );

            return;
        }

        update_user_meta( $this->user->id, $key, $user_meta );
    }

    /**
     * Returns the current pack ID used by the user
     *
     * @return int|false
     */
    public function current_pack_id() {
        return Stores::user_packs()->pack_id( $this->user->id );
    }

    /**
     * Assign a pack to the user
     *
     * @param int $pack_id
     */
    public function add_pack( $pack_id, $profile_id, $recurring, $status = null ) {
        if ( ! $profile_id ) {
            $profile_id = null;
        }
        $result       = '';
        $subscription = wpuf()->subscription->get_subscription( $pack_id );

        $additional_cpt_options = ! empty( $subscription->meta_value['additional_cpt_options'] ) ? $subscription->meta_value['additional_cpt_options'] : [];
        $post_type_name = isset( $subscription->meta_value['post_type_name'] ) && is_array( $subscription->meta_value['post_type_name'] ) ? $subscription->meta_value['post_type_name'] : [];

        if ( $this->user->id && $subscription ) {
            $user_meta = [
                'pack_id'             => $pack_id,
                'posts'               => array_merge( $post_type_name, $additional_cpt_options ),
                'total_feature_item'  => $subscription->meta_value['_total_feature_item'],
                'remove_feature_item' => $subscription->meta_value['_remove_feature_item'],
                'status'              => $status,
            ];

            if ( ! empty( $subscription->meta_value['recurring_pay'] ) && wpuf_is_checkbox_or_toggle_on( $subscription->meta_value['recurring_pay'] ) ) {
                $user_meta['expire']     = '';
                $user_meta['profile_id'] = $profile_id;
                $user_meta['recurring']  = 'yes';
            } else {
                $period_type            = $subscription->meta_value['expiration_period'];
                $period_number          = $subscription->meta_value['expiration_number'];
                // The date only for a real duration: a pack with no expiry stores none, and
                // date( 'd-m-Y', strtotime( '+s' ) ) was date( false ), a TypeError on PHP 8.
                $expires_at             = ( empty( $period_number ) || '-1' === (string) $period_number ) ? false : strtotime( '+' . $period_number . $period_type . 's' );
                $expired                = $expires_at ? wpuf_date2mysql( gmdate( 'd-m-Y', $expires_at ) ) : 'unlimited';
                $user_meta['expire']    = $expired;
                $user_meta['recurring'] = 'no';
            }

            $user_meta = apply_filters( 'wpuf_new_subscription', $user_meta, $this->user->id, $pack_id, $recurring );

            if ( wpuf_is_checkbox_or_toggle_on( $subscription->_enable_post_expiration ) ) {
                $user_meta['_enable_post_expiration']    = $subscription->_enable_post_expiration;
                $user_meta['_post_expiration_time']      = $subscription->_post_expiration_time;
                $user_meta['_expired_post_status']       = $subscription->_expired_post_status;
                $user_meta['_enable_mail_after_expired'] = $subscription->_enable_mail_after_expired;
                $user_meta['_post_expiration_message']   = $subscription->_post_expiration_message;
            }

            $this->remember_superseded_subscription( $user_meta );
            $this->update_meta( $user_meta );

            if ( ! $this->is_free_pack( $pack_id ) ) {
                $result = Stores::transactions()->latest_for_pack( $this->user->id, $pack_id );
            }

            if ( $result ) {
                $table_data = [
                    'user_id'               => $this->user->id,
                    'name'                  => $this->user->user->data->display_name,
                    'subscribtion_id'       => $pack_id,
                    'subscribtion_status'   => $status,
                    'gateway'               => isset( $result->payment_type ) ? $result->payment_type : 'bank',
                    'transaction_id'        => isset( $result->transaction_id ) ? $result->transaction_id : 'NA',
                    'starts_from'           => date( 'd-m-Y' ), // phpcs:ignore
                    'expire'                => $user_meta['expire'] == '' ? 'recurring' : $user_meta['expire'],
                ];

                Stores::subscribers()->insert( $table_data );
            }

            if ( self::is_free_pack( $pack_id ) ) {
                wpuf()->subscription->insert_free_pack_subscribers( $pack_id, $this->user );
            }
        }
    }

    /**
     * Delete the subscription pack of the user (a recurring PayPal pack is
     * cancelled at PayPal too).
     *
     * @deprecated WPUF_SINCE Use \WeDevs\Wpuf\Admin\Subscriptions\User_Profile::remove_user_pack().
     *
     * @return void
     */
    public function delete_pack() {
        _deprecated_function( __METHOD__, 'WPUF_SINCE', '\\WeDevs\\Wpuf\\Admin\\Subscriptions\\User_Profile::remove_user_pack()' );

        \WeDevs\Wpuf\Admin\Subscriptions\User_Profile::remove_user_pack( $this->user->id );
    }

    /**
     * Determine if the user has used a Free pack before
     *
     * @param int $pack_id
     *
     * @return bool
     */
    public function used_free_pack( $pack_id ) {
        return isset( Stores::user_packs()->free_packs_used( $this->user->id )[ $pack_id ] );
    }

    /**
     * Add a Free used pack to the user account
     *
     * @param int $pack_id
     */
    public function add_free_pack( $user_id, $pack_id ) {
        Stores::user_packs()->mark_free_pack_used( $user_id, $pack_id );
    }

    public function pack_info( $form_id ) {
        $form             = new Admin\Forms\Form( $form_id );
        $payment_options  = $form->is_charging_enabled();

        if ( ! $payment_options || ! is_user_logged_in() ) {
            return;
        }

        ob_start();

        if ( $this->current_pack_id() ) {
            return;
        }

        $pack = wpuf()->subscription->get_subscription( $this->current_pack_id() );

        $details_meta = wpuf()->subscription->get_details_meta_value();

        $billing_amount = ( intval( $pack->meta_value['billing_amount'] ) > 0 ) ? $details_meta['symbol'] . $pack->meta_value['billing_amount'] : __( 'Free', 'wp-user-frontend' );

        if ( isset( $pack->meta_value['recurring_pay'] ) && wpuf_is_checkbox_or_toggle_on( $pack->meta_value['recurring_pay'] ) ) {
            $recurring_des = sprintf( 'For each %s %s', $pack->meta_value['billing_cycle_number'], Admin\Subscription::get_cycle_label( $pack->meta_value['cycle_period'], $pack->meta_value['billing_cycle_number'] ), $pack->meta_value['trial_duration_type'] );
            $recurring_des .= ! empty( $pack->meta_value['billing_limit'] ) ? sprintf( ', for %s installments', $pack->meta_value['billing_limit'] ) : '';
            $recurring_des = $recurring_des;
        } else {
            $recurring_des = '';
        } ?>
        <div class="wpuf_sub_info">
            <h3><?php esc_html_e( 'Subscription Details', 'wp-user-frontend' ); ?></h3>
            <div class="wpuf-text">
                <div><strong><?php esc_html_e( 'Subcription Name: ', 'wp-user-frontend' ); ?></strong><?php echo esc_html( $pack->post_title ); ?></div>
                <div>
                    <strong><?php esc_html_e( 'Package & billing details: ', 'wp-user-frontend' ); ?></strong>

                    <div class="wpuf-pricing-wrap">
                        <div class="wpuf-sub-amount">
                            <?php echo esc_html( $billing_amount ); ?>
                            <?php echo esc_html( $recurring_des ); ?>
                        </div>
                    </div>

                </div>
                <div>
                    <strong><?php esc_html_e( 'Remaining post: ', 'wp-user-frontend' ); ?></strong>
                    <?php
                    foreach ( $this->pack['posts'] as $key => $value ) {
                        $value = intval( $value );

                        if ( $value === 0 ) {
                            continue;
                        }

                        $post_type_obj = get_post_type_object( $key );

                        if ( ! $post_type_obj ) {
                            continue;
                        }
                        $value = ( '-1' === $value ) ? __( 'Unlimited', 'wp-user-frontend' ) : $value;
                        ?>
                        <div><?php echo esc_html( $post_type_obj->labels->name . ': ' . $value ); ?></div>
                        <?php
                    }
                    ?>
                </div>
                <?php
                if ( $this->pack['recurring'] != 'yes' ) {
                    if ( ! empty( $this->pack['expire'] ) ) {
                        $expire = ( $this->pack['expire'] == 'unlimited' ) ? ucfirst( 'unlimited' ) : wpuf_date2mysql( $this->pack['expire'] );
                        ?>
                        <div class="wpuf-expire">
                            <strong><?php esc_html_e( 'Expire date:', 'wp-user-frontend' ); ?></strong> <?php echo esc_html( wpuf_get_date( $expire ) ); ?>
                        </div>
                        <?php
                    }
                }
                ?>
            </div>
            <?php
            if ( wpuf_is_checkbox_or_toggle_on( $this->pack['recurring'] ) ) {
                ?>
                <form action="" method="post">
                    <?php wp_nonce_field( 'wpuf_cancel_pay', 'wpuf_payment_cancel' ); ?>
                    <input type="hidden" name="user_id" value="<?php echo esc_attr( $this->user->id ); ?>">
                    <input type="hidden" name="action" value="wpuf_cancel_pay">
                    <input type="hidden" name="gateway" value="paypal">
                    <input type="submit" name="wpuf_payment_cancel_submit" value="cancel">
                </form>
                <?php $subscription_page = wpuf_get_option( 'subscription_page', 'wpuf_payment' ); ?>
                <a href="<?php echo esc_attr( get_permalink( $subscription_page ) ); ?>"><?php esc_html_e( 'Change', 'wp-user-frontend' ); ?></a>
                <?php
            }
            echo wp_kses_post( '</div>' );

            $content = ob_get_clean();

            return apply_filters( 'wpuf_sub_info', $content, $this->user, $this->pack, $pack );
    }

    /**
     * Reset the post count of a subscription of a user
     *
     * @since 2.3.11
     *
     * @param $post_id
     * @param $form_id
     * @param $form_settings
     * @param $form_vars
     */
    public function reset_subscription_data( $post_id, $form_id, $form_settings, $form_vars ) {
        global $userdata;

        // Only a form that charges uses the pack: a free form neither checks nor uses it (wpuf-pro#2021).
        if ( $form_id && ! ( new \WeDevs\Wpuf\Admin\Forms\Form( $form_id ) )->is_charging_enabled() ) {
            return;
        }

        $sub_info  = $this->pack;
        $post_type = isset( $form_settings['post_type'] ) ? $form_settings['post_type'] : 'post';
        $count     = isset( $sub_info['posts'][ $post_type ] ) ? intval( $sub_info['posts'][ $post_type ] ) : 0;

        // decrease the post count, if not umlimited
        $wpuf_post_status = Stores::submissions()->quota_flag( $post_id );

        if ( $wpuf_post_status != 'published' && $wpuf_post_status != 'new_draft' ) {
            if ( $count > 0 ) {
                $sub_info['posts'][ $post_type ] = $count - 1;
            }

            $sub_info = $this->handle_featured_item( $post_id, $sub_info );

            $this->update_meta( $sub_info );

            Stores::submissions()->set_quota_flag( $post_id, 'new_draft' );
        }
    }

    /**
     * Checks against the user, if he is valid for posting new post
     *
     * @global object $userdata
     *
     * @return bool
     */
    public function has_error( $form_settings = null ) {
        if ( ! $this->current_pack_id() ) {
            return false;
        }

        $user_sub_meta         = $this->pack;
        $fallback_ppp_enable   = isset( $form_settings['fallback_ppp_enable'] ) ? $form_settings['fallback_ppp_enable'] : 'false';
        $form_post_type        = isset( $form_settings['post_type'] ) ? $form_settings['post_type'] : 'post';
        $post_count            = isset( $user_sub_meta['posts'][ $form_post_type ] ) ? $user_sub_meta['posts'][ $form_post_type ] : 0;

        if ( isset( $user_sub_meta['recurring'] ) && wpuf_is_checkbox_or_toggle_on( $user_sub_meta['recurring'] ) ) {

            // user has recurring subscription
            if ( $post_count > 0 || $post_count == '-1' ) {
                return false;
            } elseif ( $post_count <= 0 && wpuf_is_checkbox_or_toggle_on( $fallback_ppp_enable ) ) {
                return true;
            } else {
                return true;
            }
        } else {
            $expire = isset( $user_sub_meta['expire'] ) ? $user_sub_meta['expire'] : 0;

            if ( strtolower( $expire ) == 'unlimited' || empty( $expire ) ) {
                $expire_status = false;
            } elseif ( ( strtotime( date( 'Y-m-d', strtotime( $expire ) ) ) >= strtotime( date( 'Y-m-d', time() ) ) ) && ( $post_count > 0 || $post_count == '-1' ) ) { // phpcs:ignore
                $expire_status = false;
            } else {
                $expire_status = true;
            }

            if ( $post_count > 0 || $post_count == '-1' ) {
                $post_count_status = false;
            } elseif ( $post_count <= 0 && wpuf_is_checkbox_or_toggle_on( $fallback_ppp_enable ) ) {
                $post_count_status = false;
            } else {
                $post_count_status = true;
            }

            if ( $expire_status || $post_count_status ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks if a pack is Free
     *
     * @since 2.8.0
     *
     * @param $pack_id
     *
     * @return bool
     */
    public static function is_free_pack( $pack_id ) {
        $subs           = wpuf()->subscription;
        $pack           = $subs->get_subscription( $pack_id );
        $billing_amount = ( $pack->meta_value['billing_amount'] >= 0 && ! empty( $pack->meta_value['billing_amount'] ) ) ? $pack->meta_value['billing_amount'] : false;

        if ( $billing_amount === false ) {
            return true;
        }

        return false;
    }

    /**
     * Get Expiration Message
     *
     * @since 2.8.8
     *
     * @param $pack_id
     *
     * @return string
     */
    public function get_subscription_exp_msg( $pack_id ) {
        $sub_pack  = wpuf()->subscription->get_subscription( $pack_id );
        $sub_info  = $this->pack;

        $exp_message = ! empty( $sub_pack->meta_value['_post_expiration_message'] ) ? $sub_pack->meta_value['_post_expiration_message'] : $sub_info['_post_expiration_message'];

        return $exp_message;
    }

    /**
     * Handle feature item count for add, edit
     *
     * @param $post_id
     * @param $sub_info
     *
     * @return array
     */
    public function handle_featured_item( $post_id, $sub_info ) {
        $featured_count = ! empty( $sub_info['total_feature_item'] ) ? intval( $sub_info['total_feature_item'] ) : 0;
        $stickies       = get_option( 'sticky_posts' );
        $is_featured    = in_array( intval( $post_id ), $stickies, true );
        // Ticked only when the checkbox value is there: an empty value (a client
        // that always sends the key) is "not ticked", like a missing key.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the form submit checked the nonce before this runs.
        $wants_featured = isset( $_POST['is_featured_item'] ) && '' !== sanitize_text_field( wp_unslash( $_POST['is_featured_item'] ) );

        if ( $featured_count > 0 && $wants_featured && ! $is_featured ) {
            stick_post( $post_id );
            $sub_info['total_feature_item'] = $featured_count - 1;
            // Remember that the pack featured it: only such a post gives the feature back.
            update_post_meta( $post_id, '_wpuf_pack_featured', 1 );
        }

        // An admin's sticky post is not the pack's: unticking it neither unsticks it nor refunds a feature.
        // The last feature comes back too (none left). An unlimited pack (-1) keeps its value,
        // and without a pack ('' or the text 'Cancel') there is nothing to give back to.
        if ( ! $wants_featured && $is_featured && get_post_meta( $post_id, '_wpuf_pack_featured', true ) ) {
            if ( is_array( $sub_info ) && $featured_count >= 0 ) {
                $sub_info['total_feature_item'] = $featured_count + 1;
            }

            unstick_post( $post_id );
            delete_post_meta( $post_id, '_wpuf_pack_featured' );
        }

        return $sub_info;
    }


    /**
     * A recurring pack replaced by a pack of another subscription (or a
     * one-time pack): the old subscription id is remembered as superseded,
     * so its later renewals never put the old pack back
     * (Payment_Flow::payment_received()).
     *
     * @since WPUF_SINCE
     *
     * @param array $new_meta The pack about to be stored
     *
     * @return void
     */
    private function remember_superseded_subscription( array $new_meta ) {
        $old = Stores::user_packs()->read( $this->user->id );

        if ( ! is_array( $old ) || empty( $old['profile_id'] ) || ! isset( $old['recurring'] ) || ! wpuf_is_checkbox_or_toggle_on( $old['recurring'] ) ) {
            return;
        }

        $old_id = (string) $old['profile_id'];

        if ( isset( $new_meta['profile_id'] ) && $old_id === (string) $new_meta['profile_id'] ) {
            return;
        }

        $superseded   = (array) get_user_meta( $this->user->id, self::SUPERSEDED, true );
        $superseded[] = $old_id;

        update_user_meta( $this->user->id, self::SUPERSEDED, array_slice( array_values( array_unique( array_filter( $superseded ) ) ), -20 ) );

        /**
         * A member's recurring subscription was replaced by another pack.
         *
         * @since WPUF_SINCE
         *
         * @param int    $user_id         Member
         * @param string $subscription_id Gateway id of the replaced subscription
         * @param array  $old_pack        The replaced user pack
         */
        do_action( 'wpuf_subscription_superseded', $this->user->id, $old_id, $old );
    }

    /**
     * Whether a gateway subscription id belongs to a pack the member replaced.
     *
     * @since WPUF_SINCE
     *
     * @param string $subscription_id Gateway subscription id
     *
     * @return bool
     */
    public function is_superseded_subscription( $subscription_id ) {
        return '' !== (string) $subscription_id && in_array( (string) $subscription_id, (array) get_user_meta( $this->user->id, self::SUPERSEDED, true ), true );
    }
}
