/**
 * Save progress of a half-filled form (wpuf-pro#2057), the app side.
 *
 * `withProgress()` puts restored values into the schema's fields before the
 * form mounts (every field, editors and uploads included, starts from its
 * `value`), and `useSaveProgress()` saves the form's values while the visitor
 * types (a few seconds after they stop) and right away on a step change. The
 * server decides what is kept; this side only leaves out what it never needs.
 *
 * @since WPUF_SINCE
 */
import { useCallback, useEffect, useRef } from '@wordpress/element';
import { saveProgress } from '../api';

/** Templates never sent (the server drops them too). */
const SKIP = [ 'password', 'signature_field', 'price', 'price_field', 'pricing_checkbox', 'pricing_dropdown', 'pricing_multiselect', 'pricing_radio', 'cart_total', 'qr_code', 'recaptcha', 'cloudflare_turnstile', 'really_simple_captcha', 'math_captcha', 'custom_hidden_field', 'hidden_field', 'custom_html', 'section_break', 'step_start', 'shortcode', 'action_hook', 'toc' ];

const UPLOADS = [ 'image_upload', 'file_upload', 'featured_image', 'profile_photo', 'cover_photo', 'avatar' ];

/**
 * The schema with restored values (and restored files) in its fields.
 *
 * @param {Object} schema   Form schema
 * @param {Object} progress `{ values, attachments, step }` from GET /progress
 * @return {Object} Schema
 */
export function withProgress( schema, progress ) {
    if ( ! progress || ! progress.values ) {
        return schema;
    }

    const values = progress.values;
    const files = progress.attachments || {};
    const patch = ( fields ) => ( fields || [] ).map( ( field ) => {
        let next = field;

        if ( field.inner_fields ) {
            const inner = {};

            Object.keys( field.inner_fields ).forEach( ( column ) => {
                inner[ column ] = patch( field.inner_fields[ column ] );
            } );

            next = { ...next, inner_fields: inner };
        }

        if ( field.name && Object.prototype.hasOwnProperty.call( values, field.name ) && ! SKIP.includes( field.template ) ) {
            next = UPLOADS.includes( field.template )
                ? { ...next, restored_attachments: files[ field.name ] || [] }
                : { ...next, value: values[ field.name ] };
        }

        return next;
    } );

    return { ...schema, fields: patch( schema.fields ) };
}

/**
 * The values worth saving: the form's fields minus the ones never kept.
 *
 * @param {Array}  all    Flattened fields
 * @param {Object} values Form values
 * @return {Object} Values by field name
 */
export function progressValues( all, values ) {
    const out = {};

    all.forEach( ( field ) => {
        if ( field.name && ! SKIP.includes( field.template ) && undefined !== values[ field.name ] ) {
            out[ field.name ] = values[ field.name ];
        }
    } );

    return out;
}

/**
 * Save while the visitor fills the form in.
 *
 * @param {Object}  schema Form schema (`save_progress.enabled`, `.nonce`)
 * @param {Object}  form   useForm() result
 * @param {boolean} active False once the form is being sent
 * @return {Function} stop(): no more saves, resolves once a save in flight is done
 */
export default function useSaveProgress( schema, form, active ) {
    const enabled = !! schema.save_progress?.enabled;
    const timer = useRef( 0 );
    const inFlight = useRef( Promise.resolve() );
    const stopped = useRef( false );
    const first = useRef( true );
    const lastStep = useRef( form.step );

    const save = useCallback( () => {
        if ( stopped.current || ! enabled ) {
            return;
        }

        inFlight.current = saveProgress( schema.id, schema.save_progress.nonce, progressValues( form.all, form.values ), form.step ).catch( () => {} );
    }, [ enabled, schema.id, schema.save_progress, form.all, form.values, form.step ] );

    useEffect( () => {
        if ( ! enabled || ! active ) {
            return undefined;
        }

        // Not on the first render (nothing typed yet).
        if ( first.current ) {
            first.current = false;

            return undefined;
        }

        window.clearTimeout( timer.current );

        // A step change saves now; typing saves a few seconds after it stops.
        if ( lastStep.current !== form.step ) {
            lastStep.current = form.step;
            save();

            return undefined;
        }

        timer.current = window.setTimeout( save, 3000 );

        return () => window.clearTimeout( timer.current );
    }, [ enabled, active, form.values, form.step, save ] );

    return useCallback( () => {
        stopped.current = true;
        window.clearTimeout( timer.current );

        return inFlight.current;
    }, [] );
}
