/**
 * User Frontend > Dashboard: the admin app route #/dashboard
 * (Admin\Screens\Dashboard), the app's landing route, on
 * `wpuf/v1/admin/dashboard`. A welcome card, stat tiles, "Start building"
 * cards with small markup previews, recent forms and a getting started
 * checklist computed from the site.
 *
 * @since WPUF_SINCE
 */
import { createRoot, useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { AiButton, Badge, Button, EmptyState, ErrorState, PageFooter, PageHeader, PageShell, ProBadge, SkeletonBar, WpufProviders } from '@wpuf/components';
import { ArrowRight, Check, CircleDollarSign, FileText, Inbox, Plus, UserPlus, Users } from 'lucide-react';

import { registerScreen } from '../../app/client';

const link = ( path ) => '#' + path;

const formatNumber = ( value ) => new Intl.NumberFormat( document.documentElement.lang || undefined ).format( value );

/**
 * "3 hours ago" from an ISO date (GMT).
 *
 * @param {string} iso Date.
 * @return {string} Relative time.
 */
const timeAgo = ( iso ) => {
    const seconds = ( new Date( iso + 'Z' ).getTime() - Date.now() ) / 1000;
    const units = [ [ 'year', 31536000 ], [ 'month', 2592000 ], [ 'week', 604800 ], [ 'day', 86400 ], [ 'hour', 3600 ], [ 'minute', 60 ] ];
    const rtf = new Intl.RelativeTimeFormat( document.documentElement.lang || undefined, { numeric: 'auto' } );

    for ( const [ unit, size ] of units ) {
        if ( Math.abs( seconds ) >= size ) {
            return rtf.format( Math.round( seconds / size ), unit );
        }
    }

    return rtf.format( 0, 'minute' );
};

/**
 * Change against the period before, as a caption.
 *
 * @param {number} current  This period.
 * @param {number} previous The period before.
 * @param {number} days     Period length.
 * @return {string} Caption.
 */
const change = ( current, previous, days ) => {
    if ( ! previous ) {
        /* translators: %d: number of days */
        return sprintf( _n( 'Last %d day', 'Last %d days', days, 'wp-user-frontend' ), days );
    }

    const percent = Math.round( ( ( current - previous ) / previous ) * 100 );

    /* translators: 1: signed percent change, 2: number of days */
    return sprintf( __( '%1$s%% vs previous %2$d days', 'wp-user-frontend' ), ( percent > 0 ? '+' : '' ) + percent, days );
};

function Hero( { data } ) {
    return (
        <section className="relative overflow-hidden rounded-[10px] bg-[#00231a] px-6 py-8 shadow-sm sm:px-10">
            <div aria-hidden="true" className="pointer-events-none absolute -right-16 -top-24 size-72 rounded-full bg-primary/25 blur-3xl" />
            <div aria-hidden="true" className="pointer-events-none absolute -bottom-28 right-40 size-56 rounded-full bg-emerald-400/10 blur-2xl" />
            { /* Faint WPUF mark on the right over a dot grid (FlyForms dashboard hero). */ }
            <div aria-hidden="true" className="pointer-events-none absolute inset-y-0 right-0 hidden w-1/2 lg:block" style={ { backgroundImage: 'radial-gradient(rgba(255,255,255,0.08) 1px, transparent 1px)', backgroundSize: '14px 14px', maskImage: 'linear-gradient(to left, #000 40%, transparent)', WebkitMaskImage: 'linear-gradient(to left, #000 40%, transparent)' } } />
            <svg aria-hidden="true" viewBox="10 13 16.6 13" fill="#fff" className="pointer-events-none absolute hidden lg:block" style={ { right: '40px', top: '28px', height: '200px', width: 'auto', opacity: 0.07, filter: 'blur(1px)' } }>
                <path d="M20.0146 19.6328V21.6357C20.0146 22.7883 19.0887 23.7142 17.9361 23.7142C16.7835 23.7142 15.8576 22.7883 15.8576 21.6357V19.6328H13.5713V21.6357C13.5713 24.0543 15.5364 26.0005 17.9361 26.0005C20.3547 26.0005 22.3009 24.0354 22.3009 21.6357V19.6328H20.0146Z" />
                <path d="M15.8575 13H10L10.6991 15.2863H15.8575V13Z" />
                <path d="M23.6992 13H20.0146V15.2863H23.6992C24.0204 15.2863 24.2661 15.5509 24.2661 15.8532C24.2661 16.1744 24.0016 16.42 23.6992 16.42H20.0146V18.7064H23.6992C25.2675 18.7064 26.5524 17.4215 26.5524 15.8532C26.5524 14.2849 25.2864 13 23.6992 13Z" />
                <path d="M15.8573 16.4395H11.1523L11.8326 18.7258H15.8573V16.4395Z" />
            </svg>
            <div className="relative max-w-2xl">
                <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-white sm:text-3xl">
                    { /* translators: %s: user's first name */ }
                    { data ? sprintf( __( 'Welcome back, %s', 'wp-user-frontend' ), data.first_name ) : __( 'Welcome back', 'wp-user-frontend' ) }
                </h1>
                <p className="m-0 mt-2 text-sm leading-6 text-emerald-50/80">
                    { __( 'Let your users post content, register and manage their accounts from the frontend, and sell subscriptions, all without opening wp-admin.', 'wp-user-frontend' ) }
                </p>
                <div className="mt-6 flex flex-wrap gap-3">
                    <Button size="lg" href={ link( '/post-forms?new=template' ) }>
                        <Plus size={ 16 } strokeWidth={ 2 } aria-hidden="true" />
                        { __( 'Create a Form', 'wp-user-frontend' ) }
                    </Button>
                    <AiButton size="lg" onClick={ () => {
                        window.location.hash = data && ! data.ai ? '/settings?hash=wpuf_ai' : '/post-forms/ai';
                    } }>
                        { __( 'Create with AI', 'wp-user-frontend' ) }
                    </AiButton>
                </div>
            </div>
        </section>
    );
}

function StatTiles( { data } ) {
    const stats = data ? data.stats : null;
    const days = data ? data.days : 30;
    const tiles = [
        {
            key: 'forms',
            icon: FileText,
            tint: 'bg-emerald-50 text-primary',
            label: __( 'Post forms', 'wp-user-frontend' ),
            value: stats && formatNumber( stats.post_forms ),
            /* translators: %s: number of registration forms */
            hint: stats && null !== stats.registration_forms ? sprintf( _n( '%s registration form', '%s registration forms', stats.registration_forms, 'wp-user-frontend' ), formatNumber( stats.registration_forms ) ) : __( 'Frontend posting forms', 'wp-user-frontend' ),
            href: '/post-forms',
        },
        {
            key: 'submissions',
            icon: Inbox,
            tint: 'bg-sky-50 text-sky-600',
            label: __( 'Submissions', 'wp-user-frontend' ),
            value: stats && formatNumber( stats.submissions.current ),
            hint: stats && change( stats.submissions.current, stats.submissions.previous, days ),
        },
        {
            key: 'members',
            icon: Users,
            tint: 'bg-violet-50 text-violet-600',
            label: __( 'New users', 'wp-user-frontend' ),
            value: stats && formatNumber( stats.members.current ),
            hint: stats && change( stats.members.current, stats.members.previous, days ),
        },
        // Without payments there is no revenue to show.
        ( ! data || data.payments ) && {
            key: 'revenue',
            icon: CircleDollarSign,
            tint: 'bg-amber-50 text-amber-600',
            label: __( 'Revenue', 'wp-user-frontend' ),
            value: stats && stats.revenue && stats.revenue.current,
            hint: stats && stats.revenue && change( stats.revenue.current_raw, stats.revenue.previous_raw, days ),
            href: '/transactions',
        },
    ].filter( Boolean );

    return (
        <div className={ `grid gap-4 sm:grid-cols-2 ${ 4 === tiles.length ? 'xl:grid-cols-4' : 'xl:grid-cols-3' }` }>
            { tiles.map( ( tile ) => {
                const Icon = tile.icon;
                const body = (
                    <>
                        <div className="flex items-center justify-between gap-3">
                            <p className="m-0 text-sm font-medium text-gray-500">{ tile.label }</p>
                            <span className={ `inline-flex size-9 shrink-0 items-center justify-center rounded-lg ${ tile.tint }` } aria-hidden="true">
                                <Icon size={ 18 } strokeWidth={ 1.75 } />
                            </span>
                        </div>
                        { stats ? (
                            <>
                                <p className="m-0 mt-2 truncate text-2xl font-semibold text-gray-900">{ tile.value }</p>
                                <p className="m-0 mt-1 truncate text-xs text-gray-500">{ tile.hint }</p>
                            </>
                        ) : (
                            <>
                                <SkeletonBar className="mt-3 h-7 w-20" />
                                <SkeletonBar className="mt-2 h-3 w-32" />
                            </>
                        ) }
                    </>
                );
                const card = 'block rounded-[10px] border border-solid border-gray-200 bg-white p-5 shadow-sm';

                return tile.href
                    ? <a key={ tile.key } href={ link( tile.href ) } className={ `${ card } transition hover:border-primary/40 hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary` }>{ body }</a>
                    : <div key={ tile.key } className={ card }>{ body }</div>;
            } ) }
        </div>
    );
}

// Small form mock-ups on top of the "Start building" cards (markup only).
const paper = 'absolute inset-x-6 top-5 bottom-0 rounded-t-lg border border-b-0 border-solid border-black/5 bg-white p-3 shadow-[0_10px_30px_-12px_rgb(0_0_0/0.25)] transition-transform duration-300 group-hover:-translate-y-1.5';
const line = 'h-1.5 rounded-full bg-gray-200';
const field = 'h-4 rounded border border-solid border-gray-200';

const PREVIEWS = {
    post: () => (
        <div className={ paper }>
            <div className={ `${ line } w-2/5 bg-gray-300` } />
            <div className={ `mt-2 ${ field }` } />
            <div className={ `${ line } mt-2.5 w-1/3` } />
            <div className="mt-1.5 h-8 rounded border border-solid border-emerald-300 ring-2 ring-emerald-500/15" />
            <div className="mt-2 h-4 w-14 rounded bg-primary" />
        </div>
    ),
    registration: () => (
        <div className={ paper }>
            <div className="mx-auto size-6 rounded-full bg-violet-100" />
            <div className={ `mt-2 ${ field }` } />
            <div className={ `mt-1.5 ${ field } border-violet-300 ring-2 ring-violet-500/15` } />
            <div className="mt-2 flex h-4 items-center justify-center rounded bg-violet-500 text-[7px] font-bold uppercase tracking-wide text-white">{ __( 'Sign up', 'wp-user-frontend' ) }</div>
        </div>
    ),
    subscription: () => (
        <div className={ paper }>
            <div className={ `${ line } w-1/3` } />
            <div className="mt-1.5 text-base font-semibold leading-none text-gray-800">$19<span className="text-[10px] font-medium text-gray-400">/mo</span></div>
            { [ 0, 1 ].map( ( item ) => (
                <div key={ item } className="mt-2 flex items-center gap-1.5">
                    <span className="flex size-3 items-center justify-center rounded-full bg-amber-500 text-white"><Check size={ 8 } strokeWidth={ 4 } /></span>
                    <div className={ `${ line } w-1/2` } />
                </div>
            ) ) }
            <div className="mt-2 h-4 rounded bg-amber-500" />
        </div>
    ),
    ai: () => (
        <div className={ paper }>
            <div className="ml-auto w-3/4 rounded-md rounded-br-none bg-sky-50 p-1.5"><div className={ `${ line } w-4/5 bg-sky-200` } /></div>
            <div className="mt-2 space-y-1.5 rounded-md border border-dashed border-sky-300 p-1.5">
                <div className={ field } />
                <div className={ field } />
            </div>
            <div className="mt-1.5 flex gap-0.5"><span className="size-1 animate-pulse rounded-full bg-sky-400" /><span className="size-1 rounded-full bg-sky-300" /><span className="size-1 rounded-full bg-sky-200" /></div>
        </div>
    ),
    pages: () => (
        <div className={ paper }>
            <div className="flex gap-1.5">
                <div className="w-1/3 space-y-1 rounded bg-gray-50 p-1">
                    { [ 0, 1, 2 ].map( ( item ) => <div key={ item } className={ `${ line } ${ 0 === item ? 'bg-rose-300' : '' }` } /> ) }
                </div>
                <div className="flex-1 space-y-1.5">
                    <div className={ `${ line } w-1/2 bg-gray-300` } />
                    <div className={ field } />
                    <div className={ `${ field } border-rose-300 ring-2 ring-rose-500/15` } />
                </div>
            </div>
            <div className="mt-2 ml-auto h-4 w-12 rounded bg-rose-500" />
        </div>
    ),
};

function StartBuilding( { data } ) {
    const isPro = data ? data.is_pro : true;
    const cards = [
        { key: 'post', tile: 'bg-emerald-50', title: __( 'Post Form', 'wp-user-frontend' ), desc: __( 'Let users submit posts, products or listings from the frontend.', 'wp-user-frontend' ), href: '/post-forms?new=template' },
        { key: 'registration', tile: 'bg-violet-50', title: __( 'Registration Form', 'wp-user-frontend' ), desc: __( 'Sign up members with custom profile fields and roles.', 'wp-user-frontend' ), href: isPro ? '/registration-forms?new=template' : '/registration-forms', pro: ! isPro },
        ( ! data || data.payments ) && { key: 'subscription', tile: 'bg-amber-50', title: __( 'Subscription Plan', 'wp-user-frontend' ), desc: __( 'Charge for posting or membership with one-time or recurring plans.', 'wp-user-frontend' ), href: '/subscriptions?action=new' },
        { key: 'ai', tile: 'bg-sky-50', title: __( 'AI Form Builder', 'wp-user-frontend' ), desc: __( 'Describe the form you need and let AI build the fields.', 'wp-user-frontend' ), href: data && ! data.ai ? '/settings?hash=wpuf_ai' : '/post-forms/ai' },
        { key: 'pages', tile: 'bg-rose-50', title: __( 'Login & Account Pages', 'wp-user-frontend' ), desc: __( 'Create the login, account and frontend dashboard pages in one click.', 'wp-user-frontend' ), href: '/tools' },
    ].filter( Boolean );

    return (
        <section>
            <h2 className="m-0 p-0 text-lg font-semibold text-gray-900">{ __( 'Start building', 'wp-user-frontend' ) }</h2>
            <p className="m-0 mt-1 text-sm text-gray-500">{ __( 'Pick what you want to set up. You can change everything later.', 'wp-user-frontend' ) }</p>
            <div className={ `mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 ${ 5 === cards.length ? 'xl:grid-cols-5' : 'xl:grid-cols-4' }` }>
                { cards.map( ( card ) => {
                    const Preview = PREVIEWS[ card.key ];

                    return (
                        <a key={ card.key } href={ link( card.href ) } className="group flex flex-col overflow-hidden rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary">
                            <div aria-hidden="true" className={ `relative h-32 overflow-hidden ${ card.tile }` }>
                                <Preview />
                            </div>
                            <div className="flex-1 border-0 border-t border-solid border-gray-200 p-4">
                                <p className="m-0 flex items-center gap-2 text-sm font-semibold text-gray-900">
                                    { card.title }
                                    { card.pro && <ProBadge size="sm" link={ false } /> }
                                </p>
                                <p className="m-0 mt-1 text-xs leading-5 text-gray-500">{ card.desc }</p>
                            </div>
                        </a>
                    );
                } ) }
            </div>
        </section>
    );
}

function RecentForms( { data } ) {
    const forms = data ? data.recent_forms : null;

    return (
        <section className="flex flex-col rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm lg:col-span-2">
            <div className="flex items-center justify-between gap-4 border-0 border-b border-solid border-gray-200 px-5 py-4">
                <div>
                    <h2 className="m-0 p-0 text-base font-semibold text-gray-900">{ __( 'Recent forms', 'wp-user-frontend' ) }</h2>
                    <p className="m-0 mt-0.5 text-sm text-gray-500">{ __( 'The forms you edited last.', 'wp-user-frontend' ) }</p>
                </div>
                { forms && forms.length > 0 && (
                    <Button variant="secondary" size="sm" href={ link( '/post-forms' ) }>
                        { __( 'View All', 'wp-user-frontend' ) }
                        <ArrowRight size={ 14 } aria-hidden="true" />
                    </Button>
                ) }
            </div>
            { ! forms && (
                <ul className="m-0 list-none p-0">
                    { [ 0, 1, 2 ].map( ( item ) => (
                        <li key={ item } className="m-0 flex items-center gap-3 px-5 py-3.5">
                            <SkeletonBar className="size-9" />
                            <div className="flex-1"><SkeletonBar className="h-4 w-48" /><SkeletonBar className="mt-1.5 h-3 w-24" /></div>
                        </li>
                    ) ) }
                </ul>
            ) }
            { forms && 0 === forms.length && (
                <EmptyState
                    size="card"
                    icon={ FileText }
                    title={ __( 'No forms yet', 'wp-user-frontend' ) }
                    description={ __( 'Your first form takes a minute. Start from a template or a blank form.', 'wp-user-frontend' ) }
                    actions={ <Button href={ link( '/post-forms?new=template' ) }>{ __( 'Create Your First Form', 'wp-user-frontend' ) }</Button> }
                />
            ) }
            { forms && forms.length > 0 && (
                <ul className="m-0 list-none p-0">
                    { forms.map( ( form ) => {
                        const registration = 'registration' === form.type;
                        const Icon = registration ? UserPlus : FileText;

                        return (
                            // Bottom border only: divide-solid also drew 3px side borders on every row but the last.
                            <li key={ form.id } className="m-0 border-0 border-b border-solid border-gray-100 last:border-b-0">
                                <a href={ link( `/${ registration ? 'registration-forms' : 'post-forms' }/${ form.id }/edit` ) } className="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-gray-50">
                                    <span className={ `flex size-9 shrink-0 items-center justify-center rounded-lg ${ registration ? 'bg-violet-50 text-violet-600' : 'bg-emerald-50 text-primary' }` } aria-hidden="true">
                                        <Icon size={ 16 } strokeWidth={ 1.75 } />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-medium text-gray-900">{ form.title }</span>
                                        <span className="block text-xs text-gray-500">
                                            { registration ? __( 'Registration form', 'wp-user-frontend' ) : __( 'Post form', 'wp-user-frontend' ) }
                                            { ' · ' }
                                            { /* translators: %s: relative time, e.g. "2 hours ago" */ }
                                            { sprintf( __( 'Edited %s', 'wp-user-frontend' ), timeAgo( form.modified ) ) }
                                        </span>
                                    </span>
                                    <Badge tone={ 'publish' === form.status ? 'success' : 'neutral' }>
                                        { 'publish' === form.status ? __( 'Published', 'wp-user-frontend' ) : __( 'Draft', 'wp-user-frontend' ) }
                                    </Badge>
                                </a>
                            </li>
                        );
                    } ) }
                </ul>
            ) }
        </section>
    );
}

const CHECKLIST = [ 'pages', 'form', 'placed', 'payments', 'submission' ];

function GettingStarted( { data } ) {
    const done = data ? data.checklist : {};
    const items = [
        { key: 'pages', title: __( 'Install the WPUF pages', 'wp-user-frontend' ), desc: __( 'Dashboard, account and login pages for your users.', 'wp-user-frontend' ), href: '/tools' },
        { key: 'form', title: __( 'Create your first post form', 'wp-user-frontend' ), desc: __( 'Start from a template or a blank form.', 'wp-user-frontend' ), href: '/post-forms?new=template' },
        { key: 'placed', title: __( 'Add a form to a page', 'wp-user-frontend' ), desc: __( 'Use the shortcode or the Post Form block.', 'wp-user-frontend' ), href: '/post-forms' },
        { key: 'payments', title: __( 'Set up payments', 'wp-user-frontend' ), desc: __( 'Turn on a gateway or create a subscription plan.', 'wp-user-frontend' ), href: data && ! data.payments ? '/settings?hash=wpuf_payment' : '/subscriptions?action=new' },
        { key: 'submission', title: __( 'Receive your first submission', 'wp-user-frontend' ), desc: __( 'Share the page and watch the posts come in.', 'wp-user-frontend' ), href: '/post-forms' },
    ];
    const count = items.filter( ( item ) => done[ item.key ] ).length;

    return (
        <section className="rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
            <div className="border-0 border-b border-solid border-gray-200 px-5 py-4">
                <div className="flex items-center justify-between">
                    <h2 className="m-0 p-0 text-base font-semibold text-gray-900">{ __( 'Getting started', 'wp-user-frontend' ) }</h2>
                    { data && <span className="text-sm font-medium tabular-nums text-gray-500">{ count }/{ items.length }</span> }
                </div>
                <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuemin={ 0 } aria-valuemax={ items.length } aria-valuenow={ count } aria-label={ __( 'Setup progress', 'wp-user-frontend' ) }>
                    <div className="h-full rounded-full bg-primary transition-[width] duration-700" style={ { width: `${ ( count / items.length ) * 100 }%` } } />
                </div>
            </div>
            <ol className="m-0 list-none p-2">
                { items.map( ( item ) => {
                    const isDone = !! done[ item.key ];
                    const content = (
                        <>
                            <span className={ `mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full border-2 border-solid ${ isDone ? 'border-transparent bg-primary text-white' : 'border-gray-300' }` } aria-hidden="true">
                                { isDone && <Check size={ 12 } strokeWidth={ 3.5 } /> }
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className={ `block text-sm font-medium ${ isDone ? 'text-gray-400 line-through' : 'text-gray-900' }` }>{ item.title }</span>
                                <span className="block text-xs text-gray-500">{ item.desc }</span>
                            </span>
                            { ! isDone && <ArrowRight size={ 16 } className="mt-0.5 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-gray-700" aria-hidden="true" /> }
                        </>
                    );

                    return (
                        <li key={ item.key } className="m-0">
                            { isDone || ! data
                                ? <div className="flex gap-3 px-3 py-2.5">{ content }</div>
                                : <a href={ link( item.href ) } className="group flex gap-3 rounded-lg px-3 py-2.5 transition hover:bg-gray-50">{ content }</a> }
                        </li>
                    );
                } ) }
            </ol>
        </section>
    );
}

function Dashboard() {
    const [ data, setData ] = useState( null );
    const [ error, setError ] = useState( null );

    const load = useCallback( () => {
        setError( null );
        request( restPath( 'wpuf/v1', 'admin/dashboard' ) ).then( setData, setError );
    }, [] );

    useEffect( load, [ load ] );

    const setupDone = !! data && CHECKLIST.every( ( key ) => data.checklist && data.checklist[ key ] );

    return (
        <PageShell>
            <PageHeader utm="wpuf-dashboard" />
            <div className="mt-6 flex flex-col gap-8 pb-10">
                <Hero data={ data } />
                { error ? (
                    <ErrorState title={ __( 'Could not load the dashboard', 'wp-user-frontend' ) } message={ error.message } onRetry={ load } />
                ) : (
                    <>
                        <StatTiles data={ data } />
                        <StartBuilding data={ data } />
                        { /* Every step done: the checklist goes away and Recent forms takes the row. */ }
                        <div className={ `grid gap-6 ${ setupDone ? 'lg:grid-cols-2' : 'lg:grid-cols-3' }` }>
                            <RecentForms data={ data } />
                            { ! setupDone && <GettingStarted data={ data } /> }
                        </div>
                    </>
                ) }
            </div>
            <PageFooter />
        </PageShell>
    );
}

registerScreen( 'dashboard', [ 'wpuf-dashboard-root' ], ( element ) => {
    const root = createRoot( element );

    root.render(
        <WpufProviders host>
            <Dashboard />
        </WpufProviders>
    );

    return () => root.unmount();
} );
