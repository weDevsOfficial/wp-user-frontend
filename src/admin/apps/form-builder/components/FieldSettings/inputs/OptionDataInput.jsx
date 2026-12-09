import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { request, restPath } from '@wpuf/api';
import { useSelect, useDispatch } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { STORE_NAME } from '../../../store';
import {
    DndContext,
    closestCenter,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import {
    SortableContext,
    arrayMove,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { RadioGroup, RadioGroupItem } from '@wedevs/plugin-ui';
import { GripVertical, ListPlus, Minus, Plus } from 'lucide-react';
import { AIConfigModal, AiButton, Button, Checkbox, Modal, Notice, ProBadge, TextInput, Textarea, dialogs } from '@wpuf/components';
import SettingHelpText from './SettingHelpText';
import { BUILDER_SLOTS, BuilderSlot } from '../../../slots';
import { openRoute } from '../../../../../app/client';
import { builderData } from '../../../utils/boot';
import { optionProblems } from '../../../utils/saveValidation';


/**
 * Generate a random ID for option rows.
 */
function getRandomId() {
    return Math.floor( Math.random() * ( 9999999 - 999 + 1 ) ) + 999;
}

/**
 * One option row, draggable by its handle (develop sorted rows by
 * `.sort-handler`). `children` gets the props for the handle.
 */
function SortableOptionRow( { id, index, children } ) {
    const { attributes, listeners, setNodeRef, transform, transition } = useSortable( { id: String( id ) } );

    return (
        <tr
            ref={ setNodeRef }
            style={ { transform: CSS.Translate.toString( transform ), transition } }
            data-index={ index }
            className="option-field-option flex justify-start items-center"
        >
            { children( { ...attributes, ...listeners } ) }
        </tr>
    );
}

/**
 * Option data input for select, radio, checkbox, multiselect fields.
 * Replaces Vue field-option-data component.
 *
 * Manages the list of options (label/value pairs), selected defaults,
 * show/sync value toggles, and AI generation.
 */
export default function OptionDataInput( { optionField, field } ) {
    const { updateField } = useDispatch( STORE_NAME );
    const i18n = useSelect( ( select ) => select( STORE_NAME ).getI18n(), [] );

    const isMultiple = !! optionField.is_multiple;

    // Local state for options list
    // State starts from the field, so opening the panel writes nothing.
    const [ options, setOptions ] = useState( () =>
        Object.entries( field.options || {} ).map( ( [ val, label ] ) => ( {
            label,
            value: val,
            id: getRandomId(),
        } ) )
    );
    const [ selected, setSelected ] = useState( () => {
        const fieldSelected = field.selected;

        if ( isMultiple && ! Array.isArray( fieldSelected ) ) {
            return fieldSelected ? [ fieldSelected ] : [];
        }

        return fieldSelected || ( isMultiple ? [] : '' );
    } );
    const [ showValue, setShowValue ] = useState( false );
    const [ syncValue, setSyncValue ] = useState( true );

    // AI state
    const [ showAiModal, setShowAiModal ] = useState( false );
    const [ showAiConfigModal, setShowAiConfigModal ] = useState( false );
    const [ aiPrompt, setAiPrompt ] = useState( '' );
    const [ aiLoading, setAiLoading ] = useState( false );
    const [ aiError, setAiError ] = useState( '' );
    const [ aiGeneratedOptions, setAiGeneratedOptions ] = useState( [] );

    // Only an edit (new state object) is written back to the store.
    const initialOptions = useRef( options );
    // The first run only: comparing with the opening value skipped a default
    // cleared back to '' (a deleted default option stayed saved).
    const selectedReady = useRef( false );

    // Sync options back to field store
    useEffect( () => {
        if ( options === initialOptions.current ) {
            return;
        }

        const optionsObj = {};
        for ( const opt of options ) {
            optionsObj[ '' + opt.value ] = opt.label;
        }
        updateField( field.id, 'options', optionsObj );
    }, [ options, field.id, updateField ] );

    // Sync selected back to field store
    useEffect( () => {
        if ( ! selectedReady.current ) {
            selectedReady.current = true;
            return;
        }
        updateField( field.id, 'selected', selected );
    }, [ selected, field.id, updateField ] );

    // Mouse drag; the handle's Up / Down arrows move an option by keyboard
    // (inside the radio group a keyboard drag never got the arrow keys).
    const sensors = useSensors( useSensor( PointerSensor, { activationConstraint: { distance: 4 } } ) );

    const moveByKey = useCallback( ( event, index ) => {
        const delta = { ArrowUp: -1, ArrowDown: 1 }[ event.key ];

        if ( ! delta ) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const to = index + delta;

        if ( to < 0 || to >= options.length ) {
            return;
        }

        const handle = event.currentTarget;
        const table = handle.closest( 'table' );

        setOptions( ( current ) => arrayMove( current, index, to ) );

        // Focus follows the moved option's handle.
        window.requestAnimationFrame( () => table?.querySelectorAll( '.sort-handler' )[ to ]?.focus() );
    }, [ options.length ] );

    // The default choice follows its option: a removed option is no longer a
    // default, a renamed value is renamed in the default (a stale value was saved).
    const followSelected = useCallback( ( from, to ) => {
        if ( from === to ) {
            return;
        }

        const swap = ( v ) => {
            if ( v !== from ) {
                return [ v ];
            }

            return undefined === to ? [] : [ to ];
        };

        setSelected( ( prev ) => {
            if ( Array.isArray( prev ) ) {
                return prev.includes( from ) ? prev.flatMap( swap ) : prev;
            }

            if ( prev !== from ) {
                return prev;
            }

            return undefined === to ? '' : to;
        } );
    }, [] );

    const handleSortEnd = useCallback( ( { active, over } ) => {
        if ( ! over || active.id === over.id ) {
            return;
        }

        setOptions( ( current ) => arrayMove(
            current,
            current.findIndex( ( option ) => String( option.id ) === active.id ),
            current.findIndex( ( option ) => String( option.id ) === over.id )
        ) );
    }, [] );

    const addOption = useCallback( () => {
        const count = options.length;
        const newOpt = ( i18n.option || 'option' ) + '-' + ( count + 1 );
        setOptions( [ ...options, { label: newOpt, value: newOpt, id: getRandomId() } ] );
    }, [ options, i18n.option ] );

    const deleteOption = useCallback( ( index ) => {
        if ( options.length === 1 ) {
            dialogs.alert( {
                title: __( 'Option needed', 'wp-user-frontend' ),
                message: i18n.last_choice_warn_msg || __( 'You must have at least one option.', 'wp-user-frontend' ),
                confirmText: __( 'OK', 'wp-user-frontend' ),
            } );
            return;
        }
        const newOptions = [ ...options ];
        const [ removed ] = newOptions.splice( index, 1 );
        setOptions( newOptions );
        followSelected( removed.value, undefined );
    }, [ options, i18n.last_choice_warn_msg, followSelected ] );

    const setOptionLabel = useCallback( ( index, label ) => {
        const newOptions = [ ...options ];
        newOptions[ index ] = { ...newOptions[ index ], label };
        if ( syncValue ) {
            newOptions[ index ].value = label.toLocaleLowerCase().replace( /\s/g, '_' );
        }
        setOptions( newOptions );
        followSelected( options[ index ].value, newOptions[ index ].value );
    }, [ options, syncValue, followSelected ] );

    const setOptionValue = useCallback( ( index, value ) => {
        const newOptions = [ ...options ];
        newOptions[ index ] = { ...newOptions[ index ], value };
        setOptions( newOptions );
        followSelected( options[ index ].value, value );
    }, [ options, followSelected ] );

    const handleSelectedChange = useCallback( ( optValue, checked ) => {
        if ( isMultiple ) {
            if ( checked ) {
                setSelected( ( prev ) => [ ...prev, optValue ] );
            } else {
                setSelected( ( prev ) => prev.filter( ( v ) => v !== optValue ) );
            }
        } else {
            setSelected( optValue );
        }
    }, [ isMultiple ] );

    const clearSelection = useCallback( () => {
        setSelected( isMultiple ? [] : '' );
    }, [ isMultiple ] );

    // AI methods
    const openAiModal = useCallback( () => {
        if ( ! builderData().ai_configured ) {
            setShowAiConfigModal( true );
            return;
        }
        setShowAiModal( true );
        setAiPrompt( '' );
        setAiError( '' );
        setAiGeneratedOptions( [] );
    }, [] );

    const closeAiModal = useCallback( () => {
        setShowAiModal( false );
        setAiPrompt( '' );
        setAiError( '' );
        setAiGeneratedOptions( [] );
        setAiLoading( false );
    }, [] );

    const generateAiOptions = useCallback( () => {
        if ( ! aiPrompt.trim() ) {
            return;
        }

        setAiLoading( true );
        setAiError( '' );

        request( restPath( 'wpuf/v1', '/ai-form-builder/generate-options' ), {
            method: 'POST',
            data: { prompt: aiPrompt, field_type: field.template },
        } ).then( ( response ) => {
            const opts = ( response && response.options ) || [];
            if ( opts.length > 0 ) {
                setAiGeneratedOptions( opts.map( ( opt ) => ( {
                    label: opt.label || opt,
                    value: opt.value || opt,
                    selected: true,
                } ) ) );
            } else {
                setAiError( i18n.something_went_wrong || __( 'Something went wrong.', 'wp-user-frontend' ) );
            }
        } ).catch( ( error ) => {
            setAiError( ( error && error.message ) || i18n.something_went_wrong || __( 'Something went wrong.', 'wp-user-frontend' ) );
        } ).finally( () => {
            setAiLoading( false );
        } );
    }, [ aiPrompt, field.template, i18n.something_went_wrong ] );

    const importAiOptions = useCallback( () => {
        const selectedOpts = aiGeneratedOptions.filter( ( opt ) => opt.selected );
        const newOptions = [
            ...options,
            ...selectedOpts.map( ( opt ) => ( {
                label: opt.label,
                value: opt.value,
                id: getRandomId(),
            } ) ),
        ];
        setOptions( newOptions );
        closeAiModal();
    }, [ aiGeneratedOptions, options, closeAiModal ] );

    const allAiSelected = aiGeneratedOptions.length > 0 && aiGeneratedOptions.every( ( opt ) => opt.selected );

    const toggleAllAi = useCallback( () => {
        const selectState = ! allAiSelected;
        setAiGeneratedOptions( ( prev ) => prev.map( ( opt ) => ( { ...opt, selected: selectState } ) ) );
    }, [ allAiSelected ] );

    if ( field.hide_option_data ) {
        return null;
    }

    return (
        <div className="panel-field-opt panel-field-opt-text">
            <div className="flex">
                <label className=" text-gray-700">
                    { optionField.title }
                    <SettingHelpText text={ optionField.help_text } />
                </label>
            </div>

            { /* Show/Sync value toggles */ }
            <div className="mt-2 flex">
                <Checkbox
                    id={ `wpuf-show-values-${ field.id }` }
                    data-value="show-values"
                    value={ showValue }
                    onChange={ setShowValue }
                    label={ __( 'Show values', 'wp-user-frontend' ) }
                />
                <span className="ml-8">
                    <Checkbox
                        id={ `wpuf-sync-values-${ field.id }` }
                        data-value="sync-values"
                        value={ syncValue }
                        onChange={ setSyncValue }
                        label={ __( 'Sync values', 'wp-user-frontend' ) }
                    />
                </span>
            </div>

            { /* Options table */ }
            <div className="mt-4">
                { /* The label, then its actions on their own row, left-aligned (the panel is
                     too narrow for both on one line; a right-aligned wrap looked loose). */ }
                <div className="mb-2 flex flex-col items-start gap-2">
                    <span className="text-sm text-gray-700 font-medium whitespace-nowrap">
                        { __( 'Label & Values', 'wp-user-frontend' ) }
                    </span>
                    <div className="flex flex-wrap items-center gap-2">
                        <AiButton size="sm" onClick={ openAiModal } title={ __( 'AI Generate Options', 'wp-user-frontend' ) }>
                            { __( 'Generate', 'wp-user-frontend' ) }
                        </AiButton>
                        <BuilderSlot name={ BUILDER_SLOTS.OPTION_DATA_ACTIONS } fillProps={ { field, options, setOptions } } />
                        { /* Bulk Add — pro can replace via filter, free shows teaser */ }
                        { applyFilters( 'wpuf.formBuilder.optionDataBulkAdd', null, options, setOptions, syncValue ) || (
                            <span className="relative inline-block group/pro-button">
                                <Button
                                    variant="secondary"
                                    size="xs"
                                    href={ builderData().pro_link || '' }
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title={ __( 'Available in Pro Version', 'wp-user-frontend' ) }
                                >
                                    <ListPlus className="size-3.5" aria-hidden="true" />
                                    { __( 'Bulk Add', 'wp-user-frontend' ) }
                                </Button>
                                <span className="absolute top-0 right-0 opacity-0 group-hover/pro-button:opacity-100 wpuf-transition-all pointer-events-none">
                                    <ProBadge link={ false } />
                                </span>
                            </span>
                        ) }
                    </div>
                </div>

                <DndContext sensors={ sensors } collisionDetection={ closestCenter } onDragEnd={ handleSortEnd }>
                    <SortableContext items={ options.map( ( option ) => String( option.id ) ) } strategy={ verticalListSortingStrategy }>
                        { /* One radio group for the default choice of a single-choice field
                             (each row holds one RadioGroupItem); checkboxes stand alone. */ }
                        <RadioGroup
                            render={ <table className="option-field-option-chooser" /> }
                            value={ isMultiple ? undefined : ( 'string' === typeof selected ? selected : '' ) }
                            onValueChange={ ( next ) => ! isMultiple && handleSelectedChange( next, true ) }
                        >
                            <tbody>
                                { options.map( ( option, index ) => (
                                    <SortableOptionRow key={ option.id } id={ option.id } index={ index }>
                                        { ( handleProps ) => ( <>
                                            <td className="flex items-center">
                                                { isMultiple ? (
                                                    <Checkbox
                                                        data-value={ option.value }
                                                        aria-label={ option.label }
                                                        value={ Array.isArray( selected ) && selected.includes( option.value ) }
                                                        onChange={ ( on ) => handleSelectedChange( option.value, on ) }
                                                    />
                                                ) : (
                                                    <RadioGroupItem
                                                        value={ option.value }
                                                        data-value={ option.value }
                                                        aria-label={ option.label }
                                                        className="cursor-pointer"
                                                    />
                                                ) }
                                                <span
                                                    className="sort-handler ml-1 inline-flex text-gray-400 hover:cursor-move hover:text-gray-600"
                                                    { ...handleProps }
                                                    onKeyDown={ ( event ) => moveByKey( event, index ) }
                                                    aria-keyshortcuts="ArrowUp ArrowDown"
                                                    // translators: %s: option label
                                                    aria-label={ sprintf( __( 'Reorder %s (arrow keys move it)', 'wp-user-frontend' ), option.label ) }
                                                >
                                                    <GripVertical size={ 16 } aria-hidden="true" />
                                                </span>
                                            </td>
                                            <td>
                                                <TextInput
                                                    className="w-full"
                                                    value={ option.label }
                                                    aria-label={ __( 'Label', 'wp-user-frontend' ) }
                                                    data-testid={ `option-label-${ index + 1 }` }
                                                    onChange={ ( next ) => setOptionLabel( index, next ) }
                                                />
                                            </td>
                                            { showValue && (
                                                <td>
                                                    <TextInput
                                                        className="w-full"
                                                        value={ option.value }
                                                        aria-label={ __( 'Value', 'wp-user-frontend' ) }
                                                        data-testid={ `option-value-${ index + 1 }` }
                                                        onChange={ ( next ) => setOptionValue( index, next ) }
                                                    />
                                                </td>
                                            ) }
                                            { /* Fixed width: the last row's add button does not narrow its inputs. */ }
                                            <td style={ { width: 96, flexShrink: 0 } }>
                                                <div className="flex items-center gap-1.5 ml-2">
                                                    { /* Remove / add an option: bordered buttons as tall as the option input (36px). */ }
                                                    <Button
                                                        variant="secondary"
                                                        size="md"
                                                        onClick={ () => deleteOption( index ) }
                                                        disabled={ options.length < 2 }
                                                        data-testid="option-remove"
                                                        className="action-buttons w-9 px-0 text-gray-500 enabled:hover:border-red-300 enabled:hover:bg-red-50 enabled:hover:text-red-600"
                                                        // translators: %s: option label
                                                        aria-label={ sprintf( __( 'Remove option %s', 'wp-user-frontend' ), option.label ) }
                                                    >
                                                        <Minus className="size-4" aria-hidden="true" />
                                                    </Button>
                                                    { index === options.length - 1 && (
                                                        <Button
                                                            variant="secondary"
                                                            size="md"
                                                            onClick={ addOption }
                                                            data-testid="option-add"
                                                            className="plus-buttons w-9 px-0 text-gray-500 enabled:hover:border-primary enabled:hover:text-primary"
                                                            aria-label={ __( 'Add option', 'wp-user-frontend' ) }
                                                        >
                                                            <Plus className="size-4" aria-hidden="true" />
                                                        </Button>
                                                    ) }
                                                </div>
                                            </td>
                                        </> ) }
                                    </SortableOptionRow>
                                ) ) }
                            </tbody>
                        </RadioGroup>
                    </SortableContext>
                </DndContext>
            </div>

            { /* Options are stored keyed by value: an empty or repeated value loses options on save. */ }
            { optionProblems( options ).map( ( problem ) => (
                <Notice key={ problem } tone="warning" className="mt-3">{ problem }</Notice>
            ) ) }

            <BuilderSlot name={ BUILDER_SLOTS.OPTION_DATA_AFTER } fillProps={ { field, options, setOptions } } />

            { /* Clear selection link for radio/select */ }
            { ! isMultiple && selected && (
                <Button variant="secondary" size="sm" className="mt-4" onClick={ clearSelection }>
                    { __( 'Clear Selection', 'wp-user-frontend' ) }
                </Button>
            ) }

            { /* AI Generate Options Modal (`.wpuf-ai-modal` is what the e2e specs find). */ }
            <Modal
                open={ showAiModal }
                onClose={ closeAiModal }
                showClose={ ! aiLoading }
                title={ __( 'AI Generate Options', 'wp-user-frontend' ) }
                className="wpuf-ai-modal sm:max-w-lg"
            >
                <div className="wpuf-ai-modal-body">
                    <label htmlFor={ `wpuf-ai-prompt-${ field.id }` } className="mb-2 block text-sm font-medium text-gray-900">
                        { __( 'Describe the options you need', 'wp-user-frontend' ) }
                    </label>
                    <Textarea
                        id={ `wpuf-ai-prompt-${ field.id }` }
                        value={ aiPrompt }
                        onChange={ ( value ) => setAiPrompt( value ) }
                        rows={ 3 }
                        placeholder={ __( 'e.g., List of US states, Business categories, Job titles', 'wp-user-frontend' ) }
                    />
                    { aiError && (
                        <Notice tone="error" className="mt-3">{ aiError }</Notice>
                    ) }
                    { aiGeneratedOptions.length > 0 && (
                        <div className="mt-4">
                            <div className="mb-2 flex items-center justify-between">
                                <span className="text-sm font-medium text-gray-900">
                                    { __( 'Generated Options', 'wp-user-frontend' ) }
                                </span>
                                <Button variant="link" onClick={ toggleAllAi }>
                                    { allAiSelected
                                        ? __( 'Deselect All', 'wp-user-frontend' )
                                        : __( 'Select All', 'wp-user-frontend' ) }
                                </Button>
                            </div>
                            <div className="wpuf-ai-options-list max-h-64 overflow-y-auto rounded-md border border-solid border-gray-200 p-1">
                                { aiGeneratedOptions.map( ( opt, idx ) => (
                                    <div key={ idx } className="rounded-sm px-2 py-1 hover:bg-gray-50">
                                        <Checkbox
                                            id={ `wpuf-ai-option-${ field.id }-${ idx }` }
                                            value={ !! opt.selected }
                                            onChange={ ( on ) => {
                                                setAiGeneratedOptions( ( prev ) => {
                                                    const next = [ ...prev ];
                                                    next[ idx ] = { ...next[ idx ], selected: on };
                                                    return next;
                                                } );
                                            } }
                                            label={ opt.label }
                                        />
                                    </div>
                                ) ) }
                            </div>
                        </div>
                    ) }
                </div>
                <div className="wpuf-ai-modal-footer mt-6 flex justify-end gap-3">
                    <Button variant="secondary" size="lg" onClick={ closeAiModal } disabled={ aiLoading }>
                        { __( 'Cancel', 'wp-user-frontend' ) }
                    </Button>
                    { aiGeneratedOptions.length === 0 ? (
                        <AiButton onClick={ generateAiOptions } disabled={ aiLoading || ! aiPrompt } aria-busy={ aiLoading || undefined }>
                            { aiLoading
                                ? __( 'Generating...', 'wp-user-frontend' )
                                : __( 'Generate', 'wp-user-frontend' ) }
                        </AiButton>
                    ) : (
                        <AiButton onClick={ importAiOptions }>
                            { __( 'Import Selected', 'wp-user-frontend' ) }
                        </AiButton>
                    ) }
                </div>
            </Modal>

            { /* AI Provider Config Modal */ }
            <AIConfigModal
                isOpen={ showAiConfigModal }
                onClose={ () => setShowAiConfigModal( false ) }
                onGoToSettings={ () => {
                    // In the admin app: the AI settings section (the leave guard still asks about unsaved edits).
                    openRoute( '/settings?tab=wpuf_ai', builderData().ai_settings_url || '' );
                } }
            />
        </div>
    );
}
