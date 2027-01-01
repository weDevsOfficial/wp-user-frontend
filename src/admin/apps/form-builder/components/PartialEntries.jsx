/**
 * The builder's "Partial entries" tab (save progress, wpuf-pro#2057): the
 * half-filled entries visitors left on this form, newest first. Each row shows
 * who (a user, or a guest), when it was saved, the step and how many fields
 * hold a value; "View" opens the values as text, "Delete" removes the entry.
 * Read and deleted through `wpuf/v1/admin/forms/{id}/partial-entries`
 * (the form's own permissions).
 *
 * @since WPUF_SINCE
 */
import { Fragment, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';
import { request, restPath } from '@wpuf/api';
import { ActionMenu, Badge, Button, EmptyState, ErrorState, Pagination, SearchInput, TableSkeleton, Tabs, notify, useConfirm } from '@wpuf/components';
import { EyeOff, Hourglass, SearchX } from 'lucide-react';

// The Submissions page's table (forms-list SubmissionsPage), so both read as one screen.
const TH = 'px-2 font-normal';
const TD = 'px-2 py-2.5 align-middle text-[13px]';
const VISITOR_TABS = () => [
    { id: 'all', label: __( 'All', 'wp-user-frontend' ) },
    { id: 'user', label: __( 'Users', 'wp-user-frontend' ) },
    { id: 'guest', label: __( 'Guests', 'wp-user-frontend' ) },
];

const date = ( gmt ) => ( gmt ? dateI18n( getSettings().formats.date, `${ gmt.replace( ' ', 'T' ) }Z` ) : '' );
const time = ( gmt ) => ( gmt ? dateI18n( getSettings().formats.time, `${ gmt.replace( ' ', 'T' ) }Z` ) : '' );

/**
 * @param {Object} props
 * @param {number} props.formId Form ID.
 */
export default function PartialEntries( { formId } ) {
    const [ visitor, setVisitor ] = useState( 'all' );
    const [ search, setSearch ] = useState( '' );
    const [ query, setQuery ] = useState( '' );
    const [ page, setPage ] = useState( 1 );
    const [ perPage, setPerPage ] = useState( 20 );
    const [ data, setData ] = useState( null );
    const [ loading, setLoading ] = useState( true );
    const [ error, setError ] = useState( null );
    const [ open, setOpen ] = useState( 0 );
    const [ busy, setBusy ] = useState( 0 );
    const [ reload, setReload ] = useState( 0 );
    const [ confirm, confirmDialog ] = useConfirm();

    // Search waits for typing to pause, like the Submissions page.
    useEffect( () => {
        const id = window.setTimeout( () => {
            setQuery( search.trim() );
            setPage( 1 );
        }, 300 );

        return () => window.clearTimeout( id );
    }, [ search ] );

    useEffect( () => {
        let live = true;

        setLoading( true );
        setError( null );
        request( restPath( 'wpuf/v1', `/admin/forms/${ formId }/partial-entries`, { page, per_page: perPage, visitor, search: query } ) )
            .then( ( response ) => live && setData( response ) )
            .catch( ( failure ) => live && setError( failure || {} ) )
            .finally( () => live && setLoading( false ) );

        return () => {
            live = false;
        };
    }, [ formId, page, perPage, visitor, query, reload ] );

    const remove = async ( entry ) => {
        const asked = await confirm( {
            title: __( 'Delete this partial entry?', 'wp-user-frontend' ),
            message: __( 'What the visitor typed is deleted. They start the form from the beginning next time.', 'wp-user-frontend' ),
            confirmText: __( 'Delete', 'wp-user-frontend' ),
        } );

        if ( ! asked ) {
            return;
        }

        setBusy( entry.id );

        try {
            await request( restPath( 'wpuf/v1', `/admin/forms/${ formId }/partial-entries/${ entry.id }` ), { method: 'DELETE' } );
            notify( __( 'Partial entry deleted.', 'wp-user-frontend' ) );
            setReload( ( value ) => value + 1 );
        } catch ( failure ) {
            notify( failure?.message || __( 'Something went wrong. Please try again.', 'wp-user-frontend' ), 'error' );
        } finally {
            setBusy( 0 );
        }
    };

    const items = ( data && data.items ) || [];
    const counts = ( data && data.counts ) || {};
    // Counts only once known (no "(0)" flash while the first page loads).
    const tabs = VISITOR_TABS().map( ( tab ) => ( data ? { ...tab, count: counts[ tab.id ] || 0 } : tab ) );
    const filtered = '' !== query || 'all' !== visitor;
    let content;

    if ( loading && ! data ) {
        content = <TableSkeleton rows={ 6 } checkbox={ false } />;
    } else if ( error ) {
        content = (
            <ErrorState
                title={ __( 'Could not load the partial entries', 'wp-user-frontend' ) }
                message={ error.message }
                onRetry={ () => setReload( ( value ) => value + 1 ) }
            />
        );
    } else if ( ! items.length && filtered ) {
        content = (
            <EmptyState
                size="card"
                icon={ SearchX }
                title={ __( 'No partial entry matches those filters', 'wp-user-frontend' ) }
                description={ '' !== query ? __( 'Try a different search term.', 'wp-user-frontend' ) : __( 'Try another visitor type.', 'wp-user-frontend' ) }
                actions={
                    <Button variant="secondary" onClick={ () => {
                        setSearch( '' );
                        setQuery( '' );
                        setVisitor( 'all' );
                        setPage( 1 );
                    } }>
                        { __( 'Clear filters', 'wp-user-frontend' ) }
                    </Button>
                }
            />
        );
    } else if ( ! items.length ) {
        content = (
            <EmptyState
                size="card"
                icon={ Hourglass }
                title={ __( 'No partial entries', 'wp-user-frontend' ) }
                description={ __( 'When a visitor leaves this form before sending it, what they typed shows here until they finish it or it expires.', 'wp-user-frontend' ) }
            />
        );
    } else {
        content = (
            <>
                <div className="overflow-x-auto" style={ { position: 'relative' } }>
                    <table className="w-full text-left border-collapse [&_tr>*:first-child]:pl-4 [&_tr>*:last-child]:pr-4">
                        <thead className="border-0 border-b border-solid border-gray-200 bg-white">
                            <tr className="h-10 text-xs font-normal uppercase leading-[1.4] text-[#828282]">
                                <th className={ TH }>{ __( 'Visitor', 'wp-user-frontend' ) }</th>
                                <th className={ TH }>{ __( 'Filled in', 'wp-user-frontend' ) }</th>
                                <th className={ TH }>{ __( 'Last saved', 'wp-user-frontend' ) }</th>
                                <th className={ TH }>{ __( 'Expires', 'wp-user-frontend' ) }</th>
                                <th className={ TH }><span className="sr-only">{ __( 'Actions', 'wp-user-frontend' ) }</span></th>
                            </tr>
                        </thead>
                        <tbody className={ loading ? 'opacity-60' : '' }>
                            { items.map( ( entry ) => (
                                <Fragment key={ entry.id }>
                                    <tr className="h-14 border-0 border-b border-solid border-gray-200 bg-white hover:bg-gray-50">
                                        <td className={ TD }>
                                            { entry.user ? (
                                                <>
                                                    <span className="block font-medium text-gray-900">{ entry.user.name }</span>
                                                    <span className="block text-gray-500">{ entry.user.email }</span>
                                                </>
                                            ) : <Badge tone="neutral" className="px-2">{ __( 'Guest', 'wp-user-frontend' ) }</Badge> }
                                        </td>
                                        <td className={ TD + ' text-gray-500' }>
                                            <span className="block text-gray-900">
                                                { sprintf(
                                                    /* translators: %d: number of fields */
                                                    _n( '%d field', '%d fields', entry.values.length, 'wp-user-frontend' ),
                                                    entry.values.length
                                                ) }
                                            </span>
                                            { entry.step > 0 ? sprintf(
                                                /* translators: %d: step number */
                                                __( 'On step %d', 'wp-user-frontend' ),
                                                entry.step + 1
                                            ) : null }
                                        </td>
                                        <td className={ TD + ' whitespace-nowrap text-gray-500' }>
                                            <span className="block text-gray-900">{ date( entry.updated ) }</span>
                                            { time( entry.updated ) }
                                        </td>
                                        <td className={ TD + ' whitespace-nowrap text-gray-500' }>
                                            <span className="block text-gray-900">{ date( entry.expires ) }</span>
                                            { time( entry.expires ) }
                                        </td>
                                        <td className={ TD + ' w-12' }>
                                            <div className="flex justify-end">
                                                <ActionMenu
                                                    vertical
                                                    label={ entry.user
                                                        /* translators: %s: visitor name */
                                                        ? sprintf( __( 'Actions for the entry of %s', 'wp-user-frontend' ), entry.user.name )
                                                        : __( 'Actions for the guest entry', 'wp-user-frontend' ) }
                                                    items={ [
                                                        open === entry.id
                                                            ? { key: 'hide', label: __( 'Hide values', 'wp-user-frontend' ), icon: <EyeOff size={ 16 } strokeWidth={ 2 } className="shrink-0" aria-hidden="true" />, onClick: () => setOpen( 0 ) }
                                                            : { key: 'view', label: __( 'View values', 'wp-user-frontend' ), onClick: () => setOpen( entry.id ) },
                                                        { key: 'delete', label: __( 'Delete', 'wp-user-frontend' ), destructive: true, disabled: busy === entry.id, onClick: () => remove( entry ) },
                                                    ] }
                                                />
                                            </div>
                                        </td>
                                    </tr>
                                    { open === entry.id && (
                                        <tr className="border-0 border-b border-solid border-gray-200 bg-gray-50">
                                            <td colSpan={ 5 } className="px-4 py-3">
                                                <dl className="m-0 grid grid-cols-[minmax(120px,220px)_1fr] gap-x-4 gap-y-2 text-[13px]">
                                                    { entry.values.map( ( row, index ) => (
                                                        <Fragment key={ index }>
                                                            <dt className="m-0 text-gray-500">{ row.label }</dt>
                                                            <dd className="m-0 break-words text-gray-900">{ row.value }</dd>
                                                        </Fragment>
                                                    ) ) }
                                                </dl>
                                            </td>
                                        </tr>
                                    ) }
                                </Fragment>
                            ) ) }
                        </tbody>
                    </table>
                </div>

                <Pagination
                    variant="footer"
                    currentPage={ page }
                    total={ data.total }
                    perPage={ perPage }
                    onPageChange={ setPage }
                    onPerPageChange={ ( next ) => {
                        setPerPage( next );
                        setPage( 1 );
                    } }
                />
            </>
        );
    }

    return (
        <div className="wpuf-page-enter w-full self-stretch" style={ { maxWidth: '1432px', margin: '0 auto' } }>
            <div className="mx-4 mt-6 pb-10">
                <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'Partial entries', 'wp-user-frontend' ) }</h1>
                <p className="m-0 mt-1 text-sm text-gray-500">{ __( 'Forms visitors started and left before sending them. They are kept until sent, deleted or expired.', 'wp-user-frontend' ) }</p>
                <div className="mt-6 rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-0 border-b border-solid border-gray-200 px-4 pt-3 pb-2">
                        <Tabs
                            variant="toolbar"
                            tabs={ tabs }
                            value={ visitor }
                            onChange={ ( next ) => {
                                setVisitor( next );
                                setPage( 1 );
                            } }
                            label={ __( 'Visitor type', 'wp-user-frontend' ) }
                        />
                        <SearchInput
                            value={ search }
                            onChange={ setSearch }
                            placeholder={ __( 'Search entries', 'wp-user-frontend' ) }
                        />
                    </div>

                    { content }
                </div>
            </div>
            { confirmDialog }
        </div>
    );
}
