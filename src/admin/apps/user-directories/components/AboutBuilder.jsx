/**
 * About tab content (Pro): meta fields, sections, a post type's posts,
 * comments and images / files, each with who may see it. Items reorder by
 * drag (the builder's @dnd-kit list: mouse, touch, Space + arrows) or
 * Ctrl/Cmd + arrow keys on the handle. Free sees the same panel as
 * a Pro preview. Saved as develop's `about_tabs_content`.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Checkbox, MultiSelect, NumberInput, Select, TextInput, Textarea } from '@wpuf/components';
import { ChevronDown, FileText, GripVertical, Heading, Image, MessageSquare, Plus, Tag, Trash2 } from 'lucide-react';

import roleOptions from './roleOptions';
import { SortableList, SortableRow } from './Sortable';

export const TYPES = [
    { value: 'meta_field', label: __( 'Meta Field', 'wp-user-frontend' ), icon: Tag },
    { value: 'section', label: __( 'Section', 'wp-user-frontend' ), icon: Heading },
    { value: 'post_type', label: __( 'Post Type', 'wp-user-frontend' ), icon: FileText },
    { value: 'comment', label: __( 'Comment', 'wp-user-frontend' ), icon: MessageSquare },
    { value: 'image_file', label: __( 'Image/File', 'wp-user-frontend' ), icon: Image },
];

const PROFILE_FIELDS = [
    { value: 'user_login', label: __( 'Username', 'wp-user-frontend' ) },
    { value: 'first_name', label: __( 'First Name', 'wp-user-frontend' ) },
    { value: 'last_name', label: __( 'Last Name', 'wp-user-frontend' ) },
    { value: 'display_name', label: __( 'Display Name', 'wp-user-frontend' ) },
    { value: 'nickname', label: __( 'Nickname', 'wp-user-frontend' ) },
    { value: 'user_email', label: __( 'E-mail', 'wp-user-frontend' ) },
    { value: 'user_url', label: __( 'Website', 'wp-user-frontend' ) },
    { value: 'description', label: __( 'Biographical Info', 'wp-user-frontend' ) },
];

const blank = ( type ) => {
    const base = { id: Date.now(), type, label: '', profile_user_roles: [ 'all' ], viewer_roles: [ 'all' ] };

    switch ( type ) {
        case 'meta_field':
            return { ...base, meta_key: '', field_icon: '', viewer_subscription_packs: [ 'all' ], viewer_access_logic: 'and', field_view_type: 'hide', custom_message: '' };
        case 'section':
            return { ...base, field_icon: '' };
        case 'post_type':
        case 'comment':
            return { ...base, post_type: '', count: 5 };
        default:
            return { ...base, meta_key: '' };
    }
};

// "all" (or "logged_in") alone, or roles without it.
const exclusive = ( next, previous, only ) => {
    const added = next.find( ( value ) => ! previous.includes( value ) );

    if ( added && only.includes( added ) ) {
        return [ added ];
    }

    const rest = next.filter( ( value ) => ! only.includes( value ) );

    return rest.length ? rest : [ 'all' ];
};

/**
 * @param {Object}   props
 * @param {Object[]} props.items    About items.
 * @param {Object}   props.data     Pro data { post_types, meta_keys, icons_url, packs }.
 * @param {Object[]} props.roles    Roles [{ value, label }].
 * @param {Function} props.onChange ( items ) => void
 * @param {Function} props.IconPicker Icon picker component.
 * @param {Object}   props.errors   aboutErrors() of the last save attempt.
 */
export default function AboutBuilder( { items = [], data = {}, roles = [], onChange, IconPicker, errors = {} } ) {
    const [ adding, setAdding ] = useState( false );
    const [ open, setOpen ] = useState( () => new Set() );
    const list = Array.isArray( items ) ? items : [];
    const flatMeta = [ ...PROFILE_FIELDS, ...( data.meta_keys || [] ).map( ( key ) => ( { value: key, label: key } ) ) ];
    const profileRoles = [ { value: 'all', label: __( 'All', 'wp-user-frontend' ) }, ...roles ];
    const viewerRoles = [ ...profileRoles, { value: 'guest', label: __( 'Guest', 'wp-user-frontend' ) }, { value: 'logged_in', label: __( 'Logged In Users', 'wp-user-frontend' ) } ];
    const packs = [ { value: 'all', label: __( 'No Subscription Required', 'wp-user-frontend' ) }, ...( data.packs || [] ) ];

    // A failed save opens the items with problems and focuses the first one.
    useEffect( () => {
        const ids = Object.keys( errors );

        if ( ! ids.length ) {
            return;
        }

        setOpen( ( current ) => new Set( [ ...current, ...ids.map( ( id ) => ( Number( id ) || id ) ) ] ) );
        window.requestAnimationFrame( () => {
            const first = ids[ 0 ];
            const fieldKey = Object.keys( errors[ first ] )[ 0 ];

            const fieldId = `wpuf-ud-about-${ first }-${ fieldKey }`;
            // A searchable Select keeps its id off the focusable trigger: focus the field's first control.
            const target = document.getElementById( fieldId ) || document.getElementById( `${ fieldId }-error` )?.parentElement?.querySelector( 'button, input' );

            target?.focus();
        } );
    }, [ errors ] );

    const update = ( index, patch ) => onChange( list.map( ( item, at ) => ( at === index ? { ...item, ...patch } : item ) ) );

    const add = ( type ) => {
        const item = blank( type );

        onChange( [ ...list, item ] );
        setOpen( new Set( [ ...open, item.id ] ) );
        setAdding( false );
    };

    const move = ( from, to ) => {
        if ( null === from || to < 0 || to >= list.length || from === to ) {
            return;
        }

        const next = [ ...list ];
        const [ item ] = next.splice( from, 1 );

        next.splice( to, 0, item );
        onChange( next );
    };

    const toggle = ( id ) => {
        const next = new Set( open );

        next.has( id ) ? next.delete( id ) : next.add( id );
        setOpen( next );
    };

    const field = ( fieldId, label, control, help, error ) => (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={ fieldId } className="text-sm font-medium leading-5 text-gray-700">{ label }</label>
            { control }
            { error && <p id={ `${ fieldId }-error` } role="alert" className="m-0 text-xs text-red-600">{ error }</p> }
            { help && <p className="m-0 text-xs text-gray-500">{ help }</p> }
        </div>
    );

    return (
        <div>
            { list.length > 0 && (
                <SortableList ids={ list.map( ( item ) => item.id ) } onMove={ move }>
                <ul className="m-0 mb-3 flex list-none flex-col gap-2 p-0">
                    { list.map( ( item, index ) => {
                        const type = TYPES.find( ( entry ) => entry.value === item.type ) || TYPES[ 0 ];
                        const Icon = type.icon;
                        const expanded = open.has( item.id );
                        const key = `wpuf-ud-about-${ item.id }`;
                        const own = errors[ item.id ] || {};
                        const restricted = 'meta_field' === item.type && ( ! ( item.viewer_roles || [] ).includes( 'all' ) || ! ( item.viewer_subscription_packs || [] ).includes( 'all' ) );

                        return (
                            <SortableRow
                                key={ item.id }
                                id={ item.id }
                                onKeyDown={ ( event ) => {
                                    if ( ( event.ctrlKey || event.metaKey ) && [ 'ArrowUp', 'ArrowDown' ].includes( event.key ) ) {
                                        event.preventDefault();
                                        move( index, index + ( 'ArrowUp' === event.key ? -1 : 1 ) );
                                    }
                                } }
                                className={ ( dragging ) => `rounded-md border border-solid bg-white ${ dragging ? 'border-primary shadow-lg' : 'border-gray-200' }` }
                            >
                                { ( handle ) => (
                                <>
                                <div className="flex items-center gap-3 px-3 py-2.5">
                                    <button
                                        type="button"
                                        { ...handle }
                                        className="cursor-grab touch-none border-0 bg-transparent p-0 text-gray-400 hover:text-gray-700 active:cursor-grabbing"
                                        /* translators: %s: item name */
                                        aria-label={ sprintf( __( 'Reorder %s', 'wp-user-frontend' ), item.label || type.label ) }
                                    >
                                        <GripVertical size={ 16 } aria-hidden="true" />
                                    </button>
                                    <Icon size={ 16 } className="text-gray-500" aria-hidden="true" />
                                    <button type="button" onClick={ () => toggle( item.id ) } aria-expanded={ expanded } aria-controls={ key } className="flex flex-1 cursor-pointer items-center gap-2 border-0 bg-transparent p-0 text-left text-sm font-medium text-gray-900">
                                        <span className="text-gray-500">{ type.label }:</span>
                                        <span className="truncate">{ item.label || __( '(no label)', 'wp-user-frontend' ) }</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={ () => onChange( list.filter( ( _, at ) => at !== index ) ) }
                                        className="cursor-pointer border-0 bg-transparent p-1 text-gray-400 hover:text-red-600"
                                        /* translators: %s: item name */
                                        aria-label={ sprintf( __( 'Remove %s', 'wp-user-frontend' ), item.label || type.label ) }
                                    >
                                        <Trash2 size={ 16 } aria-hidden="true" />
                                    </button>
                                    <ChevronDown size={ 16 } className={ `text-gray-400 transition-transform ${ expanded ? '' : '-rotate-90' }` } aria-hidden="true" />
                                </div>
                                { expanded && (
                                    <div id={ key } className="grid gap-4 border-0 border-t border-solid border-gray-100 p-4 md:grid-cols-2">
                                        { field( `${ key }-label`, __( 'Label', 'wp-user-frontend' ), <TextInput id={ `${ key }-label` } value={ item.label } onChange={ ( label ) => update( index, { label } ) } placeholder={ __( 'Enter label', 'wp-user-frontend' ) } aria-invalid={ !! own.label } aria-describedby={ own.label ? `${ key }-label-error` : undefined } />, '', own.label ) }

                                        { [ 'meta_field', 'image_file' ].includes( item.type ) && field(
                                            `${ key }-meta`,
                                            __( 'Meta Key', 'wp-user-frontend' ),
                                            <Select id={ `${ key }-meta` } searchable options={ flatMeta } value={ item.meta_key } placeholder={ __( 'Select', 'wp-user-frontend' ) } onChange={ ( meta_key ) => update( index, { meta_key } ) } aria-invalid={ !! own.meta } />,
                                            'meta_field' === item.type ? __( 'Choose a meta field to display in the user profile.', 'wp-user-frontend' ) : '',
                                            own.meta
                                        ) }

                                        { [ 'meta_field', 'section' ].includes( item.type ) && IconPicker && field(
                                            `${ key }-icon`,
                                            __( 'Icon', 'wp-user-frontend' ),
                                            <IconPicker id={ `${ key }-icon` } value={ item.field_icon } iconsUrl={ data.icons_url } onChange={ ( field_icon ) => update( index, { field_icon } ) } />,
                                            __( 'Shown before the field label.', 'wp-user-frontend' )
                                        ) }

                                        { [ 'post_type', 'comment' ].includes( item.type ) && (
                                            <>
                                                { field( `${ key }-pt`, 'comment' === item.type ? __( 'Post Type Comment', 'wp-user-frontend' ) : __( 'Post Type', 'wp-user-frontend' ), <Select id={ `${ key }-pt` } options={ data.post_types || [] } value={ item.post_type } placeholder={ __( 'Select', 'wp-user-frontend' ) } onChange={ ( post_type ) => update( index, { post_type } ) } aria-invalid={ !! own.pt } />, '', own.pt ) }
                                                { field( `${ key }-count`, 'comment' === item.type ? __( 'Comment Count', 'wp-user-frontend' ) : __( 'Post Count', 'wp-user-frontend' ), <NumberInput id={ `${ key }-count` } value={ String( item.count ?? 5 ) } onChange={ ( count ) => update( index, { count: Math.max( 1, parseInt( count, 10 ) || 1 ) } ) } /> ) }
                                            </>
                                        ) }

                                        { field( `${ key }-proles`, __( 'Profile User Role', 'wp-user-frontend' ), <MultiSelect id={ `${ key }-proles` } options={ roleOptions( profileRoles, item.profile_user_roles ) } value={ item.profile_user_roles } onChange={ ( next ) => update( index, { profile_user_roles: exclusive( next, item.profile_user_roles || [], [ 'all' ] ) } ) } />, __( 'Show this if the viewed profile has one of these roles.', 'wp-user-frontend' ) ) }
                                        { field( `${ key }-vroles`, __( 'Viewer Role', 'wp-user-frontend' ), <MultiSelect id={ `${ key }-vroles` } options={ roleOptions( viewerRoles, item.viewer_roles ) } value={ item.viewer_roles } onChange={ ( next ) => update( index, { viewer_roles: exclusive( next, item.viewer_roles || [], [ 'all', 'logged_in' ] ) } ) } />, __( 'Show this only to viewers with these roles. "Guest" is a visitor who is not logged in.', 'wp-user-frontend' ) ) }

                                        { 'meta_field' === item.type && (
                                            <>
                                                { field( `${ key }-packs`, __( 'Viewer Subscription Pack', 'wp-user-frontend' ), <MultiSelect id={ `${ key }-packs` } options={ packs } value={ item.viewer_subscription_packs } onChange={ ( next ) => update( index, { viewer_subscription_packs: exclusive( next, item.viewer_subscription_packs || [], [ 'all' ] ) } ) } />, __( 'Show this only to viewers with these subscription packs. Needs a logged-in viewer.', 'wp-user-frontend' ) ) }
                                                { restricted && field( `${ key }-logic`, __( 'Access Logic', 'wp-user-frontend' ), <Select id={ `${ key }-logic` } options={ [ { value: 'and', label: __( 'Require Both', 'wp-user-frontend' ) }, { value: 'or', label: __( 'Require Either', 'wp-user-frontend' ) } ] } value={ item.viewer_access_logic } onChange={ ( viewer_access_logic ) => update( index, { viewer_access_logic } ) } />, __( 'Both: the viewer needs the role and the pack. Either: one is enough.', 'wp-user-frontend' ) ) }
                                                { restricted && field( `${ key }-view`, __( 'Restriction Behavior', 'wp-user-frontend' ), <Select id={ `${ key }-view` } options={ [ { value: 'hide', label: __( 'Hide completely', 'wp-user-frontend' ) }, { value: 'show_custom_message', label: __( 'Show custom message', 'wp-user-frontend' ) } ] } value={ item.field_view_type } onChange={ ( field_view_type ) => update( index, { field_view_type } ) } /> ) }
                                                { restricted && 'show_custom_message' === item.field_view_type && (
                                                    <div className="md:col-span-2">
                                                        { field(
                                                            `${ key }-msg`,
                                                            __( 'Custom Message', 'wp-user-frontend' ),
                                                            <Textarea id={ `${ key }-msg` } rows={ 4 } maxLength={ 500 } value={ item.custom_message } onChange={ ( custom_message ) => update( index, { custom_message: custom_message.slice( 0, 500 ) } ) } />,
                                                            /* translators: %d: characters used */
                                                            sprintf( __( '%d/500 characters. Placeholders: {login}, {register}, {subscriptions}', 'wp-user-frontend' ), ( item.custom_message || '' ).length )
                                                        ) }
                                                    </div>
                                                ) }
                                                <div className="flex flex-col gap-2 md:col-span-2">
                                                    <Checkbox id={ `${ key }-listing` } label={ __( 'Show in the member list (table and the designs with fields)', 'wp-user-frontend' ) } value={ !! item.show_in_listing } onChange={ ( show_in_listing ) => update( index, { show_in_listing } ) } />
                                                    <Checkbox id={ `${ key }-search` } label={ __( 'Search by this meta in user listing table', 'wp-user-frontend' ) } value={ !! item.search_by_meta } onChange={ ( search_by_meta ) => update( index, { search_by_meta } ) } />
                                                </div>
                                            </>
                                        ) }
                                    </div>
                                ) }
                                </>
                                ) }
                            </SortableRow>
                        );
                    } ) }
                </ul>
                </SortableList>
            ) }

            <Button variant="secondary" onClick={ () => setAdding( ! adding ) } aria-expanded={ adding }>
                <Plus size={ 16 } aria-hidden="true" />
                { __( 'Add Content', 'wp-user-frontend' ) }
            </Button>
            { adding && (
                <div className="mt-3 flex flex-wrap gap-2">
                    { TYPES.map( ( type ) => {
                        const Icon = type.icon;

                        return (
                            <Button key={ type.value } variant="secondary" size="sm" onClick={ () => add( type.value ) }>
                                <Icon size={ 14 } aria-hidden="true" />
                                { type.label }
                            </Button>
                        );
                    } ) }
                </div>
            ) }
        </div>
    );
}
