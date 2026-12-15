<?php

namespace WeDevs\Wpuf\Ajax;

use DOMDocument;
use WeDevs\Wpuf\Admin\Forms\Form;
use WeDevs\Wpuf\Frontend\Frontend_Form;
use WeDevs\Wpuf\Traits\FieldableTrait;
use WeDevs\Wpuf\User_Subscription;
use WP_Error;

class Frontend_Form_Ajax {

    use FieldableTrait;

    public $form_settings = [];

    private $post_expiration_date = 'wpuf-post_expiration_date';

    private $expired_post_status = 'wpuf-expired_post_status';

    private $post_expiration_message = 'wpuf-post_expiration_message';

    /**
     *  An array of form fields retrieved from the form configuration.
     *
     * @var array
     */
    private $form_fields;

    /**
     * New/Edit post submit handler
     *
     * @return void
     */
    public function submit_post() {
        check_ajax_referer( 'wpuf_form_add' );
        add_filter( 'wpuf_form_fields', [ $this, 'add_field_settings' ] );
        @header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );

        $form_id               = isset( $_POST['form_id'] ) ? intval( wp_unslash( $_POST['form_id'] ) ) : 0;

        // The nonce is action-wide, not bound to a form, so form_id is fully
        // attacker-controlled. Pointing it at an ordinary post/page id yields a
        // form with empty settings, which then defaults to publishing a `post`
        // authored by the requester regardless of their capabilities. Only accept
        // a real WPUF form id.
        if ( ! $form_id || 'wpuf_forms' !== get_post_type( $form_id ) ) {
            wpuf()->ajax->send_error( __( 'Invalid form.', 'wp-user-frontend' ) );
        }

        $form                  = new Form( $form_id );
        $this->form_settings   = $form->get_settings();
        // Load notification settings and merge them with existing notification data
        $notifications = wpuf_get_form_notifications( $form_id );
        if ( ! empty( $notifications ) ) {
            $existing_notifications = isset( $this->form_settings['notification'] ) ? $this->form_settings['notification'] : [];
            if ( ! is_array( $existing_notifications ) ) {
                $existing_notifications = [];
            }
            $this->form_settings['notification'] = array_merge( $existing_notifications, $notifications );
        }
        $this->form_fields     = $form->get_fields();
        $guest_mode            = isset( $this->form_settings['post_permission'] ) && 'guest_post' === $this->form_settings['post_permission'] ? $this->form_settings['post_permission'] : '';
        $guest_verify          = isset( $this->form_settings['guest_email_verify'] ) ? $this->form_settings['guest_email_verify'] : 'false';
        $attachments_to_delete = isset( $_POST['delete_attachments'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['delete_attachments'] ) ) : [];

        // check each form field for content restriction
        foreach ( $this->form_fields as $single_field ) {
            if ( empty( $single_field['content_restriction'] ) ) {
                continue;
            }

            $restricted_num = $single_field['content_restriction'];
            $restriction_to = ! empty( $single_field['restriction_to'] ) ? $single_field['restriction_to'] : 'min';
            $restriction_type = ! empty( $single_field['restriction_type'] ) ? $single_field['restriction_type'] : 'word';

            $current_data = ! empty( $_POST[ $single_field['name'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $single_field['name'] ] ) ) : '';
            $label = ! empty( $single_field['label'] ) ? $single_field['label'] : '';

            // if restriction by character count
            if ( 'character' === $restriction_type && 'min' === $restriction_to ) {
                if ( strlen( $current_data ) > 0 && strlen( $current_data ) < $restricted_num ) {
                    wpuf()->ajax->send_error(
                        sprintf(
                            // translators: %1$d is number and %2$s is label
                            __( 'Minimum %1$d character is required for %2$s', 'wp-user-frontend' ), $restricted_num, $label
                        )
                    );
                }
            } elseif ( 'character' === $restriction_type && 'max' === $restriction_to ) {
                if ( strlen( $current_data ) > 0 && strlen( $current_data ) > $restricted_num ) {
                    wpuf()->ajax->send_error(
                        sprintf(
                            // translators: %1$d is number and %2$s is label
                            __( 'Maximum %1$d character is allowed for %2$s', 'wp-user-frontend' ), $restricted_num, $label
                        )
                    );
                }
            }

            // if restriction by word count
            if ( 'word' === $restriction_type && 'min' === $restriction_to ) {
                if ( str_word_count( $current_data ) > 0 && str_word_count( $current_data ) < $restricted_num ) {
                    wpuf()->ajax->send_error(
                        sprintf(
                            // translators: %1$d is number and %2$s is label
                            __( 'Minimum %1$d word is required for %2$s', 'wp-user-frontend' ), $restricted_num, $label
                        )
                    );
                }
            } elseif ( 'word' === $restriction_type && 'max' === $restriction_to ) {
                if ( str_word_count( $current_data ) > 0 && str_word_count( $current_data ) > $restricted_num ) {
                    wpuf()->ajax->send_error(
                        sprintf(
                            // translators: %1$d is number and %2$s is label
                            __( 'Maximum %1$d word is allowed for %2$s', 'wp-user-frontend' ), $restricted_num, $label
                        )
                    );
                }
            }
        }

        // Check every value the submission will store, including fields nested
        // in columns and post_title / post_content / post_excerpt. The helper
        // normalizes each value the same way it is normalized on save.
        $found = wpuf_find_protected_shortcode_in_submission( $this->form_fields );

        if ( ! empty( $found ) ) {
            wpuf()->ajax->send_error(
                sprintf(
                    // translators: %s is shortcode
                    __( 'Using %s as shortcode is restricted', 'wp-user-frontend' ), $found
                )
            );
        }

        // Attachment deletion authorization check
        $current_user_id = get_current_user_id();
        $post_id_for_edit = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;

        foreach ( $attachments_to_delete as $attach_id ) {
            $attach_id = absint( $attach_id );

            if ( empty( $attach_id ) ) {
                continue;
            }

            $attachment = get_post( $attach_id );

            // Skip if attachment doesn't exist or is not an attachment
            if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
                continue;
            }

            // Authorization check: User must be the attachment author OR have delete_others_posts capability
            $is_owner = ( $current_user_id > 0 ) && ( (int) $attachment->post_author === $current_user_id );
            $can_delete_others = current_user_can( 'delete_others_posts' );

            if ( ! $is_owner && ! $can_delete_others ) {
                continue;
            }

            if ( $post_id_for_edit > 0 ) {
                $attachment_parent = (int) $attachment->post_parent;

                if ( $attachment_parent !== 0 && $attachment_parent !== $post_id_for_edit && ! $can_delete_others ) {
                    continue;
                }
            }

            wp_delete_attachment( $attach_id, true );
        }

        // Early return: If editing a post, user must be logged in
        if ( isset( $_POST['post_id'] ) && $current_user_id <= 0 ) {
            wpuf()->ajax->send_error( __( 'You must be logged in to edit posts.', 'wp-user-frontend' ) );
        }

        // Early return: If not guest mode and creating new post, user must be logged in
        if ( ! isset( $_POST['post_id'] ) && 'guest_post' !== $guest_mode && $current_user_id <= 0 ) {
            wpuf()->ajax->send_error( __( 'You must be logged in to submit posts.', 'wp-user-frontend' ) );
        }

        // Enforce the form's submission gate (mandatory subscription, pack ownership,
        // post-count limit) for new posts. The renderer checks this before showing the
        // form, but the AJAX handler must re-check server-side — otherwise a scraped
        // site-wide guest nonce can be replayed against a subscription-gated form to
        // create a post with no order and no pending-payment status.
        //
        // Whether this is a new submission is decided from server state, never from a
        // client-supplied field. Keying it on the request shape let a caller carry a
        // post_id and omit wpuf_form_status to have the request treated as an edit, which
        // skipped the gate entirely while the update branch still published the post.
        //
        // A draft that has not been submitted yet still counts as new: draft_post() flags
        // it with _wpuf_draft_pending and that flag is cleared once the submission goes
        // through, so finishing a draft is gated exactly once. Posts without the flag are
        // genuine edits (including everything created before this flag existed) and are
        // not re-gated, matching [wpuf_edit], which the renderer never gates.
        $posted_post_id    = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        $is_new_submission = ! $posted_post_id || (bool) get_post_meta( $posted_post_id, '_wpuf_draft_pending', true );

        if ( $is_new_submission ) {
            [ $user_can_post, $submission_info ] = $form->is_submission_open( $form, $this->form_settings );
            $user_can_post                       = apply_filters( 'wpuf_can_post', $user_can_post, $form_id, $this->form_settings );
            $submission_info                     = apply_filters( 'wpuf_addpost_notice', $submission_info, $form_id, $this->form_settings );

            if ( ! wpuf_is_option_on( $user_can_post ) ) {
                wpuf()->ajax->send_error(
                    ! empty( $submission_info )
                        ? $submission_info
                        : __( 'You are not allowed to submit to this form.', 'wp-user-frontend' )
                );
            }
        }

        [ $post_vars, $taxonomy_vars, $meta_vars ] = $this->get_input_fields( $this->form_fields );

        // A saved draft's first Submit is new too: it shows the captcha, so it is checked (#1848).
        if ( $is_new_submission ) {
            $has_limit = isset( $this->form_settings['limit_entries'] ) && ( 'true' === $this->form_settings['limit_entries'] || 'on' === $this->form_settings['limit_entries'] );

            if ( $has_limit ) {
                $limit        = (int) ! empty( $this->form_settings['limit_number'] ) ? $this->form_settings['limit_number'] : 0;
                $form_entries = wpuf_form_posts_count( $form_id );

                if ( $limit && $limit <= $form_entries ) {
                    wpuf()->ajax->send_error( $this->form_settings['limit_message'] ?? null );
                }
            }
            $this->on_edit_no_check_recaptcha( $post_vars );
        }

        $is_update = false;
        // $default_post_author = wpuf_get_option( 'default_post_owner', 'wpuf_frontend_posting', 1 );
        // A guest's new post is checked before a guest account is made: a submission
        // with wrong fields created the user and sent its welcome mail anyway.
        $validated_early = false;

        if ( ! is_user_logged_in() && empty( $_POST['post_id'] ) ) {
            $error = $this->validate_submission( $this->form_fields, wp_unslash( $_POST ), $form_id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- values only compared, never stored.

            if ( '' !== $error ) {
                wpuf()->ajax->send_error( $error );
            }

            $validated_early = true;
        }

        $post_author = $this->wpuf_get_post_user();

        $allowed_tags = wp_kses_allowed_html( 'post' );
        $postarr = [
            'post_type'    => ! empty( $this->form_settings['post_type'] ) ? $this->form_settings['post_type'] : 'post',
            'post_status'  => isset( $this->form_settings['post_status'] ) ? $this->form_settings['post_status'] : 'publish',
            'post_author'  => $post_author,
            'post_title'   => isset( $_POST['post_title'] ) ? wpuf_strip_shortcodes_fully( sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) ) : '',
            'post_content' => isset( $_POST['post_content'] ) ? wpuf_strip_shortcodes_fully( wp_kses( wp_unslash( $_POST['post_content'] ), $allowed_tags ) ) : '',
            'post_excerpt' => isset( $_POST['post_excerpt'] ) ? wpuf_strip_shortcodes_fully( wp_kses( wp_unslash( $_POST['post_excerpt'] ), $allowed_tags ) ) : '',
        ];

        // $charging_enabled = wpuf_get_option( 'charge_posting', 'wpuf_payment' );
        $charging_enabled = '';
        $form             = new Form( $form_id );
        $payment_options  = $form->is_charging_enabled();
        $ppp_cost_enabled = $form->is_enabled_pay_per_post();
        $current_user     = wpuf_get_user();

        if ( ! $payment_options ) {
            $charging_enabled = 'no';
        } else {
            $charging_enabled = 'yes';
        }

        if ( 'guest_post' === $guest_mode && wpuf_is_checkbox_or_toggle_on( $guest_verify ) && ! is_user_logged_in() && 'yes' === $charging_enabled ) {
            $postarr['post_status'] = wpuf_get_draft_post_status( $this->form_settings );
        } elseif ( 'guest_post' === $guest_mode && wpuf_is_checkbox_or_toggle_on( $guest_verify ) && ! is_user_logged_in() ) {
            $postarr['post_status'] = 'draft';
        }
        // The publish date comes from the form's own publish-time date field: the
        // client used to name any posted key, and an array value was a fatal error.
        $publish_time = $this->publish_time_value();

        if ( '' !== $publish_time ) {
            $date_time = explode( ' ', $publish_time );
            $timestamp = ! empty( $date_time[0] ) ? strtotime( str_replace( [ '/' ], '-', $date_time[0] ) ) : false;

            if ( $timestamp && ! empty( $date_time[1] ) ) {
                $time       = array_map( 'intval', explode( ':', $date_time[1] ) + [ 0, 0 ] );
                $timestamp += ( $time[0] * HOUR_IN_SECONDS ) + ( $time[1] * MINUTE_IN_SECONDS );
            }

            if ( $timestamp ) {
                $postarr['post_date'] = gmdate( 'Y-m-d H:i:s', $timestamp );
            }
        }

        // Category and tags only through the form's own fields.
        $category = '';

        if ( $this->has_post_field( 'category' ) && isset( $_POST['category'] ) && is_array( $_POST['category'] ) ) {
            $category = array_map( 'sanitize_text_field', wp_unslash( $_POST['category'] ) );
        } elseif ( $this->has_post_field( 'category' ) && isset( $_POST['category'] ) ) {
            $category = sanitize_text_field( wp_unslash( $_POST['category'] ) );
        }

        if ( $category !== '' && $category !== '0' && $category[0] !== '-1' ) {
            if ( ! is_array( $category ) && is_string( $category ) ) {
                $category_strings = explode( ',', $category );
                $cat_ids          = [];

                foreach ( $category_strings as $key => $each_cat_string ) {
                    $cat_ids[]                = get_cat_ID( trim( $each_cat_string ) );
                    $postarr['post_category'] = $cat_ids;
                }
            } else {
                $postarr['post_category'] = $category;
            }
        }

        if ( $this->has_post_field( 'tags' ) && isset( $_POST['tags'] ) && is_string( $_POST['tags'] ) ) {
            $postarr['tags_input'] = explode( ',', sanitize_text_field( wp_unslash( $_POST['tags'] ) ) );
        }

        if ( isset( $_POST['post_id'] ) ) {
            $post_id = intval( wp_unslash( $_POST['post_id'] ) );

            // Verify the post exists and user has permission to edit
            $can_edit = wpuf_user_can_edit_post( $post_id );

            if ( is_wp_error( $can_edit ) ) {
                wpuf()->ajax->send_error( $can_edit->get_error_message() );
            }

            // Edit only with the form that made the post: another form would save
            // fields and settings the post was never meant to get. Admins are exempt.
            $post_form_id = (int) get_post_meta( $post_id, self::$config_id, true );

            if ( $post_form_id && $post_form_id !== $form_id && 'wpuf_forms' === get_post_type( $post_form_id ) && ! current_user_can( wpuf_admin_role() ) ) {
                wpuf()->ajax->send_error( __( 'Invalid form.', 'wp-user-frontend' ) );
            }

            $post = get_post( $post_id );
            $post_author_id = (int) $post->post_author;

            $is_update                 = true;
            $postarr['ID']             = $post_id;
            // An edit keeps the post's own date and comment status (both forms sent the stored values back).
            $postarr['post_date']      = $post->post_date;
            $postarr['comment_status'] = $post->comment_status;
            $postarr['post_author']    = $post_author_id;
            $postarr['post_parent']    = get_post_field( 'post_parent', $post_id );

            $menu_order = get_post_field( 'menu_order', $post_id );

            if ( ! empty( $menu_order ) ) {
                $postarr['menu_order'] = $menu_order;
            }

            if ( ( $this->form_settings['edit_post_status'] ?? '' ) === '_nochange' ) {
                $postarr['post_status'] = get_post_field( 'post_status', $post_id );
            } else {
                $postarr['post_status'] = $this->form_settings['edit_post_status'] ?? '';
            }
            // handle for falback ppp
            if ( 'pending' === get_post_meta( $post_id, '_wpuf_payment_status', true ) ) {
                $postarr['post_status'] = 'pending';
            }
        } elseif ( isset( $this->form_settings['comment_status'] ) ) {
            $postarr['comment_status'] = $this->form_settings['comment_status'];
        }

        // check the form status, it might be already a draft
        // in that case, it already has the post_id field
        // so, WPUF's add post action/filters won't work for new posts
        $wpuf_form_status = isset( $_POST['wpuf_form_status'] ) ? sanitize_text_field( wp_unslash( $_POST['wpuf_form_status'] ) ) : '';
        // Only the author's own draft is still new: a published post sent with 'new' re-fired the new-post mail and hooks.
        if ( $wpuf_form_status === 'new' && ( empty( $postarr['ID'] ) || ( 'draft' === get_post_status( $postarr['ID'] ) && get_current_user_id() === (int) get_post_field( 'post_author', $postarr['ID'] ) ) ) ) {
            $is_update = false;
        }

        // set default post category if it's not been set yet and if post type supports
        if ( ! isset( $postarr['post_category'] ) && isset( $this->form_settings['default_cat'] ) && is_object_in_taxonomy( $this->form_settings['post_type'], 'category' ) ) {
            if ( is_array( $this->form_settings['default_cat'] ) ) {
                $postarr['post_category'] = $this->form_settings['default_cat'];
            } else {
                $postarr['post_category'] = [ $this->form_settings['default_cat'] ];
            }
        }

        // The browser's checks (required, choices, e-mail, URL, number) again on the server.
        // Conditional, hidden-by-visibility and skipped-step fields are not checked.
        $error = $validated_early ? '' : $this->validate_submission( $this->form_fields, wp_unslash( $_POST ), $form_id, $is_update ? (int) $postarr['ID'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; values only compared, never stored.

        if ( '' !== $error ) {
            wpuf()->ajax->send_error( $error );
        }

        // validation filter
        if ( $is_update ) {
            $error = apply_filters( 'wpuf_update_post_validate', '' );
        } else {
            $error = apply_filters( 'wpuf_add_post_validate', '' );
        }

        if ( ! empty( $error ) ) {
            wpuf()->ajax->send_error( $error );
        }
        // ############ It's Time to Save the World ###############
        if ( $is_update ) {
            $postarr = apply_filters( 'wpuf_update_post_args', $postarr, $form_id, $this->form_settings, $this->form_fields );
        } else {
            $postarr = apply_filters( 'wpuf_add_post_args', $postarr, $form_id, $this->form_settings, $this->form_fields );
        }

        $postarr = $this->adjust_thumbnail_id( $postarr );

        // Handle Events Calendar integration or standard post creation
        $post_id = null;

        // Check if this is an Events Calendar event
        if ( isset( $postarr['post_type'] ) && $this->is_events_calendar_post_type( $postarr['post_type'] ) ) {
            $post_id = $this->handle_tribe_events_submission( $postarr, $meta_vars, $form_id );
        }

        // Use standard post creation if no post_id was created or not an event
        if ( ! $post_id ) {
            // wp_insert_post() expects slashed data; slashing keeps the stored text identical to the checked text.
            $post_id = wp_insert_post( wp_slash( $postarr ) );
        }

        // Hook for post type specific processing after post creation
        if ( $post_id ) {
            do_action( 'wpuf_post_created_' . ( $this->form_settings['post_type'] ?? '' ), $post_id, $postarr, $meta_vars );
        }

        // add post revision when post edit from the frontend
        wpuf_frontend_post_revision( $post_id, $this->form_settings );

        // add _wpuf_lock_editing_post_time meta to
        // lock user from editing the published post after a certain time
        if ( ! $is_update ) {
            $lock_edit_post = isset( $this->form_settings['lock_edit_post'] ) ? floatval( $this->form_settings['lock_edit_post'] ) : 0;

            if ( $post_id && $lock_edit_post > 0 ) {
                $lock_edit_post_time = time() + ( $lock_edit_post * 60 * 60 );
                update_post_meta( $post_id, '_wpuf_lock_user_editing_post_time', $lock_edit_post_time );
            }
        }

        if ( $post_id ) {
            $this->update_post_meta( $meta_vars, $post_id );
            // set the post form_id for later usage
            update_post_meta( $post_id, self::$config_id, $form_id );

            // The submission went through, so the post is no longer an unsubmitted draft.
            // Clearing the flag means later edits are treated as edits and are not gated
            // again, which keeps someone whose pack has since expired able to edit their
            // own content.
            delete_post_meta( $post_id, '_wpuf_draft_pending' );

            // if user has a subscription pack
            $this->wpuf_user_subscription_pack( $this->form_settings, $post_id );
            // set the post form_id for later usage
            update_post_meta( $post_id, self::$config_id, $form_id );

            // save post formats if have any
            if ( isset( $this->form_settings['post_format'] ) && $this->form_settings['post_format'] !== '0' ) {
                if ( post_type_supports( $this->form_settings['post_type'] ?? '', 'post-formats' ) ) {
                    set_post_format( $post_id, $this->form_settings['post_format'] );
                }
            }

            // find our if any images in post content and associate them
            if ( ! empty( $postarr['post_content'] ) ) {
                $dom = new DOMDocument();
                @$dom->loadHTML( $postarr['post_content'] );
                $images = $dom->getElementsByTagName( 'img' );

                if ( $images->length ) {
                    foreach ( $images as $img ) {
                        $url           = $img->getAttribute( 'src' );
                        $url           = str_replace( [ '"', "'", '\\' ], '', $url );
                        $attachment_id = wpuf_get_attachment_id_from_url( $url );

                        // Only reparent an attachment the requester may actually
                        // associate: one that already belongs to this post, or is
                        // unattached AND owned by the requester. Without this a
                        // crafted post_content <img> could reparent any Media
                        // Library item (the first half of the file-deletion IDOR).
                        if ( $attachment_id && self::is_attachment_associable( $attachment_id, $post_id ) ) {
                            wpuf_associate_attachment( $attachment_id, $post_id );
                        }
                    }
                }
            }

            if ( ! empty( $taxonomy_vars ) ) {
                $this->set_custom_taxonomy( $post_id, $taxonomy_vars );
            } else {
                $this->set_default_taxonomy( $post_id );
            }

            $response = $this->send_mail_for_guest( $charging_enabled, $post_id, $form_id, $is_update, $post_author, $meta_vars );
            wpuf_clear_buffer();

            wp_send_json( $response );
        }

        wpuf()->ajax->send_error( __( 'Something went wrong', 'wp-user-frontend' ) );
    }

    /**
     * The first problem with the posted values, '' when there is none
     *
     * The checks the browser makes before a submit (required fields, choices,
     * e-mail, URL, number range), made again on the server so a request that
     * skips the form cannot store an empty required field or a malformed value.
     * Only fields the visitor certainly saw are checked: a field with conditional
     * logic may have been hidden, and passive fields have nothing to check.
     *
     * @since WPUF_SINCE
     *
     * @param array $fields  Form fields
     * @param array $posted  The posted values (unslashed)
     * @param int   $form_id Form id
     * @param int   $post_id Post being edited, 0 for a new post
     *
     * @return string Error message
     */
    private function validate_submission( $fields, $posted, $form_id, $post_id = 0 ) {
        /** This filter is documented in includes/Admin/Forms/Field_Manager.php */
        $fields = (array) apply_filters( 'wpuf_render_fields', (array) $fields, $form_id );

        foreach ( $this->flatten_fields_for_validation( $fields ) as $field ) {
            if ( ! $this->field_is_shown( $field ) ) {
                continue;
            }

            $error = $this->check_posted_field( $field, (array) $posted, $post_id );

            if ( '' !== $error ) {
                return $error;
            }
        }

        // Store price meta (WooCommerce, EDD): a negative price takes money off other cart lines.
        foreach ( [ '_regular_price', '_sale_price', 'edd_price' ] as $name ) {
            if ( ! isset( $posted[ $name ] ) || '' === $posted[ $name ] ) {
                continue;
            }

            if ( ! is_scalar( $posted[ $name ] ) || ! is_numeric( trim( (string) $posted[ $name ] ) ) || (float) $posted[ $name ] < 0 ) {
                return __( 'Please enter a price of 0 or more.', 'wp-user-frontend' );
            }
        }

        return '';
    }

    /**
     * The fields with column children in line; fields of a conditional step and of a
     * conditional or hidden column are left out
     *
     * @since WPUF_SINCE
     *
     * @param array $fields Fields
     *
     * @return array
     */
    private function flatten_fields_for_validation( $fields ) {
        $list      = [];
        $cond_step = false;

        foreach ( $fields as $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }

            if ( isset( $field['template'] ) && 'step_start' === $field['template'] ) {
                $cond_step = $this->field_is_conditional( $field );
            } elseif ( $cond_step ) {
                continue;
            }

            if ( isset( $field['template'] ) && 'column_field' === $field['template'] && ! empty( $field['inner_fields'] ) && is_array( $field['inner_fields'] ) ) {
                if ( $this->field_is_conditional( $field ) || ! $this->field_is_shown( $field ) ) {
                    continue;
                }

                foreach ( $field['inner_fields'] as $column ) {
                    $list = array_merge( $list, $this->flatten_fields_for_validation( (array) $column ) );
                }

                continue;
            }

            $list[] = $field;
        }

        return $list;
    }

    /**
     * One field's problem, '' when there is none
     *
     * @since WPUF_SINCE
     *
     * @param array $field   Field settings
     * @param array $posted  Posted values
     * @param int   $post_id Post being edited, 0 for a new post
     *
     * @return string
     */
    private function check_posted_field( $field, $posted, $post_id ) {
        $passive  = [ 'custom_html', 'section_break', 'step_start', 'recaptcha', 'cloudflare_turnstile', 'really_simple_captcha', 'math_captcha', 'custom_hidden_field', 'action_hook', 'shortcode', 'repeat_field', 'address_field', 'google_map', 'qr_code', 'embed', 'ratings', 'country_list_field', 'phone_field', 'password', 'user_avatar' ];
        $scalars  = [ 'post_title', 'post_content', 'post_excerpt', 'text_field', 'textarea_field', 'email_address', 'website_url', 'numeric_text_field' ];
        $uploads  = [ 'image_upload', 'file_upload', 'featured_image' ];
        $choices  = [ 'dropdown_field', 'radio_field', 'checkbox_field', 'multiple_select' ];
        $name     = isset( $field['name'] ) ? (string) $field['name'] : '';
        $template = isset( $field['template'] ) ? (string) $field['template'] : '';
        $type     = isset( $field['input_type'] ) ? (string) $field['input_type'] : '';
        $readonly = isset( $field['read_only'] ) ? $field['read_only'] : '';
        $readonly = is_array( $readonly ) ? ! empty( $readonly ) : ( ! empty( $readonly ) && 'no' !== $readonly );

        // A read-only field posts nothing (its input is disabled) and keeps its stored value.
        if ( '' === $name || in_array( $template, $passive, true ) || 'hidden' === $type || $this->field_is_conditional( $field ) || $readonly ) {
            return '';
        }

        $label    = isset( $field['label'] ) && '' !== trim( wp_strip_all_tags( (string) $field['label'] ) ) ? trim( wp_strip_all_tags( (string) $field['label'] ) ) : $name;
        $required = isset( $field['required'] ) && wpuf_is_checkbox_or_toggle_on( $field['required'] );
        /* translators: %s: field label */
        $required_message = sprintf( __( '%s is required.', 'wp-user-frontend' ), $label );

        if ( in_array( $template, $uploads, true ) ) {
            $files = isset( $posted['wpuf_files'][ $name ] ) ? array_filter( array_map( 'absint', (array) $posted['wpuf_files'][ $name ] ) ) : [];
            $max   = isset( $field['count'] ) ? absint( $field['count'] ) : 0;

            if ( $max > 0 && count( $files ) > $max ) {
                /* translators: %d: number of files */
                return sprintf( __( 'You can upload at most %d files.', 'wp-user-frontend' ), $max );
            }

            return $required && ! $files ? $required_message : '';
        }

        $value = array_key_exists( $name, $posted ) ? $posted[ $name ] : null;

        if ( $this->posted_value_is_empty( $value, $template ) ) {
            return $required ? $required_message : '';
        }

        // A taxonomy list takes only the terms the field offers (its Include / Exclude / Child of
        // setting). Text input fields keep typing names.
        if ( 'taxonomy' === $template && ( ! isset( $field['type'] ) || 'text' !== $field['type'] ) && ! $this->posted_terms_are_offered( $field, $value ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Choose one of the options in %s.', 'wp-user-frontend' ), $label );
        }

        // The Events Calendar venue / organizer lists swap their options as the form shows them.
        if ( in_array( $template, $choices, true ) && ! in_array( $name, [ '_EventVenueID', '_EventOrganizerID' ], true ) && ! $this->posted_value_is_option( $field, $value, $post_id ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Choose one of the options in %s.', 'wp-user-frontend' ), $label );
        }

        if ( is_array( $value ) ) {
            // The form posts one value here; a list would be stored as nothing.
            /* translators: %s: field label */
            return in_array( $template, $scalars, true ) || in_array( $type, [ 'email', 'url', 'numeric_text' ], true ) ? sprintf( __( '%s is not valid.', 'wp-user-frontend' ), $label ) : '';
        }

        $value = trim( (string) $value );

        if ( 'email' === $type && ! is_email( $value ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Enter a valid email address in %s.', 'wp-user-frontend' ), $label );
        }

        if ( ( 'url' === $type || 'website_url' === $template ) && ( ! preg_match( '#^https?://#i', $value ) || false === filter_var( esc_url_raw( $value ), FILTER_VALIDATE_URL ) ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Enter a web address starting with http:// or https:// in %s.', 'wp-user-frontend' ), $label );
        }

        // A text field with a minimum is a number too: the WooCommerce template's price fields.
        $has_min = isset( $field['min_value_field'] ) && is_numeric( $field['min_value_field'] );

        if ( 'numeric_text_field' !== $template && 'numeric_text' !== $type && ! ( 'text_field' === $template && $has_min ) ) {
            return '';
        }

        if ( ! is_numeric( $value ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Enter a number in %s.', 'wp-user-frontend' ), $label );
        }

        $number = (float) $value;
        // 0 is "no maximum" in the field settings, as the classic input printed it.
        $max = isset( $field['max_value_field'] ) && is_numeric( $field['max_value_field'] ) && 0.0 !== (float) $field['max_value_field'] ? (float) $field['max_value_field'] : null;

        if ( $has_min && $number < (float) $field['min_value_field'] ) {
            /* translators: 1: field label, 2: minimum */
            return sprintf( __( '%1$s must be at least %2$s.', 'wp-user-frontend' ), $label, $field['min_value_field'] );
        }

        if ( null !== $max && $number > $max ) {
            /* translators: 1: field label, 2: maximum */
            return sprintf( __( '%1$s must be at most %2$s.', 'wp-user-frontend' ), $label, $field['max_value_field'] );
        }

        return '';
    }

    /**
     * Whether a posted value is empty: missing, blank text, a select's placeholder
     * (-1), or an array without one non-empty value. '0' is a value.
     *
     * @since WPUF_SINCE
     *
     * @param mixed  $value    Posted value
     * @param string $template Field template
     *
     * @return bool
     */
    private function posted_value_is_empty( $value, $template ) {
        if ( null === $value ) {
            return true;
        }

        if ( is_array( $value ) ) {
            foreach ( $value as $item ) {
                if ( ! $this->posted_value_is_empty( $item, $template ) ) {
                    return false;
                }
            }

            return true;
        }

        $raw   = (string) $value;
        $value = trim( wp_strip_all_tags( $raw ) );

        // Rich text holding only media or a shortcode is filled in.
        if ( '' === $value && preg_match( '/<(img|iframe|video|audio|embed|object|figure)\b|\[[a-z0-9_-]+/i', $raw ) ) {
            return false;
        }

        $selects = [ 'dropdown_field', 'multiple_select', 'taxonomy', 'country_list_field', 'time_field', 'gender_field', 'pricing_dropdown', 'qr_code' ];

        // A checkbox taxonomy posts a hidden 0 when nothing is ticked: that is no term either.
        return '' === $value || ( '-1' === $value && in_array( $template, $selects, true ) ) || ( '0' === $value && 'taxonomy' === $template );
    }

    /**
     * Whether every posted term id is one the taxonomy field offers
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     * @param mixed $value Posted id or ids ('-1' = none)
     *
     * @return bool
     */
    private function posted_terms_are_offered( $field, $value ) {
        $taxonomy = isset( $field['name'] ) ? (string) $field['name'] : '';
        $ids      = array_filter(
            array_map( 'strval', (array) $value ),
            function ( $id ) {
                return '' !== $id && '-1' !== $id && '0' !== $id;
            }
        );

        if ( ! $ids || ! taxonomy_exists( $taxonomy ) ) {
            return true;
        }

        foreach ( $ids as $id ) {
            if ( ! ctype_digit( $id ) ) {
                return false;
            }
        }

        $args    = [
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
        ];
        $exclude = ! empty( $field['exclude'] ) ? array_filter( array_map( 'intval', (array) $field['exclude'] ) ) : [];

        if ( $exclude ) {
            if ( ! empty( $field['exclude_type'] ) && 'child_of' === $field['exclude_type'] ) {
                $args['child_of'] = reset( $exclude );
            } elseif ( ! empty( $field['exclude_type'] ) && 'include' === $field['exclude_type'] ) {
                $args['include'] = $exclude;
            } else {
                $args['exclude'] = $exclude;
            }
        }

        /** This filter is documented in includes/Fields/Form_Field_Post_Taxonomy.php */
        $args           = apply_filters( 'wpuf_taxonomy_checklist_args', $args );
        $args['fields'] = 'ids';
        $offered        = get_terms( $args );

        if ( is_wp_error( $offered ) ) {
            return true;
        }

        return ! array_diff( array_map( 'intval', $ids ), array_map( 'intval', $offered ) );
    }

    /**
     * Whether every posted pick is one of the field's options, or a value already
     * stored on the post being edited
     *
     * @since WPUF_SINCE
     *
     * @param array $field   Field settings
     * @param mixed $value   Posted value
     * @param int   $post_id Post being edited, 0 for a new post
     *
     * @return bool
     */
    private function posted_value_is_option( $field, $value, $post_id ) {
        $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : [];

        // No options in the settings: the list comes from somewhere this check can not see.
        if ( ! $options ) {
            return true;
        }

        $allowed = array_map( 'strval', array_keys( $options ) );
        $stored  = [];

        foreach ( $post_id ? (array) get_post_meta( $post_id, $field['name'] ) : [] as $row ) {
            foreach ( is_array( $row ) ? $row : explode( '|', (string) $row ) as $item ) {
                if ( is_scalar( $item ) ) {
                    $stored[] = trim( (string) $item );
                }
            }
        }

        foreach ( (array) $value as $pick ) {
            $pick = is_scalar( $pick ) ? trim( (string) $pick ) : null;

            if ( null === $pick ) {
                return false;
            }

            if ( '' !== $pick && '-1' !== $pick && ! in_array( $pick, $allowed, true ) && ! in_array( $pick, $stored, true ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the form showed the field to this visitor (its visibility setting);
     * a field type that is not registered (a Pro field while Pro is off) is not shown
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    private function field_is_shown( $field ) {
        if ( ! empty( $field['template'] ) && ! wpuf()->fields->field_exists( $field['template'] ) ) {
            return false;
        }

        return wpuf()->fields->check_field_visibility( $field );
    }

    /**
     * Whether conditional logic may hide the field
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    private function field_is_conditional( $field ) {
        return isset( $field['wpuf_cond']['condition_status'] ) && wpuf_is_checkbox_or_toggle_on( $field['wpuf_cond']['condition_status'] );
    }

    /**
     * The first field of the form (columns included) that $match accepts
     *
     * @since WPUF_SINCE
     *
     * @param callable $match Gets a field array, returns bool
     *
     * @return array|null
     */
    private function find_form_field( callable $match ) {
        $walk = function ( $fields ) use ( &$walk, $match ) {
            foreach ( (array) $fields as $field ) {
                if ( ! is_array( $field ) ) {
                    continue;
                }

                if ( $match( $field ) ) {
                    return $field;
                }

                foreach ( [ 'inner_fields', 'inner_columns' ] as $key ) {
                    if ( ! empty( $field[ $key ] ) && is_array( $field[ $key ] ) ) {
                        foreach ( $field[ $key ] as $column ) {
                            $found = $walk( $column );

                            if ( $found ) {
                                return $found;
                            }
                        }
                    }
                }
            }

            return null;
        };

        return $walk( $this->form_fields );
    }

    /**
     * The value the client sent for the form's publish-time date field (a Pro date
     * field with "is_publish_time"), '' when the form has none. The field comes from
     * the form, never from a key named in the request.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    private function publish_time_value() {
        $field = $this->find_form_field(
            function ( $field ) {
                return isset( $field['is_publish_time'] ) && 'yes' === $field['is_publish_time'] && ! empty( $field['name'] );
            }
        );
        $value = $field && isset( $_POST[ $field['name'] ] ) ? wp_unslash( $_POST[ $field['name'] ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; sanitized below.

        return is_string( $value ) ? sanitize_text_field( $value ) : '';
    }

    /**
     * Whether the form has a field for a built-in post value: the Category taxonomy
     * field (`category`) or the Tags field (`tags`)
     *
     * @since WPUF_SINCE
     *
     * @param string $name `category` or `tags`
     *
     * @return bool
     */
    private function has_post_field( $name ) {
        return null !== $this->find_form_field(
            function ( $field ) use ( $name ) {
                return isset( $field['name'] ) && $name === $field['name'];
            }
        );
    }

    public function send_mail_for_guest( $charging_enabled, $post_id, $form_id, $is_update, $post_author, $meta_vars ) {
        global $wp;
        check_ajax_referer( 'wpuf_form_add' );
        $show_message = false;
        $redirect_to  = false;
        $response     = [];
        $page_id      = isset( $_POST['page_id'] ) ? intval( wp_unslash( $_POST['page_id'] ) ) : '';

        if ( $is_update ) {
            if ( ( $this->form_settings['edit_redirect_to'] ?? '' ) === 'page' ) {
                $redirect_to = get_permalink( $this->form_settings['edit_page_id'] ?? '' );
            } elseif ( ( $this->form_settings['edit_redirect_to'] ?? '' ) === 'url' ) {
                $redirect_to = $this->form_settings['edit_url'] ?? '';
            } elseif ( ( $this->form_settings['edit_redirect_to'] ?? '' ) === 'same' ) {
                $redirect_to = add_query_arg(
                    [
                        'pid'      => $post_id,
                        '_wpnonce' => wp_create_nonce( 'wpuf_edit' ),
                        'msg'      => 'post_updated',
                    ],
                    get_permalink( $page_id )
                );
            } else {
                $redirect_to = get_permalink( $post_id );
            }
        } elseif ( ( $this->form_settings['redirect_to'] ?? '' ) === 'page' ) {
            $redirect_to = get_permalink( $this->form_settings['page_id'] ?? '' );
        } elseif ( ( $this->form_settings['redirect_to'] ?? '' ) === 'url' ) {
            $redirect_to = $this->form_settings['url'] ?? '';
        } elseif ( ( $this->form_settings['redirect_to'] ?? '' ) === 'same' ) {
            $show_message = true;
        } else {
            $redirect_to = get_permalink( $post_id );
        }

        if ( $charging_enabled === 'yes' && isset( $this->form_settings['payment_options'] )
            && 'enable_pay_per_post' === $this->form_settings['payment_options']
            && ! $is_update
        ) {
            $redirect_to = add_query_arg(
                [
                    'action'  => 'wpuf_pay',
                    'type'    => 'post',
                    'post_id' => $post_id,
                ],
                get_permalink( wpuf_get_option( 'payment_page', 'wpuf_payment' ) )
            );
        }

        $response = [
            'success'      => true,
            'redirect_to'  => $redirect_to,
            'show_message' => $show_message,
            'message'      => $this->form_settings['message'] ?? null,
        ];

        $guest_mode     = isset( $this->form_settings['post_permission'] ) && 'guest_post' === $this->form_settings['post_permission'] ? $this->form_settings['post_permission'] : '';
        $guest_verify   = isset( $this->form_settings['guest_email_verify'] ) ? $this->form_settings['guest_email_verify'] : '';

        if ( 'guest_post' === $guest_mode && wpuf_is_checkbox_or_toggle_on( $guest_verify ) && ! is_user_logged_in() && 'yes' === $charging_enabled ) {
            $post_id_encoded          = wpuf_encryption( $post_id );
            $form_id_encoded          = wpuf_encryption( $form_id );

            // Mark the post as waiting for its verification link, so the verifier
            // can tell a guest submission from any other draft on the same form.
            update_post_meta( $post_id, Frontend_Form::$guest_verify_id, 'yes' );

            wpuf_send_mail_to_guest( $post_id_encoded, $form_id_encoded, 'yes', 1, Frontend_Form::create_guest_verify_token( $post_id ) );

            $response['show_message'] = true;
            $response['redirect_to']  = add_query_arg( $wp->query_string, '', home_url( $wp->request ) );
            $response['message']      = __( 'Thank you for posting on our site. We have sent you an confirmation email. Please check your inbox!', 'wp-user-frontend' );
        } elseif ( 'guest_post' === $guest_mode && wpuf_is_checkbox_or_toggle_on( $guest_verify ) && ! is_user_logged_in() && 'no' === $charging_enabled ) {
            $post_id_encoded          = wpuf_encryption( $post_id );
            $form_id_encoded          = wpuf_encryption( $form_id );
            $response['show_message'] = true;
            $response['redirect_to']  = add_query_arg( $wp->query_string, '', home_url( $wp->request ) );
            $response['message']      = __( 'Thank you for posting on our site. We have sent you an confirmation email. Please check your inbox!', 'wp-user-frontend' );

            update_post_meta( $post_id, '_wpuf_payment_status', 'pending' );
            update_post_meta( $post_id, Frontend_Form::$guest_verify_id, 'yes' );
            wpuf_send_mail_to_guest( $post_id_encoded, $form_id_encoded, 'no', 2, Frontend_Form::create_guest_verify_token( $post_id ) );
        }

        if ( wpuf_is_checkbox_or_toggle_on( $guest_mode ) && wpuf_is_checkbox_or_toggle_on( $guest_verify ) && ! is_user_logged_in() ) {
            $response = apply_filters( 'wpuf_edit_post_redirect', $response, $post_id, $form_id, $this->form_settings );
        } elseif ( $is_update ) {
            //now perform some post related actions
            do_action( 'wpuf_edit_post_after_update', $post_id, $form_id, $this->form_settings, $this->form_fields ); // plugin API to extend the functionality

            // send mail notification
            $edit_notification = $this->get_notification_settings( 'edit' );
            $edit_enabled = $edit_notification['enabled'];
            $edit_body = $edit_notification['body'];
            $edit_to = $edit_notification['to'];
            $edit_subject = $edit_notification['subject'];

            if ( $edit_enabled ) {
                $mail_body = $this->prepare_mail_body( $edit_body, $post_author, $post_id );
                // Validate & sanitise recipient addresses before sending
                $to_raw = $this->prepare_mail_body( $edit_to, $post_author, $post_id );
                $to     = implode(
                    ',',
                    array_filter(
                        array_map(
                            static function ( $addr ) {
                                $addr = trim( $addr );
                                return is_email( $addr ) ? $addr : null;
                            }, explode( ',', $to_raw )
                        )
                    )
                );
                // Nothing valid to send to, so skip mail sending.
                if ( ! empty( $to ) ) {
                    $subject   = $this->prepare_mail_body( $edit_subject, $post_author, $post_id );
                    $subject   = wp_strip_all_tags( $subject );
                    $mail_body = get_formatted_mail_body( $mail_body, $subject );
                    $headers   = [ 'Content-Type: text/html; charset=UTF-8' ];

                    wp_mail( $to, $subject, $mail_body, $headers );
                }
            }

            //now redirect the user
            $response = apply_filters( 'wpuf_edit_post_redirect', $response, $post_id, $form_id, $this->form_settings );
        } else {
            // send mail notification
            $new_notification = $this->get_notification_settings( 'new' );
            if ( $new_notification['enabled'] ) {
                $mail_body = $this->prepare_mail_body( $new_notification['body'], $post_author, $post_id );
                // Validate & sanitise recipient addresses before sending
                $to_raw = $this->prepare_mail_body( $new_notification['to'], $post_author, $post_id );
                $to     = implode(
                    ',',
                    array_filter(
                        array_map(
                            static function ( $addr ) {
                                $addr = trim( $addr );
                                return is_email( $addr ) ? $addr : null;
                            }, explode( ',', $to_raw )
                        )
                    )
                );
                // Nothing valid to send to, so skip mail sending.
                if ( ! empty( $to ) ) {
                    $subject   = $this->prepare_mail_body( $new_notification['subject'], $post_author, $post_id );
                    $subject   = wp_strip_all_tags( $subject );
                    $mail_body = get_formatted_mail_body( $mail_body, $subject );
                    $headers   = [ 'Content-Type: text/html; charset=UTF-8' ];

                    wp_mail( $to, $subject, $mail_body, $headers );
                }
            }

            //redirect the user
            $response = apply_filters( 'wpuf_add_post_redirect', $response, $post_id, $form_id, $this->form_settings );
        }

        // now perform some post related actions. it should be done after other action. either count related problem emerge
        do_action( 'wpuf_add_post_after_insert', $post_id, $form_id, $this->form_settings, $meta_vars ); // plugin API to extend the functionality

        return $response;
    }

    /**
     * Handle Events Calendar (Tribe Events) post submission with proper validation
     *
     * @param array $postarr Post data array
     * @param array $meta_vars Meta variables
     * @param int $form_id Form ID
     * @return int|null Post ID if successful, null if failed
     */
    private function handle_tribe_events_submission( $postarr, $meta_vars, $form_id ) {
        $post_id = null;

        // Try Pro integration handler first if available
        if ( wpuf_is_pro_active() && wpuf_pro() && wpuf_pro()->integrations ) {
            $integration = wpuf_pro()->integrations->tribe__events__main ?? null;

            if ( $integration && isset( $integration->event_handler ) ) {
                $event_handler = $integration->event_handler;

                // Validate that handle_event_submission method exists and is callable
                if ( is_callable( [ $event_handler, 'handle_event_submission' ] ) ) {
                    $post_id = $event_handler->handle_event_submission( $postarr, $meta_vars, $form_id, $this->form_settings );
                }
            }
        }

        // Fallback to free integration handler if Pro handler failed or unavailable
        if ( ! $post_id && wpuf() && wpuf()->integrations ) {
            $integration = wpuf()->integrations->tribe__events__main ?? null;

            if ( $integration && isset( $integration->event_handler ) ) {
                $event_handler = $integration->event_handler;

                // Validate that handle_event_submission method exists and is callable
                if ( is_callable( [ $event_handler, 'handle_event_submission' ] ) ) {
                    $post_id = $event_handler->handle_event_submission( $postarr, $meta_vars, $form_id, $this->form_settings );
                }
            }
        }

        return $post_id;
    }

    /**
     * Check if post type is an Events Calendar post type
     *
     * @param string $post_type Post type to check
     * @return bool True if Events Calendar post type
     */
    private function is_events_calendar_post_type( $post_type ) {
        if ( class_exists( '\WeDevs\Wpuf\Integrations\Events_Calendar\Utils\TEC_Constants' ) ) {
            return in_array( $post_type, \WeDevs\Wpuf\Integrations\Events_Calendar\Utils\TEC_Constants::TEC_POST_TYPES, true );
        }

        // Fallback for backward compatibility
        return 'tribe_events' === $post_type;
    }

    /**
     * Helper method to extract notification settings for both new and edit notifications
     * Supports all schema versions: new builder (nested array), legacy flat, and very old separate fields
     *
     * @param string $type 'new' or 'edit'
     * @return array Array with keys: enabled, body, to, subject
     */
    private function get_notification_settings( $type ) {
        $enabled = false;
        $body = '';
        $to = '';
        $subject = '';

        // Check if notification type exists in the main notification array
        if ( isset( $this->form_settings['notification'][ $type ] ) ) {
            $notification_conf = $this->form_settings['notification'][ $type ];

            // 1) New builder: nested array including `enabled`
            if ( is_array( $notification_conf ) && wpuf_is_checkbox_or_toggle_on( isset( $notification_conf['enabled'] ) ? $notification_conf['enabled'] : '' ) ) {
                $enabled = true;
                $body    = isset( $notification_conf['body'] ) ? $notification_conf['body'] : '';
                $to      = isset( $notification_conf['to'] ) ? $notification_conf['to'] : '';
                $subject = isset( $notification_conf['subject'] ) ? $notification_conf['subject'] : '';

                // 2) Legacy flat flag: string 'on' at notification[type]
            } elseif ( is_string( $notification_conf ) && wpuf_is_checkbox_or_toggle_on( $notification_conf ) ) {
                $enabled = true;
                $body    = isset( $this->form_settings['notification'][ $type . '_body' ] ) ? $this->form_settings['notification'][ $type . '_body' ] : '';
                $to      = isset( $this->form_settings['notification'][ $type . '_to' ] ) ? $this->form_settings['notification'][ $type . '_to' ] : '';
                $subject = isset( $this->form_settings['notification'][ $type . '_subject' ] ) ? $this->form_settings['notification'][ $type . '_subject' ] : '';
            }
        }

        // 3) Very old separate fields (only for edit notifications)
        if ( ! $enabled && 'edit' === $type && ! empty( $this->form_settings[ 'notification_' . $type ] )
            && wpuf_is_checkbox_or_toggle_on( $this->form_settings[ 'notification_' . $type ] ) ) {
            $enabled = true;
            $body    = isset( $this->form_settings[ 'notification_' . $type . '_body' ] ) ? $this->form_settings[ 'notification_' . $type . '_body' ] : '';
            $to      = isset( $this->form_settings[ 'notification_' . $type . '_to' ] ) ? $this->form_settings[ 'notification_' . $type . '_to' ] : '';
            $subject = isset( $this->form_settings[ 'notification_' . $type . '_subject' ] ) ? $this->form_settings[ 'notification_' . $type . '_subject' ] : '';
        }

        return [
            'enabled' => $enabled,
            'body'    => $body,
            'to'      => $to,
            'subject' => $subject,
        ];
    }

    public function wpuf_get_post_user() {
        // submit_post() gates the request with check_ajax_referer( 'wpuf_form_add' ),
        // which accepts the nonce in either _ajax_nonce or _wpnonce. Reading only
        // _wpnonce here let an attacker move a valid nonce into _ajax_nonce: this
        // check then failed on an empty value and returned null, and the caller
        // persisted post_author = 0 for a logged-out request, minting the
        // author-less post the email-verification publisher looks for. Verify the
        // same nonce the referer check honoured.
        $nonce = '';

        if ( isset( $_REQUEST['_wpnonce'] ) ) {
            $nonce = sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) );
        } elseif ( isset( $_REQUEST['_ajax_nonce'] ) ) {
            $nonce = sanitize_key( wp_unslash( $_REQUEST['_ajax_nonce'] ) );
        }

        if ( ! wp_verify_nonce( $nonce, 'wpuf_form_add' ) ) {
            return;
        }

        $default_post_author = wpuf_get_option( 'default_post_owner', 'wpuf_frontend_posting', 1 );

        if ( ! is_user_logged_in() ) {
            if ( isset( $this->form_settings['post_permission'] ) && 'guest_post' === $this->form_settings['post_permission'] && ! empty( $this->form_settings['guest_details'] ) && wpuf_is_checkbox_or_toggle_on(
                $this->form_settings['guest_details']
            ) ) {
                $guest_name = isset( $_POST['guest_name'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_name'] ) ) : '';
                $guest_email = isset( $_POST['guest_email'] ) ? sanitize_email(
                    wp_unslash( $_POST['guest_email'] )
                ) : '';
                $page_id     = isset( $_POST['page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['page_id'] ) ) : '';

                // is valid email?
                if ( ! is_email( $guest_email ) ) {
                    echo wp_json_encode(
                        [
                            'success' => false,
                            'error'   => __( 'Invalid email address.', 'wp-user-frontend' ),
                        ]
                    );

                    die();
                }

                // check if the user email already exists
                $user = get_user_by( 'email', $guest_email );

                if ( $user ) {
                    // $post_author = $user->ID;
                    wp_send_json_error(
                        [
                            'error'       => __( 'You already have an account in our site. Please login to continue.', 'wp-user-frontend' ),
                            'type'        => 'login',
                            'redirect_to' => wp_login_url( get_permalink( $page_id ) ),
                        ]
                    );
                } else {

                    // user not found, lets register him
                    // username from email address
                    $username = wpuf_guess_username( $guest_email );

                    $user_pass = wp_generate_password( 12, false );

                    $errors = new WP_Error();

                    do_action( 'register_post', $username, $guest_email, $errors );

                    $user_id = wp_create_user( $username, $user_pass, $guest_email );

                    // if its a success and no errors found

                    if ( $user_id && ! is_wp_error( $user_id ) ) {
                        update_user_option( $user_id, 'default_password_nag', true, true ); //Set up the Password change nag.

                        if ( class_exists( 'Theme_My_Login_Custom_Email' ) ) {
                            do_action( 'tml_new_user_registered', $user_id, $user_pass );
                        } else {
                            wp_send_new_user_notifications( $user_id );
                        }

                        // update display name to full name
                        wp_update_user(
                            [
                                'ID' => $user_id,
                                'display_name' => $guest_name,
                            ]
                        );

                        $post_author = $user_id;
                    } else {
                        //something went wrong creating the user, set post author to the default author
                        $post_author = $default_post_author;
                    }
                }

                // guest post is enabled and details are off
            } elseif ( ( ! empty( $this->form_settings['post_permission'] ) && 'guest_post' === $this->form_settings['post_permission'] ) && ! wpuf_is_checkbox_or_toggle_on( $this->form_settings['guest_details'] ?? '' ) ) {
                $post_author = $default_post_author;
            } elseif ( ! empty( $this->form_settings['post_permission'] ) && 'guest_post' === $this->form_settings['post_permission'] ) {
                wpuf()->ajax->send_error( $this->form_settings['message_restrict'] ?? null );
            }

            // the user must be logged in already
        } elseif ( ( ! empty( $this->form_settings['post_permission'] ) && 'role_base' === $this->form_settings['post_permission'] )
                    && ( ! empty( $this->form_settings['roles'] ) && ! wpuf_user_has_roles( $this->form_settings['roles'] ) ) ) {
            wpuf()->ajax->send_error( __( 'You do not have sufficient permissions to access this form.', 'wp-user-frontend' ) );
        } else {
            $post_author = get_current_user_id();
        }

        return $post_author;
    }

    public function wpuf_user_subscription_pack( $form_settings, $post_id = null ) {

        // if user has a subscription pack
        $user_wpuf_subscription_pack = get_user_meta( get_current_user_id(), '_wpuf_subscription_pack', true );
        $wpuf_user               = wpuf_get_user();
        $user_subscription       = new User_Subscription( $wpuf_user );
        // Only the pack value 'on'/'yes'/'true'/'1' means expiration is enabled. Guarding on
        // isset() alone let a pack storing 'off' (or an empty value) still expire posts.
        $pack_expiration_enabled = ! empty( $user_wpuf_subscription_pack )
            && is_array( $user_wpuf_subscription_pack )
            && isset( $user_wpuf_subscription_pack['_enable_post_expiration'] )
            && wpuf_validate_boolean( $user_wpuf_subscription_pack['_enable_post_expiration'] )
            && isset( $user_wpuf_subscription_pack['expire'] )
            && strtotime( $user_wpuf_subscription_pack['expire'] ) >= time();

        if ( $pack_expiration_enabled ) {
            $post_expiration_time = isset( $user_wpuf_subscription_pack['_post_expiration_time'] )
                ? trim( $user_wpuf_subscription_pack['_post_expiration_time'] )
                : '';

            // strtotime() returns false for an empty or unparsable duration. Without this guard
            // gmdate() renders that false as 1970-01-01, so the post expires on the next cron run.
            $expire_timestamp = '' !== $post_expiration_time
                ? strtotime( '+' . $post_expiration_time )
                : false;

            if ( $expire_timestamp ) {
                $expire_date = gmdate( 'Y-m-d', $expire_timestamp );
                update_post_meta( $post_id, $this->post_expiration_date, $expire_date );
                // save post status after expiration
                $expired_post_status = $user_wpuf_subscription_pack['_expired_post_status'];
                update_post_meta( $post_id, $this->expired_post_status, $expired_post_status );
                // if mail active
                if ( isset( $user_wpuf_subscription_pack['_enable_mail_after_expired'] ) && $user_wpuf_subscription_pack['_enable_mail_after_expired'] === 'on' ) {
                    $post_expiration_message = $user_subscription->get_subscription_exp_msg( $user_wpuf_subscription_pack['pack_id'] );
                    update_post_meta( $post_id, $this->post_expiration_message, $post_expiration_message );
                }
            }
        }

        /**
         * Fires after WPUF free has evaluated the subscription-pack branch of
         * post-expiration, so Pro can write form-driven expiration metadata.
         *
         * @since 4.3.3
         *
         * @param array        $form_settings               Form settings array.
         * @param int          $post_id                     Newly created/updated post ID.
         * @param array|string $user_wpuf_subscription_pack Current user's subscription pack meta, or empty/'Cancel'.
         */
        do_action( 'wpuf_after_post_submit_expiration_settings', $form_settings, $post_id, $user_wpuf_subscription_pack );

        //Handle featured item when edit
        $sub_meta = $user_subscription->handle_featured_item( $post_id, $user_wpuf_subscription_pack );
        $user_subscription->update_meta( $sub_meta );
    }

    public function prepare_mail_body( $content, $user_id, $post_id ) {
        $user = get_user_by( 'id', $user_id );
        $post = get_post( $post_id );

        $post_field_search = [
            '{post_title}',
            '{post_content}',
            '{post_excerpt}',
            '{tags}',
            '{category}',
            '{author}',
            '{author_email}',
            '{author_bio}',
            '{sitename}',
            '{siteurl}',
            '{permalink}',
            '{editlink}',
        ];

        $home_url = sprintf( '<a href="%s">%s</a>', home_url(), home_url() );
        $post_url = sprintf( '<a href="%s">%s</a>', get_permalink( $post_id ), get_permalink( $post_id ) );
        $post_edit_link = sprintf( '<a href="%s">%s</a>', admin_url( 'post.php?action=edit&post=' . $post_id ), admin_url( 'post.php?action=edit&post=' . $post_id ) );

        $post_field_replace = [
            $post->post_title,
            $post->post_content,
            $post->post_excerpt,
            get_the_term_list( $post_id, 'post_tag', '', ', ' ),
            get_the_term_list( $post_id, 'category', '', ', ' ),
            $user->display_name,
            $user->user_email,
            ( $user->description ) ? $user->description : 'not available',
            get_bloginfo( 'name' ),
            $home_url,
            $post_url,
            $post_edit_link,
        ];

        if ( class_exists( 'WooCommerce' ) ) {
            $post_field_search[] = '{product_cat}';
            $post_field_replace[] = get_the_term_list( $post_id, 'product_cat', '', ', ' );
        }

        $content = str_replace( $post_field_search, $post_field_replace, $content );
        // replace line breaks with proper html tags
        $content = str_replace( [ "\r\n", "\n", "\r" ], '<br />', $content );

        // custom fields
        preg_match_all( '/{custom_([\w-]*)\b}/', $content, $matches );
        [ $search, $replace ] = $matches;

        if ( $replace ) {
            foreach ( $replace as $index => $meta_key ) {
                $value      = get_post_meta( $post_id, $meta_key, false );
                $input_type = $this->get_field_input_type( $meta_key );

                if ( isset( $value[0] ) && is_array( $value[0] ) ) {
                    $new_value = implode( '; ', $value[0] );
                } else {
                    $new_value = implode( '; ', $value );
                }

                $original_value = '';
                $meta_val       = '';

                if ( count( $value ) > 1 ) {
                    $is_first = true;

                    foreach ( $value as $val ) {
                        $resolved = $this->maybe_attachment_url( $val, $input_type );

                        if ( $is_first ) {
                            $meta_val = $resolved;
                            $is_first = false;
                        } else {
                            $meta_val = $meta_val . ', ' . $resolved;
                        }

                        $meta_val = $meta_val . ',' . $resolved;
                    }
                    $original_value = $original_value . $meta_val;
                } else {
                    if ( 'address_field' === $meta_key ) {
                        $value     = get_post_meta( $post_id, $meta_key, true );
                        $new_value = implode( ', ', $value );
                    }

                    $original_value = $this->maybe_attachment_url( $new_value, $input_type );
                }

                $content = str_replace( $search[ $index ], $original_value, $content );
            }
        }

        return $content;
    }

    /**
     * Get a form field's input type from its meta key
     *
     * The meta key of a custom field is the field `name` set in the form builder.
     *
     * @since 4.3.9
     *
     * @param string $meta_key Custom field meta key.
     *
     * @return string Input type, or an empty string when the field is unknown.
     */
    private function get_field_input_type( $meta_key ) {
        if ( empty( $this->form_fields ) || ! is_array( $this->form_fields ) ) {
            return '';
        }

        foreach ( $this->form_fields as $field ) {
            if (
                isset( $field['name'], $field['input_type'] )
                && $field['name'] === $meta_key
            ) {
                return $field['input_type'];
            }
        }

        return '';
    }

    /**
     * Resolve a meta value to an attachment URL when the field is an upload field
     *
     * Numeric values of non-upload fields are left untouched — previously any
     * value that happened to match an attachment ID was replaced by its URL.
     *
     * @since 4.3.9
     *
     * @param mixed  $value      Stored meta value.
     * @param string $input_type Field input type, empty when unknown.
     *
     * @return mixed Attachment URL for upload fields, otherwise the value itself.
     */
    private function maybe_attachment_url( $value, $input_type ) {
        $is_upload = in_array( $input_type, [ 'image_upload', 'file_upload' ], true );

        // Field type unknown, fall back to the legacy attachment lookup.
        if ( ! $is_upload && '' === $input_type && get_post_mime_type( (int) $value ) ) {
            $is_upload = true;
        }

        if ( ! $is_upload ) {
            return $value;
        }

        $url = wp_get_attachment_url( $value );

        return $url ? $url : $value;
    }
}
