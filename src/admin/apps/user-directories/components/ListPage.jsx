/**
 * User Directories list (FlyHR list card, as Transactions): status tabs and
 * title search over the table (title, ID, members, shortcode, row menu) and
 * the footer pagination. Tab, search and page live in the route query, so
 * back / forward and a shared link open the same view. Trash, restore and
 * duplicate run in place with a toast (trash can be undone from it). Rows can
 * be selected for the forms lists' bulk bar (trash; on Trash, restore / delete).
 *
 * @since WPUF_SINCE
 */
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { ActionMenu, Button, Checkbox, EmptyState, ErrorState, Modal, PageFooter, PageHeader, PageShell, Pagination, ProBadge, SearchInput, Tabs, TableSkeleton, Tooltip, UsedOn, dialogs, newPageUrl, notify } from '@wpuf/components';
import { Copy, Eye, FilePlus2, Pencil, Plus, RotateCcw, SearchX, Trash2, Users } from 'lucide-react';

import SelectionBar from '../../forms-list/components/SelectionBar';
import ShortcodeCopy from '../../forms-list/components/ShortcodeCopy';
import { copyText } from '../../tools/api';
import { store } from '../store';
import { boot, goTo } from '../boot';

const DEFAULTS = { status: 'all', search: '', page: 1 };
const PER_PAGE = 10;
const TH = 'px-2 font-normal';
const TD = 'px-2 py-2.5 align-middle text-[13px]';

/**
 * @param {Object} props
 * @param {Object} [props.context] App route context.
 */
export default function ListPage( { context } ) {
    const { options, docsUrl } = boot();
    const [ query, setQueryState ] = useState( () => {
        const fromRoute = context?.getQuery?.() || {};

        return {
            status: [ 'all', 'publish', 'trash' ].includes( fromRoute.status ) ? fromRoute.status : 'all',
            search: fromRoute.search ? String( fromRoute.search ) : '',
            page: Math.max( 1, parseInt( fromRoute.page, 10 ) || 1 ),
        };
    } );
    const [ search, setSearch ] = useState( query.search );
    const [ copied, setCopied ] = useState( '' );
    const [ selected, setSelected ] = useState( [] );
    // The directory whose members show in the dialog (its own layout, Frontend_User_Directory::preview()).
    const [ viewing, setViewing ] = useState( null );
    const { list, error, loading } = useSelect( ( select ) => ( {
        list: select( store ).getList(),
        error: select( store ).getError(),
        loading: select( store ).isLoading(),
    } ), [] );
    const { fetchDirectories, runAction } = useDispatch( store );

    const setQuery = useCallback( ( patch ) => {
        setQueryState( ( current ) => {
            const next = { ...current, ...patch };
            const inRoute = {};

            Object.keys( next ).forEach( ( key ) => {
                if ( next[ key ] !== DEFAULTS[ key ] ) {
                    inRoute[ key ] = next[ key ];
                }
            } );
            // A new page or tab is a history step (Back returns to it); typing a search is not.
            context?.setQuery?.( inRoute, { replace: ! ( 'page' in patch && patch.page !== current.page ) && ! ( 'status' in patch && patch.status !== current.status ) } );

            return next;
        } );
    }, [ context ] );

    // Back / forward inside the list.
    useEffect( () => context?.onQuery?.( ( next ) => {
        setQueryState( {
            status: next.status || 'all',
            search: next.search || '',
            page: Math.max( 1, parseInt( next.page, 10 ) || 1 ),
        } );
        setSearch( next.search || '' );
    } ), [ context ] );

    const load = useCallback( ( signal ) => fetchDirectories( { ...query, per_page: PER_PAGE }, signal ), [ query, fetchDirectories ] );

    useEffect( () => {
        const controller = new window.AbortController();

        load( controller.signal );

        return () => controller.abort();
    }, [ load ] );

    // Search as you type, after a pause.
    useEffect( () => {
        if ( search === query.search ) {
            return undefined;
        }

        const timer = setTimeout( () => setQuery( { search, page: 1 } ), 400 );

        return () => clearTimeout( timer );
    }, [ search, query.search, setQuery ] );

    const counts = list?.counts || {};
    const rows = list?.items || [];

    // A new tab, page or search starts a new selection.
    useEffect( () => setSelected( [] ), [ query.status, query.page, query.search ] );

    const allSelected = rows.length > 0 && rows.every( ( row ) => selected.includes( row.id ) );
    const toggle = ( id ) => setSelected( ( current ) => ( current.includes( id ) ? current.filter( ( item ) => item !== id ) : [ ...current, id ] ) );

    const bulk = async ( action ) => {
        const ids = rows.filter( ( row ) => selected.includes( row.id ) ).map( ( row ) => row.id );
        const count = ids.length;

        if ( ! count ) {
            return;
        }

        const asks = {
            trash: {
                title: __( 'Move to Trash', 'wp-user-frontend' ),
                /* translators: %d: number of directories */
                message: sprintf( _n( 'Move %d directory to the trash? You can restore it from the Trash tab.', 'Move %d directories to the trash? You can restore them from the Trash tab.', count, 'wp-user-frontend' ), count ),
                confirmText: __( 'Move to Trash', 'wp-user-frontend' ),
            },
            delete: {
                tone: 'danger',
                title: __( 'Delete Permanently', 'wp-user-frontend' ),
                /* translators: %d: number of directories */
                message: sprintf( _n( 'Delete %d directory permanently? Pages that use its shortcode show nothing. This cannot be undone.', 'Delete %d directories permanently? Pages that use their shortcodes show nothing. This cannot be undone.', count, 'wp-user-frontend' ), count ),
                confirmText: __( 'Delete Permanently', 'wp-user-frontend' ),
            },
        };

        if ( asks[ action ] && ! await dialogs.confirm( asks[ action ] ) ) {
            return;
        }

        let done = 0;

        for ( const id of ids ) {
            try {
                await runAction( id, action );
                done++;
            } catch ( failure ) {
                notify( failure.message, 'error' );
            }
        }

        const messages = {
            /* translators: %d: number of directories */
            trash: _n( '%d directory moved to the trash.', '%d directories moved to the trash.', done, 'wp-user-frontend' ),
            /* translators: %d: number of directories */
            restore: _n( '%d directory restored.', '%d directories restored.', done, 'wp-user-frontend' ),
            /* translators: %d: number of directories */
            delete: _n( '%d directory deleted.', '%d directories deleted.', done, 'wp-user-frontend' ),
        };

        if ( done ) {
            notify( sprintf( messages[ action ], done ), 'success' );
        }

        setSelected( [] );
        load();
    };

    // The last row of a page went (trash, delete, a search): step back to the last page with rows.
    useEffect( () => {
        if ( list && ! loading && ! ( list.items || [] ).length && query.page > 1 && list.total > 0 ) {
            setQuery( { page: Math.max( 1, list.total_pages ) } );
        }
    }, [ list, loading, query.page, setQuery ] );
    const canCreate = list ? list.can_create : boot().canCreate;

    const tabs = [
        { id: 'all', label: __( 'All', 'wp-user-frontend' ), count: counts.all },
        { id: 'publish', label: __( 'Active', 'wp-user-frontend' ), count: counts.publish },
        { id: 'trash', label: __( 'Trash', 'wp-user-frontend' ), count: counts.trash },
    ];

    const edit = ( row ) => goTo( `/user-directories/${ row.id }/edit` );

    const act = async ( row, action ) => {
        if ( 'delete' === action ) {
            const sure = await dialogs.confirm( {
                tone: 'danger',
                /* translators: %s: directory name */
                title: sprintf( __( 'Delete "%s" permanently?', 'wp-user-frontend' ), row.title ),
                message: __( 'The directory and its settings are deleted. Pages that use its shortcode show nothing. This cannot be undone.', 'wp-user-frontend' ),
                confirmText: __( 'Delete', 'wp-user-frontend' ),
            } );

            if ( ! sure ) {
                return;
            }
        }

        try {
            await runAction( row.id, action );

            const messages = {
                /* translators: %s: directory name */
                trash: sprintf( __( '"%s" moved to the trash.', 'wp-user-frontend' ), row.title ),
                /* translators: %s: directory name */
                restore: sprintf( __( '"%s" restored.', 'wp-user-frontend' ), row.title ),
                /* translators: %s: directory name */
                duplicate: sprintf( __( '"%s" duplicated.', 'wp-user-frontend' ), row.title ),
                /* translators: %s: directory name */
                delete: sprintf( __( '"%s" deleted.', 'wp-user-frontend' ), row.title ),
            };

            notify(
                messages[ action ],
                'success',
                'trash' === action ? {
                    action: {
                        label: __( 'Undo', 'wp-user-frontend' ),
                        onClick: () => runAction( row.id, 'restore' ).then( () => load() ),
                    },
                } : undefined
            );
        } catch ( failure ) {
            notify( failure.message, 'error' );
        }

        // Counts, members and the page edge (last row of a page) from the server.
        load();
    };

    const menu = ( row ) => {
        if ( 'trash' === row.status ) {
            return [
                { key: 'restore', icon: <RotateCcw size={ 16 } aria-hidden="true" />, label: __( 'Restore', 'wp-user-frontend' ), onClick: () => act( row, 'restore' ) },
                { key: 'delete', icon: <Trash2 size={ 16 } aria-hidden="true" />, label: __( 'Delete Permanently', 'wp-user-frontend' ), onClick: () => act( row, 'delete' ), destructive: true },
            ];
        }

        return [
            { key: 'edit', icon: <Pencil size={ 16 } aria-hidden="true" />, label: __( 'Edit', 'wp-user-frontend' ), onClick: () => edit( row ) },
            // The first page that shows the directory (a directory has no preview page).
            ...( ( row.pages || [] ).some( ( page ) => page.view ) ? [ { key: 'view', icon: <Eye size={ 16 } aria-hidden="true" />, label: __( 'View in frontend', 'wp-user-frontend' ), onClick: () => window.open( row.pages.find( ( page ) => page.view ).view, '_blank', 'noopener' ) } ] : [] ),
            { key: 'new-page', icon: <FilePlus2 size={ 16 } aria-hidden="true" />, label: __( 'Add to a new page', 'wp-user-frontend' ), onClick: () => window.open( newPageUrl( row.title, row.shortcode ), '_blank', 'noopener' ) },
            options.pro
                ? { key: 'duplicate', icon: <Copy size={ 16 } aria-hidden="true" />, label: __( 'Duplicate', 'wp-user-frontend' ), onClick: () => act( row, 'duplicate' ) }
                : { key: 'duplicate', icon: <Copy size={ 16 } aria-hidden="true" />, label: <span className="inline-flex items-center gap-2">{ __( 'Duplicate', 'wp-user-frontend' ) }<ProBadge utm="wpuf-user-directory-duplicate" size="sm" link={ false } /></span>, disabled: true },
            { key: 'trash', icon: <Trash2 size={ 16 } aria-hidden="true" />, label: __( 'Move to Trash', 'wp-user-frontend' ), onClick: () => act( row, 'trash' ), destructive: true },
        ];
    };

    const onCopy = ( shortcode, key ) => copyText( shortcode ).then( () => {
        setCopied( key );
        setTimeout( () => setCopied( '' ), 1500 );
    } );

    const newButton = canCreate ? (
        <Button size="lg" onClick={ () => goTo( '/user-directories/new' ) }><Plus size={ 16 } aria-hidden="true" />{ __( 'New Directory', 'wp-user-frontend' ) }</Button>
    ) : (
        <span className="inline-flex items-center gap-2">
            <Button size="lg" disabled title={ __( 'The free version has one directory. Upgrade to Pro for more.', 'wp-user-frontend' ) }><Plus size={ 16 } aria-hidden="true" />{ __( 'New Directory', 'wp-user-frontend' ) }</Button>
            <ProBadge utm="wpuf-user-directory-new-button" />
        </span>
    );

    let content;

    if ( loading && ! list ) {
        content = <TableSkeleton rows={ 4 } />;
    } else if ( error ) {
        content = <ErrorState title={ __( 'Could not load the directories', 'wp-user-frontend' ) } message={ error.message } onRetry={ () => load() } />;
    } else if ( ! rows.length && query.search ) {
        content = (
            <EmptyState
                size="card"
                icon={ SearchX }
                showPlus={ false }
                title={ __( 'No directories match your search', 'wp-user-frontend' ) }
                actions={ <Button variant="secondary" onClick={ () => {
                    setSearch( '' );
                    setQuery( { search: '', page: 1 } );
                } }>{ __( 'Clear search', 'wp-user-frontend' ) }</Button> }
            />
        );
    } else if ( ! rows.length ) {
        content = 'trash' === query.status ? (
            <EmptyState size="card" icon={ Trash2 } showPlus={ false } title={ __( 'The trash is empty', 'wp-user-frontend' ) } />
        ) : (
            <EmptyState
                size="page"
                icon={ Users }
                // The "+" pill marks an empty list that offers to add one (as forms and packs).
                showPlus={ canCreate }
                title={ __( 'No directories added yet', 'wp-user-frontend' ) }
                description={ __( 'Create directories to organize users and manage access.', 'wp-user-frontend' ) }
                actions={ (
                    <>
                        { canCreate && <Button onClick={ () => goTo( '/user-directories/new' ) }><Plus size={ 16 } aria-hidden="true" />{ __( 'Add New Directory', 'wp-user-frontend' ) }</Button> }
                        <Button variant="secondary" href={ docsUrl } target="_blank" rel="noopener noreferrer">{ __( 'Docs', 'wp-user-frontend' ) }</Button>
                    </>
                ) }
            />
        );
    } else {
        content = (
            <div className={ loading ? 'opacity-60 transition-opacity' : '' }>
                <div className="overflow-x-auto" style={ { position: 'relative' } }>
                    <table className="w-full border-collapse text-left [&_tr>*:first-child]:pl-4 [&_tr>*:last-child]:pr-4">
                        <thead className="border-0 border-b border-solid border-gray-200 bg-white">
                            <tr className="h-10 text-xs font-normal uppercase leading-[1.4] text-[#828282]">
                                <th scope="col" className="w-10 px-4">
                                    <Checkbox
                                        value={ allSelected }
                                        indeterminate={ selected.length > 0 && ! allSelected }
                                        onChange={ () => setSelected( allSelected ? [] : rows.map( ( row ) => row.id ) ) }
                                        aria-label={ __( 'Select all', 'wp-user-frontend' ) }
                                        className="align-middle"
                                    />
                                </th>
                                <th scope="col" className={ TH }>{ __( 'Title', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ __( 'ID', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ __( 'Members', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ __( 'Shortcode', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ __( 'Used on', 'wp-user-frontend' ) }</th>
                                <th scope="col" className="w-16 px-2"><span className="sr-only">{ __( 'Actions', 'wp-user-frontend' ) }</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            { rows.map( ( row ) => (
                                <tr key={ row.id } className="h-14 border-0 border-b border-solid border-gray-200 bg-white last:border-b-0 hover:bg-gray-50">
                                    <td className="w-10 px-4 align-middle">
                                        <Checkbox
                                            value={ selected.includes( row.id ) }
                                            onChange={ () => toggle( row.id ) }
                                            /* translators: %s: directory name */
                                            aria-label={ sprintf( __( 'Select %s', 'wp-user-frontend' ), row.title ) }
                                            className="align-middle"
                                        />
                                    </td>
                                    <td className={ TD }>
                                        { 'trash' === row.status ? (
                                            <span className="font-medium text-gray-900">{ row.title }</span>
                                        ) : (
                                            <button type="button" onClick={ () => edit( row ) } className="cursor-pointer border-0 bg-transparent p-0 text-left text-[13px] font-medium text-gray-900 hover:text-primary hover:underline">
                                                { row.title }
                                            </button>
                                        ) }
                                    </td>
                                    <td className={ TD + ' whitespace-nowrap text-gray-500' }>{ row.id }</td>
                                    <td className={ TD + ' whitespace-nowrap text-gray-500' }>
                                        { row.members && row.members_url ? (
                                            /* translators: %s: directory name */
                                            <Tooltip asTrigger content={ sprintf( __( 'View the members of %s', 'wp-user-frontend' ), row.title ) }>
                                                <button type="button" onClick={ () => setViewing( row ) } /* translators: 1: number of members, 2: directory name */ aria-label={ sprintf( __( '%1$d members: view the members of %2$s', 'wp-user-frontend' ), row.members, row.title ) } className="cursor-pointer border-0 bg-transparent p-0 text-[13px] font-medium text-gray-900 hover:text-primary hover:underline focus-visible:text-primary">
                                                    { row.members }
                                                </button>
                                            </Tooltip>
                                        ) : row.members }
                                    </td>
                                    <td className={ TD + ' whitespace-nowrap font-medium text-gray-500' }>
                                        <ShortcodeCopy shortcode={ row.shortcode } copiedKey={ `ud-${ row.id }` } currentCopiedKey={ copied } onCopy={ onCopy } />
                                    </td>
                                    <td className={ TD }>
                                        <UsedOn pages={ row.pages || [] } title={ row.title } shortcode={ row.shortcode } note={ ( row.pages || [] ).length && 'publish' !== row.status ? <span className="mt-1 block text-xs text-amber-700">{ __( 'Draft: not shown to visitors', 'wp-user-frontend' ) }</span> : null } />
                                    </td>
                                    <td className="w-16 px-2 text-right align-middle">
                                        {/* translators: %s: directory name */}
                                        <ActionMenu items={ menu( row ) } label={ sprintf( __( 'Actions for %s', 'wp-user-frontend' ), row.title ) } />
                                    </td>
                                </tr>
                            ) ) }
                        </tbody>
                    </table>
                </div>
                { list.total_pages > 1 && (
                    <Pagination
                        variant="footer"
                        currentPage={ query.page }
                        total={ list.total }
                        perPage={ PER_PAGE }
                        onPageChange={ ( page ) => setQuery( { page } ) }
                    />
                ) }
            </div>
        );
    }

    return (
        <PageShell>
            <PageHeader utm="wpuf-user-directories" />

            <div className="wpuf-user-directories mt-6 pb-10">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'User Directories', 'wp-user-frontend' ) }</h1>
                        <p className="m-0 mt-1 text-sm text-gray-500">{ __( 'List your members on any page with a shortcode, each directory with its own roles, layout and profile page.', 'wp-user-frontend' ) }</p>
                    </div>
                    { newButton }
                </div>

                <div className="mt-6 rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-0 border-b border-solid border-gray-200 px-4 pt-3 pb-2">
                        <Tabs variant="toolbar" tabs={ tabs } value={ query.status } onChange={ ( status ) => setQuery( { status, page: 1 } ) } label={ __( 'Directory status', 'wp-user-frontend' ) } />
                        <SearchInput
                            value={ search }
                            onChange={ setSearch }
                            placeholder={ __( 'Search directories', 'wp-user-frontend' ) }
                            className="w-64"
                        />
                    </div>

                    { selected.length > 0 && (
                        <SelectionBar
                            count={ selected.length }
                            currentTab={ 'trash' === query.status ? 'trash' : 'all' }
                            onAction={ bulk }
                            onClear={ () => setSelected( [] ) }
                        />
                    ) }

                    { content }
                </div>
            </div>

            <PageFooter />
            <Modal
                open={ !! viewing }
                onClose={ () => setViewing( null ) }
                /* translators: 1: directory name, 2: number of members */
                title={ viewing ? sprintf( _n( '%1$s: %2$d member', '%1$s: %2$d members', viewing.members, 'wp-user-frontend' ), viewing.title, viewing.members ) : '' }
                // Full screen less a 24px margin, under the admin bar and beside WordPress's menu when it shows (plugin-ui's centring utilities are !important).
                className="wpuf-members-dialog"
            >
                <style>{ '.wpuf-members-dialog[data-slot=dialog-content]{inset:56px 24px 24px!important;translate:none!important;width:auto!important;max-width:none!important;grid-template-rows:auto minmax(0,1fr)}body:not(.wpuf-menu-plugin) .wpuf-members-dialog[data-slot=dialog-content]{inset-inline-start:184px!important}body.folded:not(.wpuf-menu-plugin) .wpuf-members-dialog[data-slot=dialog-content]{inset-inline-start:60px!important}@media (max-width:960px){body.auto-fold:not(.wpuf-menu-plugin) .wpuf-members-dialog[data-slot=dialog-content]{inset-inline-start:60px!important}}@media (max-width:782px){body.wp-admin.wp-admin.wp-admin .wpuf-members-dialog[data-slot=dialog-content]{inset:62px 8px 8px!important}}' }</style>
                { viewing && (
                    <iframe
                        src={ viewing.members_url }
                        title={ viewing.title }
                        className="block w-full rounded-md border border-solid border-gray-200 bg-white"
                        style={ { height: '100%' } }
                    />
                ) }
            </Modal>
        </PageShell>
    );
}
