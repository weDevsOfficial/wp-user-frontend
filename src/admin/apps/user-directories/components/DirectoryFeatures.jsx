/**
 * Pro's directory features in the setup page's Advanced Control: the A-Z
 * index bar, the faceted filter (linked registration form, visitor
 * filters, pre-filters, copy link, open panel) and member tags. Labels
 * and help as the classic editor (AdvancedControl.js). The forms and their
 * facet fields come with the screen's options (`profile_forms`).
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { Button, Checkbox, MultiSelect, Notice, NumberInput, Select, TextInput } from '@wpuf/components';
import { Plus, Trash2 } from 'lucide-react';

import Row from './Row';

/**
 * @param {Object}   props
 * @param {Object}   props.draft    Settings being edited.
 * @param {Object}   props.options  Screen options (az_fields, profile_forms).
 * @param {Function} props.onChange ( patch ) => void
 */
export default function DirectoryFeatures( { draft, options, onChange } ) {
    const forms = options.profile_forms || [];
    const formId = String( draft.linked_form_id || '' );
    const fields = forms.find( ( form ) => form.value === formId )?.fields || [];
    const byKey = Object.fromEntries( fields.map( ( field ) => [ field.key, field ] ) );
    const fieldOptions = fields.map( ( field ) => ( { value: field.key, label: field.label } ) );
    const visitorFields = ( draft.filter_fields || [] ).map( ( entry ) => ( entry && 'object' === typeof entry ? entry.field : entry ) ).filter( Boolean );
    const preFilters = Array.isArray( draft.pre_filters ) ? draft.pre_filters : [];
    const setRow = ( index, patch ) => onChange( { pre_filters: preFilters.map( ( row, at ) => ( at === index ? { ...row, ...patch } : row ) ) } );
    // Saved rows whose field, choice or form is gone: shown, so the admin can take them out.
    const formGone = !! formId && ! forms.some( ( form ) => form.value === formId );
    const withSaved = ( list, value ) => ( value && ! list.some( ( option ) => option.value === value ) ? [ ...list, { value, label: sprintf( /* translators: %s: field or choice name */ __( '%s (no longer in the form)', 'wp-user-frontend' ), value ) } ] : list );
    const fieldGone = preFilters.some( ( row ) => row.field && row.value && ! byKey[ row.field ] );
    const tagsOn = false !== draft.show_member_tags;

    const valueControl = ( row, index ) => {
        const field = byKey[ row.field ];
        const label = __( 'Value', 'wp-user-frontend' );

        if ( field && field.choices.length ) {
            return <Select className="w-full" options={ withSaved( field.choices, row.value ) } value={ row.value || '' } placeholder={ label } onChange={ ( value ) => setRow( index, { value } ) } aria-label={ label } />;
        }

        if ( field && 'number' === field.type ) {
            return <NumberInput className="h-9 w-full px-3 text-sm" value={ row.value || '' } placeholder={ label } onChange={ ( value ) => setRow( index, { value } ) } aria-label={ label } />;
        }

        return <TextInput type={ field && 'date' === field.type ? 'date' : 'text' } className="w-full" value={ row.value || '' } placeholder={ label } onChange={ ( value ) => setRow( index, { value } ) } aria-label={ label } />;
    };

    return (
        <>
            <Row id="wpuf-ud-az" label={ __( 'A–Z Index', 'wp-user-frontend' ) } help={ __( 'Let visitors jump to members by first letter.', 'wp-user-frontend' ) }>
                <Checkbox id="wpuf-ud-az" label={ __( 'Show A–Z index bar', 'wp-user-frontend' ) } value={ !! draft.az_index } onChange={ ( az_index ) => onChange( { az_index } ) } />
                { draft.az_index && (
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                        <label htmlFor="wpuf-ud-az-by" className="text-sm font-medium text-gray-700">{ __( 'Index by', 'wp-user-frontend' ) }</label>
                        <Select id="wpuf-ud-az-by" className="w-56" options={ options.az_fields || [] } value={ draft.az_index_by || 'display_name' } onChange={ ( az_index_by ) => onChange( { az_index_by } ) } />
                    </div>
                ) }
            </Row>

            <Row id="wpuf-ud-facets" label={ __( 'Faceted Filter', 'wp-user-frontend' ) } help={ __( 'Let visitors filter members by fields from a linked registration / profile form.', 'wp-user-frontend' ) }>
                <Select
                    id="wpuf-ud-facets"
                    className="max-w-md"
                    options={ [ { value: '', label: __( 'None', 'wp-user-frontend' ) }, ...forms.map( ( form ) => ( { value: form.value, label: form.label } ) ), ...( formGone ? [ { value: formId, label: __( 'The linked form is gone', 'wp-user-frontend' ) } ] : [] ) ] }
                    value={ formId }
                    onChange={ ( value ) => onChange( { linked_form_id: parseInt( value, 10 ) || 0, filter_fields: [], pre_filters: [] } ) }
                />
                { formId && ! formGone && ! fields.length && (
                    <p className="m-0 mt-2 text-xs text-gray-500">{ __( 'This form has no dropdown, radio, checkbox, multi select, number or date fields to filter by.', 'wp-user-frontend' ) }</p>
                ) }
            </Row>

            { ( fields.length > 0 || preFilters.length > 0 ) && (
                <>
                    <Row id="wpuf-ud-visitor-filters" label={ __( 'Visitor Filters', 'wp-user-frontend' ) } help={ __( 'The fields visitors can filter members by.', 'wp-user-frontend' ) }>
                        <MultiSelect id="wpuf-ud-visitor-filters" className="max-w-md" options={ fieldOptions } value={ visitorFields } onChange={ ( filter_fields ) => onChange( { filter_fields } ) } placeholder={ __( 'Select fields visitors can filter by…', 'wp-user-frontend' ) } />
                    </Row>
                    <Row label={ __( 'Pre-filter Members (always applied, hidden from visitors)', 'wp-user-frontend' ) } help={ __( 'Only members matching every row are listed.', 'wp-user-frontend' ) }>
                        <div className="flex max-w-xl flex-col gap-2">
                            { fieldGone && (
                                <Notice tone="warning">{ __( 'A pre-filter uses a field that is no longer in the linked form, so this directory lists nobody. Remove it or choose another field.', 'wp-user-frontend' ) }</Notice>
                            ) }
                            { preFilters.map( ( row, index ) => (
                                <div key={ index } className="flex items-center gap-2">
                                    <Select className="w-1/2" options={ withSaved( fieldOptions, row.field ) } value={ row.field || '' } placeholder={ __( 'Field', 'wp-user-frontend' ) } onChange={ ( field ) => setRow( index, { field, value: '' } ) } aria-label={ __( 'Field', 'wp-user-frontend' ) } />
                                    <div className="w-1/2">{ valueControl( row, index ) }</div>
                                    <button
                                        type="button"
                                        onClick={ () => onChange( { pre_filters: preFilters.filter( ( _, at ) => at !== index ) } ) }
                                        className="cursor-pointer border-0 bg-transparent p-1 text-gray-400 hover:text-red-600"
                                        /* translators: %d: pre-filter row number */
                                        aria-label={ sprintf( __( 'Remove pre-filter %d', 'wp-user-frontend' ), index + 1 ) }
                                    >
                                        <Trash2 size={ 16 } aria-hidden="true" />
                                    </button>
                                </div>
                            ) ) }
                            <div>
                                <Button variant="secondary" size="sm" onClick={ () => onChange( { pre_filters: [ ...preFilters, { field: '', value: '' } ] } ) }>
                                    <Plus size={ 14 } aria-hidden="true" />
                                    { __( 'Add pre-filter', 'wp-user-frontend' ) }
                                </Button>
                            </div>
                        </div>
                    </Row>
                    <Row label={ __( 'Filter Options', 'wp-user-frontend' ) } help={ __( 'How the filter shows to visitors.', 'wp-user-frontend' ) }>
                        <div className="flex flex-col gap-3">
                            <Checkbox label={ __( 'Show copy-link button', 'wp-user-frontend' ) } value={ false !== draft.show_copy_link } onChange={ ( show_copy_link ) => onChange( { show_copy_link } ) } />
                            <Checkbox label={ __( 'Open the filter panel by default', 'wp-user-frontend' ) } value={ !! draft.filters_expanded } onChange={ ( filters_expanded ) => onChange( { filters_expanded } ) } />
                        </div>
                    </Row>
                </>
            ) }

            <Row id="wpuf-ud-member-tags" label={ __( 'Member Tags', 'wp-user-frontend' ) } help={ __( 'Show each member’s tags on their profile in this directory. Tags link to a filtered view.', 'wp-user-frontend' ) }>
                <Checkbox id="wpuf-ud-member-tags" label={ __( 'Show member tags on profiles', 'wp-user-frontend' ) } value={ tagsOn } onChange={ ( show_member_tags ) => onChange( { show_member_tags } ) } />
                { tagsOn && (
                    <div className="mt-3">
                        <label htmlFor="wpuf-ud-tag-visibility" className="mb-2 block text-sm font-medium text-gray-700">{ __( 'Who can see tags in this directory', 'wp-user-frontend' ) }</label>
                        <Select
                            id="wpuf-ud-tag-visibility"
                            className="w-56"
                            options={ [ { value: 'everyone', label: __( 'Everyone', 'wp-user-frontend' ) }, { value: 'logged_in', label: __( 'Logged-in members only', 'wp-user-frontend' ) } ] }
                            value={ draft.tag_visibility_override || 'everyone' }
                            onChange={ ( tag_visibility_override ) => onChange( { tag_visibility_override } ) }
                        />
                        <p className="m-0 mt-2 text-xs text-gray-500">{ __( 'This only tightens visibility for this directory: it can never reveal tags a member set to hidden.', 'wp-user-frontend' ) }</p>
                    </div>
                ) }
            </Row>
        </>
    );
}
