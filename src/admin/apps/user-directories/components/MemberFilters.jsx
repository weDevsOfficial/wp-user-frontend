/**
 * The two filter settings of a directory (Pro): PreFilters decide who is listed at all, VisitorFilters
 * which filters visitors get, in which order and with which options. The fields come from every
 * registration form of the site, with the role and the registration date (`facet_fields`).
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Checkbox, MultiSelect, Select, TextInput } from '@wpuf/components';
import { ChevronDown, GripVertical, Plus, Trash2 } from 'lucide-react';

import { allowedChoices, ends, isFilterKey, move, range, toEntry, withChoices } from './filterSettings';
import { SortableList, SortableRow } from './Sortable';

const CUSTOM = '__custom';
const KEY_HELP = __( 'This key can not be used. Use letters, numbers, _ and -. Internal and secret keys are never listed.', 'wp-user-frontend' );
const trash = 'cursor-pointer border-0 bg-transparent p-1 text-gray-400 hover:text-red-600';

const keyed = ( fields ) => Object.fromEntries( fields.map( ( field ) => [ field.key, field ] ) );
const asOptions = ( fields ) => [ ...fields.map( ( field ) => ( { value: field.key, label: field.label } ) ), { value: CUSTOM, label: __( 'Custom meta key…', 'wp-user-frontend' ) } ];

/** Two ends of a number or date. */
function RangeInputs( { type, value, onChange } ) {
    const separator = 'date' === type ? ':' : '-';
    const [ from, to ] = ends( value, separator );

    return (
        <div className="flex items-center gap-2">
            <TextInput type={ type } className="w-full min-w-0" value={ from } placeholder={ __( 'Min', 'wp-user-frontend' ) } aria-label={ __( 'From', 'wp-user-frontend' ) } onChange={ ( next ) => onChange( range( next, to, separator ) ) } />
            <span className="text-gray-400" aria-hidden="true">–</span>
            <TextInput type={ type } className="w-full min-w-0" value={ to } placeholder={ __( 'Max', 'wp-user-frontend' ) } aria-label={ __( 'To', 'wp-user-frontend' ) } onChange={ ( next ) => onChange( range( from, next, separator ) ) } />
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {Object[]} props.fields   { key, label, type, choices }
 * @param {Object[]} props.rows     { field, value, match? }
 * @param {Function} props.onChange ( rows ) => void
 */
export function PreFilters( { fields, rows, onChange } ) {
    const byKey = keyed( fields );
    const setRow = ( index, patch ) => onChange( rows.map( ( row, at ) => ( at === index ? { ...row, ...patch } : row ) ) );
    const label = __( 'Value', 'wp-user-frontend' );

    const control = ( row, index ) => {
        const field = byKey[ row.field ];
        const set = ( value ) => setRow( index, { value } );
        // A saved option that left the form stays, so that the admin can see and take it out.
        const saved = ( list ) => [ ...( field?.choices || [] ), ...list.filter( ( value ) => value && ! field.choices.some( ( choice ) => choice.value === value ) ).map( ( value ) => ( { value, label: sprintf( /* translators: %s: option name */ __( '%s (no longer in the form)', 'wp-user-frontend' ), value ) } ) ) ];

        if ( 'select' === field?.type ) {
            return <Select className="w-full" searchable={ field.choices.length > 10 } options={ saved( [ row.value ] ) } value={ row.value || '' } placeholder={ label } onChange={ set } aria-label={ label } />;
        }

        if ( 'multiselect' === field?.type ) {
            const picked = String( row.value || '' ).split( ',' ).filter( Boolean );

            return <MultiSelect options={ saved( picked ) } value={ picked } placeholder={ __( 'Any of…', 'wp-user-frontend' ) } onChange={ ( values ) => set( values.join( ',' ) ) } />;
        }

        if ( 'number' === field?.type || 'date' === field?.type ) {
            return <RangeInputs type={ field.type } value={ row.value } onChange={ set } />;
        }

        return (
            <div className="flex gap-2">
                <Select className="w-32 shrink-0" options={ [ { value: '', label: __( 'Is', 'wp-user-frontend' ) }, { value: 'contains', label: __( 'Contains', 'wp-user-frontend' ) } ] } value={ row.match || '' } onChange={ ( match ) => setRow( index, { match } ) } aria-label={ __( 'Match', 'wp-user-frontend' ) } />
                <TextInput className="w-full min-w-0" value={ row.value || '' } placeholder={ label } maxLength={ 100 } onChange={ set } aria-label={ label } />
            </div>
        );
    };

    return (
        <div className="flex max-w-2xl flex-col gap-3">
            { rows.map( ( row, index ) => {
                const custom = row.custom || ( !! row.field && ! byKey[ row.field ] );

                return (
                    <div key={ index } className="flex items-start gap-2 rounded-md border border-solid border-gray-200 p-3">
                        <div className="grid min-w-0 flex-1 gap-2 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <Select className="w-full" searchable options={ asOptions( fields ) } value={ custom ? CUSTOM : row.field || '' } placeholder={ __( 'Choose a field', 'wp-user-frontend' ) } onChange={ ( key ) => setRow( index, { field: CUSTOM === key ? '' : key, custom: CUSTOM === key, value: '', match: '' } ) } aria-label={ __( 'Field', 'wp-user-frontend' ) } />
                                { custom && <TextInput className="w-full" value={ row.field || '' } placeholder="meta_key" onChange={ ( field ) => setRow( index, { field: field.trim(), custom: true } ) } aria-label={ __( 'Meta key', 'wp-user-frontend' ) } aria-invalid={ !! row.field && ! isFilterKey( row.field ) } /> }
                                { custom && row.field && ! isFilterKey( row.field ) && <p className="m-0 text-xs text-red-600" role="alert">{ KEY_HELP }</p> }
                            </div>
                            <div className="min-w-0">{ control( row, index ) }</div>
                        </div>
                        <button type="button" onClick={ () => onChange( rows.filter( ( _, at ) => at !== index ) ) } className={ `${ trash } mt-1` } /* translators: %d: rule number */ aria-label={ sprintf( __( 'Remove rule %d', 'wp-user-frontend' ), index + 1 ) }>
                            <Trash2 size={ 16 } aria-hidden="true" />
                        </button>
                    </div>
                );
            } ) }
            <div>
                <Button variant="secondary" size="sm" onClick={ () => onChange( [ ...rows, { field: '', value: '' } ] ) }>
                    <Plus size={ 14 } aria-hidden="true" />
                    { __( 'Add rule', 'wp-user-frontend' ) }
                </Button>
            </div>
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {Object[]} props.fields   { key, label, type, choices }
 * @param {Array}    props.entries  Visitor filters in order (filterSettings.js).
 * @param {Function} props.onChange ( entries ) => void
 */
export function VisitorFilters( { fields, entries, onChange } ) {
    const byKey = keyed( fields );
    const list = entries.map( toEntry );
    const [ open, setOpen ] = useState( '' );
    const [ key, setKey ] = useState( null );
    const taken = list.map( ( entry ) => entry.field );
    const set = ( index, next ) => onChange( entries.map( ( entry, at ) => ( at === index ? next : entry ) ) );
    const badKey = !! key && ( ! isFilterKey( key ) || taken.includes( key ) );
    const addKey = () => {
        onChange( [ ...entries, byKey[ key ] ? key : { field: key, custom: true, label: '' } ] );
        setKey( null );
    };

    return (
        <div className="max-w-2xl">
            <SortableList ids={ taken } onMove={ ( from, to ) => onChange( move( entries, from, to ) ) }>
                <ul className="m-0 flex list-none flex-col gap-2 p-0">
                    { list.map( ( entry, index ) => {
                        const field = byKey[ entry.field ];
                        const choices = field?.choices || [];
                        const allowed = allowedChoices( entry, choices );
                        const name = entry.label || field?.label || entry.field;
                        const expanded = open === entry.field;
                        const toggles = choices.length > 0 || entry.custom;

                        return (
                            <SortableRow key={ entry.field } id={ entry.field } className={ ( dragging ) => `m-0 rounded-md border border-solid border-gray-200 bg-white ${ dragging ? 'shadow-md' : '' }` }>
                                { ( handle ) => (
                                    <>
                                        <div className="flex items-center gap-2 px-3 py-2">
                                            <button type="button" { ...handle } className="cursor-grab touch-none border-0 bg-transparent p-1 text-gray-400" /* translators: %s: filter name */ aria-label={ sprintf( __( 'Move %s', 'wp-user-frontend' ), name ) }>
                                                <GripVertical size={ 16 } aria-hidden="true" />
                                            </button>
                                            <span className="min-w-0 flex-1 truncate text-sm font-medium text-gray-900">{ name }</span>
                                            { ! field && ! entry.custom && <span className="text-xs text-red-600">{ __( 'No longer in a form, not shown', 'wp-user-frontend' ) }</span> }
                                            { toggles && (
                                                <button type="button" aria-expanded={ expanded } onClick={ () => setOpen( expanded ? '' : entry.field ) } className="flex cursor-pointer items-center gap-1 border-0 bg-transparent p-1 text-xs text-gray-600 hover:text-gray-900">
                                                    { entry.custom && __( 'Label', 'wp-user-frontend' ) }
                                                    { ! entry.custom && ( allowed.length === choices.length
                                                        ? __( 'All options', 'wp-user-frontend' )
                                                        : sprintf( /* translators: 1: number of allowed options, 2: number of options */ __( '%1$d of %2$d options', 'wp-user-frontend' ), allowed.length, choices.length ) ) }
                                                    <ChevronDown size={ 14 } aria-hidden="true" className={ expanded ? 'rotate-180' : '' } />
                                                </button>
                                            ) }
                                            <button type="button" onClick={ () => onChange( entries.filter( ( _, at ) => at !== index ) ) } className={ trash } /* translators: %s: filter name */ aria-label={ sprintf( __( 'Remove %s', 'wp-user-frontend' ), name ) }>
                                                <Trash2 size={ 16 } aria-hidden="true" />
                                            </button>
                                        </div>
                                        { expanded && entry.custom && (
                                            <div className="border-0 border-t border-solid border-gray-100 px-4 py-3">
                                                <TextInput className="w-full" value={ entry.label || '' } placeholder={ entry.field } maxLength={ 100 } onChange={ ( label ) => set( index, { ...entry, label } ) } aria-label={ __( 'Label visitors see', 'wp-user-frontend' ) } />
                                            </div>
                                        ) }
                                        { expanded && ! entry.custom && (
                                            <div className="border-0 border-t border-solid border-gray-100 px-4 py-3">
                                                <div className="mb-2 flex items-center gap-3">
                                                    <span className="flex-1 text-xs text-gray-500">{ allowed.length ? __( 'Visitors see only the ticked options.', 'wp-user-frontend' ) : __( 'No option is ticked, so visitors do not see this filter.', 'wp-user-frontend' ) }</span>
                                                    <Button variant="link" size="sm" onClick={ () => set( index, entry.field ) }>{ __( 'All', 'wp-user-frontend' ) }</Button>
                                                    <Button variant="link" size="sm" onClick={ () => set( index, withChoices( entry.field, [], choices ) ) }>{ __( 'None', 'wp-user-frontend' ) }</Button>
                                                </div>
                                                <div className="grid max-h-60 gap-2 overflow-y-auto sm:grid-cols-2">
                                                    { choices.map( ( choice ) => (
                                                        <Checkbox
                                                            key={ choice.value }
                                                            label={ choice.label }
                                                            value={ allowed.includes( choice ) }
                                                            onChange={ ( on ) => set( index, withChoices( entry.field, allowed.map( ( one ) => one.value ).filter( ( value ) => value !== choice.value ).concat( on ? choice.value : [] ), choices ) ) }
                                                        />
                                                    ) ) }
                                                </div>
                                            </div>
                                        ) }
                                    </>
                                ) }
                            </SortableRow>
                        );
                    } ) }
                </ul>
            </SortableList>
            <div className={ list.length ? 'mt-3' : '' }>
                <Select id="wpuf-ud-visitor-filters" className="w-72" searchable options={ asOptions( fields.filter( ( field ) => ! taken.includes( field.key ) ) ) } value="" placeholder={ __( 'Add a filter…', 'wp-user-frontend' ) } onChange={ ( next ) => ( CUSTOM === next ? setKey( '' ) : onChange( [ ...entries, next ] ) ) } aria-label={ __( 'Add a filter', 'wp-user-frontend' ) } />
            </div>
            { null !== key && (
                <div className="mt-3">
                    <div className="flex items-center gap-2">
                        <TextInput className="w-72" value={ key } placeholder="meta_key" onChange={ ( next ) => setKey( next.trim() ) } aria-label={ __( 'Meta key', 'wp-user-frontend' ) } aria-invalid={ badKey } />
                        <Button size="sm" disabled={ ! key || badKey } onClick={ addKey }>{ __( 'Add', 'wp-user-frontend' ) }</Button>
                        <Button variant="secondary" size="sm" onClick={ () => setKey( null ) }>{ __( 'Cancel', 'wp-user-frontend' ) }</Button>
                    </div>
                    <p className={ `m-0 mt-1.5 text-xs ${ badKey ? 'text-red-600' : 'text-gray-500' }` } role={ badKey ? 'alert' : undefined }>
                        { badKey && taken.includes( key ) ? __( 'This filter is already in the list.', 'wp-user-frontend' ) : badKey ? KEY_HELP : __( 'A user meta key of another plugin or an import. Visitors search a part of its text.', 'wp-user-frontend' ) }
                    </p>
                </div>
            ) }
        </div>
    );
}
