import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { STORE_NAME } from '../../store';
import { EyeOff } from 'lucide-react';
import FieldActions from './FieldActions';

const CHIP = 'min-w-0 truncate rounded border border-solid border-gray-200 bg-gray-50 px-1.5 py-0.5 font-mono text-xs text-gray-800';

/**
 * Hidden fields are hidden on the stage, so they are listed under it with their
 * key and value and the field actions, as develop's builder stage did.
 */
export default function HiddenFieldsList() {
    const { formFields, editingFieldId } = useSelect( ( select ) => ( {
        formFields: select( STORE_NAME ).getFormFields(),
        editingFieldId: select( STORE_NAME ).getEditingFieldId(),
    } ), [] );

    const hidden = formFields
        .map( ( field, index ) => ( { field, index } ) )
        .filter( ( { field } ) => 'custom_hidden_field' === field.template );

    const { openFieldSettings } = useDispatch( STORE_NAME );

    if ( ! hidden.length ) {
        return null;
    }

    return (
        <div className="border-t border-dashed border-gray-300 mt-2">
            <h4 className="mt-4 mb-0 text-sm font-semibold text-gray-700">{ __( 'Hidden Fields', 'wp-user-frontend' ) }</h4>
            <ul className="wpuf-form">
                { hidden.map( ( { field, index } ) => {
                    const isEditing = parseInt( editingFieldId ) === parseInt( field.id );

                    return (
                        // A click on the row opens its options, as on any other row (the Edit
                        // button is the keyboard way).
                        // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions
                        <li
                            key={ field.id }
                            data-testid="hidden-field"
                            className="field-items group group/hidden-fields m-0! p-0! hover:cursor-pointer"
                            data-field-id={ field.id }
                            onClick={ ( event ) => ! event.target.closest( '.field-buttons' ) && openFieldSettings( field.id ) }
                        >
                            <div className={ `flex rounded-t-lg border-t border-r border-l border-dashed group-hover/hidden-fields:border-primaryHover group-hover/hidden-fields:bg-primary/5 ${ isEditing ? 'bg-primary/5 border-primaryHover' : 'border-transparent' }` }>
                                { /* A light card like the other rows: what the hidden field stores, readable at a glance. */ }
                                <div className="m-4 flex w-full min-w-0 items-center gap-2 rounded-lg border border-solid border-gray-200 bg-white px-4 py-2.5 text-sm text-gray-600">
                                    <EyeOff className="size-4 shrink-0 text-gray-400" aria-hidden="true" />
                                    <span className="shrink-0">{ __( 'Key', 'wp-user-frontend' ) }</span>
                                    <code className={ CHIP }>{ field.name }</code>
                                    <span className="ms-2 shrink-0">{ __( 'Value', 'wp-user-frontend' ) }</span>
                                    { '' !== String( field.meta_value ?? '' )
                                        ? <code className={ CHIP }>{ field.meta_value }</code>
                                        : <span className="italic text-gray-400">{ __( 'empty', 'wp-user-frontend' ) }</span> }
                                </div>
                            </div>
                            <FieldActions field={ field } index={ index } showMove={ false } />
                        </li>
                    );
                } ) }
            </ul>
        </div>
    );
}
