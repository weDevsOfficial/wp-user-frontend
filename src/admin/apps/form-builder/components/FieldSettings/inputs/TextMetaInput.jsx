import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { TextInput } from '@wpuf/components';
import SettingHelpText from './SettingHelpText';

// The Events Calendar reads these exact, case-sensitive keys (_EventCost, _VenueCity, ...).
const INTEGRATION_KEY = /^_(Event|Venue|Organizer)[A-Z]/;

/**
 * Text meta input for field settings (Vue field-text-meta), on the shared
 * TextInput wrapper (4.4c).
 *
 * Read-only when the option declares it (`is_read_only`), as develop: a saved
 * field's meta key can be renamed (owner 2026-10-05). A field already mapped
 * to an Events Calendar key stays locked (#1802).
 */
export default function TextMetaInput( { optionField, field, value, onChange } ) {
    // The key the field had when its options opened, so typing a key does not lock the input midway.
    const [ opened, setOpened ] = useState( { id: field?.id, key: value } );

    if ( opened.id !== field?.id ) {
        setOpened( { id: field?.id, key: value } );
    }

    const isIntegrationKey = 'string' === typeof opened.key && INTEGRATION_KEY.test( opened.key );
    const isReadOnly = !! optionField.is_read_only || isIntegrationKey;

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
                className="w-full"
            />
            { isIntegrationKey && (
                <p className="mt-1 text-xs text-gray-500">
                    { __( 'This meta key is used by The Events Calendar and can not be changed.', 'wp-user-frontend' ) }
                </p>
            ) }
        </div>
    );
}
