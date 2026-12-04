/**
 * Profile tabs: drag (the builder's @dnd-kit list: mouse, touch, Space +
 * arrows on the handle) or Ctrl/Cmd + arrow keys to reorder, switch a tab on
 * or off and rename it (Pro). Free reorders only; its tabs stay on (develop).
 * Writes `profile_tabs` (on, in order), `profile_tabs_order` (all) and
 * `profile_tabs_labels` (renamed ones).
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ProBadge, TextInput, Toggle } from '@wpuf/components';
import { Check, GripVertical, Pencil, X } from 'lucide-react';

import { SortableList, SortableRow } from './Sortable';

/**
 * @param {Object}   props
 * @param {Object[]} props.tabs     Tab options [{ value, label }].
 * @param {Object}   props.settings Settings.
 * @param {boolean}  props.pro      Pro unlocked.
 * @param {Function} props.onChange ( patch ) => void
 */
export default function TabsEditor( { tabs, settings, pro, onChange } ) {
    const keys = tabs.map( ( tab ) => tab.value );
    const stored = ( settings.profile_tabs_order || [] ).filter( ( key ) => keys.includes( key ) );
    const order = [ ...stored, ...keys.filter( ( key ) => ! stored.includes( key ) ) ];
    const enabled = pro ? ( settings.profile_tabs || [] ) : keys;
    const labels = settings.profile_tabs_labels || {};
    const [ editing, setEditing ] = useState( null );
    const [ draft, setDraft ] = useState( '' );
    const [ announce, setAnnounce ] = useState( '' );

    const labelOf = ( key ) => labels[ key ] || tabs.find( ( tab ) => tab.value === key )?.label || key;

    const write = ( nextOrder, nextEnabled = enabled ) => onChange( {
        profile_tabs_order: nextOrder,
        profile_tabs: nextOrder.filter( ( key ) => nextEnabled.includes( key ) ),
    } );

    const move = ( from, to ) => {
        if ( to < 0 || to >= order.length || from === to ) {
            return;
        }

        const next = [ ...order ];
        const [ item ] = next.splice( from, 1 );

        next.splice( to, 0, item );
        write( next );
        /* translators: 1: tab name, 2: position, 3: number of tabs */
        setAnnounce( sprintf( __( '%1$s moved to position %2$d of %3$d', 'wp-user-frontend' ), labelOf( item ), to + 1, next.length ) );
    };

    const saveLabel = ( key ) => {
        const next = { ...labels };
        const value = draft.trim();

        if ( value && value !== tabs.find( ( tab ) => tab.value === key )?.label ) {
            next[ key ] = value;
        } else {
            delete next[ key ];
        }

        onChange( { profile_tabs_labels: next } );
        setEditing( null );
    };

    return (
        <div>
            <SortableList ids={ order } onMove={ move }>
            <ul className="m-0 flex list-none flex-col gap-2 p-0" aria-label={ __( 'Profile tabs. Use Ctrl or Cmd with the arrow keys to reorder.', 'wp-user-frontend' ) }>
                { order.map( ( key, index ) => (
                    <SortableRow
                        key={ key }
                        id={ key }
                        disabled={ editing === key }
                        onKeyDown={ ( event ) => {
                            if ( ( event.ctrlKey || event.metaKey ) && [ 'ArrowUp', 'ArrowDown' ].includes( event.key ) ) {
                                event.preventDefault();
                                move( index, index + ( 'ArrowUp' === event.key ? -1 : 1 ) );
                            }
                        } }
                        className={ ( dragging ) => `flex items-center gap-3 rounded-md border border-solid bg-white px-3 py-2.5 ${ dragging ? 'border-primary shadow-lg' : 'border-gray-200' }` }
                    >
                        { ( handle ) => (
                        <>
                        <button
                            type="button"
                            { ...handle }
                            className="cursor-grab touch-none border-0 bg-transparent p-0 text-gray-400 hover:text-gray-700 active:cursor-grabbing"
                            /* translators: 1: tab name, 2: position, 3: number of tabs */
                            aria-label={ sprintf( __( 'Reorder %1$s, position %2$d of %3$d', 'wp-user-frontend' ), labelOf( key ), index + 1, order.length ) }
                        >
                            <GripVertical size={ 16 } aria-hidden="true" />
                        </button>

                        { editing === key ? (
                            <span className="flex flex-1 items-center gap-2">
                                <TextInput
                                    value={ draft }
                                    onChange={ setDraft }
                                    autoFocus
                                    className="h-8 max-w-xs text-sm"
                                    aria-label={ __( 'Tab name', 'wp-user-frontend' ) }
                                    onKeyDown={ ( event ) => {
                                        if ( 'Enter' === event.key ) {
                                            event.preventDefault();
                                            saveLabel( key );
                                        } else if ( 'Escape' === event.key ) {
                                            setEditing( null );
                                        }
                                    } }
                                />
                                <button type="button" onClick={ () => saveLabel( key ) } className="cursor-pointer border-0 bg-transparent p-1 text-primary" aria-label={ __( 'Save name', 'wp-user-frontend' ) }><Check size={ 16 } aria-hidden="true" /></button>
                                <button type="button" onClick={ () => setEditing( null ) } className="cursor-pointer border-0 bg-transparent p-1 text-gray-500" aria-label={ __( 'Cancel', 'wp-user-frontend' ) }><X size={ 16 } aria-hidden="true" /></button>
                            </span>
                        ) : (
                            <span className="flex flex-1 items-center gap-2 text-sm font-medium text-gray-900">
                                { labelOf( key ) }
                                { pro ? (
                                    <button
                                        type="button"
                                        onClick={ () => {
                                            setDraft( labelOf( key ) );
                                            setEditing( key );
                                        } }
                                        className="cursor-pointer border-0 bg-transparent p-1 text-gray-400 hover:text-gray-700"
                                        /* translators: %s: tab name */
                                        aria-label={ sprintf( __( 'Rename %s', 'wp-user-frontend' ), labelOf( key ) ) }
                                    >
                                        <Pencil size={ 14 } aria-hidden="true" />
                                    </button>
                                ) : null }
                            </span>
                        ) }

                        { ! pro && 'about' !== key && <ProBadge utm="wpuf-user-directory-tab-names" size="sm" /> }
                        <Toggle
                            value={ enabled.includes( key ) }
                            checkedValue={ true }
                            uncheckedValue={ false }
                            disabled={ ! pro }
                            onChange={ ( on ) => write( order, on ? [ ...enabled, key ] : enabled.filter( ( item ) => item !== key ) ) }
                            /* translators: %s: tab name */
                            aria-label={ sprintf( __( 'Show the %s tab', 'wp-user-frontend' ), labelOf( key ) ) }
                        />
                        </>
                        ) }
                    </SortableRow>
                ) ) }
            </ul>
            </SortableList>
            <span className="sr-only" aria-live="polite">{ announce }</span>
        </div>
    );
}
