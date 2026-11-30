<?php

namespace WeDevs\Wpuf\Admin;

/**
 * Classic (4.3.x) or new (React) admin screens, one choice per user for the
 * whole User Frontend admin (as WP ERP's HR switch).
 *
 * Order: the site setting that forces one UI for everybody
 * (Settings > General "Admin interface"), then the user's own choice (user
 * meta, remembered), then the new UI. A screen has a classic version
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
    const USER_META    = 'wpuf_admin_ui';
    const NONCE_ACTION = 'wpuf_switch_ui';

    public function __construct() {
        add_action( 'admin_init', [ $this, 'handle_switch' ] );
        // What the classic screens need outside their own page (options.php save, admin-ajax import).
        add_action( 'admin_init', [ \WeDevs\Wpuf\Legacy\Bootstrap::class, 'admin_init' ] );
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

        if ( empty( $screens[ $slug ]['key'] ) || empty( $screens[ $slug ]['classic'] ) || ! class_exists( $screens[ $slug ]['classic'] ) ) {
            return null;
        }

        return $screens[ $slug ];
    }

    /**
     * The UI forced for everybody: '' (each user chooses), new or classic.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function forced() {
        $forced = (string) wpuf_get_option( 'admin_ui', 'wpuf_general', '' );

        return in_array( $forced, [ self::NEW_UI, self::CLASSIC_UI ], true ) ? $forced : '';
    }

    /**
     * The UI a screen opens in for the current user.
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

        $engine = $this->forced();

        // One choice for the whole User Frontend admin, remembered per user (as WP ERP's HR switch).
        if ( '' === $engine ) {
            $engine = self::CLASSIC_UI === get_user_meta( get_current_user_id(), self::USER_META, true ) ? self::CLASSIC_UI : self::NEW_UI;
        }

        /**
         * Filters the UI of an admin screen for the current user.
         *
         * @since WPUF_SINCE
         *
         * @param string $engine new|classic
         * @param string $key    Screen key (settings, post_forms, ...)
         * @param int    $user   User id
         */
        $engine = apply_filters( 'wpuf_admin_ui_engine', $engine, $screen['key'], get_current_user_id() );

        return self::CLASSIC_UI === $engine ? self::CLASSIC_UI : self::NEW_UI;
    }

    /**
     * Whether a screen opens classic for the current user.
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
     * URL that switches a screen for the current user ('' when the switch is
     * not available: no classic version, or one UI is forced).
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

        if ( ! $screen || '' !== $this->forced() ) {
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

        // One UI forced for everybody: the choice can not be stored.
        if ( '' === $this->forced() ) {
            $user = get_current_user_id();

            // The whole admin switches; the user lands back on the screen they switched from.
            update_user_meta( $user, self::USER_META, $target );

            /**
             * Fires after a user switched an admin screen.
             *
             * @since WPUF_SINCE
             *
             * @param string $key    Screen key
             * @param string $target new|classic
             * @param int    $user   User id
             */
            do_action( 'wpuf_admin_ui_switched', $screen['key'], $target, $user );
        }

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
}
