<?php
/**
 * Free/Pro version guard
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform;

use WeDevs\Wpuf\Platform\Contracts\Hookable;

/**
 * Free updates from wordpress.org before Pro (D10). An older Pro (before
 * 5.0.0, no `WPUF_PRO_PLATFORM_VERSION`) is built on code this version no
 * longer has, so it is not started: free runs as the free plugin
 * (wpuf_is_pro_active() is false) and one notice asks to update Pro. Pro
 * 5.0.0+ declares its platform version when its file loads.
 *
 * @since WPUF_SINCE
 */
class VersionGuard implements Hookable {

    /**
     * Pro platform version this free version needs.
     */
    const REQUIRED_PRO_PLATFORM = '1.0';

    /**
     * Pro version that brings that platform (shown in the notice).
     */
    const REQUIRED_PRO_VERSION = '5.0.0';

    /**
     * Scripts an older Pro enqueues for the Vue form builder.
     */
    const LEGACY_PRO_BUILDER_SCRIPTS = [
        'wpuf-form-builder-components-pro',
        'wpuf-form-builder-field-option-data-pro',
        'wpuf-form-builder-mixins-pro',
        'wpuf-form-builder-wpuf-forms-pro',
        'wpuf-form-builder-wpuf-profile',
        'wpuf-vue',
        'wpuf-vuex',
    ];

    /**
     * Hook the guard.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'admin_enqueue_scripts', [ $this, 'skip_legacy_pro_builder' ], 999 );
        add_action( 'admin_notices', [ $this, 'pro_update_notice' ] );
        add_action( 'admin_post_wpuf_update_pro_now', [ $this, 'update_pro_now' ] );
        add_action( 'admin_init', [ $this, 'schedule_pro_update' ] );
        add_filter( 'the_content', [ $this, 'keep_restricted_content' ], 99 );
    }

    /**
     * While an older Pro is stopped, its content restriction does not run: a post
     * Pro restricts to members stays hidden from visitors instead of going public.
     *
     * @since WPUF_SINCE
     *
     * @param string $content Post content
     *
     * @return string
     */
    public function keep_restricted_content( $content ) {
        $post = get_post();

        if ( ! $post || ! self::pro_needs_update() || current_user_can( 'manage_options' ) ) {
            return $content;
        }

        $display_to = get_post_meta( $post->ID, '_wpuf_res_display', true );

        // Logged-in only stays open to members; a subscription check needs Pro, so it stays closed.
        if ( ! in_array( $display_to, [ 'loggedin', 'subscription' ], true ) || ( 'loggedin' === $display_to && is_user_logged_in() ) ) {
            return $content;
        }

        return '<div class="wpuf-info wpuf-restrict-message">' . esc_html__( 'This content is available to members only.', 'wp-user-frontend' ) . '</div>';
    }

    /**
     * The plugin file (folder/file.php) of the installed Pro, also when it is a
     * stopped older Pro, or '' when Pro is not loaded.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public static function pro_basename() {
        if ( ! class_exists( 'WP_User_Frontend_Pro', false ) ) {
            return '';
        }

        return plugin_basename( ( new \ReflectionClass( 'WP_User_Frontend_Pro' ) )->getFileName() );
    }


    /**
     * The one-click "Update now" URL for Pro when WordPress has an update for it.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    private function pro_update_url() {
        if ( '' === self::pro_basename() || ! current_user_can( 'update_plugins' ) ) {
            return '';
        }

        return wp_nonce_url( admin_url( 'admin-post.php?action=wpuf_update_pro_now' ), 'wpuf_update_pro_now' );
    }

    /**
     * WordPress auto-updates: when the admin turned automatic updates on for
     * Pro, run WordPress's updater soon (it runs twice a day otherwise), at
     * most once an hour, so Pro follows free within minutes. With automatic
     * updates off nothing runs on its own; the notice's button is the way.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function schedule_pro_update() {
        $plugin = self::pro_basename();

        if ( ! self::pro_needs_update() || '' === $plugin || get_transient( 'wpuf_pro_auto_update' ) ) {
            return;
        }

        if ( ! wp_is_auto_update_enabled_for_type( 'plugin' ) || ! in_array( $plugin, (array) get_site_option( 'auto_update_plugins', [] ), true ) ) {
            return;
        }

        set_transient( 'wpuf_pro_auto_update', 1, HOUR_IN_SECONDS );
        wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'wp_maybe_auto_update' );
    }

    /**
     * The notice's "Update now" button: ask for a fresh update offer, then run
     * WordPress's own plugin update for Pro. Without an offer (no valid license,
     * no connection) the admin is sent back with the reason.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function update_pro_now() {
        check_admin_referer( 'wpuf_update_pro_now' );

        $plugin = self::pro_basename();

        if ( '' === $plugin || ! current_user_can( 'update_plugins' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'wp-user-frontend' ), 403 );
        }

        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        $updates = get_site_transient( 'update_plugins' );

        if ( ! empty( $updates->response[ $plugin ] ) ) {
            wp_safe_redirect( wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $plugin ) ), 'upgrade-plugin_' . $plugin ) );
            exit;
        }

        wp_safe_redirect( add_query_arg( 'wpuf_pro_update', 'none', self_admin_url( 'plugins.php' ) ) );
        exit;
    }

    /**
     * Whether an active Pro is older than this version needs: its main
     * class is loaded but it declares no (or an older) platform version.
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public static function pro_needs_update() {
        return self::is_outdated_pro(
            class_exists( 'WP_User_Frontend_Pro', false ) ? ( defined( 'WPUF_PRO_VERSION' ) ? WPUF_PRO_VERSION : '' ) : null,
            defined( 'WPUF_PRO_PLATFORM_VERSION' ) ? WPUF_PRO_PLATFORM_VERSION : null
        );
    }

    /**
     * Whether a Pro with these versions is too old for this version.
     *
     * @since WPUF_SINCE
     *
     * @param string|null $pro_version          Pro version ('' when not known yet), null when Pro is not active.
     * @param string|null $pro_platform_version Pro platform version, null when Pro does not declare one.
     *
     * @return bool
     */
    public static function is_outdated_pro( $pro_version, $pro_platform_version ) {
        if ( null === $pro_version ) {
            return false;
        }

        return null === $pro_platform_version
            || version_compare( $pro_platform_version, self::REQUIRED_PRO_PLATFORM, '<' );
    }

    /**
     * Do not start an older Pro: its `plugins_loaded` boot is removed before
     * it runs (free's own `plugins_loaded` callbacks run first: free loads
     * before Pro). Called from free's loader.
     *
     * @since WPUF_SINCE
     *
     * @return bool Whether an older Pro was stopped
     */
    public static function stop_outdated_pro() {
        if ( ! self::pro_needs_update() || ! function_exists( 'wpuf_pro' ) || defined( 'WPUF_PRO_VERSION' ) ) {
            return false;
        }

        $stopped = remove_action( 'plugins_loaded', [ wpuf_pro(), 'init_plugin' ] );

        if ( $stopped ) {
            // Pro's own boot was the only place its updater and License page
            // started; keep both so the site can still update Pro.
            add_action( 'init', [ self::class, 'start_outdated_pro_updater' ] );
        }

        return $stopped;
    }

    /**
     * Keep the Appsero updater and License page of a stopped older Pro, as
     * its `Admin\Update::init_appsero()` did: Pro is not on wordpress.org, so
     * without them the site would never be offered the Pro update this
     * version asks for.
     *
     * @since WPUF_SINCE
     *
     * @return bool Whether the updater started
     */
    public static function start_outdated_pro_updater() {
        $updater = 'WeDevs\Wpuf\Pro\Admin\Appsero\Updater';

        if ( ! class_exists( 'WP_User_Frontend_Pro', false ) || ! class_exists( '\WeDevs\Wpuf\Lib\Appsero\Client' ) || ! class_exists( $updater ) ) {
            return false;
        }

        $file = ( new \ReflectionClass( 'WP_User_Frontend_Pro' ) )->getFileName();
        $key  = dirname( $file ) . '/includes/appsero_key.php';
        $hash = file_exists( $key ) ? require $key : '958afc63-99f8-4b98-b321-fcbc5cf95694';

        $client  = new \WeDevs\Wpuf\Lib\Appsero\Client( $hash, 'WPUF Pro', $file );
        $license = $client->license();

        if ( method_exists( $license, 'set_option_key' ) ) {
            $license->set_option_key( 'wpuf_license' );
        }

        $license->add_settings_page(
            [
                'type'        => 'submenu',
                'menu_title'  => 'License',
                'page_title'  => 'WPUF Pro License',
                'capability'  => 'manage_options',
                'parent_slug' => 'wp-user-frontend',
                'menu_slug'   => 'wpuf_updates',
            ]
        );

        $updater::init( $client );

        return true;
    }

    /**
     * Whether the current admin page is a WPUF form builder or forms list.
     *
     * @return bool
     */
    private function is_builder_screen() {
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.

        // The admin app page opens the builders as routes.
        return in_array( $page, [ 'wpuf-post-forms', 'wpuf-profile-forms' ], true ) || wpuf_is_admin_app();
    }

    /**
     * When an older Pro started anyway (it loaded before free), its Vue
     * builder scripts are not loaded on the React builder.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function skip_legacy_pro_builder() {
        if ( ! self::pro_needs_update() || ! $this->is_builder_screen() ) {
            return;
        }

        foreach ( self::LEGACY_PRO_BUILDER_SCRIPTS as $handle ) {
            wp_dequeue_script( $handle );
        }
    }

    /**
     * One notice on WPUF admin pages and the Plugins screen while Pro needs
     * an update.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function pro_update_notice() {
        if ( ! self::pro_needs_update() || ! current_user_can( wpuf_admin_role() ) ) {
            return;
        }

        global $pagenow;

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.

        if ( 0 !== strpos( $page, 'wpuf' ) && ! wpuf_is_admin_app() && 'plugins.php' !== $pagenow ) {
            return;
        }

        $url = $this->pro_update_url();

        printf(
            '<div class="notice notice-warning"><p><strong>%s</strong></p><p>%s</p>%s</div>',
            esc_html__( 'WP User Frontend Pro needs an update', 'wp-user-frontend' ),
            esc_html(
                sprintf(
                    /* translators: 1: WP User Frontend version, 2: required WP User Frontend Pro version */
                    __( 'WP User Frontend %1$s needs WP User Frontend Pro %2$s or newer. Pro features are paused until WP User Frontend Pro is updated. Your data is safe.', 'wp-user-frontend' ),
                    WPUF_VERSION,
                    self::REQUIRED_PRO_VERSION
                )
            ),
            ( $url ? sprintf( '<p><a class="button button-primary" href="%s">%s</a></p>', esc_url( $url ), esc_html__( 'Update WP User Frontend Pro now', 'wp-user-frontend' ) ) : '' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url() / esc_html__().
            . ( isset( $_GET['wpuf_pro_update'] ) ? '<p>' . esc_html__( 'No update for WP User Frontend Pro was offered. Check that your license is active (WP User Frontend > License), then try again.', 'wp-user-frontend' ) . '</p>' : '' ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.EscapeOutput.OutputNotEscaped -- display flag only; escaped above.
        );
    }
}
