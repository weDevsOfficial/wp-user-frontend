import { useCallback } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { STORE_NAME } from '../store';
import { createField, isFieldSingleInstance, containsField } from '../utils/fieldUtils';
import { showOops } from '../common/BuilderDialogs';

/**
 * Add a palette field to the form: single-instance check, new field, insert
 * position. Used by the palette (click) and the stage (drop at a position).
 * The custom field hint is inline under "Show Data in Post" (no pop-up on each add).
 *
 * @return {Function} `( template, dropIndex? ) => void`
 */
export default function useAddField() {
    const { fieldSettings, formFields, indexToInsert } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            fieldSettings: store.getFieldSettings(),
            formFields: store.getFormFields(),
            indexToInsert: store.getIndexToInsert(),
        };
    }, [] );

    const { addField, setIndexToInsert } = useDispatch( STORE_NAME );

    const data = window.wpuf_form_builder || {};
    const singleObjects = data.wpuf_single_objects || [];

    const handleAddField = useCallback( ( template, dropIndex ) => {
        // Single-instance check
        if ( isFieldSingleInstance( template, singleObjects ) && containsField( formFields, template ) ) {
            showOops( __( 'You already have this field in the form', 'wp-user-frontend' ) );
            return;
        }

        const field = createField( template, fieldSettings, formFields );

        if ( ! field ) {
            return;
        }

        // A click appends (or uses the pending insert index); a drop on the stage
        // passes its position, as develop's add_form_field did per event type.
        let insertAt = dropIndex;
        if ( undefined === insertAt ) {
            insertAt = indexToInsert === 0 ? formFields.length : indexToInsert;
        }
        addField( field, insertAt );
        setIndexToInsert( 0 );
    }, [ formFields, fieldSettings, indexToInsert, singleObjects, addField, setIndexToInsert ] );

    return handleAddField;
}
