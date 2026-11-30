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
import { Badge, Button, EmptyState, ErrorState, Pagination, SearchInput, SkeletonBar, SortHeader, Tabs } from '@wpuf/components';
import { ArrowLeft, Inbox, MessageSquare, SearchX } from 'lucide-react';
import { openRoute } from '../../../app/client';
import { foldMenu, unfoldMenu } from '../../form-builder/skeleton';
import TableSkeleton from './TableSkeleton';
import { STATUS_TONES } from '../utils/constants';
import { adminScript } from '../boot';
import { newPageUrl } from './FormPages';

const TH = 'px-4 font-normal';
const TD = 'px-4 py-2.5 align-middle text-[13px]';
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
const TONE = { green: 'success', yellow: 'warning', red: 'danger', blue: 'info', gray: 'neutral' };

const formsUrl = () => adminScript().admin_url + 'admin.php?page=wpuf-post-forms';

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

    // Submissions is the builder's third tab: the WordPress menu folds to its
    // icon rail like on Form Editor and Settings, and opens again on leave
    // unless the user had it folded already.
    useEffect( () => {
        foldMenu();

        return unfoldMenu;
    }, [] );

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

    // Where the form is shown (empty state: link it, or put it on a page).
    const [ formPages, setFormPages ] = useState( null );
    const [ copied, setCopied ] = useState( false );

    useEffect( () => {
        let live = true;

        request( restPath( 'wpuf/v1', '/admin/forms/pages' ), { query: { ids: [ formId ] } } )
            .then( ( response ) => live && setFormPages( ( response && response.pages && response.pages[ formId ] ) || [] ) )
            .catch( () => live && setFormPages( null ) );

        return () => {
            live = false;
        };
    }, [ formId ] );

    const copyShortcode = () => {
        const text = `[wpuf_form id="${ formId }"]`;

        ( window.navigator.clipboard ? window.navigator.clipboard.writeText( text ) : Promise.reject() )
            .then( () => setCopied( true ) )
            .catch( () => setCopied( false ) );
    };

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

    const back = ( event ) => {
        event.preventDefault();
        openRoute( '/post-forms', formsUrl() );
    };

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
                description={ sprintf(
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
        ) : (
            <EmptyState
                size="card"
                icon={ Inbox }
                title={ __( 'No submissions yet', 'wp-user-frontend' ) }
                description={ formPages && formPages.length
                    /* translators: %s: page titles */
                    ? sprintf( __( 'The form is shown on %s. Posts submitted through it appear here.', 'wp-user-frontend' ), formPages.map( ( page ) => page.title ).join( ', ' ) )
                    : __( 'Add the form to a page; posts submitted through it appear here.', 'wp-user-frontend' ) }
                actions={ formPages && formPages.length ? (
                    formPages[ 0 ].view ? (
                        <Button variant="secondary" href={ formPages[ 0 ].view } target="_blank" rel="noopener noreferrer">
                            { __( 'View the page', 'wp-user-frontend' ) }
                        </Button>
                    ) : null
                ) : (
                    <>
                        <Button href={ newPageUrl( { post_title: form ? form.title : '' }, `[wpuf_form id="${ formId }"]` ) } target="_blank" rel="noopener noreferrer">
                            { __( 'Add to a new page', 'wp-user-frontend' ) }
                        </Button>
                        <Button variant="secondary" onClick={ copyShortcode }>
                            { copied ? __( 'Copied', 'wp-user-frontend' ) : __( 'Copy shortcode', 'wp-user-frontend' ) }
                        </Button>
                    </>
                ) }
            />
        );
    } else {
        content = (
            <>
                <div className="overflow-x-auto" style={ { position: 'relative' } /* keeps the absolute sr-only header inside: no page scroll at 782px */ }>
                    <table className="w-full text-left border-collapse">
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
                                                    <Badge title={ value.title || '' } tone={ TONE[ value.tone ] || 'neutral' } className="max-w-56 truncate px-2">
                                                        { value.text }
                                                    </Badge>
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
            { /* The builder's header card (icon, form name, ID, the form's tabs), so
                 Form Editor / Settings / Submissions read as one screen. */ }
            <div className="mt-4 rounded-lg bg-white px-4 py-2.5 ring-1 ring-gray-200">
                <div className="flex items-center justify-between gap-4">
                    <div className="flex min-w-0 flex-1 items-center">
                        <a href="#/post-forms" onClick={ back } className="mr-2 inline-flex size-7 shrink-0 items-center justify-center rounded-md text-gray-500 no-underline hover:bg-gray-100 hover:text-gray-900 focus:text-gray-900" aria-label={ __( 'Back to forms', 'wp-user-frontend' ) } title={ __( 'Back to forms', 'wp-user-frontend' ) }>
                            <ArrowLeft className="size-4" aria-hidden="true" />
                        </a>
                        <img src={ `${ adminScript().asset_url || '' }/images/wpuf-icon-circle.svg` } alt="" className="mr-1.5 size-7 shrink-0" />
                        { form
                            ? <span className="truncate px-2 text-sm font-medium text-gray-900">{ form.title }</span>
                            : <SkeletonBar className="mx-2 h-4 w-40" /> }
                        { form ? (
                            <span className="ml-3 shrink-0 rounded-md border border-solid border-gray-200 bg-gray-50 px-2.5 py-1.5 text-xs font-medium leading-none text-gray-600">#{ form.id }</span>
                        ) : null }
                    </div>
                    <div className="flex shrink-0 items-center gap-1 rounded-lg bg-gray-100 p-1" role="tablist">
                        <a href={ `#/post-forms/${ formId }/edit` } role="tab" aria-selected={ false } className="rounded-md px-3 py-1.5 text-sm font-medium leading-5 text-gray-500 no-underline hover:text-gray-900 focus:text-gray-900 focus:shadow-none">
                            { __( 'Form Editor', 'wp-user-frontend' ) }
                        </a>
                        <a href={ `#/post-forms/${ formId }/edit?tab=settings` } role="tab" aria-selected={ false } className="rounded-md px-3 py-1.5 text-sm font-medium leading-5 text-gray-500 no-underline hover:text-gray-900 focus:text-gray-900 focus:shadow-none">
                            { __( 'Settings', 'wp-user-frontend' ) }
                        </a>
                        <span role="tab" aria-selected="true" className="rounded-md bg-white px-3 py-1.5 text-sm font-medium leading-5 text-gray-900 shadow-xs">
                            { __( 'Submissions', 'wp-user-frontend' ) }
                        </span>
                    </div>
                    <div className="flex-1" />
                </div>
            </div>

            <div className="mt-4 rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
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
    );
};

export default SubmissionsPage;
