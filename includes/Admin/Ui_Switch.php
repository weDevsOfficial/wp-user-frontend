<?php

namespace WeDevs\Wpuf\Admin;

/**
 * Classic (4.3.x) or new (React) User Frontend, one choice for the whole
 * site: the admin screens and the frontend (forms, dashboard, account, login,
 * registration, subscription packs) follow it for everybody.
 *
 * The choice is Settings > General "Interface" (wpuf_general[admin_ui]); the
 * footer switch on every switchable admin screen writes the same value. The
 * new UI is the default. A screen has a classic version
 * only when it is listed in screens() with a classic class; the classic
 * screens are a frozen copy of develop under includes/Legacy and go away in
 * a later release (ADR 0010).
 *
 * The switch is a GET request on admin_init:
 * `?wpuf_ui=new|classic&wpuf_ui_screen=<key>&_wpnonce=` (action wpuf_switch_ui).
 *
 * @since WPUF_SINCE
 */
class Ui_Switch {

    const NEW_UI       = 'new';
    const CLASSIC_UI   = 'classic';
    const NONCE_ACTION = 'wpuf_switch_ui';

    public function __construct() {
        add_action( 'admin_init', [ $this, 'handle_switch' ] );
        // What the classic screens need outside their own page (options.php save, admin-ajax import).
        add_action( 'admin_init', [ \WeDevs\Wpuf\Legacy\Bootstrap::class, 'admin_init' ] );
        // On a classic site every User Frontend admin page offers the way back (after the classic screens' own line).
        add_filter( 'admin_footer_text', [ $this, 'classic_footer_text' ], 101 );
        add_action( 'admin_enqueue_scripts', [ $this, 'classic_common_assets' ], 30 );
    }

    /**
     * On a classic site every User Frontend admin page (develop's module pages
     * too) gets develop's common admin files, as develop's Admin did; the
     * classic screens and builders load their own.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function classic_common_assets() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        if ( ! self::is_classic_site() || ! $screen || 'toplevel_page_wp-user-frontend' === $screen->id || ! preg_match( '/wpuf|user-frontend/', $screen->id . ' ' . $screen->post_type ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view selection.
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

        if ( in_array( $action, [ 'edit', 'add-new' ], true ) && preg_match( '/wpuf-(post|profile)-forms/', $screen->id ) ) {
            return;
        }

        \WeDevs\Wpuf\Legacy\Screens\Assets::enqueue_common();
    }

    /**
     * URL that switches the whole site from any admin page and returns to
     * $back (an admin URL; the switch screen otherwise).
     *
     * @since WPUF_SINCE
     *
     * @param string $target new|classic
     * @param string $back   Admin URL to land on
     *
     * @return string
     */
    public function site_switch_url( $target, $back = '' ) {
        $args = [
            'wpuf_ui'        => self::CLASSIC_UI === $target ? self::CLASSIC_UI : self::NEW_UI,
            'wpuf_ui_screen' => 'site',
            '_wpnonce'       => wp_create_nonce( self::NONCE_ACTION ),
        ];

        if ( '' !== $back ) {
            $args['wpuf_ui_back'] = rawurlencode( $back );
        }

        // Raw `&` (not wp_nonce_url()'s `&amp;`): the URL also travels in the React boot JSON.
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /**
     * The footer line of a User Frontend admin page on a classic site that has
     * no classic line of its own (develop's module pages, the screens without a
     * classic version).
     *
     * @since WPUF_SINCE
     *
     * @param string $text Footer text
     *
     * @return string
     */
    public function classic_footer_text( $text ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        if ( ! self::is_classic_site() || ! $screen || false !== strpos( (string) $text, 'wpuf-classic-footer' ) || ! current_user_can( wpuf_admin_role() ) ) {
            return $text;
        }

        // The admin app page prints its own footer (PageFooter) and hides WordPress's.
        if ( 'toplevel_page_wp-user-frontend' === $screen->id || ! preg_match( '/wpuf|user-frontend|wp-user-frontend/', $screen->id . ' ' . $screen->post_type ) ) {
            return $text;
        }

        $back = set_url_scheme( ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ) );

        return sprintf(
            '<span class="wpuf-classic-footer">%s <a href="%s" class="wpuf-classic-footer-switch" style="font-weight:600;text-decoration:underline;">%s</a></span>',
            esc_html__( 'We have redesigned the User Frontend admin. The classic screens will be removed in a future version.', 'wp-user-frontend' ),
            esc_url( $this->site_switch_url( self::NEW_UI, $back ) ),
            esc_html__( 'Try the new design →', 'wp-user-frontend' )
        );
    }

    /**
     * Switchable screens: menu slug => [ key, classic screen class ].
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function screens() {
        $screens = [
            'wpuf-post-forms'  => [
                'key'     => 'post_forms',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\Post_Forms::class,
            ],
            'wpuf-settings'    => [
                'key'     => 'settings',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\Settings::class,
            ],
            'wpuf_tools'       => [
                'key'     => 'tools',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\Tools::class,
            ],
            'wpuf_transaction' => [
                'key'     => 'transactions',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\Transactions::class,
            ],
            'wpuf_subscription' => [
                'key'     => 'subscriptions',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\Subscriptions::class,
            ],
            'wpuf_userlisting' => [
                'key'     => 'user_directories',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\User_Directories::class,
            ],
            'wpuf_subscribers' => [
                'key'     => 'subscribers',
                'classic' => \WeDevs\Wpuf\Legacy\Screens\Subscribers::class,
                // A page under the pack post type: its load hook only fires on this URL.
                'parent'  => 'edit.php?post_type=wpuf_subscription',
            ],
        ];

        /**
         * Filters the admin screens that have a classic version (Pro adds its own).
         *
         * @since WPUF_SINCE
         *
         * @param array $screens menu slug => [ 'key' => string, 'classic' => class name ]
         */
        return (array) apply_filters( 'wpuf_admin_ui_screens', $screens );
    }

    /**
     * The screen entry of a menu slug, null when it has no classic version.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return array|null
     */
    public function screen( $slug ) {
        $screens = $this->screens();

        // On a new-UI site the classic class is not loaded (no class_exists() autoload): only its name is needed for the switch link.
        if ( empty( $screens[ $slug ]['key'] ) || empty( $screens[ $slug ]['classic'] ) || ( self::is_classic_site() && ! class_exists( $screens[ $slug ]['classic'] ) ) ) {
            return null;
        }

        return $screens[ $slug ];
    }

    /**
     * The site's UI: new or classic.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public static function site_ui() {
        /**
         * Filters the site's User Frontend UI (admin screens and frontend).
         *
         * Add it from a plugin or mu-plugin: the frontend, admin-ajax and Pro
         * services read it on `plugins_loaded`, so a filter added later (for
         * example from a theme) changes the admin screens only.
         *
         * @since WPUF_SINCE
         *
         * @param string $ui new|classic
         */
        // Nothing stored (a fresh install, or a site updating from 4.x): the new UI.
        // The classic UI runs only when an admin chose it (Settings notice, footer link).
        $ui = apply_filters( 'wpuf_ui', (string) wpuf_get_option( 'admin_ui', 'wpuf_general', self::NEW_UI ) );

        return self::CLASSIC_UI === $ui ? self::CLASSIC_UI : self::NEW_UI;
    }

    /**
     * Whether the site runs the classic UI (admin and frontend).
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public static function is_classic_site() {
        return self::CLASSIC_UI === self::site_ui();
    }

    /**
     * The UI an admin screen opens in.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return string new|classic
     */
    public function engine( $slug ) {
        $screen = $this->screen( $slug );

        if ( ! $screen ) {
            return self::NEW_UI;
        }

        $engine = self::site_ui();

        // Only a classic site may send one screen back to the new UI; a new site never opens develop's code.
        if ( self::CLASSIC_UI === $engine ) {
            /**
             * Filters the UI of one admin screen (classic sites only).
             *
             * @since WPUF_SINCE
             *
             * @param string $engine new|classic
             * @param string $key    Screen key (settings, post_forms, ...)
             * @param int    $user   User id
             */
            $engine = apply_filters( 'wpuf_admin_ui_engine', $engine, $screen['key'], get_current_user_id() );
        }

        return self::CLASSIC_UI === $engine ? self::CLASSIC_UI : self::NEW_UI;
    }

    /**
     * Whether an admin screen opens classic.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return bool
     */
    public function is_classic( $slug ) {
        return self::CLASSIC_UI === $this->engine( $slug );
    }

    /**
     * The classic screen object of a slug, built once.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return object|null
     */
    public function classic_screen( $slug ) {
        static $built = [];

        $screen = $this->screen( $slug );

        if ( ! $screen ) {
            return null;
        }

        if ( ! isset( $built[ $slug ] ) ) {
            $class           = $screen['classic'];
            $built[ $slug ] = new $class();
        }

        return $built[ $slug ];
    }

    /**
     * URL that switches the site's UI from a screen ('' when the screen has
     * no classic version).
     *
     * @since WPUF_SINCE
     *
     * @param string $slug   Menu slug
     * @param string $target new|classic
     *
     * @return string
     */
    public function switch_url( $slug, $target ) {
        $screen = $this->screen( $slug );

        if ( ! $screen ) {
            return '';
        }

        // Raw `&` (not wp_nonce_url()'s `&amp;`): the URL also travels in the React boot JSON.
        return add_query_arg(
            [
                'page'           => $slug,
                'wpuf_ui'        => self::CLASSIC_UI === $target ? self::CLASSIC_UI : self::NEW_UI,
                'wpuf_ui_screen' => $screen['key'],
                '_wpnonce'       => wp_create_nonce( self::NONCE_ACTION ),
            ],
            admin_url( 'admin.php' )
        );
    }

    /**
     * Save a switch and reload the screen without the switch arguments.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function handle_switch() {
        if ( isset( $_GET['wpuf_ui'], $_GET['wpuf_ui_screen'] ) && 'site' === $_GET['wpuf_ui_screen'] ) {
            $this->handle_site_switch();

            return;
        }

        if ( ! isset( $_GET['wpuf_ui'], $_GET['wpuf_ui_screen'], $_GET['page'] ) ) {
            return;
        }

        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
            return;
        }

        if ( ! current_user_can( wpuf_admin_role() ) ) {
            return;
        }

        $slug   = sanitize_key( wp_unslash( $_GET['page'] ) );
        $target = sanitize_key( wp_unslash( $_GET['wpuf_ui'] ) );
        $screen = $this->screen( $slug );

        if ( ! $screen || sanitize_key( wp_unslash( $_GET['wpuf_ui_screen'] ) ) !== $screen['key'] || ! in_array( $target, [ self::NEW_UI, self::CLASSIC_UI ], true ) ) {
            return;
        }

        // The whole site switches (admin and frontend); the user lands back on the screen they switched from.
        $general             = (array) get_option( 'wpuf_general', [] );
        $general['admin_ui'] = $target;
        update_option( 'wpuf_general', $general );

        /**
         * Fires after an admin switched the site's UI.
         *
         * @since WPUF_SINCE
         *
         * @param string $key    Screen key the switch was made from
         * @param string $target new|classic
         * @param int    $user   User id
         */
        do_action( 'wpuf_admin_ui_switched', $screen['key'], $target, get_current_user_id() );

        // Same screen, same arguments (e.g. the pack of the Subscribers list), without the switch ones.
        $args = [ 'page' => $slug ];

        foreach ( wp_unslash( $_GET ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each kept value is sanitized below.
            if ( is_string( $value ) && ! in_array( $key, [ 'page', 'wpuf_ui', 'wpuf_ui_screen', '_wpnonce' ], true ) ) {
                // Not sanitize_key(): it lowercases, and screens read e.g. `post_ID`.
                $args[ preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key ) ] = sanitize_text_field( $value );
            }
        }

        wp_safe_redirect( add_query_arg( $args, admin_url( isset( $screen['parent'] ) ? $screen['parent'] : 'admin.php' ) ) );
        exit;
    }

    /**
     * A switch made from any admin page (site_switch_url()): store it, then
     * land on the given admin URL.
     *
     * @return void
     */
    private function handle_site_switch() {
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
            return;
        }

        if ( ! current_user_can( wpuf_admin_role() ) ) {
            return;
        }

        $target = isset( $_GET['wpuf_ui'] ) ? sanitize_key( wp_unslash( $_GET['wpuf_ui'] ) ) : '';

        if ( ! in_array( $target, [ self::NEW_UI, self::CLASSIC_UI ], true ) ) {
            return;
        }

        $general             = (array) get_option( 'wpuf_general', [] );
        $general['admin_ui'] = $target;
        update_option( 'wpuf_general', $general );

        /** This action is documented in handle_switch() */
        do_action( 'wpuf_admin_ui_switched', 'site', $target, get_current_user_id() );

        $back = isset( $_GET['wpuf_ui_back'] ) ? sanitize_text_field( wp_unslash( $_GET['wpuf_ui_back'] ) ) : '';

        // The admin app sends the screen relative to wp-admin (`admin.php?page=wpuf-settings`).
        if ( '' !== $back && ! preg_match( '#^https?://#i', $back ) ) {
            $back = admin_url( ltrim( $back, '/' ) );
        }

        $back = esc_url_raw( $back );

        // Only back into this site's admin.
        if ( '' === $back || 0 !== strpos( $back, admin_url() ) ) {
            $back = admin_url( 'admin.php?page=wp-user-frontend' );
        }

        wp_safe_redirect( $back );
        exit;
    }
}
