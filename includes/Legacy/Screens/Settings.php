<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Legacy\Lib\Settings_API;

/**
 * Classic Settings screen: develop's (4.3.x) User Frontend > Settings page,
 * copied as it was (WeDevs settings API, develop's field list and scripts).
 * Opens when the user switched Settings to classic or the site forces the
 * classic screens (Admin\Ui_Switch, ADR 0010). Removed with the classic screens.
 *
 * @since WPUF_SINCE
 */
class Settings {

    /**
     * @var Settings_API
     */
    private $api;

    public function __construct() {
        $this->api = self::api();
    }

    /**
     * The settings API with develop's sections and fields, set up once.
     *
     * @since WPUF_SINCE
     *
     * @return Settings_API
     */
    public static function api() {
        static $api = null;

        if ( null === $api ) {
            require_once WPUF_INCLUDES . '/Legacy/functions/settings-options.php';

            $api = new Settings_API();
            $api->set_sections( wpuf_legacy_settings_sections() );
            $api->set_fields( self::renderable( wpuf_legacy_settings_fields() ) );
        }

        return $api;
    }

    /**
     * The fields the classic API can draw. Pro 5 adds fields through the same
     * filters in the new screen's shapes (a `callback` type without a callback,
     * options with label arrays, a second copy of a free field); those are left
     * out or reduced to develop's shape until Pro's classic copy registers its
     * own (ADR 0010, plan phase 6).
     *
     * @since WPUF_SINCE
     *
     * @param array $fields section => fields
     *
     * @return array
     */
    private static function renderable( array $fields ) {
        foreach ( $fields as $section => $list ) {
            $seen = [];
            $keep = [];

            foreach ( (array) $list as $field ) {
                $name = isset( $field['name'] ) ? $field['name'] : '';
                $type = isset( $field['type'] ) ? $field['type'] : 'text';

                if ( '' === $name ) {
                    continue;
                }

                // v5 keeps develop's callback names as empty deprecated stubs: use develop's copy.
                if ( ! empty( $field['callback'] ) && is_string( $field['callback'] ) && 0 === strpos( $field['callback'], 'wpuf_' ) && function_exists( 'wpuf_legacy_' . substr( $field['callback'], 5 ) ) ) {
                    $field['callback'] = 'wpuf_legacy_' . substr( $field['callback'], 5 );
                }

                if ( empty( $field['callback'] ) ? ! method_exists( Settings_API::class, 'callback_' . $type ) : ! is_callable( $field['callback'] ) ) {
                    continue;
                }

                if ( empty( $field['callback'] ) && 'gateway_selector' !== $type && ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                    foreach ( $field['options'] as $key => $label ) {
                        if ( is_array( $label ) ) {
                            $field['options'][ $key ] = isset( $label['label'] ) ? $label['label'] : $key;
                        }
                    }
                }

                // A field registered again under the same name (Pro's login layout over free's
                // preview) replaces the first in its place, as develop's add_settings_field() did.
                if ( isset( $seen[ $name ] ) ) {
                    $keep[ $seen[ $name ] ] = $field;
                    continue;
                }

                $seen[ $name ] = count( $keep );
                $keep[]        = $field;
            }

            $fields[ $section ] = $keep;
        }

        return $fields;
    }

    /**
     * Register the classic settings with WordPress when the classic form posts
     * to options.php (the new screen saves through REST and never does).
     * Hooked on admin_init by Admin\Ui_Switch.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function register_for_save() {
        global $pagenow;

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checks the nonce of the posted option group.
        $group = isset( $_POST['option_page'] ) ? sanitize_key( wp_unslash( $_POST['option_page'] ) ) : '';

        if ( 'options.php' !== $pagenow || '' === $group ) {
            return;
        }

        $api      = self::api();
        $sections = wp_list_pluck( wpuf_legacy_settings_sections(), 'id' );

        if ( ! in_array( $group, $sections, true ) ) {
            return;
        }

        $api->admin_init();
        self::keep_unknown_keys( $group );
    }

    /**
     * A classic save posts only the fields develop knew. Keys the new screen
     * added to the same option (e.g. Admin interface on the new screen) are
     * kept instead of being dropped.
     *
     * @since WPUF_SINCE
     *
     * @param string $section Option name
     *
     * @return void
     */
    private static function keep_unknown_keys( $section ) {
        $fields = wpuf_legacy_settings_fields();
        $known  = isset( $fields[ $section ] ) ? wp_list_pluck( (array) $fields[ $section ], 'name' ) : [];

        add_filter(
            'pre_update_option_' . $section,
            function ( $value, $old ) use ( $known ) {
                if ( ! is_array( $value ) || ! is_array( $old ) ) {
                    return $value;
                }

                foreach ( $old as $key => $stored ) {
                    if ( ! array_key_exists( $key, $value ) && ! in_array( $key, $known, true ) ) {
                        $value[ $key ] = $stored;
                    }
                }

                return $value;
            },
            10,
            2
        );
    }

    /**
     * Load step (load-{page} hook): develop's scripts and styles, the settings
     * fields for the page.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load() {
        $this->api->admin_init();

        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 20 );
    }

    /**
     * Develop's settings page assets; the new screen's shared admin script and
     * style are taken off this page so the two do not both run.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function enqueue() {
        Assets::enqueue_common();

        wp_enqueue_script( 'wpuf-legacy-subscriptions', WPUF_ASSET_URI . '/legacy/js/subscriptions-old.js', [ 'jquery' ], WPUF_VERSION, true );
        wp_enqueue_script( 'wpuf-legacy-settings', WPUF_ASSET_URI . '/legacy/js/admin/settings.js', [ 'jquery' ], WPUF_VERSION, true );
    }

    /**
     * Develop's page markup, with the notice that leads back to the new screen.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function render() {
        ?>
        <div class="wrap">
            <h2 class="with-headway-icon">
                <span class="title-area">
                    <?php esc_html_e( 'Settings', 'wp-user-frontend' ); ?>
                </span>
                <span class="flex-end">
                    <span
                        id="wpuf-headway-icon"
                        class="wpuf-border wpuf-border-gray-100 wpuf-mr-[16px] wpuf-rounded-full wpuf-p-1 wpuf-shadow-sm hover:wpuf-bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                    ></span>
                    <a class="feedback-link" target="_blank" href="<?php echo esc_url( 'https://feedback.wedevs.com/b/user-frontend' ); ?>">💡 <?php esc_html_e( 'Submit Ideas', 'wp-user-frontend' ); ?></a>
                </span>
            </h2>
            <div class="wpuf-settings-wrap">
                <?php
                settings_errors();

                $this->api->show_navigation();
                $this->api->show_forms();
                ?>
            </div>
        </div>
        <?php
    }
}
