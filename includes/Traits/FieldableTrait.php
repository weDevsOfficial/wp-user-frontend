<?php

namespace WeDevs\Wpuf\Traits;

use Invisible_Recaptcha;
use WeDevs\Wpuf\Fields\Form_Field_Featured_Image;
use WeDevs\Wpuf\Fields\Form_Field_Post_Content;
use WeDevs\Wpuf\Fields\Form_Field_Post_Excerpt;
use WeDevs\Wpuf\Fields\Form_Field_Post_Tags;
use WeDevs\Wpuf\Fields\Form_Field_Post_Taxonomy;
use WeDevs\Wpuf\Fields\Form_Field_Post_Title;
use WeDevs\Wpuf\Frontend\Forms\Submission_Validator;

trait FieldableTrait {
    /**
     * WP post types
     *
     * @var string
     */
    private $wp_post_types = [];

    public static $config_id = '_wpuf_form_id';

    public static $separator = ' | ';

    /**
     * Add post field setting on form builder
     *
     * @since 2.5
     *
     * @param array $field_settings
     */
    public function add_field_settings( $field_settings ) {
        // Field objects only need taxonomy names, not terms. Keep the terms if the builder already loaded them.
        if ( empty( $this->wp_post_types ) ) {
            $this->set_wp_post_types( false );
        }

        if ( class_exists( 'WeDevs\Wpuf\Fields\Field_Contract' ) ) {
            $field_settings['post_title']     = new Form_Field_Post_Title();
            $field_settings['post_content']   = new Form_Field_Post_Content();
            $field_settings['post_excerpt']   = new Form_Field_Post_Excerpt();
            $field_settings['featured_image'] = new Form_Field_Featured_Image();

            $taxonomy_templates = [];

            foreach ( $this->wp_post_types as $post_type => $taxonomies ) {
                if ( ! empty( $taxonomies ) ) {
                    foreach ( $taxonomies as $tax_name => $taxonomy ) {
                        if ( 'post_tag' === $tax_name ) {
                            $taxonomy_templates['post_tag'] = new Form_Field_Post_Tags();
                        } else {
                            $taxonomy_templates[ $tax_name ] = new Form_Field_Post_Taxonomy( $tax_name, $taxonomy );
                            // $taxonomy_templates[ 'taxonomy' ] = new WPUF_Form_Field_Post_Taxonomy($tax_name, $taxonomy);
                        }
                    }
                }
            }

            $field_settings = array_merge( $field_settings, $taxonomy_templates );
        }

        return $field_settings;
    }

    /**
     * Populate available wp post types
     *
     * @since 2.5
     * @since WPUF_SINCE Added `$with_terms` so callers that only need taxonomy names skip loading every term
     *
     * @param bool $with_terms Load the terms of each taxonomy (the form builder needs them).
     *
     * @return void
     */
    public function set_wp_post_types( $with_terms = true ) {
        $args = [ '_builtin' => true ];
        $wpuf_post_types = wpuf_get_post_types( $args );

        // Add tribe_events if The Events Calendar post type is registered
        if ( post_type_exists( 'tribe_events' ) && ! in_array( 'tribe_events', $wpuf_post_types, true ) ) {
            $wpuf_post_types[] = 'tribe_events';
        }

        // Add product if WooCommerce post type is registered
        if ( post_type_exists( 'product' ) && ! in_array( 'product', $wpuf_post_types, true ) ) {
            $wpuf_post_types[] = 'product';
        }

        // Add download if Easy Digital Downloads post type is registered
        if ( post_type_exists( 'download' ) && ! in_array( 'download', $wpuf_post_types, true ) ) {
            $wpuf_post_types[] = 'download';
        }

        $ignore_taxonomies = apply_filters(
            'wpuf-ignore-taxonomies', [
                'post_format',
            ]
        );
        foreach ( $wpuf_post_types as $post_type ) {
            $this->wp_post_types[ $post_type ] = [];
            $taxonomies = get_object_taxonomies( $post_type, 'object' );
            foreach ( $taxonomies as $tax_name => $taxonomy ) {
                if ( ! in_array( $tax_name, $ignore_taxonomies, true ) ) {
                    $this->wp_post_types[ $post_type ][ $tax_name ] = [
                        'title'        => $taxonomy->label,
                        'hierarchical' => $taxonomy->hierarchical,
                    ];

                    if ( ! $with_terms ) {
                        continue;
                    }

                    $tax_terms = get_terms(
                        [
                            'taxonomy'   => $tax_name,
                            'hide_empty' => false,
                        ]
                    );

                    // Term names are rendered inside the Vue-mounted form builder.
                    // Neutralize any mustache delimiters so a crafted term name can
                    // not be evaluated as a Vue template (stored XSS).
                    if ( is_array( $tax_terms ) ) {
                        foreach ( $tax_terms as $tax_term ) {
                            if ( is_object( $tax_term ) && isset( $tax_term->name ) ) {
                                $tax_term->name = wpuf_neutralize_template_delimiters( $tax_term->name );
                            }
                        }
                    }

                    $this->wp_post_types[ $post_type ][ $tax_name ]['terms'] = $tax_terms;
                }
            }

            // Special handling for tribe_events to include post_tag in free version
            if ( 'tribe_events' === $post_type && ! isset( $this->wp_post_types[ $post_type ]['post_tag'] ) ) {
                // Add post_tag as a canonical field for Event Calendar forms
                $this->wp_post_types[ $post_type ]['post_tag'] = [
                    'title'        => __( 'Tags', 'wp-user-frontend' ),
                    'hierarchical' => false,
                    'terms'        => [],
                ];
            }

            // Special handling for product to include product_tag in free version
            if ( 'product' === $post_type && ! isset( $this->wp_post_types[ $post_type ]['product_tag'] ) ) {
                // Add product_tag as a canonical field for WooCommerce forms
                $this->wp_post_types[ $post_type ]['product_tag'] = [
                    'title'        => __( 'Product Tags', 'wp-user-frontend' ),
                    'hierarchical' => false,
                    'terms'        => [],
                ];
            }

            // Special handling for download to include download_tag in free version
            if ( 'download' === $post_type && ! isset( $this->wp_post_types[ $post_type ]['download_tag'] ) ) {
                // Add download_tag as a canonical field for EDD forms
                $this->wp_post_types[ $post_type ]['download_tag'] = [
                    'title'        => __( 'Download Tags', 'wp-user-frontend' ),
                    'hierarchical' => false,
                    'terms'        => [],
                ];
            }
        }
    }

    /**
     * Give a post the form's default terms
     *
     * A default is for what nobody picked: not for a taxonomy the request just
     * stored. A post that was there before (a saved draft too) keeps the terms it has.
     *
     * @param int       $post_id Post ID
     * @param string[]  $stored  Taxonomies the request stored terms for
     * @param string[]  $emptied Taxonomies the request left empty
     *
     * @return void
     */
    public function set_default_taxonomy( $post_id, $stored = [], $emptied = [] ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the submit and draft handlers check the nonce.
        $is_created      = empty( $_POST['post_id'] );
        $post_taxonomies = get_object_taxonomies( $this->form_settings['post_type'] ?? '', 'objects' );

        foreach ( $post_taxonomies as $tax ) {
            if ( ! $tax->hierarchical || in_array( $tax->name, $stored, true ) || ( ! $is_created && ! in_array( $tax->name, $emptied, true ) && wp_get_object_terms( $post_id, $tax->name, [ 'fields' => 'ids' ] ) ) ) {
                continue;
            }

            $value = $this->form_settings[ 'default_' . $tax->name ] ?? '';

            // The older key of the category, where -1 is none.
            if ( empty( $value ) && 'category' === $tax->name ) {
                $value = $this->form_settings['default_cat'] ?? '';
            }

            $value = array_diff( array_map( 'intval', array_filter( (array) $value, 'is_scalar' ) ), [ 0, -1 ] );

            if ( $value ) {
                wp_set_post_terms( $post_id, $value, $tax->name );
            }
        }
    }

    /**
     * On edit, the post columns a read-only field shows keep their stored
     * value: the field's input is disabled, so the form posts nothing for it
     * and an empty title, content or term list would overwrite the post.
     *
     * @since WPUF_SINCE
     *
     * @param array $postarr Post arguments for wp_insert_post() (with `ID`)
     *
     * @return array
     */
    public function without_read_only_columns( array $postarr ) {
        if ( empty( $postarr['ID'] ) ) {
            return $postarr;
        }

        $columns = [
            'post_title'     => 'post_title',
            'post_content'   => 'post_content',
            'post_excerpt'   => 'post_excerpt',
            'tags'           => 'tags_input',
            'featured_image' => '_thumbnail_id',
        ];
        $fields  = [];

        foreach ( (array) $this->form_fields as $field ) {
            if ( isset( $field['template'] ) && 'column_field' === $field['template'] && ! empty( $field['inner_fields'] ) ) {
                foreach ( (array) $field['inner_fields'] as $column ) {
                    $fields = array_merge( $fields, (array) $column );
                }

                continue;
            }

            $fields[] = $field;
        }

        foreach ( $fields as $field ) {
            if ( ! is_array( $field ) || ! isset( $field['name'], $columns[ $field['name'] ] ) || ! Submission_Validator::is_read_only( $field ) ) {
                continue;
            }

            $column = $columns[ $field['name'] ];

            // wp_insert_post() fills a missing title / content / excerpt with '', so those
            // are set to the stored text; missing terms and thumbnail are left as they are.
            if ( 0 === strpos( $column, 'post_' ) ) {
                $postarr[ $column ] = get_post_field( $column, (int) $postarr['ID'], 'raw' );
            } else {
                unset( $postarr[ $column ] );
            }
        }

        return $postarr;
    }

    /**
     * Get input fields
     *
     * @param array $form_vars
     *
     * @return array
     */
    public function get_input_fields( $form_vars ) {
        $ignore_lists = [ 'section_break', 'html' ];
        $post_vars     = [];
        $meta_vars     = [];
        $taxonomy_vars = [];

        foreach ( $form_vars as $key => $value ) {
            // get column field input fields
            if ( $value['input_type'] == 'column_field' ) {
                // A column hidden from this user hides its fields too: they are not theirs to set.
                if ( ! wpuf()->fields->check_field_visibility( $value ) ) {
                    continue;
                }

                $inner_fields = $value['inner_fields'];

                foreach ( $inner_fields as $column_key => $column_fields ) {
                    if ( ! empty( $column_fields ) ) {
                        // ignore section break and HTML input type
                        foreach ( $column_fields as $column_field_key => $column_field ) {
                            if ( in_array( $column_field['input_type'], $ignore_lists, true ) ) {
                                continue;
                            }

                            // A field hidden from this user by its visibility setting is not theirs to set: its stored value stays.
                            // So is a read-only one: its input is disabled, so the form never posts it.
                            if ( ! wpuf()->fields->check_field_visibility( $column_field ) || Submission_Validator::is_read_only( $column_field ) ) {
                                continue;
                            }

                            //separate the post and custom fields
                            if ( isset( $column_field['is_meta'] ) && wpuf_is_checkbox_or_toggle_on( $column_field['is_meta'] ) ) {
                                $meta_vars[] = $column_field;
                                continue;
                            }

                            if ( $column_field['input_type'] == 'taxonomy' ) {

                                // don't add "category"
                                // if ( $column_field['name'] == 'category' ) {
                                //     continue;
                                // }

                                $taxonomy_vars[] = $column_field;
                            } else {
                                $post_vars[] = $column_field;
                            }
                        }
                    }
                }
                continue;
            }

            // ignore section break and HTML input type
            if ( in_array( $value['input_type'], $ignore_lists, true ) ) {
                continue;
            }

            // A field hidden from this user by its visibility setting is not theirs to set: its stored value stays.
            // So is a read-only one: its input is disabled, so the form never posts it.
            if ( ! wpuf()->fields->check_field_visibility( $value ) || Submission_Validator::is_read_only( $value ) ) {
                continue;
            }

            //separate the post and custom fields
            if ( isset( $value['is_meta'] ) && wpuf_is_checkbox_or_toggle_on( $value['is_meta'] ) ) {
                $meta_vars[] = $value;
                continue;
            }

            if ( $value['input_type'] == 'taxonomy' ) {

                // don't add "category"
                // if ( $value['name'] == 'category' ) {
                //     continue;
                // }

                $taxonomy_vars[] = $value;
            } else {
                $post_vars[] = $value;
            }
        }

        return [ $post_vars, $taxonomy_vars, $meta_vars ];
    }

    /**
     * Checking recaptcha
     *
     * @param [type] $post_vars [description]
     *
     * @return void
     */
    public function on_edit_no_check_recaptcha( $post_vars ) {
        check_ajax_referer( 'wpuf_form_add' );
        // search if rs captcha is there
        if ( $this->search( $post_vars, 'input_type', 'really_simple_captcha' ) ) {
            $this->validate_rs_captcha();
        }

        // check Cloudflare Turnstile
        $check_turnstile = $this->search( $this->form_fields, 'input_type', 'cloudflare_turnstile' );

        if ( $check_turnstile ) {
            $this->validate_cloudflare_turnstile();
        }

        $no_captcha = '';
        $invisible_captcha = '';
        $recaptcha_type = '';
        // Look in every field: a reCAPTCHA stored with is_meta "yes" sits in the meta
        // fields, not in $post_vars, and was never checked (wpuf-pro#2008). Field_Manager
        // treats a captcha as visible to everyone, so a visibility rule never skips it.
        $check_recaptcha = $this->search( ! empty( $this->form_fields ) ? $this->form_fields : $post_vars, 'input_type', 'recaptcha' );
        $check_recaptcha = array_values(
            array_filter(
                $check_recaptcha,
                function ( $field ) {
                    return wpuf()->fields->check_field_visibility( $field );
                }
            )
        );

        if ( ! empty( $check_recaptcha ) ) {
            $recaptcha_type = isset( $check_recaptcha[0]['recaptcha_type'] ) ? $check_recaptcha[0]['recaptcha_type'] : '';
        }

        // Without the keys the field prints only "API key is missing": there is
        // nothing to solve, so it guards nothing (as for logins). Checking it
        // anyway ended in the legacy library's die() and a broken submit.
        $recaptcha_ready = '' !== (string) wpuf_get_option( 'recaptcha_public', 'wpuf_general' )
            && '' !== (string) wpuf_get_option( 'recaptcha_private', 'wpuf_general' );

        // check recaptcha
        if ( $check_recaptcha && $recaptcha_ready ) {
            // The type decides the check, sent token or not: a request without the token
            // must fail, not skip every branch of validate_re_captcha() ('' == 0 is false on PHP 8).
            $token = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';

            // v2 checkbox: no token, no check. Invisible fails in verifyResponse(); the legacy
            // type posts its own challenge fields.
            if ( '' === $token && 'enable_no_captcha' === $recaptcha_type ) {
                $this->captcha_error( __( 'Empty reCaptcha Field', 'wp-user-frontend' ) );
            }

            if ( 'enable_no_captcha' === $recaptcha_type ) {
                $no_captcha        = 1;
                $invisible_captcha = 0;
            } elseif ( 'invisible_recaptcha' === $recaptcha_type ) {
                $invisible_captcha = 1;
                $no_captcha        = 0;
            } else {
                $invisible_captcha = 0;
                $no_captcha        = 0;
            }

            $this->validate_re_captcha( $no_captcha, $invisible_captcha );
        }
    }

    /**
     * Cloudflare Turnstile validation
     *
     * @since 4.0.13
     *
     * @return void
     */
    public function validate_cloudflare_turnstile() {
        $enable_turnstile = wpuf_get_option( 'enable_turnstile', 'wpuf_general', 'off' );

        if ( ! wpuf_is_checkbox_or_toggle_on( $enable_turnstile ) ) {
            return;
        }

        $secret = wpuf_get_option( 'turnstile_secret_key', 'wpuf_general', '' );

        if ( empty( $secret ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified by the submit/draft handler that calls this.
        $token = ! empty( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '';

        if ( empty( $token ) ) {
            wpuf()->ajax->send_error( __( 'Cloudflare Turnstile verification failed. Please complete the challenge.', 'wp-user-frontend' ) );
        }

        $remote_addr = ! empty( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

        $response = wp_remote_post(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            [
                'body' => [
                    'secret'   => $secret,
                    'response' => $token,
                    'remoteip' => $remote_addr,
                ],
            ]
        );

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        // A token solved on another host is refused (wpuf-pro#2008).
        if ( ! empty( $body['success'] ) && ! wpuf_captcha_hostname_matches( $body ) ) {
            $body = [
                'success'     => false,
                'error-codes' => [ 'hostname-mismatch' ],
            ];
        }

        if ( empty( $body['success'] ) ) {
            $errors = ! empty( $body['error-codes'] ) ? implode( ', ', (array) $body['error-codes'] ) : '';

            wpuf()->ajax->send_error(
                sprintf(
                    // translators: %s is the error codes from Cloudflare
                    __( 'Cloudflare Turnstile verification failed. Reasons: [%s]', 'wp-user-frontend' ),
                    $errors
                )
            );
        }
    }

    /**
     * Really simple captcha validation
     *
     * @return void
     */
    public function validate_rs_captcha() {
        $nonce = isset( $_REQUEST['wpuf-login-nonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['wpuf-login-nonce'] ) ) : '';

        // The login form posts its nonce; a post form has none (it is checked by
        // check_ajax_referer() before this), so the captcha is checked there too.
        // A wrong login nonce is refused, never a way around the captcha.
        if ( '' !== $nonce && ! wp_verify_nonce( $nonce, 'wpuf_login_action' ) ) {
            wpuf()->ajax->send_error( __( 'Really Simple Captcha validation failed', 'wp-user-frontend' ) );
        }

        $rs_captcha_input = isset( $_POST['rs_captcha'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_captcha'] ) ) : '';
        $rs_captcha_file  = isset( $_POST['rs_captcha_val'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_captcha_val'] ) ) : '';

        if ( class_exists( 'ReallySimpleCaptcha' ) ) {
            $captcha_instance = new \ReallySimpleCaptcha();

            if ( ! $captcha_instance->check( $rs_captcha_file, $rs_captcha_input ) ) {
                wpuf()->ajax->send_error( __( 'Really Simple Captcha validation failed', 'wp-user-frontend' ) );
            } else {
                // validation success, remove the files
                $captcha_instance->remove( $rs_captcha_file );
            }
        }
    }

    /**
     * Validate reCaptcha
     *
     * @return void
     */
    public function validate_re_captcha( $no_captcha = '', $invisible = '' ) {
        // need to check if invisible reCaptcha need library or we can do it here.
        // ref: https://shareurcodes.com/blog/google%20invisible%20recaptcha%20integration%20with%20php
        check_ajax_referer( 'wpuf_form_add' );

        $site_key             = wpuf_get_option( 'recaptcha_public', 'wpuf_general' );
        $private_key          = wpuf_get_option( 'recaptcha_private', 'wpuf_general' );
        $remote_addr          = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $g_recaptcha_response = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';

        if ( 1 === (int) $no_captcha && 0 === (int) $invisible ) {
            if ( ! class_exists( 'WPUF_ReCaptcha' ) ) {
                require_once WPUF_ROOT . '/Lib/recaptchalib_noCaptcha.php';
            }

            $response  = null;
            $re_captcha = new \WPUF_ReCaptcha( $private_key );

            $resp = $re_captcha->verifyResponse(
                $remote_addr,
                $g_recaptcha_response
            );

            if ( ! $resp->success ) {
                $this->captcha_error( __( 'noCaptcha reCAPTCHA validation failed', 'wp-user-frontend' ) );
            }
        } elseif ( 0 === (int) $no_captcha && 0 === (int) $invisible ) {
            $recap_challenge = isset( $_POST['recaptcha_challenge_field'] ) ? sanitize_text_field( wp_unslash( $_POST['recaptcha_challenge_field'] ) ) : '';
            $recap_response  = isset( $_POST['recaptcha_response_field'] ) ? sanitize_text_field( wp_unslash( $_POST['recaptcha_response_field'] ) ) : '';

            $resp = recaptcha_check_answer( $private_key, $remote_addr, $recap_challenge, $recap_response );

            if ( ! $resp->is_valid ) {
                $this->captcha_error( __( 'reCAPTCHA validation failed', 'wp-user-frontend' ) );
            }
        } elseif ( 0 === (int) $no_captcha && 1 === (int) $invisible ) {
            $response  = null;
            $recaptcha = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';
            $object    = new Invisible_Recaptcha( $site_key, $private_key );

            $response = $object->verifyResponse( $recaptcha );

            if ( empty( $response['success'] ) ) {
                $this->captcha_error( __( 'Invisible reCAPTCHA validation failed', 'wp-user-frontend' ) );
            }
        }
    }

    /**
     * Stop the submission with a captcha error: the class's own send_error()
     * when it has one, otherwise the request handler's (Post_Form_Handler has none).
     *
     * @since WPUF_SINCE
     *
     * @param string $message Error message
     *
     * @return void
     */
    protected function captcha_error( $message ) {
        if ( method_exists( $this, 'send_error' ) ) {
            $this->send_error( $message );
        }

        wpuf()->ajax->send_error( $message );
    }

    /**
     * Adjust thumbnail image id if given
     *
     * @param $postarr
     *
     * @return array
     */
    private function adjust_thumbnail_id( $postarr ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- each element is cast with absint() immediately below; the nonce is verified by the handler that calls this.
        $wpuf_files_raw = ! empty( $_POST['wpuf_files'] ) ? wp_unslash( $_POST['wpuf_files'] ) : [];
        $wpuf_files = [];

        if ( ! empty( $wpuf_files_raw ) ) {
            foreach ( $wpuf_files_raw as $key => $value ) {
                $wpuf_files[ $key ] = array_map( 'absint', (array) $value );
            }
        }

        if ( ! empty( $wpuf_files['featured_image'] ) ) {
            $attachment_id = absint( reset( $wpuf_files['featured_image'] ) );
            $attachment    = $attachment_id ? get_post( $attachment_id ) : null;

            // Only set the thumbnail from a real attachment owned by the current
            // requester. Otherwise an attacker could set _thumbnail_id to an
            // arbitrary attachment, bypassing the guarded featured-image path.
            if (
                $attachment
                && 'attachment' === $attachment->post_type
                && self::current_user_owns_attachment( $attachment )
            ) {
                $postarr['_thumbnail_id'] = $attachment_id;
            }
        }

        return $postarr;
    }

    public function update_post_meta( $meta_vars, $post_id ) {
        // check_ajax_referer( 'wpuf_form_add' );
        // A field with a reserved name (WordPress's own keys, the post's WPUF state) is never saved.
        $meta_vars = array_filter(
            (array) $meta_vars,
            function ( $field ) {
                return ! isset( $field['name'] ) || ! wpuf_is_reserved_post_meta_key( $field['name'] );
            }
        );
        // prepare the meta vars
        [ $meta_key_value, $multi_repeated, $files ] = self::prepare_meta_fields( $meta_vars );
        // set featured image if there's any

        /**
         * Fires before updating post meta fields
         *
         * @param int $post_id
         * @param array $meta_key_value
         * @param array $multi_repeated
         * @param array $files
         */
        do_action( 'wpuf_before_updating_post_meta_fields', $post_id, $meta_key_value, $multi_repeated, $files );

        // @codingStandardsIgnoreStart
        $wpuf_files_raw = isset( $_POST['wpuf_files'] ) ? wp_unslash( $_POST['wpuf_files'] ) : [];
        $wpuf_files = [];

        if ( ! empty( $wpuf_files_raw ) ) {
            foreach ( $wpuf_files_raw as $key => $value ) {
                $wpuf_files[ $key ] = array_map( 'absint', (array) $value );
            }
        }

        if ( isset( $wpuf_files['featured_image'] ) ) {
                $attachment_id = reset( $wpuf_files['featured_image'] );

            // @codingStandardsIgnoreEnd
            // Make sure the supplied id is really an attachment that belongs to
            // this post. Without this an attacker could point featured_image at
            // an arbitrary post id and overwrite its title/content/excerpt.
            if ( self::is_attachment_associable( $attachment_id, $post_id ) ) {
                self::associate_unless_reused( $attachment_id, $post_id );
                set_post_thumbnail( $post_id, $attachment_id );

                $file_data = self::get_sanitized_file_data( $attachment_id );

                if ( $file_data ) {
                    $args = [
                        'ID'           => $attachment_id,
                        'post_title'   => $file_data['title'],
                        'post_content' => $file_data['desc'],
                        'post_excerpt' => $file_data['caption'],
                    ];
                    wpuf_update_post( wp_slash( $args ) );

                    update_post_meta( $attachment_id, '_wp_attachment_image_alt', $file_data['title'] );
                }
            }
        }

        // save all custom fields; the meta API unslashes, so slash to store exactly the sanitized value
        foreach ( $meta_key_value as $meta_key => $meta_value ) {
            update_post_meta( $post_id, $meta_key, wp_slash( $meta_value ) );
        }

        // save any multicolumn repeatable fields
        foreach ( $multi_repeated as $repeat_key => $repeat_value ) {
            // first, delete any previous repeatable fields
            delete_post_meta( $post_id, $repeat_key );

            // now add them
            foreach ( $repeat_value as $repeat_field ) {
                add_post_meta( $post_id, $repeat_key, wp_slash( $repeat_field ) );
            }
        }

        // Media Library picks of this post (never deleted, only detached when removed).
        $picked       = self::picked_attachments( $post_id );
        $picked_count = count( $picked );

        // save any files attached
        foreach ( $files as $file_input ) {
            // delete any previous value
            delete_post_meta( $post_id, $file_input['name'] );

            $image_ids = '';

            // Reject ids that are not attachments owned by / attachable to this
            // post BEFORE storing them, so a crafted wpuf_files value cannot
            // hijack, overwrite, delete or get persisted against an arbitrary post.
            $valid_ids = [];

            foreach ( $file_input['value'] as $attachment_id ) {
                $attachment_id = absint( $attachment_id );

                if ( self::is_attachment_associable( $attachment_id, $post_id ) ) {
                    $valid_ids[] = $attachment_id;

                    // Picked from the library: not uploaded through a form (no WPUF upload marker) and
                    // unattached, or one of the user's images on another of their posts (wpuf-pro#1990).
                    $attachment_parent = (int) get_post_field( 'post_parent', $attachment_id );

                    if ( ! in_array( $attachment_id, $picked, true ) && $attachment_parent !== (int) $post_id && ( $attachment_parent || ! get_post_meta( $attachment_id, '_wpuf_attachment', true ) ) ) {
                        $picked[] = $attachment_id;
                    }
                }
            }

            $file_input['value'] = $valid_ids;

            if ( count( $file_input['value'] ) > 1 ) {
                $image_ids = $file_input['value'];
            }

            if ( count( $file_input['value'] ) === 1 ) {
                $image_ids = $file_input['value'][0];
            }

            if ( ! empty( $image_ids ) ) {
                add_post_meta( $post_id, $file_input['name'], $image_ids );
            }

            //to track how many files are being uploaded
            $file_numbers = 0;

            foreach ( $file_input['value'] as $attachment_id ) {

                //if file numbers are greated than allowed number, prevent it from being uploaded
                if ( $file_numbers >= $file_input['count'] ) {
                    // A Media Library pick over the limit is left out, never deleted.
                    if ( in_array( $attachment_id, $picked, true ) ) {
                        continue;
                    }

                    // Only ever delete an over-limit file the requester actually
                    // owns (their own fresh upload) or can delete. A crafted
                    // wpuf_files value that repeats an attachment id past the
                    // field count must not become an arbitrary-file-deletion
                    // primitive against another user's media.
                    $overflow_attachment = get_post( $attachment_id );

                    if (
                        $overflow_attachment instanceof \WP_Post
                        && 'attachment' === $overflow_attachment->post_type
                        && (
                            self::current_user_owns_attachment( $overflow_attachment )
                            || current_user_can( 'delete_post', $attachment_id )
                        )
                    ) {
                        wp_delete_attachment( $attachment_id );
                    }

                    continue;
                }

                self::associate_unless_reused( $attachment_id, $post_id );
                //add_post_meta( $post_id, $file_input['name'], $attachment_id );

                // file title, caption, desc update
                $file_data = self::get_sanitized_file_data( $attachment_id );

                if ( $file_data ) {
                    $args = [
                        'ID'           => $attachment_id,
                        'post_title'   => $file_data['title'],
                        'post_content' => $file_data['desc'],
                        'post_excerpt' => $file_data['caption'],
                    ];
                    wpuf_update_post( wp_slash( $args ) );

                    update_post_meta( $attachment_id, '_wp_attachment_image_alt', $file_data['title'] );
                }
                ++$file_numbers;
            }
        }

        if ( count( $picked ) !== $picked_count ) {
            update_post_meta( $post_id, '_wpuf_picked_attachments', $picked );
        }
    }

    /**
     * The attachments of a post that were picked from the Media Library (not
     * uploaded through the form): removing one detaches it, never deletes it.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return int[]
     */
    public static function picked_attachments( $post_id ) {
        $ids = $post_id ? get_post_meta( (int) $post_id, '_wpuf_picked_attachments', true ) : [];

        return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : [];
    }

    /**
     * Check whether an attachment may be associated with / edited for a post
     *
     * Guards against an IDOR where a crafted wpuf_files value points to an
     * arbitrary post id or another user's attachment. Only real attachments
     * that already belong to the given post, or that are unattached AND owned
     * by the current requester, are allowed.
     *
     * @since 4.3.9
     *
     * @param int $attachment_id
     * @param int $post_id
     *
     * @return bool
     */
    protected static function is_attachment_associable( $attachment_id, $post_id ) {
        $attachment_id = absint( $attachment_id );
        $post_id       = absint( $post_id );

        if ( ! $attachment_id || ! $post_id ) {
            return false;
        }

        $attachment = get_post( $attachment_id );

        if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
            return false;
        }

        $parent = (int) $attachment->post_parent;

        // Already belongs to this post (e.g. editing an existing submission).
        if ( $parent === $post_id ) {
            return true;
        }

        // Attached to a different post: never allow hijacking it, except the
        // requester's own image on another of their own posts (see below).
        if ( $parent ) {
            return self::is_own_image_on_own_post( $attachment, $parent );
        }

        // Unattached: only the owner may associate it, otherwise an attacker
        // could target another user's freshly-uploaded or library media.
        return self::current_user_owns_attachment( $attachment );
    }

    /**
     * The new UI's image picker may reuse one of the requester's own images
     * that is attached to another of their own posts (wpuf-pro#1990): the
     * image author and that post's author are both the logged-in user, the
     * post is not trashed. The image stays attached to that post. Classic
     * sites keep the old rule (never another post's attachment).
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Post $attachment Attachment post object
     * @param int      $parent_id  Id of the post it is attached to
     *
     * @return bool
     */
    protected static function is_own_image_on_own_post( $attachment, $parent_id ) {
        if ( \WeDevs\Wpuf\Admin\Ui_Switch::is_classic_site() || ! is_user_logged_in() ) {
            return false;
        }

        $user_id = get_current_user_id();
        $post    = get_post( (int) $parent_id );

        return $user_id === (int) $attachment->post_author
            && $post instanceof \WP_Post
            && 'attachment' !== $post->post_type
            && 'trash' !== $post->post_status
            && $user_id === (int) $post->post_author
            && wp_attachment_is_image( $attachment );
    }

    /**
     * Attach an image to the post unless it already belongs to another post
     * (a reused image keeps its first post).
     *
     * @since WPUF_SINCE
     *
     * @param int $attachment_id Attachment id
     * @param int $post_id       Post id
     *
     * @return void
     */
    protected static function associate_unless_reused( $attachment_id, $post_id ) {
        $parent = (int) get_post_field( 'post_parent', $attachment_id );

        if ( 0 === $parent || (int) $post_id === $parent ) {
            wpuf_associate_attachment( $attachment_id, $post_id );
        }
    }

    /**
     * Whether another post picked this image (it is in that post's
     * `_wpuf_picked_attachments`): it must not be deleted from here.
     *
     * @since WPUF_SINCE
     *
     * @param int $attachment_id Attachment id
     * @param int $post_id       The post being edited (left out)
     *
     * @return bool
     */
    public static function picked_elsewhere( $attachment_id, $post_id ) {
        $others = get_posts(
            [
                'post_type'      => 'any',
                'post_status'    => 'any',
                'post__not_in'   => [ (int) $post_id ],
                'fields'         => 'ids',
                'posts_per_page' => 1,
                'no_found_rows'  => true,
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only on removing a stored image.
                    [
                        'key'     => '_wpuf_picked_attachments',
                        'value'   => 'i:' . (int) $attachment_id . ';',
                        'compare' => 'LIKE',
                    ],
                ],
            ]
        );

        return ! empty( $others );
    }

    /**
     * Check whether the current request owns an unattached attachment
     *
     * @since 4.3.9
     *
     * @param \WP_Post $attachment Attachment post object.
     *
     * @return bool
     */
    protected static function current_user_owns_attachment( $attachment ) {
        $author_id = (int) $attachment->post_author;

        if ( is_user_logged_in() ) {
            if ( $author_id > 0 && get_current_user_id() === $author_id ) {
                return true;
            }

            return current_user_can( 'edit_post', $attachment->ID );
        }

        // Guests: only author-less WPUF uploads bound to their session token.
        if ( 0 !== $author_id || ! get_post_meta( $attachment->ID, '_wpuf_attachment', true ) ) {
            return false;
        }

        $stored_token = (string) get_post_meta( $attachment->ID, '_wpuf_guest_token', true );
        $cookie_token = isset( $_COOKIE['wpuf_guest_upload'] )
            ? sanitize_text_field( wp_unslash( $_COOKIE['wpuf_guest_upload'] ) )
            : '';

        return '' !== $stored_token && '' !== $cookie_token && hash_equals( $stored_token, $cookie_token );
    }

    /**
     * Get sanitized, validated file meta (title/desc/caption) for an attachment
     *
     * @since 4.3.9
     *
     * @param int $attachment_id
     *
     * @return array|false
     */
    protected static function get_sanitized_file_data( $attachment_id ) {
        // @codingStandardsIgnoreStart
        if ( empty( $_POST['wpuf_files_data'][ $attachment_id ] ) || ! is_array( $_POST['wpuf_files_data'][ $attachment_id ] ) ) {
            return false;
        }

        $raw = array_map( 'sanitize_text_field', wp_unslash( $_POST['wpuf_files_data'][ $attachment_id ] ) );
        // @codingStandardsIgnoreEnd

        return [
            'title'   => isset( $raw['title'] ) ? wpuf_strip_shortcodes_fully( $raw['title'] ) : '',
            'desc'    => isset( $raw['desc'] ) ? wpuf_strip_shortcodes_fully( $raw['desc'] ) : '',
            'caption' => isset( $raw['caption'] ) ? wpuf_strip_shortcodes_fully( $raw['caption'] ) : '',
        ];
    }

    /**
     * Set custom taxonomy
     *
     * @param int   $post_id
     * @param array $taxonomy_vars
     * @param bool|null $is_new Whether the post was never submitted before, null to look
     */
    public function set_custom_taxonomy( $post_id, $taxonomy_vars, $is_new = null ) {
        check_ajax_referer( 'wpuf_form_add' );
        // save any custom taxonomies
        $woo_attr     = [];
        $stored       = [];
        $emptied      = [];
        $use_defaults = false;
        $is_new       = null === $is_new ? empty( $_POST['post_id'] ) || wpuf_is_draft_pending( $post_id ) : $is_new;

        foreach ( $taxonomy_vars as $taxonomy ) {
            // Each taxonomy reads its own input: one that posts nothing must not reuse
            // the previous one's (a WooCommerce attribute nobody filled was added).
            unset( $taxonomy_name );

            if ( isset( $_POST[ $taxonomy['name'] ] ) && is_array( $_POST[ $taxonomy['name'] ] ) ) {
                $taxonomy_name = array_map( 'sanitize_text_field', wp_unslash( $_POST[ $taxonomy['name'] ] ) );
            }

            if ( isset( $_POST[ $taxonomy['name'] ] ) && ! is_array( $_POST[ $taxonomy['name'] ] ) ) {
                $taxonomy_name = sanitize_text_field( wp_unslash( $_POST[ $taxonomy['name'] ] ) );

                if ( 'text' === $taxonomy['type'] ) {
                    // A name without a term makes one.
                    $taxonomy_name = array_filter(
                        array_map(
                            function ( $term ) use ( $taxonomy ) {
                                if ( is_int( $term ) ) {
                                    return $term;
                                }

                                $new_term = wp_insert_term( wp_slash( $term ), $taxonomy['name'] );

                                return is_wp_error( $new_term ) ? null : $new_term['term_id'];
                            }, ( new \WeDevs\Wpuf\Frontend\Forms\Submission_Validator() )->term_ids( $taxonomy, $taxonomy_name, $post_id )
                        )
                    );
                }
            }

            // An Ajax field sends names; emptied it counts as an unticked list (0).
            if ( isset( $taxonomy_name ) && 'ajax' === $taxonomy['type'] ) {
                $taxonomy_name = ( new \WeDevs\Wpuf\Frontend\Forms\Submission_Validator() )->term_ids( $taxonomy, $taxonomy_name, $post_id );
                $taxonomy_name = [] === $taxonomy_name ? '0' : $taxonomy_name;
            }

            // Only the terms the field offers, or the post already has.
            if ( isset( $taxonomy_name ) && 'text' !== $taxonomy['type'] && ! ( new \WeDevs\Wpuf\Frontend\Forms\Submission_Validator() )->may_store_terms( $taxonomy, $taxonomy_name, $post_id ) ) {
                continue;
            }

            // Terms the field no longer offers stay on the post.
            if ( isset( $taxonomy_name ) ) {
                $taxonomy_name = ( new \WeDevs\Wpuf\Frontend\Forms\Submission_Validator() )->with_kept_terms( $taxonomy, $taxonomy_name, $post_id );
            }

            // At this point $taxonomy_name should be a single id or array of ids
            if ( isset( $taxonomy_name ) && $taxonomy_name != 0 && $taxonomy_name != -1 ) {
                // Auto-register post_tag taxonomy for tribe_events if not already registered
                if ( 'tribe_events' === ( $this->form_settings['post_type'] ?? '' ) &&
                    'post_tag' === $taxonomy['name'] &&
                    ! is_object_in_taxonomy( ( $this->form_settings['post_type'] ?? '' ), $taxonomy['name'] ) ) {
                    register_taxonomy_for_object_type( 'post_tag', 'tribe_events' );
                }

                // Auto-register product_tag taxonomy for product if not already registered
                if ( 'product' === ( $this->form_settings['post_type'] ?? '' ) &&
                    'product_tag' === $taxonomy['name'] &&
                    ! is_object_in_taxonomy( $this->form_settings['post_type'] ?? '', $taxonomy['name'] ) ) {
                    register_taxonomy_for_object_type( 'product_tag', 'product' );
                }

                // Auto-register download_tag taxonomy for download if not already registered
                if ( 'download' === ( $this->form_settings['post_type'] ?? '' ) &&
                    'download_tag' === $taxonomy['name'] &&
                    ! is_object_in_taxonomy( $this->form_settings['post_type'] ?? '', $taxonomy['name'] ) ) {
                    register_taxonomy_for_object_type( 'download_tag', 'download' );
                }

                $stored[] = $taxonomy['name'];

                if ( is_object_in_taxonomy( $this->form_settings['post_type'] ?? '', $taxonomy['name'] ) ) {
                    $tax = $taxonomy_name;
                    // if it's not an array, make it one
                    if ( ! is_array( $tax ) ) {
                        $tax = [ $tax ];
                    }

                    if ( $taxonomy['type'] == 'text' ) {
                        wp_set_object_terms( $post_id, $taxonomy_name, $taxonomy['name'] );

                        // woocommerce check
                        if ( isset( $taxonomy['woo_attr'] ) && wpuf_is_checkbox_or_toggle_on( $taxonomy['woo_attr'] ) && ! empty( $taxonomy_name ) ) {
                            $woo_attr[ $taxonomy['name'] ] = $this->woo_attribute( $taxonomy, $post_id );
                        }
                    } elseif ( is_taxonomy_hierarchical( $taxonomy['name'] ) ) {
                            wp_set_post_terms( $post_id, $taxonomy_name, $taxonomy['name'] );

                            // woocommerce check
                        if ( isset( $taxonomy['woo_attr'] ) && wpuf_is_checkbox_or_toggle_on( $taxonomy['woo_attr'] ) && ! empty( $taxonomy_name ) ) {
                            $woo_attr[ $taxonomy['name'] ] = $this->woo_attribute( $taxonomy, $post_id );
                        }
                    } elseif ( $tax ) {
                            $non_hierarchical = [];

                        foreach ( $tax as $value ) {
                            $term = get_term_by( 'id', $value, $taxonomy['name'] );

                            if ( $term && ! is_wp_error( $term ) ) {
                                $non_hierarchical[] = (int) $term->term_id; // The id: by name WordPress takes "Cafe" for "Café".
                            }
                        }

                            wp_set_post_terms( $post_id, $non_hierarchical, $taxonomy['name'] );

                            // woocommerce check
                        if ( isset( $taxonomy['woo_attr'] ) && wpuf_is_checkbox_or_toggle_on( $taxonomy['woo_attr'] ) && ! empty( $_POST[ $taxonomy['name'] ] ) ) {
                            $woo_attr[ $taxonomy['name'] ] = $this->woo_attribute( $taxonomy, $post_id );
                        }
                    } // hierarchical / is text
                } // is object tax
                // isset tax
            } else {
                // "- Select -" posts -1 (absint() made it 1, so the old term stayed): both clear the field.
                if ( isset( $taxonomy_name ) && ( 0 === absint( $taxonomy_name ) || '-1' === (string) $taxonomy_name ) ) {
                    $default = 0;

                    // A post never submitted before, its saved draft included, gets what WordPress gives a new one.
                    if ( $is_new ) {
                        $option  = 'category' === $taxonomy['name'] ? 'default_category' : 'default_term_' . $taxonomy['name'];
                        $default = 'category' !== $taxonomy['name'] || 'post' === get_post_type( $post_id ) ? (int) get_option( $option ) : 0;
                    }

                    wp_set_post_terms( $post_id, $default ? [ $default ] : [], $taxonomy['name'] );
                    $emptied[] = $taxonomy['name'];
                }

                if ( ! isset( $taxonomy['woo_attr'] ) ) {
                    $use_defaults = true;
                }
            }
        }

        // Once, after every field: a default never replaces what another field stored.
        if ( $use_defaults ) {
            $this->set_default_taxonomy( $post_id, $stored, $emptied );
        }

        // if a woocommerce attribute
        if ( $woo_attr ) {
            update_post_meta( $post_id, '_product_attributes', $woo_attr );
        }

        return $woo_attr;
    }

    /**
     * Prepare meta fields
     *
     * @param array $meta_vars
     *
     * @return array
     */
    public static function prepare_meta_fields( $meta_vars ) {
        // loop through custom fields
        // skip files, put in a key => value paired array for later executation
        // process repeatable fields separately
        // if the input is array type, implode with separator in a field
        // /check_ajax_referer( 'wpuf_form_add' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified by the submit/draft handler that calls this.
        $post_data = wp_unslash( $_POST );
        $files          = [];
        $meta_key_value = [];
        $multi_repeated = []; //multi repeated fields will in sotre duplicated meta key

        foreach ( $meta_vars as $key => $value ) {
            // a hidden field with a fixed value saves what the form builder holds, whatever the request sends.
            if ( 'custom_hidden_field' === $value['template'] && wpuf_is_checkbox_or_toggle_on( $value['fixed_value'] ?? '' ) ) {
                $post_data[ $value['name'] ] = (string) ( $value['meta_value'] ?? '' );
            }

            $wpuf_field = wpuf()->fields->get_field( $value['template'] );
            $posted_field_data = isset( $post_data[ $value['name'] ] ) ? $post_data[ $value['name'] ] : null;

            // get_field() returns null for a template that is no longer
            // registered, e.g. a field from a deactivated Pro module. Passing
            // null to method_exists() is a fatal on PHP 8.
            if ( isset( $posted_field_data ) && $wpuf_field && method_exists( $wpuf_field, 'sanitize_field_data' ) ) {
                $meta_key_value[ $value['name'] ] = $wpuf_field->sanitize_field_data( $posted_field_data, $value );
                continue;
            } elseif ( isset( $post_data[ $value['name'] ] ) && is_array( $post_data[ $value['name'] ] ) ) {
                $value_name = isset( $post_data[ $value['name'] ] ) ? array_map(
                    function ( $item ) {
                        return wpuf_strip_shortcodes_fully( sanitize_text_field( $item ) );
                    }, $post_data[ $value['name'] ] // already unslashed above; a second pass drops real backslashes
                ) : '';
            } else {
                $value_name = isset( $post_data[ $value['name'] ] ) ? wpuf_strip_shortcodes_fully( sanitize_text_field( $post_data[ $value['name'] ] ) ) : '';
            }

            if ( isset( $post_data['wpuf_files'][ $value['name'] ] ) ) {
                $wpuf_files = isset( $post_data['wpuf_files'] ) ? array_map( 'absint', array_filter( (array) wp_unslash( $post_data['wpuf_files'][ $value['name'] ] ), 'is_scalar' ) ) : []; // A single value is a list of one, never a fatal after the post is saved.
            } else {
                $wpuf_files = [];
            }

            if ( '_downloadable' === $value['name'] && 'on' === $value_name ) {
                $value_name = 'yes';
            }

            switch ( $value['input_type'] ) {

                // put files in a separate array, we'll process it later
                case 'file_upload':
                case 'image_upload':
                    $files[] = [
                        'name'  => $value['name'],
                        // 'value' => $wpuf_files[$value['name']],
                        'value' => isset( $wpuf_files ) ? $wpuf_files : [],
                        'count' => $value['count'],
                    ];
                    break;

                case 'repeat':
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- each element is sanitised below before use; the nonce is verified by the handler that calls this.
                    $repeater_value = isset( $_POST[ $value['name'] ] ) ? wp_unslash( $_POST[ $value['name'] ] ) : [];

                    // If this repeat field has inner_fields and the value is an array of rows (ACF-style)
                    if ( ! empty( $value['inner_fields'] ) && is_array(
                        $repeater_value
                    ) && isset( $repeater_value[0] ) && is_array( $repeater_value[0] ) ) {
                        $rows = [];
                        foreach ( $repeater_value as $row ) {
                            $sanitized_row = [];
                            foreach ( $value['inner_fields'] as $inner_field ) {
                                $fname = $inner_field['name'];

                                // Handle different field types appropriately
                                if ( isset( $row[ $fname ] ) ) {
                                    if ( in_array( $inner_field['template'], [ 'checkbox_field', 'multiple_select' ], true ) ) {
                                        // For checkbox and multiselect, keep as array and sanitize each element
                                        if ( is_array( $row[ $fname ] ) ) {
                                            $sanitized_row[ $fname ] = array_map(
                                                function ( $item ) {
                                                    return wpuf_strip_shortcodes_fully( sanitize_text_field( $item ) );
                                                },
                                                $row[ $fname ]
                                            );
                                        } else {
                                            $sanitized_row[ $fname ] = wpuf_strip_shortcodes_fully( sanitize_text_field( $row[ $fname ] ) );
                                        }
                                    } else {
                                        // For other fields, sanitize as string
                                        $sanitized_row[ $fname ] = wpuf_strip_shortcodes_fully( sanitize_text_field( $row[ $fname ] ) );
                                    }
                                } else {
                                    $sanitized_row[ $fname ] = '';
                                }
                            }
                            $rows[] = $sanitized_row;
                        }
                        $meta_key_value[ $value['name'] ] = $rows;
                        // Fallback to old logic for single-field repeaters or legacy structure.
                        // Sanitize each element at the storage layer (no output escaping so
                        // structured/multi-value data still round-trips).
                    } elseif ( is_array( $repeater_value ) ) {
                            $sanitized_repeater = array_map(
                                function ( $item ) {
                                    return wpuf_strip_shortcodes_fully( sanitize_text_field( $item ) );
                                },
                                $repeater_value
                            );

                        $meta_key_value[ $value['name'] ] = implode( self::$separator, $sanitized_repeater );
                    } elseif ( empty( $value['inner_fields'] ) && is_string( $repeater_value ) ) {
                        // Not touched on an edit: the React form sends the stored text back as it is.
                        $meta_key_value[ $value['name'] ] = wpuf_strip_shortcodes_fully( sanitize_text_field( $repeater_value ) );
                    } else {
                        $meta_key_value[ $value['name'] ] = '';
                    }
                    break;

                case 'address':
                    if ( is_array( $value_name ) ) {
                        // Only the address parts, as text: no other keys from the request.
                        foreach ( [ 'street_address', 'street_address2', 'city_name', 'state', 'zip', 'country_select' ] as $address_field ) {
                            if ( isset( $value_name[ $address_field ] ) && is_scalar( $value_name[ $address_field ] ) ) {
                                $meta_key_value[ $value['name'] ][ $address_field ] = sanitize_text_field( $value_name[ $address_field ] );
                            }
                        }
                    }

                    break;

                case 'url':
                    // Not sanitize_text_field(): it drops the encoded letters of an address (%E0%A6%AC).
                    $meta_key_value[ $value['name'] ] = wpuf_sanitize_url_value( $posted_field_data );
                    break;

                case 'text':
                case 'email':
                case 'number':
                    $meta_key_value[ $value['name'] ] = $value_name;
                    break;

                case 'date':
                    // A date is one text value (an array broke every later render of the post).
                    $meta_key_value[ $value['name'] ] = is_array( $value_name ) ? '' : $value_name;
                    break;

                case 'textarea':
                    $allowed_tags = wp_kses_allowed_html( 'post' );
                    $meta_key_value[ $value['name'] ] = wp_kses( $value_name, $allowed_tags );

                    break;

                case 'map':
                    $data           = [];
                    $map_field_data = $value_name;

                    if ( ! empty( $map_field_data ) ) {
                        if ( ! is_string( $map_field_data ) ) { // A map value is one text value.
                            $meta_key_value[ $value['name'] ] = '';
                        } elseif ( stripos( $map_field_data, '||' ) !== false ) {
                            list( $data['address'], $data['lat'], $data['lng'] ) = explode( ' || ', $map_field_data );
                            $meta_key_value[ $value['name'] ]  = $data;
                        } else {
                            // Only the address, latitude and longitude, as text (the decoded JSON could hold markup or other keys).
                            $decoded = json_decode( $map_field_data, true );

                            foreach ( [ 'address', 'lat', 'lng' ] as $map_key ) {
                                if ( is_array( $decoded ) && isset( $decoded[ $map_key ] ) && is_scalar( $decoded[ $map_key ] ) ) {
                                    $data[ $map_key ] = sanitize_text_field( (string) $decoded[ $map_key ] );
                                }
                            }

                            $meta_key_value[ $value['name'] ] = $data;
                        }
                    }
                    break;

                case 'checkbox':
                    if ( is_array( $value_name ) && ! empty( $value_name ) ) {
                        $meta_key_value[ $value['name'] ] = implode( self::$separator, $value_name );
                    } else {
                        $meta_key_value[ $value['name'] ] = isset( $value_name[0] ) ? $value_name[0] : '';
                    }
                    break;

                default:
                    // if it's an array, implode with this->separator
                    if ( ! empty( $value_name ) && is_array( $value_name ) ) {
                        $acf_compatibility = wpuf_get_option( 'wpuf_compatibility_acf', 'wpuf_general', 'no' );

                        if ( $value['input_type'] == 'address' ) {
                            $meta_key_value[ $value['name'] ] = $value_name;
                        } elseif ( ! empty( $acf_compatibility ) && wpuf_is_checkbox_or_toggle_on( $acf_compatibility ) ) {
                            $meta_key_value[ $value['name'] ] = $value_name;
                        } else {
                            $meta_key_value[ $value['name'] ] = implode( self::$separator, $value_name );
                        }
                    } elseif ( ! empty( $value_name ) ) {
                        $meta_key_value[ $value['name'] ] = trim( $value_name );
                    } else {
                        $meta_key_value[ $value['name'] ] = trim( $value_name );
                    }

                    break;
            }
        } //end foreach
        return [ $meta_key_value, $multi_repeated, $files ];
    }

    /**
     * Search on multi dimensional array
     *
     * @since 4.0.0 moved from Render_Form.php to FieldableTrait.php
     *
     * @param array  $the_array
     * @param string $key   name of key
     * @param string $value the value to search
     *
     * @return array
     */
    public function search( $the_array, $key, $value ) {
        $results = [];

        if ( is_array( $the_array ) ) {
            if ( isset( $the_array[ $key ] ) && $the_array[ $key ] === $value ) {
                $results[] = $the_array;
            }

            foreach ( $the_array as $subarray ) {
                $results = array_merge( $results, $this->search( $subarray, $key, $value ) );
            }
        }

        return $results;
    }

    /**
     * Get WooCommerce attributres
     *
     * @since 4.0.6 moved from Render_Form.php to FieldableTrait.php
     *
     * @param array $taxonomy
     * @param int   $post_id  Product the terms were saved to. Since WPUF_SINCE.
     *
     * @return array
     */
    public function woo_attribute( $taxonomy, $post_id = 0 ) {
        check_ajax_referer( 'wpuf_form_add' );
        $taxonomy_name = isset( $_POST[ $taxonomy['name'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $taxonomy['name'] ] ) ) : '';

        $attribute = [
            'name'         => ! empty( $taxonomy['name'] ) ? $taxonomy['name'] : '',
            'value'        => $taxonomy_name,
            'is_visible'   => ! empty( $taxonomy['woo_attr_vis'] ) && ( wpuf_is_checkbox_or_toggle_on( $taxonomy['woo_attr_vis'] ) ) ? 1 : 0,
            'is_variation' => 0,
            'is_taxonomy'  => 1,
        ];

        // WooCommerce reads the terms itself only for registered product attributes (pa_*).
        // Any other taxonomy (product_cat, product_shipping_class, ...) is shown as a custom
        // attribute, so store its label and term names instead of the submitted term ids.
        if ( $post_id && 0 !== strpos( $attribute['name'], 'pa_' ) ) {
            $term_names = wp_get_post_terms( $post_id, $attribute['name'], [ 'fields' => 'names' ] );

            if ( ! is_wp_error( $term_names ) && ! empty( $term_names ) ) {
                $tax_object = get_taxonomy( $attribute['name'] );

                if ( ! empty( $taxonomy['label'] ) ) {
                    $attribute['name'] = $taxonomy['label'];
                } elseif ( $tax_object ) {
                    $attribute['name'] = $tax_object->labels->singular_name;
                }

                $attribute['value']       = implode( ' | ', $term_names );
                $attribute['is_taxonomy'] = 0;
            }
        }

        return $attribute;
    }
}
