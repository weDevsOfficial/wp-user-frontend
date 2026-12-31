<?php

namespace WeDevs\Wpuf\Legacy\Frontend;

// Classic UI (ADR 0010): develop's includes/Frontend/Frontend_Form.php (4.3.x) as it was; namespace and class references moved to the legacy copy. Removed with the classic UI.

use WeDevs\Wpuf\Admin\Forms\Form;
use WeDevs\Wpuf\Admin\Subscription;
use WeDevs\Wpuf\Legacy\Frontend\Frontend_Render_Form;
use WeDevs\Wpuf\Legacy\Frontend\FieldableTrait;
use WP_User;

class Frontend_Form extends Frontend_Render_Form {
    use FieldableTrait;

    public static $config_id = '_wpuf_form_id';

    /**
     * Meta key marking a guest submission that is waiting for e-mail verification
     *
     * `yes` while the verification mail is outstanding, `no` once the link has
     * been used. Posts submitted before this marker existed carry no value at all.
     *
     * @since 4.3.12
     *
     * @var string
     */
    public static $guest_verify_id = '_wpuf_guest_email_verify';

    /**
     * Meta key holding the SHA-256 hash of the guest verification link's random token
     *
     * @since WPUF_SINCE
     *
     * @var string
     */
    public static $guest_verify_token_id = '_wpuf_guest_verify_token';

    /**
     * Create the random single-use token for a guest verification link
     *
     * Only its hash is stored; the plain token goes into the e-mailed link. The
     * encrypted p_id / f_id values are not secret enough on their own to prove
     * the visitor received the e-mail.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id the guest submission
     *
     * @return string the token to put in the link
     */
    public static function create_guest_verify_token( $post_id ) {
        $token = bin2hex( random_bytes( 32 ) );

        update_post_meta( $post_id, self::$guest_verify_token_id, hash( 'sha256', $token ) );

        return $token;
    }

    public function __construct() {
        // // guest post hook
        add_action( 'init', [ $this, 'publish_guest_post' ] );
        // notification and other tasks after the guest verified the email
        add_action( 'wpuf_guest_post_email_verified', [ $this, 'send_mail_to_admin_after_guest_mail_verified' ] );

        // Enable post edit link for post authors in frontend
        if ( ! is_admin() ) {
            add_filter( 'user_has_cap', [ $this, 'map_capabilities_for_post_authors' ], 10, 4 );
            add_filter( 'get_edit_post_link', [ $this, 'get_edit_post_link' ], 10, 3 );
        }
    }

    /**
     * Edit post shortcode handler
     *
     * @param array $atts
     *
     * @return false|string
     */
    public function edit_post_shortcode( $atts ) {
        add_filter( 'wpuf_form_fields', [ $this, 'add_field_settings' ] );
        // @codingStandardsIgnoreStart
        extract( shortcode_atts( [ 'id' => 0 ], $atts ) );

        // @codingStandardsIgnoreEnd
        ob_start();

        global $userdata;

        ob_start();

        if ( ! is_user_logged_in() ) {
            echo wp_kses_post( '<div class="wpuf-message">' . __( 'You are not logged in', 'wp-user-frontend' ) . '</div>' ),

            wp_login_form();

            return '';
        }

        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'wpuf_edit' ) ) {
            return '<div class="wpuf-info">' . __( 'Please re-open the post', 'wp-user-frontend' ) . '</div>';
        }

        $post_id = isset( $_GET['pid'] ) ? intval( wp_unslash( $_GET['pid'] ) ) : 0;

        if ( ! $post_id ) {
            return '<div class="wpuf-info">' . __( 'Invalid post', 'wp-user-frontend' ) . '</div>';
        }

        $edit_post_lock      = get_post_meta( $post_id, '_wpuf_lock_editing_post', true );
        $edit_post_lock_time = get_post_meta( $post_id, '_wpuf_lock_user_editing_post_time', true );

        if ( $edit_post_lock === 'yes' ) {
            return '<div class="wpuf-info">' . apply_filters( 'wpuf_edit_post_lock_user_notice', __( 'Your edit access for this post has been locked by an administrator.', 'wp-user-frontend' ) ) . '</div>';
        }

        if ( ! empty( $edit_post_lock_time ) && $edit_post_lock_time < time() ) {
            return '<div class="wpuf-info">' . apply_filters( 'wpuf_edit_post_lock_expire_notice', __( 'Your allocated time for editing this post has been expired.', 'wp-user-frontend' ) ) . '</div>';
        }

        if ( wpuf_get_user()->edit_post_locked() ) {
            if ( wpuf_get_user()->edit_post_lock_reason() ) {
                return '<div class="wpuf-info">' . wpuf_get_user()->edit_post_lock_reason() . '</div>';
            }

            return '<div class="wpuf-info">' . apply_filters( 'wpuf_user_edit_post_lock_notice', __( 'Your post edit access has been locked by an administrator.', 'wp-user-frontend' ) ) . '</div>';
        }

        //is editing enabled?
        if ( wpuf_get_option( 'enable_post_edit', 'wpuf_dashboard', 'yes' ) !== 'yes' ) {
            return '<div class="wpuf-info">' . __( 'Post Editing is disabled', 'wp-user-frontend' ) . '</div>';
        }

        $curpost = get_post( $post_id );

        if ( ! $curpost ) {
            return '<div class="wpuf-info">' . __( 'Invalid post', 'wp-user-frontend' );
        }

        // has permission?
        if ( ! current_user_can( 'delete_others_posts' ) && ( $userdata->ID !== (int) $curpost->post_author ) ) {
            return '<div class="wpuf-info">' . __( 'You are not allowed to edit', 'wp-user-frontend' ) . '</div>';
        }

        $form_id = get_post_meta( $post_id, self::$config_id, true );

        // fallback to default form
        if ( ! $form_id ) {
            $form_id = wpuf_get_option( 'default_post_form', 'wpuf_frontend_posting' );
        }

        if ( ! $form_id ) {
            return '<div class="wpuf-info">' . __( "I don't know how to edit this post, I don't have the form ID", 'wp-user-frontend' ) . '</div>';
        }

        $form = new Form( $form_id );

        // Changed in develop's copy: add-ons may lock fields of the post being edited.
        $this->form_fields = wpuf_edit_form_fields( $form->get_fields(), $curpost->ID, $form_id );
        $this->form_settings = $form->get_settings();

        $disable_pending_edit = wpuf_get_option( 'disable_pending_edit', 'wpuf_dashboard', 'on' );
        $disable_publish_edit = wpuf_get_option( 'disable_publish_edit', 'wpuf_dashboard', 'off' );

        if ( 'pending' === $curpost->post_status && 'on' === $disable_pending_edit ) {
            return '<div class="wpuf-info">' . __( 'You can\'t edit a post while in pending mode.', 'wp-user-frontend' );
        }

        if ( 'publish' === $curpost->post_status && 'off' !== $disable_publish_edit ) {
            return '<div class="wpuf-info">' . __( 'You\'re not allowed to edit this post.', 'wp-user-frontend' );
        }

        $msg = isset( $_GET['msg'] ) ? sanitize_text_field( wp_unslash( $_GET['msg'] ) ) : '';

        if ( $msg === 'post_updated' ) {
            echo wp_kses_post( '<div class="wpuf-success">' );
            echo wp_kses_post( str_replace( '{link}', get_permalink( $post_id ), $this->form_settings['update_message'] ?? '' ) );
            echo wp_kses_post( '</div>' );
        }

        $this->render_form( $form_id, $post_id, $atts, $form );

        $content = ob_get_contents();

        ob_end_clean();

        return $content;
    }

    /**
     * This will embed media to the editor
     */
    public function make_media_embed_code() {
        $nonce = isset( $_GET['nonce'] ) ? sanitize_key( wp_unslash( $_GET['nonce'] ) ) : '';

        if ( isset( $nonce ) && ! wp_verify_nonce( $nonce, 'wpuf-upload-nonce' ) ) {
            exit;
        }

        $content = isset( $_POST['content'] ) ? sanitize_text_field( wp_unslash( $_POST['content'] ) ) : '';
        // Resolve the URL only against the registered oEmbed providers. oEmbed
        // auto discovery performs a server side request to whatever URL is
        // supplied, which would let an unauthenticated caller use this endpoint
        // to reach internal or arbitrary third party hosts, so it is disabled.
        $embed_code = ( ! empty( $content ) && wp_http_validate_url( $content ) )
            ? wp_oembed_get( $content, [ 'discover' => false ] )
            : false;

        if ( $embed_code ) {
            echo esc_html( $embed_code );
        } else {
            echo '';
        }
        exit;
    }

    /**
     * Draft Post
     *
     * Saves or updates a draft post via AJAX. For updates (when post_id is provided),
     * authorization is enforced using WordPress capabilities.
     *
     * - Logged-in users: Verifies post ownership and edit_post capability, or edit_others_posts
     *   capability for posts they don't own
     * - Guest users: Can create new drafts but cannot edit existing drafts (must log in)
     *
     * @since 4.0.0
     * @since 4.2.9 Enhanced authorization with proper capability checks. Removed guest draft editing.
     *
     * @return void
     */
    public function draft_post() {
        check_ajax_referer( 'wpuf_form_add' );
        add_filter( 'wpuf_form_fields', [ $this, 'add_field_settings' ] );

        if ( ! headers_sent() ) {
            header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
        }

        $form_id             = isset( $_POST['form_id'] ) ? intval( wp_unslash( $_POST['form_id'] ) ) : 0;
        $form                = new Form( $form_id );
        $this->form_settings = $form->get_settings();
        // Changed in develop's copy: add-ons may lock fields of the post being edited.
        $this->form_fields   = wpuf_edit_form_fields( $form->get_fields(), isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0, $form_id );
        $pay_per_post        = $form->is_enabled_pay_per_post();

        // Added to develop's copy: only a post form saves drafts.
        if ( 'wpuf_forms' !== get_post_type( $form_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid form.', 'wp-user-frontend' ) ] );
        }

        // Added to develop's copy: a published one; an admin may still test another one.
        if ( 'publish' !== get_post_status( $form_id ) && ! current_user_can( wpuf_admin_role() ) ) {
            wp_send_json_error( [ 'message' => __( 'Your selected form is no longer available.', 'wp-user-frontend' ) ] );
        }

        // Early return: User must be logged in to save drafts
        $current_user_id = get_current_user_id();

        if ( $current_user_id <= 0 ) {
            wp_send_json_error( [ 'message' => __( 'You must be logged in to save drafts.', 'wp-user-frontend' ) ] );
        }

        // Saving a new draft is part of the add-post flow, so it has to pass the same
        // submission gate the renderer applies before it will show the form at all
        // (Frontend_Form::add_post_shortcode()). Without this, a subscription-gated form
        // could be driven through the draft endpoint to create a post that never passed
        // the gate, which submit_post() would then finish.
        //
        // Editing an existing draft is deliberately not re-gated: [wpuf_edit] is not
        // gated either, so re-checking here would stop someone whose pack has since
        // expired from editing content they already own.
        // Added to develop's copy: a post no form made passes the form's rules like a new one and is not
        // tied to the form, or the next submit would pass as an edit (as on submit, wpuf-pro#2075).
        $is_form_post = isset( $_POST['post_id'] ) && (
            'wpuf_forms' === get_post_type( (int) get_post_meta( intval( wp_unslash( $_POST['post_id'] ) ), self::$config_id, true ) )
            || current_user_can( wpuf_admin_role() )
        );

        if ( ! $is_form_post ) {
            // Added to develop's copy: the button shows only with the form's Save Draft setting on.
            if ( ! wpuf_is_checkbox_or_toggle_on( $this->form_settings['draft_post'] ?? '' ) ) {
                wp_send_json_error( [ 'message' => __( 'This form does not save drafts.', 'wp-user-frontend' ) ] );
            }

            // The form's role rule, as for a submission.
            if ( ! empty( $this->form_settings['post_permission'] ) && 'role_base' === $this->form_settings['post_permission'] && ! empty( $this->form_settings['roles'] ) && ! wpuf_user_has_roles( $this->form_settings['roles'] ) ) {
                wp_send_json_error( [ 'message' => __( 'You do not have sufficient permissions to access this form.', 'wp-user-frontend' ) ] );
            }

            [ $user_can_post, $submission_info ] = $form->is_submission_open( $form, $this->form_settings );
            $user_can_post                       = apply_filters( 'wpuf_can_post', $user_can_post, $form_id, $this->form_settings );
            $submission_info                     = apply_filters( 'wpuf_addpost_notice', $submission_info, $form_id, $this->form_settings );

            if ( ! wpuf_is_option_on( $user_can_post ) ) {
                wp_send_json_error(
                    [
                        'message' => ! empty( $submission_info )
                            ? $submission_info
                            : __( 'You are not allowed to submit to this form.', 'wp-user-frontend' ),
                    ]
                );
            }
        }

        [ $post_vars, $taxonomy_vars, $meta_vars ] = $this->get_input_fields( $this->form_fields );

        $entry_fields = $form->prepare_entries();
        $allowed_tags = wp_kses_allowed_html( 'post' );
        $post_content = isset( $_POST['post_content'] ) ? wpuf_strip_shortcodes_fully( wp_kses( wp_unslash( $_POST['post_content'] ), $allowed_tags ) ) : '';
        $postarr = [
            'post_type'    => $this->form_settings['post_type'] ?? '',
            'post_status'  => wpuf_get_draft_post_status( $this->form_settings, $form_id ), // Changed in develop's copy: an expired pack matters only on a form that charges.
            'post_author'  => $current_user_id,
            'post_title'   => isset( $_POST['post_title'] ) ? wpuf_strip_shortcodes_fully( sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) ) : '',
            'post_content' => $post_content,
            'post_excerpt' => isset( $_POST['post_excerpt'] ) ? wpuf_strip_shortcodes_fully( wp_kses( wp_unslash( $_POST['post_excerpt'] ), $allowed_tags ) ) : '',
        ];

        // A draft is stored with wp_insert_post() just like a submission, so it has to
        // pass the same protected-shortcode check submit_post() applies, over the same
        // fields. Without it the draft endpoint stores a shortcode the submission
        // endpoint rejects.
        $protected_shortcode = wpuf_find_protected_shortcode_in_submission( $this->form_fields );

        if ( ! empty( $protected_shortcode ) ) {
            wp_send_json_error(
                [
                    /* translators: %s: the protected shortcode name */
                    'message' => sprintf( __( 'Using %s as shortcode is restricted', 'wp-user-frontend' ), $protected_shortcode ),
                ]
            );
        }

        // Changed in develop's copy: only through a Category field this user is shown, with the terms it
        // offers (as on submit); otherwise the post keeps its own.
        $draft_post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
        $category      = wpuf_submitted_category_ids( $this->form_fields, wp_unslash( $_POST ), $draft_post_id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in the function.

        if ( null === $category && $draft_post_id ) {
            $category = wp_get_post_categories( $draft_post_id );
        }

        if ( $category && ! is_wp_error( $category ) ) {
            $postarr['post_category'] = $category;
        }

        // set default post category if it's not been set yet and if post type supports
        if ( ! isset( $postarr['post_category'] ) && isset( $this->form_settings['default_cat'] ) && is_object_in_taxonomy( $this->form_settings['post_type'], 'category' ) ) {
            if ( is_array( $this->form_settings['default_cat'] ) ) {
                $postarr['post_category'] = $this->form_settings['default_cat'];
            } else {
                $postarr['post_category'] = [ $this->form_settings['default_cat'] ];
            }
        }

        // Added to develop's copy: tags only through the form's own Tags field, when this user is shown it.
        $form_names = array_column( wpuf_shown_form_fields( $this->form_fields ), 'name' );

        if ( isset( $_POST['tags'] ) && is_string( $_POST['tags'] ) && in_array( 'tags', $form_names, true ) ) {
            $postarr['tags_input'] = explode( ',', sanitize_text_field( wp_unslash( $_POST['tags'] ) ) );
        }

        if ( isset( $_POST['post_id'] ) ) {
            $update_post_id = intval( wp_unslash( $_POST['post_id'] ) );

            // Verify the post exists and user has permission to edit
            $can_edit = wpuf_user_can_edit_post( $update_post_id );

            if ( is_wp_error( $can_edit ) ) {
                wp_send_json_error( [ 'message' => $can_edit->get_error_message() ] );
            }

            $existing_post = get_post( $update_post_id );

            // Added to develop's copy: a post is drafted with the form that made it and keeps its post type
            // (another form would bring its own post type); an admin may still move a post.
            $post_form_id = (int) get_post_meta( $update_post_id, self::$config_id, true );

            if ( $post_form_id && $post_form_id !== $form_id && 'wpuf_forms' === get_post_type( $post_form_id ) && ! current_user_can( wpuf_admin_role() ) ) {
                wp_send_json_error( [ 'message' => __( 'Invalid form.', 'wp-user-frontend' ) ] );
            }

            $postarr['post_type'] = $existing_post->post_type;

            $is_update                 = true;
            $postarr['ID']             = $update_post_id;
            $postarr['post_author']    = (int) $existing_post->post_author; // Preserve original author
            $postarr['comment_status'] = 'open';

            // Changed in develop's copy (owner 2026-12-11): Save Draft on a post that is already
            // live keeps its status and comment setting instead of unpublishing it.
            if ( ! in_array( $existing_post->post_status, [ 'draft', 'auto-draft' ], true ) ) {
                $postarr['post_status']    = $existing_post->post_status;
                $postarr['comment_status'] = $existing_post->comment_status;
            }

            // Added to develop's copy: a live post whose form sends edits to review goes there from Save
            // Draft too; one that stays live has to pass the form's checks like any edit.
            if ( in_array( $existing_post->post_status, [ 'publish', 'future' ], true ) ) {
                $edit_status = $this->form_settings['edit_post_status'] ?? '';

                if ( in_array( $edit_status, [ 'pending', 'draft', 'private' ], true ) ) {
                    $postarr['post_status'] = $edit_status;
                } else {
                    $error = ( new \WeDevs\Wpuf\Frontend\Forms\Submission_Validator() )->validate( $this->form_fields, wp_unslash( $_POST ), $form_id, [ 'post_id' => $update_post_id ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- values only compared, never stored.

                    if ( '' !== $error ) {
                        wp_send_json_error( [ 'message' => $error ] );
                    }
                }
            }
        }

        // Added to develop's copy: only the columns the form has a field for, sent as text; on an existing post the others keep their value.
        foreach ( [ 'post_title', 'post_content', 'post_excerpt' ] as $column ) {
            if ( ! in_array( $column, $form_names, true ) || ! isset( $_POST[ $column ] ) || ! is_string( $_POST[ $column ] ) ) {
                $postarr[ $column ] = isset( $existing_post ) ? $existing_post->{$column} : '';
            }
        }

        $postarr = $this->adjust_thumbnail_id( $postarr );

        // wp_insert_post() expects slashed data; slashing keeps the stored text identical to the checked text.
        $post_id = wp_insert_post( wp_slash( $postarr ) );

        // add post revision when post edit from the frontend
        wpuf_frontend_post_revision( $post_id, $this->form_settings );

        if ( $post_id ) {
            self::update_post_meta( $meta_vars, $post_id );

            // set the post form_id for later usage
            if ( $is_form_post || ! isset( $_POST['post_id'] ) ) {
                update_post_meta( $post_id, self::$config_id, $form_id );
            }

            // Mark the draft as still awaiting submission. submit_post() reads this to tell
            // a draft being finished (which must pass the submission gate) apart from an
            // edit of a post that was already submitted (which must not be re-gated), so
            // that it never has to trust a client-supplied "is this new" field. Posts that
            // predate this meta simply have no flag and are treated as edits, as before.
            // Only a newly created draft is flagged: Save Draft on an existing post (for
            // example from the edit page) keeps it an edit, and a draft that is already
            // flagged keeps its flag until it is submitted.
            if ( ! isset( $_POST['post_id'] ) ) {
                update_post_meta( $post_id, '_wpuf_draft_pending', 1 );
            }

            // save post formats if have any
            if ( isset( $this->form_settings['post_format'] ) && $this->form_settings['post_format'] !== '0' ) {
                if ( post_type_supports( $this->form_settings['post_type'] ?? '', 'post-formats' ) ) {
                    set_post_format( $post_id, $this->form_settings['post_format'] );
                }
            }

            if ( ! empty( $taxonomy_vars ) ) {
                $this->set_custom_taxonomy( $post_id, $taxonomy_vars );
            } else {
                $this->set_default_taxonomy( $post_id );
            }
        }

        do_action( 'wpuf_draft_post_after_insert', $post_id, $form_id, $this->form_settings, $this->form_fields );

        wpuf_clear_buffer();

        $response = [
            'post_id'        => $post_id,
            'action'         => isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '',
            'date'           => current_time( 'mysql' ),
            'post_author'    => $current_user_id,
            'comment_status' => get_option( 'default_comment_status' ),
            'url'            => add_query_arg( 'preview', 'true', get_permalink( $post_id ) ),
            'message'        => __( 'Post Saved', 'wp-user-frontend' ),
        ];

        echo wp_json_encode( $response );

        exit;
    }

    /**
     * Add post shortcode handler
     *
     * @param array $atts
     * @return string
    */

    public function add_post_shortcode( $atts ) {
        add_filter( 'wpuf_form_fields', [ $this, 'add_field_settings' ] );

        // @codingStandardsIgnoreStart
        extract( shortcode_atts( [ 'id' => 0 ], $atts ) );

        // @codingStandardsIgnoreEnd
        ob_start();
        $form                         = new Form( $id );
        $this->form_fields            = $form->get_fields();
        $this->form_settings          = $form->get_settings();
        $this->generate_auth_link(); // Translate tag %login% %registration% to login registartion url
        [ $user_can_post, $info ]     = $form->is_submission_open( $form, $this->form_settings );
        $info                         = apply_filters( 'wpuf_addpost_notice', $info, $id, $this->form_settings );
        $user_can_post                = apply_filters( 'wpuf_can_post', $user_can_post, $id, $this->form_settings );

        // Enqueue FontAwesome for field icons
        wp_enqueue_style( 'wpuf-font-awesome' );

        if ( $user_can_post === 'yes' ) {
            $this->render_form( $id, null, $atts, $form );
        } else {
            echo wp_kses_post( Simple_Login::detect_login_message( '<div class="wpuf-info">' . $info . '</div>' ) );
        }
        $content = ob_get_contents();
        ob_end_clean();

        return $content;
    }

    /**
     * Hook to publish verified guest post with payment
     *
     * @since 2.5.8
     */
    public function publish_guest_post() {
        // Email-verification flow: link is sent to guest's inbox; payload is validated
        // via wpuf_decryption() and post-author check below — no form nonce applies.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $post_msg = isset( $_GET['post_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['post_msg'] ) ) : '';
        $pid      = isset( $_GET['p_id'] ) ? sanitize_text_field( wp_unslash( $_GET['p_id'] ) ) : '';
        $fid      = isset( $_GET['f_id'] ) ? sanitize_text_field( wp_unslash( $_GET['f_id'] ) ) : '';
        $token    = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( $post_msg !== 'verified' ) {
            return;
        }

        $response       = [];
        $post_id        = wpuf_decryption( $pid );
        $form_id        = wpuf_decryption( $fid );

        $post = get_post( $post_id );

        if ( ! $post ) {
            wp_die( esc_html__( 'Invalid post.', 'wp-user-frontend' ) );
        }

        $current_status   = get_post_status( $post_id );
        $allowed_statuses = [ 'draft', 'pending', 'auto-draft' ];

        if ( ! in_array( $current_status, $allowed_statuses, true ) ) {
            wp_die( esc_html__( 'This post has already been published.', 'wp-user-frontend' ) );
        }

        // p_id and f_id are encrypted independently with the same primitive and
        // are never bound to each other. Replaying the post-id token as f_id makes
        // the charging decision run against a non-form object, whose empty settings
        // read as uncharged and publish the post for free. Trust only the form id
        // the post itself was submitted through, and refuse a f_id that does not
        // match it, so the paywall is always evaluated against the real form.
        $real_form_id = absint( get_post_meta( $post_id, self::$config_id, true ) );
        $form_id      = absint( $form_id );

        if ( ! $real_form_id || get_post_type( $real_form_id ) !== 'wpuf_forms' ) {
            wp_die( esc_html__( 'Invalid post.', 'wp-user-frontend' ) );
        }

        if ( $form_id !== $real_form_id ) {
            wp_die( esc_html__( 'This post cannot be published via email verification.', 'wp-user-frontend' ) );
        }

        $form_settings = wpuf_get_form_settings( $real_form_id );

        // This replaces a `post_author !== 0` gate that could never match a real
        // submission: the guest path always stores a real author (the auto-created
        // guest user, or the default post owner when guest details are off), so
        // every legitimate verification link died here. What actually has to hold
        // is that the post came from a guest form that asks for e-mail
        // verification, and that it is still waiting for that verification.
        $is_guest_verify_form = ! empty( $form_settings['post_permission'] )
            && 'guest_post' === $form_settings['post_permission']
            && ! empty( $form_settings['guest_email_verify'] )
            && wpuf_is_checkbox_or_toggle_on( $form_settings['guest_email_verify'] );

        if ( ! $is_guest_verify_form ) {
            wp_die( esc_html__( 'This post cannot be published via email verification.', 'wp-user-frontend' ) );
        }

        // `no` means the link was already used; an empty value means the post
        // predates the marker, where the form check above is the only gate.
        if ( 'no' === get_post_meta( $post_id, self::$guest_verify_id, true ) ) {
            wp_die( esc_html__( 'This post has already been published.', 'wp-user-frontend' ) );
        }

        // The link must carry the random token stored for this post. Links sent
        // before the token existed are refused: they can not prove the visitor
        // received the e-mail.
        $stored_token = (string) get_post_meta( $post_id, self::$guest_verify_token_id, true );

        if ( '' === $token || '' === $stored_token || ! hash_equals( $stored_token, hash( 'sha256', $token ) ) ) {
            wp_die( esc_html__( 'This verification link is invalid or has expired. Please contact the site administrator.', 'wp-user-frontend' ) );
        }

        $payment_status = new Subscription();
        $form           = new Form( $real_form_id );
        $pay_per_post   = $form->is_enabled_pay_per_post();
        $force_pack     = $form->is_enabled_force_pack();

        if ( $form->is_charging_enabled() && $pay_per_post ) {
            if ( ( $payment_status->get_payment_status( $post_id ) ) === 'pending' ) {
                $response['show_message'] = true;
                $response['redirect_to']  = add_query_arg(
                    [
                        'action'  => 'wpuf_pay',
                        'type'    => 'post',
                        'post_id' => $post_id,
                    ],
                    get_permalink( wpuf_get_option( 'payment_page', 'wpuf_payment' ) )
                );

                wp_safe_redirect( $response['redirect_to'] );
                wpuf_clear_buffer();
                wp_send_json_error( $response );
            }

            // Already paid: use the token up, so the same link can not fire the
            // verified hook again. While payment is pending the link stays usable
            // to reach the payment page.
            if ( ! delete_post_meta( $post_id, self::$guest_verify_token_id, $stored_token ) ) {
                wp_die( esc_html__( 'This post has already been published.', 'wp-user-frontend' ) );
            }

            update_post_meta( $post_id, self::$guest_verify_id, 'no' );
        } else {
            /**
             * Whether a verified guest post still waits for a payment the form's own
             * charging does not cover (Pro pricing fields). Such a post goes to the
             * payment page, as a pay-per-post one, and the link stays usable until it is paid.
             *
             * @since WPUF_SINCE
             *
             * @param bool $awaits  Whether the post waits for payment.
             * @param int  $post_id Post id.
             * @param int  $form_id Form id.
             */
            if ( apply_filters( 'wpuf_guest_post_awaits_payment', false, $post_id, $real_form_id ) ) { // Added to develop's copy: no publish before payment.
                wp_safe_redirect(
                    add_query_arg(
                        [
                            'action'  => 'wpuf_pay',
                            'type'    => 'post',
                            'post_id' => $post_id,
                        ],
                        get_permalink( wpuf_get_option( 'payment_page', 'wpuf_payment' ) )
                    )
                );
                exit;
            }

            $p_status = get_post_status( $post_id );

            // Use the token up before publishing, so two requests with the same link
            // can not both get through.
            if ( ! delete_post_meta( $post_id, self::$guest_verify_token_id, $stored_token ) ) {
                wp_die( esc_html__( 'This post has already been published.', 'wp-user-frontend' ) );
            }

            if ( $p_status ) {
                wp_update_post(
                    [
                        'ID'          => $post_id,
                        'post_status' => isset( $form_settings['post_status'] ) ? $form_settings['post_status'] : 'publish',
                    ]
                );

                update_post_meta( $post_id, self::$guest_verify_id, 'no' );

                echo wp_kses_post( "<div class='wpuf-success' style='text-align:center'>" . __( 'Email successfully verified. Please Login.', 'wp-user-frontend' ) . '</div>' );
            }
        }

        do_action( 'wpuf_guest_post_email_verified', $post_id );
    }

    /**
     * Enable edit post link for post authors
     *
     * @since 3.4.0
     * @since 4.3.6 Support all post types created via WPUF forms.
     *
     * @param array   $allcaps
     * @param array   $caps
     * @param array   $args
     * @param WP_User $wp_user
     *
     * @return array
     */
    public function map_capabilities_for_post_authors( $allcaps, $caps, $args, $wp_user ) {
        if (
            empty( $args )
            || count( $args ) < 3
            || empty( $caps )
            || 'edit_post' !== $args[0]
            || isset( $allcaps[ $caps[0] ] )
        ) {
            return $allcaps;
        }

        // Front-end pages and WPUF's own wpuf/v1 routes only: a core REST request
        // (/wp/v2 and the like) must not let the author edit the post past the form.
        $rest_route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? ltrim( (string) $GLOBALS['wp']->query_vars['rest_route'], '/' ) : '';

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST && 0 !== strpos( $rest_route, 'wpuf/' ) ) {
            return $allcaps;
        }

        $post_id = absint( $args[2] );
        $post    = get_post( $post_id );

        if ( empty( $post ) || empty( $post->post_type ) ) {
            return $allcaps;
        }

        // Only grant cap for posts genuinely created via a WPUF form.
        // Excludes arbitrary CPTs (page, product, etc.) and admin-created content.
        $wpuf_form_id = absint( get_post_meta( $post_id, '_wpuf_form_id', true ) );

        if ( empty( $wpuf_form_id ) ) {
            return $allcaps;
        }

        if (
            ! wpuf_validate_boolean( wpuf_get_option( 'enable_post_edit', 'wpuf_dashboard', 'yes' ) )
            || ! $this->get_frontend_post_edit_link( $post_id )
            || absint( $post->post_author ) !== absint( $wp_user->ID )
        ) {
            return $allcaps;
        }

        $allcaps['edit_published_posts'] = 1;

        return $allcaps;
    }

    /**
     * Filter hook for edit post link
     *
     * @since 3.4.0
     *
     * @param string $url
     * @param int    $post_id
     *
     * @return string
    */
    public function get_edit_post_link( $url, $post_id ) {
        // Role checks (not capabilities): only swap WP admin edit link for the WPUF
        // frontend edit link when the user is a custom role (e.g. subscriber) that
        // still has edit_post — standard core roles keep the admin edit link.
        // phpcs:disable WordPress.WP.Capabilities.RoleFound
        if (
            current_user_can( 'edit_post', $post_id )
            && ! current_user_can( 'administrator' )
            && ! current_user_can( 'editor' )
            && ! current_user_can( 'author' )
            && ! current_user_can( 'contributor' )
        ) {
            // phpcs:enable WordPress.WP.Capabilities.RoleFound
            $post    = get_post( $post_id );
            $form_id = get_post_meta( $post_id, '_wpuf_form_id', true );

            if ( absint( $post->post_author ) === get_current_user_id() && $form_id ) {
                return $this->get_frontend_post_edit_link( $post_id );
            }
        }

        return $url;
    }

    /**
     * Get post edit link
     *
     * @since 3.4.0
     *
     * @param int $post_id
     *
     * @return string
     */
    public function get_frontend_post_edit_link( $post_id ) {
        $edit_page = absint( wpuf_get_option( 'edit_page_id', 'wpuf_frontend_posting' ) );

        if ( ! $edit_page ) {
            return '';
        }

        $url           = add_query_arg( [ 'pid' => $post_id ], get_permalink( $edit_page ) );
        $edit_page_url = apply_filters( 'wpuf_edit_post_link', $url );

        return wp_nonce_url( $edit_page_url, 'wpuf_edit' );
    }

    /**
     * Generate login registartion link for unauth message
     */
    private function generate_auth_link() {
        if ( ! is_user_logged_in() && ! empty( $this->form_settings['post_permission'] ) && 'guest_post' === $this->form_settings['post_permission'] ) {
            $login        = wpuf()->frontend->simple_login->get_login_url();
            $register     = wpuf()->frontend->simple_login->get_registration_url();
            $replace      = [ "<a href='" . $login . "'>Login</a>", "<a href='" . $register . "'>Register</a>" ];
            $placeholders = [ '{login}', '{register}' ];

            $this->form_settings['message_restrict'] = str_replace( $placeholders, $replace, $this->form_settings['message_restrict'] ?? '' );
        }
    }

    /**
     * Send a notification mail after a guest verified his/her email
     *
     * @since WPUF
     *
     * @return void
     */
    public function send_mail_to_admin_after_guest_mail_verified( $post_id = 0 ) {
        // Email-verification flow: link is sent to guest's inbox; payload is validated
        // via wpuf_decryption() before use — no form nonce applies.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $post_id = absint( $post_id );

        if ( ! $post_id ) {
            $post_id = ! empty( $_GET['p_id'] ) ? absint( wpuf_decryption( sanitize_text_field( wp_unslash( $_GET['p_id'] ) ) ) ) : 0;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( ! $post_id || ! get_post( $post_id ) ) {
            return;
        }

        // The f_id query argument used to be trusted here. `empty( $form->data )`
        // does not reject an ordinary post id, so any post passed as f_id built a
        // Form around a non-form object whose settings are a string, and indexing
        // that string fatals on PHP 8. Bind to the post's own form, exactly as
        // publish_guest_post() does, instead of reading the parameter.
        $form_id = absint( get_post_meta( $post_id, self::$config_id, true ) );

        if ( ! $form_id || 'wpuf_forms' !== get_post_type( $form_id ) ) {
            return;
        }

        $form = new Form( $form_id );

        if ( empty( $form->data ) ) {
            return;
        }

        $this->form_fields   = $form->get_fields();
        $this->form_settings = $form->get_settings();

        if ( ! is_array( $this->form_settings ) || empty( $this->form_settings['notification'] )
            || ! is_array( $this->form_settings['notification'] ) ) {
            return;
        }

        $notification = $this->form_settings['notification'];
        $author_id    = get_post_field( 'post_author', $post_id );

        $is_email_varified = get_user_meta( $author_id, 'wpuf_guest_email_verified', true );

        // if user email already verified, no need to check again.
        // It will prevent mail flooding by clicking on the same link
        if ( $is_email_varified ) {
            return;
        }

        $mail_body = $this->prepare_mail_body( isset( $notification['new_body'] ) ? $notification['new_body'] : '', $author_id, $post_id );
        // Validate & sanitise recipient addresses before sending
        $to_raw      = $this->prepare_mail_body( isset( $notification['new_to'] ) ? $notification['new_to'] : '', $author_id, $post_id );
        $to          = implode(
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
        $subject     = $this->prepare_mail_body( isset( $notification['new_subject'] ) ? $notification['new_subject'] : '', $author_id, $post_id );
        $subject     = wp_strip_all_tags( $subject );
        $mail_body   = get_formatted_mail_body( $mail_body, $subject );
        $headers     = [ 'Content-Type: text/html; charset=UTF-8' ];

        // update the information for future to check if the email is already verified
        update_user_meta( $author_id, 'wpuf_guest_email_verified', 1 );
        if ( ! empty( $to ) ) {
            wp_mail( $to, wp_specialchars_decode( $subject, ENT_QUOTES ), $mail_body, $headers ); // Decode only for the plain-text header; the HTML template keeps the encoded subject.
        }
    }

    /**
     * Prepare the mail body
     *
     * @param $content
     * @param $user_id
     * @param $post_id
     *
     * @return array|string|string[]
     */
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

        // Changed in develop's copy (wpuf-pro#2092): all values are collected from the admin's text and filled in once, at the end:
        // placeholders a visitor typed into the post stay text.
        $placeholders = array_combine( $post_field_search, $post_field_replace ) + wpuf_notification_placeholder_values( $content, $user_id, $post_id );

        // custom fields
        preg_match_all( '/{custom_([\w-]*)\b}/', $content, $matches );
        [ $search, $replace ] = $matches;

        if ( $replace ) {
            foreach ( array_unique( $replace ) as $index => $meta_key ) {
                $value = get_post_meta( $post_id, $meta_key, false );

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
                        if ( $is_first ) {
                            if ( get_post_mime_type( (int) $val ) ) {
                                $meta_val = wp_get_attachment_url( $val );
                            } else {
                                $meta_val = $val;
                            }
                            $is_first = false;
                        } elseif ( get_post_mime_type( (int) $val ) ) {
                                $meta_val = $meta_val . ', ' . wp_get_attachment_url( $val );
						} else {
							$meta_val = $meta_val . ', ' . $val;
                        }

                        if ( get_post_mime_type( (int) $val ) ) {
                            $meta_val = $meta_val . ',' . wp_get_attachment_url( $val );
                        } else {
                            $meta_val = $meta_val . ',' . $val;
                        }
                    }
                    $original_value = $original_value . $meta_val;
                } else {
                    if ( 'address_field' === $meta_key ) {
                        $value     = get_post_meta( $post_id, $meta_key, true );
                        $new_value = implode( ', ', $value );
                    }

                    if ( get_post_mime_type( (int) $new_value ) ) {
                        $original_value = wp_get_attachment_url( $new_value );
                    } else {
                        $original_value = $new_value;
                    }
                }

                $placeholders += [ $search[ $index ] => $original_value ];
            }
        }

        return strtr( $content, $placeholders );
    }
}
