/**
 * One post form (create or edit): state through the kit's useForm, submit
 * through the REST routes, the classic after-submit behaviour (message in
 * place of the form, or redirect), drafts, the login-required answer, the
 * exit warning while a form has unsaved changes.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import useDokanShopUrl from './useDokanShopUrl';
import { captchaHtml, withFieldHtml } from './captchaSlots';
import { applyFilters, doAction } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { FormRenderer, ServerHtml, SkeletonFormRows, StateCard, afterSubmit, alertDialog, api, buildPayload, flatten, loginDialog, hiddenInputs, mergeFormInputs, submitAllowed, useForm, useSaveProgress, validationMessages as messages, withProgress } from '@wpuf/frontend-kit';

/**
 * Save progress (wpuf-pro#2057): the visitor's saved values are fetched first
 * (never part of the page, which a cache may keep), put into the schema's
 * fields, then the form mounts with them and a "filled in" notice.
 */
export default function PostForm( { schema: boot, root } ) {
    const enabled = !! boot.save_progress?.enabled && !! boot.state?.open;
    const [ loaded, setLoaded ] = useState( ! enabled );
    const [ restored, setRestored ] = useState( null );

    useEffect( () => {
        if ( ! enabled ) {
            return;
        }

        api.getProgress( boot.id, boot.save_progress.nonce )
            .then( ( response ) => setRestored( response?.progress && Object.keys( response.progress.values || {} ).length ? response.progress : null ) )
            .catch( () => {} )
            .finally( () => setLoaded( true ) );
    }, [] ); // eslint-disable-line react-hooks/exhaustive-deps

    if ( ! loaded ) {
        return <SkeletonFormRows />;
    }

    const startOver = async () => {
        try {
            await api.clearProgress( boot.id, boot.save_progress.nonce );
        } catch ( e ) {
            // Expires on its own.
        }

        window.location.reload();
    };

    const notice = restored ? (
        <div className="wpuf-progress-restored" role="status">
            <span>{ __( 'We filled in what you typed last time.', 'wp-user-frontend' ) }</span>
            <button type="button" className="wpuf-progress-start-over" onClick={ startOver }>{ __( 'Start over', 'wp-user-frontend' ) }</button>
        </div>
    ) : null;

    return <PostFormBody schema={ restored ? withProgress( boot, restored ) : boot } root={ root } startStep={ restored ? restored.step : 0 } notice={ notice } />;
}

function PostFormBody( { schema: boot, root, startStep = 0, notice = null } ) {
    const filtered = applyFilters( 'wpuf.frontend.form.schema', boot );
    // Fresh markup of server-rendered captchas after a failed submit (captchaSlots.js).
    const [ freshCaptchas, setFreshCaptchas ] = useState( null );
    const schema = useMemo( () => ( freshCaptchas ? { ...filtered, fields: withFieldHtml( filtered.fields, freshCaptchas ) } : filtered ), [ filtered, freshCaptchas ] );
    const form = useForm( schema );

    // Restored progress opens on the step the visitor left (clamped by useForm).
    useEffect( () => {
        if ( startStep ) {
            form.setStep( startStep );
        }
    }, [] ); // eslint-disable-line react-hooks/exhaustive-deps

    // Dokan vendor registration: shop name => shop URL slug and its availability check (frontend-form.js).
    useDokanShopUrl( schema, form.setValue, root );
    const [ guest, setGuest ] = useState( { guest_name: '', guest_email: '' } );
    const [ featured, setFeatured ] = useState( !! schema.featured?.checked );
    const [ deleted, setDeleted ] = useState( [] );
    const [ busy, setBusy ] = useState( false );
    const [ draftBusy, setDraftBusy ] = useState( false );
    const [ formError, setFormError ] = useState( '' );
    const [ extraValues, setExtraValues ] = useState( {} );
    const [ done, setDone ] = useState( '' );
    const [ draftId, setDraftId ] = useState( 0 );
    const [ saved, setSaved ] = useState( '' );
    const dirty = useRef( false );
    // Unsaved input, also told to the page (the account app asks before it
    // switches sections: `wpuf:form:dirty`).
    const setDirty = ( value ) => {
        if ( dirty.current !== value ) {
            dirty.current = value;
            root.dispatchEvent( new window.CustomEvent( 'wpuf:form:dirty', { bubbles: true, detail: { dirty: value } } ) );
        }
    };
    // Set once a submit succeeded and the page is redirecting: the form stays
    // busy (the classic form kept its button disabled), so a second click or
    // Enter cannot post the entry again while the next page loads.
    const leaving = useRef( false );
    // Save progress while typing; never after the form is sent or saved as a draft (that replaces it).
    const stopProgress = useSaveProgress( schema, form, ! busy && ! done && ! draftId, startStep );
    const initial = useRef( null );

    // Back to this page after a submit redirected (bfcache): the form works again.
    useEffect( () => {
        const reset = ( event ) => {
            if ( event.persisted ) {
                leaving.current = false;
                setBusy( false );
            }
        };

        window.addEventListener( 'pageshow', reset );

        return () => window.removeEventListener( 'pageshow', reset );
    }, [] );
    const touched = useRef( false );

    // A key or pointer press, or a browser input / change event (autofill), in
    // the form is the visitor at work. Until then, values fields set on their
    // own after mounting (a computed total, a default country code) are part
    // of the starting point, not a change.
    useEffect( () => {
        const events = [ 'keydown', 'pointerdown', 'input', 'change' ];
        const mark = () => {
            touched.current = true;
        };

        events.forEach( ( name ) => root.addEventListener( name, mark, true ) );

        return () => events.forEach( ( name ) => root.removeEventListener( name, mark, true ) );
    }, [ root ] );

    // Like the classic warningOnExit(): only a real change arms the exit warning (a focus or blur does not).
    useEffect( () => {
        const snapshot = JSON.stringify( form.values );

        if ( null === initial.current || ! touched.current ) {
            initial.current = snapshot;

            return;
        }

        setDirty( snapshot !== initial.current );
    }, [ form.values ] ); // eslint-disable-line react-hooks/exhaustive-deps

    // The exit warning of the classic form.
    useEffect( () => {
        const warn = ( event ) => {
            if ( dirty.current && ! busy && ! done ) {
                event.preventDefault();
                event.returnValue = '';
            }
        };

        window.addEventListener( 'beforeunload', warn );

        return () => window.removeEventListener( 'beforeunload', warn );
    }, [ busy, done ] );

    useEffect( () => {
        doAction( 'wpuf.frontend.form.mounted', schema, root );

        // The classic "form loaded" events: scripts of server-rendered fields
        // (pricing, custom multiselect, repeat, social login) initialise on them.
        const timer = window.setTimeout( () => {
            if ( window.jQuery ) {
                window.jQuery( document ).trigger( 'wpuf_form_loaded', [ root ] ).trigger( 'wpuf-form-loaded', [ root ] );
            }
        }, 0 );

        return () => window.clearTimeout( timer );
    }, [] ); // eslint-disable-line react-hooks/exhaustive-deps

    const setExtra = ( key, value ) => setExtraValues( ( current ) => ( { ...current, [ key ]: value } ) );

    const extras = () => {
        const out = { ...guest, ...extraValues };

        // Like the classic checkbox: the key is only sent when ticked. The
        // server treats a present key as "featured" (handle_featured_item()).
        if ( schema.featured?.enabled && featured ) {
            out.is_featured_item = '1';
        }

        if ( deleted.length ) {
            out.delete_attachments = deleted;
        }

        form.all.forEach( ( field ) => {
            if ( 'recaptcha' === field.template && form.values[ field.name ] ) {
                out[ 'g-recaptcha-response' ] = form.values[ field.name ];
            }

            if ( 'cloudflare_turnstile' === field.template && form.values[ field.name ] ) {
                out[ 'cf-turnstile-response' ] = form.values[ field.name ];
            }
        } );

        return out;
    };

    const payload = ( withDraft = false ) => {
        // Inputs printed by hooks and server-rendered fields post too, as the classic serialize() posted them.
        const element = root.querySelector( 'form.wpuf-form-add' );
        const body = mergeFormInputs( { ...buildPayload( schema, form.values, form.visible, form.all, { ...( schema.extra_fields || {} ), ...extras() } ), ...hiddenInputs( form.all, element ) }, element );

        if ( withDraft && draftId ) {
            body.post_id = draftId;
        }

        return body;
    };

    // The form-level notice, then (after the render that shows the errors) the
    // first field with an error focused and in view.
    const [ focusTick, setFocusTick ] = useState( 0 );
    const focusFirstError = () => {
        setFormError( __( 'Please fix the errors to proceed', 'wp-user-frontend' ) );
        setFocusTick( ( tick ) => tick + 1 );
    };

    useEffect( () => {
        if ( ! focusTick ) {
            return;
        }

        const first = root.querySelector( '.has-error input:not([type="hidden"]), .has-error select:not(.wpuf-select__native), .has-error textarea:not([hidden]), .has-error [role="combobox"], .has-error [contenteditable="true"], .has-error [tabindex="0"]' );

        if ( first ) {
            // Centred, so a sticky header or the admin bar does not cover it.
            first.focus( { preventScroll: true } );

            const row = first.closest( 'li.wpuf-el' ) || first;
            const smooth = ! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );

            row.scrollIntoView( { block: 'center', behavior: smooth ? 'smooth' : 'auto' } );
        }
    }, [ focusTick ] ); // eslint-disable-line react-hooks/exhaustive-deps

    // The classic failed-submit popup (SweetAlert warning with the server message).
    const showError = ( e ) => {
        const keyed = e.data && e.data.errors && 'object' === typeof e.data.errors ? e.data.errors : {};

        if ( Object.keys( keyed ).length ) {
            form.setErrors( ( current ) => ( { ...current, ...keyed } ) );
        }

        // The captcha token was used: each captcha field resets itself (the invisible
        // reCAPTCHA asks for a new token, the checkbox needs solving again).
        const formEl = root.querySelector( 'form.wpuf-form-add' );

        if ( formEl ) {
            formEl.dispatchEvent( new window.CustomEvent( 'wpuf:captcha:reset' ) );
        }

        // Server-rendered captchas (Really Simple Captcha): a new challenge from the schema route.
        if ( Object.keys( captchaHtml( form.all ) ).length ) {
            const load = 'profile' === schema.form_type
                ? api.getRegistrationSchema( schema.id, schema.page_id )
                : api.getSchema( schema.id, { postId: schema.post_id, pageId: schema.page_id } );

            load.then( ( fresh ) => setFreshCaptchas( captchaHtml( flatten( ( fresh && fresh.fields ) || [] ) ) ) ).catch( () => {} );
        }

        // An error for a field on screen shows under that field only, not in a dialog too.
        if ( Object.keys( keyed ).some( ( name ) => form.visible.has( name ) ) ) {
            // The list is inert while busy: free it in the same render, so the field can take focus.
            setBusy( false );
            focusFirstError();

            return;
        }

        alertDialog( { html: e.message || __( 'Something went wrong', 'wp-user-frontend' ) } );
    };

    const onSubmit = async () => {
        if ( leaving.current ) {
            return;
        }

        setFormError( '' );

        // Like the classic form: the fields on screen are checked (the hidden steps are the server's).
        const errors = form.validate( form.onScreen( !! schema.layout?.multistep ) );

        if ( schema.guest?.fields ) {
            if ( ! guest.guest_name.trim() ) {
                errors.guest_name = messages.required( schema.guest.name_label );
            }

            // Empty is "required"; only a typed value can be "not valid".
            if ( ! guest.guest_email.trim() ) {
                errors.guest_email = messages.required( schema.guest.email_label );
            } else if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( guest.guest_email ) ) {
                errors.guest_email = messages.email( schema.guest.email_label );
            }

            form.setErrors( ( current ) => ( { ...current, ...errors } ) );
        }

        if ( Object.keys( errors ).length ) {
            focusFirstError();

            return;
        }

        if ( ! applyFilters( 'wpuf.frontend.form.beforeSubmit', true, schema, form.values ) ) {
            return;
        }

        setBusy( true );

        try {
            // A save still in flight must land before the submit clears it on the server.
            await stopProgress();

            const body = payload( true );
            let response;

            if ( 'profile' === schema.form_type ) {
                // Pro registration / profile forms (wpuf/v1/registration/*).
                response = 'profile' === schema.mode
                    ? await api.updateRegistration( schema.id, body )
                    : await api.submitRegistration( schema.id, body );
            } else {
                response = body.post_id && ( 'edit' === schema.mode || draftId )
                    ? await api.updateForm( schema.id, body.post_id, body )
                    : await api.submitForm( schema.id, body );
            }

            setDirty( false );
            leaving.current = afterSubmit( response, schema, ( message ) => {
                setDone( message );
                window.setTimeout( () => root.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } ), 0 );
            } );
        } catch ( e ) {
            if ( e.data && 'login' === e.data.type && e.data.redirect_to ) {
                if ( await loginDialog( { text: e.message } ) ) {
                    window.location.assign( e.data.redirect_to );
                }
            } else {
                showError( e );
            }
        } finally {
            if ( ! leaving.current ) {
                setBusy( false );
            }
        }
    };

    const onDraft = async () => {
        setDraftBusy( true );

        try {
            await stopProgress();

            const response = await api.saveDraft( schema.id, payload( true ) );

            setDraftId( response.post_id );
            setDone( '' );
            doAction( 'wpuf.frontend.form.draftSaved', response, schema );
            setSaved( response.message || __( 'Post Saved', 'wp-user-frontend' ) );
        } catch ( e ) {
            showError( e );
        } finally {
            setDraftBusy( false );
        }
    };

    useEffect( () => {
        if ( ! saved ) {
            return undefined;
        }

        const timer = window.setTimeout( () => setSaved( '' ), 2500 );

        return () => window.clearTimeout( timer );
    }, [ saved ] );

    // Like the classic field: a visible v2 reCAPTCHA keeps the submit disabled until it is solved.
    const captchaSolved = ! schema.needs?.recaptcha_key || form.all.every( ( field ) => 'recaptcha' !== field.template || 'invisible_recaptcha' === field.recaptcha_type || ! form.visible.has( field.name ) || !! form.values[ field.name ] );

    // The classic success box in place of the form (`div.wpuf-success`).
    if ( done ) {
        return <ServerHtml html={ done } className="wpuf-success" slug="success" />;
    }

    if ( ! schema.state?.open ) {
        return <StateCard state={ schema.state || {} } />;
    }

    return (
        <>
            { saved && <span className="wpuf-draft-saved" role="status">{ saved }</span> }
            <FormRenderer
                schema={ schema }
                form={ form }
                guest={ guest }
                setGuest={ setGuest }
                featured={ featured }
                setFeatured={ setFeatured }
                onSubmit={ onSubmit }
                onDraft={ onDraft }
                onDeleteStored={ ( id ) => setDeleted( ( current ) => [ ...current, id ] ) }
                extras={ extraValues }
                setExtra={ setExtra }
                formError={ formError }
                busy={ busy }
                draftBusy={ draftBusy }
                submitAllowed={ ! ( schema.state && schema.state.locked ) && submitAllowed( schema.settings, form.values, schema.saved_names || null ) && captchaSolved }
                // The submit condition hides the submit row while it fails, as Pro's conditional-logic.js does.
                submitHidden={ ! submitAllowed( schema.settings, form.values, schema.saved_names || null ) }
                notice={ notice }
            />
        </>
    );
}
