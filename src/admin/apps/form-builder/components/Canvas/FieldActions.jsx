import { useCallback, useRef } from '@wordpress/element';
import { useSelect, useDispatch, useRegistry } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { Copy, Move, Pencil, Trash2 } from 'lucide-react';
import { dialogs, ProBadge } from '@wpuf/components';
import { STORE_NAME } from '../../store';
import { isFieldSingleInstance, containsField } from '../../utils/fieldUtils';
import { isFailedToValidate } from '../../utils/globalHelpers';
import { getRandomId } from '../../utils/globalHelpers';
import { getFieldValidators } from '../../extensions/registry';
import { showOops } from '../Dnd/usePaletteDrop';
import { builderData } from '../../utils/boot';

const ACTION_CLASSES = 'inline-flex h-7 items-center gap-1 px-2 text-xs font-medium leading-none hover:cursor-pointer hover:text-white';

/**
 * Develop's bars: inner (column / repeat) fields get an icon-only bar shown on
 * hover of their own named group.
 */
const BAR_CLASSES = {
    column: 'wpuf-column-field-control-buttons absolute top-1 right-1 z-20 flex items-center rounded-md bg-primary px-0.5 shadow-sm transition duration-150 wpuf-ease-out group-hover/column-inner:opacity-100 focus-within:opacity-100',
    repeat: 'wpuf-repeat-field-control-buttons absolute top-1 right-1 z-20 flex items-center rounded-md bg-primary px-0.5 shadow-sm transition duration-150 wpuf-ease-out group-hover/repeat-inner:opacity-100 focus-within:opacity-100',
};
const BAR_INNER_CLASSES = {
    column: 'flex items-center text-white/85',
    repeat: 'flex items-center text-white/85',
};
const INNER_ACTION = 'inline-flex h-6 w-6 items-center justify-center rounded hover:bg-white/15 hover:text-white hover:cursor-pointer';
const INNER_ACTION_CLASSES = {
    column: INNER_ACTION,
    repeat: INNER_ACTION,
};

export default function FieldActions( { field, index, container = { type: 'top' }, dragListeners, dragAttributes, showMove = true, variant = 'top' } ) {
    // The length only: a row re-renders on its own field, not on every edit of the form.
    const { isEditing, fieldSettings, formLength, isProActive } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            isEditing: parseInt( store.getEditingFieldId() ) === parseInt( field.id ),
            fieldSettings: store.getFieldSettings(),
            formLength: store.getFormFields().length,
            isProActive: store.getIsProActive(),
        };
    }, [ field.id ] );
    const registry = useRegistry();
    const barRef = useRef( null );

    const {
        openFieldSettings,
        moveField,
        cloneField,
        removeField,
        cloneColumnField,
        removeColumnField,
        cloneRepeatField,
        removeRepeatField,
    } = useDispatch( STORE_NAME );

    // Copy and Remove act on the list the field lives in (top level, a column
    // cell or a repeat field), never on the top-level list by index.
    const cloneInContainer = useCallback( ( newId ) => {
        if ( 'column' === container.type ) {
            cloneColumnField( container.columnFieldId, container.column, field.id, newId );
        } else if ( 'repeat' === container.type ) {
            cloneRepeatField( container.repeatFieldId, index, newId );
        } else {
            cloneField( field.id, newId );
        }
    }, [ container, field.id, index, cloneField, cloneColumnField, cloneRepeatField ] );

    const removeFromContainer = useCallback( () => {
        if ( 'column' === container.type ) {
            removeColumnField( container.columnFieldId, container.column, index );
        } else if ( 'repeat' === container.type ) {
            removeRepeatField( container.repeatFieldId, index );
        } else {
            removeField( index );
        }
    }, [ container, index, removeField, removeColumnField, removeRepeatField ] );

    const isInner = !! BAR_CLASSES[ variant ];
    const actionClasses = isInner ? INNER_ACTION_CLASSES[ variant ] : ACTION_CLASSES;
    const isProPreview = ! isProActive && !! fieldSettings[ field.template ]?.pro_feature;
    const failedValidation = isFailedToValidate( field.template, fieldSettings, getFieldValidators() );

    const data = builderData();
    const i18n = data.i18n || {};
    const singleObjects = data.wpuf_single_objects || [];

    // Move up / down one place (FlyForms field toolbar), top-level fields only.
    const canStep = ! isInner && 'top' === container.type;
    const handleStep = useCallback( ( event, delta ) => {
        event.stopPropagation();

        const to = index + delta;

        if ( to < 0 || to >= formLength ) {
            return;
        }

        moveField( index, to );
    }, [ index, formLength, moveField ] );

    const handleEdit = useCallback( () => {
        openFieldSettings( field.id );
    }, [ field.id, openFieldSettings ] );

    const handleClone = useCallback( () => {
        if ( isFieldSingleInstance( field.template, singleObjects ) && containsField( registry.select( STORE_NAME ).getFormFields(), field.template ) ) {
            // The palette's styled alert (owner 2026-10-04; develop showed a plain one here).
            showOops( __( 'You already have this field in the form', 'wp-user-frontend' ) );
            return;
        }

        cloneInContainer( getRandomId() );
    }, [ field.template, registry, singleObjects, cloneInContainer ] );

    const handleDelete = useCallback( () => {
        dialogs.confirm( {
            title: i18n.delete_field_warn_title || __( 'Are you sure?', 'wp-user-frontend' ),
            message: i18n.delete_field_warn_msg || __( 'Are you sure you want to delete this field?', 'wp-user-frontend' ),
            confirmText: i18n.yes_delete_it || __( 'Yes, delete it!', 'wp-user-frontend' ),
            cancelText: i18n.no_cancel_it || __( 'No, cancel it!', 'wp-user-frontend' ),
            tone: 'danger',
        } ).then( ( confirmed ) => {
            if ( ! confirmed ) {
                return;
            }

            // Focus stays in the list: the next field, else the one before, else the canvas.
            const row = barRef.current && barRef.current.closest( '[data-field-id]' );
            const rows = row ? Array.from( row.parentElement.children ).filter( ( el ) => el.matches( '[data-field-id]' ) ) : [];
            const at = rows.indexOf( row );
            const target = rows[ at + 1 ] || rows[ at - 1 ] || document.getElementById( 'form-preview-stage' );

            removeFromContainer();

            window.requestAnimationFrame( () => {
                if ( target && target.isConnected ) {
                    if ( ! target.hasAttribute( 'tabindex' ) ) {
                        target.setAttribute( 'tabindex', '-1' );
                    }

                    target.focus( { preventScroll: false } );
                }
            } );
        } );
    }, [ i18n, removeFromContainer ] );

    const name = field.label || ( fieldSettings[ field.template ] || {} ).title || field.template;

    return (
        <div
            ref={ barRef }
            className={ isInner
                ? `${ BAR_CLASSES[ variant ] } ${ isEditing ? 'opacity-100' : 'opacity-0' }`
                : `field-buttons absolute -top-3.5 right-4 z-20 rounded-md bg-primary! px-1 shadow-sm items-center transition duration-150 wpuf-ease-out flex group-hover:opacity-100 focus-within:opacity-100 ${ isEditing ? 'opacity-100' : 'opacity-0 group-has-[.column-field-items:hover]:opacity-0! group-has-[.repeat-field-items:hover]:opacity-0!' }` }
        >
            <div className={ isInner ? BAR_INNER_CLASSES[ variant ] : 'flex items-center text-white/85' }>
                { ! failedValidation ? (
                    <>
                        { showMove && (
                            <span
                                className="inline-flex h-7 items-center pl-2 pr-1.5 mr-1 border-0 border-r border-solid border-white/30 hover:text-white hover:cursor-move"
                                { ...dragListeners }
                                { ...dragAttributes }
                                data-testid="field-move"
                                // translators: %s: field label
                                aria-label={ sprintf( __( 'Move %s', 'wp-user-frontend' ), name ) }
                            >
                                <Move size={ 13 } aria-hidden="true" />
                            </span>
                        ) }
                        { canStep && [ [ -1, __( 'Move up', 'wp-user-frontend' ), 'M5 12.5 10 7.5l5 5' ], [ 1, __( 'Move down', 'wp-user-frontend' ), 'M5 7.5l5 5 5-5' ] ].map( ( [ delta, label, path ] ) => {
                            const disabled = index + delta < 0 || index + delta >= formLength;

                            return (
                                <button
                                    key={ delta }
                                    type="button"
                                    className={ `inline-flex h-7 w-6 items-center justify-center border-0 bg-transparent p-0 text-white/85 ${ disabled ? 'opacity-40 cursor-not-allowed' : 'hover:text-white hover:cursor-pointer' }` }
                                    onClick={ ( e ) => handleStep( e, delta ) }
                                    disabled={ disabled }
                                    aria-label={ label }
                                    data-testid={ delta < 0 ? 'field-move-up' : 'field-move-down' }
                                    aria-keyshortcuts={ delta < 0 ? 'Alt+ArrowUp' : 'Alt+ArrowDown' }
                                    title={ `${ label } (Alt+${ delta < 0 ? '↑' : '↓' })` }
                                >
                                    <svg className="block" width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d={ path } stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                            );
                        } ) }
                        { /* Bar actions keep the bar's own look (white on green), as Move up / down. */ }
                        <button
                            type="button"
                            className={ `${ actionClasses } border-0 bg-transparent` }
                            onClick={ handleEdit }
                            data-testid="field-edit"
                            // translators: %s: field label
                            aria-label={ isInner ? sprintf( __( 'Edit %s', 'wp-user-frontend' ), name ) : undefined }
                        >
                            <Pencil size={ 14 } className="shrink-0 text-emerald-200" aria-hidden="true" />
                            { ! isInner && <span>{ __( 'Edit', 'wp-user-frontend' ) }</span> }
                        </button>
                        <button
                            type="button"
                            className={ `${ actionClasses } border-0 bg-transparent` }
                            onClick={ handleClone }
                            data-testid="field-copy"
                            // translators: %s: field label
                            aria-label={ isInner ? sprintf( __( 'Copy %s', 'wp-user-frontend' ), name ) : undefined }
                        >
                            <Copy size={ 14 } className="shrink-0 text-emerald-200" aria-hidden="true" />
                            { ! isInner && <span>{ __( 'Copy', 'wp-user-frontend' ) }</span> }
                        </button>
                    </>
                ) : (
                    <>
                        { /* A field that fails its check (a second copy of a single field...) can only be removed. */ }
                        <span className={ `${ actionClasses } opacity-50 hover:cursor-not-allowed` } aria-hidden="true">
                            <Move size={ 13 } />
                        </span>
                        <span className={ `${ actionClasses } opacity-50 hover:cursor-not-allowed` } aria-hidden="true">
                            <Pencil size={ 14 } />
                            { ! isInner && __( 'Edit', 'wp-user-frontend' ) }
                        </span>
                        <span className={ `${ actionClasses } opacity-50 hover:cursor-not-allowed` } aria-hidden="true">
                            <Copy size={ 14 } />
                            { ! isInner && __( 'Copy', 'wp-user-frontend' ) }
                        </span>
                    </>
                ) }
                { /* Red on hover: the destructive action. */ }
                <button
                    type="button"
                    className={ `${ actionClasses } rounded border-0 bg-transparent hover:bg-red-600!` }
                    onClick={ handleDelete }
                    data-testid="field-remove"
                    // translators: %s: field label
                    aria-label={ sprintf( __( 'Remove %s', 'wp-user-frontend' ), name ) }
                >
                    <Trash2 size={ 14 } className="shrink-0 text-emerald-200" aria-hidden="true" />
                    { ! isInner && <span>{ __( 'Remove', 'wp-user-frontend' ) }</span> }
                </button>
                { isProPreview && (
                    <span className="inline-flex h-7 items-center px-1">
                        <ProBadge utm="wpuf-form-builder-field" upgradeUrl={ data.pro_link || undefined } />
                    </span>
                ) }
            </div>
        </div>
    );
}
