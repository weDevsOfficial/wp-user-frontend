import { useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { TextInput } from '@wpuf/components';
import SettingHelpText from './SettingHelpText';
import { STORE_NAME } from '../../../store';
import { fieldMetaKeyProblem } from '../../../utils/saveValidation';

// The Events Calendar reads these exact, case-sensitive keys (_EventCost, _VenueCity, ...).
const INTEGRATION_KEY = /^_(Event|Venue|Organizer)[A-Z]/;

/**
 * Text meta input for field settings (Vue field-text-meta), on the shared
 * TextInput wrapper (4.4c).
 *
 * Read-only when the option declares it (`is_read_only`), as develop: a saved
 * field's meta key can be renamed (owner 2026-10-05). A field already mapped
 * to an Events Calendar key stays locked (#1802). A field stored without
 * `is_new` (very old forms) keeps its key: the store ignores a rename there
 * (as develop), so the input says so instead of dropping what is typed.
 * An empty or repeated key is flagged here, not only at save.
 */
export default function TextMetaInput( { optionField, field, value, onChange } ) {
    // The key the field had when its options opened, so typing a key does not lock the input midway.
    const [ opened, setOpened ] = useState( { id: field?.id, key: value } );

    if ( opened.id !== field?.id ) {
        setOpened( { id: field?.id, key: value } );
    }

    const fieldId = field?.id;
    const problem = useSelect( ( select ) => ( fieldId ? fieldMetaKeyProblem( select( STORE_NAME ).getFormFields(), fieldId ) : null ), [ fieldId ] );

    const isIntegrationKey = 'string' === typeof opened.key && INTEGRATION_KEY.test( opened.key );
    const isLocked = !! field && ! field.is_new && ! isIntegrationKey && ! optionField.is_read_only;
    const isReadOnly = !! optionField.is_read_only || isIntegrationKey || isLocked;
    const hintId = `${ optionField.name }-meta-hint`;

    return (
        <div className="panel-field-opt panel-field-opt-text panel-field-opt-text-meta">
            <div className="flex">
                <label
                    htmlFor={ optionField.name }
                    className="wpuf-option-field-title text-gray-700 font-medium"
                >
                    { optionField.title }
                </label>
                <SettingHelpText text={ optionField.help_text } />
            </div>
            <TextInput
                id={ optionField.name }
                value={ value ?? '' }
                // Meta keys must be valid identifiers: no spaces or special
                // characters (they break the field wrapper CSS class and the
                // input id / label "for" association). Case is kept, because
                // integrations rely on case-sensitive keys such as _EventCost.
                onChange={ ( next ) => onChange( next.replace( /\W/g, '_' ) ) }
                readOnly={ isReadOnly }
                aria-invalid={ problem ? true : undefined }
                aria-describedby={ problem || isLocked ? hintId : undefined }
                className="w-full"
            />
            { problem && (
                <p id={ hintId } className="mt-1 text-xs text-red-600" role="status">
                    { 'missing' === problem
                        ? __( 'Add a meta key: the value is saved under it.', 'wp-user-frontend' )
                        : __( 'Another field uses this meta key. Use a different one, or one of them will overwrite the other.', 'wp-user-frontend' ) }
                </p>
            ) }
            { ! problem && isLocked && (
                <p id={ hintId } className="mt-1 text-xs text-gray-500">
                    { __( 'This field was saved before meta keys could be changed here. Its key stays as it is.', 'wp-user-frontend' ) }
                </p>
            ) }
            { isIntegrationKey && (
                <p className="mt-1 text-xs text-gray-500">
                    { __( 'This meta key is used by The Events Calendar and can not be changed.', 'wp-user-frontend' ) }
                </p>
            ) }
        </div>
    );
}
