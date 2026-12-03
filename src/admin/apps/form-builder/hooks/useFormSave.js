import { useState, useCallback, useEffect } from '@wordpress/element';
import { dispatch, select as selectStore, useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { STORE_NAME } from '../store';
import { stripSessionIds } from '../store/reducer';
import { fireBeforeSave, fireAfterSave } from '../extensions/hooks';
import { showToast } from '../common/Toast';
import { openSaveValidationError } from '../common/BuilderDialogs';
import { dialogs } from '@wpuf/components';
import { getLegacySettingsPayload } from '../common/LegacySlot';
import { request, restPath } from '@wpuf/api';
import { setPendingClean } from '../common/saveState';
import { withShownFirstOptions } from '../components/Settings/shownFirstOptions';
import { isOn, validateFieldMetaKeys, validatePaymentSettings, validateRequiredFields, validateShortcodeFields } from '../utils/saveValidation';
import { findSettingDef, invalidRequiredSettings, invalidSettingsMessage } from '../utils/requiredSettings';
import { isFieldShown } from '../components/Settings/useFieldDependencies';
import { setRouteQuery } from '../../../app/client';

// One save at a time for the whole builder: every caller of this hook (the header
// Save, an add-on's own button) is a separate instance with its own `isSaving`.
let saveInFlight = false;
// Every instance shows the same busy state (each button says "Saving").
const savingListeners = new Set();
const setSaving = ( value ) => {
    saveInFlight = value;
    savingListeners.forEach( ( listener ) => listener( value ) );
};

/**
 * Ask whether to save over a copy saved elsewhere since the builder loaded.
 *
 * @return {Promise<boolean>} Overwrite.
 */
const confirmOverwrite = () => dialogs.confirm( {
    title: __( 'This form was changed elsewhere', 'wp-user-frontend' ),
    message: __( 'Someone saved this form in another window or tab after you opened it. Saving now replaces those changes with yours. To keep them, cancel and reload the page.', 'wp-user-frontend' ),
    confirmText: __( 'Overwrite', 'wp-user-frontend' ),
    cancelText: __( 'Cancel', 'wp-user-frontend' ),
} );

// The form as stored, per builder boot data (the admin app swaps it per form):
// a problem the stored form already has does not block its re-save.
const storedForms = new WeakMap();
const storedForm = () => {
    const data = window.wpuf_form_builder || {};

    if ( ! storedForms.has( data ) ) {
        storedForms.set( data, { fields: data.form_fields || [], settings: data.form_settings || {}, title: ( data.post || {} ).post_title || '' } );
    }

    return storedForms.get( data );
};

// Event FormBuilder (tab) and FormSettings (section) follow to show a problem.
export const REVEAL_EVENT = 'wpuf-form-builder-reveal';

/**
 * The settings section (e.g. `payment_settings`) a setting sits in.
 *
 * @param {Object} items Builder settings items.
 * @param {string} key   Setting key.
 *
 * @return {string} Section key, '' when not found.
 */
function sectionOf( items, key ) {
    for ( const top of Object.values( items || {} ) ) {
        for ( const [ section, data ] of Object.entries( top || {} ) ) {
            // Sections of direct fields (Payment Settings) hold the key itself.
            if ( ( data && data[ key ] ) || findSettingDef( data, key ) ) {
                return section;
            }
        }
    }

    return '';
}

/**
 * After a refused save: open the tab / section (or the field's options) the
 * problem is in, mark its input invalid until the next edit and focus it.
 *
 * @param {Object} args
 * @param {string} [args.setting] Setting key (Settings tab).
 * @param {*}      [args.fieldId] Field id (Form Editor, field options).
 * @param {string} args.inputId   Id (or `[key]` name suffix) of the input.
 */
function revealProblem( { setting, fieldId, inputId } ) {
    const section = setting ? sectionOf( ( window.wpuf_form_builder || {} ).settings_items, setting ) : '';
    const tab = setting ? 'form-settings' : 'form-editor';

    // A Settings tab mounted later opens the section from the route query.
    if ( section ) {
        setRouteQuery( { tab: 'settings', section } );
    }

    window.dispatchEvent( new window.CustomEvent( REVEAL_EVENT, { detail: { tab, section } } ) );

    if ( fieldId ) {
        dispatch( STORE_NAME ).openFieldSettings( fieldId );
    }

    // After the tab / section / panel rendered.
    setTimeout( () => {
        const root = document.getElementById( 'wpuf-form-builder' ) || document;
        const id = window.CSS && window.CSS.escape ? window.CSS.escape( inputId ) : inputId;
        const input = root.querySelector( `#${ id }` ) || root.querySelector( `[id$="[${ inputId }]"], [name$="[${ inputId }]"]` );

        if ( ! input ) {
            return;
        }

        input.setAttribute( 'aria-invalid', 'true' );
        input.addEventListener( 'input', () => input.removeAttribute( 'aria-invalid' ), { once: true } );
        input.scrollIntoView( { block: 'center' } );
        input.focus();
    }, 300 );
}

/**
 * Hook for handling form save over REST (`wpuf/v1/admin/forms/{id}`).
 *
 * Sends form_fields, notifications, and form_settings as JSON from the React store.
 * Also serializes remaining PHP form elements (nonce, post_id) via FormData
 * (Builder\FormSave hands them to the `wpuf_form_builder_save_form` listeners).
 *
 * @return {Object} { isSaving, saveForm }
 */
export default function useFormSave() {
    const [ isSaving, setIsSaving ] = useState( saveInFlight );

    useEffect( () => {
        savingListeners.add( setIsSaving );

        return () => savingListeners.delete( setIsSaving );
    }, [] );

    const { formFields, notifications, settings, formType, isDirty } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            formFields: store.getFormFields(),
            notifications: store.getNotifications(),
            settings: store.getSettings(),
            formType: store.getFormType(),
            isDirty: store.getIsDirty(),
        };
    }, [] );

    const { markClean, setFormFields, setFormSettings, setCurrentPanel } = useDispatch( STORE_NAME );

    const saveForm = useCallback( () => {
        if ( isSaving || saveInFlight ) {
            return;
        }

        const stored = storedForm();
        const titleInput = document.querySelector( '#wpuf-form-builder [name="post_title"]' );

        // A form needs a name (a form stored without one still re-saves).
        if ( titleInput && ! String( titleInput.value || '' ).trim() && String( stored.title ).trim() ) {
            openSaveValidationError( __( 'Give the form a name before saving.', 'wp-user-frontend' ), formType );
            return;
        }

        // Registration forms need the e-mail field (a stored form without one still
        // re-saves); a post form without title, content or excerpt only gets a warning.
        const requiredError = validateRequiredFields( formFields, formType );

        if ( requiredError && 'wpuf_profile' === formType && ! ( stored.fields.length && validateRequiredFields( stored.fields, formType ) ) ) {
            openSaveValidationError( requiredError, formType );
            return;
        }

        if ( requiredError && 'wpuf_profile' !== formType ) {
            showToast( requiredError, 'warning' );
        }

        const metaFields = [];
        const metaError = validateFieldMetaKeys( formFields, metaFields, stored.fields );

        if ( metaError ) {
            openSaveValidationError( metaError, formType ).then( () => revealProblem( { fieldId: metaFields[ 0 ], inputId: 'name' } ) );
            return;
        }

        const shortcodeFields = [];
        const shortcodeError = validateShortcodeFields( formFields, shortcodeFields );

        if ( shortcodeError ) {
            openSaveValidationError( shortcodeError, formType ).then( () => revealProblem( { fieldId: shortcodeFields[ 0 ], inputId: 'shortcode' } ) );
            return;
        }

        // Selects shown with develop's first option are stored (and validated) with
        // it on an edited save; an untouched save changes nothing stored (G3).
        const saveSettings = isDirty ? withShownFirstOptions( settings, ( window.wpuf_form_builder || {} ).settings_items ) : settings;

        // Required settings left empty (button texts, redirect page / URL / message,
        // registration e-mails): say which and where instead of storing them empty.
        const items = ( window.wpuf_form_builder || {} ).settings_items || {};
        // Settings the stored form already has empty or wrong do not block its re-save.
        const storedInvalid = invalidRequiredSettings( { settings: stored.settings, formType, items, isVisible: ( key ) => isFieldShown( key, stored.settings ) } ).map( ( item ) => item.key );
        const invalidSettings = invalidRequiredSettings( {
            settings: saveSettings,
            formType,
            items,
            isVisible: ( key ) => isFieldShown( key, saveSettings ),
        } ).filter( ( item ) => ! storedInvalid.includes( item.key ) );

        if ( invalidSettings.length ) {
            openSaveValidationError( invalidSettingsMessage( invalidSettings ), formType ).then( () => revealProblem( { setting: invalidSettings[ 0 ].key, inputId: invalidSettings[ 0 ].key } ) );
            return;
        }

        // Client-side payment validation
        const paymentError = validatePaymentSettings( saveSettings );

        if ( paymentError ) {
            const costKey = 'enable_pay_per_post' === saveSettings.choose_payment_option ? 'pay_per_post_cost' : 'fallback_ppp_cost';

            openSaveValidationError( paymentError, formType ).then( () => revealProblem( { setting: costKey, inputId: costKey } ) );
            return;
        }

        fireBeforeSave();
        setSaving( true );

        const formElement = document.getElementById( 'wpuf-form-builder' );

        if ( ! formElement ) {
            setSaving( false );
            return;
        }

        // Serialize remaining PHP form elements (nonce, post_id, etc.)
        const formData = new URLSearchParams( new FormData( formElement ) ).toString();

        // Settings other plugins printed on the builder hooks (legacy slots).
        const legacy = getLegacySettingsPayload();

        const formId = parseInt( new FormData( formElement ).get( 'wpuf_form_id' ), 10 ) || 0;

        // What this save sends: edits made while it runs (the canvas and the
        // settings stay editable) must not be replaced by the response or
        // marked clean.
        const titleOf = () => ( formElement.querySelector( '[name="post_title"]' ) || {} ).value;
        const sent = { formFields, settings, notifications, title: titleOf() };
        const unchanged = () => {
            const store = selectStore( STORE_NAME );

            return store.getFormFields() === sent.formFields
                && store.getSettings() === sent.settings
                && store.getNotifications() === sent.notifications
                && titleOf() === sent.title;
        };

        const send = ( overwrite ) => request( restPath( 'wpuf/v1', `/admin/forms/${ formId }` ), {
            method: 'POST',
            data: {
                // The form's modified time this builder loaded or last saved: the server
                // refuses a save over a newer copy (another tab, another user) unless told to overwrite.
                modified: ( window.wpuf_form_builder || {} ).form_modified || '',
                overwrite: overwrite ? '1' : '',
                form_data: formData,
                form_fields: JSON.stringify( stripSessionIds( formFields ) ),
                notifications: JSON.stringify( notifications ),
                settings: JSON.stringify( saveSettings ),
                touched: isDirty ? '1' : '',
                legacy_settings: legacy.data,
                legacy_settings_keys: JSON.stringify( legacy.keys ),
            },
        } )
            .then( ( body ) => {
                const response = body && body.data ? body.data : {};
                const keep = unchanged();

                if ( response.modified && window.wpuf_form_builder ) {
                    window.wpuf_form_builder.form_modified = response.modified;
                }

                if ( keep && response.form_fields ) {
                    setFormFields( response.form_fields );
                }

                // What is stored now: the next save is checked against it.
                storedForms.set( window.wpuf_form_builder || {}, {
                    fields: response.form_fields || sent.formFields,
                    settings: response.form_settings || saveSettings,
                    title: sent.title || '',
                } );

                if ( keep && response.form_settings ) {
                    setFormSettings( response.form_settings );
                }

                if ( keep ) {
                    // The saved copies above are the new baseline: compare
                    // later edits with them, or the form never turns clean.
                    const store = selectStore( STORE_NAME );

                    sent.formFields = store.getFormFields();
                    sent.settings = store.getSettings();
                }

                setSaving( false );
                setCurrentPanel( 'form-fields-v4-1' );

                setPendingClean( new Promise( ( resolve ) => {
                    setTimeout( () => {
                        if ( keep && unchanged() ) {
                            markClean();
                        }
                        resolve();
                    }, 500 );
                } ) );

                showToast( __( 'Saved form data', 'wp-user-frontend' ) );
                fireAfterSave();
            } )
            .catch( async ( error ) => {
                if ( error && 'wpuf_form_conflict' === error.code && ! overwrite ) {
                    if ( await confirmOverwrite() ) {
                        return send( true );
                    }

                    setSaving( false );
                    return;
                }

                setSaving( false );

                if ( error && 'string' === typeof error.message && error.status ) {
                    showToast( error.message, 'error' );
                } else {
                    showToast( __( 'Something went wrong saving the form.', 'wp-user-frontend' ), 'error' );
                }
            } );

        send( false );
    }, [ isSaving, formFields, notifications, settings, isDirty, markClean, setFormFields, setFormSettings, setCurrentPanel ] );

    return { isSaving, saveForm };
}
