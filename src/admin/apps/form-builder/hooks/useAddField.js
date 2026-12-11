import { useCallback } from '@wordpress/element';
import { useDispatch, useRegistry } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { STORE_NAME } from '../store';
import { createField, isFieldSingleInstance, containsField } from '../utils/fieldUtils';
import { showOops } from '../common/BuilderDialogs';
import { builderData } from '../utils/boot';

/**
 * Bring a newly added field into view and give it focus (a field added at the
 * end of a long form landed out of sight).
 *
 * @param {number} id Field id.
 */
function reveal( id ) {
    window.requestAnimationFrame( () => {
        const row = document.querySelector( `#form-preview-stage [data-field-id="${ id }"]` );

        if ( row ) {
            row.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
            row.focus( { preventScroll: true } );
        }
    } );
}

/**
 * Add a palette field to the form: single-instance check, new field, insert
 * position. Used by the palette (click) and the stage (drop at a position).
 * The custom field hint is inline under "Show Data in Post" (no pop-up on each add).
 *
 * @return {Function} `( template, dropIndex? ) => void`
 */
export default function useAddField() {
    // Read at add time: subscribing re-rendered every seam and tile on each edit.
    const registry = useRegistry();
    const { addField, setIndexToInsert } = useDispatch( STORE_NAME );

    const handleAddField = useCallback( ( template, dropIndex ) => {
        const store = registry.select( STORE_NAME );
        const formFields = store.getFormFields();

        // Single-instance check
        if ( isFieldSingleInstance( template, builderData().wpuf_single_objects || [] ) && containsField( formFields, template ) ) {
            showOops( __( 'You already have this field in the form', 'wp-user-frontend' ) );
            return;
        }

        const field = createField( template, store.getFieldSettings(), formFields );

        if ( ! field ) {
            return;
        }

        // A click appends (or uses the pending insert index); a drop on the stage
        // passes its position, as develop's add_form_field did per event type.
        let insertAt = dropIndex;
        if ( undefined === insertAt ) {
            const indexToInsert = store.getIndexToInsert();
            insertAt = indexToInsert === 0 ? formFields.length : indexToInsert;
        }
        addField( field, insertAt );
        setIndexToInsert( 0 );
        reveal( field.id );
    }, [ registry, addField, setIndexToInsert ] );

    return handleAddField;
}
