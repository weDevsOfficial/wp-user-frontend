/**
 * Overview page of one post form (`#/post-forms/:id/overview`), FlyForms'
 * form overview on WPUF's tokens: range toggle (7 / 30 / 90 days), stat
 * tiles, the submissions per day and the latest submissions.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { Badge, ErrorState, SkeletonBar, Tabs } from '@wpuf/components';
import { TrendingDown, TrendingUp } from 'lucide-react';
import FormBar from './FormBar';
import NoSubmissions from './NoSubmissions';
import { STATUS_TONES } from '../utils/constants';

// The app's card (Transactions, Dashboard): 10px corners, gray-200 border, small shadow.
const CARD = 'rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm';
// One x label every n days, so labels never crowd at 782px.
const LABEL_EVERY = { 7: 1, 30: 5, 90: 15 };

const dayLabel = ( date ) => new Intl.DateTimeFormat( document.documentElement.lang || undefined, { month: 'short', day: 'numeric', timeZone: 'UTC' } )
    .format( new Date( `${ date }T00:00:00Z` ) );

// A round top for the y axis (4, 5, 10, 20, 25, 50, ...).
const niceMax = ( value ) => {
    if ( value <= 4 ) {
        return 4;
    }

    const magnitude = 10 ** Math.floor( Math.log10( value ) );

    return ( [ 1, 2, 2.5, 5, 10 ].find( ( step ) => step * magnitude >= value ) || 10 ) * magnitude;
};

/**
 * @param {Object} props
 * @param {string} props.label   Tile name.
 * @param {number} props.value   The number.
 * @param {string} props.caption Small line under it.
 * @param {?number} [props.change] Percent change against the period before (null: nothing to compare).
 */
const StatTile = ( { label, value, caption, change } ) => (
    <div className={ CARD + ' p-5' }>
        <p className="m-0 text-sm text-gray-500">{ label }</p>
        <p className="m-0 mt-2 text-3xl font-semibold leading-9 text-gray-900 tabular-nums">{ value.toLocaleString() }</p>
        <p className="m-0 mt-1 flex min-h-5 items-center gap-2 text-xs text-gray-500">
            { 'number' === typeof change ? (
                <span className={ 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-medium ' + ( change < 0 ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700' ) }>
                    { change < 0 ? <TrendingDown size={ 12 } aria-hidden="true" /> : <TrendingUp size={ 12 } aria-hidden="true" /> }
                    { ( change > 0 ? '+' : '' ) + change + '%' }
                </span>
            ) : null }
            { caption }
        </p>
    </div>
);

/**
 * Submissions per day as plain bars (free bundles no chart library).
 *
 * @param {Object} props
 * @param {Array}  props.days [{ date, count }]
 */
const DailyChart = ( { days } ) => {
    const top = niceMax( Math.max( 0, ...days.map( ( day ) => day.count ) ) );
    const every = LABEL_EVERY[ days.length ] || 1;
    const shown = ( index ) => 0 === ( days.length - 1 - index ) % every;

    return (
        <>
            <div className="relative h-48 pl-8">
                { [ top, top / 2, 0 ].map( ( tick, index ) => (
                    <div key={ tick } className="absolute right-0 left-0 flex items-center gap-2" style={ { top: `${ index * 50 }%` } } aria-hidden="true">
                        <span className="w-6 -translate-y-1/2 text-right text-[11px] text-gray-400 tabular-nums">{ tick }</span>
                        <span className="h-px flex-1 -translate-y-1/2 bg-gray-100" />
                    </div>
                ) ) }
                <div className="absolute inset-0 left-8 flex items-end gap-0.5" aria-hidden="true">
                    { days.map( ( day ) => (
                        <div
                            key={ day.date }
                            className="group flex h-full min-w-0 flex-1 items-end"
                            /* translators: 1: date, 2: number of submissions */
                            title={ sprintf( _n( '%1$s: %2$d submission', '%1$s: %2$d submissions', day.count, 'wp-user-frontend' ), dayLabel( day.date ), day.count ) }
                        >
                            <div
                                className={ 'w-full rounded-t-sm ' + ( day.count ? 'bg-primary/80 group-hover:bg-primary' : 'bg-transparent group-hover:bg-gray-100' ) }
                                style={ { height: day.count ? `${ Math.max( 2, ( day.count / top ) * 100 ) }%` : '100%' } }
                            />
                        </div>
                    ) ) }
                </div>
            </div>
            <div className="mt-2 flex gap-0.5 pl-8" aria-hidden="true">
                { days.map( ( day, index ) => (
                    <div key={ day.date } className="relative min-w-0 flex-1">
                        { shown( index ) ? <span className="absolute left-1/2 -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">{ dayLabel( day.date ) }</span> : null }
                    </div>
                ) ) }
            </div>
            <div className="h-4" />
            { /* The numbers for screen readers. */ }
            <table className="sr-only">
                <caption>{ __( 'Submissions per day', 'wp-user-frontend' ) }</caption>
                <thead>
                    <tr>
                        <th>{ __( 'Date', 'wp-user-frontend' ) }</th>
                        <th>{ __( 'Submissions', 'wp-user-frontend' ) }</th>
                    </tr>
                </thead>
                <tbody>
                    { days.map( ( day ) => (
                        <tr key={ day.date }>
                            <td>{ dayLabel( day.date ) }</td>
                            <td>{ day.count }</td>
                        </tr>
                    ) ) }
                </tbody>
            </table>
        </>
    );
};

/**
 * @param {Object} props
 * @param {number} props.formId Form ID (route param).
 */
const OverviewPage = ( { formId } ) => {
    const [ range, setRange ] = useState( 30 );
    const [ data, setData ] = useState( null );
    const [ loading, setLoading ] = useState( true );
    const [ error, setError ] = useState( null );
    const [ attempt, setAttempt ] = useState( 0 );

    useEffect( () => {
        let live = true;

        setLoading( true );
        setError( null );
        request( restPath( 'wpuf/v1', `/wpuf_form/${ formId }/overview`, { range } ) )
            .then( ( response ) => live && setData( response ) )
            .catch( ( failure ) => live && setError( failure || {} ) )
            .finally( () => live && setLoading( false ) );

        return () => {
            live = false;
        };
    }, [ formId, range, attempt ] );

    const form = ( data && data.form ) || null;
    const tiles = data && data.tiles;
    /* translators: %d: number of days */
    const lastDays = sprintf( _n( 'Last %d day', 'Last %d days', range, 'wp-user-frontend' ), range );
    const allTime = __( 'All time', 'wp-user-frontend' );

    let content;

    if ( error ) {
        content = (
            <div className={ CARD }>
                <ErrorState
                    title={ __( 'Could not load the overview', 'wp-user-frontend' ) }
                    message={ error.message }
                    onRetry={ () => setAttempt( attempt + 1 ) }
                />
            </div>
        );
    } else if ( ! data ) {
        content = (
            <>
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    { [ 0, 1, 2, 3 ].map( ( key ) => (
                        <div key={ key } className={ CARD + ' p-5' }>
                            <SkeletonBar className="h-4 w-24" />
                            <SkeletonBar className="mt-3 h-8 w-16" />
                            <SkeletonBar className="mt-2 h-3 w-28" />
                        </div>
                    ) ) }
                </div>
                <div className={ CARD + ' mt-6 p-5' }>
                    <SkeletonBar className="h-4 w-32" />
                    <SkeletonBar className="mt-4 h-48 w-full" />
                </div>
            </>
        );
    } else if ( ! tiles.total ) {
        content = (
            <div className={ CARD }>
                <NoSubmissions formId={ formId } form={ form } />
            </div>
        );
    } else {
        content = (
            <div className={ loading ? 'opacity-60' : '' }>
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatTile
                        label={ __( 'Submissions', 'wp-user-frontend' ) }
                        value={ tiles.submissions }
                        change={ tiles.change }
                        caption={ null === tiles.change
                            ? lastDays
                            /* translators: %d: number of days */
                            : sprintf( _n( 'vs the %d day before', 'vs the %d days before', range, 'wp-user-frontend' ), range ) }
                    />
                    <StatTile label={ __( 'Published', 'wp-user-frontend' ) } value={ tiles.publish } caption={ allTime } />
                    <StatTile label={ __( 'Pending Review', 'wp-user-frontend' ) } value={ tiles.pending } caption={ allTime } />
                    <StatTile label={ __( 'Drafts', 'wp-user-frontend' ) } value={ tiles.draft } caption={ allTime } />
                </div>

                <div className="mt-6 grid gap-6 lg:grid-cols-3">
                    <div className={ CARD + ' min-w-0 p-5 lg:col-span-2' }>
                        <div className="mb-4 flex items-baseline justify-between gap-2">
                            <h3 className="m-0 text-sm font-semibold text-gray-900">{ __( 'Submissions', 'wp-user-frontend' ) }</h3>
                            <span className="text-xs text-gray-500">{ lastDays }</span>
                        </div>
                        <DailyChart days={ data.days } />
                    </div>

                    <div className={ CARD + ' min-w-0' }>
                        <div className="flex items-center justify-between gap-2 border-0 border-b border-solid border-gray-200 px-5 py-4">
                            <h3 className="m-0 text-sm font-semibold text-gray-900">{ __( 'Latest submissions', 'wp-user-frontend' ) }</h3>
                            <a href={ `#/post-forms/${ formId }/submissions` } className="text-sm font-medium text-primary no-underline hover:underline focus:text-primary">
                                { __( 'View all', 'wp-user-frontend' ) }
                            </a>
                        </div>
                        <ul className="m-0 list-none p-0">
                            { data.latest.map( ( item ) => (
                                <li key={ item.id } className="m-0 flex items-center justify-between gap-3 border-0 border-b border-solid border-gray-100 px-5 py-3 last:border-b-0">
                                    <div className="min-w-0">
                                        { item.edit_url
                                            ? <a href={ item.edit_url } className="block truncate text-sm font-medium text-gray-900 no-underline hover:text-primary hover:underline focus:text-primary">{ item.title || __( '(no title)', 'wp-user-frontend' ) }</a>
                                            : <span className="block truncate text-sm font-medium text-gray-900">{ item.title || __( '(no title)', 'wp-user-frontend' ) }</span> }
                                        <span className="block truncate text-xs text-gray-500">{ item.author } &middot; { item.date_label }</span>
                                    </div>
                                    <Badge tone={ STATUS_TONES[ item.status ] || 'neutral' } className="shrink-0 px-2">{ item.status_label }</Badge>
                                </li>
                            ) ) }
                        </ul>
                    </div>
                </div>
            </div>
        );
    }

    return (
        <div>
            <FormBar formId={ formId } form={ form } active="overview" />

            { /* The page content keeps the app's 1400px width; only the bar above runs full width like the editor's. */ }
            <div style={ { maxWidth: '1432px', margin: '0 auto' } }>
            <div className="mx-4 mt-6 pb-10">
                <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                        <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'Overview', 'wp-user-frontend' ) }</h1>
                        <p className="m-0 mt-1 text-sm text-gray-500">
                            { tiles
                                ? sprintf(
                                    /* translators: 1: all submissions of the form, 2: submissions in the range, 3: number of days */
                                    _n( '%1$d submission in all, %2$d in the last %3$d days.', '%1$d submissions in all, %2$d in the last %3$d days.', tiles.total, 'wp-user-frontend' ),
                                    tiles.total,
                                    tiles.submissions,
                                    range
                                )
                                : __( 'How this form is doing.', 'wp-user-frontend' ) }
                        </p>
                    </div>
                    <Tabs
                        variant="segmented"
                        tabs={ [ 7, 30, 90 ].map( ( days ) => ( {
                            id: String( days ),
                            /* translators: %d: number of days */
                            label: sprintf( __( '%d days', 'wp-user-frontend' ), days ),
                        } ) ) }
                        value={ String( range ) }
                        onChange={ ( next ) => setRange( parseInt( next, 10 ) ) }
                        label={ __( 'Date range', 'wp-user-frontend' ) }
                    />
                </div>

                { content }
            </div>
            </div>
        </div>
    );
};

export default OverviewPage;
