/**
 * One `[wpuf_dashboard]`, laid out like the FlyHR employee profile: the
 * header card (avatar, name, actions, meta chips), the status cards, what
 * needs attention, then the posts card (status tabs, search, the kit's
 * PostsTable, pagination) beside the plan, comments and payments cards.
 * Rows, columns, blocks and the settings behind them come from the server
 * (Dashboard_Service, Dashboard_Overview). Filters and page live in the
 * URL (`?status=`, `?q=`, `?type=`, `?pagenum=`), so a reload or a shared
 * link opens the same list.
 *
 * @since WPUF_SINCE
 */
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Card, EmptyState, Notice, Pagination, PostsTable, SkeletonRows, confirmDialog, cx, icons } from '@wpuf/frontend-kit';
import ProfileHeader from './ProfileHeader';
import { Attention, CommentsCard, PaymentsCard, PlanCard, StatusCards } from './Overview';
import { store } from './store';

const { FileText, Search } = icons;

const PARAMS = { status: 'status', search: 'q', type: 'type' };

/**
 * The URL of a list state.
 *
 * @param {Object} filters status, search, type.
 * @param {number} page    Page number.
 * @return {string} URL.
 */
const urlFor = ( filters, page ) => {
    const url = new URL( window.location.href );

    url.searchParams.delete( 'msg' );

    Object.entries( PARAMS ).forEach( ( [ key, param ] ) => {
        if ( filters[ key ] ) {
            url.searchParams.set( param, filters[ key ] );
        } else {
            url.searchParams.delete( param );
        }
    } );

    if ( page > 1 ) {
        url.searchParams.set( 'pagenum', String( page ) );
    } else {
        url.searchParams.delete( 'pagenum' );
    }

    return url.toString();
};

/** The list state of the current URL. */
const stateOfLocation = () => {
    const params = new URLSearchParams( window.location.search );

    return {
        filters: { status: params.get( 'status' ) || '', search: params.get( 'q' ) || '', type: params.get( 'type' ) || '' },
        page: Math.max( 1, parseInt( params.get( 'pagenum' ) || '1', 10 ) || 1 ),
    };
};

/**
 * @param {Object} props
 * @param {string} props.mountKey Mount key (store slice).
 * @param {Object} props.signed   { atts, sig } for the REST routes.
 */
export default function Dashboard( { mountKey, signed } ) {
    const list = useSelect( ( select ) => select( store ).getList( mountKey ), [ mountKey ] );
    const { loadPage, filter, setFilters, deletePost, setError, setNotice, setPhotos } = useDispatch( store );
    const [ search, setSearch ] = useState( list.filters.search );
    const typing = useRef( 0 );
    const data = list.data;
    const overview = list.overview || {};
    const blocks = overview.blocks || {};

    // Back / forward between list states.
    useEffect( () => {
        const onPop = () => {
            const { filters, page } = stateOfLocation();

            setFilters( mountKey, filters );
            setSearch( filters.search );
            loadPage( mountKey, signed, page );
        };

        window.addEventListener( 'popstate', onPop );

        return () => window.removeEventListener( 'popstate', onPop );
    }, [ mountKey, signed, loadPage, setFilters ] );

    const applyFilter = ( change ) => {
        const next = { ...list.filters, ...change };

        window.history.pushState( {}, '', urlFor( next, 1 ) );
        filter( mountKey, signed, change );
    };

    const changePage = ( next ) => {
        window.history.pushState( {}, '', urlFor( list.filters, next ) );
        loadPage( mountKey, signed, next );
    };

    const onSearch = ( value ) => {
        setSearch( value );
        window.clearTimeout( typing.current );
        typing.current = window.setTimeout( () => applyFilter( { search: value.trim() } ), 400 );
    };

    const remove = async ( post ) => {
        const ok = await confirmDialog( {
            title: __( 'Are you sure to delete?', 'wp-user-frontend' ),
            text: post.title,
            confirmText: __( 'Delete', 'wp-user-frontend' ),
        } );

        if ( ok ) {
            deletePost( mountKey, signed, post.id );
        }
    };

    if ( ! data ) {
        return <SkeletonRows rows={ 5 } cols={ 4 } />;
    }

    const labels = data.labels.join( ', ' );
    const stats = overview.stats || [];
    const filtered = !! ( list.filters.status || list.filters.search || list.filters.type );
    const side = [
        overview.plan && <PlanCard key="plan" plan={ overview.plan } />,
        overview.comments && <CommentsCard key="comments" comments={ overview.comments } />,
        overview.payments && <PaymentsCard key="payments" payments={ overview.payments } />,
    ].filter( Boolean );
    const statusTabs = [ { status: '', label: __( 'All', 'wp-user-frontend' ) }, ...stats ];

    return (
        <div className="wpuf-dashboard">
            { overview.profile && (
                <ProfileHeader
                    profile={ overview.profile }
                    actions={ overview.actions }
                    total={ data.total }
                    labels={ labels }
                    showCount={ data.show_count }
                    onPhotos={ ( fresh ) => setPhotos( mountKey, fresh ) }
                />
            ) }

            { blocks.status_cards && stats.length > 0 && (
                <StatusCards stats={ stats } active={ list.filters.status } onSelect={ ( status ) => applyFilter( { status } ) } />
            ) }

            { ( overview.attention || [] ).length > 0 && <Attention items={ overview.attention } onFilter={ ( status ) => applyFilter( { status } ) } /> }

            { list.notice && <Notice kind="success" onClose={ () => setNotice( mountKey, '' ) }>{ list.notice }</Notice> }
            { list.error && <Notice kind="error" onClose={ () => setError( mountKey, '' ) }>{ list.error }</Notice> }

            <div className={ cx( 'wpuf-dashboard__body grid grid-cols-[minmax(0,1fr)] gap-6 [align-items:start]', side.length > 0 && 'has-side @min-[960px]:grid-cols-[minmax(0,1fr)_320px]' ) }>
                <Card className="wpuf-posts-card wpuf-dashboard-posts">
                    <header className="wpuf-dashboard-posts__head flex flex-wrap items-center justify-between gap-3 pt-5 px-4 pb-3">
                        <h3 className="wpuf-dashboard-posts__title m-0 text-[18px] font-bold text-fe-text">{ sprintf( /* translators: %s: post type labels */ __( 'My %s', 'wp-user-frontend' ), labels ) }</h3>
                        { blocks.table_filters && (
                            <label className="wpuf-dashboard-search inline-flex items-center gap-2 min-w-[220px] m-0 py-0 px-3 text-fe-muted bg-fe-surface border border-fe-border rounded-fe focus-within:border-fe-primary focus-within:shadow-fe-focus @max-[480px]:w-full @max-[480px]:min-w-0">
                                <Search size={ 16 } aria-hidden="true" />
                                <span className="wpuf-sr-only">{ __( 'Search posts', 'wp-user-frontend' ) }</span>
                                <input type="search" className="flex-auto min-w-0 h-9 m-0 p-0 [font-family:inherit] [font-size:inherit] leading-[inherit] [font-style:inherit] [font-weight:inherit] text-fe-text bg-transparent [border:0] [box-shadow:none] outline-none" value={ search } placeholder={ __( 'Search posts', 'wp-user-frontend' ) } onChange={ ( event ) => onSearch( event.target.value ) } />
                            </label>
                        ) }
                    </header>

                    { blocks.table_filters && ( stats.length > 0 || data.post_types.length > 1 ) && (
                        <div className="wpuf-dashboard-tabs flex flex-wrap items-center justify-between gap-2 pt-0 px-4 pb-3 border-b border-b-fe-border">
                            { stats.length > 0 && (
                                <div className="wpuf-dashboard-tabs__group flex flex-wrap gap-1" role="group" aria-label={ __( 'Status', 'wp-user-frontend' ) }>
                                    { statusTabs.map( ( tab ) => (
                                        <button
                                            key={ tab.status || 'all' }
                                            type="button"
                                            aria-pressed={ list.filters.status === tab.status }
                                            className={ cx( 'wpuf-dashboard-tabs__tab group/tab inline-flex items-center gap-1.5 m-0 py-1.5 px-3 [font-family:inherit] [font-style:inherit] text-[13px] font-medium leading-[20px] [border:0] rounded-fe [box-shadow:none] cursor-pointer focus-visible:outline-none focus-visible:shadow-fe-focus', list.filters.status === tab.status ? 'is-active text-fe-primary-text bg-fe-primary' : 'text-fe-muted bg-transparent hover:text-fe-text hover:bg-fe-hover' ) }
                                            onClick={ () => applyFilter( { status: tab.status } ) }
                                        >
                                            { tab.label }
                                            { undefined !== tab.count && <span className="wpuf-dashboard-tabs__count min-w-5 py-0 px-1.5 text-[11px] text-center text-inherit bg-[rgba(0,0,0,0.06)] group-[.is-active]/tab:bg-[rgba(255,255,255,0.2)] rounded-[999px]">{ tab.count }</span> }
                                        </button>
                                    ) ) }
                                </div>
                            ) }
                            { data.post_types.length > 1 && (
                                <select
                                    className="wpuf-dashboard-tabs__type h-8 m-0 pt-0 pr-7 pb-0 pl-2.5 [font-family:inherit] [font-style:inherit] [font-weight:inherit] leading-[inherit] text-[13px] text-fe-text bg-fe-surface border border-fe-border rounded-fe"
                                    value={ list.filters.type }
                                    onChange={ ( event ) => applyFilter( { type: event.target.value } ) }
                                    aria-label={ __( 'Post type', 'wp-user-frontend' ) }
                                >
                                    <option value="">{ __( 'All types', 'wp-user-frontend' ) }</option>
                                    { data.post_types.map( ( type, index ) => <option key={ type } value={ type }>{ data.labels[ index ] || type }</option> ) }
                                </select>
                            ) }
                        </div>
                    ) }

                    { /* Every load (filter, search, page, after a delete) shows the skeleton, not the previous rows. */ }
                    { list.loading ? (
                        <SkeletonRows rows={ 5 } cols={ 4 } />
                    ) : ! data.items.length ? (
                        <EmptyState
                            icon={ filtered ? Search : FileText }
                            title={ filtered
                                ? __( 'No posts match these filters.', 'wp-user-frontend' )
                                : sprintf( /* translators: %s: post type labels */ __( 'No %s found', 'wp-user-frontend' ), labels ) }
                        />
                    ) : (
                        <PostsTable
                            type={ data.post_types.join( ' ' ) }
                            items={ data.items }
                            columns={ data.columns }
                            deleting={ list.deleting }
                            onDelete={ remove }
                            busy={ list.loading }
                        />
                    ) }
                    <Pagination page={ data.page } pages={ data.pages } onChange={ changePage } hrefFor={ ( n ) => urlFor( list.filters, n ) } />
                </Card>

                { side.length > 0 && <aside className="wpuf-dashboard__side flex flex-col gap-6">{ side }</aside> }
            </div>
        </div>
    );
}
