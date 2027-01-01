/**
 * What visitors use to find members (Pro), in the setup page's Filters and Tags: the visitor filters with
 * their order and options, the filter panel, the A-Z index bar and member tags. The fields come with the
 * screen's options (`facet_fields`). Who is listed at all is set in Directory Basics (PreFilters).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Checkbox, Select } from '@wpuf/components';

import { VisitorFilters } from './MemberFilters';
import Row from './Row';

/**
 * @param {Object}   props
 * @param {Object}   props.draft    Settings being edited.
 * @param {Object}   props.options  Screen options (az_fields, facet_fields).
 * @param {Function} props.onChange ( patch ) => void
 */
export default function DirectoryFeatures( { draft, options, onChange } ) {
    const filters = Array.isArray( draft.filter_fields ) ? draft.filter_fields : [];
    const tagsOn = false !== draft.show_member_tags;

    return (
        <>
            <Row id="wpuf-ud-visitor-filters" label={ __( 'Visitor Filters', 'wp-user-frontend' ) } help={ __( 'The filters visitors get, in this order: drag to reorder. Open the options of a filter to choose which ones visitors see. The fields come from all your registration forms.', 'wp-user-frontend' ) }>
                <VisitorFilters fields={ options.facet_fields || [] } entries={ filters } onChange={ ( filter_fields ) => onChange( { filter_fields } ) } />
            </Row>
            { filters.length > 0 && (
                <Row label={ __( 'Filter Panel', 'wp-user-frontend' ) } help={ __( 'How the filters show to visitors.', 'wp-user-frontend' ) }>
                    <div className="flex flex-col gap-3">
                        <Checkbox label={ __( 'Open the filter panel by default', 'wp-user-frontend' ) } value={ !! draft.filters_expanded } onChange={ ( filters_expanded ) => onChange( { filters_expanded } ) } />
                        <Checkbox label={ __( 'Show copy-link button', 'wp-user-frontend' ) } value={ false !== draft.show_copy_link } onChange={ ( show_copy_link ) => onChange( { show_copy_link } ) } />
                    </div>
                </Row>
            ) }
            <Row id="wpuf-ud-az" label={ __( 'A–Z Index', 'wp-user-frontend' ) } help={ __( 'Let visitors jump to members by first letter.', 'wp-user-frontend' ) }>
                <Checkbox id="wpuf-ud-az" label={ __( 'Show A–Z index bar', 'wp-user-frontend' ) } value={ !! draft.az_index } onChange={ ( az_index ) => onChange( { az_index } ) } />
                { draft.az_index && (
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                        <label htmlFor="wpuf-ud-az-by" className="text-sm font-medium text-gray-700">{ __( 'Index by', 'wp-user-frontend' ) }</label>
                        <Select id="wpuf-ud-az-by" className="w-56" options={ options.az_fields || [] } value={ draft.az_index_by || 'display_name' } onChange={ ( az_index_by ) => onChange( { az_index_by } ) } />
                    </div>
                ) }
            </Row>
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
