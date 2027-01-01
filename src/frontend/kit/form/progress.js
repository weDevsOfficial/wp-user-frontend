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

        // A repeat keeps its fields as a list and its entries in its own value.
        if ( 'column_field' === field.template && field.inner_fields ) {
            const inner = {};

            Object.keys( field.inner_fields ).forEach( ( column ) => {
                inner[ column ] = patch( field.inner_fields[ column ] );
            } );

            next = { ...next, inner_fields: inner };
        }

        if ( field.name && Object.prototype.hasOwnProperty.call( values, field.name ) && ! SKIP.includes( field.template ) ) {
            if ( UPLOADS.includes( field.template ) ) {
                // The field shows the files and its value holds their ids (only the visitor's own files come back).
                const restored = files[ field.name ] || [];
                const ids = restored.map( ( item ) => String( item.id ) );

                next = { ...next, restored_attachments: restored, value: 'featured_image' === field.template ? ids[ 0 ] || '' : ids };
            } else {
                next = { ...next, value: values[ field.name ] };
            }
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
 * Only a real change is saved: what was restored (values and step) is the
 * starting point, so opening a saved form does not save it again.
 *
 * @param {Object}  schema    Form schema (`save_progress.enabled`, `.nonce`)
 * @param {Object}  form      useForm() result
 * @param {boolean} active    False once the form is being sent
 * @param {number}  startStep Step the form was restored on
 * @return {Function} stop(): no more saves, resolves once a save in flight is done
 */
export default function useSaveProgress( schema, form, active, startStep = 0 ) {
    const enabled = !! schema.save_progress?.enabled;
    const timer = useRef( 0 );
    const inFlight = useRef( Promise.resolve() );
    const stopped = useRef( false );
    const values = progressValues( form.all, form.values );
    const key = JSON.stringify( [ values, form.step ] );
    const last = useRef( null );
    const lastStep = useRef( startStep );
    const first = useRef( true );
    const retry = useRef( 0 );
    const latest = useRef( null );

    if ( null === last.current ) {
        last.current = JSON.stringify( [ values, startStep ] );
    }

    // `tries`: how often this save was repeated by itself. A change of the visitor starts at 0 again.
    const save = useCallback( ( tries = 0 ) => {
        if ( stopped.current || ! enabled ) {
            return;
        }

        last.current = key;
        window.clearTimeout( retry.current );
        inFlight.current = saveProgress( schema.id, schema.save_progress.nonce, values, form.step ).catch( ( error ) => {
            // Too many saves (visitors behind one address share the limit): again later, with what is in the form then.
            // Three times at most, and only for the newest save: a later one takes care of itself.
            if ( 429 === error?.status && ! stopped.current && tries < 3 && key === last.current ) {
                window.clearTimeout( retry.current );
                retry.current = window.setTimeout( () => latest.current( tries + 1 ), 20000 );
            }
        } );
    }, [ enabled, schema.id, schema.save_progress, key ] ); // eslint-disable-line react-hooks/exhaustive-deps

    latest.current = save;
    useEffect( () => () => {
        // The form is gone: a refusal still on its way must not send its values later.
        stopped.current = true;
        window.clearTimeout( retry.current );
    }, [] );

    useEffect( () => {
        window.clearTimeout( timer.current );

        // The first render comes before the restored step is opened.
        if ( first.current ) {
            first.current = false;

            return undefined;
        }

        if ( ! enabled || ! active || key === last.current ) {
            return undefined;
        }

        // A step change saves now; typing saves a few seconds after it stops.
        if ( lastStep.current !== form.step ) {
            lastStep.current = form.step;
            save();

            return undefined;
        }

        timer.current = window.setTimeout( () => save(), 3000 );

        return () => window.clearTimeout( timer.current );
    }, [ enabled, active, key, form.step, save ] );

    return useCallback( () => {
        stopped.current = true;
        window.clearTimeout( timer.current );
        window.clearTimeout( retry.current );

        return inFlight.current;
    }, [] );
}
