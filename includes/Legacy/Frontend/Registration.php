<?php

namespace WeDevs\Wpuf\Legacy\Frontend;

// Classic UI (ADR 0010): develop's includes/Frontend/Registration.php (4.3.x) as it was; namespace and class references moved to the legacy copy. Removed with the classic UI.

use WeDevs\Wpuf\Encryption_Helper;
use WP_Error;
use WP_User;
use WP_User_Frontend;

/**
 * Registration handler class
 *
 * @since 2.5.8
 */
class Registration {
    private $registration_errors = [];

    private $messages = [];

    public $atts = [];

    public $userrole = '';

    public function __construct() {
        add_action( 'init', [ $this, 'process_registration' ] );
        add_action( 'init', [ $this, 'wp_registration_page_redirect' ] );
        add_action( 'template_redirect', [ $this, 'registration_page_redirects' ] );
        add_filter( 'register_url', [ $this, 'get_registration_url' ] );
        add_filter( 'wpuf_registration_redirect', [ $this, 'redirect_to_payment_page' ], 10, 2 );
    }

    /**
     * Is override enabled
     *
     * @return bool
     */
    public function is_override_enabled() {
        $override = wpuf_get_option( 'register_link_override', 'wpuf_profile', 'off' );
        if ( $override !== 'on' ) {
            return false;
        }

        return true;
    }

    /**
     * Get action url based on action type
     *
     * @param string $action
     * @param string $redirect_to url to redirect to
     *
     * @return string
     */
    public function get_action_url( $action = 'registration', $redirect_to = '' ) {
        $root_url = $this->get_registration_url();
        switch ( $action ) {
            case 'register':
                return $this->get_registration_url();
                break;
            default:
                if ( empty( $redirect_to ) ) {
                    return $root_url;
                }

                return add_query_arg( [ 'redirect_to' => urlencode( $redirect_to ) ], $root_url );
                break;
        }
    }

    /**
     * Get registration page url
     *
     * @return bool|string
     */
    public function get_registration_url( $register_url = null ) {
        $register_link_override = wpuf_get_option( 'register_link_override', 'wpuf_profile', false );
        $page_id                = wpuf_get_option( 'reg_override_page', 'wpuf_profile', false );
        if ( $register_link_override === 'off' ) {
            return $register_url;
        }
        if ( ! $page_id ) {
            return false;
        }
        $url = get_permalink( $page_id );

        return apply_filters( 'wpuf_register_url', $url, $page_id );
    }

    /**
     * Get actions links for displaying in forms
     *
     * @param array $args
     *
     * @return string
     */
    public function get_action_links( $args = [] ) {
        $defaults = [
            'register' => true,
        ];
        $args  = wp_parse_args( $args, $defaults );
        $links = [];
        if ( $args['register'] && get_option( 'users_can_register' ) ) {
            $links[] = sprintf(
                '<a href="%s">%s</a>', $this->get_action_url( 'register' ), esc_html__( 'Register', 'wp-user-frontend' )
            );
        }

        return implode( ' | ', $links );
    }

    /**
     * Shows the registration form
     *
     * @return string
     */
    public function registration_form( $atts ) {
        $atts = shortcode_atts(
            [
                'role' => '',
            ], $atts
        );
        // Changed in develop's copy: the role is honoured only for posts by users who may promote users.
        $userrole = wpuf_registration_shortcode_role( $atts['role'] );
        $user_nonce  = base64_encode( random_bytes( Encryption_Helper::get_encryption_nonce_length() ) );
        $roleencoded = wpuf_encryption( $userrole, $user_nonce );
        $reg_page = $this->get_registration_url();

        if ( false === $reg_page ) {
            return '';
        }
        ob_start();
        if ( is_user_logged_in() ) {
            wpuf_legacy_load_template(
                'logged-in.php', [
                    'user' => wp_get_current_user(),
                ]
            );
        } else {
            $queries = wp_unslash( $_GET );
            array_walk(
                $queries, function ( &$a ) {
					$a = sanitize_text_field( $a );
				}
            );
            $args = [
                'action_url' => add_query_arg( $queries, $reg_page ),
                'userrole'   => $roleencoded,
                'user_nonce' => $user_nonce,
            ];
            wpuf_legacy_load_template( 'registration-form.php', $args );
        }

        return ob_get_clean();
    }

    /**
     * Whether a role may be assigned by frontend registration
     *
     * The role a form offers is configurable — sites legitimately register
     * contributors, authors, editors and marketplace roles such as Dokan's or
     * WooCommerce's shop_manager — so this is deliberately not an allow-list of
     * role names, which would break those installs. It only refuses roles that
     * could take the site over, whatever they are named.
     *
     * @since 4.3.12
     *
     * @param string $role Role slug decoded from the submitted registration form.
     *
     * @return bool
     */
    protected function is_role_allowed_for_registration( $role ) {
        if ( 'administrator' === $role ) {
            return false;
        }

        $role_object = get_role( $role );

        if ( ! $role_object ) {
            return false;
        }

        // Capabilities that amount to control of the site: running code on it (plugin,
        // theme and core install/update/edit), changing its settings, or promoting
        // yourself. A role holding any of them is never handed out by a public
        // registration form, whatever the form was configured with.
        //
        // Deliberately *not* listed: unfiltered_html, which the stock editor role holds,
        // and edit_users, which some marketplace plugins grant to store-manager roles.
        // Including either would refuse roles sites legitimately register into. Verified
        // against a WooCommerce + Dokan install: no non-administrator role holds any
        // capability in this list.
        $default_site_control_caps = [
            'manage_options',
            'activate_plugins',
            'install_plugins',
            'update_plugins',
            'edit_plugins',
            'edit_themes',
            'update_core',
            'edit_files',
            'promote_users',
            'manage_network',
        ];

        $site_control_caps = apply_filters(
            'wpuf_registration_forbidden_capabilities',
            $default_site_control_caps
        );

        // A third-party filter returning a non-array must not fatal here, and returning
        // empty must not silently turn the check off.
        $site_control_caps = ! empty( $site_control_caps ) && is_array( $site_control_caps )
            ? $site_control_caps
            : $default_site_control_caps;

        foreach ( $site_control_caps as $capability ) {
            if ( ! empty( $role_object->capabilities[ $capability ] ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Process registration form
     *
     * @return void
     */
    public function process_registration() {
        if ( ! empty( $_POST['wpuf_registration'] ) && ! empty( $_POST['_wpnonce'] ) ) {
            $userdata = [];
            $user     = '';
            $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';

            if ( ! wp_verify_nonce( $nonce, 'wpuf_registration_action' ) ) {
                return;
            }

            // The registration form only ever renders for logged-out visitors, so a
            // request arriving with an authenticated session did not come from it.
            //
            // This guard is what actually stops the reported session fixation: the nonce
            // cannot, because wp_nonce_field() on a logged-out-only template mints it at
            // user id 0 with an empty session token, so every anonymous visitor is served
            // the same value and it stays valid for around a day. Anyone can fetch the
            // page once and embed that value in a cross-site form. Without this check the
            // handler runs on init for a logged-in victim, and the autologin below then
            // clears their session and hands their browser a cookie for the account it
            // just created.
            //
            // Reported by Yaswanth Reddy Sunkara (WPScan).
            if ( is_user_logged_in() ) {
                return;
            }

            // Honour the site's registration setting on the account-creation path,
            // the same way the Register link in get_action_links() already does.
            // Without this, a POST to the init-hooked handler creates an account
            // even when registration is switched off. WordPress maps
            // users_can_register onto the network setting on multisite.
            // Reported by Murad Akhmedov (WPScan).
            if ( ! get_option( 'users_can_register' ) ) {
                return;
            }
            $validation_error = new WP_Error();
            $reg_fname  = isset( $_POST['reg_fname'] ) ? sanitize_text_field( wp_unslash( $_POST['reg_fname'] ) ) : '';
            $reg_lname  = isset( $_POST['reg_lname'] ) ? sanitize_text_field( wp_unslash( $_POST['reg_lname'] ) ) : '';
            $reg_email  = isset( $_POST['reg_email'] ) ? sanitize_email( wp_unslash( $_POST['reg_email'] ) ) : '';
            $pwd1       = isset( $_POST['pwd1'] ) ? sanitize_text_field( wp_unslash( $_POST['pwd1'] ) ) : '';
            $pwd2       = isset( $_POST['pwd2'] ) ? sanitize_text_field( wp_unslash( $_POST['pwd2'] ) ) : '';
            $log        = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
            $urhidden   = isset( $_POST['urhidden'] ) ? sanitize_text_field( wp_unslash( $_POST['urhidden'] ) ) : '';
            $user_nonce = isset( $_POST['user_nonce'] ) ? sanitize_text_field(
                wp_unslash( $_POST['user_nonce'] )
            ) : '';
            $validation_error = apply_filters(
                'wpuf_process_registration_errors', $validation_error, $reg_fname, $reg_lname, $reg_email, $log, $pwd1,
                $pwd2
            );
            if ( $validation_error->get_error_code() ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . $validation_error->get_error_message();

                return;
            }
            if ( empty( $reg_fname ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'First name is required.', 'wp-user-frontend' );

                return;
            }
            if ( empty( $reg_lname ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'Last name is required.', 'wp-user-frontend' );

                return;
            }
            if ( empty( $reg_email ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'Email is required.', 'wp-user-frontend' );

                return;
            }
            if ( empty( $log ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'Username is required.', 'wp-user-frontend' );

                return;
            }
            if ( empty( $pwd1 ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'Password is required.', 'wp-user-frontend' );

                return;
            }
            if ( empty( $pwd2 ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'Confirm Password is required.', 'wp-user-frontend' );

                return;
            }
            if ( $pwd1 !== $pwd2 ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'Passwords are not same.', 'wp-user-frontend' );

                return;
            }
            if ( get_user_by( 'login', $log ) ) {
                $this->registration_errors[] = '<strong>' . esc_html__(
                    'Error', 'wp-user-frontend'
                ) . ':</strong> ' . esc_html__( 'A user with same username already exists.', 'wp-user-frontend' );

                return;
            }
            if ( is_email( $log ) ) {
                $user = get_user_by( 'email', $log );
            }
            if ( $user && apply_filters( 'wpuf_get_username_from_email', true ) ) {
                if ( isset( $user->user_login ) ) {
                    $userdata['user_login'] = $user->user_login;
                } else {
                    $this->registration_errors[] = '<strong>' . esc_html__(
                        'Error', 'wp-user-frontend'
                    ) . ':</strong> ' . esc_html__(
                        'A user could not be found with this email address.',
                        'wp-user-frontend'
                    );

                    return;
                }
            } else {
                $userdata['user_login'] = $log;
            }
            $dec_role               = wpuf_decryption( $urhidden, $user_nonce );
            $userdata['first_name'] = $reg_fname;
            $userdata['last_name']  = $reg_lname;
            $userdata['user_email'] = $reg_email;
            $userdata['user_pass']  = $pwd1;
            if ( get_role( $dec_role ) ) {
                $userdata['role'] = empty( $dec_role ) || ! $this->is_role_allowed_for_registration( $dec_role )
                    ? get_option( 'default_role' )
                    : $dec_role;
            }
            $user = wp_insert_user( $userdata );
            if ( is_wp_error( $user ) ) {
                $this->registration_errors[] = $user->get_error_message();

                return;
            } else {
                $wpuf_user  = new WP_User( $user );
                $user_login = stripslashes( $wpuf_user->user_login );
                $user_email = stripslashes( $wpuf_user->user_email );
                $blogname   = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
                $message = sprintf(
                            /* translators: %s: site name */
                    esc_html__( 'New user registration on your site %s:', 'wp-user-frontend' ),
                    get_option( 'blogname' )
                ) . "\r\n\r\n";
                /* translators: %s: username */
                $message .= sprintf( esc_html__( 'Username: %s', 'wp-user-frontend' ), $user_login ) . "\r\n\r\n";
                /* translators: %s: email */
                $message .= sprintf( esc_html__( 'E-mail: %s', 'wp-user-frontend' ), $user_email ) . "\r\n";
                $subject = 'New User Registration';
                $subject = apply_filters( 'wpuf_default_reg_admin_mail_subject', $subject );
                $message = apply_filters( 'wpuf_default_reg_admin_mail_body', $message );

                wp_mail(
                    get_option( 'admin_email' ),
                    sprintf(
                        /* translators: %s %s: site name subject*/
                        esc_html__( '[%1$s] %2$s', 'wp-user-frontend' ),
                        $blogname, $subject
                    ), $message
                );
                /* translators: %s: username */
                $message = sprintf( esc_html__( 'Hi, %s', 'wp-user-frontend' ), $user_login ) . "\r\n";
                $message .= 'Congrats! You are Successfully registered to ' . $blogname . "\r\n\r\n";
                $message .= 'Thanks';
                $subject = 'Thank you for registering';
                $subject = apply_filters( 'wpuf_default_reg_mail_subject', $subject );
                $message = apply_filters( 'wpuf_default_reg_mail_body', $message );

                wp_mail(
                    $user_email, sprintf(
                        /* translators: %s %s: site name subject*/
                        esc_html__( '[%1$s] %2$s', 'wp-user-frontend' ),
                        $blogname, $subject
                    ),
                    $message
                );
            }
            $autologin_after_registration = wpuf_get_option( 'autologin_after_registration', 'wpuf_profile', 'on' );

            // Autologin may only run when the submission came from a page on this
            // site, which is the one thing that ties the request to the browser
            // that is about to receive the cookie. The nonce cannot: on a
            // logged-out-only template it is minted at user id 0 with an empty
            // session token, so every anonymous visitor is served the same value
            // and anyone can embed it in a cross-site form. is_user_logged_in()
            // above cannot either: a cross-site POST sends no cookies under the
            // SameSite=Lax default, so it reads as a logged-out request while the
            // response still lands in the victim's browser, clearing their session
            // and logging them into the account just created.
            //
            // The registration itself is unaffected: a submission we cannot
            // attribute to this browser still creates the account, it just does
            // not get an authentication cookie.
            //
            // CVE-2026-17564, reported by Yaswanth Reddy Sunkara.
            if ( $autologin_after_registration === 'on' && wpuf_is_same_origin_request() ) {
                wp_clear_auth_cookie();
                wp_set_current_user( $user );
                wp_set_auth_cookie( $user );
            }
            if ( is_wp_error( $user ) ) {
                $this->registration_errors[] = $user->get_error_message();

                return;
            } else {
                if ( ! empty( $_POST['redirect_to'] ) ) {
                    $redirect = sanitize_text_field( wp_unslash( $_POST['redirect_to'] ) );
                } else {
                    $redirect = $this->get_registration_url() . '?success=yes';
                }
                wp_safe_redirect( apply_filters( 'wpuf_registration_redirect', $redirect, $user ) );
                exit;
            }
        }
    }

    /**
     * Redirect to registration page
     *
     * @return void
     */
    public function wp_registration_page_redirect() {
        global $pagenow;
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        if ( ! is_admin() && $pagenow === 'wp-login.php' && $action === 'register' ) {
            if ( wpuf_get_option( 'register_link_override', 'wpuf_profile' ) !== 'on' ) {
                return;
            }
            $reg_page = get_permalink( wpuf_get_option( 'reg_override_page', 'wpuf_profile', false ) );
            wp_redirect( $reg_page );
            exit;
        }
    }

    /**
     * Redirect to subscription page
     *
     * @since 3.3.0
     *
     * @return void
     */
    public function registration_page_redirects() {

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        if ( false !== strpos( $request_uri, 'sitemap.xml' ) || false !== strpos( $request_uri, '.xml' ) ) {
            return;
        }

        global $post;
        $registration_page = wpuf_get_option( 'reg_override_page', 'wpuf_profile' );
        if ( ! isset( $post->ID ) || $post->ID !== absint( $registration_page ) ) {
            return;
        }
        // Choose subscription pack first then register
        if ( $this->is_activated_subscription_on_registration() ) {
            $subscription_page_id = wpuf_get_option( 'subscription_page', 'wpuf_payment' );
            if ( empty( $subscription_page_id ) ) {
                WP_User_Frontend::log(
                    'subscription-on-registration',
                    esc_html__( 'Subscription Page settings not set in admin settings', 'wp-user-frontend' )
                );

                return;
            }
            if ( isset( $_GET['type'] ) && 'wpuf_sub' === $_GET['type'] && ! empty( $_GET['pack_id'] ) ) {
                return;
            }
            wp_safe_redirect( get_permalink( $subscription_page_id ) );
            exit;
        }
    }

    /**
     * Show errors on the form
     *
     * @return void
     */
    public function show_errors() {
        /**
         * Filter the allowed html for registration error notice
         *
         * @since 3.3.0
         *
         * @param array $allowed_html
         */
        $allowed_html = apply_filters(
            'wpuf_registration_errors_allowed_html', [
                'strong' => [],
            ]
        );
        if ( $this->registration_errors ) {
            foreach ( $this->registration_errors as $error ) {
                printf(
                    '<div class="wpuf-error">%s</div>', wp_kses( $error, $allowed_html )
                );
            }
        }
    }

    /**
     * Show messages on the form
     *
     * @return void
     */
    public function show_messages() {
        if ( $this->messages ) {
            foreach ( $this->messages as $message ) {
                printf( '<div class="wpuf-message">%s</div>', esc_html( $message ) );
            }
        }
    }

    /**
     * Get a posted value for showing in the form field
     *
     * @param string $key
     *
     * @return string
     */
    public static function get_posted_value( $key ) {
        $get = wp_unslash( $_GET );
        if ( isset( $_REQUEST[ $key ] ) ) {
            $required_key = sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );

            return $required_key;
        }

        return '';
    }

    /**
     * Check if subscription need to be selected before registration
     *
     * Settings could be found under Payments section in WPUF admin settings.
     *
     * @since 3.3.0
     *
     * @return bool
     */
    public function is_activated_subscription_on_registration() {
        $enable_payment        = wpuf_get_option( 'enable_payment', 'wpuf_payment' );
        $register_subscription = wpuf_get_option( 'register_subscription', 'wpuf_payment' );
        if ( wpuf_validate_boolean( $enable_payment ) && wpuf_validate_boolean( $register_subscription ) ) {
            return true;
        }

        return false;
    }

    /**
     * Filter the redirect page url to payment page
     *
     * @since 3.3.0
     *
     * @param string $redirect
     * @param int    $user
     *
     * @return string
     */
    public function redirect_to_payment_page( $redirect, $user ) {
        $get = wp_unslash( $_GET );
        if ( isset( $get['type'] ) && 'wpuf_sub' === $get['type'] && ! empty( $get['pack_id'] ) && $user ) {
            $payment_page_id = wpuf_get_option( 'payment_page', 'wpuf_payment' );
            $payment_page    = get_permalink( $payment_page_id );
            if ( $payment_page ) {
                $redirect = add_query_arg(
                    [
                        'action'  => 'wpuf_pay',
                        'user_id' => $user,
                        'type'    => 'pack',
                        'pack_id' => $get['pack_id'],
                    ], $payment_page
                );
            }
        }

        return $redirect;
    }
}
