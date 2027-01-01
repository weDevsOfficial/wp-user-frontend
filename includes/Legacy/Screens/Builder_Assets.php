<?php

namespace WeDevs\Wpuf\Legacy\Screens;

/**
 * Develop's form builder scripts and styles (develop's Assets registry,
 * 4.3.x), registered under develop's handle names on the classic builder page
 * only. The names stay develop's so code built against them (Pro's classic
 * builder scripts, add-ons) keeps its dependencies (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Builder_Assets {

    /**
     * Register develop's builder handles, replacing v5's registrations of the same names.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function register() {
        $legacy = WPUF_ASSET_URI . '/legacy';
        $assets = WPUF_ASSET_URI;

        $styles = [
            'wpuf-frontend-forms' => [ $legacy . '/css/frontend-forms.css', [] ],
            'wpuf-font-awesome'   => [ $assets . '/vendor/font-awesome/css/all.min.css', [], '7.0.1' ],
            'wpuf-sweetalert2'    => [ $assets . '/vendor/sweetalert2/sweetalert2.css', [], '11.4.8' ],
            'wpuf-selectize'      => [ $assets . '/vendor/selectize/css/selectize.default.css', [], '0.12.4' ],
            'wpuf-toastr'         => [ $legacy . '/vendor/toastr/toastr.min.css', [], '2.1.3' ],
            'wpuf-tooltip'        => [ $assets . '/vendor/tooltip/tooltip.css', [], '3.3.7' ],
            'wpuf-jquery-ui'      => [ $legacy . '/css/jquery-ui-1.9.1.custom.css', [], '1.9.1' ],
            'wpuf-admin'          => [ $legacy . '/css/admin.css', [] ],
            'wpuf-admin-form-builder' => [ $legacy . '/css/admin/form-builder.css', [] ],
        ];

        /** This filter is documented in develop's includes/Assets.php */
        $css_deps = apply_filters( 'wpuf_form_builder_css_deps', [ 'wpuf-frontend-forms', 'wpuf-font-awesome', 'wpuf-sweetalert2', 'wpuf-selectize', 'wpuf-toastr', 'wpuf-tooltip', 'buttons' ] );

        $styles['wpuf-form-builder'] = [ $legacy . '/css/wpuf-form-builder.css', $css_deps ];

        foreach ( $styles as $handle => $style ) {
            wp_deregister_style( $handle );
            wp_register_style( $handle, $style[0], $style[1], isset( $style[2] ) ? $style[2] : WPUF_VERSION );
        }

        /** This filter is documented in develop's includes/Assets.php */
        $js_deps = apply_filters(
            'wpuf_form_builder_js_deps',
            [
                'jquery',
                'jquery-ui-sortable',
                'jquery-ui-draggable',
                'jquery-ui-droppable',
                'jquery-ui-resizable',
                'underscore',
                'wpuf-vue',
                'wpuf-vuex',
                'wpuf-sweetalert2',
                'wpuf-jquery-scrollTo',
                'wpuf-selectize',
                'wpuf-toastr',
                'wpuf-clipboard',
                'wpuf-tooltip',
            ]
        );

        $scripts = [
            'wpuf-vue'                     => [ $legacy . '/vendor/vue/vue.min.js', [], '2.2.4' ],
            'wpuf-vuex'                    => [ $legacy . '/vendor/vuex/vuex.min.js', [], '2.2.1' ],
            'wpuf-sweetalert2'             => [ $assets . '/vendor/sweetalert2/sweetalert2.js', [ 'jquery' ], '11.4.8' ],
            'wpuf-selectize'               => [ $assets . '/vendor/selectize/js/standalone/selectize.min.js', [ 'jquery' ], '0.12.4' ],
            'wpuf-toastr'                  => [ $legacy . '/vendor/toastr/toastr.min.js', [], '2.1.3' ],
            'wpuf-tooltip'                 => [ $assets . '/vendor/tooltip/tooltip.min.js', [], '3.3.7' ],
            'wpuf-jquery-scrollTo'         => [ $legacy . '/vendor/jquery.scrollTo/jquery.scrollTo.min.js', [ 'jquery' ], '11.4.19' ],
            'wpuf-clipboard'               => [ $legacy . '/vendor/clipboard/clipboard.min.js', [], '1.6.0' ],
            'wpuf-timepicker'              => [ $legacy . '/js/jquery-ui-timepicker-addon.js', [ 'jquery-ui-datepicker' ], '1.2' ],
            'wpuf-subscriptions'           => [ $legacy . '/js/subscriptions-old.js', [ 'jquery' ] ],
            'wpuf-admin'                   => [ $legacy . '/js/wpuf-admin.js', [ 'jquery' ] ],
            'wpuf-upload'                  => [ $legacy . '/js/upload.min.js', [ 'jquery', 'plupload-handlers', 'jquery-ui-sortable' ] ],
            'wpuf-form-builder-wpuf-forms' => [ $legacy . '/js/wpuf-form-builder-wpuf-forms.js', [ 'jquery', 'underscore', 'wpuf-vue', 'wpuf-vuex' ] ],
            'wpuf-form-builder-mixins'     => [ $legacy . '/js/wpuf-form-builder-mixins.js', $js_deps ],
            'wpuf-form-builder-components' => [ $legacy . '/js/wpuf-form-builder-components.js', [ 'wpuf-form-builder-mixins' ] ],
            'wpuf-form-builder'            => [ $legacy . '/js/wpuf-form-builder.js', [ 'wpuf-form-builder-components' ] ],
        ];

        foreach ( $scripts as $handle => $script ) {
            wp_deregister_script( $handle );
            wp_register_script( $handle, $script[0], $script[1], isset( $script[2] ) ? $script[2] : WPUF_VERSION, true );
        }
    }
}
