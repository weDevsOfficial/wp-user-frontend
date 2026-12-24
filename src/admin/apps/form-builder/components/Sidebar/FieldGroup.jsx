import { useDispatch } from '@wordpress/data';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { STORE_NAME } from '../../store';

/**
 * A group of field buttons with a header that opens and closes it.
 *
 * @param {Object}  props
 * @param {Object}  props.section  { id, title, fields, show }
 * @param {boolean} [props.open]   Force open (a search shows every match).
 * @param {*}       props.children Field buttons.
 */
export default function FieldGroup( { section, open, children } ) {
    const { togglePanelSection } = useDispatch( STORE_NAME );

    if ( ! section.fields || section.fields.length === 0 ) {
        return null;
    }

    const shown = open || section.show;
    const listId = `panel-form-field-buttons-${ section.id }`;

    return (
        <div className="panel-form-field-group mb-5">
            <h3 className="m-0">
                { /* A disclosure toggle, not an action: a plain button keeps the heading look. */ }
                <button
                    type="button"
                    aria-expanded={ shown }
                    aria-controls={ listId }
                    disabled={ open }
                    onClick={ () => togglePanelSection( section.id ) }
                    className={ `flex w-full items-center justify-between border-0 bg-transparent p-0 text-left text-xs uppercase tracking-wide font-semibold hover:cursor-pointer hover:text-gray-900 disabled:cursor-default ${ shown ? 'text-gray-700' : 'text-gray-500' }` }
                >
                    { section.title }
                    { shown
                        ? <ChevronDown className="size-4 shrink-0 text-gray-500" aria-hidden="true" />
                        : <ChevronRight className="size-4 shrink-0 text-gray-400" aria-hidden="true" /> }
                </button>
            </h3>
            { shown && (
                <div
                    id={ listId }
                    className="panel-form-field-buttons grid grid-cols-2 gap-2 mt-2.5"
                >
                    { children }
                </div>
            ) }
        </div>
    );
}
