<?php

namespace WeDevs\Wpuf\Free;

use WeDevs\Wpuf\Frontend\Login\Login_Schema;
use WeDevs\Wpuf\Frontend\Renderer;
use WeDevs\Wpuf\Render_Form;
use WeDevs\Wpuf\WPUF_User;
use WP_Error;
use WP_User;

/**
 * Login and forgot password handler class
 *
 * @since 2.2
 *
 * @author Tareq Hasan <tareq@wedevs.com>
 */
class Simple_Login {
    private $login_errors = [];

    private $messages = [];

    /**
     * Cloudflare Turnstile messages
     *
     * @var array
     */
    private $cf_messages = [];

    private static $_instance;

    /**
     * Whether this request printed a login-required message, see login_popup()
     *
     * @var bool
     */
    private static $login_message_printed = false;

    /**
     * True while a WPUF login form signs in: its reCAPTCHA was checked before
     * wp_signon(). Shared with the classic copy, which hooks the same filter.
     *
     * @since WPUF_SINCE
     *
     * @var bool
     */
    public static $form_sign_in = false;

    public function __construct() {
        add_action( 'init', [ $this, 'process_login' ] );
        add_action( 'init', [ $this, 'process_logout' ] );
        add_action( 'init', [ $this, 'process_reset_password' ] );

        add_action( 'init', [ $this, 'wp_login_page_redirect' ] );
        add_action( 'init', [ $this, 'activation_user_registration' ] );
        add_action( 'wp_footer', [ $this, 'login_popup' ] );
        add_filter( 'the_content', [ __CLASS__, 'detect_login_message' ], PHP_INT_MAX );
        add_action( 'login_form', [ $this, 'add_custom_fields' ] );
        add_filter( 'login_form_middle', [ $this, 'add_custom_fields_to_login_form' ] );
        add_action( 'login_enqueue_scripts', [ $this, 'login_form_scripts' ] );
        add_filter( 'wp_authenticate_user', [ $this, 'validate_custom_fields' ], 10, 2 );

        // URL filters
        add_filter( 'login_url', [ $this, 'filter_login_url' ], 10, 2 );
        add_filter( 'logout_url', [ $this, 'filter_logout_url' ], 10, 2 );
        add_filter( 'lostpassword_url', [ $this, 'filter_lostpassword_url' ], 10, 2 );
        add_filter( 'register_url', [ $this, 'get_registration_url' ] );

        add_filter( 'login_redirect', [ $this, 'default_login_redirect' ] );
        add_filter( 'login_form_login', [ $this, 'default_wp_login_override' ] );

        add_filter( 'authenticate', [ $this, 'successfully_authenticate' ], 30, 3 );

        // Default Turnstile verifier — extensions can replace by hooking
        // `wpuf_login_turnstile_verify` at a higher priority and returning
        // their own result, or remove this filter entirely.
        add_filter( 'wpuf_login_turnstile_verify', [ $this, 'default_turnstile_verify' ], 10, 2 );

        // Default error / message renderers for the login template. Extensions
        // can `remove_action()` these and replace with their own renderer
        // (e.g. notice-style banners, theme-styled alerts) without having to
        // override the template file.
        add_action( 'wpuf_login_show_errors', [ $this, 'show_errors' ] );
        add_action( 'wpuf_login_show_messages', [ $this, 'show_messages' ] );
    }

    /**
     * Singleton object
     *
     * @return self
     */
    public static function init() {
        if ( ! self::$_instance ) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    /**
     * Is override enabled
     *
     * @return bool
     */
    public function is_override_enabled() {
        $override = wpuf_get_option( 'register_link_override', 'wpuf_profile', 'off' );

        if ( ! wpuf_is_checkbox_or_toggle_on( $override ) ) {
            return false;
        }

        return true;
    }

    /**
     * Add custom fields to WordPress default login form
     *
     * @since 2.9.0
     */
    public function add_custom_fields() {
        $recaptcha = wpuf_get_option( 'login_form_recaptcha', 'wpuf_profile', 'off' );

        if ( wpuf_is_checkbox_or_toggle_on( $recaptcha ) ) {
            echo wp_kses(
                recaptcha_get_html( wpuf_get_option( 'recaptcha_public', 'wpuf_general' ), true, null, is_ssl() ), [
                    'div' => [
                        'class' => [],
                        'data-sitekey' => [],
                    ],

                    'script' => [
                        'src' => [],
                    ],

                    'noscript' => [],

                    'iframe' => [
                        'src' => [],
                        'height' => [],
                        'width' => [],
                        'frameborder' => [],
                    ],
                    'br' => [],
                    'textarea' => [
                        'name' => [],
                        'rows' => [],
                        'cols' => [],
                    ],
                    'input' => [
                        'type'   => [],
                        'value' => [],
                        'name'   => [],
                    ],
                ]
            );
        }
    }

    /**
     * The same reCAPTCHA in core's wp_login_form() (it posts to wp-login.php but
     * never fires `login_form`), so its logins carry the token the check needs.
     *
     * @since WPUF_SINCE
     *
     * @param string $content Markup printed in the middle of the form.
     *
     * @return string
     */
    public function add_custom_fields_to_login_form( $content ) {
        ob_start();
        $this->add_custom_fields();

        return $content . ob_get_clean();
    }

    /**
     * Add custom scripts to WordPress default login form
     *
     * @since 2.9.0
     */
    public function login_form_scripts() {
        $post_data = wp_unslash( $_REQUEST );

        if ( isset( $post_data['wpuf_login'] ) ) {
            return;
        }

        $recaptcha = wpuf_get_option( 'login_form_recaptcha', 'wpuf_profile', 'off' );

        if ( wpuf_is_checkbox_or_toggle_on( $recaptcha ) ) { ?>
            <style type="text/css">
                body #login {
                    width: 350px;
                }

                body .g-recaptcha {
                    margin: 15px 0px 30px 0;
                }
            </style>
            <?php
        }
    }

    /**
     * Validate custom fields of WordPress default login form
     *
     * @since 2.9.0
     */
    public function validate_custom_fields( $user, $password ) {
        return self::check_wp_login_recaptcha( $user );
    }

    /**
     * Check the reCAPTCHA add_custom_fields() prints on wp-login.php
     *
     * Every wp-login.php login must carry a solved token while the setting is on
     * and the keys are set; a request flag such as `wpuf_login` does not skip it
     * (wpuf-pro#1998). Other logins (XML-RPC, application passwords, other
     * plugins' forms) never showed it and are left alone. A token is verified
     * once per request: the classic copy hooks the same filter.
     *
     * @since WPUF_SINCE
     *
     * @param WP_User|WP_Error $user User being signed in.
     *
     * @return WP_User|WP_Error
     */
    public static function check_wp_login_recaptcha( $user ) {
        global $pagenow;

        if ( self::$form_sign_in || is_wp_error( $user ) || 'wp-login.php' !== $pagenow ) {
            return $user;
        }

        if ( ! self::login_recaptcha_on() ) {
            return $user;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- wp-login.php posts no nonce; the token is the check.
        $token = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';

        /**
         * Whether this wp-login.php login must carry a solved reCAPTCHA. Return
         * false for a third-party login form that posts to wp-login.php but
         * cannot show the widget.
         *
         * @since WPUF_SINCE
         *
         * @param bool             $required True.
         * @param WP_User|WP_Error $user     User being signed in.
         */
        if ( ! apply_filters( 'wpuf_wp_login_recaptcha_required', true, $user ) ) {
            return $user;
        }

        $solved = self::check_recaptcha_token( $token );

        return is_wp_error( $solved ) ? $solved : $user;
    }

    /**
     * Whether the login forms ask for reCAPTCHA (the setting and both keys)
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    private static function login_recaptcha_on() {
        return wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_form_recaptcha', 'wpuf_profile', 'off' ) )
            && '' !== (string) wpuf_get_option( 'recaptcha_public', 'wpuf_general', '' )
            && '' !== (string) wpuf_get_option( 'recaptcha_private', 'wpuf_general', '' );
    }

    /**
     * Whether the login forms ask for Cloudflare Turnstile
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    private static function login_turnstile_on() {
        return wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'enable_turnstile', 'wpuf_general', 'off' ) )
            && wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_form_turnstile', 'wpuf_profile', 'off' ) );
    }

    /**
     * Ask Google once per request whether a reCAPTCHA token is solved
     *
     * @since WPUF_SINCE
     *
     * @param string $token Posted token
     *
     * @return true|WP_Error
     */
    private static function check_recaptcha_token( $token ) {
        static $verified = [];

        if ( '' === $token ) {
            return new WP_Error( 'WPUFLoginCaptchaError', __( 'Empty reCaptcha Field.', 'wp-user-frontend' ) );
        }

        if ( ! isset( $verified[ $token ] ) ) {
            if ( ! class_exists( 'WPUF_ReCaptcha' ) ) {
                require_once WPUF_ROOT . '/Lib/recaptchalib_noCaptcha.php';
            }

            $remote_addr        = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
            $answer             = ( new \WPUF_ReCaptcha( (string) wpuf_get_option( 'recaptcha_private', 'wpuf_general', '' ) ) )->verifyResponse( $remote_addr, $token );
            $verified[ $token ] = ! empty( $answer->success );
        }

        return $verified[ $token ] ? true : new WP_Error( 'WPUFLoginCaptchaError', __( 'noCaptcha reCAPTCHA validation failed', 'wp-user-frontend' ) );
    }

    /**
     * The captchas of the login form, checked for the Ajax Login widget (both UIs)
     *
     * @since WPUF_SINCE
     *
     * @param string $recaptcha Posted `g-recaptcha-response`
     * @param string $turnstile Posted `cf-turnstile-response`
     *
     * @return true|WP_Error
     */
    public static function check_widget_captcha( $recaptcha, $turnstile ) {
        if ( self::login_turnstile_on() ) {
            $context = (object) [ 'cf_messages' => [] ];

            if ( ! self::is_turnstile_token_valid( $turnstile, $context ) ) {
                return new WP_Error( 'WPUFLoginCaptchaError', __( 'Cloudflare Turnstile verification failed. Please try again.', 'wp-user-frontend' ) );
            }
        }

        return self::login_recaptcha_on() ? self::check_recaptcha_token( $recaptcha ) : true;
    }

    /**
     * Turnstile inside the Ajax Login widget's form; reCAPTCHA is already there
     * (add_custom_fields_to_login_form()). Cloudflare's script draws it.
     *
     * @since WPUF_SINCE
     *
     * @param string $content Markup printed in the middle of the form
     *
     * @return string
     */
    public static function add_turnstile_to_widget( $content ) {
        if ( ! self::login_turnstile_on() ) {
            return $content;
        }

        wp_enqueue_script( 'wpuf-turnstile' );

        return $content . '<div class="cf-turnstile" data-sitekey="' . esc_attr( wpuf_get_option( 'turnstile_site_key', 'wpuf_general', '' ) ) . '"></div>';
    }

    /**
     * Get action url based on action type
     *
     * @param string $action
     * @param string $redirect_to url to redirect to
     *
     * @return string
     */
    public function get_action_url( $action = 'login', $redirect_to = '' ) {
        $root_url = $this->get_login_url();

        switch ( $action ) {
            case 'resetpass':
                return add_query_arg( [ 'action' => 'resetpass' ], $root_url );
                break;

            case 'lostpassword':
                return add_query_arg( [ 'action' => 'lostpassword' ], $root_url );
                break;

            case 'register':
                return $this->get_registration_url();
                break;

            case 'logout':
                return wp_nonce_url( add_query_arg( [ 'action' => 'logout' ], $root_url ), 'log-out' );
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
     * Get login page url
     *
     * @return bool|string
     */
    public function get_login_url() {
        $page_id = wpuf_get_option( 'login_page', 'wpuf_profile', false );

        if ( ! $page_id ) {
            remove_filter( 'login_url', [ $this, 'filter_login_url' ], 10 );
            return wp_login_url();
        }

        $url = get_permalink( $page_id );

        return apply_filters( 'wpuf_login_url', $url, $page_id );
    }

    /**
     * Get registration page url
     *
     * @return bool|string
     */
    public function get_registration_url( $register_url = null ) {
        $register_link_override = wpuf_get_option( 'register_link_override', 'wpuf_profile', false );
        $page_id                = wpuf_get_option( 'reg_override_page', 'wpuf_profile', false );
        $wp_reg_url             = site_url( 'wp-login.php?action=register', 'login' );

        if ( $register_link_override === 'off' || ! $page_id ) {
            return $wp_reg_url;
        }

        $url = get_permalink( $page_id );

        return apply_filters( 'wpuf_register_url', $url, $page_id );
    }

    /**
     * Filter the login url with ours
     *
     * @param string $url
     * @param string $redirect
     *
     * @return string
     */
    public function filter_login_url( $url, $redirect ) {
        if ( ! $this->is_override_enabled() ) {
            return $url;
        }

        return $this->get_action_url( 'login', $redirect );
    }

    /**
     * Filter the logout url with ours
     *
     * @param string $url
     * @param string $redirect
     *
     * @return string
     */
    public function filter_logout_url( $url, $redirect ) {
        if ( ! $this->is_override_enabled() ) {
            return $url;
        }

        return $this->get_action_url( 'logout', $redirect );
    }

    /**
     * Filter the lost password url with ours
     *
     * @param string $url
     * @param string $redirect
     *
     * @return string
     */
    public function filter_lostpassword_url( $url, $redirect ) {
        if ( ! $this->is_override_enabled() ) {
            return $url;
        }

        // the lost password step is rendered by [wpuf-login]; if the configured
        // login page is known not to have it, keep WordPress' own url so the
        // user can still reset the password
        if ( ! $this->login_page_renders_wpuf_form() ) {
            return $url;
        }

        return $this->get_action_url( 'lostpassword', $redirect );
    }

    /**
     * Whether the configured login page renders the WPUF login form
     *
     * The `action` routing for lostpassword, rp and resetpass only runs inside
     * the [wpuf-login] shortcode, so a login page built with another login form
     * cannot serve those steps. The form can also come from a synced block, a
     * template part or a builder we can not read, so the page is trusted unless
     * it is an Oxygen page whose layout has no [wpuf-login].
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    protected function login_page_renders_wpuf_form() {
        $page_id  = wpuf_get_option( 'login_page', 'wpuf_profile', false );
        $has_form = true;

        if ( $page_id ) {
            $is_oxygen_page = get_post_meta( $page_id, '_ct_builder_shortcodes', true ) || get_post_meta( $page_id, '_ct_builder_json', true );

            if ( $is_oxygen_page ) {
                $has_form = wpuf_has_shortcode( 'wpuf-login', $page_id );
            }
        }

        return apply_filters( 'wpuf_login_page_renders_form', $has_form, $page_id );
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
            'login'        => true,
            'register'     => true,
            'lostpassword' => true,
        ];

        $args  = wp_parse_args( $args, $defaults );
        $links = [];

        if ( $args['login'] ) {
            $links[] =
                    sprintf(
                        /* translators: %1$s: login URL, %2$s: login text */
                        wp_kses_post( __( 'Already have an account? <a href="%1$s">%2$s</a>', 'wp-user-frontend' ) ),
                        esc_url( $this->get_action_url( 'login' ) ),
                        esc_html( __( 'Login', 'wp-user-frontend' ) )
                    );
        }

        if ( $args['register'] && get_option( 'users_can_register' ) ) {
            $links[] = sprintf(
                '<span class="wpuf-register-text">%1$s </span><a href="%2$s">%3$s</a>',
                esc_html__( "Don't have an account?", 'wp-user-frontend' ),
                esc_url( $this->get_action_url( 'register' ) ),
                esc_html__( 'Register', 'wp-user-frontend' )
            );
        }

        if ( $args['lostpassword'] ) {
            $links[] = sprintf( '<a href="%s">%s</a>', $this->get_action_url( 'lostpassword' ), __( 'Lost Password', 'wp-user-frontend' ) );
        }

        return implode( ' | ', $links );
    }

    /**
     * Shows the login form
     *
     * @return string
     */
    public function login_form() {
        $getdata = wp_unslash( $_GET );

        $login_page = $this->get_login_url();
        $reset = isset( $getdata['reset'] ) ? sanitize_text_field( $getdata['reset'] ) : '';

        if ( false === $login_page ) {
            return '';
        }

        ob_start();
        if ( is_user_logged_in() ) {
            $renderer = function_exists( 'wpuf' ) && method_exists( wpuf(), 'platform' ) ? wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Renderer::class ) : null;

            if ( $renderer && $renderer->mounts( 'logged_in' ) ) {
                echo $renderer->logged_in_card( wp_get_current_user() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer::markup() escapes the attributes and JSON-encodes the data.
            } else {
                wpuf_load_template(
                    'logged-in.php', [
                        'user' => wp_get_current_user(),
                    ]
                );
            }
        } else {
            $action = isset( $getdata['action'] ) ? sanitize_text_field( $getdata['action'] ) : 'login';

            $args = [
                'action_url'  => $login_page,
                'redirect_to' => isset( $getdata['redirect_to'] ) ? $getdata['redirect_to'] : '',
                /**
                 * Filter the CSS class applied to the login form wrapper.
                 *
                 * Allows Pro / extensions to apply their layout class server-side,
                 * eliminating the flash-of-unstyled-content caused by JS-based
                 * class application.
                 *
                 * @since WPUF_SINCE
                 *
                 * @param string $layout_class CSS class for the wrapper. Default empty.
                 */
                'layout_class' => apply_filters( 'wpuf_login_form_layout_class', '' ),
            ];

            switch ( $action ) {
                case 'lostpassword':
                    $checkemail = isset( $getdata['checkemail'] ) ? sanitize_text_field( $getdata['checkemail'] ) : '';

                    if ( $this->login_errors ) {
                        $this->render_lost_password_form( $args );
                        break;
                    }
                    if ( 'confirm' === $checkemail ) {
                        $this->messages[] = __( 'If an account matches what you entered, an e-mail with a link to reset your password is on its way. Check your inbox.', 'wp-user-frontend' );
                    }

                    if ( ! $checkemail ) {
                        $this->messages[] = __( 'Please enter your username or email address. You will receive a link to create a new password via email.', 'wp-user-frontend' );
                    }

                    $this->render_lost_password_form( $args );
                    break;

                case 'rp':
                case 'resetpass':
                    if ( $reset === 'true' ) {
                        $this->messages[] = __( 'Your password has been reset successfully', 'wp-user-frontend' );

                        $this->render_login_form( $args );

                        break;
                    } elseif ( ! self::reset_key_is_valid() ) {
                        $this->login_errors[] = $this->invalid_key_message();

                        $this->render_lost_password_form( $args );
                    } else {
                        $this->messages[] = __( 'Enter your new password below.', 'wp-user-frontend' );

                        $this->render_reset_password_form( $args );
                    }

                    break;

                default:
                    $loggedout = isset( $getdata['loggedout'] ) ? sanitize_text_field( $getdata['loggedout'] ) : '';
                    $enable_turnstile     = wpuf_get_option( 'enable_turnstile', 'wpuf_general', 'off' );
                    $login_form_turnstile = wpuf_get_option( 'login_form_turnstile', 'wpuf_profile', 'off' );

                    if ( wpuf_is_checkbox_or_toggle_on( $enable_turnstile ) && wpuf_is_checkbox_or_toggle_on( $login_form_turnstile ) ) {
                        wp_enqueue_script( 'wpuf-turnstile' );
                    }

                    if ( $loggedout === 'true' ) {
                        $this->messages[] = __( 'You are now logged out.', 'wp-user-frontend' );
                    }

                    $args['redirect_to'] = $this->get_login_redirect_link( $args['redirect_to'] );

                    /**
                     * Filter the args passed to the login-form template.
                     *
                     * Lets Pro / extensions inject custom labels, placeholders,
                     * help text, button text, and the form heading server-side
                     * — so screen readers, crawlers, and page caches see the
                     * customized text instead of the English template defaults.
                     *
                     * Recognized keys consumed by `templates/login-form.php`:
                     *   - `form_title`            (string) heading rendered above the form
                     *   - `form_subtitle`         (string) subtitle rendered below the heading
                     *   - `username_label`        (string) label for the username/email input
                     *   - `username_placeholder`  (string) placeholder for the username input
                     *   - `password_label`        (string) label for the password input
                     *   - `password_placeholder`  (string) placeholder for the password input
                     *   - `remember_me_text`      (string) label for the remember-me checkbox
                     *   - `lost_password_text`    (string) anchor text for the lost-password link
                     *   - `button_text`           (string) value for the submit button
                     *
                     * Unknown keys are exposed to overridden templates via
                     * `extract()` and are otherwise ignored.
                     *
                     * @since WPUF_SINCE
                     *
                     * @param array $args Template args (passed to `wpuf_load_template`).
                     */
                    $args = apply_filters( 'wpuf_login_form_template_args', $args );

                    $this->render_login_form( $args );

                    break;
            }
        }

        return ob_get_clean();
    }

    /**
     * The `[wpuf-login]` screen this request shows, as a renderer part:
     * `login`, `lost_password` (`?action=lostpassword`), `reset_password`
     * (`?action=rp|resetpass`, the login form again once `reset=true`), or ''
     * for a logged-in visitor (the logged-in view). The same rules as
     * login_form(), for the code that decides assets before it runs.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public static function screen_part() {
        if ( is_user_logged_in() ) {
            return '';
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing, as login_form().
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'login';
        $reset  = isset( $_GET['reset'] ) ? sanitize_text_field( wp_unslash( $_GET['reset'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( 'lostpassword' === $action ) {
            return 'lost_password';
        }

        if ( in_array( $action, [ 'rp', 'resetpass' ], true ) && 'true' !== $reset ) {
            // A bad or expired link shows the lost password form with the notice.
            return self::reset_key_is_valid() ? 'reset_password' : 'lost_password';
        }

        return 'login';
    }

    /**
     * Print the login form (login-form.php).
     *
     * @since WPUF_SINCE
     *
     * @param array $args action_url, redirect_to
     *
     * @return void
     */
    private function render_login_form( array $args ) {
        $this->render_screen( 'login', 'login-form.php', 'login', $args );
    }

    /**
     * Print the lost password form (lost-pass-form.php, `?action=lostpassword`).
     *
     * @since WPUF_SINCE
     *
     * @param array $args action_url, redirect_to
     *
     * @return void
     */
    private function render_lost_password_form( array $args ) {
        $this->render_screen( 'lost_password', 'lost-pass-form.php', 'lost_password', $args );
    }

    /**
     * Print the reset password form (reset-pass-form.php, `?action=rp`).
     *
     * @since WPUF_SINCE
     *
     * @param array $args action_url, redirect_to
     *
     * @return void
     */
    private function render_reset_password_form( array $args ) {
        $this->render_screen( 'reset_password', 'reset-pass-form.php', 'reset_password', $args );
    }

    /**
     * Print a `[wpuf-login]` screen: the React form when the frontend runs on
     * React (and no theme overrides the screen's template), else the classic
     * template. The React forms send the same fields to the login REST
     * routes (LoginController), which run sign_in() / request_reset() /
     * apply_reset(), the code behind the classic post; Login_Schema builds
     * their boot data.
     *
     * @since WPUF_SINCE
     *
     * @param string $part     Renderer part (login, lost_password, reset_password)
     * @param string $template Classic template
     * @param string $schema   Login_Schema method building the boot data
     * @param array  $args     action_url, redirect_to
     *
     * @return void
     */
    private function render_screen( $part, $template, $schema, array $args ) {
        $platform = function_exists( 'wpuf' ) && method_exists( wpuf(), 'platform' ) ? wpuf()->platform() : null;
        $renderer = $platform ? $platform->get( Renderer::class ) : null;

        if ( ! $renderer || ! $renderer->mounts( $part ) ) {
            wpuf_load_template( $template, $args );

            /**
             * A classic `[wpuf-login]` screen rendered (the scripts written for
             * its markup are needed on this page).
             *
             * @since WPUF_SINCE
             *
             * @param string $part login, lost_password or reset_password
             */
            do_action( 'wpuf_login_screen_template', $part );

            return;
        }

        $data = $platform->get( Login_Schema::class )->{$schema}( $args );

        /**
         * Whether the React login screens get the designed card (the
         * registration form's look). Off in free: the screens follow the
         * theme, as the classic template did; Pro's login layout settings
         * turn it on.
         *
         * @since WPUF_SINCE
         *
         * @param bool   $styled Designed card
         * @param string $part   login, lost_password or reset_password
         */
        $styled  = (bool) apply_filters( 'wpuf_login_screen_styled', false, $part );
        $classes = 'wpuf-login-root';

        if ( $styled ) {
            // Built like the registration form: its sheets give the card the same look.
            wp_enqueue_style( 'wpuf-layout1' );
            wp_enqueue_style( 'wpuf-frontend-forms' );
            wp_enqueue_style( 'wpuf-frontend-forms-style' );

            $classes .= ' wpuf-form-root wpuf-login-styled';
        }

        echo $renderer->markup( $part, $data, '', $classes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes its attributes and JSON-encodes the data.
    }

    /**
     * Verify if cloudflare turnstile request is successful
     *
     * Delegates to the `wpuf_login_turnstile_verify` filter so Pro / extensions
     * can swap or augment the verification (e.g. alternative captcha provider,
     * stubbing in tests, additional risk checks). The default callback
     * `default_turnstile_verify()` retains the original Cloudflare flow.
     *
     * @since 4.0.13
     *
     * @return bool
     */
    private function verify_cloudflare_turnstile_on_login() {
        /**
         * Filter the result of the login-form Turnstile verification.
         *
         * Return `true` to allow the login, `false` to block. Implementations
         * that want to surface their own error message should append to
         * `$this->cf_messages` (via this class) or hook `wpuf_login_errors`.
         *
         * @since WPUF_SINCE
         *
         * @param bool        $is_valid Whether verification passed. Default true.
         * @param Simple_Login $context  This Simple_Login instance, for access to `cf_messages`.
         */
        return (bool) apply_filters( 'wpuf_login_turnstile_verify', true, $this );
    }

    /**
     * Default Turnstile verification — original Cloudflare HTTP flow.
     *
     * Registered as the default `wpuf_login_turnstile_verify` callback in
     * `__construct()`. Verification is required only when both the General
     * `enable_turnstile` switch and the login form's `login_form_turnstile`
     * setting are on; it then POSTs the user's token to Cloudflare's
     * siteverify endpoint.
     *
     * Public so the filter can dispatch to it; not part of the documented
     * extension surface — extensions should hook the filter, not call this
     * directly.
     *
     * @since WPUF_SINCE
     *
     * @param bool         $is_valid Pre-filter value (ignored; this is the default).
     * @param Simple_Login $context  Owning Simple_Login instance for error-message storage.
     * @return bool
     */
    public function default_turnstile_verify( $is_valid, $context ) {
        $nonce = isset( $_POST['wpuf-login-nonce'] ) ? sanitize_key( wp_unslash( $_POST['wpuf-login-nonce'] ) ) : '';

        $enable_turnstile     = wpuf_get_option( 'enable_turnstile', 'wpuf_general', 'off' );
        $login_form_turnstile = wpuf_get_option( 'login_form_turnstile', 'wpuf_profile', 'off' );

        if ( ! wpuf_is_checkbox_or_toggle_on( $enable_turnstile ) || ! wpuf_is_checkbox_or_toggle_on( $login_form_turnstile ) ) {
            return true;
        }

        if ( isset( $nonce ) && ! wp_verify_nonce( $nonce, 'wpuf_login_action' ) ) {
            return false;
        }

        return self::is_turnstile_token_valid( ! empty( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '', $context );
    }

    /**
     * Ask Cloudflare whether a Turnstile token is solved, on this site
     *
     * @since WPUF_SINCE
     *
     * @param string $token   Posted token
     * @param object $context Holder of `cf_messages`, the reasons of a failure
     *
     * @return bool
     */
    private static function is_turnstile_token_valid( $token, $context ) {
        $secret = wpuf_get_option( 'turnstile_secret_key', 'wpuf_general', '' );

        if ( empty( $secret ) ) {
            return false;
        }

        $remote_addr = ! empty( $_SERVER['REMOTE_ADDR'] ) ? sanitize_url(
            wp_unslash( $_SERVER['REMOTE_ADDR'] )
        ) : '';

        $cf_url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

        // No token, so refuse without asking Cloudflare.
        if ( '' === $token ) {
            return false;
        }

        // Request data
        $data = [
            'secret'   => $secret,
            'response' => $token,
            'remoteip' => $remote_addr,
        ];

        $response = wp_remote_post( $cf_url, [ 'body' => $data ] );
        $body     = json_decode( wp_remote_retrieve_body( $response ), true );

        // A token solved on another host is refused (wpuf-pro#2008).
        if ( ! empty( $body['success'] ) && wpuf_captcha_hostname_matches( $body ) ) {
            return true;
        } elseif ( ! empty( $body['success'] ) ) {
            $context->cf_messages[] = 'hostname-mismatch';

            return false;
        } else {
            $context->cf_messages[] = ! empty( $body['error-codes'] ) ? $body['error-codes'] : '';

            return false;
        }
    }

    /**
     * Remove selected cookie to have consistency with the login nonce.
     * fixes WooCommerce Stripe Gateway plugin conflict
     *
     * @since 4.0.7
     *
     * @return void
     */
    public function unset_logged_in_cookie() {
        if ( isset( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
            unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
        }
    }

    /**
     * The rate limit of the login routes (LoginController) for the same forms
     * posted without JavaScript: per account and, looser, per address.
     *
     * @since WPUF_SINCE
     *
     * @param string $key     What is limited, the same key as the route
     * @param mixed  $account Posted user name or e-mail
     * @param int    $limit   Attempts per account and minute
     *
     * @return bool False with an error for the form
     */
    private function attempt_allowed( $key, $account, $limit ) {
        $limiter = wpuf()->platform()->get( \WeDevs\Wpuf\Platform\REST\Rate_Limit::class );
        $account = is_scalar( $account ) ? strtolower( trim( wp_unslash( (string) $account ) ) ) : '';

        if ( $limiter->allow( $key . '_address', $limit * 6 ) && $limiter->allow( $key . '|' . md5( $account ), $limit ) ) {
            return true;
        }

        $this->login_errors[] = __( 'Too many attempts. Please wait a minute and try again.', 'wp-user-frontend' );

        return false;
    }

    /**
     * Process login form
     *
     * @return void
     */
    public function process_login() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; sign_in() verifies the nonce.
        if ( empty( $_POST['wpuf_login'] ) || empty( $_POST['wpuf-login-nonce'] ) ) {
            return;
        }

        // 2FA challenge submission. Stage 2 carries only the verification
        // code + token — credentials are empty (already verified in stage 1)
        // and Turnstile is not re-rendered on the challenge view. Skip so
        // we don't stack "Username is required" / "Password is required" /
        // "Cloudflare Turnstile verification failed" alongside the actual
        // 2FA error. The 2FA controller owns this request from `init`@9.
        // The method picker (2+ methods enrolled) posts no credentials either,
        // and is handled by the 2FA controller from `init`@8.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! empty( $_POST['wpuf_2fa_token'] ) || ! empty( $_POST['wpuf_2fa_selector_token'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- only counted.
        if ( ! $this->attempt_allowed( 'login_form', $_POST['log'] ?? '', 10 ) ) {
            return;
        }

        $redirect = $this->sign_in();

        if ( null !== $redirect ) {
            wp_safe_redirect( $redirect );
            exit;
        }
    }

    /**
     * Log in from the posted login form (`$_POST`: the classic form, or the
     * React form's fields put there by the REST route), with every check and
     * hook of the classic handler.
     *
     * @since WPUF_SINCE
     *
     * @return string|null Where to go after logging in; null on failure (get_errors())
     */
    public function sign_in() {
        // unset the specific cookie to fix WooCommerce Stripe Gateway plugin conflict
        add_action( 'set_logged_in_cookie', [ $this, 'unset_logged_in_cookie' ], 11 );

        $creds = [];

        $nonce = isset( $_POST['wpuf-login-nonce'] ) ? sanitize_key( wp_unslash( $_POST['wpuf-login-nonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'wpuf_login_action' ) ) {
            $this->login_errors[] = __( 'Your session has expired. Please reload the page and try again.', 'wp-user-frontend' );

            return null;
        }

        // Sign-in may only happen for a request that came from a page on this
        // site. The nonce above cannot establish that: it is printed to every
        // logged-out visitor, and a cross-site POST carries none of the
        // visitor's cookies, so this handler would otherwise sign a visitor's
        // browser into whichever account the other site supplied credentials
        // for, ending the session they already had. Same cause as
        // CVE-2026-17564.
        if ( ! wpuf_is_same_origin_request() ) {
            $this->login_errors[] = __( 'Permission denied', 'wp-user-frontend' );

            return null;
        }

        $log = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
        $pwd = isset( $_POST['pwd'] ) ? sanitize_text_field( ( wp_unslash( $_POST['pwd'] ) ) ) : '';
        // $g_recaptcha_response = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';

        if ( ! $this->verify_cloudflare_turnstile_on_login() ) {
            $errors = ! empty( $this->cf_messages[0] ) ? $this->cf_messages[0] : '';
            $errors = is_array( $errors ) ? implode( ', ', $errors ) : $errors;

            $this->login_errors[] =
                sprintf(
                // translators: %1$s and %2$s are strong tags, %3$s is the error message
                    __( '%1$sError%2$s: Cloudflare Turnstile verification failed. Reasons: [%3$s]', 'wp-user-frontend' ),
                    '<strong>',
                    '</strong>',
                    $errors
                );

            return null;
        }

        $validation_error = new WP_Error();
        $validation_error = apply_filters( 'wpuf_process_login_errors', $validation_error, $log, $pwd );

        if ( $validation_error->get_error_code() ) {
            $this->login_errors[] = $validation_error->get_error_message();

            return null;
        }

        if ( empty( $log ) ) {
            $this->login_errors[] = __( 'Enter your username or email.', 'wp-user-frontend' );

            return null;
        }

        if ( empty( $pwd ) ) {
            $this->login_errors[] = __( 'Enter your password.', 'wp-user-frontend' );

            return null;
        }

        // The login forms print reCAPTCHA when it is on, so a request without
        // the token skipped it (the REST route makes that a plain JSON POST).
        $recaptcha_on = wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_form_recaptcha', 'wpuf_profile', 'off' ) )
            && '' !== (string) wpuf_get_option( 'recaptcha_public', 'wpuf_general', '' )
            && '' !== (string) wpuf_get_option( 'recaptcha_private', 'wpuf_general', '' );

        if ( isset( $_POST['g-recaptcha-response'] ) || $recaptcha_on ) {
            if ( empty( $_POST['g-recaptcha-response'] ) ) {
                $this->login_errors[] = __( 'Empty reCaptcha Field', 'wp-user-frontend' );
                return null;
            } else {
                $no_captcha = 1;
                $invisible_captcha = 0;
                Render_Form::init()->validate_re_captcha( $no_captcha, $invisible_captcha );
            }
        }

        // The password is checked only by wp_signon(), so every `authenticate`
        // filter (login limits, 2FA, account status) runs for an e-mail login
        // exactly as for a username. An unknown address goes to core unchanged.
        $email_user = is_email( $log ) && apply_filters( 'wpuf_get_username_from_email', true ) ? get_user_by( 'email', $log ) : false;

        $creds['user_login']    = isset( $email_user->user_login ) ? $email_user->user_login : $log;
        $creds['user_password'] = $pwd;
        $creds['remember']      = isset( $_POST['rememberme'] ) ? sanitize_text_field( wp_unslash( $_POST['rememberme'] ) ) : '';

        $secure_cookie = is_ssl() ? true : false;
        // The reCAPTCHA above was this form's check; check_wp_login_recaptcha() skips it.
        self::$form_sign_in = true;
        $user               = wp_signon( apply_filters( 'wpuf_login_credentials', $creds ), $secure_cookie );

        //try with old implementation, which is wrong but we must support that
        // (#1238: the sanitized posted password). Only when that password differs
        // from the one just tried, and not when the password was right and 2FA
        // paused the sign-in: a repeat would count the same attempt twice in
        // wp_login_failed.
        $legacy_password = sanitize_text_field( wp_unslash( $_POST['pwd'] ) );

        if ( is_wp_error( $user ) && $legacy_password !== $creds['user_password'] && 0 !== strpos( $user->get_error_code(), 'wpuf_2fa_' ) ) {
            $creds['user_login']    = sanitize_text_field( wp_unslash( $_POST['log'] ) );
            $creds['user_password'] = $legacy_password;

            $user = wp_signon( apply_filters( 'wpuf_login_credentials', $creds ), $secure_cookie );
        }

        self::$form_sign_in = false;

        if ( is_wp_error( $user ) ) {
            // A wrong username, email or password: one message, so the form does not tell
            // which accounts exist (WordPress' own text names the user and links lost
            // password, which the form already has). Other errors keep their text.
            $this->login_errors[] = in_array( $user->get_error_code(), [ 'invalid_username', 'invalid_email', 'incorrect_password' ], true )
                ? $this->wrong_credentials_message()
                : $user->get_error_message();

            return null;
        }

        return apply_filters( 'wpuf_login_redirect', $this->login_redirect(), $user );
    }

    /**
     * Redirect user to a specific page after login
     *
     * @return string $url
     */
    public function login_redirect() {
        $nonce = isset( $_REQUEST['wpuf-login-nonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpuf-login-nonce'] ) ) : '';

        if ( isset( $nonce ) && ! wp_verify_nonce( $nonce, 'wpuf_login_action' ) ) {
            return;
        }

        $redirect_to = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
        return $this->get_login_redirect_link( $redirect_to );
    }

    /**
     * Get redirect link after login
     *
     * Redirect Scenarios (based on `Login / Registration > Redirect After Login` settings)
     *
     * 1. No settings - should redirect to home
     * 2. Previous Page - should redirect to the page coming from before our login page
     * 3. Selected specific Page - should redirect to this page
     * 4. URL has `redirect_to` query param - this is the top priority above all
     *
     * @since 3.3.1
     *
     * @param string $redirect_to Optional $_REQUEST['redirect_to'] link. Must be unslashed before passing.
     *
     * @return string
     */
    public function get_login_redirect_link( $redirect_to = '' ) {
        if ( ! empty( $redirect_to ) ) {
            return esc_url_raw( $redirect_to );
        }

        $redirect_after_login = wpuf_get_option( 'redirect_after_login_page', 'wpuf_profile', null );

        if ( $redirect_after_login ) {
            if ( 'previous_page' === $redirect_after_login ) {
                $prev_url = wp_get_referer();
                if ( $prev_url ) {
                    return $prev_url;
                }

                global $wp;
                return home_url( add_query_arg( [], $wp->request ) );
            }

            $redirect_page_link = get_permalink( $redirect_after_login );

            if ( ! empty( $redirect_page_link ) ) {
                return $redirect_page_link;
            }
        }

        return home_url();
    }

    /**
     * Redirect user to a specific page after login using default WordPress login form
     *
     * @return string $url
     */
    public function default_login_redirect( $redirect ) {
        $override    = wpuf_get_option( 'wp_default_login_redirect', 'wpuf_profile', false );
        $redirect_to = wpuf_get_option( 'redirect_after_login_page', 'wpuf_profile', false );

        $link = get_permalink( $redirect_to );

        if ( ! wpuf_is_checkbox_or_toggle_on( $override ) || 'previous_page' === $redirect_to || empty( $link ) ) {
            return $redirect;
        }

        return $link;
    }

    /**
     * Logout the user
     *
     * @return void
     */
    public function process_logout() {
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

        if ( $action === 'logout' ) {
            if ( ! $this->is_override_enabled() ) {
                return;
            }

            check_admin_referer( 'log-out' );
            wp_logout();

            $redirect_to = ! empty( $_REQUEST['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['redirect_to'] ) ) : add_query_arg( [ 'loggedout' => 'true' ], $this->get_login_url() );
            wp_safe_redirect( $redirect_to );
            exit();
        }
    }

    /**
     * Handle reset password form
     *
     * @return void
     */
    public function process_reset_password() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- routing only; request_reset() and apply_reset() verify the nonces.
        if ( ! isset( $_POST['wpuf_reset_password'] ) ) {
            return;
        }

        // request coming from ajax call, example: sidebar widget
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return;
        }

        // process lost password form
        if ( isset( $_POST['user_login'] ) && isset( $_POST['_wpnonce'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only counted.
            if ( ! $this->attempt_allowed( 'login_lost_password', $_POST['user_login'], 5 ) ) {
                return;
            }

            // phpcs:enable WordPress.Security.NonceVerification.Missing
            if ( $this->request_reset() ) {
                wp_redirect( $this->reset_requested_url() );
                exit;
            }

            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- only counted.
        if ( ! $this->attempt_allowed( 'login_reset_password', $_POST['login'] ?? '', 10 ) ) {
            return;
        }

        // process reset password form
        $redirect = $this->apply_reset();

        if ( null !== $redirect ) {
            wp_redirect( $redirect );
            exit;
        }
    }

    /**
     * The lost password page after a reset link was requested.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function reset_requested_url() {
        return add_query_arg(
            [
                'action'     => 'lostpassword',
                'checkemail' => 'confirm',
            ],
            $this->get_login_url()
        );
    }

    /**
     * Send a reset link for the posted username / email (`$_POST`: user_login,
     * _wpnonce `wpuf_lost_pass`).
     *
     * @since WPUF_SINCE
     *
     * @return bool True when the request is done (also for an unknown account:
     *              the answer does not tell which accounts exist); false with get_errors()
     */
    public function request_reset() {
        $nonce = ! empty( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'wpuf_lost_pass' ) ) {
            $this->login_errors[] = __( 'Your session has expired. Please reload the page and try again.', 'wp-user-frontend' );

            return false;
        }

        return (bool) $this->retrieve_password();
    }

    /**
     * Set the new password from the posted reset form (`$_POST`: pass1, pass2,
     * key, login, _wpnonce).
     *
     * @since WPUF_SINCE
     *
     * @return string|null The login page with the "reset" notice; null on failure (get_errors())
     */
    public function apply_reset() {
        $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'wpuf_reset_pass' ) ) {
            $this->login_errors[] = __( 'Your session has expired. Please reload the page and try again.', 'wp-user-frontend' );

            return null;
        }

        if ( ! isset( $_POST['pass1'], $_POST['pass2'], $_POST['key'], $_POST['login'] ) ) {
            return null;
        }

        $pass1 = sanitize_text_field( wp_unslash( $_POST['pass1'] ) );
        $pass2 = sanitize_text_field( wp_unslash( $_POST['pass2'] ) );
        $key   = sanitize_text_field( wp_unslash( $_POST['key'] ) );
        $login = sanitize_text_field( wp_unslash( $_POST['login'] ) );

        // verify reset key again
        $user = check_password_reset_key( $key, $login );

        if ( ! $user instanceof WP_User ) {
            $this->login_errors[] = $this->invalid_key_message();

            return null;
        }

        if ( empty( $pass1 ) || empty( $pass2 ) ) {
            $this->login_errors[] = __( 'Please enter your password.', 'wp-user-frontend' );

            return null;
        }

        if ( $pass1 !== $pass2 ) {
            $this->login_errors[] = __( 'Passwords do not match.', 'wp-user-frontend' );

            return null;
        }

        $errors = new WP_Error();

        do_action( 'validate_password_reset', $errors, $user );

        if ( $errors->get_error_messages() ) {
            foreach ( $errors->get_error_messages() as $error ) {
                $this->login_errors[] = $error;
            }

            return null;
        }

        $this->reset_password( $user, $pass1 );

        do_action( 'wpuf_customer_reset_password', $user );

        return add_query_arg(
            [
                'action' => 'rp',
                'reset'  => 'true',
            ],
            $this->get_login_url()
        );
    }

    /**
     * Whether the reset link of this request (`key`, `login`) is valid.
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public static function reset_key_is_valid() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only check of the link.
        $key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
        $login = isset( $_GET['login'] ) ? sanitize_text_field( wp_unslash( $_GET['login'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return '' !== $key && '' !== $login && check_password_reset_key( $key, $login ) instanceof WP_User;
    }

    /**
     * The message for an invalid or expired reset link.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function invalid_key_message() {
        return __( 'This password reset link is invalid or has expired. Please request a new one.', 'wp-user-frontend' );
    }

    /**
     * Forget the errors and messages collected so far (a REST call handles
     * one form; the handler is shared).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function clear_errors() {
        $this->login_errors = [];
        $this->messages     = [];
    }

    /**
     * The errors of this request's login / reset (after `wpuf_login_errors`).
     *
     * @since WPUF_SINCE
     *
     * @return string[]
     */
    public function get_errors() {
        return array_values( (array) apply_filters( 'wpuf_login_errors', $this->login_errors ) );
    }

    /**
     * Handles sending password retrieval email to customer.
     *
     * @uses $wpdb WordPress Database object
     *
     * @return bool True: when finish. False: on error
     */
    public function retrieve_password() {
        global $wpdb, $wp_hasher;

        $nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';

        if ( isset( $nonce ) && ! wp_verify_nonce( $nonce, 'wpuf_lost_pass' ) ) {
            return;
        }

        $user_login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';

        if ( empty( $user_login ) ) {
            $this->login_errors[] = __( 'Enter a username or e-mail address.', 'wp-user-frontend' );

            return;
        } elseif ( strpos( $user_login, '@' ) && apply_filters( 'wpuf_get_username_from_email', true ) ) {
            $user_data = get_user_by( 'email', trim( $user_login ) );

            if ( empty( $user_data ) ) {
                // No account: the same answer as for one, so the form does not tell which exist.
                return true;
            }
        } else {
            $login = trim( $user_login );

            $user_data = get_user_by( 'login', $login );
        }

        do_action( 'lostpassword_post' );

        if ( $this->login_errors ) {
            return false;
        }

        if ( ! $user_data ) {
            return true;
        }

        // redefining user_login ensures we return the right case in the email
        $user_login = $user_data->user_login;
        $user_email = $user_data->user_email;

        do_action( 'retrieve_password', $user_login );

        $allow = apply_filters( 'allow_password_reset', true, $user_data->ID );

        if ( ! $allow ) {
            $this->login_errors[] = __( 'Password reset is not allowed for this user', 'wp-user-frontend' );

            return false;
        } elseif ( is_wp_error( $allow ) ) {
            $this->login_errors[] = $allow->get_error_message();

            return false;
        }

        $key = get_password_reset_key( $user_data );

        if ( is_wp_error( $key ) ) {
            return;
        }

        // Send email notification
        return false !== $this->email_reset_pass( $user_login, $user_email, $key );
    }

    /**
     * Successfull authenticate when enable email verfication in registration
     *
     * @param object $user
     * @param string $username
     * @param string $password
     *
     * @return object
     */
    public function successfully_authenticate( $user, $username, $password ) {
        if ( ! is_wp_error( $user ) ) {
            if ( $user->ID ) {
                $resend_link = add_query_arg( 'resend_activation', $user->ID, $this->get_login_url() );
                $error       = new WP_Error();
                $wpuf_user   = new WPUF_User( $user->ID );

                if ( ! $wpuf_user->is_verified() ) {
                    /* translators: %s: activation link */
                    $error->add( 'acitve_user', sprintf( __( '<strong>Your account is not active.</strong><br>Please check your email for activation link. <br><a href="%s">Click here</a> to resend the activation link', 'wp-user-frontend' ), $resend_link ) );

                    return $error;
                }
            }
        }

        return $user;
    }

    /**
     * Check in activation of user registration
     *
     * @since 2.2
     */
    public function activation_user_registration() {
        if ( ! isset( $_GET['wpuf_registration_activation'] ) && empty( $_GET['wpuf_registration_activation'] ) ) {
            return;
        }

        if ( ! isset( $_GET['id'] ) && empty( $_GET['id'] ) ) {
            wpuf()->frontend->simple_login->add_error( __( 'Activation URL is not valid', 'wp-user-frontend' ) );

            return;
        }

        $user_id          = intval( wp_unslash( $_GET['id'] ) );
        $user             = new WPUF_User( $user_id );
        $wpuf_user_active = get_user_meta( $user_id, '_wpuf_user_active', true );
        $wpuf_user_status = get_user_meta( $user_id, 'wpuf_user_status', true );

        if ( ! $user ) {
            wpuf()->frontend->simple_login->add_error( __( 'Invalid User activation url', 'wp-user-frontend' ) );

            return;
        }

        if ( $user->is_verified() ) {
            wpuf()->frontend->simple_login->add_error( __( 'User already verified', 'wp-user-frontend' ) );

            return;
        }

        $activation_key = isset( $_GET['wpuf_registration_activation'] ) ? sanitize_text_field( wp_unslash( $_GET['wpuf_registration_activation'] ) ) : '';

        if ( ! $user->check_activation_key( $activation_key ) ) {
            wpuf()->frontend->simple_login->add_error( __( 'Activation URL is not valid', 'wp-user-frontend' ) );

            return;
        }

        $user->mark_verified();
        $user->remove_activation_key();

        $message = __( 'Your account has been activated', 'wp-user-frontend' );

        // Only a form with "Required Approval After Registration" stores a
        // status (pending, then approved or denied); an empty one needs none.
        $awaits_approval = in_array( $wpuf_user_status, [ 'pending', 'denied' ], true );

        if ( $awaits_approval ) {
            $message = __( "Your account has been verified , but you can't login until manually approved your account by an administrator.", 'wp-user-frontend' );
        }

        wpuf()->frontend->simple_login->add_message( $message );

        // show activation message
        add_filter( 'wp_login_errors', [ $this, 'user_activation_message' ] );

        $password_info_email = isset( $_GET['wpuf_password_info_email'] ) ? sanitize_email( wp_unslash( $_GET['wpuf_password_info_email'] ) ) : false;
        $the_user            = get_user_by( 'id', $user_id );
        $user_email          = $the_user->user_email;
        $blogname            = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

        if ( $password_info_email ) {
            global $wpdb, $wp_hasher;

            // Generate something random for a password reset key.
            $key = get_password_reset_key( $user );

            if ( is_wp_error( $key ) ) {
                return;
            }
            /* translators: %s: blogname */
            $subject = sprintf( __( '[%s] Your username and password info', 'wp-user-frontend' ), $blogname );
            /* translators: %s: username */
            $message  = sprintf( __( 'Username: %s', 'wp-user-frontend' ), $the_user->user_login ) . "\r\n\r\n";
            $message .= __( 'To set your password, visit the following address:', 'wp-user-frontend' ) . "\r\n\r\n";
            $message .= network_site_url( "wp-login.php?action=rp&key=$key&login=" . rawurlencode( $the_user->user_login ), 'login' ) . "\r\n\r\n";
            $message .= wp_login_url() . "\r\n";

            $subject  = apply_filters( 'wpuf_password_info_mail_subject', $subject );
            $message  = apply_filters( 'wpuf_password_info_mail_body', $message );
            $message  = get_formatted_mail_body( $message, $subject );

            wp_mail( $user_email, $subject, $message );
        } else {
            $this->send_activation_email( $the_user );
        }

        $autologin_after_registration = wpuf_get_option( 'autologin_after_registration', 'wpuf_profile', 'on' );
        $pack_id                      = ! empty( $_GET['pack_id'] ) ? sanitize_key( wp_unslash( $_GET['pack_id'] ) ) : '';

        // A user still waiting for admin approval (or denied) must not get a session here, and a
        // browser already logged in keeps its own session (the account is activated above).
        if ( wpuf_is_checkbox_or_toggle_on( $autologin_after_registration ) && ! is_user_logged_in()
             && in_array( $wpuf_user_status, [ '', 'approved' ], true )
             && $pack_id !== null && is_integer( (int) $pack_id ) ) {
            wp_set_current_user( $user_id );
            wp_set_auth_cookie( $user_id );
        }

        if ( $pack_id ) {
            wp_safe_redirect(
                add_query_arg(
                    [
                        'action' => 'wpuf_pay',
                        'type' => 'pack',
                        'pack_id' => $pack_id,
                    ], home_url() . '/payment'
                )
            );
            exit();
        }

        add_filter( 'redirect_canonical', '__return_false' );
        do_action( 'wpuf_user_activated', $user_id );
    }

    /**
     * Shows activation message on success to wp-login.php
     *
     * @since 2.2
     *
     * @return WP_Error
     */
    public function user_activation_message() {
        return new WP_Error( 'user-activated', __( 'Your account has been activated', 'wp-user-frontend' ), 'message' );
    }

    public function wp_login_page_redirect() {
        global $pagenow;

        if ( ! is_admin() && $pagenow === 'wp-login.php' && isset( $_GET['action'] ) && $_GET['action'] === 'register' ) {
            if ( ! wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'register_link_override', 'wpuf_profile' ) ) ) {
                return;
            }

            $reg_page = get_permalink( wpuf_get_option( 'reg_override_page', 'wpuf_profile' ) );
            wp_redirect( $reg_page );
            exit;
        }
    }

    /**
     * Handles resetting the user's password.
     *
     * @param object $user     The user
     * @param string $new_pass New password for the user in plaintext
     *
     * @return void
     */
    public function reset_password( $user, $new_pass ) {
        do_action( 'password_reset', $user, $new_pass );

        wp_set_password( $new_pass, $user->ID );

        wp_password_change_notification( $user );
    }

    /**
     * Email reset password link
     *
     * @param string $user_login
     * @param string $user_email
     * @param string $key
     */
    public function email_reset_pass( $user_login, $user_email, $key ) {
        $reset_url = add_query_arg(
            [
                'action' => 'rp',
                'key' => $key,
                'login' => urlencode( $user_login ),
            ], $this->get_login_url()
        );

        $message = __( 'Someone requested that the password be reset for the following account:', 'wp-user-frontend' ) . "\r\n\r\n";
        $message .= network_home_url( '/' ) . "\r\n\r\n";
        /* translators: %s: username */
        $message .= sprintf( __( 'Username: %s', 'wp-user-frontend' ), $user_login ) . "\r\n\r\n";
        $message .= __( 'If this was a mistake, just ignore this email and nothing will happen.', 'wp-user-frontend' ) . "\r\n\r\n";
        $message .= __( 'To reset your password, visit the following address:', 'wp-user-frontend' ) . "\r\n\r\n";
        $message .= ' ' . $reset_url . " \r\n";

        $blogname = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

        if ( is_multisite() ) {
            $blogname = $GLOBALS['current_site']->site_name;
        }

        $user_data = get_user_by( 'login', $user_login );
        /* translators: %s: blogname */
        $title   = sprintf( __( '[%s] Password Reset', 'wp-user-frontend' ), $blogname );
        $title   = apply_filters( 'retrieve_password_title', $title );

        $message = apply_filters( 'retrieve_password_message', $message, $key, $user_login, $user_data );

        if ( $message && ! wp_mail( $user_email, wp_specialchars_decode( $title ), $message ) ) {
            // The reason (mail setup) is for the site owner: logged; the visitor gets a notice in the form.
            \WP_User_Frontend::log( 'password-reset', 'The password reset e-mail could not be sent to user ' . $user_login . ' (wp_mail() failed).' );
            $this->login_errors[] = __( 'We could not send the e-mail right now. Please try again later or contact the site administrator.', 'wp-user-frontend' );

            return false;
        }

        return true;
    }

    /**
     * Add Error message
     *
     * @since 2.8.8
     *
     * @param $message
     */
    public function add_error( $message ) {
        $this->login_errors[] = $message;
    }

    /**
     * Add info message
     *
     * @since 2.8.8
     *
     * @param $message
     */
    public function add_message( $message ) {
        $this->messages[] = $message;
    }

    /**
     * Show erros on the form
     *
     * @return void
     */
    /**
     * The message for a login with a wrong username, email or password.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    private function wrong_credentials_message() {
        /**
         * Filters the message of a login with wrong credentials.
         *
         * @since WPUF_SINCE
         *
         * @param string $message Message
         */
        return apply_filters( 'wpuf_login_wrong_credentials_message', __( 'The username/email or password is incorrect. Please try again.', 'wp-user-frontend' ) );
    }

    public function show_errors() {
        $errors = apply_filters( 'wpuf_login_errors', $this->login_errors );
        if ( $errors ) {
            foreach ( $errors as $error ) {
                //phpcs:disable
                echo wp_kses_post( '<div class="wpuf-error">' . __( $error, 'wp-user-frontend' ) . '</div>' );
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
        if ( isset( $_REQUEST[ $key ] ) ) {
            return sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );
        }

        return '';
    }

    /**
     * WP default login page override
     *
     * This hook only works in wp-login.php.
     *
     * @since 3.3.0
     *
     * @return void
     */
    public function default_wp_login_override() {
        // only take over the login screen itself. `login_form_login` also runs
        // for the submitted credentials, and redirecting those would stop them
        // ever reaching wp_signon(), so any login form that posts to
        // wp-login.php - a page builder login element, a theme form - could
        // never log anybody in
        $request_method = isset( $_SERVER['REQUEST_METHOD'] )
            ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
            : 'GET';

        if ( 'GET' !== $request_method && ! $this->wp_login_post_skips_wpuf_captcha() ) {
            return;
        }

        $override       = wpuf_get_option( 'register_link_override', 'wpuf_profile', false );
        $login_redirect = wpuf_get_option( 'wp_default_login_redirect', 'wpuf_profile', false );
        $login_page     = wpuf_get_option( 'login_page', 'wpuf_profile', null );

        $login_page_url = get_permalink( $login_page );

        if ( wpuf_validate_boolean( $override ) && wpuf_validate_boolean( $login_redirect ) && ! empty( $login_page_url ) ) {
            if ( isset( $_REQUEST['redirect_to'] ) ) {
                $redirect_to = esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) );
            } else {
                $redirect_to_pg_id = wpuf_get_option( 'redirect_after_login_page', 'wpuf_profile', null );
                $redirect_to_pg    = get_permalink( $redirect_to_pg_id );
                $redirect_to       = $redirect_to_pg ? $redirect_to_pg : home_url();
            }

            $login_page_url = add_query_arg(
                'redirect_to',
                $redirect_to,
                $login_page_url
            );

            wp_safe_redirect( $login_page_url );
            exit;
        }
    }

    /**
     * Whether a credential post to wp-login.php would skip the WPUF login captcha
     *
     * wp-login.php only checks reCAPTCHA when a response is posted and can not
     * check Turnstile at all, so while the WPUF login form asks for one of them
     * such posts keep being sent to the WPUF login page.
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    private function wp_login_post_skips_wpuf_captcha() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_form_recaptcha', 'wpuf_profile', 'off' ) ) && empty( $_POST['g-recaptcha-response'] ) ) {
            return true;
        }

        return wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_form_turnstile', 'wpuf_profile', 'off' ) )
            && wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'enable_turnstile', 'wpuf_general', 'off' ) );
    }

    /**
     * Send activated email for user
     *
     * @param $user
     */
    private function send_activation_email( $user ) {
        $blogname   = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
        $login_url  = wp_login_url();

        // Pro's Settings > E-Mails > Account Activated Email applies whenever Pro is active and it is
        // switched on (the HTML Email Templates module still wraps it through the filters below).
        // The setting stores 'on' / 'off', and 'off' is a truthy string, so compare with 'on'.
        $custom_subject = wpuf()->is_pro() && wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'account_activated_user_email_notification', 'wpuf_mails', 'on' ) ) ? (string) wpuf_get_option( 'account_activated_user_email_subject', 'wpuf_mails', '' ) : '';
        $custom_body    = '' !== trim( $custom_subject ) ? (string) wpuf_get_option( 'account_activated_user_email_body', 'wpuf_mails', '' ) : '';

        if ( '' !== trim( $custom_subject ) && '' !== trim( $custom_body ) ) {
            $subject = $custom_subject;
            $message = $this->prepare_mail_body( $custom_body, $user, $blogname );
        } else {
            /* translators: %s: blogname */
            $subject = sprintf( __( '[%s] Account has been activated', 'wp-user-frontend' ), $blogname );
            /* translators: %s: username */
            $message  = sprintf( __( 'Hi %s,', 'wp-user-frontend' ), $user->user_login ) . "\r\n\r\n";
            $message .= __( 'Congrats! Your account has been activated. To login visit the following url:', 'wp-user-frontend' ) . "\r\n\r\n";
            $message .= $login_url . "\r\n\r\n";
            $message .= __( 'Thanks', 'wp-user-frontend' );
        }

        $message = get_formatted_mail_body( $message, $subject );

        $headers = array( 'Content-Type: text/html; charset=UTF-8' );

        $subject  = apply_filters( 'wpuf_mail_after_confirmation_subject', $subject );
        $message  = apply_filters( 'wpuf_mail_after_confirmation_body', $message );

        wp_mail( $user->user_email, $subject, $message, $headers );
    }

    /**
     * Preapring mail body for activated email
     *
     * @param $message
     * @param $user
     * @param $blogname
     *
     * @return string|string[]
     */
    private function prepare_mail_body( $message, $user, $blogname ) {
        $user_field_search = [ '{login_url}', '{username}', '{user_email}', '{display_name}', '{blog_name}' ];

        $user_field_replace = [
            '<a href="' . wp_login_url() . '">' . __( ' Login ', 'wp-user-frontend' ) . '</a>',
            $user->data->user_login,
            $user->data->user_email,
            $user->data->display_name,
            $blogname,
        ];

        $message = str_replace( $user_field_search, $user_field_replace, $message );

        return $message;
    }

    /**
     * Note a login-required message in this output, so the footer prints the login popup
     *
     * Runs last on `the_content` for the Pro content restriction and View Control messages, and
     * is called where the post form prints its login message, which can render outside the
     * content (post form block in a template, Elementor widget, sidebar).
     *
     * @since WPUF_SINCE
     *
     * @param string $html Output that may hold a login-required message.
     *
     * @return string The same output.
     */
    public static function detect_login_message( $html ) {
        if ( self::$login_message_printed || ! is_string( $html ) || is_user_logged_in() || ! wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_popup', 'wpuf_profile', 'off' ) ) ) {
            return $html;
        }

        $login_page = wpuf_get_option( 'login_page', 'wpuf_profile', false );
        $login_url  = $login_page ? get_permalink( $login_page ) : '';
        $has_link   = ( $login_url && false !== strpos( $html, $login_url ) ) || false !== strpos( $html, 'wp-login.php' );

        if ( $has_link && preg_match( '/wpuf-(message|info|restrict-message|restricted-content)\b/', $html ) ) {
            self::$login_message_printed = true;
        }

        return $html;
    }

    /**
     * Print the login popup for the Login links of restricted content
     *
     * Opt-in with the `login_popup` setting. The popup holds the normal login form and posts it
     * to the WPUF login page, so errors, reCAPTCHA, Turnstile and two-factor steps work the same
     * as there. Without JavaScript, or without dialog support, the links still go to the login page.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function login_popup() {
        $login_page = wpuf_get_option( 'login_page', 'wpuf_profile', false );

        // Only on requests that printed a login-required message, so other pages load nothing.
        if ( ! self::$login_message_printed || is_user_logged_in() || ! $login_page || is_page( $login_page ) || ! wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_popup', 'wpuf_profile', 'off' ) ) ) {
            return;
        }

        // The same styles and scripts as the login page, so the form looks and works the same.
        wpuf()->frontend->enqueue_form_assets();

        // Only when the login form shows Turnstile, as on the login page.
        if ( wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'enable_turnstile', 'wpuf_general', 'off' ) ) && wpuf_is_checkbox_or_toggle_on( wpuf_get_option( 'login_form_turnstile', 'wpuf_profile', 'off' ) ) ) {
            wp_enqueue_script( 'wpuf-turnstile' );
        }

        $login_url = $this->get_login_url();

        // The same filtered template args as the login page, so a layout or texts set by Pro apply here too.
        $args = apply_filters(
            'wpuf_login_form_template_args',
            [
                'action_url'   => $login_url,
                'redirect_to'  => '',
                'layout_class' => apply_filters( 'wpuf_login_form_layout_class', '' ),
            ]
        );

        // Login links point to the login page or to wp-login.php, with or without a redirect_to.
        $link_urls = [ $login_url, site_url( 'wp-login.php', 'login' ) ];
        ?>
        <dialog id="wpuf-login-popup" class="wpuf-login-popup" aria-labelledby="wpuf-login-popup-title" data-link-urls="<?php echo esc_attr( wp_json_encode( $link_urls ) ); ?>">
            <div class="wpuf-login-popup-inner">
                <button type="button" class="wpuf-login-popup-close" aria-label="<?php esc_attr_e( 'Close', 'wp-user-frontend' ); ?>">&times;</button>
                <h2 id="wpuf-login-popup-title"><?php esc_html_e( 'Login required', 'wp-user-frontend' ); ?></h2>
                <?php
                wpuf_load_template( 'login-form.php', $args );
                ?>
            </div>
        </dialog>
        <style>
            .wpuf-login-popup { width: calc(100% - 32px); max-width: 420px; padding: 0; border: 0; border-radius: 8px; box-shadow: 0 10px 40px rgba(0, 0, 0, .25); }
            .wpuf-login-popup::backdrop { background: rgba(0, 0, 0, .5); }
            .wpuf-login-popup-inner { position: relative; padding: 24px; }
            .wpuf-login-popup-inner h2 { margin: 0 0 16px; padding-right: 32px; font-size: 1.25em; }
            .wpuf-login-popup-close { position: absolute; top: 12px; right: 12px; width: 32px; height: 32px; padding: 0; border: 0; background: transparent; color: inherit; font-size: 24px; line-height: 1; cursor: pointer; }
        </style>
        <script>
            ( function () {
                var dialog = document.getElementById( 'wpuf-login-popup' ),
                    form   = dialog ? dialog.querySelector( 'form' ) : null;

                // Without dialog support, or with a theme login template that has no usual form, keep the links.
                if ( ! form || ! form.elements.log || ! form.elements.redirect_to || 'function' !== typeof dialog.showModal || ! window.URL ) {
                    return;
                }

                var opener = null,
                    bare   = function ( href ) {
                        var url = new URL( href, window.location.href );

                        url.searchParams.delete( 'redirect_to' );
                        url.hash = '';

                        return url.href;
                    },
                    linkUrls = JSON.parse( dialog.getAttribute( 'data-link-urls' ) ).map( bare );

                document.addEventListener( 'click', function ( e ) {
                    var link = e.target.closest ? e.target.closest( '.wpuf-message a[href], .wpuf-info a[href], .wpuf-restrict-message a[href], .wpuf-restricted-content a[href]' ) : null;

                    if ( ! link || 0 !== e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || -1 === linkUrls.indexOf( bare( link.href ) ) ) {
                        return;
                    }

                    e.preventDefault();
                    opener = link;

                    // Come back to this page after logging in, also after a failed try on the login page.
                    var action = new URL( linkUrls[0] );

                    action.searchParams.set( 'redirect_to', window.location.href );
                    // setAttribute, form.action is shadowed by the form's hidden "action" input.
                    form.setAttribute( 'action', action.href );
                    form.elements.redirect_to.value = window.location.href;

                    dialog.showModal();
                    form.elements.log.focus();
                } );

                dialog.querySelector( '.wpuf-login-popup-close' ).addEventListener( 'click', function () {
                    dialog.close();
                } );

                // Keep Tab inside the popup, the browser would move on to its own toolbar.
                dialog.addEventListener( 'keydown', function ( e ) {
                    if ( 'Tab' !== e.key ) {
                        return;
                    }

                    var items = Array.prototype.filter.call(
                            dialog.querySelectorAll( 'a[href], button, input:not([type="hidden"]), select, textarea, iframe, [tabindex]:not([tabindex="-1"])' ),
                            function ( el ) {
                                return ! el.disabled && el.getClientRects().length;
                            }
                        ),
                        first = items[0],
                        last  = items[ items.length - 1 ];

                    if ( e.shiftKey && document.activeElement === first ) {
                        e.preventDefault();
                        last.focus();
                    } else if ( ! e.shiftKey && document.activeElement === last ) {
                        e.preventDefault();
                        first.focus();
                    }
                } );

                // A click on the backdrop closes the popup, Esc is handled by the dialog itself.
                dialog.addEventListener( 'click', function ( e ) {
                    if ( e.target === dialog ) {
                        dialog.close();
                    }
                } );

                dialog.addEventListener( 'close', function () {
                    if ( opener ) {
                        opener.focus();
                    }
                } );
            } )();
        </script>
        <?php
    }
}
