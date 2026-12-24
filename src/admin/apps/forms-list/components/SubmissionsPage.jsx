/**
 * Submissions page of one post form (`#/post-forms/:id/submissions`): the
 * posts it created (the `_wpuf_form_id` meta), FlyForms' responses page
 * shape on the forms list's own tokens: back link and form name, then the
 * list card with status tabs (counts), search, the table and the footer
 * pagination. Opened from the forms list's Submissions count.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { Badge, Button, EmptyState, ErrorState, Pagination, SearchInput, SortHeader, Tabs, notify } from '@wpuf/components';
import { MessageSquare, SearchX } from 'lucide-react';
import TableSkeleton from './TableSkeleton';
import { STATUS_TONES } from '../utils/constants';
import FormBar from './FormBar';
import NoSubmissions from './NoSubmissions';

const TH = 'px-2 font-normal';
const TD = 'px-2 py-2.5 align-middle text-[13px]';
const LINK = 'font-medium text-primary no-underline hover:underline focus:text-primary';

const STATUS_TABS = () => [
    { id: 'any', label: __( 'All', 'wp-user-frontend' ) },
    { id: 'publish', label: __( 'Published', 'wp-user-frontend' ) },
    { id: 'pending', label: __( 'Pending Review', 'wp-user-frontend' ) },
    { id: 'draft', label: __( 'Draft', 'wp-user-frontend' ) },
    { id: 'future', label: __( 'Scheduled', 'wp-user-frontend' ) },
    { id: 'private', label: __( 'Private', 'wp-user-frontend' ) },
];

// Badge tones of the extra columns (`wpuf_form_submissions_columns` tone names).
const TONE = { green: 'success', yellow: 'warning', orange: 'warning', red: 'danger', blue: 'info', gray: 'neutral' };

/**
 * @param {Object} props
 * @param {number} props.formId Form ID (route param).
 */
const SubmissionsPage = ( { formId } ) => {
    const [ status, setStatus ] = useState( 'any' );
    const [ search, setSearch ] = useState( '' );
    const [ query, setQuery ] = useState( '' );
    const [ page, setPage ] = useState( 1 );
    const [ perPage, setPerPage ] = useState( 10 );
    const [ sort, setSort ] = useState( { orderby: 'date', order: 'desc' } );
    const [ data, setData ] = useState( null );
    const [ loading, setLoading ] = useState( true );
    const [ error, setError ] = useState( null );
    const [ attempt, setAttempt ] = useState( 0 );
    const [ busyAction, setBusyAction ] = useState( '' );

    // An extra column's row action: POST its route (wpuf/v1), then load the rows again.
    const runAction = ( key, action ) => {
        setBusyAction( key );
        request( restPath( 'wpuf/v1', action.route ), { method: 'POST', data: action.data || {} } )
            .then( ( response ) => notify( ( response && response.message ) || action.done || __( 'Done.', 'wp-user-frontend' ) ) )
            .catch( ( failure ) => notify( ( failure && failure.message ) || __( 'Something went wrong. Please try again.', 'wp-user-frontend' ), 'error' ) )
            .finally( () => {
                setBusyAction( '' );
                setAttempt( ( value ) => value + 1 );
            } );
    };

    // Search waits for typing to pause, like the forms list.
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
        request( restPath( 'wpuf/v1', `/wpuf_form/${ formId }/submissions`, { page, per_page: perPage, status, s: query, orderby: sort.orderby, order: sort.order } ) )
            .then( ( response ) => live && setData( response ) )
            .catch( ( failure ) => live && setError( failure || {} ) )
            .finally( () => live && setLoading( false ) );

        return () => {
            live = false;
        };
    }, [ formId, page, perPage, status, query, sort, attempt ] );

    const counts = ( data && data.counts ) || {};
    // Counts only once known (no "(0)" flash while the first page loads).
    const tabs = STATUS_TABS().map( ( tab ) => ( data ? { ...tab, count: counts[ tab.id ] || 0 } : tab ) );
    const form = ( data && data.form ) || null;
    const items = ( data && data.items ) || [];
    const filtered = '' !== query || 'any' !== status;
    const onSort = ( next ) => {
        setSort( next );
        setPage( 1 );
    };
    const taxColumns = ( data && data.columns ) || [];
    const hasComments = !! ( data && data.comments );
    const extraColumns = ( data && data.extra_columns ) || [];

    let content;

    if ( loading && ! data ) {
        content = <TableSkeleton checkbox={ false } />;
    } else if ( error ) {
        content = (
            <ErrorState
                title={ __( 'Could not load the submissions', 'wp-user-frontend' ) }
                message={ error.message }
                onRetry={ () => setAttempt( attempt + 1 ) }
            />
        );
    } else if ( ! items.length ) {
        content = filtered ? (
            <EmptyState
                size="card"
                icon={ SearchX }
                title={ __( 'No submission matches those filters', 'wp-user-frontend' ) }
                // The counts follow the search: "0 in all" was wrong while searching.
                description={ '' !== query ? __( 'Try a different search term.', 'wp-user-frontend' ) : sprintf(
                    /* translators: %d: number of submissions of the form */
                    _n( 'This form has %d submission in all.', 'This form has %d submissions in all.', counts.any || 0, 'wp-user-frontend' ),
                    counts.any || 0
                ) }
                actions={
                    <Button variant="secondary" onClick={ () => {
                        setSearch( '' );
                        setQuery( '' );
                        setStatus( 'any' );
                        setPage( 1 );
                    } }>
                        { __( 'Clear filters', 'wp-user-frontend' ) }
                    </Button>
                }
            />
        ) : <NoSubmissions formId={ formId } form={ form } />;
    } else {
        content = (
            <>
                <div className="overflow-x-auto" style={ { position: 'relative' } /* keeps the absolute sr-only header inside: no page scroll at 782px */ }>
                    <table className="w-full text-left border-collapse [&_tr>*:first-child]:pl-4 [&_tr>*:last-child]:pr-4">
                        <thead className="border-0 border-b border-solid border-gray-200 bg-white">
                            <tr className="h-10 text-xs font-normal uppercase leading-[1.4] text-[#828282]">
                                <SortHeader className={ TH } column="title" label={ __( 'Title', 'wp-user-frontend' ) } sort={ sort } onSort={ onSort } />
                                <th className={ TH }>{ __( 'Author', 'wp-user-frontend' ) }</th>
                                { taxColumns.map( ( column ) => <th key={ column.key } className={ TH }>{ column.label }</th> ) }
                                { hasComments ? (
                                    <th className={ TH }>
                                        <MessageSquare className="size-4 align-middle" aria-hidden="true" />
                                        <span className="sr-only">{ __( 'Comments', 'wp-user-frontend' ) }</span>
                                    </th>
                                ) : null }
                                { extraColumns.map( ( column ) => <th key={ column.key } className={ TH }>{ column.label }</th> ) }
                                <th className={ TH }>{ __( 'Status', 'wp-user-frontend' ) }</th>
                                <SortHeader className={ TH } column="date" label={ __( 'Date', 'wp-user-frontend' ) } sort={ sort } onSort={ onSort } />
                                <th className={ TH }><span className="sr-only">{ __( 'Actions', 'wp-user-frontend' ) }</span></th>
                            </tr>
                        </thead>
                        <tbody className={ loading ? 'opacity-60' : '' }>
                            { items.map( ( item ) => (
                                <tr key={ item.id } className="h-14 border-0 border-b border-solid border-gray-200 bg-white last:border-b-0 hover:bg-gray-50">
                                    <td className={ TD + ' font-medium text-gray-900' }>
                                        { item.edit_url
                                            ? <a href={ item.edit_url } className="font-medium text-gray-900 no-underline hover:text-primary hover:underline focus:text-primary">{ item.title || __( '(no title)', 'wp-user-frontend' ) }</a>
                                            : ( item.title || __( '(no title)', 'wp-user-frontend' ) ) }
                                    </td>
                                    <td className={ TD + ' text-gray-500' }>{ item.author }</td>
                                    { taxColumns.map( ( column ) => {
                                        const names = ( item.terms && item.terms[ column.key ] ) || [];

                                        return (
                                            <td key={ column.key } className={ TD + ' max-w-48 text-gray-500' }>
                                                { names.length ? names.join( ', ' ) : <span aria-hidden="true">&mdash;</span> }
                                            </td>
                                        );
                                    } ) }
                                    { hasComments ? <td className={ TD + ' text-gray-500' }>{ item.comments }</td> : null }
                                    { extraColumns.map( ( column ) => {
                                        const value = item.extra && item.extra[ column.key ];

                                        return (
                                            <td key={ column.key } className={ TD }>
                                                { value && value.text ? (
                                                    <span className="inline-flex items-center gap-2">
                                                        <Badge title={ value.title || '' } tone={ TONE[ value.tone ] || 'neutral' } className="max-w-56 truncate px-2">
                                                            { value.text }
                                                        </Badge>
                                                        { value.action && value.action.route ? (
                                                            // A row action of the column (e.g. Pro's AI Review "Retry"), then the rows load again.
                                                            <button
                                                                type="button"
                                                                className="cursor-pointer border-0 bg-transparent p-0 text-xs font-medium text-primary hover:underline disabled:cursor-wait disabled:opacity-60"
                                                                disabled={ busyAction === item.id + column.key }
                                                                onClick={ () => runAction( item.id + column.key, value.action ) }
                                                            >
                                                                { value.action.label }
                                                            </button>
                                                        ) : null }
                                                    </span>
                                                ) : <span className="text-gray-400" aria-hidden="true">&mdash;</span> }
                                            </td>
                                        );
                                    } ) }
                                    <td className={ TD }>
                                        <Badge tone={ STATUS_TONES[ item.status ] || 'neutral' } className="px-2">
                                            { item.status_label }
                                        </Badge>
                                    </td>
                                    <td className={ TD + ' whitespace-nowrap text-gray-500' }>
                                        <span className="block text-gray-900">{ item.date_label }</span>
                                        { /* translators: 1: date, 2: time */ }
                                        { sprintf( __( '%1$s at %2$s', 'wp-user-frontend' ), item.date, item.time ) }
                                    </td>
                                    <td className={ TD + ' whitespace-nowrap text-right' }>
                                        <span className="inline-flex items-center gap-4">
                                            { item.edit_url ? <a href={ item.edit_url } className={ LINK }>{ __( 'Edit', 'wp-user-frontend' ) }</a> : null }
                                            { item.view_url ? <a href={ item.view_url } className={ LINK } target="_blank" rel="noopener noreferrer">{ __( 'View', 'wp-user-frontend' ) }</a> : null }
                                        </span>
                                    </td>
                                </tr>
                            ) ) }
                        </tbody>
                    </table>
                </div>

                <Pagination
                    variant="footer"
                    currentPage={ data.page }
                    total={ data.total }
                    perPage={ data.per_page }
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
        <div>
            <FormBar formId={ formId } form={ form } active="submissions" />

            { /* The page content keeps the app's 1400px width; only the bar above runs full width like the editor's. */ }
            <div style={ { maxWidth: '1432px', margin: '0 auto' } }>
            <div className="mx-4 mt-6 pb-10">
            <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'Submissions', 'wp-user-frontend' ) }</h1>
            <p className="m-0 mt-1 text-sm text-gray-500">{ __( 'Posts submitted through this form. Open one to edit, view or approve it.', 'wp-user-frontend' ) }</p>
            <div className="mt-6 rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
                <div className="flex flex-wrap items-center justify-between gap-3 border-0 border-b border-solid border-gray-200 px-4 pt-3 pb-2">
                    <Tabs
                        variant="toolbar"
                        tabs={ tabs }
                        value={ status }
                        onChange={ ( next ) => {
                            setStatus( next );
                            setPage( 1 );
                        } }
                        label={ __( 'Submission status', 'wp-user-frontend' ) }
                    />
                    <SearchInput
                        value={ search }
                        onChange={ setSearch }
                        placeholder={ __( 'Search submissions', 'wp-user-frontend' ) }
                    />
                </div>

                { content }
            </div>
            </div>
            </div>
        </div>
    );
};

export default SubmissionsPage;
