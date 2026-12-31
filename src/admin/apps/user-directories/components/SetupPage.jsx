/**
 * "Set up your Directory": one page with collapsible sections (develop's
 * five wizard steps): Directory Basics, Directory Layout, Filters and Tags, Profile Layout,
 * Profile Content, Colors and Corners and Page Display (new) and Advanced Control. Options and Pro locks come from the
 * server (DirectoryService::options()); the server checks every value again.
 * Leaving with unsaved changes asks first (in-app routes and page loads).
 *
 * @since WPUF_SINCE
 */
import { useDispatch } from '@wordpress/data';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Accordion, Button, Notice, ErrorState, MultiSelect, NumberInput, PageFooter, PageHeader, PageShell, PicRadio, ProBadge, ProPreview, Select, Skeleton, TextInput, Checkbox, Toggle, UnsavedGuard, notify } from '@wpuf/components';
import { AppWindow, ArrowLeft, Columns3, IdCard, LayoutGrid, ListChecks, ListFilter, Palette, Save, Settings2 } from 'lucide-react';

import { addRouteGuard } from '../../../app/client';
import { store } from '../store';
import { boot, goTo } from '../boot';
import AboutBuilder, { TYPES } from './AboutBuilder';
import DirectoryFeatures from './DirectoryFeatures';
import { PreFilters } from './MemberFilters';
import SetupDone from './SetupDone';
import Readiness from './Readiness';
import { getMemberCount } from '../api';
import { aboutErrors, pageWidthError } from '../store/validate';
import IconPicker from './IconPicker';
import DirectoryColors, { COLOR_KEYS } from './DirectoryColors';
import PageDisplay from './PageDisplay';
import roleOptions from './roleOptions';
import Row from './Row';
import TabsEditor from './TabsEditor';
import UserPicker from './UserPicker';

// Avatar size that suits each directory layout (develop's getOptimalAvatarSize).
const AVATAR_FOR_LAYOUT = { 'layout-1': '48', 'layout-2': '128', 'layout-3': '128', 'layout-4': '192', 'layout-5': '128', 'layout-6': '256', 'layout-7': '256', 'layout-8': '128', 'layout-9': '128', 'layout-10': '128', 'layout-11': '80', 'layout-12': '80', 'layout-13': '256', 'layout-14': '80', 'layout-15': '256', 'layout-16': '256', 'layout-17': '128', 'layout-18': '128' };

// Pro's cards whose photo fills the card: the avatar size is its height (src/frontend/user-directory/layouts.js, `fills`).
const FILLED_LAYOUTS = [ 'layout-13', 'layout-15', 'layout-16' ];
// Pro's cards that show the About fields ticked for the list (MemberService::FIELD_LAYOUTS).
const FIELD_LAYOUTS = [ 'layout-11', 'layout-12', 'layout-13', 'layout-14', 'layout-15', 'layout-16', 'layout-17', 'layout-18' ];

// An on/off setting as the server reads it (MemberService::enabled(): unset is on).
const isOn = ( value ) => undefined === value || [ true, 1, '1', 'yes', 'on', 'true' ].includes( value );

/**
 * The table columns the directory shows (MemberService::columns(): none
 * saved is display name + email, develop's old username + name default is
 * email + name), without the avatar, which has its own checkbox.
 *
 * @param {Array|string} columns Stored columns.
 *
 * @return {string[]} Column keys.
 */
const columnsOf = ( columns ) => {
    const keys = ( Array.isArray( columns ) ? columns : String( columns || '' ).split( ',' ) ).map( ( key ) => key.trim() ).filter( ( key ) => key && 'avatar' !== key );

    if ( 'user_login,display_name' === keys.join() ) {
        return [ 'user_email', 'display_name' ];
    }

    return keys.length ? keys : [ 'display_name', 'user_email' ];
};

const SECTIONS = [ 'basics', 'directory', 'filters', 'profile', 'content', 'colors', 'display', 'advanced' ];

// Pro-only directory features, shown locked to free sites (#1946).
const PRO_FEATURES = [
    __( 'Visitor Grid / List view toggle', 'wp-user-frontend' ),
    __( 'A–Z alphabetical index bar', 'wp-user-frontend' ),
    __( 'Advanced faceted filter bar', 'wp-user-frontend' ),
    __( 'Shareable / copy-link filtered view', 'wp-user-frontend' ),
    __( 'Member tags on profiles, with a tag filter', 'wp-user-frontend' ),
];

/**
 * The editable values of stored settings (aliases folded into the keys the
 * page edits).
 *
 * @param {Object} settings Stored settings.
 *
 * @return {Object} Draft.
 */
const draftOf = ( settings ) => {
    let roles = settings.roles;

    if ( 'string' === typeof roles ) {
        roles = roles ? roles.split( ',' ) : [];
    }

    return {
        ...settings,
        roles: Array.isArray( roles ) && roles.length ? roles : [ 'all' ],
        orderby: String( settings.default_sort_by || settings.orderby || 'id' ).replace( /^ID$/, 'id' ),
        order: String( settings.default_sort_order || settings.order || 'desc' ).toLowerCase(),
        users_per_page: String( settings.users_per_page || settings.max_item_per_page || settings.per_page || 10 ),
        max_item: settings.max_item && Number( settings.max_item ) > 0 ? String( settings.max_item ) : '',
        excluded_users: Array.isArray( settings.excluded_users ) ? settings.excluded_users : [],
        avatar_size: String( settings.avatar_size || AVATAR_FOR_LAYOUT[ settings.directory_layout ] || '128' ),
        show_avatar_in_table: false !== settings.show_avatar_in_table,
        name_format: settings.name_format || 'full_name',
        show_email: isOn( settings.show_email ),
        show_phone: isOn( settings.show_phone ),
        columns: columnsOf( settings.columns ),
        color_source: settings.color_source || 'default',
        ...Object.fromEntries( COLOR_KEYS.map( ( key ) => [ key, settings[ key ] || '' ] ) ),
        corner_style: settings.corner_style || 'soft',
        cover_style: settings.cover_style || 'plain',
        cover_image: Number( settings.cover_image ) || 0,
        page_width: settings.page_width || 'theme',
        page_max_width: String( settings.page_max_width || 1200 ),
        page_header: isOn( settings.page_header ),
        page_footer: isOn( settings.page_footer ),
        page_title: isOn( settings.page_title ),
        // Never saved: no title above a profile.
        page_profile_title: undefined !== settings.page_profile_title && isOn( settings.page_profile_title ),
        enable_search: isOn( settings.enable_search ),
        search_placeholder: settings.search_placeholder || '',
    };
};

/**
 * @param {Object} props
 * @param {number} props.id        Directory id (0: new).
 * @param {Object} [props.context] App route context.
 */
export default function SetupPage( { id: routeId, context } ) {
    // A new directory becomes this page's directory once created (no remount).
    const [ id, setId ] = useState( routeId );
    const { options = {}, docsUrl } = boot();
    const pro = !! options.pro;
    // Develop's wizard success step, shown once right after a create.
    const [ done, setDone ] = useState( false );
    const { fetchDirectory, saveDirectory } = useDispatch( store );
    const [ title, setTitle ] = useState( '' );
    const [ draft, setDraft ] = useState( null );
    const [ initial, setInitial ] = useState( '' );
    const [ pages, setPages ] = useState( [] );
    // Users the chosen roles list (null: counting), for the "no members yet" warning.
    const [ memberCount, setMemberCount ] = useState( null );
    const [ loadError, setLoadError ] = useState( null );
    const [ errors, setErrors ] = useState( {} );
    const [ saving, setSaving ] = useState( false );
    const [ openSections, setOpenSections ] = useState( () => new Set( [ 'basics' ] ) );
    const [ leaving, setLeaving ] = useState( false );
    const pendingLeave = useRef( null );
    // A double click lands before `saving` re-renders the button disabled: one save at a time.
    const inFlight = useRef( false );
    // What is on screen now (a save compares it with what it sent).
    const onScreen = useRef( '' );

    const load = () => {
        setLoadError( null );

        if ( ! id ) {
            // A new directory shows each user's own WordPress display name.
            const next = draftOf( { name_format: 'display_name', ...( options.defaults || {} ) } );

            setTitle( '' );
            setDraft( next );
            setInitial( JSON.stringify( [ '', next ] ) );

            return undefined;
        }

        const controller = new window.AbortController();

        fetchDirectory( id, controller.signal ).then( ( directory ) => {
            const next = draftOf( directory.settings || {} );

            setTitle( directory.title || '' );
            setDraft( next );
            setPages( directory.pages || [] );
            setInitial( JSON.stringify( [ directory.title || '', next ] ) );
        } ).catch( ( error ) => ! controller.signal.aborted && setLoadError( error ) );

        return () => controller.abort();
    };

    useEffect( load, [ routeId ] ); // eslint-disable-line react-hooks/exhaustive-deps

    // Count the members the roles / exclusions list, after a pause in editing.
    const rolesKey = JSON.stringify( [ draft?.roles, ( draft?.excluded_users || [] ).map( ( user ) => user.id ) ] );

    useEffect( () => {
        if ( ! draft ) {
            return undefined;
        }

        const controller = new window.AbortController();
        const timer = window.setTimeout( () => {
            getMemberCount( draft.roles, ( draft.excluded_users || [] ).map( ( user ) => user.id ), controller.signal )
                .then( ( result ) => setMemberCount( result.count ) )
                .catch( () => ! controller.signal.aborted && setMemberCount( null ) );
        }, 400 );

        return () => {
            window.clearTimeout( timer );
            controller.abort();
        };
    }, [ rolesKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

    onScreen.current = JSON.stringify( [ title, draft ] );

    const dirty = null !== draft && onScreen.current !== initial;

    // In-app navigation away with unsaved changes asks first.
    useEffect( () => addRouteGuard( () => {
        if ( ! dirty ) {
            return true;
        }

        setLeaving( true );

        return new Promise( ( resolve ) => {
            pendingLeave.current = resolve;
        } );
    } ), [ dirty ] );

    const set = ( patch ) => {
        setDraft( ( current ) => ( { ...current, ...patch } ) );
        setErrors( ( current ) => {
            const next = { ...current };

            Object.keys( patch ).forEach( ( key ) => delete next[ key ] );

            // About items keep their errors under `about`: an edit there clears them.
            if ( 'about_tabs_content' in patch ) {
                delete next.about;
            }

            return next;
        } );
    };

    const validate = () => {
        const next = {};
        const perPage = parseInt( draft.users_per_page, 10 );

        if ( ! title.trim() ) {
            next.title = __( 'Enter a name for the directory.', 'wp-user-frontend' );
        }

        if ( ! ( perPage >= 1 && perPage <= 100 ) ) {
            next.users_per_page = __( 'Enter a number from 1 to 100.', 'wp-user-frontend' );
        }

        if ( '' !== draft.max_item && ! ( parseInt( draft.max_item, 10 ) >= 1 ) ) {
            next.max_item = __( 'Enter a number above 0, or leave it empty for all users.', 'wp-user-frontend' );
        }

        const widthError = pageWidthError( draft.page_width, draft.page_max_width );

        if ( widthError ) {
            next.page_max_width = widthError;
        }

        if ( 'image' === draft.cover_style && ! draft.cover_image ) {
            next.cover_image = __( 'Choose an image, or another cover.', 'wp-user-frontend' );
        }

        if ( options.pro ) {
            // Items saved before with an empty label or meta key still save (aboutErrors()).
            const about = aboutErrors( draft.about_tabs_content, initial ? JSON.parse( initial )[ 1 ]?.about_tabs_content : [] );

            if ( Object.keys( about ).length ) {
                next.about = about;
            }
        }

        setErrors( next );

        // Open the section of the first problem and focus it (About items focus themselves).
        const first = [ [ 'title', 'basics', 'wpuf-ud-title' ], [ 'about', 'content', '' ], [ 'page_max_width', 'display', 'wpuf-ud-page-max-width' ], [ 'cover_image', 'display', 'wpuf-ud-cover-image' ], [ 'users_per_page', 'advanced', 'wpuf-ud-per-page' ], [ 'max_item', 'advanced', 'wpuf-ud-max' ] ].find( ( [ key ] ) => next[ key ] );

        if ( first ) {
            setOpenSections( ( current ) => new Set( [ ...current, first[ 1 ] ] ) );

            if ( first[ 2 ] ) {
                window.requestAnimationFrame( () => document.getElementById( first[ 2 ] )?.focus() );
            }
        }

        return ! Object.keys( next ).length;
    };

    const save = async () => {
        if ( inFlight.current || ! validate() ) {
            return;
        }

        inFlight.current = true;
        setSaving( true );

        const sent = onScreen.current;

        try {
            const saved = await saveDirectory( id, title.trim(), {
                ...draft,
                users_per_page: parseInt( draft.users_per_page, 10 ),
                max_item: '' === draft.max_item ? -1 : parseInt( draft.max_item, 10 ),
                page_max_width: parseInt( draft.page_max_width, 10 ),
            } );
            const next = draftOf( saved.settings || {} );

            setPages( saved.pages || [] );
            setInitial( JSON.stringify( [ saved.title, next ] ) );

            // Edits typed while it saved stay (and stay unsaved); otherwise show the server copy.
            if ( onScreen.current === sent ) {
                setTitle( saved.title );
                setDraft( next );
            }

            if ( id ) {
                notify( __( 'Directory saved.', 'wp-user-frontend' ) );
            } else {
                // The new directory's edit route, without a remount, behind the success screen.
                setId( saved.id );
                setDone( true );
                window.scrollTo( 0, 0 );
                context?.navigate?.( `/user-directories/${ saved.id }/edit`, { replace: true, adopt: true } );
            }
        } catch ( error ) {
            notify( error.message || __( 'The directory could not be saved.', 'wp-user-frontend' ), 'error' );
        }

        inFlight.current = false;
        setSaving( false );
    };

    const sectionProps = ( key ) => ( {
        variant: 'card',
        open: openSections.has( key ),
        onToggle: ( isOpen ) => setOpenSections( ( current ) => {
            const next = new Set( current );

            isOpen ? next.add( key ) : next.delete( key );

            return next;
        } ),
    } );

    const asMap = ( list = [] ) => Object.fromEntries( list.map( ( option ) => [ option.value, option ] ) );
    const sortOptions = useMemo( () => {
        const list = ( options.sort || [] ).map( ( option ) => ( { value: option.value, label: option.label, disabled: option.pro } ) );

        // Pro: sort by an About tab meta field too.
        if ( pro && draft ) {
            ( draft.about_tabs_content || [] ).forEach( ( item ) => {
                if ( 'meta_field' === item.type && item.meta_key && ! list.some( ( option ) => option.value === item.meta_key ) ) {
                    list.push( { value: item.meta_key, label: item.label || item.meta_key } );
                }
            } );
        }

        return list;
    }, [ options.sort, pro, draft ] );

    if ( loadError ) {
        return (
            <PageShell>
                <PageHeader utm="wpuf-user-directories" />
                <ErrorState title={ __( 'Could not load the directory', 'wp-user-frontend' ) } message={ loadError.message } onRetry={ load } />
                <PageFooter />
            </PageShell>
        );
    }

    if ( done ) {
        return (
            <PageShell>
                <PageHeader utm="wpuf-user-directories" />
                <SetupDone id={ id } title={ title } images={ options.images } docsUrl={ docsUrl } onEdit={ () => setDone( false ) } />
                <PageFooter />
            </PageShell>
        );
    }

    const lockedSizes = ( options.avatar_sizes || [] );
    // The layout's recommended size, when this site may pick it (a Pro size keeps the current one).
    const freeSize = ( value ) => ( lockedSizes.some( ( size ) => size.value === value && ! size.pro ) ? value : undefined );
    const recommended = AVATAR_FOR_LAYOUT[ draft?.directory_layout ];

    return (
        <PageShell>
            <PageHeader utm="wpuf-user-directories" />

            <div className="wpuf-user-directory-setup mt-6 pb-10">
                <button type="button" onClick={ () => goTo( '/user-directories' ) } className="inline-flex cursor-pointer items-center gap-1.5 border-0 bg-transparent p-0 text-sm text-gray-500 hover:text-gray-900">
                    <ArrowLeft size={ 16 } aria-hidden="true" />
                    { __( 'User Directories', 'wp-user-frontend' ) }
                </button>
                <div className="mt-3">
                    <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'Set up your Directory', 'wp-user-frontend' ) }</h1>
                    <p className="m-0 mt-1 text-sm text-gray-500">{ __( 'Choose who is listed, how the directory and the profiles look, and how visitors browse them.', 'wp-user-frontend' ) }</p>
                </div>

                <Readiness id={ id } title={ title } pages={ pages } checks={ boot().checks || [] } />

                { ! draft ? (
                    <div className="mt-6 rounded-[10px] border border-solid border-gray-200 bg-white p-6 shadow-sm" role="status" aria-label={ __( 'Loading…', 'wp-user-frontend' ) }>
                        <Skeleton lines={ 6 } />
                    </div>
                ) : (
                    <>
                        <Accordion
                            { ...sectionProps( 'basics' ) }
                            icon={ <ListChecks size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Directory Basics', 'wp-user-frontend' ) }
                            description={ __( 'Name the directory and choose who it lists.', 'wp-user-frontend' ) }
                        >
                            <Row id="wpuf-ud-title" label={ __( 'Directory Title', 'wp-user-frontend' ) } help={ __( 'A clear name helps you find it later among other directories.', 'wp-user-frontend' ) } error={ errors.title }>
                                <TextInput
                                    id="wpuf-ud-title"
                                    value={ title }
                                    onChange={ ( next ) => {
                                        setTitle( next );
                                        setErrors( ( current ) => ( { ...current, title: undefined } ) );
                                    } }
                                    placeholder={ __( 'Directory Title', 'wp-user-frontend' ) }
                                    maxLength={ 200 }
                                    aria-invalid={ !! errors.title }
                                    aria-describedby={ errors.title ? 'wpuf-ud-title-error' : undefined }
                                    className="h-9 w-full max-w-md px-3 text-sm"
                                />
                            </Row>
                            <Row id="wpuf-ud-roles" label={ __( 'Who do you want to include', 'wp-user-frontend' ) } help={ __( 'Only users with these roles are listed.', 'wp-user-frontend' ) }>
                                <MultiSelect
                                    id="wpuf-ud-roles"
                                    className="max-w-md"
                                    options={ roleOptions( [ { value: 'all', label: __( 'All', 'wp-user-frontend' ) }, ...( options.roles || [] ) ], draft.roles ) }
                                    value={ draft.roles }
                                    onChange={ ( next ) => {
                                        const added = next.find( ( role ) => ! draft.roles.includes( role ) );
                                        const roles = 'all' === added ? [ 'all' ] : next.filter( ( role ) => 'all' !== role );

                                        set( { roles: roles.length ? roles : [ 'all' ] } );
                                    } }
                                />
                                { 0 === memberCount && (
                                    <Notice
                                        tone="warning"
                                        className="mt-3 max-w-md"
                                        action={ <Button size="sm" variant="secondary" href={ boot().addUsers } target="_blank" rel="noopener noreferrer">{ __( 'Add users', 'wp-user-frontend' ) }</Button> }
                                    >
                                        { __( 'No users have these roles yet, so the directory will be empty.', 'wp-user-frontend' ) }
                                    </Notice>
                                ) }
                                { memberCount > 0 && (
                                    <p className="m-0 mt-2 text-xs text-gray-500">
                                        { /* translators: %s: number of users */ }
                                        { sprintf( _n( '%s user is listed.', '%s users are listed.', memberCount, 'wp-user-frontend' ), memberCount.toLocaleString() ) }
                                    </p>
                                ) }
                            </Row>
                            <Row id="wpuf-ud-exclude" label={ __( 'Exclude specific users', 'wp-user-frontend' ) } help={ __( 'Leave these users out even when their role is included.', 'wp-user-frontend' ) }>
                                <div className="max-w-md">
                                    <UserPicker id="wpuf-ud-exclude" value={ draft.excluded_users } onChange={ ( excluded_users ) => set( { excluded_users } ) } />
                                </div>
                            </Row>
                            { pro && (
                                <Row label={ __( 'Only list matching members', 'wp-user-frontend' ) } help={ __( 'Members have to match every rule. Visitors do not see the rules and can not turn them off.', 'wp-user-frontend' ) }>
                                    <PreFilters fields={ options.facet_fields || [] } rows={ Array.isArray( draft.pre_filters ) ? draft.pre_filters : [] } onChange={ ( pre_filters ) => set( { pre_filters } ) } />
                                </Row>
                            ) }
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'directory' ) }
                            icon={ <LayoutGrid size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Directory Layout', 'wp-user-frontend' ) }
                            description={ __( 'How the list of users looks: a table, grids or side cards.', 'wp-user-frontend' ) }
                        >
                            <div className="p-6">
                                <PicRadio
                                    id="wpuf-ud-directory-layout"
                                    size="lg"
                                    limit={ 5 }
                                    utm="wpuf-user-directory-layout"
                                    options={ asMap( options.directory_layouts ) }
                                    value={ draft.directory_layout }
                                    onChange={ ( layout ) => set( { directory_layout: layout, avatar_size: freeSize( AVATAR_FOR_LAYOUT[ layout ] ) || draft.avatar_size } ) }
                                />
                                { pro && FIELD_LAYOUTS.includes( draft.directory_layout ) && (
                                    <p id="wpuf-ud-layout-fields" className="m-0 mt-4 text-sm text-gray-500">
                                        { __( 'This design can also show About fields, such as a job title and a team: under Profile Content, tick "Show in the member list" on a field. The first one is the line under the name, the second one the label.', 'wp-user-frontend' ) }
                                        { 'layout-15' === draft.directory_layout && ' ' + __( 'Portraits has room for these two only; the bio and the other fields show on the profile.', 'wp-user-frontend' ) }
                                    </p>
                                ) }
                            </div>
                            { pro && (
                                <Row id="wpuf-ud-show-members" label={ __( 'Show Members', 'wp-user-frontend' ) } help={ __( 'After search or filter: the directory stays empty until a visitor searches or filters. It needs the search box, the A–Z index or a visitor filter.', 'wp-user-frontend' ) }>
                                    <Select id="wpuf-ud-show-members" className="w-56" options={ [ { value: 'on_load', label: __( 'On page load', 'wp-user-frontend' ) }, { value: 'after_search', label: __( 'After search or filter', 'wp-user-frontend' ) } ] } value={ draft.show_members || 'on_load' } onChange={ ( show_members ) => set( { show_members } ) } />
                                </Row>
                            ) }
                            { pro && 'layout-1' === draft.directory_layout && (
                                <Row id="wpuf-ud-columns" label={ __( 'Table Columns', 'wp-user-frontend' ) } help={ __( 'The columns of the table, in this order. Email shows only while Show email is on; the avatar is set under Advanced Control.', 'wp-user-frontend' ) }>
                                    { /* At least one column: none saved means the default columns. */ }
                                    <MultiSelect id="wpuf-ud-columns" className="max-w-md" options={ options.table_columns || [] } value={ draft.columns } onChange={ ( columns ) => columns.length && set( { columns } ) } />
                                </Row>
                            ) }
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'filters' ) }
                            icon={ <ListFilter size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Filters and Tags', 'wp-user-frontend' ) }
                            description={ __( 'How visitors narrow the list: filters, first letters and member tags.', 'wp-user-frontend' ) }
                        >
                            { pro && <DirectoryFeatures draft={ draft } options={ options } onChange={ set } /> }
                            { ! pro && (
                                <Row label={ __( 'More directory features', 'wp-user-frontend' ) } badge={ <ProBadge utm="wpuf-user-directory-features" /> }>
                                    <ProPreview utm="wpuf-user-directory-features" className="max-w-md" bodyClassName="flex flex-col gap-3 p-1">
                                        { PRO_FEATURES.map( ( label ) => <Toggle key={ label } label={ label } value="off" /> ) }
                                    </ProPreview>
                                </Row>
                            ) }
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'profile' ) }
                            icon={ <IdCard size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Profile Layout', 'wp-user-frontend' ) }
                            description={ __( 'How a single user profile looks.', 'wp-user-frontend' ) }
                        >
                            <div className="p-6">
                                <PicRadio
                                    id="wpuf-ud-profile-layout"
                                    size="lg"
                                    limit={ 5 }
                                    utm="wpuf-user-directory-profile-layout"
                                    options={ asMap( options.profile_layouts ) }
                                    value={ draft.profile_layout }
                                    onChange={ ( profile_layout ) => set( { profile_layout } ) }
                                />
                            </div>
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'content' ) }
                            icon={ <Columns3 size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Profile Content', 'wp-user-frontend' ) }
                            description={ __( 'The tabs of a profile and what the About tab shows.', 'wp-user-frontend' ) }
                        >
                            <Row label={ __( 'Profile Tabs', 'wp-user-frontend' ) } help={ __( 'Drag to reorder. Switch tabs on or off and rename them with the pencil.', 'wp-user-frontend' ) }>
                                <TabsEditor tabs={ options.tabs || [] } settings={ draft } pro={ pro } onChange={ set } />
                            </Row>
                            <Row
                                label={ __( 'About Tab', 'wp-user-frontend' ) }
                                help={ __( 'Show profile fields, custom meta (WPUF fields too), sections, posts, comments and files in the About tab.', 'wp-user-frontend' ) }
                                badge={ ! pro && <ProBadge utm="wpuf-user-directory-add-content" /> }
                            >
                                { pro ? (
                                    <AboutBuilder
                                        items={ draft.about_tabs_content }
                                        data={ options.about || {} }
                                        roles={ options.roles || [] }
                                        IconPicker={ IconPicker }
                                        errors={ errors.about }
                                        onChange={ ( about_tabs_content ) => set( { about_tabs_content } ) }
                                    />
                                ) : (
                                    <ProPreview utm="wpuf-user-directory-add-content" bodyClassName="flex flex-wrap gap-2 p-1">
                                        { TYPES.map( ( type ) => {
                                            const Icon = type.icon;

                                            return (
                                                <Button key={ type.value } variant="secondary" size="sm">
                                                    <Icon size={ 14 } aria-hidden="true" />
                                                    { type.label }
                                                </Button>
                                            );
                                        } ) }
                                    </ProPreview>
                                ) }
                            </Row>
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'colors' ) }
                            icon={ <Palette size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Colors and Corners', 'wp-user-frontend' ) }
                            description={ __( 'The colors and the corner style of the member list and the profiles.', 'wp-user-frontend' ) }
                        >
                            <DirectoryColors draft={ draft } onChange={ set } />
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'display' ) }
                            icon={ <AppWindow size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Page Display', 'wp-user-frontend' ) }
                            description={ __( 'The width, header, footer, title and search box of the page the directory is on, and the default cover.', 'wp-user-frontend' ) }
                        >
                            <PageDisplay draft={ draft } errors={ errors } onChange={ set } />
                        </Accordion>

                        <Accordion
                            { ...sectionProps( 'advanced' ) }
                            icon={ <Settings2 size={ 16 } aria-hidden="true" /> }
                            title={ __( 'Advanced Control', 'wp-user-frontend' ) }
                            description={ __( 'Paging, sorting, profile links, social profiles and image sizes.', 'wp-user-frontend' ) }
                        >
                            <Row id="wpuf-ud-per-page" label={ __( 'Users Per Page', 'wp-user-frontend' ) } help={ __( 'How many users one page of the directory shows, from 1 to 100.', 'wp-user-frontend' ) } error={ errors.users_per_page }>
                                <NumberInput id="wpuf-ud-per-page" className="h-9 w-32 px-3 text-sm" min={ 1 } max={ 100 } value={ draft.users_per_page } onChange={ ( users_per_page ) => set( { users_per_page } ) } aria-invalid={ !! errors.users_per_page } aria-describedby={ errors.users_per_page ? 'wpuf-ud-per-page-error' : undefined } />
                            </Row>
                            <Row id="wpuf-ud-max" label={ __( 'Number of Users in Directory', 'wp-user-frontend' ) } help={ __( 'The most users the directory lists. Leave empty for all users.', 'wp-user-frontend' ) } error={ errors.max_item }>
                                <NumberInput id="wpuf-ud-max" className="h-9 w-32 px-3 text-sm" min={ 1 } value={ draft.max_item } placeholder={ __( 'All', 'wp-user-frontend' ) } onChange={ ( max_item ) => set( { max_item } ) } aria-invalid={ !! errors.max_item } aria-describedby={ errors.max_item ? 'wpuf-ud-max-error' : undefined } />
                            </Row>
                            <Row id="wpuf-ud-sort" label={ __( 'Default Sort', 'wp-user-frontend' ) } help={ pro ? __( 'The field users are sorted by, and the order. About tab meta fields can be used too.', 'wp-user-frontend' ) : __( 'The field users are sorted by, and the order.', 'wp-user-frontend' ) } badge={ ! pro && <ProBadge utm="wpuf-user-directory-sort-by" /> }>
                                <div className="flex flex-wrap gap-3">
                                    <Select id="wpuf-ud-sort" className="w-56" options={ sortOptions } value={ draft.orderby } onChange={ ( orderby ) => set( { orderby } ) } aria-label={ __( 'Sort by', 'wp-user-frontend' ) } />
                                    <Select className="w-32" options={ [ { value: 'asc', label: __( 'Ascending', 'wp-user-frontend' ) }, { value: 'desc', label: __( 'Descending', 'wp-user-frontend' ) } ] } value={ draft.order } onChange={ ( order ) => set( { order } ) } aria-label={ __( 'Sort order', 'wp-user-frontend' ) } />
                                </div>
                            </Row>
                            <Row id="wpuf-ud-permalink" label={ __( 'Profile Permalink Structure', 'wp-user-frontend' ) } help={ __( 'Profile links use the username (john-doe) or the user ID (123).', 'wp-user-frontend' ) }>
                                <Select id="wpuf-ud-permalink" className="w-56" options={ options.permalinks || [] } value={ draft.profile_base || 'username' } onChange={ ( profile_base ) => set( { profile_base } ) } />
                            </Row>
                            <Row id="wpuf-ud-name-format" label={ __( 'Name to Show', 'wp-user-frontend' ) } help={ __( 'The name on the directory cards and in the table Name column. A user without that name shows the display name. The profile keeps the display name.', 'wp-user-frontend' ) }>
                                <Select id="wpuf-ud-name-format" className="w-72" options={ options.name_formats || [] } value={ draft.name_format } onChange={ ( name_format ) => set( { name_format } ) } />
                            </Row>
                            <Row id="wpuf-ud-contact" label={ __( 'Contact Details', 'wp-user-frontend' ) } help={ __( 'Email and phone in the directory list. Only logged-in visitors see them.', 'wp-user-frontend' ) }>
                                <div className="flex flex-col gap-3">
                                    <Checkbox id="wpuf-ud-contact" label={ __( 'Show email', 'wp-user-frontend' ) } value={ draft.show_email } onChange={ ( show_email ) => set( { show_email } ) } />
                                    <Checkbox id="wpuf-ud-show-phone" label={ __( 'Show phone', 'wp-user-frontend' ) } value={ draft.show_phone } onChange={ ( show_phone ) => set( { show_phone } ) } />
                                </div>
                            </Row>
                            <Row id="wpuf-ud-social" label={ __( 'Social Profiles', 'wp-user-frontend' ) } help={ __( 'Social links shown on profiles. Set up the matching WPUF social fields in the account too.', 'wp-user-frontend' ) } badge={ ! pro && <ProBadge utm="wpuf-user-directory-social-profiles" /> }>
                                { pro ? (
                                    <MultiSelect id="wpuf-ud-social" className="max-w-md" options={ options.socials || [] } value={ draft.social_fields || [] } onChange={ ( social_fields ) => set( { social_fields } ) } placeholder={ __( 'Select social profiles…', 'wp-user-frontend' ) } />
                                ) : (
                                    <ProPreview utm="wpuf-user-directory-social-profiles" className="max-w-md">
                                        <MultiSelect id="wpuf-ud-social" options={ options.socials || [] } value={ [] } placeholder={ __( 'Select social profiles…', 'wp-user-frontend' ) } />
                                    </ProPreview>
                                ) }
                            </Row>
                            <Row id="wpuf-ud-gallery" label={ __( 'Profile Gallery Image Size', 'wp-user-frontend' ) } help={ __( 'Image size of the files and pictures on a profile.', 'wp-user-frontend' ) }>
                                <Select id="wpuf-ud-gallery" className="w-72" options={ ( options.profile_sizes || [] ).map( ( size ) => ( { value: size.value, label: size.pro ? `${ size.label } (Pro)` : size.label, disabled: size.pro } ) ) } value={ draft.profile_size } onChange={ ( profile_size ) => set( { profile_size } ) } />
                            </Row>
                            { 'layout-1' === draft.directory_layout && (
                                <Row id="wpuf-ud-table-avatar" label={ __( 'Avatar in Table Layout', 'wp-user-frontend' ) } help={ __( 'Hide avatars for a more compact table.', 'wp-user-frontend' ) }>
                                    <Checkbox id="wpuf-ud-table-avatar" label={ __( 'Show avatar in table layout', 'wp-user-frontend' ) } value={ draft.show_avatar_in_table } onChange={ ( show_avatar_in_table ) => set( { show_avatar_in_table } ) } />
                                </Row>
                            ) }
                            <Row
                                label={ __( 'Avatar Size', 'wp-user-frontend' ) }
                                /* translators: %s: avatar size in pixels */
                                help={ ( recommended ? sprintf( __( 'Avatar size in the directory (profiles are not changed). Recommended for this layout: %1$s×%1$s px.', 'wp-user-frontend' ), recommended ) : __( 'Avatar size in the directory (profiles are not changed).', 'wp-user-frontend' ) ) + ( FILLED_LAYOUTS.includes( draft.directory_layout ) ? ' ' + __( 'In this design the photo fills the card: a smaller size makes it lower.', 'wp-user-frontend' ) : '' ) }
                            >
                                <div role="radiogroup" aria-label={ __( 'Avatar Size', 'wp-user-frontend' ) } className="flex flex-wrap gap-2">
                                    { lockedSizes.map( ( size ) => {
                                        const selected = String( draft.avatar_size ) === size.value;

                                        return (
                                            <span key={ size.value } className="group/size relative">
                                                <button
                                                    type="button"
                                                    role="radio"
                                                    aria-checked={ selected }
                                                    aria-disabled={ size.pro || undefined }
                                                    onClick={ () => ! size.pro && set( { avatar_size: size.value } ) }
                                                    className={ `flex h-9 min-w-20 items-center justify-center gap-1 rounded-md border border-solid px-3 text-sm ${ size.pro ? 'cursor-not-allowed text-gray-400' : 'cursor-pointer text-gray-700' } ${ selected ? 'border-primary bg-primary/5 font-medium text-gray-900 ring-2 ring-primary/15' : 'border-gray-200 bg-white hover:border-gray-300' }` }
                                                >
                                                    { size.label }
                                                    { recommended === size.value && <span className="ml-1 rounded bg-emerald-100 px-1 text-[10px] font-semibold uppercase text-emerald-800">{ __( 'Rec', 'wp-user-frontend' ) }</span> }
                                                </button>
                                                { /* Pro sizes: the badge shows in the middle of the chip on hover or keyboard focus. */ }
                                                { size.pro && <span className="pointer-events-none absolute inset-0 flex items-center justify-center rounded-md bg-white/85 opacity-0 transition-opacity duration-150 group-hover/size:pointer-events-auto! group-hover/size:opacity-100! group-focus-within/size:pointer-events-auto! group-focus-within/size:opacity-100!"><ProBadge utm="wpuf-user-directory-avatar-size" /></span> }
                                            </span>
                                        );
                                    } ) }
                                </div>
                            </Row>
                        </Accordion>

                        { /* Settings' sticky save card: follows the window bottom, sits above the logo footer. */ }
                        <div className="sticky bottom-0 z-10 mt-6 flex items-center justify-end gap-3 rounded-[10px] border border-solid border-gray-200 bg-white px-6 py-4 shadow-[0_-1px_3px_rgba(0,0,0,0.06)]">
                            { dirty && <span className="me-auto text-xs text-gray-400">{ __( 'Unsaved changes', 'wp-user-frontend' ) }</span> }
                            <Button variant="secondary" size="lg" onClick={ () => goTo( '/user-directories' ) } disabled={ saving }>{ __( 'Cancel', 'wp-user-frontend' ) }</Button>
                            <Button size="lg" onClick={ save } busy={ saving } disabled={ saving || ( id && ! dirty ) }>
                                { ! saving && <Save size={ 16 } aria-hidden="true" /> }
                                { id ? __( 'Save Changes', 'wp-user-frontend' ) : __( 'Create Directory', 'wp-user-frontend' ) }
                            </Button>
                        </div>
                    </>
                ) }
            </div>

            <UnsavedGuard
                dirty={ dirty }
                open={ leaving }
                message={ __( 'You have unsaved changes in this directory. Leaving now loses them.', 'wp-user-frontend' ) }
                onDiscard={ () => {
                    setLeaving( false );
                    pendingLeave.current?.( true );
                    pendingLeave.current = null;
                } }
                onContinue={ () => {
                    setLeaving( false );
                    pendingLeave.current?.( false );
                    pendingLeave.current = null;
                } }
            />

            <PageFooter />
        </PageShell>
    );
}
