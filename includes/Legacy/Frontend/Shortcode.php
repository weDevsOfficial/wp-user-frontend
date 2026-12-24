<?php

namespace WeDevs\Wpuf\Legacy\Frontend;

// Classic UI (ADR 0010): develop's includes/Frontend/Shortcode.php (4.3.x) as it was; namespace and class references moved to the legacy copy. Removed with the classic UI.

class Shortcode {
    public function __construct() {
        add_action( 'init', [ $this, 'init_shortcode' ] );
    }

    /**
     * initialize the WPUF shortcodes
     *
     * @since 4.0.0
     *
     * @return void
     */
    public function init_shortcode() {
        add_shortcode( 'wpuf_dashboard', [ wpuf()->frontend->frontend_dashboard, 'shortcode' ] );
        add_shortcode( 'wpuf-registration', [ wpuf()->frontend->registration, 'registration_form' ] );
        add_shortcode( 'wpuf_form', [ wpuf()->frontend->frontend_form, 'add_post_shortcode' ] );
        add_shortcode( 'wpuf_edit', [ wpuf()->frontend->frontend_form, 'edit_post_shortcode' ] );
        add_shortcode( 'wpuf_editprofile', [ wpuf()->frontend->frontend_account, 'shortcode' ] );
        add_shortcode( 'wpuf_account', [ wpuf()->frontend->frontend_account, 'shortcode' ] );
        add_shortcode( 'wpuf-login', [ wpuf()->frontend->simple_login, 'login_form' ] );
        // Changed in develop's copy: the classic pack shortcodes (develop's Admin\Subscription frontend part).
        $subscription = new Subscription_Shortcodes();
        add_shortcode( 'wpuf_sub_info', [ $subscription, 'subscription_info' ] );
        add_shortcode( 'wpuf_sub_pack', [ $subscription, 'subscription_packs' ] );
        // Free_Loader loads it only without Pro; the shortcode works with Pro too.
        require_once WPUF_INCLUDES . '/functions/user/edit-user.php';
        add_shortcode( 'wpuf-edit-users', 'wpuf_edit_users' );
        add_shortcode( 'wpuf-meta', 'wpuf_meta_shortcode' );

        // Added for 5.0: a stopped older Pro leaves its shortcodes unregistered, as on the new UI.
        if ( ! wpuf_is_pro_active() ) {
            foreach ( [ 'wpuf_partial_restriction', 'wpuf_restrict' ] as $tag ) {
                if ( ! shortcode_exists( $tag ) ) {
                    add_shortcode( $tag, [ \WeDevs\Wpuf\Frontend\Shortcode::class, 'pro_restriction_fallback' ] );
                }
            }

            if ( ! shortcode_exists( 'wpuf_profile' ) ) {
                add_shortcode( 'wpuf_profile', [ \WeDevs\Wpuf\Frontend\Shortcode::class, 'pro_profile_fallback' ] );
            }
        }
    }
}
