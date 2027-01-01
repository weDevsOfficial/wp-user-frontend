<?php
/**
 * Save progress service
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Forms;

use WeDevs\Wpuf\Admin\Ui_Switch;
use WeDevs\Wpuf\Platform\Models\PartialEntry;
use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * Half-filled post and registration forms (wpuf-pro#2057), new UI only.
 *
 * A form with "Save progress" on keeps the visitor's values while they fill
 * it in, restores them when they come back and forgets them once the form is
 * sent. Logged-in visitors are keyed by user id; guests by a random cookie
 * token that is stored only as an HMAC bound to the form, so nobody can read
 * someone else's progress. Only this form's own fields are kept; passwords,
 * captchas, hidden fields and anything that is not a field never are.
 *
 * @since WPUF_SINCE
 */
class Progress_Service {

    const COOKIE = 'wpuf_progress';

    /**
     * Templates never stored: secrets and one-time answers (passwords,
     * captchas), consent that must be given again (signature, terms), payment
     * and price fields, admin-set or generated values (hidden, QR code) and
     * blocks without a value.
     */
    const SKIP = [
        'password',
        'signature_field',
        'price',
        'price_field',
        'pricing_checkbox',
        'pricing_dropdown',
        'pricing_multiselect',
        'pricing_radio',
        'cart_total',
        'qr_code',
        'recaptcha',
        'cloudflare_turnstile',
        'really_simple_captcha',
        'math_captcha',
        'custom_hidden_field',
        'hidden_field',
        'custom_html',
        'section_break',
        'step_start',
        'shortcode',
        'action_hook',
        'toc',
    ];

    /** Largest stored set of values (bytes of JSON). */
    const MAX_BYTES = 65536;

    /** Longest stored string. */
    const MAX_STRING = 20000;

    /**
     * Whether a form has "Save progress" on (new UI, post or registration form).
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return bool
     */
    public function enabled( $form_id ) {
        $form = get_post( (int) $form_id );

        if ( ! $form || ! in_array( $form->post_type, [ 'wpuf_forms', 'wpuf_profile' ], true ) || 'publish' !== $form->post_status ) {
            return false;
        }

        if ( Ui_Switch::is_classic_site() ) {
            return false;
        }

        $settings = wpuf_get_form_settings( $form->ID );

        return self::is_on( isset( $settings['save_progress'] ) ? $settings['save_progress'] : '' );
    }

    /**
     * Whether the current visitor may use the form at all: the same rule as
     * filling it in. A post form takes guests only with guest posting on and
     * logged-in users only in its roles; a registration form is open to all.
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return true|\WP_Error
     */
    public function can_access( $form_id ) {
        if ( 'wpuf_forms' !== get_post_type( (int) $form_id ) ) {
            return true;
        }

        $settings   = wpuf_get_form_settings( (int) $form_id );
        $permission = isset( $settings['post_permission'] ) ? $settings['post_permission'] : '';

        if ( ! is_user_logged_in() ) {
            return 'guest_post' === $permission ? true : new \WP_Error( 'wpuf_rest_unauthorized', __( 'You must be logged in.', 'wp-user-frontend' ), [ 'status' => 401 ] );
        }

        if ( 'role_base' === $permission && ! empty( $settings['roles'] ) && ! wpuf_user_has_roles( (array) $settings['roles'] ) ) {
            return new \WP_Error( 'wpuf_rest_forbidden', __( 'You are not allowed to use this form.', 'wp-user-frontend' ), [ 'status' => 403 ] );
        }

        return true;
    }

    /**
     * Whether this save would start a new entry for a guest (no entry yet).
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return bool
     */
    public function is_new_guest_entry( $form_id ) {
        return ! is_user_logged_in() && null === $this->entry( $form_id );
    }

    /**
     * How many days a form keeps progress (1-90, default 7).
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return int
     */
    public function days( $form_id ) {
        $settings = wpuf_get_form_settings( (int) $form_id );
        $days     = isset( $settings['save_progress_days'] ) ? absint( $settings['save_progress_days'] ) : 0;

        return $days ? min( 90, $days ) : 7;
    }

    /**
     * The form builder settings: "Save progress" and its keep time.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public static function setting_fields() {
        return [
            'save_progress'      => [
                'label'     => __( 'Save progress', 'wp-user-frontend' ),
                'type'      => 'toggle',
                'help_text' => __( 'Keep what a visitor typed when they leave before sending the form, and fill it in again when they come back (new design only). Passwords and captchas are never kept.', 'wp-user-frontend' ),
            ],
            'save_progress_days' => [
                'label'     => __( 'Keep unfinished forms for (days)', 'wp-user-frontend' ),
                'type'      => 'number',
                'default'   => 7,
                'min'       => 1,
                'max'       => 90,
                'help_text' => __( 'Unfinished forms are deleted after this many days (1 to 90).', 'wp-user-frontend' ),
            ],
        ];
    }

    /**
     * Registration forms (Pro's builder): the same two settings in a section of their own.
     *
     * @since WPUF_SINCE
     *
     * @param array $advanced Advanced settings tab
     *
     * @return array
     */
    public function registration_settings( $advanced ) {
        if ( is_array( $advanced ) && isset( $advanced['section'] ) && is_array( $advanced['section'] ) ) {
            $advanced['section']['save_progress'] = [
                'label'  => __( 'Save Progress', 'wp-user-frontend' ),
                'desc'   => __( 'Keep a half-filled registration and fill it in again when the visitor comes back.', 'wp-user-frontend' ),
                'fields' => self::setting_fields(),
            ];
        }

        return $advanced;
    }

    /**
     * A toggle value the React builder or the classic builder stored.
     *
     * @since WPUF_SINCE
     *
     * @param mixed $value Stored value
     *
     * @return bool
     */
    public static function is_on( $value ) {
        return in_array( $value, [ true, 1, '1', 'true', 'on', 'yes' ], true );
    }

    /**
     * The visitor's saved progress of a form, values filtered for restoring.
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return array|null `values`, `step`, `saved` (GMT) or null
     */
    public function restore( $form_id ) {
        $entry = $this->entry( $form_id );

        if ( ! $entry ) {
            return null;
        }

        if ( $entry->expires() && $entry->expires() < time() ) {
            Stores::partials()->delete( $entry->get_id() );

            return null;
        }

        $values = $this->restorable( $form_id, $entry->values() );

        return [
            'values'      => $values,
            'attachments' => $this->attachment_facts( $form_id, $values ),
            'step'        => $entry->step(),
            'saved'       => $entry->updated(),
        ];
    }

    /**
     * Save the visitor's progress.
     *
     * @since WPUF_SINCE
     *
     * @param int   $form_id Form id
     * @param array $values  Posted values by field name
     * @param int   $step    Step index
     *
     * @return true|\WP_Error
     */
    public function save( $form_id, array $values, $step = 0 ) {
        $clean = $this->sanitize( $form_id, $values );

        if ( strlen( (string) wp_json_encode( $clean ) ) > self::MAX_BYTES ) {
            return new \WP_Error( 'wpuf_progress_too_big', __( 'There is too much to save. Your progress was not saved.', 'wp-user-frontend' ), [ 'status' => 413 ] );
        }

        $user_id = get_current_user_id();
        $token   = $user_id ? '' : $this->guest_token( $form_id, true );
        $saved   = Stores::partials()->save( $form_id, $user_id, $token, $clean, max( 0, (int) $step ), time() + $this->days( $form_id ) * DAY_IN_SECONDS );

        return $saved ? true : new \WP_Error( 'wpuf_progress_failed', __( 'Your progress could not be saved.', 'wp-user-frontend' ), [ 'status' => 500 ] );
    }

    /**
     * Forget the visitor's progress of a form (sent, saved as a draft, or "Start over").
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return void
     */
    public function clear( $form_id ) {
        $user_id = get_current_user_id();
        $token   = $this->guest_token( $form_id, false );

        // Both: a registration can log the new user in before its hooks run, while the entry is the guest's.
        foreach ( [ $user_id ? Stores::partials()->find( (int) $form_id, $user_id, '' ) : null, '' !== $token ? Stores::partials()->find( (int) $form_id, 0, $token ) : null ] as $entry ) {
            if ( $entry ) {
                Stores::partials()->delete( $entry->get_id() );
            }
        }
    }

    /**
     * The visitor's entry: by user id, or by the guest cookie token.
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return PartialEntry|null
     */
    protected function entry( $form_id ) {
        $user_id = get_current_user_id();
        $token   = $user_id ? '' : $this->guest_token( $form_id, false );

        if ( ! $user_id && '' === $token ) {
            return null;
        }

        return Stores::partials()->find( (int) $form_id, $user_id, $token );
    }

    /**
     * The HMAC of the guest's cookie token for one form ('' without a cookie).
     * With $create a missing cookie is set first.
     *
     * @since WPUF_SINCE
     *
     * @param int  $form_id Form id
     * @param bool $create  Set the cookie when missing
     *
     * @return string
     */
    protected function guest_token( $form_id, $create ) {
        $raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

        if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $raw ) ) {
            $raw = '';
        }

        if ( '' === $raw && $create ) {
            $raw = wp_generate_password( 32, false );

            if ( ! headers_sent() ) {
                setcookie(
                    self::COOKIE,
                    $raw,
                    [
                        'expires'  => time() + 90 * DAY_IN_SECONDS,
                        'path'     => COOKIEPATH ? COOKIEPATH : '/',
                        'domain'   => COOKIE_DOMAIN,
                        'secure'   => is_ssl(),
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]
                );
            }

            $_COOKIE[ self::COOKIE ] = $raw;
        }

        return '' === $raw ? '' : hash_hmac( 'sha256', $raw . '|' . (int) $form_id, wp_salt( 'auth' ) );
    }

    /**
     * The form's storable fields by name (flattened from columns and repeats).
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return array<string, array> Field settings by name
     */
    protected function storable_fields( $form_id ) {
        $fields = [];
        $walk   = function ( $items ) use ( &$walk, &$fields ) {
            foreach ( (array) $items as $field ) {
                if ( ! is_array( $field ) ) {
                    continue;
                }

                if ( isset( $field['template'], $field['name'] ) && '' !== (string) $field['name'] && ! in_array( $field['template'], self::SKIP, true ) ) {
                    $fields[ (string) $field['name'] ] = $field;
                }

                // Column fields keep their inner fields per column.
                if ( isset( $field['inner_fields'] ) ) {
                    foreach ( (array) $field['inner_fields'] as $column ) {
                        $walk( $column );
                    }
                }
            }
        };

        $walk( wpuf_get_form_fields( (int) $form_id ) );

        return $fields;
    }

    /**
     * Keep only this form's storable fields, scalar values (or lists / maps of
     * them), strings through wp_kses_post and capped; upload fields as ids.
     *
     * @since WPUF_SINCE
     *
     * @param int   $form_id Form id
     * @param array $values  Posted values
     *
     * @return array
     */
    public function sanitize( $form_id, array $values ) {
        $fields = $this->storable_fields( $form_id );
        $clean  = [];

        foreach ( $values as $name => $value ) {
            $name = (string) $name;

            if ( ! isset( $fields[ $name ] ) ) {
                continue;
            }

            if ( in_array( $fields[ $name ]['template'], Submission_Validator::UPLOADS, true ) ) {
                $clean[ $name ] = array_values( array_filter( array_map( 'absint', (array) $value ) ) );
                continue;
            }

            $kept = $this->clean_value( $value, 0 );

            if ( null !== $kept ) {
                $clean[ $name ] = $kept;
            }
        }

        return $clean;
    }

    /**
     * One value: a string, number or bool, or an array of them (three levels:
     * the entries of a repeat, their fields, and a phone or ticked choices).
     *
     * @param mixed $value Value
     * @param int   $depth Nesting depth
     *
     * @return mixed|null Null when not storable
     */
    private function clean_value( $value, $depth ) {
        if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
            return $value;
        }

        if ( is_string( $value ) ) {
            return wp_kses_post( mb_substr( $value, 0, self::MAX_STRING ) );
        }

        if ( is_array( $value ) && $depth < 3 ) {
            $out = [];

            foreach ( $value as $key => $item ) {
                $kept = $this->clean_value( $item, $depth + 1 );

                if ( null !== $kept ) {
                    // Not sanitize_key(): a field name keeps its capital letters.
                    $out[ is_int( $key ) ? $key : sanitize_text_field( $key ) ] = $kept;
                }
            }

            return $out;
        }

        return null;
    }

    /**
     * Values to hand back to the visitor: fields still on the form, upload
     * ids only for attachments this visitor may still use.
     *
     * @since WPUF_SINCE
     *
     * @param int   $form_id Form id
     * @param array $values  Stored values
     *
     * @return array
     */
    protected function restorable( $form_id, array $values ) {
        $fields = $this->storable_fields( $form_id );
        $out    = [];

        foreach ( $values as $name => $value ) {
            if ( ! isset( $fields[ $name ] ) ) {
                continue;
            }

            if ( in_array( $fields[ $name ]['template'], Submission_Validator::UPLOADS, true ) ) {
                $value = array_values( array_filter( (array) $value, [ $this, 'can_use_attachment' ] ) );
            }

            $out[ $name ] = $value;
        }

        return $out;
    }

    /**
     * What the upload fields show for restored files (by field name): id, url, thumbnail, title.
     *
     * @since WPUF_SINCE
     *
     * @param int   $form_id Form id
     * @param array $values  Restored values
     *
     * @return array
     */
    protected function attachment_facts( $form_id, array $values ) {
        $fields = $this->storable_fields( $form_id );
        $out    = [];

        foreach ( $values as $name => $ids ) {
            if ( ! isset( $fields[ $name ] ) || ! in_array( $fields[ $name ]['template'], Submission_Validator::UPLOADS, true ) ) {
                continue;
            }

            foreach ( (array) $ids as $id ) {
                $thumb          = wp_get_attachment_image_src( (int) $id, 'thumbnail' );
                $out[ $name ][] = [
                    'id'    => (int) $id,
                    'url'   => (string) wp_get_attachment_url( (int) $id ),
                    'thumb' => $thumb ? $thumb[0] : '',
                    'title' => wp_strip_all_tags( get_the_title( (int) $id ) ),
                ];
            }
        }

        return $out;
    }

    /**
     * The visitor's own attachment: a user's upload, or a guest's upload bound
     * to their upload cookie (the rule the submit checks again).
     *
     * @since WPUF_SINCE
     *
     * @param int $attachment_id Attachment id
     *
     * @return bool
     */
    public function can_use_attachment( $attachment_id ) {
        $attachment = get_post( absint( $attachment_id ) );

        if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
            return false;
        }

        if ( is_user_logged_in() ) {
            return get_current_user_id() === (int) $attachment->post_author;
        }

        $stored = (string) get_post_meta( $attachment->ID, '_wpuf_guest_token', true );
        $cookie = isset( $_COOKIE['wpuf_guest_upload'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wpuf_guest_upload'] ) ) : '';

        return 0 === (int) $attachment->post_author && '' !== $stored && '' !== $cookie && hash_equals( $stored, $cookie );
    }

    /**
     * A page of a form's partial entries for the admin list: who, when, the
     * step and the values with their field labels (as text).
     *
     * @since WPUF_SINCE
     *
     * @param int    $form_id  Form id
     * @param int    $page     Page
     * @param int    $per_page Per page
     * @param string $visitor  all|user|guest
     * @param string $search   Search text
     *
     * @return array `items`, `total`, `counts`
     */
    public function admin_list( $form_id, $page = 1, $per_page = 20, $visitor = 'all', $search = '' ) {
        $fields = $this->storable_fields( $form_id );
        $found  = Stores::partials()->for_form(
            $form_id,
            $page,
            $per_page,
            [
                'visitor' => $visitor,
                'search'  => $search,
            ]
        );
        $items  = [];

        foreach ( $found['items'] as $entry ) {
            $user   = $entry->user_id() ? get_userdata( $entry->user_id() ) : null;
            $values = [];

            foreach ( $entry->values() as $name => $value ) {
                if ( ! isset( $fields[ $name ] ) ) {
                    continue;
                }

                $text = $this->as_text( $value, $fields[ $name ]['template'] );

                // Only fields the visitor filled in (an empty box is not progress).
                if ( '' === trim( $text ) ) {
                    continue;
                }

                $values[] = [
                    'label' => wp_strip_all_tags( isset( $fields[ $name ]['label'] ) && '' !== $fields[ $name ]['label'] ? $fields[ $name ]['label'] : $name ),
                    'value' => $text,
                ];
            }

            $items[] = [
                'id'      => $entry->get_id(),
                'user'    => $user ? [
                    'id'    => $user->ID,
                    'name'  => $user->display_name,
                    'email' => $user->user_email,
                ] : null,
                'step'    => $entry->step(),
                'updated' => $entry->updated(),
                'expires' => $entry->expires() ? gmdate( 'Y-m-d H:i:s', $entry->expires() ) : '',
                'values'  => $values,
            ];
        }

        return [
            'items'  => $items,
            'total'  => $found['total'],
            'counts' => $found['counts'],
        ];
    }

    /**
     * A stored value as plain text for the admin list.
     *
     * @param mixed  $value    Value
     * @param string $template Field template
     *
     * @return string
     */
    private function as_text( $value, $template ) {
        if ( in_array( $template, Submission_Validator::UPLOADS, true ) ) {
            if ( ! count( (array) $value ) ) {
                return '';
            }

            /* translators: %d: number of files */
            return sprintf( _n( '%d file', '%d files', count( (array) $value ), 'wp-user-frontend' ), count( (array) $value ) );
        }

        if ( is_array( $value ) ) {
            $parts = [];

            array_walk_recursive(
                $value,
                function ( $item ) use ( &$parts ) {
                    if ( '' !== (string) $item ) {
                        $parts[] = (string) $item;
                    }
                }
            );

            $value = implode( ', ', $parts );
        }

        return wp_strip_all_tags( (string) $value );
    }

    /**
     * Delete one partial entry of a form (admin).
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id  Form id
     * @param int $entry_id Entry id
     *
     * @return bool
     */
    public function delete_entry( $form_id, $entry_id ) {
        $entry = Stores::partials()->get( $entry_id );

        return $entry && $entry->form_id() === (int) $form_id ? Stores::partials()->delete( $entry_id ) : false;
    }

    /**
     * Hooks: forget progress once the form is sent or saved as a draft, the
     * daily cleanup, and a deleted form's entries.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'init', [ \WeDevs\Wpuf\Platform\Stores\PartialEntryStore::class, 'register_type' ] );

        // ( $post_id, $form_id, ... ): a sent post, a saved draft (the draft post replaces it).
        add_action( 'wpuf_add_post_after_insert', [ $this, 'clear_after_post' ], 20, 2 );
        add_action( 'wpuf_draft_post_after_insert', [ $this, 'clear_after_post' ], 20, 2 );
        // ( $user_id, $form_id, ... ): priority 20, Mail_Subscribe_Gate moves callbacks at 9 / 11.
        add_action( 'wpuf_after_register', [ $this, 'clear_after_register' ], 20, 2 );

        add_action( 'wpuf_progress_cleanup', [ $this, 'cleanup' ] );
        add_filter( 'wpuf_registration_form_builder_setting_advanced', [ $this, 'registration_settings' ] );
        add_action( 'deleted_post', [ $this, 'form_deleted' ], 10, 2 );
    }

    /**
     * A post was sent or saved as a draft.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     * @param int $form_id Form id
     *
     * @return void
     */
    public function clear_after_post( $post_id, $form_id ) {
        $this->clear( (int) $form_id );
    }

    /**
     * A user registered.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id New user id
     * @param int $form_id Form id
     *
     * @return void
     */
    public function clear_after_register( $user_id, $form_id ) {
        // The request is still the guest's: their cookie names the entry.
        $this->clear( (int) $form_id );
    }

    /**
     * Daily: delete expired progress.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function cleanup() {
        Stores::partials()->delete_expired( time(), 500 );
    }

    /**
     * A form was deleted: its partial entries go too.
     *
     * @since WPUF_SINCE
     *
     * @param int           $post_id Deleted post id
     * @param \WP_Post|null $post    Deleted post
     *
     * @return void
     */
    public function form_deleted( $post_id, $post = null ) {
        if ( $post && in_array( $post->post_type, [ 'wpuf_forms', 'wpuf_profile' ], true ) ) {
            Stores::partials()->delete_for_form( (int) $post_id );
        }
    }
}
