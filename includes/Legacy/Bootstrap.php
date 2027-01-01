<?php

namespace WeDevs\Wpuf\Legacy;

/**
 * What the classic screens need outside their own page load: the classic
 * Settings form posting to options.php, the classic Tools import (admin-ajax)
 * and its JSON upload. Hooked on admin_init by Admin\Ui_Switch (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Bootstrap {

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function admin_init() {
        // Nothing of develop's code runs on a site on the new UI.
        if ( ! \WeDevs\Wpuf\Admin\Ui_Switch::is_classic_site() ) {
            return;
        }

        Screens\Settings::register_for_save();

        // The classic Tools > Uninstall Settings form posts to options.php, where the
        // Tools screen (whose Admin_Tools registers it on develop) never loads.
        register_setting(
            'wpuf_uninstall',
            'wpuf_uninstall',
            [
                'type'              => 'array',
                'default'           => [],
                'sanitize_callback' => function ( $input ) {
                    return ( new Admin\Admin_Tools() )->sanitize_uninstall_settings( $input );
                },
            ]
        );

        if ( ! wp_doing_ajax() ) {
            return;
        }

        if ( ! has_action( 'wp_ajax_wpuf_import_forms' ) ) {
            add_action( 'wp_ajax_wpuf_import_forms', [ Admin\Tools_Ajax::class, 'import_forms' ] );
        }

        // The classic builder's save and its settings lookups (develop's Admin_Form_Builder_Ajax).
        // Changed in develop's copy: the save runs at priority 5, ahead of weForms, which registers the same action (wpuf-pro#2066).
        add_action( 'wp_ajax_wpuf_form_builder_save_form', [ new Admin\Form_Builder_Ajax(), 'save_form' ], 5 );

        $lookups = [
            'wpuf_form_setting_post' => 'get_post_taxonomies',
            'wpuf_form_roles'        => 'get_roles',
        ];

        foreach ( $lookups as $action => $method ) {
            if ( ! has_action( 'wp_ajax_' . $action ) ) {
                add_action( 'wp_ajax_' . $action, [ new Admin\Form_Builder_Ajax(), $method ] );
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only decides whether to load the JSON upload filters; WordPress checks the upload nonce.
        $type = isset( $_POST['action'], $_POST['type'] ) && 'upload-attachment' === $_POST['action'] ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';

        // The classic Tools import uploads its JSON through the media uploader (type wpuf-form-uploader).
        if ( 'wpuf-form-uploader' === $type ) {
            new Admin\Admin_Tools();
        }
    }

    /**
     * Develop's frontend (shortcodes, form submission, login, registration,
     * account, dashboard, payment page) for a site on the classic UI.
     *
     * @since WPUF_SINCE
     *
     * @return Frontend\Frontend
     */
    public static function frontend() {
        require_once WPUF_INCLUDES . '/Legacy/functions/frontend.php';

        // Develop's script and style registry, replacing the new UI's handles of the same names.
        new Frontend\Assets();
        add_filter( 'wpuf_form_fields', [ self::class, 'fields' ], 1 );
        // Develop's Ajax login widget (same widget id, so saved widget instances keep working).
        add_filter(
            'wpuf_widgets',
            function ( $widgets ) {
                $widgets['login_widget'] = Frontend\Login_Widget::class;

                return $widgets;
            }
        );

        return new Frontend\Frontend();
    }

    /**
     * Develop's frontend admin-ajax actions for a site on the classic UI.
     *
     * @since WPUF_SINCE
     *
     * @return Frontend\Ajax
     */
    public static function ajax() {
        require_once WPUF_INCLUDES . '/Legacy/functions/frontend.php';
        add_filter( 'wpuf_form_fields', [ self::class, 'fields' ], 1 );

        return new Frontend\Ajax();
    }

    /**
     * Develop's free field types (develop's Field_Manager) in place of the new UI's
     * (wpuf_form_fields, first, so Pro and add-ons still add or replace theirs).
     *
     * @since WPUF_SINCE
     *
     * @param array $fields Field type => field object
     *
     * @return array
     */
    public static function fields( $fields ) {
        $classic = [
            'post_title'           => new Frontend\Fields\Form_Field_Post_Title(),
            'post_content'         => new Frontend\Fields\Form_Field_Post_Content(),
            'post_tags'            => new Frontend\Fields\Form_Field_Post_Tags(),
            'taxonomy'             => new Frontend\Fields\Form_Field_Post_Taxonomy( 'category', 'category' ),
            'text_field'           => new Frontend\Fields\Form_Field_Text(),
            'email_address'        => new Frontend\Fields\Form_Field_Email(),
            'textarea_field'       => new Frontend\Fields\Form_Field_Textarea(),
            'radio_field'          => new Frontend\Fields\Form_Field_Radio(),
            'checkbox_field'       => new Frontend\Fields\Form_Field_Checkbox(),
            'dropdown_field'       => new Frontend\Fields\Form_Field_Dropdown(),
            'multiple_select'      => new Frontend\Fields\Form_Field_MultiDropdown(),
            'website_url'          => new Frontend\Fields\Form_Field_URL(),
            'column_field'         => new Frontend\Fields\Form_Field_Column(),
            'section_break'        => new Frontend\Fields\Form_Field_SectionBreak(),
            'custom_html'          => new Frontend\Fields\Form_Field_HTML(),
            'custom_hidden_field'  => new Frontend\Fields\Form_Field_Hidden(),
            'image_upload'         => new Frontend\Fields\Form_Field_Image(),
            'recaptcha'            => new Frontend\Fields\Form_Field_reCaptcha(),
            'cloudflare_turnstile' => new Frontend\Fields\Form_Field_Cloudflare_Turnstile(),
            'featured_image'       => new Frontend\Fields\Form_Field_Featured_Image(),
        ];

        return array_merge( (array) $fields, $classic );
    }
}
