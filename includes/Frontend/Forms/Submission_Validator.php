<?php
/**
 * Server-side checks of a form submission
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Forms;

use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * The checks the browser makes before a submit (required fields, e-mail,
 * URL, number), made again on the server so a request that skips the form
 * (a scripted POST to the submissions route or admin-ajax) cannot store an
 * empty required field or a malformed value.
 *
 * Only fields the visitor certainly saw are checked: a field with
 * conditional logic may have been hidden, and passive fields (HTML, section
 * breaks, captchas, hidden inputs) have nothing to check.
 *
 * @since WPUF_SINCE
 */
class Submission_Validator {

    /**
     * Templates with nothing a visitor fills in.
     */
    const PASSIVE = [
        'custom_html',
        'section_break',
        'step_start',
        'recaptcha',
        'cloudflare_turnstile',
        'really_simple_captcha',
        'math_captcha',
        'custom_hidden_field',
        'action_hook',
        'shortcode',
        'qr_code',
        'embed',
        'password',
        'user_avatar',
    ];

    /**
     * Store price meta the product templates save (WooCommerce, EDD). A
     * negative price takes money off other cart lines, so these are checked
     * whatever the field settings, conditions or visibility say.
     */
    const PRICES = [ '_regular_price', '_sale_price', 'edd_price' ];

    /**
     * Templates whose "- Select -" choice posts -1 (the React form's SELECT_TEMPLATES,
     * plus Pro's pricing dropdown). In any other field -1 is a typed value.
     */
    const SELECTS = [ 'dropdown_field', 'multiple_select', 'taxonomy', 'country_list_field', 'time_field', 'gender_field', 'pricing_dropdown', 'qr_code' ];

    /**
     * Templates whose input posts one text value, never a list.
     */
    const SCALARS = [
        'radio_field',
        'dropdown_field',
        'post_title',
        'post_content',
        'post_excerpt',
        'text_field',
        'textarea_field',
        'email_address',
        'website_url',
        'numeric_text_field',
        'user_login',
        'user_email',
        'first_name',
        'last_name',
        'nickname',
        'display_name',
        'user_url',
        'user_bio',
        'price_field',
        'pricing_radio',
        'pricing_dropdown',
    ];

    /**
     * Templates that post attachment ids under `wpuf_files[ name ]`.
     */
    const UPLOADS = [ 'image_upload', 'file_upload', 'featured_image', 'profile_photo', 'cover_photo', 'avatar' ];

    /**
     * Templates whose value must be one of the field's options.
     */
    const CHOICES = [ 'dropdown_field', 'radio_field', 'checkbox_field', 'multiple_select', 'pricing_radio', 'pricing_dropdown', 'pricing_checkbox', 'pricing_multiselect' ];

    /**
     * The post or user being edited (`post_id` / `user_id`), for the values already stored.
     *
     * @var array
     */
    private $entry = [];

    /**
     * The first problem with the posted values, '' when there is none.
     *
     * @since WPUF_SINCE
     *
     * @param array $fields  Form fields (settings arrays, as Form::get_fields())
     * @param array $posted  The posted values (unslashed)
     * @param int   $form_id Form id: the fields go through `wpuf_render_fields` as on screen
     * @param array $entry   On edit, `[ 'post_id' => id ]` or `[ 'user_id' => id ]`: a value
     *                       already stored there is never refused (an option removed later).
     *
     * @return string Error message
     */
    public function validate( array $fields, array $posted, $form_id = 0, array $entry = [] ) {
        $this->entry = $entry;

        // The request's shape first: uploads come as a list of ids per field. Any other shape
        // failed the save after the post or user was already written (limits, mails, approval skipped).
        if ( isset( $posted['wpuf_files'] ) && ( ! is_array( $posted['wpuf_files'] ) || array_filter(
            $posted['wpuf_files'],
            function ( $ids ) {
                return ! is_array( $ids ) || array_filter( $ids, 'is_array' );
            }
        ) ) ) {
            return __( 'The uploaded files could not be read. Please reload the page and try again.', 'wp-user-frontend' );
        }

        // WordPress keeps a website address to 100 characters: a longer one failed the user's
        // update after the account was made (its approval and verification steps skipped).
        if ( isset( $posted['user_url'] ) && is_string( $posted['user_url'] ) && mb_strlen( esc_url_raw( $posted['user_url'] ) ) > 100 ) {
            return __( 'The website address is too long.', 'wp-user-frontend' );
        }

        if ( $form_id ) {
            /** This filter is documented in includes/Admin/Forms/Field_Manager.php */
            $fields = (array) apply_filters( 'wpuf_render_fields', $fields, $form_id );
        }

        foreach ( $this->flatten( $fields ) as $field ) {
            // A field the visitor was not shown (field visibility) cannot be filled in.
            if ( ! $this->is_shown( $field ) ) {
                continue;
            }

            $error = $this->check_field( $field, $posted );

            if ( '' !== $error ) {
                return $error;
            }
        }

        foreach ( self::PRICES as $name ) {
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
     * The fields with column children in line.
     *
     * @param array $fields Fields
     *
     * @return array
     */
    private function flatten( array $fields ) {
        $list      = [];
        $cond_step = false;

        foreach ( $fields as $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }

            // A Step Start with conditional logic may skip its whole step (Pro): its
            // fields, up to the next Step Start, are checked like conditional fields.
            if ( isset( $field['template'] ) && 'step_start' === $field['template'] ) {
                $cond_step = $this->is_conditional( $field );
            } elseif ( $cond_step ) {
                $field['wpuf_cond'] = [ 'condition_status' => 'yes' ];
            }

            if ( isset( $field['template'] ) && 'column_field' === $field['template'] && ! empty( $field['inner_fields'] ) && is_array( $field['inner_fields'] ) ) {
                // A column hidden from this visitor: its fields are not saved either.
                if ( ! $this->is_shown( $field ) ) {
                    continue;
                }

                foreach ( $field['inner_fields'] as $column ) {
                    foreach ( $this->flatten( (array) $column ) as $inner ) {
                        // A column with its own condition may hide its fields: they are checked like conditional fields.
                        if ( $this->is_conditional( $field ) ) {
                            $inner['wpuf_cond'] = [ 'condition_status' => 'yes' ];
                        }

                        $list[] = $inner;
                    }
                }

                continue;
            }

            $list[] = $field;
        }

        return $list;
    }

    /**
     * One field's problem, '' when there is none.
     *
     * @param array $field  Field settings
     * @param array $posted Posted values
     *
     * @return string
     */
    private function check_field( array $field, array $posted ) {
        $name     = isset( $field['name'] ) ? (string) $field['name'] : '';
        $template = isset( $field['template'] ) ? (string) $field['template'] : '';
        $type     = isset( $field['input_type'] ) ? (string) $field['input_type'] : '';

        // A read-only field posts nothing (its input is disabled) and keeps its stored value.
        if ( '' === $name || in_array( $template, self::PASSIVE, true ) || 'hidden' === $type || self::is_read_only( $field ) ) {
            return '';
        }

        // A field shown by conditional logic may be left out (it was hidden), but what it posts
        // is still checked for its options and shape (a value typed before it was hidden is not refused).
        $conditional = $this->is_conditional( $field );
        $required    = ! $conditional && $this->is_required( $field );

        // Without an API key the map does not load, so nobody could fill it in.
        if ( 'google_map' === $template && ! Stores::settings()->get( 'wpuf_general', 'gmap_api_key' ) ) {
            $required = false;
        }

        $label = isset( $field['label'] ) && '' !== trim( wp_strip_all_tags( (string) $field['label'] ) ) ? trim( wp_strip_all_tags( (string) $field['label'] ) ) : $name;

        if ( in_array( $template, self::UPLOADS, true ) ) {
            $files = isset( $posted['wpuf_files'][ $name ] ) ? array_filter( array_map( 'absint', (array) $posted['wpuf_files'][ $name ] ) ) : [];
            $max   = isset( $field['count'] ) ? absint( $field['count'] ) : 0;

            if ( $max > 0 && count( $files ) > $max ) {
                /* translators: %d: number of files */
                return sprintf( __( 'You can upload at most %d files.', 'wp-user-frontend' ), $max );
            }

            // An image picked from the Media Library skipped the upload checks: type and size are checked here.
            if ( 'image_upload' === $template && isset( $field['media_library'] ) && wpuf_is_checkbox_or_toggle_on( $field['media_library'] ) ) {
                $limit_error = $this->check_picked_images( $files, $field, $label );

                if ( '' !== $limit_error ) {
                    return $limit_error;
                }
            }

            return $required && ! $files ? $this->required_message( $label ) : '';
        }

        $value = array_key_exists( $name, $posted ) ? $posted[ $name ] : null;

        if ( 'repeat_field' === $template && ! $conditional && ! empty( $field['inner_fields'] ) && is_array( $field['inner_fields'] ) ) {
            $error = $this->check_rows( $field['inner_fields'], $value );

            if ( '' !== $error ) {
                return $error;
            }
        }

        // Pro's address: each of its parts is required on its own, as in the browser.
        if ( 'address_field' === $template ) {
            return ! $conditional && $this->misses_address_part( $field, $value ) ? $this->required_message( $label ) : '';
        }

        // Pro's signature posts the drawing as an SVG string; anything else is no signature.
        if ( 'signature_field' === $template ) {
            return $required && ( ! is_string( $value ) || ! preg_match( '/^\s*<svg/i', $value ) ) ? $this->required_message( $label ) : '';
        }

        if ( $this->is_empty( $value, $template ) ) {
            return $required ? $this->required_message( $label ) : '';
        }

        // A taxonomy list takes only the terms the field offers (its Include / Exclude / Child of
        // setting): a posted id outside it filed the post under a term the form hides.
        // Text input fields keep typing names (4.x behaviour).
        if ( 'taxonomy' === $template && ( ! isset( $field['type'] ) || 'text' !== $field['type'] ) && ! $this->may_store_terms( $field, $this->term_ids( $field, $value, $this->entry['post_id'] ?? 0 ), $this->entry['post_id'] ?? 0 ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Choose one of the options in %s.', 'wp-user-frontend' ), $label );
        }

        if ( in_array( $template, self::CHOICES, true ) && ! $this->is_option( $field, $value ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Choose one of the options in %s.', 'wp-user-frontend' ), $label );
        }

        if ( is_array( $value ) ) {
            // The form posts one value here; a list would be stored as nothing.
            return in_array( $template, self::SCALARS, true ) || in_array( $type, [ 'email', 'url', 'numeric_text' ], true ) ? $this->invalid_message( $label ) : '';
        }

        if ( $conditional ) {
            return '';
        }

        $limit_error = $this->check_limit( $field, (string) $value, $label );

        if ( '' !== $limit_error ) {
            return $limit_error;
        }

        $value = trim( (string) $value );

        if ( ( 'email' === $type || 'user_email' === $template ) && ! is_email( $value ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Enter a valid email address in %s.', 'wp-user-frontend' ), $label );
        }

        // An address without http(s):// ("notaurl") was stored as "http://notaurl".
        if ( ( 'url' === $type || in_array( $template, [ 'website_url', 'user_url' ], true ) ) && ( ! preg_match( '#^https?://#i', $value ) || ! $this->is_url( $value ) ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Enter a web address starting with http:// or https:// in %s.', 'wp-user-frontend' ), $label );
        }

        // A text field with a minimum is a number too: the WooCommerce template's price fields.
        $has_min = isset( $field['min_value_field'] ) && is_numeric( $field['min_value_field'] );

        if ( 'numeric_text_field' === $template || 'numeric_text' === $type || ( 'text_field' === $template && $has_min ) ) {
            return $this->check_number( $field, $value, $label );
        }

        return '';
    }

    /**
     * The first required field an entry of a Repeat Field leaves empty. The form always shows
     * one entry, so none at all counts as one empty entry. Uploads and the parts of an address
     * are not stored in an entry, a map or signature has its own script: not checked here.
     * What the save drops (no entry 0, a list where one text belongs) is empty.
     *
     * @since WPUF_SINCE
     *
     * @param array $inner_fields Fields of an entry
     * @param mixed $rows         Posted entries
     *
     * @return string Error message, '' when nothing is missing
     */
    private function check_rows( array $inner_fields, $rows ) {
        $rows = is_array( $rows ) && isset( $rows[0] ) && is_array( $rows[0] ) ? $rows : [ [] ];
        $skip = array_merge( self::PASSIVE, self::UPLOADS, [ 'address_field', 'signature_field', 'google_map' ] );

        foreach ( $rows as $row ) {
            foreach ( $inner_fields as $inner ) {
                $template = is_array( $inner ) && isset( $inner['template'] ) ? (string) $inner['template'] : '';

                if ( '' === $template || empty( $inner['name'] ) || in_array( $template, $skip, true ) || 'hidden' === ( $inner['input_type'] ?? '' ) ) {
                    continue;
                }

                if ( ! $this->is_required( $inner ) || $this->is_conditional( $inner ) || self::is_read_only( $inner ) || ! $this->is_shown( $inner ) ) {
                    continue;
                }

                $value = is_array( $row ) ? ( $row[ $inner['name'] ] ?? null ) : null;
                $value = is_array( $value ) && ! in_array( $template, [ 'checkbox_field', 'multiple_select' ], true ) ? null : $value;

                if ( $this->is_empty( $value, $template ) ) {
                    $label = trim( wp_strip_all_tags( (string) ( $inner['label'] ?? '' ) ) );

                    return $this->required_message( '' !== $label ? $label : $inner['name'] );
                }
            }
        }

        return '';
    }

    /**
     * Whether a text is a web address. filter_var() knows ASCII only: letters of other
     * languages after the domain are encoded first, as a browser sends them.
     *
     * @since WPUF_SINCE
     *
     * @param string $value Posted address
     *
     * @return bool
     */
    private function is_url( $value ) {
        $url = preg_replace_callback(
            '/[^\x00-\x7F]+/',
            function ( $letters ) {
                return rawurlencode( $letters[0] );
            },
            esc_url_raw( $value )
        );

        return false !== filter_var( $url, FILTER_VALIDATE_URL );
    }

    /**
     * The Image Upload field's Media Library picks: each one must be an image
     * within the field's size limit (`max_size` in kB, 0 = none). An image
     * already attached to the post being edited is never refused.
     *
     * @since WPUF_SINCE
     *
     * @param array  $ids   Posted attachment ids
     * @param array  $field Field settings
     * @param string $label Field label
     *
     * @return string Error message, '' when every image is fine
     */
    private function check_picked_images( array $ids, array $field, $label ) {
        $max_size = isset( $field['max_size'] ) ? absint( $field['max_size'] ) : 0;
        $post_id  = isset( $this->entry['post_id'] ) ? (int) $this->entry['post_id'] : 0;

        foreach ( $ids as $id ) {
            // Already on the post being edited, or not an attachment (the save drops those, as before).
            if ( 'attachment' !== get_post_type( $id ) || ( $post_id && $post_id === (int) wp_get_post_parent_id( $id ) ) ) {
                continue;
            }

            if ( ! wp_attachment_is_image( $id ) ) {
                /* translators: %s: field label */
                return sprintf( __( 'Choose an image in %s.', 'wp-user-frontend' ), $label );
            }

            $file = get_attached_file( $id );

            if ( $max_size && $file && file_exists( $file ) && filesize( $file ) > $max_size * 1024 ) {
                /* translators: %d: size limit in kB */
                return sprintf( __( 'File size is too big. The limit is %d kB.', 'wp-user-frontend' ), $max_size );
            }
        }

        return '';
    }

    /**
     * The field's content limit (characters or words, minimum or maximum),
     * counted as the React form counts it (basic.jsx limitState()): a rich
     * editor's text without its markup, characters (not bytes), words split
     * on spaces and line breaks.
     *
     * @param array  $field Field settings
     * @param string $value Posted value
     * @param string $label Field label
     *
     * @return string
     */
    private function check_limit( array $field, $value, $label ) {
        $limit = isset( $field['content_restriction'] ) && is_numeric( $field['content_restriction'] ) ? (int) $field['content_restriction'] : 0;

        if ( $limit <= 0 || '' === $value ) {
            return '';
        }

        $template = isset( $field['template'] ) ? $field['template'] : '';
        $rich     = 'post_content' === $template || ( in_array( $template, [ 'textarea_field', 'post_excerpt' ], true ) && ! empty( $field['rich'] ) && 'no' !== $field['rich'] );

        if ( $rich ) {
            $value = trim( preg_replace( '/\s+/u', ' ', str_replace( '&nbsp;', ' ', preg_replace( '/<[^>]*>/', ' ', $value ) ) ) );
        }

        $words = isset( $field['restriction_type'] ) && 'word' === $field['restriction_type'];
        $max   = ! isset( $field['restriction_to'] ) || 'min' !== $field['restriction_to'];
        $count = $words ? count( (array) preg_split( '/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY ) ) : mb_strlen( $value );

        if ( '' === $value || ( $max ? $count <= $limit : $count >= $limit ) ) {
            return '';
        }

        if ( $words ) {
            /* translators: %1$d is number and %2$s is label */
            $message = $max ? __( 'Maximum %1$d word is allowed for %2$s', 'wp-user-frontend' ) : __( 'Minimum %1$d word is required for %2$s', 'wp-user-frontend' );
        } else {
            /* translators: %1$d is number and %2$s is label */
            $message = $max ? __( 'Maximum %1$d character is allowed for %2$s', 'wp-user-frontend' ) : __( 'Minimum %1$d character is required for %2$s', 'wp-user-frontend' );
        }

        return sprintf( $message, $limit, $label );
    }

    /**
     * A number field's value against its minimum and maximum.
     *
     * @param array  $field Field settings
     * @param string $value Posted value
     * @param string $label Field label
     *
     * @return string
     */
    private function check_number( array $field, $value, $label ) {
        if ( ! is_numeric( $value ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Enter a number in %s.', 'wp-user-frontend' ), $label );
        }

        $number = (float) $value;
        $min    = isset( $field['min_value_field'] ) && is_numeric( $field['min_value_field'] ) ? (float) $field['min_value_field'] : null;
        // 0 is "no maximum" in the field settings, as the classic input printed it.
        $max = isset( $field['max_value_field'] ) && is_numeric( $field['max_value_field'] ) && 0.0 !== (float) $field['max_value_field'] ? (float) $field['max_value_field'] : null;

        if ( null !== $min && $number < $min ) {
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
     * Whether a required part of an address is empty. The state is left out:
     * some countries have none to choose.
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     * @param mixed $value Posted parts
     *
     * @return bool
     */
    private function misses_address_part( array $field, $value ) {
        $parts = isset( $field['address'] ) && is_array( $field['address'] ) ? $field['address'] : [];

        unset( $parts['state'] );

        foreach ( $parts as $key => $part ) {
            if ( empty( $part['checked'] ) || empty( $part['required'] ) ) {
                continue;
            }

            $posted = is_array( $value ) && isset( $value[ $key ] ) ? $value[ $key ] : '';

            if ( ! is_scalar( $posted ) || in_array( trim( (string) $posted ), [ '', '-1' ], true ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a posted value is empty: missing, blank text, a select's
     * placeholder (-1), or an array without one non-empty value. '0' is a value.
     *
     * @param mixed  $value    Posted value
     * @param string $template Field template
     *
     * @return bool
     */
    private function is_empty( $value, $template ) {
        if ( null === $value ) {
            return true;
        }

        if ( is_array( $value ) ) {
            foreach ( $value as $item ) {
                if ( ! $this->is_empty( $item, $template ) ) {
                    return false;
                }
            }

            return true;
        }

        $raw   = (string) $value;
        $value = trim( wp_strip_all_tags( $raw ) );

        // Rich text holding only media (an image, embed, video) or a shortcode
        // is filled in, as the classic editor check counted it.
        if ( '' === $value && preg_match( '/<(img|iframe|video|audio|embed|object|figure)\b|\[[a-z0-9_-]+/i', $raw ) ) {
            return false;
        }

        // A checkbox taxonomy posts a hidden 0 when nothing is ticked: that is no term either.
        return '' === $value || ( '-1' === $value && in_array( $template, self::SELECTS, true ) ) || ( '0' === $value && 'taxonomy' === $template );
    }

    /**
     * Whether every posted term id is one the taxonomy field offers.
     *
     * Public for the drafts route, which stores terms without the full validation.
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     * @param mixed $value Posted id or ids ('-1' = none)
     *
     * @return bool
     */
    public function offers_terms( array $field, $value ) {
        $taxonomy = isset( $field['name'] ) ? (string) $field['name'] : '';

        // A term id is a number: a nested array is never one.
        if ( array_filter( (array) $value, 'is_array' ) ) {
            return false;
        }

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

        /** This filter is documented in includes/Fields/Form_Field_Post_Taxonomy.php */
        $args    = apply_filters(
            'wpuf_taxonomy_checklist_args',
            Form_Schema::term_exclusion_args(
                $field, [
                    'taxonomy'   => $taxonomy,
                    'hide_empty' => false,
                ]
            )
        );
        $args['fields'] = 'ids';
        $offered        = get_terms( $args );

        if ( is_wp_error( $offered ) ) {
            return true;
        }

        return ! array_diff( array_map( 'intval', $ids ), array_map( 'intval', $offered ) );
    }

    /**
     * The names a Text or Ajax field sends as term ids (int). Terms can share a name, or differ
     * only in an accent, so the post's own terms come first, then the exact name, then a similar
     * one. A name may hold a comma. A name without a term stays a string. Other types send ids already.
     *
     * @since WPUF_SINCE
     *
     * @param array $field   Taxonomy field settings
     * @param mixed $value   Posted names, comma separated or a list
     * @param int   $post_id The post being edited, 0 for a new one
     *
     * @return mixed
     */
    public function term_ids( array $field, $value, $post_id = 0 ) {
        if ( empty( $field['name'] ) || ! isset( $field['type'] ) || ! in_array( $field['type'], [ 'text', 'ajax' ], true ) || array_filter( (array) $value, 'is_array' ) ) {
            return $value;
        }

        $parts = explode( ',', implode( ',', (array) $value ) );
        $count = count( $parts );
        $names = [];

        // Every run of up to five parts can be one name ("Fish, Chips").
        foreach ( array_keys( $parts ) as $start ) {
            for ( $length = 1; $length <= min( 5, $count - $start ); $length++ ) {
                $names[] = trim( implode( ',', array_slice( $parts, $start, $length ) ) );
            }
        }

        $names = array_values( array_diff( array_unique( $names ), [ '' ] ) );
        $own   = $post_id ? wp_get_object_terms( (int) $post_id, $field['name'] ) : [];
        $all   = $names ? get_terms(
            [
                'taxonomy'   => $field['name'],
                'name'       => wp_slash( $names ), // WP_Term_Query takes slashed names.
                'hide_empty' => false,
            ]
        ) : [];
        $own   = is_wp_error( $own ) ? [] : $own;
        $all   = is_wp_error( $all ) ? [] : $all;
        $ids   = [];

        for ( $start = 0; $start < $count; $start += $taken ) {
            $taken = 1;
            $id    = 0;

            // The post's own terms at any length before others: "Fish" and "Chips" are not "Fish, Chips".
            foreach ( [ [], $all ] as $others ) {
                for ( $length = min( 5, $count - $start ); $length > 0 && ! $id; $length-- ) {
                    $id    = $this->term_id_of( $field, trim( implode( ',', array_slice( $parts, $start, $length ) ) ), $own, $others, $ids );
                    $taken = $id ? $length : 1;
                }

                if ( $id ) {
                    break;
                }
            }

            $name = trim( $parts[ $start ] );

            if ( $id ) {
                $ids[] = $id;
            } elseif ( ! in_array( $name, [ '', '0', '-1' ], true ) ) {
                $ids[] = $name;
            }
        }

        return $ids;
    }

    /**
     * The picked terms with those the post has but the field no longer offers: nobody could see
     * them there, so an edit does not take them away. A select holds one term: a new pick replaces
     * it. Text and Ajax fields show every term by name.
     *
     * @since WPUF_SINCE
     *
     * @param array $field   Taxonomy field settings
     * @param mixed $value   Picked term id or ids
     * @param int   $post_id The post being edited, 0 for a new one
     *
     * @return mixed
     */
    public function with_kept_terms( array $field, $value, $post_id = 0 ) {
        $type = isset( $field['type'] ) ? $field['type'] : 'select';

        if ( ! $post_id || empty( $field['name'] ) || ! in_array( $type, [ 'select', 'multiselect', 'checkbox' ], true ) ) {
            return $value;
        }

        $picked = array_values( array_diff( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), [ '', '0', '-1' ] ) );
        $own    = wp_get_object_terms( (int) $post_id, $field['name'], [ 'fields' => 'ids' ] );

        if ( is_wp_error( $own ) || ( 'select' === $type && $picked ) ) {
            return $value;
        }

        // A default stands for "nothing picked": the site's or the form's makes way for a pick.
        $form_id  = Stores::submissions()->form_id( (int) $post_id );
        $settings = $form_id ? (array) wpuf_get_form_settings( $form_id ) : [];
        $defaults = 'category' === $field['name'] ? [ get_option( 'default_category' ) ] : [ get_option( 'default_term_' . $field['name'] ) ];
        $defaults = array_merge( $defaults, (array) ( $settings['default_cat'] ?? [] ), (array) ( $settings[ 'default_' . $field['name'] ] ?? [] ) );
        $kept     = array_filter(
            array_diff( array_map( 'strval', $own ), $picked ? array_map( 'strval', array_filter( $defaults, 'is_scalar' ) ) : [] ),
            function ( $id ) use ( $field ) {
                return ! $this->offers_terms( $field, $id );
            }
        );

        return $kept ? array_values( array_unique( array_merge( $picked, $kept ) ) ) : $value;
    }

    /**
     * The term a typed name stands for, 0 when there is none.
     *
     * @since WPUF_SINCE
     *
     * @param array      $field Taxonomy field settings
     * @param string     $name  Typed name
     * @param \WP_Term[] $own   The terms the post has
     * @param \WP_Term[] $all   The terms with one of the typed names
     * @param array      $used  Ids found for the names before it: two terms with one name are typed twice
     *
     * @return int
     */
    private function term_id_of( array $field, $name, array $own, array $all, array $used ) {
        $exact = function ( $term ) use ( $name ) {
            return html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) === html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
        };
        $like  = function ( $term ) use ( $name ) {
            return mb_strtolower( remove_accents( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) ) ) === mb_strtolower( remove_accents( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) );
        };
        // A Text field takes any term, an Ajax field those it offers.
        $offered = array_filter(
            $all,
            function ( $term ) use ( $field ) {
                return 'text' === $field['type'] || $this->offers_terms( $field, $term->term_id );
            }
        );

        foreach ( [ [ $own, $exact ], [ $offered, $exact ], [ $own, $like ], [ $offered, $like ] ] as list( $terms, $matches ) ) {
            foreach ( array_filter( $terms, $matches ) as $term ) {
                if ( ! in_array( (int) $term->term_id, $used, true ) ) {
                    return (int) $term->term_id;
                }
            }
        }

        return 0;
    }

    /**
     * Whether a post may be filed under these terms: the ones the field offers,
     * and any the post already has (a term the field stopped offering stays).
     *
     * @since WPUF_SINCE
     *
     * @param array $field   Taxonomy field settings
     * @param mixed $value   Posted term id or ids
     * @param int   $post_id The post being edited, 0 for a new one
     *
     * @return bool
     */
    public function may_store_terms( array $field, $value, $post_id = 0 ) {
        $value = (array) $value;

        if ( array_filter( $value, 'is_array' ) ) {
            return false;
        }

        $stored = $post_id && ! empty( $field['name'] ) ? wp_get_object_terms( (int) $post_id, $field['name'], [ 'fields' => 'ids' ] ) : [];

        return $this->offers_terms( $field, is_wp_error( $stored ) ? $value : array_diff( array_map( 'strval', $value ), array_map( 'strval', $stored ) ) );
    }

    /**
     * Whether the form showed the field to this visitor (Field_Manager's
     * visibility rules: everyone, logged in roles, subscribers).
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    private function is_shown( array $field ) {
        $manager = function_exists( 'wpuf' ) ? wpuf()->fields : null;

        if ( ! is_object( $manager ) ) {
            return true;
        }

        // A field type that is not registered (a Pro field while Pro is off) is
        // left out of the form by Form_Schema, so it can not be required here.
        // The same goes for the builder's preview of a Pro field, which admin-ajax (the classic submit) registers.
        if ( ! empty( $field['template'] ) && method_exists( $manager, 'field_exists' ) ) {
            $object = $manager->field_exists( $field['template'] );

            if ( ! $object || $object instanceof \WeDevs\Wpuf\Fields\Form_Field_Pro ) {
                return false;
            }
        }

        return ! method_exists( $manager, 'check_field_visibility' ) || $manager->check_field_visibility( $field );
    }

    /**
     * Whether the field is required.
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    private function is_required( array $field ) {
        return isset( $field['required'] ) && wpuf_is_checkbox_or_toggle_on( $field['required'] );
    }

    /**
     * Whether conditional logic may hide the field.
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    private function is_conditional( array $field ) {
        return isset( $field['wpuf_cond']['condition_status'] ) && wpuf_is_checkbox_or_toggle_on( $field['wpuf_cond']['condition_status'] );
    }

    /**
     * Whether the field's "Read Only" setting is on (the React form's isReadOnly():
     * the builder stores true, older forms "yes" or [ "yes" ], AI templates "no").
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    public static function is_read_only( array $field ) {
        $value = isset( $field['read_only'] ) ? $field['read_only'] : '';

        return is_array( $value ) ? ! empty( $value ) : ( ! empty( $value ) && 'no' !== $value );
    }

    /**
     * Whether every posted pick is one of the field's options, or a value
     * already stored for the entry being edited.
     *
     * @param array $field Field settings
     * @param mixed $value Posted value
     *
     * @return bool
     */
    private function is_option( array $field, $value ) {
        $options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : [];
        $object  = function_exists( 'wpuf' ) && is_object( wpuf()->fields ) ? wpuf()->fields->get_field( $field['template'] ) : null;

        // The Events Calendar venue / organizer lists swap their options as the form shows them.
        if ( isset( Form_Schema::EVENT_LISTS[ $field['name'] ] ) && is_object( $object ) && method_exists( $object, 'get_posts' ) ) {
            $options = (array) $object->get_posts( Form_Schema::EVENT_LISTS[ $field['name'] ] );
        }

        // No options in the settings: the list comes from somewhere this check can not see.
        if ( ! $options ) {
            return true;
        }

        // Compared trimmed on both sides: an option may be stored with a space at its end.
        $allowed = array_map( 'trim', array_map( 'strval', array_keys( $options ) ) );
        $stored  = $this->is_unpaid_draft_choice( $field ) ? [] : $this->stored_values( $field['name'] );
        // Only a select has the "- Select -" choice (-1): in a radio or checkbox it is no option.
        $empty = in_array( $field['template'], self::SELECTS, true ) ? [ '', '-1' ] : [ '' ];

        foreach ( (array) $value as $pick ) {
            $pick = is_scalar( $pick ) ? trim( (string) $pick ) : null;

            if ( null === $pick ) {
                return false;
            }

            if ( ! in_array( $pick, $empty, true ) && ! in_array( $pick, $allowed, true ) && ! in_array( $pick, $stored, true ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the field is a pricing choice of a draft that is still to be submitted. Save Draft
     * stores what it is sent, and a value without a price would then be submitted for free.
     *
     * @since WPUF_SINCE
     *
     * @param array $field Field settings
     *
     * @return bool
     */
    private function is_unpaid_draft_choice( array $field ) {
        $post_id = isset( $this->entry['post_id'] ) ? (int) $this->entry['post_id'] : 0;

        return $post_id && 0 === strpos( $field['template'], 'pricing_' ) && ( 'draft' === get_post_status( $post_id ) || wpuf_is_draft_pending( $post_id ) );
    }

    /**
     * The values stored under the field's meta key for the entry being edited,
     * split the way the fields store a list ("a | b", serialized).
     *
     * @param string $name Meta key
     *
     * @return string[]
     */
    private function stored_values( $name ) {
        if ( ! empty( $this->entry['post_id'] ) ) {
            $rows = Stores::submissions()->meta_values( (int) $this->entry['post_id'], $name );
        } elseif ( ! empty( $this->entry['user_id'] ) ) {
            $rows = Stores::users()->meta_values( (int) $this->entry['user_id'], $name );
        } else {
            return [];
        }

        $values = [];

        foreach ( (array) $rows as $row ) {
            if ( is_string( $row ) && is_serialized( $row ) ) {
                $row = wpuf_safe_unserialize( $row );
            }

            foreach ( is_array( $row ) ? $row : explode( '|', (string) $row ) as $item ) {
                if ( is_scalar( $item ) ) {
                    $values[] = trim( (string) $item );
                }
            }
        }

        return $values;
    }

    /**
     * The "not valid" message (the React form's own).
     *
     * @param string $label Field label
     *
     * @return string
     */
    private function invalid_message( $label ) {
        /* translators: %s: field label */
        return sprintf( __( '%s is not valid.', 'wp-user-frontend' ), $label );
    }

    /**
     * The "required" message.
     *
     * @param string $label Field label
     *
     * @return string
     */
    private function required_message( $label ) {
        /* translators: %s: field label */
        return sprintf( __( '%s is required.', 'wp-user-frontend' ), $label );
    }
}
