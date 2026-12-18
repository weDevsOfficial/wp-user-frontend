/**
 * Vertical drag-to-reorder list on the form builder's @dnd-kit setup
 * (OptionDataInput): mouse / touch after 4px, the keyboard sensor on the
 * handle (Space to lift, arrows to move, Space to drop, Escape to cancel),
 * rows slide out of the way while dragging.
 *
 * @since WPUF_SINCE
 */
import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors } from '@dnd-kit/core';
import { SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';

/**
 * @param {Object}   props
 * @param {Array}    props.ids      Row ids in order.
 * @param {Function} props.onMove   ( from, to ) => void
 * @param {*}        props.children Rows (SortableRow).
 */
export function SortableList( { ids, onMove, children } ) {
    const keys = ids.map( String );
    const sensors = useSensors(
        useSensor( PointerSensor, { activationConstraint: { distance: 4 } } ),
        useSensor( KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates } )
    );

    return (
        <DndContext
            sensors={ sensors }
            collisionDetection={ closestCenter }
            onDragEnd={ ( { active, over } ) => over && active.id !== over.id && onMove( keys.indexOf( String( active.id ) ), keys.indexOf( String( over.id ) ) ) }
        >
            <SortableContext items={ keys } strategy={ verticalListSortingStrategy }>{ children }</SortableContext>
        </DndContext>
    );
}

/**
 * One `<li>`; `children( handleProps, dragging )` puts the handle props on the grip button.
 *
 * @param {Object}   props
 * @param {*}        props.id        Row id.
 * @param {Function} props.className ( dragging ) => classes
 * @param {boolean}  [props.disabled] No dragging (a row being edited).
 * @param {Function} [props.onKeyDown] Extra keys on the handle (Ctrl/Cmd + arrows).
 * @param {Function} props.children  ( handleProps, dragging ) => node
 */
export function SortableRow( { id, className, disabled = false, onKeyDown, children } ) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable( { id: String( id ), disabled } );
    const handle = {
        ...attributes,
        ...listeners,
        ref: setActivatorNodeRef,
        onKeyDown: ( event ) => {
            onKeyDown?.( event );

            if ( ! event.defaultPrevented ) {
                listeners?.onKeyDown?.( event );
            }
        },
    };

    return (
        <li
            ref={ setNodeRef }
            style={ { transform: CSS.Translate.toString( transform ), transition, position: 'relative', zIndex: isDragging ? 20 : undefined } }
            className={ className( isDragging ) }
        >
            { children( handle, isDragging ) }
        </li>
    );
}
