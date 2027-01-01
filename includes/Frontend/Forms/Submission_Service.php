<?php
/**
 * Post form submissions as a service: create, update and draft without dying
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Forms;

use WeDevs\Wpuf\Admin\Forms\Form;
use WeDevs\Wpuf\Platform\Http\Submission_Context;
use WeDevs\Wpuf\Platform\Stores\Stores;
use WeDevs\Wpuf\Traits\FieldableTrait;
use WP_Error;

/**
 * The REST controller and the admin-ajax action share this service, so every
 * validation, every `wpuf_add_post_*` / `wpuf_edit_post_*` hook and every
 * redirect rule runs once, in one place, for both transports.
 *
 * The legacy submit handler, the field classes and the submit hooks read the
 * posted values from `$_POST`: every call runs through Submission_Context,
 * which builds that request from the service input and restores it after.
 *
 * @since WPUF_SINCE
 */
class Submission_Service {

    use FieldableTrait;

    /**
     * Settings of the form being handled (the trait reads them).
     *
     * @var array
     */
    public $form_settings = [];

    /**
     * Fields of the form being handled (the trait reads them).
     *
     * @var array
     */
    private $form_fields = [];

    /**
     * The legacy submit handler.
     *
     * @var Post_Form_Handler
     */
    private $ajax;

    /**
     * @since WPUF_SINCE
     *
     * @param Post_Form_Handler $ajax The legacy submit handler
     */
    public function __construct( Post_Form_Handler $ajax ) {
        $this->ajax = $ajax;
    }

    /**
     * Create or update a post from a form submission.
     *
     * Input keys are the form's field names plus `form_id`, `page_id`,
     * `post_id` (update), `wpuf_form_status`, `delete_attachments`, and the
     * `wpuf_form_add` nonce as `_wpnonce` (a form post) or `wpuf_nonce` (REST).
     *
     * @since WPUF_SINCE
     *
     * @param array $input   Submission input, unslashed
     * @param bool  $slashed True when $input already carries PHP's slashes ($_POST itself)
     *
     * @return array|WP_Error The AJAX success payload (`redirect_to`, `show_message`, `message`, ...) or the error
     */
    public function submit( array $input, $slashed = false ) {
        // Listeners of the submit hooks check the action the classic form posted.
        $input['action'] = 'wpuf_submit_post';

        return Submission_Context::run(
            $input,
            function () {
                return $this->ajax->submit_post();
            },
            [ 'slashed' => $slashed ]
        );
    }

    /**
     * Save a draft (the "Save Draft" button) for a logged-in user.
     *
     * @since WPUF_SINCE
     *
     * @param array $input   Submission input, unslashed
     * @param bool  $slashed True when $input already carries PHP's slashes
     *
     * @return array|WP_Error `post_id`, `url`, `message`, ... or the error
     */
    public function draft( array $input, $slashed = false ) {
        $input['action'] = 'wpuf_draft_post';
        $values          = $slashed ? wp_unslash( $input ) : $input;

        return Submission_Context::run(
            $input,
            function () use ( $values ) {
                return $this->save_draft( $values );
            },
            [ 'slashed' => $slashed ]
        );
    }

    /**
     * The draft handler (the body of the old `Frontend_Form::draft_post()`,
     * returning instead of answering). Its own values come from $input; the
     * field values go through the field classes (get_input_fields()), which
     * read the request Submission_Context built.
     *
     * @since WPUF_SINCE
     *
     * @param array $input Submission input, unslashed
     *
     * @return array|WP_Error
     */
    private function save_draft( array $input ) {
        add_filter( 'wpuf_form_fields', [ $this, 'add_field_settings' ] );

        $form_id             = isset( $input['form_id'] ) ? intval( $input['form_id'] ) : 0;
        $form                = new Form( $form_id );
        $this->form_settings = $form->get_settings();
        $this->form_fields   = wpuf_edit_form_fields( $form->get_fields(), isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0, $form_id );
        $current_user_id     = get_current_user_id();

        if ( ! $form_id || 'wpuf_forms' !== get_post_type( $form_id ) ) {
            return new WP_Error( 'wpuf_draft_invalid_form', __( 'Invalid form.', 'wp-user-frontend' ), [ 'status' => 404 ] );
        }

        if ( $current_user_id <= 0 ) {
            return new WP_Error( 'wpuf_draft_login', __( 'You must be logged in to save drafts.', 'wp-user-frontend' ), [ 'status' => 401 ] );
        }

        // A post no form made is not this form's entry: it passes the form's rules like a new
        // one, and is not tied to the form, or the next submit would pass as an edit and skip
        // the pack, the entry limit and the captcha (as on submit, wpuf-pro#2075).
        $is_form_post = isset( $input['post_id'] ) && (
            'wpuf_forms' === get_post_type( Stores::submissions()->form_id( intval( $input['post_id'] ) ) )
            || current_user_can( wpuf_admin_role() )
        );

        if ( ! $is_form_post ) {
            // The button shows only with the form's Save Draft setting on.
            if ( ! wpuf_is_checkbox_or_toggle_on( $this->form_settings['draft_post'] ?? '' ) ) {
                return new WP_Error( 'wpuf_draft_off', __( 'This form does not save drafts.', 'wp-user-frontend' ), [ 'status' => 403 ] );
            }

            // The form's role rule, as for a submission (Frontend_Form::may_post()).
            if ( ! empty( $this->form_settings['post_permission'] ) && 'role_base' === $this->form_settings['post_permission'] && ! empty( $this->form_settings['roles'] ) && ! wpuf_user_has_roles( $this->form_settings['roles'] ) ) {
                return new WP_Error( 'wpuf_draft_role', __( 'You do not have sufficient permissions to access this form.', 'wp-user-frontend' ), [ 'status' => 403 ] );
            }

            [ $user_can_post, $submission_info ] = $form->is_submission_open( $form, $this->form_settings );
            $user_can_post                       = apply_filters( 'wpuf_can_post', $user_can_post, $form_id, $this->form_settings );
            $submission_info                     = apply_filters( 'wpuf_addpost_notice', $submission_info, $form_id, $this->form_settings );

            if ( ! wpuf_is_option_on( $user_can_post ) ) {
                return new WP_Error(
                    'wpuf_draft_closed',
                    ! empty( $submission_info ) ? $submission_info : __( 'You are not allowed to submit to this form.', 'wp-user-frontend' ),
                    [ 'status' => 403 ]
                );
            }
        }

        [ $post_vars, $taxonomy_vars, $meta_vars ] = $this->get_input_fields( $this->form_fields );

        $allowed_tags = wp_kses_allowed_html( 'post' );
        $post_content = isset( $input['post_content'] ) ? wpuf_strip_shortcodes_fully( wp_kses( $input['post_content'], $allowed_tags ) ) : '';

        $postarr = [
            'post_type'    => $this->form_settings['post_type'],
            'post_status'  => wpuf_get_draft_post_status( $this->form_settings, $form_id ),
            'post_author'  => $current_user_id,
            'post_title'   => isset( $input['post_title'] ) ? wpuf_strip_shortcodes_fully( sanitize_text_field( $input['post_title'] ) ) : '',
            'post_content' => $post_content,
            'post_excerpt' => isset( $input['post_excerpt'] ) ? wpuf_strip_shortcodes_fully( wp_kses( $input['post_excerpt'], $allowed_tags ) ) : '',
        ];

        // A draft is stored with wp_insert_post() just like a submission, so it has to
        // pass the same protected-shortcode check the submit handler applies, over the
        // same fields (Submission_Context put them in $_POST for this call).
        $protected_shortcode = wpuf_find_protected_shortcode_in_submission( $this->form_fields );

        if ( ! empty( $protected_shortcode ) ) {
            return new WP_Error(
                'wpuf_draft_protected_shortcode',
                /* translators: %s: the protected shortcode name */
                sprintf( __( 'Using %s as shortcode is restricted', 'wp-user-frontend' ), $protected_shortcode ),
                [ 'status' => 400 ]
            );
        }

        // As on submit: only through a Category field this user is shown, with the terms it offers;
        // otherwise the post keeps its own.
        $category = wpuf_submitted_category_ids( $this->form_fields, $input, isset( $input['post_id'] ) ? intval( $input['post_id'] ) : 0 );

        if ( null === $category && isset( $input['post_id'] ) ) {
            $category = wp_get_post_categories( intval( $input['post_id'] ) );
        }

        if ( $category && ! is_wp_error( $category ) ) {
            $postarr['post_category'] = $category;
        }

        if ( ! isset( $postarr['post_category'] ) && isset( $this->form_settings['default_cat'] ) && is_object_in_taxonomy( $this->form_settings['post_type'], 'category' ) ) {
            $postarr['post_category'] = is_array( $this->form_settings['default_cat'] ) ? $this->form_settings['default_cat'] : [ $this->form_settings['default_cat'] ];
        }

        // Tags only through the form's own Tags field, when this user is shown it.
        $form_names = array_column( wpuf_shown_form_fields( $this->form_fields ), 'name' );

        if ( isset( $input['tags'] ) && is_string( $input['tags'] ) && in_array( 'tags', $form_names, true ) ) {
            $postarr['tags_input'] = explode( ',', sanitize_text_field( $input['tags'] ) );
        }

        if ( isset( $input['post_id'] ) ) {
            $update_post_id = intval( $input['post_id'] );
            $can_edit       = wpuf_user_can_edit_post( $update_post_id );

            if ( is_wp_error( $can_edit ) ) {
                $can_edit->add_data( [ 'status' => 403 ] );

                return $can_edit;
            }

            // As on submit: a post is drafted with the form that made it (another form would
            // bring its own post type and payment rules). An admin may still move a post.
            $post_form_id = Stores::submissions()->form_id( $update_post_id );

            if ( $post_form_id && $post_form_id !== $form_id && 'wpuf_forms' === get_post_type( $post_form_id ) && ! current_user_can( wpuf_admin_role() ) ) {
                return new WP_Error( 'wpuf_draft_invalid_form', __( 'Invalid form.', 'wp-user-frontend' ), [ 'status' => 403 ] );
            }

            $existing_post             = get_post( $update_post_id );
            $postarr['ID']             = $update_post_id;
            $postarr['post_type']      = $existing_post->post_type;
            $postarr['post_author']    = (int) $existing_post->post_author;
            $postarr['comment_status'] = 'open';

            // Save Draft on the edit page of a post that is already live (or pending, scheduled,
            // private) saves the changes and keeps its status and comment setting (owner
            // 2026-12-11): it used to unpublish the post and open its comments.
            if ( ! in_array( $existing_post->post_status, [ 'draft', 'auto-draft' ], true ) ) {
                $postarr['post_status']    = $existing_post->post_status;
                $postarr['comment_status'] = $existing_post->comment_status;
            }

            // A live post whose form sends edits to review goes there from Save Draft too; one that
            // stays live has to pass the form's checks like any edit.
            if ( in_array( $existing_post->post_status, [ 'publish', 'future' ], true ) ) {
                $edit_status = $this->form_settings['edit_post_status'] ?? '';

                if ( in_array( $edit_status, [ 'pending', 'draft', 'private' ], true ) ) {
                    $postarr['post_status'] = $edit_status;
                } else {
                    $error = ( new Submission_Validator() )->validate( $this->form_fields, $input, $form_id, [ 'post_id' => $update_post_id ] );

                    if ( '' !== $error ) {
                        return new WP_Error( 'wpuf_draft_invalid', $error, [ 'status' => 400 ] );
                    }
                }
            }
        }

        // Only the columns the form has a field for, sent as text; on an existing post the others keep their value.

        foreach ( [ 'post_title', 'post_content', 'post_excerpt' ] as $column ) {
            if ( ! in_array( $column, $form_names, true ) || ! isset( $input[ $column ] ) || ! is_string( $input[ $column ] ) ) {
                $postarr[ $column ] = isset( $existing_post ) ? $existing_post->{$column} : '';
            }
        }

        $postarr = $this->without_read_only_columns( $this->adjust_thumbnail_id( $postarr ) );
        // Slashed in the store, as wp_insert_post() expects: the stored text stays identical to the checked text.
        $post_id = Stores::submissions()->save_post( $postarr );

        wpuf_frontend_post_revision( $post_id, $this->form_settings );

        if ( $post_id ) {
            self::update_post_meta( $meta_vars, $post_id );

            if ( $is_form_post || ! isset( $input['post_id'] ) ) {
                Stores::submissions()->set_form_id( $post_id, $form_id );
            }

            // Only a newly created draft is flagged: Save Draft on an existing post keeps it an edit,
            // and a draft that is already flagged keeps its flag until it is submitted.
            if ( ! isset( $input['post_id'] ) ) {
                Stores::submissions()->set_draft_pending( $post_id );
            }

            if ( isset( $this->form_settings['post_format'] ) && '0' !== $this->form_settings['post_format'] && post_type_supports( $this->form_settings['post_type'], 'post-formats' ) ) {
                set_post_format( $post_id, $this->form_settings['post_format'] );
            }

            if ( ! empty( $taxonomy_vars ) ) {
                $this->set_custom_taxonomy( $post_id, $taxonomy_vars );
            } else {
                $this->set_default_taxonomy( $post_id );
            }
        }

        do_action( 'wpuf_draft_post_after_insert', $post_id, $form_id, $this->form_settings, $this->form_fields );

        $action = isset( $input['action'] ) ? sanitize_text_field( $input['action'] ) : '';

        return [
            'post_id'        => $post_id,
            'action'         => $action,
            'date'           => current_time( 'mysql' ),
            'post_author'    => $current_user_id,
            'comment_status' => Stores::settings()->wp_option( 'default_comment_status' ),
            'url'            => add_query_arg( 'preview', 'true', get_permalink( $post_id ) ),
            'message'        => __( 'Post Saved', 'wp-user-frontend' ),
        ];
    }
}
