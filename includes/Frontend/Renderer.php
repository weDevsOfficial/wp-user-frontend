<?php
/**
 * Mounts the React frontend apps for the WPUF shortcodes
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend;

use WeDevs\Wpuf\Platform\Contracts\App_Renderer;

/**
 * The frontend shortcodes (post form, edit form, registration / profile,
 * login screens, account) render their React app (`frontend-react-architecture.md`
 * 4.1): this class prints the mount with its boot data and enqueues the app.
 * The classic PHP render stays only where it must:
 *
 * - a theme overrides one of the part's templates (`wpuf/<template>` in the
 *   child or parent theme), so a site's own markup keeps working;
 * - the block render callback and the Elementor widgets, which render their
 *   own way (with_source());
 * - the admin, and an app whose bundle is not built.
 *
 * @since WPUF_SINCE
 */
class Renderer implements App_Renderer {

    /**
     * App per part: part => [ app script name, templates a theme can override ].
     *
     * @since WPUF_SINCE
     */
    const PARTS = [
        'post_form'      => [ 'forms', [] ],
        'edit_form'      => [ 'forms', [] ],
        'registration'   => [ 'forms', [] ],
        'profile'        => [ 'forms', [] ],
        'login'          => [ 'login', [ 'login-form.php' ] ],
        // The logged-in view of [wpuf-login] / [wpuf-registration]: a server-rendered card in the kit look.
        'logged_in'      => [ 'login', [ 'logged-in.php' ] ],
        'lost_password'  => [ 'login', [ 'lost-pass-form.php' ] ],
        'reset_password' => [ 'login', [ 'reset-pass-form.php' ] ],
        'plans'          => [ 'plans', [ 'subscriptions/listing.php', 'subscriptions/pack-details.php' ] ],
        // The pay page (Payment::payment_page(), Checkout_Service): no template to override.
        'checkout'       => [ 'checkout', [] ],
        'plan_info'      => [ 'plans', [ 'dashboard/subscription.php' ] ],
        // `[wpuf_dashboard]`: the list a theme can override in dashboard.php / dashboard/list.php.
        'dashboard'      => [ 'dashboard', [ 'dashboard.php', 'dashboard/list.php' ] ],
        // `[wpuf_user_listing]`: Pro's directory and profile templates a theme can override.
        'user_directory' => [ 'user-directory', [ 'layout-1.php', 'layout-2.php', 'layout-3.php', 'layout-4.php', 'layout-5.php', 'layout-6.php', 'layout-7.php', 'layout-8.php', 'layout-9.php', 'layout-10.php', 'user-profile.php' ] ],
        'account'        => [ 'account', [ 'account.php', 'unauthorized.php', 'submit-post.php', 'dashboard/dashboard.php', 'dashboard/posts.php', 'dashboard/edit-profile.php', 'dashboard/change-password.php', 'dashboard/billing-address.php', 'dashboard/subscription.php' ] ],
    ];

    /**
     * Where the current shortcode call comes from ('shortcode', 'block', 'elementor').
     *
     * @var string
     */
    private static $source = 'shortcode';

    /**
     * Parts rendered as React during this request.
     *
     * @var array
     */
    private $rendered = [];

    /**
     * The part whose React markup is being built right now ('' when none).
     * While set, the classic asset listeners (`wpuf_before_form_render`) stay quiet.
     *
     * @var string
     */
    private $building = '';

    /**
     * Whether an app bundle exists on disk (the PHP part ships before the apps).
     *
     * @since WPUF_SINCE
     *
     * @param string $app App name ('forms', 'account')
     *
     * @return bool
     */
    public function app_built( $app ) {
        return file_exists( WPUF_ROOT . '/assets/js/frontend/' . self::bundle( $app ) . '.js' )
            && file_exists( WPUF_ROOT . '/assets/js/frontend/runtime.js' );
    }

    /**
     * The bundle name of an app (the account bundle is `account-page`, so its
     * sheet does not collide with the classic account.css).
     *
     * @since WPUF_SINCE
     *
     * @param string $app App name
     *
     * @return string
     */
    public static function bundle( $app ) {
        return 'account' === $app ? 'account-page' : $app;
    }

    /**
     * Run a shortcode call under a source other than the shortcode itself
     * (the block render callback, an Elementor widget), which keeps their own
     * classic render.
     *
     * @since WPUF_SINCE
     *
     * @param string   $source  'block' or 'elementor'
     * @param callable $render  Produces the markup
     *
     * @return mixed What $render returned
     */
    public static function with_source( $source, callable $render ) {
        $previous     = self::$source;
        self::$source = (string) $source;

        try {
            return $render();
        } finally {
            self::$source = $previous;
        }
    }

    /**
     * The source of the current shortcode call.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public static function source() {
        return self::$source;
    }

    /**
     * Whether a theme overrides any template of a part (`wpuf_load_template` order).
     *
     * @since WPUF_SINCE
     *
     * @param string $part Part
     *
     * @return bool
     */
    public function has_template_override( $part ) {
        if ( empty( self::PARTS[ $part ][1] ) ) {
            return false;
        }

        $dirs = array_unique( [ get_stylesheet_directory() . '/wpuf/', get_template_directory() . '/wpuf/' ] );

        foreach ( self::PARTS[ $part ][1] as $file ) {
            foreach ( $dirs as $dir ) {
                if ( file_exists( $dir . $file ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether this call renders the React app of a part (else the classic template).
     *
     * @since WPUF_SINCE
     *
     * @param string $part Part (a PARTS key)
     *
     * @return bool
     */
    public function mounts( $part ) {
        return isset( self::PARTS[ $part ] )
            && ! is_admin()
            && 'shortcode' === self::$source
            && $this->app_built( self::PARTS[ $part ][0] )
            && ! $this->has_template_override( $part );
    }

    /**
     * The wrapper a React app mounts into, with its boot data and a skeleton,
     * and the app's scripts enqueued. The wrapper keeps the classic wrapper
     * classes so CSS written for them still applies.
     *
     * @since WPUF_SINCE
     *
     * @param string $part     Part
     * @param array  $data     Boot data (JSON for the app)
     * @param string $skeleton Skeleton markup (already escaped)
     * @param string $classes  Wrapper classes
     * @param string $style    CSS declarations for the mount, from checked values
     *
     * @return string
     */
    public function markup( $part, array $data, $skeleton = '', $classes = '', $style = '' ) {
        $app = isset( self::PARTS[ $part ] ) ? self::PARTS[ $part ][0] : 'forms';

        $this->rendered[ $part ] = true;
        $this->enqueue( $app );

        $id = 'wpuf-' . str_replace( '_', '-', $part ) . '-' . ( isset( $data['id'] ) ? (int) $data['id'] : 0 ) . '-' . wp_unique_id();

        return sprintf(
            '<div id="%1$s" class="wpuf-frontend %2$s" data-wpuf-mount="%3$s"%6$s><script type="application/json" class="wpuf-boot">%4$s</script>%5$s</div>',
            esc_attr( $id ),
            esc_attr( trim( $classes ) ),
            esc_attr( $app ),
            wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ),
            $skeleton,
            '' === $style ? '' : ' style="' . esc_attr( $style ) . '"'
        );
    }

    /**
     * Build a part's React markup: the classic asset listeners on the hooks
     * the schema captures must not enqueue the classic bundle meanwhile.
     *
     * @since WPUF_SINCE
     *
     * @param string   $part  Part
     * @param callable $build Produces the markup
     *
     * @return mixed What $build returned
     */
    public function build( $part, callable $build ) {
        $previous       = $this->building;
        $this->building = (string) $part;

        try {
            return $build();
        } finally {
            $this->building = $previous;
        }
    }

    /**
     * Whether a React part is being built right now.
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public function building() {
        return '' !== $this->building;
    }

    /**
     * A notice in place of a part that cannot show (a closed form, a form or
     * directory that is not published), in the frontend notice look.
     *
     * @since WPUF_SINCE
     *
     * @param string $message Message (HTML allowed in post content)
     *
     * @return string
     */
    public function notice( $message ) {
        wp_enqueue_style( 'wpuf-frontend-tw-style' ); // with the kit sheet (wpuf-frontend-runtime-style) before it

        return '<div class="wpuf-frontend wpuf-form-gate"><div class="wpuf-info">' . wp_kses_post( $message ) . '</div></div>';
    }

    /**
     * Why a form or a user directory does not show, by its status: visitors
     * get a short line, users who can edit it get what to do.
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id Form or directory id
     * @param string $kind    form|directory
     *
     * @return string
     */
    public function unavailable_message( $post_id, $kind = 'form' ) {
        $status = get_post_status( $post_id );
        $editor = $status && current_user_can( 'edit_post', $post_id );
        $form   = 'directory' !== $kind;

        if ( ! $status ) {
            return $form ? __( 'Your selected form is no longer available.', 'wp-user-frontend' ) : __( 'This user directory is no longer available.', 'wp-user-frontend' );
        }

        if ( $editor && 'trash' === $status ) {
            return $form ? __( 'This form is in the trash. Restore it to show it here.', 'wp-user-frontend' ) : __( 'This user directory is in the trash. Restore it to show it here.', 'wp-user-frontend' );
        }

        if ( $editor ) {
            return $form ? __( 'This form is not published. Publish it to show it here.', 'wp-user-frontend' ) : __( 'This user directory is not published. Publish it to show it here.', 'wp-user-frontend' );
        }

        return $form ? __( 'This form is not available right now.', 'wp-user-frontend' ) : __( 'This user directory is not available right now.', 'wp-user-frontend' );
    }

    /**
     * The logged-in view of the login and registration shortcodes: the login
     * app's `loggedin` view (avatar, greeting, account and log out buttons;
     * the classic `logged-in.php` shows the same facts).
     *
     * @since WPUF_SINCE
     *
     * @param \WP_User $user The current user
     *
     * @return string
     */
    public function logged_in_card( \WP_User $user ) {
        $account = (int) wpuf_get_option( 'account_page', 'wpuf_my_account', 0 );
        $here    = get_permalink() ? get_permalink() : home_url( '/' );
        $avatar  = wpuf_get_user_avatar_data( $user, 144 );

        return $this->markup(
            'logged_in',
            [
                'view'        => 'loggedin',
                'user'        => [
                    'display_name' => (string) $user->display_name,
                    'login'        => (string) $user->user_login,
                    'avatar'       => [
                        'url'      => $avatar['url'] ? (string) $avatar['url'] : '',
                        'initials' => (string) $avatar['initials'],
                    ],
                ],
                // No account button on the account page itself.
                'account_url' => $account && get_queried_object_id() !== $account ? (string) get_permalink( $account ) : '',
                // wp_logout_url() escapes & for markup; JSON needs the plain URL.
                'logout_url'  => html_entity_decode( wp_logout_url( $here ), ENT_QUOTES, 'UTF-8' ),
            ],
            '',
            'wpuf-user-loggedin'
        );
    }

    /**
     * A form that cannot be filled in yet (no fields): a centred card with an
     * icon, a title, the message and, for those who may edit forms, a button
     * to the builder. Same markup as the kit's StateCard.
     *
     * @since WPUF_SINCE
     *
     * @param array $state Schema state: title, message, action (label, url)
     *
     * @return string
     */
    private function state_card( array $state ) {
        $action = '';

        if ( ! empty( $state['action']['url'] ) ) {
            $action = sprintf( '<a class="wpuf-btn wpuf-btn--primary" href="%1$s">%2$s</a>', esc_url( $state['action']['url'] ), esc_html( isset( $state['action']['label'] ) ? $state['action']['label'] : '' ) );
        }

        return sprintf(
            '<div class="wpuf-frontend wpuf-form-gate"><div class="wpuf-state-card wpuf-state-card--empty" role="status"><span class="wpuf-state-card__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg></span><h3 class="wpuf-state-card__title">%1$s</h3><p class="wpuf-state-card__text">%2$s</p>%3$s</div></div>',
            esc_html( isset( $state['title'] ) ? $state['title'] : '' ),
            esc_html( isset( $state['message'] ) ? wp_strip_all_tags( $state['message'] ) : '' ),
            $action // Escaped above.
        );
    }

    /**
     * The markup a React form mounts into (post form, edit form, registration,
     * profile): the classic wrapper classes (so CSS written for them still
     * applies), the schema as boot data and a skeleton of the first rows. A
     * closed gate prints the classic notice instead of the app.
     *
     * @since WPUF_SINCE
     *
     * @param array  $schema The form schema (Form_Schema::build())
     * @param string $part   Part
     *
     * @return string
     */
    public function form_markup( array $schema, $part ) {
        if ( empty( $schema['state']['open'] ) ) {
            // The classic wrappers: a closed post form (pack, payment, limit) and the edit gates
            // (locks, pending, disabled) are `wpuf-info` boxes; login / role / profile gates `wpuf-message`.
            $reason = isset( $schema['state']['reason'] ) ? $schema['state']['reason'] : '';
            $post   = 'post' === ( isset( $schema['form_type'] ) ? $schema['form_type'] : 'post' );
            $class  = $post && ! in_array( $reason, [ 'login', 'role', '' ], true ) ? 'wpuf-info' : 'wpuf-message';

            wp_enqueue_style( 'wpuf-frontend-tw-style' ); // with the kit sheet (wpuf-frontend-runtime-style) before it

            if ( 'empty' === $reason ) {
                return $this->state_card( $schema['state'] );
            }

            // The way forward under the message: Log in / Register, See plans (#1938).
            $actions = '';

            foreach ( isset( $schema['state']['actions'] ) ? (array) $schema['state']['actions'] : [] as $action ) {
                if ( ! empty( $action['url'] ) ) {
                    $actions .= sprintf( '<a class="wpuf-btn %1$s" href="%2$s">%3$s</a>', ! empty( $action['primary'] ) ? 'wpuf-btn--primary' : 'wpuf-btn--secondary', esc_url( $action['url'] ), esc_html( isset( $action['label'] ) ? $action['label'] : '' ) );
                }
            }

            // The classic box (its class is what themes and scripts look for) in the kit's notice look.
            return '<div class="wpuf-frontend wpuf-form-gate"><div class="' . esc_attr( $class ) . '">' . wp_kses_post( isset( $schema['state']['message'] ) ? $schema['state']['message'] : '' ) . '</div>' . ( $actions ? '<div class="wpuf-state-card__actions wpuf-form-gate__actions">' . $actions . '</div>' : '' ) . '</div>';
        }

        // Only the icon sets this form shows.
        \WeDevs\Wpuf\Icon_Sets::enqueue( $schema );

        if ( ! empty( $schema['needs']['editor'] ) ) {
            wp_enqueue_editor();
            wp_enqueue_media();
        } elseif ( ! empty( $schema['needs']['editor_lite'] ) ) {
            // TipTap fields only: wp.editor.autop() without TinyMCE.
            wp_enqueue_script( 'editor' );
        }

        $layout   = isset( $schema['layout']['layout'] ) ? $schema['layout']['layout'] : 'layout1';
        $position = isset( $schema['layout']['label_position'] ) ? $schema['layout']['label_position'] : 'left';
        $rows     = '';

        // The classic sheets the PHP form loads (Frontend::enqueue_form_assets,
        // Frontend_Render_Form): the React form keeps the classic markup, so
        // the same layout CSS styles it. Profile form templates are Pro's
        // (Profile_Form::mount_profile_form).
        wp_enqueue_style( 'wpuf-layout1' );
        wp_enqueue_style( 'wpuf-frontend-forms' );
        wp_enqueue_style( 'wpuf-dialog' );
        wp_enqueue_script( 'wpuf-dialog' );

        if ( 'post' === ( isset( $schema['form_type'] ) ? $schema['form_type'] : 'post' ) && empty( $schema['layout']['use_theme_css'] ) && preg_match( '/^layout[1-5]$/', $layout ) ) {
            wp_enqueue_style( 'wpuf-' . $layout );
        }

        foreach ( array_slice( isset( $schema['fields'] ) ? $schema['fields'] : [], 0, 4 ) as $field ) {
            $rows .= '<li class="wpuf-el wpuf-skeleton-row"><div class="wpuf-label"><span class="wpuf-skeleton wpuf-skeleton-label"></span></div><div class="wpuf-fields"><span class="wpuf-skeleton wpuf-skeleton-input"></span></div></li>';
        }

        $skeleton = sprintf(
            '<form class="wpuf-form-add wpuf-form-%1$s wpuf-form-boot" aria-busy="true"><ul class="wpuf-form form-label-%2$s">%3$s<li class="wpuf-submit"><span class="wpuf-skeleton wpuf-skeleton-button"></span></li></ul></form>',
            esc_attr( $layout ),
            esc_attr( $position ),
            $rows
        );

        return $this->markup( $part, $schema, $skeleton, 'wpuf-form-root' );
    }

    /**
     * Whether a part was rendered as React in this request (the classic
     * assets stay off the page then).
     *
     * @since WPUF_SINCE
     *
     * @param string $part Part, or '' for any
     *
     * @return bool
     */
    public function rendered( $part = '' ) {
        return '' === $part ? ! empty( $this->rendered ) : ! empty( $this->rendered[ $part ] );
    }

    /**
     * Enqueue the runtime and one app (section 10 loading rule: only from here).
     *
     * @since WPUF_SINCE
     *
     * @param string $app App name
     *
     * @return void
     */
    public function enqueue( $app ) {
        wp_enqueue_style( 'wpuf-frontend-tw-style' ); // with the kit sheet (wpuf-frontend-runtime-style) before it

        // Settings > Appearance: once per page, on the runtime sheet every app loads.
        static $colors = false;

        if ( ! $colors ) {
            $colors = true;
            $css    = wpuf()->platform()->get( Appearance::class )->css();

            if ( $css ) {
                wp_add_inline_style( 'wpuf-frontend-runtime-style', $css );
            }
        }
        wp_enqueue_style( 'wpuf-frontend-' . $app . '-style' );
        wp_enqueue_script( 'wpuf-frontend-' . $app );

        // Theme and add-on scripts written for the classic form read its
        // `wpuf_frontend` object (nonce, REST data, asset URL): React form
        // pages get the same keys the checkout page has.
        if ( 'forms' === $app && ! wp_script_is( 'wpuf-frontend-form', 'enqueued' ) ) {
            $data = (string) wp_scripts()->get_data( 'wpuf-frontend-forms', 'data' );

            if ( false === strpos( $data, 'var wpuf_frontend ' ) ) {
                wp_localize_script(
                    'wpuf-frontend-forms',
                    'wpuf_frontend',
                    /** This filter is documented in includes/Frontend.php */
                    apply_filters(
                        'wpuf_frontend_object',
                        [
                            'asset_url' => WPUF_ASSET_URI,
                            'ajaxurl'   => admin_url( 'admin-ajax.php' ),
                            'nonce'     => wp_create_nonce( 'wpuf_nonce' ),
                            'rest'      => wpuf_rest_script_data(),
                        ]
                    )
                );
            }
        }

        /**
         * Fires when a frontend React app is enqueued: add-ons enqueue the
         * bundles that register their field components with the kit.
         *
         * @since WPUF_SINCE
         *
         * @param string $app 'forms' | 'account'
         */
        do_action( 'wpuf_frontend_fields', $app );
    }
}
