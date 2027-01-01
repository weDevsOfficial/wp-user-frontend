/**
 * Client-side validation from the schema: required, type (email, url,
 * number), content restriction (characters or words, min or max), file
 * counts. Messages are the ones the classic form shows; the server
 * validates everything again (frontend-react-architecture.md 5.3).
 *
 * @since WPUF_SINCE
 */
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { LIMIT_ERROR, isReadOnly } from '../components/Field';
import { limitState, optionsOf, stripTags } from '../fields/basic';

const on = ( value ) => 'yes' === value || 'on' === value || true === value || 'true' === value;

// The fields whose "- Select -" choice posts "-1" (frontend-form.js: `select` val === '-1').
const SELECT_TEMPLATES = [ 'dropdown_field', 'taxonomy', 'country_list_field', 'time_field', 'gender_field', 'multiple_select' ];

const isEmpty = ( value, field = {} ) => {
    const none = ( v ) => '' === String( v ?? '' ).trim() || ( SELECT_TEMPLATES.includes( field.template ) && '-1' === String( v ) );

    if ( Array.isArray( value ) ) {
        return 0 === value.filter( ( v ) => null !== v && undefined !== v && ! none( v ) ).length;
    }

    // Pro's phone with a country list: the code alone is no number.
    if ( value && 'object' === typeof value && 'number' in value ) {
        return none( value.number );
    }

    return null === value || undefined === value || none( value );
};

const words = ( text ) => String( text || '' ).trim().split( /\s+/ ).filter( Boolean ).length;
// Characters as the server counts them (mb_strlen): an emoji is one, not two UTF-16 units.
const chars = ( text ) => [ ...String( text || '' ).trim() ].length;

// frontend-form.js isValidEmail() / isValidURL(), as they are.
// eslint-disable-next-line no-control-regex
const CLASSIC_EMAIL = /^((([a-z]|\d|[!#\$%&'\*\+\-\/=\?\^_`{\|}~]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])+(\.([a-z]|\d|[!#\$%&'\*\+\-\/=\?\^_`{\|}~]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])+)*)|((\x22)((((\x20|\x09)*(\x0d\x0a))?(\x20|\x09)+)?(([\x01-\x08\x0b\x0c\x0e-\x1f\x7f]|\x21|[\x23-\x5b]|[\x5d-\x7e]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])|(\\([\x01-\x09\x0b\x0c\x0d-\x7f]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF]))))*(((\x20|\x09)*(\x0d\x0a))?(\x20|\x09)+)?(\x22)))@((([a-z]|\d|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])|(([a-z]|\d|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])([a-z]|\d|-|\.|_|~|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])*([a-z]|\d|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])))\.)+(([a-z]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])|(([a-z]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])([a-z]|\d|-|\.|_|~|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])*([a-z]|[\u00A0-\uD7FF\uF900-\uFDCF\uFDF0-\uFFEF])))\.?$/i;
const CLASSIC_URL = /^(http:\/\/www\.|https:\/\/www\.|http:\/\/|https:\/\/){1}[a-z0-9]+([\-\.]{1}[a-z0-9]+)*\.[a-z]{2,20}(:[0-9]{1,20})?(\/.*)?$/;

/** The fields the classic form checks as e-mail (`data-type="email"`) and URL (`data-type="url"`). */
export const EMAIL_TEMPLATES = [ 'email_address', 'secondary_email', 'user_email' ];
export const URL_TEMPLATES = [ 'website_url', 'user_url' ];

/** Fields whose value must be one of their options (Submission_Validator::CHOICES). */
export const CHOICE_TEMPLATES = [ 'dropdown_field', 'radio_field', 'checkbox_field', 'multiple_select' ];

/**
 * The field messages, word for word the ones Submission_Validator sends, so
 * a message reads the same whether the browser or the server finds it. The
 * label is quoted: pasted into a sentence as is, "Set a Thumbnail is
 * required" read as an instruction.
 */
export const messages = {
    /* translators: %s: field label */
    required: ( label ) => sprintf( __( '%s is required.', 'wp-user-frontend' ), label ),
    /* translators: %s: field label */
    email: ( label ) => sprintf( __( 'Enter a valid email address in %s.', 'wp-user-frontend' ), label ),
    /* translators: %s: field label */
    url: ( label ) => sprintf( __( 'Enter a web address starting with http:// or https:// in %s.', 'wp-user-frontend' ), label ),
    /* translators: %s: field label */
    number: ( label ) => sprintf( __( 'Enter a number in %s.', 'wp-user-frontend' ), label ),
    /* translators: 1: field label, 2: minimum */
    min: ( label, min ) => sprintf( __( '%1$s must be at least %2$s.', 'wp-user-frontend' ), label, min ),
    /* translators: 1: field label, 2: maximum */
    max: ( label, max ) => sprintf( __( '%1$s must be at most %2$s.', 'wp-user-frontend' ), label, max ),
    /* translators: %s: field label */
    option: ( label ) => sprintf( __( 'Choose one of the options in %s.', 'wp-user-frontend' ), label ),
};

/**
 * Whether every picked value is one of the field's options. A value already
 * stored for this post or user stays allowed (an option removed later must
 * not block saving an old entry), as on the server.
 *
 * @param {Object} field Field settings (`value` holds the stored value on edit).
 * @param {*}      value Current value.
 * @return {boolean} Whether the value is allowed.
 */
export const isOption = ( field, value ) => {
    const allowed = optionsOf( field ).map( ( option ) => option.value );

    // No options in the settings: the list comes from somewhere this check can not see.
    if ( ! allowed.length ) {
        return true;
    }
    const stored = ( Array.isArray( field.value ) ? field.value : [ field.value ] ).filter( ( v ) => null !== v && undefined !== v ).map( String );

    return ( Array.isArray( value ) ? value : [ value ] )
        .map( ( v ) => String( v ?? '' ) )
        .filter( ( v ) => '' !== v && '-1' !== v )
        .every( ( v ) => allowed.includes( v ) || stored.includes( v ) );
};

/** frontend-form.js editorContainingShortcode(): the first protected shortcode the content uses. */
export const protectedShortcode = ( html, shortcodes ) => {
    const content = String( html || '' ).trim().toLowerCase();

    return ( Array.isArray( shortcodes ) ? shortcodes : [] ).find( ( shortcode ) => {
        try {
            return new RegExp( shortcode ).test( content );
        } catch ( e ) {
            return false;
        }
    } ) || '';
};

/** Templates whose value is a list of attachment ids. */
export const UPLOAD_TEMPLATES = [ 'image_upload', 'featured_image', 'file_upload', 'profile_photo', 'cover_photo', 'avatar' ];

/** Templates that never carry a value. */
export const PASSIVE_TEMPLATES = [ 'section_break', 'custom_html', 'column_field', 'step_start', 'action_hook', 'shortcode', 'toc' ];

// Not checked inside an entry of a Repeat Field, as Submission_Validator::check_rows().
const NOT_IN_ROWS = [ ...PASSIVE_TEMPLATES, ...UPLOAD_TEMPLATES, 'address_field', 'signature_field', 'google_map' ];

/**
 * The message of a required field an entry of a Repeat Field leaves empty.
 *
 * @param {Object} field Field inside the Repeat Field.
 * @param {*}      value Its value in the entry.
 * @return {string} An error message, or ''.
 */
export function rowError( field, value ) {
    if ( ! on( field.required ) || NOT_IN_ROWS.includes( field.template ) || field.server_rendered || isReadOnly( field ) || 'yes' === field.wpuf_cond?.condition_status ) {
        return '';
    }

    return isEmpty( value, field ) ? messages.required( String( field.label || '' ).trim() || __( 'This field', 'wp-user-frontend' ) ) : '';
}

/**
 * @param {Object} field Field settings.
 * @param {*}      value Current value.
 * @return {string} An error message, or ''.
 */
export function validateField( field, value, context = {} ) {
    // Server-rendered fields (captcha plugins, map, signature) keep their classic markup and
    // script: React holds no value for them, so the server and that script check them.
    if ( PASSIVE_TEMPLATES.includes( field.template ) || field.server_rendered ) {
        return '';
    }

    // A read-only field posts nothing; on edit the server keeps what is stored.
    if ( isReadOnly( field ) ) {
        return '';
    }

    if ( 'repeat_field' === field.template && field.inner_fields ) {
        const inner = Object.values( field.inner_fields ).flat();
        // The form shows one entry before anything is typed.
        const rows = Array.isArray( value ) && value.length ? value : [ {} ];

        const missing = rows.flatMap( ( row ) => inner.map( ( sub ) => rowError( sub, row?.[ sub.name ] ) ) ).find( Boolean );

        if ( missing ) {
            return missing;
        }
    }

    const required = on( field.required );
    const label = String( field.label || '' ).trim() || __( 'This field', 'wp-user-frontend' );

    if ( required && isEmpty( value, field ) ) {
        return messages.required( label );
    }

    if ( isEmpty( value, field ) ) {
        return '';
    }

    const text = Array.isArray( value ) ? value.join( ' ' ) : String( value );

    if ( EMAIL_TEMPLATES.includes( field.template ) && ! CLASSIC_EMAIL.test( text ) ) {
        return messages.email( label );
    }

    if ( URL_TEMPLATES.includes( field.template ) && ! CLASSIC_URL.test( text.trim() ) ) {
        return messages.url( label );
    }

    if ( CHOICE_TEMPLATES.includes( field.template ) && ! isOption( field, value ) ) {
        return messages.option( label );
    }

    // Numbers: the input's own min / max stop a one-page form in the browser, but on a
    // multi-step form the field is hidden by the time Submit runs and the browser blocks
    // the submit without showing why. Check the range here, with the same rules as the
    // input (an empty or 0 max means no maximum).
    if ( 'numeric_text_field' === field.template && '' !== String( value ?? '' ).trim() ) {
        const number = Number( value );
        const min = '' !== ( field.min_value_field ?? '' ) ? Number( field.min_value_field ) : null;
        const max = '' !== ( field.max_value_field ?? '' ) && 0 !== Number( field.max_value_field ) ? Number( field.max_value_field ) : null;

        if ( Number.isNaN( number ) ) {
            return messages.number( label );
        }

        if ( null !== min && number < min ) {
            return messages.min( label, field.min_value_field );
        }

        if ( null !== max && number > max ) {
            return messages.max( label, field.max_value_field );
        }
    }

    // A rich editor using a protected shortcode (classic: "Using [shortcode] is restricted").
    if ( ( 'post_content' === field.template || ( 'textarea_field' === field.template && field.rich && 'no' !== field.rich ) ) ) {
        const found = protectedShortcode( text, context.schema?.protected_shortcodes );

        if ( found ) {
            /* translators: %shortcode% is the shortcode name */
            return __( 'Using %shortcode% is restricted', 'wp-user-frontend' ).replace( '%shortcode%', `[${ found }]` );
        }
    }

    // A broken content limit: the word-limit span shows the classic message, the row only turns red.
    // A rich editor counts its text, as its counter does (RichText.jsx).
    const rich = 'post_content' === field.template || ( [ 'textarea_field', 'post_excerpt' ].includes( field.template ) && field.rich && 'no' !== field.rich );

    if ( limitState( field, rich ? stripTags( text ) : text ).violated ) {
        return LIMIT_ERROR;
    }

    if ( UPLOAD_TEMPLATES.includes( field.template ) && Array.isArray( value ) ) {
        const max = Number( field.count || field.max_files || 0 );

        if ( max > 0 && value.length > max ) {
            /* translators: %d: number of files */
            return sprintf( __( 'You can upload at most %d files.', 'wp-user-frontend' ), max );
        }
    }

    return '';
}

/**
 * Validate every visible field.
 *
 * @param {Array}       fields  Fields (flat, visible ones).
 * @param {Object}      values  name => value
 * @param {Object}      [context] `{ schema }`
 * @return {Object} name => message
 */
export function validateAll( fields, values, context = {} ) {
    const errors = {};

    fields.forEach( ( field ) => {
        /**
         * Filters the message of one field's validation ('' = valid). Pro adds
         * its own rules here (password length / match, phone format).
         *
         * @param {string} message The kit's message.
         * @param {Object} field   Field settings.
         * @param {*}      value   Value.
         * @param {Object} context `{ schema, values }`.
         */
        const error = applyFilters( 'wpuf.frontend.form.validateField', validateField( field, values[ field.name ], context ), field, values[ field.name ], { ...context, values } );

        if ( error ) {
            errors[ field.name ] = error;
        }
    } );

    return errors;
}
