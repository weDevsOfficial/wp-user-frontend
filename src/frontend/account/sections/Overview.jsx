/**
 * The Overview (the old Dashboard section) in the FlyHR shape: the stats
 * strip, an Account card of the user's facts, the subscription and billing
 * cards when the site has them, and the quick links paragraph kept for the
 * `wpuf_my_account_tab_links` consumers.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Card, DetailList, Notice, StatCard, icons } from '@wpuf/frontend-kit';

const { Activity, AtSign, BadgeCheck, BadgeDollarSign, CalendarClock, CalendarDays, ClipboardList, Files, Globe, Mail, MapPin, NotebookText, Receipt, UserRound } = icons;

const TONES = [ 'gray', 'green', 'violet', 'amber', 'blue' ];

/**
 * The Subscription card's rows: the Subscription section's facts (status,
 * price, next payment or expiry, what is left).
 *
 * @param {string} pack   Pack title
 * @param {Object} detail Account_Service::subscription_stat() detail
 *
 * @return {Object[]} DetailList items
 */
const subscriptionItems = ( pack, detail ) => {
    const states = {
        active: __( 'Active', 'wp-user-frontend' ),
        expired: __( 'Expired', 'wp-user-frontend' ),
        pending: __( 'Payment pending', 'wp-user-frontend' ),
    };
    const dates = Array.isArray( detail.dates ) && detail.dates.length
        ? detail.dates
        : [ { label: __( 'Expires', 'wp-user-frontend' ), value: detail.expire_label || detail.expire } ];
    const left = ( detail.limits || [] ).map( ( limit ) => `${ limit.value } ${ limit.label }` ).join( ', ' );

    return [
        { label: __( 'Pack', 'wp-user-frontend' ), value: pack, icon: <BadgeDollarSign size={ 14 } /> },
        { label: __( 'Status', 'wp-user-frontend' ), value: states[ detail.state ] || detail.status, icon: <Activity size={ 14 } /> },
        { label: __( 'Price', 'wp-user-frontend' ), value: [ detail.price, detail.cycle ].filter( Boolean ).join( ' ' ), icon: <Receipt size={ 14 } /> },
        ...dates.map( ( date ) => ( { label: date.label, value: date.value, icon: <CalendarClock size={ 14 } /> } ) ),
        { label: __( 'What is left', 'wp-user-frontend' ), value: left, icon: <ClipboardList size={ 14 } /> },
    ];
};

export default function Overview( { profile, stats, sections, quickLinks, go, pageUrl } ) {
    const subscription = stats.find( ( stat ) => 'subscription' === stat.kind );
    const billing = stats.find( ( stat ) => 'billing' === stat.kind );
    const strip = stats.filter( ( stat ) => 'billing' !== stat.kind );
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
    // The classic quick links (after `wpuf_my_account_tab_links`), else the sections.
    const links = Array.isArray( quickLinks ) ? quickLinks : sections.filter( ( section ) => 'dashboard' !== section.slug );

    return (
        <div className="wpuf-overview flex flex-col gap-6">
            { orderNotice && (
                <Notice kind="success" onClose={ () => setOrderNotice( false ) }>
                    { __( 'Hi, we have received your order. We will validate the order and will take necessary steps to move forward.', 'wp-user-frontend' ) }
                </Notice>
            ) }
            { /* The classic dashboard's greeting, in a hero card like the admin dashboard's. */ }
            <section className="wpuf-overview__greeting relative overflow-hidden m-0 py-7 px-8 rounded-fe-lg bg-fe-primary [background-image:radial-gradient(circle_at_100%_0%,rgba(255,255,255,0.16),transparent_45%),radial-gradient(rgba(255,255,255,0.08)_1px,transparent_1px)] [background-size:auto,14px_14px] text-fe-primary-text shadow-fe">
                <h2 className="wpuf-overview__greeting-title m-0 p-0 text-inherit text-[22px] font-normal leading-[1.35] [&_strong]:text-inherit [&_strong]:font-bold">
                    { __( 'Hello', 'wp-user-frontend' ) } <strong>{ profile.display_name }</strong>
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
                            onClick={ stat.section && sections.some( ( section ) => section.slug === stat.section ) ? () => go( stat.section ) : undefined }
                        />
                    ) ) }
                </div>
            ) }

            <Card title={ __( 'Account', 'wp-user-frontend' ) }>
                <DetailList
                    columns={ 3 }
                    items={ [
                        { label: __( 'Name', 'wp-user-frontend' ), value: [ profile.first_name, profile.last_name ].filter( Boolean ).join( ' ' ) || profile.display_name, icon: <UserRound size={ 14 } /> },
                        { label: __( 'Username', 'wp-user-frontend' ), value: profile.username, icon: <AtSign size={ 14 } /> },
                        { label: __( 'Email', 'wp-user-frontend' ), value: profile.email, icon: <Mail size={ 14 } /> },
                        { label: __( 'Role', 'wp-user-frontend' ), value: profile.role_label, icon: <BadgeCheck size={ 14 } /> },
                        { label: __( 'Member since', 'wp-user-frontend' ), value: since, icon: <CalendarDays size={ 14 } /> },
                        { label: __( 'Website', 'wp-user-frontend' ), value: profile.website, icon: <Globe size={ 14 } /> },
                        { label: __( 'Bio', 'wp-user-frontend' ), value: profile.bio, icon: <NotebookText size={ 14 } /> },
                    ] }
                />
            </Card>

            { subscription && (
                <Card
                    title={ __( 'Subscription', 'wp-user-frontend' ) }
                    actions={ sections.some( ( section ) => 'subscription' === section.slug ) && (
                        <Button variant="secondary" size="sm" onClick={ () => go( 'subscription' ) }>{ __( 'Manage', 'wp-user-frontend' ) }</Button>
                    ) }
                >
                    <DetailList columns={ 3 } items={ subscriptionItems( subscription.value, subscription.detail || {} ) } />
                </Card>
            ) }

            { billing && Array.isArray( billing.value ) && billing.value.length > 0 && (
                <Card title={ __( 'Billing Address', 'wp-user-frontend' ) }>
                    <DetailList columns={ 1 } items={ [ { label: __( 'Address', 'wp-user-frontend' ), value: billing.value.join( ', ' ), icon: <MapPin size={ 14 } /> } ] } />
                </Card>
            ) }

            { links.length > 0 && (
                <p className="wpuf-overview__links m-0 text-fe-muted [&_a]:text-fe-text [&_a]:underline">
                    { __( 'Quick links:', 'wp-user-frontend' ) }{ ' ' }
                    { links.map( ( section, index ) => (
                        <span key={ section.slug }>
                            <a
                                href={ section.url || pageUrl }
                                onClick={ ( event ) => {
                                    // A link to a section of this page switches in place; any other link loads.
                                    if ( sections.some( ( item ) => item.slug === section.slug ) ) {
                                        event.preventDefault();
                                        go( section.slug );
                                    }
                                } }
                            >
                                { section.label }
                            </a>
                            { index < links.length - 1 ? ', ' : '' }
                        </span>
                    ) ) }
                </p>
            ) }
        </div>
    );
}
