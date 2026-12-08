/**
 * The Overview (the old Dashboard section): a greeting, the stats strip, the
 * profile card, the plan at a glance, the latest posts of each post type the
 * user posted to and a Submit Post button. The classic quick links paragraph
 * is not shown in the new UI (the section rail lists the same links).
 *
 * @since WPUF_SINCE
 */
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Card, EmptyState, Notice, Pill, SkeletonLines, StatCard, Tabs, icons, tabsPanelId } from '@wpuf/frontend-kit';
import { store } from '../store';

const { BadgeDollarSign, ClipboardList, CalendarDays, Dribbble, Facebook, FileText, Files, Globe, Instagram, Linkedin, Mail, MapPin, Pencil, SquarePen } = icons;

/**
 * The X (formerly Twitter) logo; lucide has no X brand mark.
 *
 * @param {Object} props
 * @param {number} props.size Icon size
 */
const XLogo = ( { size = 16, ...rest } ) => (
    <svg width={ size } height={ size } viewBox="0 0 24 24" fill="currentColor" { ...rest }>
        <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
    </svg>
);

// Each network's icon and tint (the circle behind it).
const NETWORKS = {
    facebook: [ Facebook, 'bg-[#e7f0fd] text-[#1877f2]' ],
    instagram: [ Instagram, 'bg-[#fdecf3] text-[#e1306c]' ],
    twitter: [ XLogo, 'bg-[#f1f3f5] text-[#111827]' ],
    dribbble: [ Dribbble, 'bg-[#fdecf4] text-[#ea4c89]' ],
    linkedin: [ Linkedin, 'bg-[#e8f1f8] text-[#0a66c2]' ],
};

/**
 * The user's profile card: name, role, email, bio, social links, website,
 * address and join date, with the Edit Profile button.
 *
 * @param {Object}        props
 * @param {Object}        props.profile Account_Service::profile()
 * @param {string}        props.since   Member since date
 * @param {string}        props.address Billing address, one line
 * @param {Function|null} props.onEdit  Opens the Edit Profile section (null: link to it)
 */
function ProfileCard( { profile, since, address, onEdit } ) {
    const social = profile.social || [];
    const facts = [
        profile.website && { key: 'website', icon: Globe, text: <a href={ profile.website } target="_blank" rel="noopener noreferrer" className="text-fe-muted no-underline hover:underline">{ profile.website.replace( /^https?:\/\//, '' ) }</a> },
        address && { key: 'address', icon: MapPin, text: address },
        /* translators: %s: date */
        since && { key: 'since', icon: CalendarDays, text: sprintf( __( 'Joined %s', 'wp-user-frontend' ), since ) },
    ].filter( Boolean );

    return (
        <Card className="wpuf-overview__profile">
            <div className="flex flex-col gap-4">
                <div className="flex flex-col gap-1">
                    <h3 className="m-0 text-[22px] font-bold leading-[1.3] text-fe-text">{ [ profile.first_name, profile.last_name ].filter( Boolean ).join( ' ' ) || profile.display_name }</h3>
                    <p className="m-0 text-[14px] text-fe-muted">
                        { profile.role_label }
                        { profile.username && <span> · @{ profile.username }</span> }
                    </p>
                    { profile.email && (
                        <p className="m-0 inline-flex items-center gap-1.5 text-[14px] text-fe-text">
                            <Mail size={ 14 } aria-hidden="true" className="text-fe-muted" />
                            { profile.email }
                        </p>
                    ) }
                </div>

                { profile.bio && <p className="m-0 text-[14px] leading-[1.6] text-fe-muted">{ profile.bio }</p> }

                { social.length > 0 && (
                    <ul className="flex flex-wrap gap-2.5 m-0 p-0 list-none">
                        { social.map( ( link ) => {
                            const [ Icon, tint ] = NETWORKS[ link.network ] || [ Globe, 'bg-fe-soft text-fe-text' ];

                            return (
                                <li key={ link.network } className="m-0">
                                    <a href={ link.url } target="_blank" rel="noopener noreferrer" aria-label={ link.label } title={ link.label } className={ `inline-flex items-center justify-center size-10 rounded-full no-underline transition-opacity hover:opacity-80 ${ tint }` }>
                                        <Icon size={ 16 } aria-hidden="true" />
                                    </a>
                                </li>
                            );
                        } ) }
                    </ul>
                ) }

                { facts.length > 0 && (
                    <ul className="flex flex-wrap gap-x-6 gap-y-2 m-0 p-0 list-none text-[13px] text-fe-muted">
                        { facts.map( ( fact ) => (
                            <li key={ fact.key } className="inline-flex items-center gap-1.5 m-0 min-w-0 wrap-anywhere">
                                <fact.icon size={ 15 } aria-hidden="true" className="shrink-0" />
                                <span>{ fact.text }</span>
                            </li>
                        ) ) }
                    </ul>
                ) }

                <div>
                    <Button size="sm" href={ onEdit ? undefined : profile.edit_url } onClick={ onEdit || undefined }>
                        { __( 'Edit Profile', 'wp-user-frontend' ) }
                        <Pencil size={ 14 } aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </Card>
    );
}

const TONES = [ 'gray', 'green', 'violet', 'amber', 'blue' ];

const RECENT = 6;
const STATE_PILLS = {
    active: [ 'green', __( 'Active', 'wp-user-frontend' ) ],
    expired: [ 'red', __( 'Expired', 'wp-user-frontend' ) ],
    pending: [ 'amber', __( 'Payment pending', 'wp-user-frontend' ) ],
};

/**
 * The user's plan at a glance: name and state, dates, price and what is left,
 * with a link to the Subscription section.
 *
 * @param {Object}        props
 * @param {Object}        props.stat   Account_Service::subscription_stat()
 * @param {Function|null} props.onShow Opens the Subscription section
 */
function SubscriptionSummary( { stat, onShow } ) {
    const detail = stat.detail || {};
    const pill = STATE_PILLS[ detail.state ];
    const dates = Array.isArray( detail.dates ) && detail.dates.length
        ? detail.dates
        : ( detail.expire_label ? [ { label: __( 'Expires', 'wp-user-frontend' ), value: detail.expire_label } ] : [] );
    const limits = detail.limits || [];

    // No plan yet: say so, with the way to the plans.
    if ( ! detail.pack_id ) {
        return (
            <EmptyState
                icon={ ClipboardList }
                title={ __( 'No active subscription', 'wp-user-frontend' ) }
                description={ __( 'You have not subscribed to any package yet.', 'wp-user-frontend' ) }
                actions={ onShow && <Button variant="secondary" onClick={ onShow }>{ __( 'View plans', 'wp-user-frontend' ) }</Button> }
                className="wpuf-card wpuf-overview__plan is-empty"
            />
        );
    }

    return (
        <Card
            className="wpuf-overview__plan"
            /* translators: %s: pack name */
            title={ sprintf( __( 'Subscription: %s', 'wp-user-frontend' ), stat.value ) }
            actions={ onShow && <Button variant="secondary" size="sm" className="whitespace-nowrap" onClick={ onShow }>{ __( 'Show details', 'wp-user-frontend' ) }</Button> }
        >
            <div className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[13px] text-fe-muted">
                    { pill && <Pill tone={ pill[ 0 ] }>{ pill[ 1 ] }</Pill> }
                    { dates.map( ( date, index ) => (
                        <span key={ date.label } className={ index ? 'ps-3 border-s border-fe-border' : '' }>
                            { date.label }: <span className="text-fe-text font-medium">{ date.value }</span>
                        </span>
                    ) ) }
                </div>
                { detail.price && (
                    <p className="m-0 flex flex-wrap items-baseline gap-1.5">
                        <span className="text-[28px] font-bold leading-[1.2] tracking-[-0.02em] text-fe-text">{ detail.price }</span>
                        { detail.cycle && <span className="text-[14px] font-medium text-fe-muted">{ detail.cycle }</span> }
                    </p>
                ) }
                { limits.length > 0 && (
                    <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(180px,100%),1fr))] gap-x-6 gap-y-2 m-0 p-0 list-none">
                        { limits.map( ( limit ) => (
                            <li key={ limit.label } className="flex items-center gap-2 m-0 text-[13px] text-fe-muted">
                                <span className="size-1.5 shrink-0 rounded-full bg-fe-text" aria-hidden="true" />
                                { /* translators: 1: what is left (Posts), 2: amount */ }
                                { sprintf( __( 'Remaining %1$s: %2$s', 'wp-user-frontend' ), limit.label.toLowerCase(), limit.value ) }
                            </li>
                        ) ) }
                    </ul>
                ) }
            </div>
        </Card>
    );
}

/**
 * The user's latest posts, one tab per post type they posted to: thumbnail,
 * title, status, date, and a link to the type's section.
 *
 * @param {Object}   props
 * @param {Object[]} props.types The post types' stats (section = post type)
 * @param {Function} props.go    Opens a section
 */
function RecentPosts( { types, go } ) {
    const [ picked, setPicked ] = useState( types[ 0 ].section );
    const stat = types.find( ( item ) => item.section === picked ) || types[ 0 ];
    const type = stat.section;
    const state = useSelect( ( select ) => select( store ).getPosts( type ), [ type ] );
    const { loadPosts } = useDispatch( store );

    useEffect( () => {
        if ( ! state.data ) {
            loadPosts( type, 1 );
        }
    }, [ type ] ); // eslint-disable-line react-hooks/exhaustive-deps -- once per type; the Posts section reloads its own pages.

    const items = ( state.data?.items || [] ).slice( 0, RECENT );
    const single = 1 === types.length;

    return (
        <Card
            className="wpuf-overview__recent"
            /* translators: %s: post type name (Posts) */
            title={ single ? sprintf( __( 'My %s', 'wp-user-frontend' ), stat.label ) : __( 'My Posts', 'wp-user-frontend' ) }
            actions={ <Button variant="link" size="sm" className="whitespace-nowrap" onClick={ () => go( type ) }>{ /* translators: %s: post type name (Posts) */ sprintf( __( 'All %s', 'wp-user-frontend' ), stat.label ) }</Button> }
        >
            { ! single && (
                <Tabs
                    className="mb-4"
                    idBase="wpuf-recent"
                    label={ __( 'Post types', 'wp-user-frontend' ) }
                    value={ type }
                    onChange={ setPicked }
                    tabs={ types.map( ( item ) => ( { value: item.section, label: item.label } ) ) }
                />
            ) }
            <div id={ single ? undefined : tabsPanelId( 'wpuf-recent', type ) } role={ single ? undefined : 'tabpanel' }>
                { state.error && <Notice kind="error">{ state.error }</Notice> }
                { ! state.error && ! items.length && ( state.loading ? <SkeletonLines lines={ 3 } /> : (
                    /* translators: %s: post type name (posts) */
                    <p className="m-0 text-[14px] text-fe-muted">{ sprintf( __( 'No %s yet.', 'wp-user-frontend' ), stat.label.toLowerCase() ) }</p>
                ) ) }
                { items.length > 0 && (
                    <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-x-6 gap-y-4 m-0 p-0 list-none">
                        { items.map( ( post ) => {
                            const url = post.permalink || post.preview_url || post.edit_url;
                            const title = post.title || __( '(no title)', 'wp-user-frontend' );

                            return (
                                <li key={ post.id } className="flex items-center gap-3 m-0 min-w-0">
                                    { post.thumbnail ? (
                                        <img src={ post.thumbnail } alt="" loading="lazy" className="size-14 shrink-0 rounded-fe object-cover bg-fe-soft" />
                                    ) : (
                                        <span className="inline-flex items-center justify-center size-14 shrink-0 rounded-fe bg-fe-soft text-fe-muted" aria-hidden="true"><FileText size={ 20 } /></span>
                                    ) }
                                    <div className="flex flex-col gap-1 min-w-0">
                                        { url ? (
                                            <a href={ url } className="text-[14px] font-medium leading-[1.4] text-fe-text no-underline hover:underline line-clamp-2">{ title }</a>
                                        ) : (
                                            <span className="text-[14px] font-medium leading-[1.4] text-fe-text line-clamp-2">{ title }</span>
                                        ) }
                                        <span className="text-[12px] text-fe-muted">{ [ 'publish' !== post.status && post.status_label, post.date_label ].filter( Boolean ).join( ' · ' ) }</span>
                                    </div>
                                </li>
                            );
                        } ) }
                    </ul>
                ) }
            </div>
        </Card>
    );
}

/**
 * "Good morning" / "Good afternoon" / "Good evening" by the visitor's clock.
 *
 * @return {string} Greeting
 */
const greeting = () => {
    const hour = new Date().getHours();

    if ( hour < 12 ) {
        return __( 'Good morning', 'wp-user-frontend' );
    }

    return hour < 18 ? __( 'Good afternoon', 'wp-user-frontend' ) : __( 'Good evening', 'wp-user-frontend' );
};

export default function Overview( { profile, stats, sections, go } ) {
    const subscription = stats.find( ( stat ) => 'subscription' === stat.kind );
    const billing = stats.find( ( stat ) => 'billing' === stat.kind );
    // The plan has its own card below, so the strip holds the post counts (and other plugins' stats).
    const strip = stats.filter( ( stat ) => 'billing' !== stat.kind && 'subscription' !== stat.kind );
    // A bank checkout lands here (`?action=wpuf_bank_success`) when the site has no "Order Received" page: confirm the order.
    const [ orderNotice, setOrderNotice ] = useState( () => 'wpuf_bank_success' === new URLSearchParams( window.location.search ).get( 'action' ) );

    const statIcon = ( stat ) => {
        if ( 'subscription' === stat.kind ) {
            return <BadgeDollarSign size={ 20 } />;
        }

        if ( 'posts' === stat.kind ) {
            return <Files size={ 20 } />;
        }

        const Icon = icons.iconByName( stat.icon );

        return <Icon size={ 20 } />;
    };

    const sub = ( stat ) => {
        if ( 'posts' === stat.kind && stat.detail ) {
            const pending = Number( stat.detail.pending || 0 );
            const draft = Number( stat.detail.draft || 0 );
            const parts = [];

            if ( pending ) {
                /* translators: %d: number of posts */
                parts.push( sprintf( __( '%d pending', 'wp-user-frontend' ), pending ) );
            }

            if ( draft ) {
                /* translators: %d: number of posts */
                parts.push( sprintf( __( '%d draft', 'wp-user-frontend' ), draft ) );
            }

            return parts.join( ', ' );
        }

        if ( 'subscription' === stat.kind && stat.detail?.dates?.length ) {
            /* translators: 1: date label (Next payment, Expires), 2: date */
            return sprintf( __( '%1$s: %2$s', 'wp-user-frontend' ), stat.detail.dates[ 0 ].label, stat.detail.dates[ 0 ].value );
        }

        if ( 'subscription' === stat.kind && stat.detail?.expire ) {
            /* translators: %s: date */
            return sprintf( __( 'until %s', 'wp-user-frontend' ), stat.detail.expire_label || stat.detail.expire );
        }

        return stat.sub || '';
    };

    const since = profile.member_since || '';
    const has = ( slug ) => sections.some( ( section ) => section.slug === slug );
    // Recent posts of each post type the user has posted to (the stats strip's post types).
    const postTypes = stats.filter( ( stat ) => 'posts' === stat.kind && Number( stat.value ) > 0 && has( stat.section ) );

    return (
        <div className="wpuf-overview flex flex-col gap-6">
            { orderNotice && (
                <Notice kind="success" onClose={ () => setOrderNotice( false ) }>
                    { __( 'Hi, we have received your order. We will validate the order and will take necessary steps to move forward.', 'wp-user-frontend' ) }
                </Notice>
            ) }
            { /* The classic dashboard's greeting, in a hero card like the admin dashboard's. */ }
            <section className="wpuf-overview__greeting relative overflow-hidden m-0 py-7 px-8 rounded-fe-lg bg-fe-primary [background-image:radial-gradient(circle_at_100%_0%,rgba(255,255,255,0.16),transparent_45%),radial-gradient(rgba(255,255,255,0.08)_1px,transparent_1px)] [background-size:auto,14px_14px] text-fe-primary-text shadow-fe">
                <p className="wpuf-overview__greeting-hello m-0 text-inherit text-[14px] opacity-80">{ __( 'Hello!', 'wp-user-frontend' ) }</p>
                <h2 className="wpuf-overview__greeting-title mt-1 mx-0 mb-0 p-0 text-inherit text-[22px] font-normal leading-[1.35] [&_strong]:text-inherit [&_strong]:font-bold">
                    { greeting() }, <strong>{ profile.first_name || profile.display_name }</strong>
                </h2>
                { profile.logout_url && (
                    <p className="wpuf-overview__greeting-sub mt-1.5 mx-0 mb-0 text-inherit opacity-80 [&_a]:text-inherit [&_a]:font-semibold [&_a]:underline [&_a:hover]:text-inherit [&_a:hover]:font-semibold [&_a:hover]:underline [&_a:focus]:text-inherit [&_a:focus]:font-semibold [&_a:focus]:underline">
                        { /* translators: %s: display name */ }
                        { sprintf( __( 'not %s?', 'wp-user-frontend' ), profile.display_name ) }{ ' ' }
                        <a href={ profile.logout_url }>{ __( 'Log out', 'wp-user-frontend' ) }</a>
                    </p>
                ) }
            </section>
            { strip.length > 0 && (
                <div className="wpuf-overview__stats grid gap-4 grid-cols-[repeat(auto-fit,minmax(200px,1fr))]">
                    { strip.map( ( stat, index ) => (
                        <StatCard
                            key={ stat.id }
                            icon={ statIcon( stat ) }
                            label={ stat.label }
                            value={ Array.isArray( stat.value ) ? stat.value.length : stat.value }
                            sub={ sub( stat ) }
                            tone={ TONES[ index % TONES.length ] }
                            onClick={ stat.section && has( stat.section ) ? () => go( stat.section ) : undefined }
                        />
                    ) ) }
                </div>
            ) }

            <ProfileCard profile={ profile } since={ since } address={ billing && Array.isArray( billing.value ) ? billing.value.join( ', ' ) : '' } onEdit={ has( 'edit-profile' ) ? () => go( 'edit-profile' ) : null } />

            { subscription && <SubscriptionSummary stat={ subscription } onShow={ has( 'subscription' ) ? () => go( 'subscription' ) : null } /> }

            { postTypes.length > 0 && <RecentPosts types={ postTypes } go={ go } /> }

            { /* Nothing posted yet: one empty card with the way to post. */ }
            { ! postTypes.length && (
                <EmptyState
                    icon={ Files }
                    title={ __( 'No posts yet', 'wp-user-frontend' ) }
                    description={ __( 'Posts you submit show up here.', 'wp-user-frontend' ) }
                    actions={ has( 'submit-post' ) && (
                        <Button onClick={ () => go( 'submit-post' ) }>
                            <SquarePen size={ 16 } aria-hidden="true" />
                            { __( 'Submit Post', 'wp-user-frontend' ) }
                        </Button>
                    ) }
                    className="wpuf-card wpuf-overview__recent is-empty"
                />
            ) }

            { postTypes.length > 0 && has( 'submit-post' ) && (
                <div>
                    <Button onClick={ () => go( 'submit-post' ) }>
                        <SquarePen size={ 16 } aria-hidden="true" />
                        { __( 'Submit Post', 'wp-user-frontend' ) }
                    </Button>
                </div>
            ) }
        </div>
    );
}
