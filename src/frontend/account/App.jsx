/**
 * The account shell in the FlyHR profile layout (frontend-react-architecture.md
 * 2.1, 5.4): profile header card, left rail, content by `?section=` (the URL
 * stays the contract; rail links are real links intercepted with
 * pushState through router.js; state in the `wpuf/account` store). Sections: native (overview, posts, edit profile, change
 * password) or the PHP output of their hook (everything else).
 *
 * @since WPUF_SINCE
 */
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { applyFilters, doAction } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { Avatar, AvatarPhoto, Button, CoverPhotoActions, EmptyState, Notice, Pill, ProfileHero, RailItem, ServerHtml, SkeletonLines, api, icons, loadAssets } from '@wpuf/frontend-kit';
import { listen, pageOf, urlFor } from './router';
import Overview, { addressLines } from './sections/Overview';
import Posts from './sections/Posts';
import { ChangePassword, EditProfile } from './sections/Profile';
import Subscription from './sections/Subscription';
import { store } from './store';

const { CalendarDays, ChevronDown, Files, Globe, LogOut, Mail, MapPin, iconByName } = icons;

// PHP sections shown in the Change Password look (header + card).
const CARD_SECTIONS = {
    'edit-profile': {
        title: __( 'Account details', 'wp-user-frontend' ),
        lead: __( 'Update your personal information here.', 'wp-user-frontend' ),
    },
    'billing-address': {
        title: __( 'Billing Address', 'wp-user-frontend' ),
        lead: __( 'The address used on your invoices and payment receipts.', 'wp-user-frontend' ),
    },
};

// WPUF's own server-rendered sections (they bring their own look); any other
// section comes from another plugin and gets the standard frame.
const OWN_SECTIONS = [ 'dashboard', 'subscription', 'edit-profile', 'change-password', 'billing-address', 'submit-post', 'invoices', 'message' ];

/**
 * A saved billing address as a card; "Edit billing address" opens the form
 * (kept mounted, so its scripts and the unsaved-changes guard keep working).
 *
 * @param {Object}   props
 * @param {string[]} props.lines Address parts (Account_Service billing stat)
 * @param {Object}   props.form  The address form section
 */
function AddressSection( { lines, form } ) {
    const [ editing, setEditing ] = useState( false );
    // The form posts and reloads the page; the server's "updated" message lands in the
    // closed form, so the card repeats it (only when the server printed it).
    const [ saved, setSaved ] = useState( false );
    const card = useRef( null );

    useEffect( () => {
        const section = card.current;

        if ( ! section ) {
            return;
        }

        const look = () => section.querySelector( '.wpuf-bg-green-50' ) && setSaved( true );
        const watch = window.MutationObserver ? new window.MutationObserver( look ) : null;

        look();
        watch?.observe( section, { childList: true, subtree: true } );

        return () => watch?.disconnect();
    }, [] );

    return (
        <>
            { saved && <Notice kind="success" onClose={ () => setSaved( false ) }>{ __( 'Billing address is updated.', 'wp-user-frontend' ) }</Notice> }
            { ! editing && (
                <section className="wpuf-card wpuf-address-card flex flex-wrap items-start justify-between gap-4 p-6">
                    <div className="flex items-start gap-4 min-w-0">
                        <span className="inline-flex items-center justify-center size-10 shrink-0 rounded-fe bg-fe-soft text-fe-text" aria-hidden="true"><MapPin size={ 20 } /></span>
                        <address className="m-0 not-italic text-[14px] leading-[1.7] text-fe-text wrap-anywhere">
                            { lines.map( ( line, index ) => <span key={ index } className="block">{ line }</span> ) }
                        </address>
                    </div>
                    <Button size="sm" variant="secondary" onClick={ () => setEditing( true ) }>{ __( 'Edit billing address', 'wp-user-frontend' ) }</Button>
                </section>
            ) }
            <section ref={ card } className="wpuf-card wpuf-account-form-card" hidden={ ! editing }>
                <div className="wpuf-card__body">{ form }</div>
            </section>
        </>
    );
}

function HtmlSection( { slug, initial, search } ) {
    const preloaded = initial && initial.slug === slug ? initial.html : null;
    const [ state, setState ] = useState( { html: preloaded || '', loading: null === preloaded, error: '' } );
    const pagenum = pageOf( search );

    useEffect( () => {
        let cancelled = false;

        // Rendered with the page (Frontend_Account::mount_account()).
        if ( null !== preloaded ) {
            return undefined;
        }

        setState( { html: '', loading: true, error: '' } );
        api.getSection( slug, pagenum )
            // The section's scripts and sheets first, then its markup (SPA: no page load).
            .then( ( data ) => loadAssets( data.assets ).then( () => data ) )
            .then( ( data ) => ! cancelled && setState( { html: data.html, loading: false, error: '' } ) )
            .catch( ( e ) => ! cancelled && setState( { html: '', loading: false, error: e.message } ) );

        return () => {
            cancelled = true;
        };
    }, [ slug, pagenum, preloaded ] );

    if ( state.loading ) {
        return <div className="wpuf-card"><SkeletonLines lines={ 6 } /></div>;
    }

    if ( state.error ) {
        return <Notice kind="error">{ state.error }</Notice>;
    }

    return <ServerHtml html={ state.html } slug={ slug } className="wpuf-account-html min-w-0" />;
}

/**
 * @param {Object}      props
 * @param {Object}      props.data Boot data, after `wpuf.frontend.account.boot` (index.jsx).
 * @param {HTMLElement} props.root Mount root.
 */
export default function App( { data, root } ) {
    const { settings, nonces } = data;
    const sections = useMemo( () => applyFilters( 'wpuf.frontend.account.sections', data.sections || [] ), [ data.sections ] );
    // The query string: a PHP section reloads when it changes (its pagination).
    const { current, search, stats, person } = useSelect( ( select ) => ( {
        current: select( store ).getSection( settings.default_tab ),
        search: select( store ).getSearch(),
        stats: select( store ).getStats(),
        person: select( store ).getProfile(),
    } ), [ settings.default_tab ] );
    const { navigate, popLocation, setDirty, refreshAccount, setProfile } = useDispatch( store );
    const [ menuOpen, setMenuOpen ] = useState( false );
    // The section the server rendered with the page belongs to the first visit
    // of the first URL only: once the user moved on, coming back loads it fresh
    // (saved data, current nonces).
    const [ firstSearch ] = useState( search );
    const preloaded = useRef( data.section_html );

    useEffect( () => {
        if ( search !== firstSearch ) {
            preloaded.current = null;
        }
    }, [ search, firstSearch ] );

    const known = sections.some( ( section ) => section.slug === current );
    const fallback = sections.some( ( item ) => item.slug === settings.default_tab ) ? settings.default_tab : ( sections[ 0 ] || {} ).slug;
    const active = known ? current : fallback;
    const section = sections.find( ( item ) => item.slug === active ) || sections[ 0 ];
    // Post type sections other than Posts (the "Posts on the account page" setting).
    const customTypes = useMemo( () => sections.filter( ( item ) => 'posts' === item.kind && item.post_type && 'post' !== item.post_type ), [ sections ] );
    const [ typesOpen, setTypesOpen ] = useState( () => customTypes.some( ( item ) => item.slug === active ) );

    // Opening a custom post type from elsewhere ("All Downloads") opens its group.
    useEffect( () => {
        if ( customTypes.some( ( item ) => item.slug === active ) ) {
            setTypesOpen( true );
        }
    }, [ active, customTypes ] );

    // Unsaved input in the open section asks first (navigate resolves false on Stay).
    const go = useCallback( ( slug, extra = {} ) => navigate( urlFor( settings.page_url, slug, extra ) ).then( ( went ) => {
        if ( went ) {
            setMenuOpen( false );
            root.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
        }
    } ), [ settings.page_url, root, navigate ] );

    useEffect( () => listen( () => popLocation() ), [ popLocation ] );

    // Unsaved input of the open section: a post / profile form (PostForm sends
    // `wpuf:form:dirty`) or the billing address form, until it is submitted.
    useEffect( () => {
        const onForm = ( event ) => setDirty( !! ( event.detail && event.detail.dirty ) );
        const billingForm = ( event ) => event.target.closest && event.target.closest( '.wpuf-account-form-section--billing-address form' );
        const onEdit = ( event ) => billingForm( event ) && setDirty( true );
        const onSubmit = ( event ) => billingForm( event ) && setDirty( false );

        root.addEventListener( 'wpuf:form:dirty', onForm );
        root.addEventListener( 'input', onEdit );
        root.addEventListener( 'change', onEdit );
        root.addEventListener( 'submit', onSubmit );

        return () => {
            root.removeEventListener( 'wpuf:form:dirty', onForm );
            root.removeEventListener( 'input', onEdit );
            root.removeEventListener( 'change', onEdit );
            root.removeEventListener( 'submit', onSubmit );
        };
    }, [ root, setDirty ] );

    // A new section starts clean.
    useEffect( () => {
        setDirty( false );
    }, [ active, setDirty ] );

    useEffect( () => {
        doAction( 'wpuf.frontend.account.section', active, root );
    }, [ active, root ] );

    // Back on the dashboard after another section (billing address, subscription,
    // a post deleted): its cards show fresh facts, not the ones from page load.
    const [ seen, setSeen ] = useState( active );

    useEffect( () => {
        if ( active !== seen ) {
            setSeen( active );

            if ( 'dashboard' === active ) {
                refreshAccount();
            }
        }
    }, [ active, seen, refreshAccount ] );

    // Links inside a PHP section to an account section or page (pagination)
    // stay in the app instead of loading the page again.
    const onContentClick = useCallback( ( event ) => {
        const link = event.target.closest && event.target.closest( '.wpuf-account-html a[href]' );

        if ( ! link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || 0 !== event.button || ( link.target && '_self' !== link.target ) || link.hasAttribute( 'download' ) ) {
            return;
        }

        const url = new URL( link.href, window.location.href );
        const page = new URL( settings.page_url, window.location.origin );
        const slug = url.searchParams.get( 'section' );

        // A link that does something (`action=del`, `action=edit` of the classic
        // posts table) is a real request, not a section switch.
        if ( url.origin !== page.origin || url.pathname !== page.pathname || ! slug || url.searchParams.get( 'action' ) || ! sections.some( ( item ) => item.slug === slug ) ) {
            return;
        }

        event.preventDefault();
        go( slug, { pagenum: url.searchParams.get( 'pagenum' ) } );
    }, [ settings.page_url, sections, go ] );

    const since = person.member_since || '';

    let body;

    /**
     * A React component for a section (add-ons: e.g. Pro's Invoices), or null
     * for the built-in render (the PHP section for add-on sections).
     *
     * @param {Function|null} component Component
     * @param {Object}        section   The section (slug, label, kind)
     */
    const Custom = section ? applyFilters( 'wpuf.frontend.account.section.component', null, section ) : null;

    if ( ! section ) {
        body = <EmptyState className="wpuf-card" title={ __( 'There is nothing to show on this page yet.', 'wp-user-frontend' ) } />;
    } else if ( 'dashboard' === section.slug && 'native' === section.kind ) {
        body = <Overview profile={ person } stats={ stats } sections={ sections } go={ go } />;
    } else if ( 'posts' === section.kind ) {
        body = <Posts type={ section.post_type } label={ section.label } pageUrl={ settings.page_url } />;
    } else if ( 'edit-profile' === section.slug && 'native' === section.kind ) {
        body = <EditProfile profile={ person } nonce={ nonces.profile } onSaved={ ( fresh ) => { setProfile( fresh ); refreshAccount(); } } />;
    } else if ( 'change-password' === section.slug && 'native' === section.kind ) {
        body = <ChangePassword nonce={ nonces.password } />;
    } else if ( 'subscription' === section.kind ) {
        body = <Subscription />;
    } else if ( Custom ) {
        body = <Custom section={ section } pageUrl={ settings.page_url } search={ search } go={ go } />;
    } else {
        const html = <HtmlSection key={ search } slug={ section.slug } search={ search } initial={ search === firstSearch ? preloaded.current : null } />;
        const card = CARD_SECTIONS[ section.slug ];

        // Edit Profile (a profile form) and Billing Address in the Change Password look:
        // section header, one card, the form's fields in the kit style (account.css).
        const billingStat = 'billing-address' === section.slug ? stats.find( ( stat ) => 'billing' === stat.kind ) : null;
        const saved = addressLines( billingStat );

        body = card ? (
            <div className={ `wpuf-account-form-section wpuf-account-form-section--${ section.slug } flex flex-col gap-6` }>
                <header className="wpuf-section-head">
                    <h2 className="wpuf-section-head__title">{ card.title }</h2>
                    <p className="wpuf-section-head__lead">{ card.lead }</p>
                </header>
                { Array.isArray( saved ) && saved.length > 0 ? (
                    <AddressSection key={ search } lines={ saved } form={ html } />
                ) : (
                    <section className="wpuf-card wpuf-account-form-card">
                        <div className="wpuf-card__body">{ html }</div>
                    </section>
                ) }
            </div>
        ) : html;

        // Another plugin's section (`wpuf_account_sections` + `wpuf_account_content_{slug}`):
        // its markup as printed, in the section header and card every section uses.
        if ( ! card && ! section.post_type && ! OWN_SECTIONS.includes( section.slug ) ) {
            body = (
                <div className={ `wpuf-account-form-section wpuf-account-custom-section wpuf-account-custom-section--${ section.slug } flex flex-col gap-6` }>
                    <header className="wpuf-section-head">
                        <h2 className="wpuf-section-head__title">{ section.label }</h2>
                    </header>
                    <section className="wpuf-card wpuf-account-form-card">
                        <div className="wpuf-card__body">{ html }</div>
                    </section>
                </div>
            );
        }
    }

    return (
        <div className="wpuf-account-container wpuf-account-shell [--wpuf-fe-radius:8px] [--wpuf-fe-radius-lg:12px] [--wpuf-fe-radius-xl:16px] [--wpuf-fe-cover:linear-gradient(120deg,var(--wpuf-fe-primary)_0%,#374151_55%,#6b7280_100%)] flex flex-col w-full m-0 p-0 bg-fe-surface border border-fe-border rounded-fe-xl shadow-fe overflow-hidden">
            <ProfileHero
                person={ person }
                coverActions={ <CoverPhotoActions person={ person } onChange={ setProfile } /> }
                avatar={
                    <AvatarPhoto person={ person } onChange={ setProfile }>
                        <Avatar url={ person.avatar?.url } initials={ person.avatar?.initials } alt={ person.display_name } size={ 96 } className="wpuf-profile-avatar" />
                    </AvatarPhoto>
                }
                meta={
                    <>
                        { since && (
                            <span className="wpuf-meta-pill">
                                <CalendarDays size={ 14 } aria-hidden="true" />
                                { /* translators: %s: date */ }
                                { sprintf( __( 'Member since %s', 'wp-user-frontend' ), since ) }
                            </span>
                        ) }
                        { person.email && (
                            <span className="wpuf-meta-pill">
                                <Mail size={ 14 } aria-hidden="true" /> { person.email }
                            </span>
                        ) }
                        { person.website && (
                            <a className="wpuf-meta-pill" href={ person.website } target="_blank" rel="noopener noreferrer"><Globe size={ 14 } aria-hidden="true" /> { person.website.replace( /^https?:\/\//, '' ) }</a>
                        ) }
                    </>
                }
                actions={
                    <>
                        { person.role_label && <Pill tone="green" className="wpuf-profile-role">{ person.role_label }</Pill> }
                        { /* Edit Profile lives in the menu only (#1948: one Edit Profile). */ }
                    </>
                }
            />

            <div className="wpuf-account-body flex flex-col items-stretch @min-[760px]/wpuf-account:flex-row">
                <aside className="wpuf-account-sidebar">
                    <button type="button" className="wpuf-account-menu-toggle [display:none] @max-[760px]/wpuf-account:flex @max-[760px]/wpuf-account:items-center @max-[760px]/wpuf-account:justify-between @max-[760px]/wpuf-account:w-full @max-[760px]/wpuf-account:min-h-11 @max-[760px]/wpuf-account:py-2.5 @max-[760px]/wpuf-account:px-3.5 @max-[760px]/wpuf-account:border @max-[760px]/wpuf-account:border-fe-border @max-[760px]/wpuf-account:rounded-fe-lg @max-[760px]/wpuf-account:bg-fe-surface @max-[760px]/wpuf-account:text-fe-text @max-[760px]/wpuf-account:[font-family:inherit] @max-[760px]/wpuf-account:[font-size:inherit] @max-[760px]/wpuf-account:leading-[inherit] @max-[760px]/wpuf-account:[font-style:inherit] @max-[760px]/wpuf-account:font-semibold @max-[760px]/wpuf-account:cursor-pointer" aria-expanded={ menuOpen } onClick={ () => setMenuOpen( ( open ) => ! open ) }>
                        { section ? section.label : __( 'Menu', 'wp-user-frontend' ) }
                        <icons.ChevronDown size={ 16 } aria-hidden="true" />
                    </button>
                    <nav className={ 'wpuf-account-nav' + ( menuOpen ? ' is-open' : '' ) } aria-label={ __( 'Account sections', 'wp-user-frontend' ) }>
                        <ul>
                            { sections.map( ( item ) => {
                                // Two or more custom post types: one collapsible group, last in the rail.
                                if ( customTypes.length > 1 && customTypes.includes( item ) ) {
                                    return null;
                                }

                                const Icon = iconByName( item.icon );

                                return (
                                    <RailItem
                                        key={ item.slug }
                                        icon={ <Icon size={ 16 } /> }
                                        label={ item.label }
                                        href={ item.url || urlFor( settings.page_url, item.slug ) }
                                        active={ item.slug === active }
                                        onSelect={ () => go( item.slug ) }
                                    />
                                );
                            } ) }
                            { customTypes.length > 1 && (
                                <li key="wpuf-cpt-group" className="wpuf-account-nav-group">
                                    <button
                                        type="button"
                                        className="wpuf-account-nav-item w-full border-0 bg-transparent text-start [font:inherit] cursor-pointer hover:bg-fe-hover hover:text-fe-text focus-visible:outline-none focus-visible:shadow-fe-focus"
                                        aria-expanded={ typesOpen }
                                        onClick={ () => setTypesOpen( ( open ) => ! open ) }
                                    >
                                        <span className="wpuf-account-nav-item__icon inline-flex flex-none" aria-hidden="true"><Files size={ 16 } /></span>
                                        <span className="wpuf-account-nav-item__label flex-1 min-w-0">{ __( 'Custom Post Types', 'wp-user-frontend' ) }</span>
                                        <ChevronDown size={ 16 } aria-hidden="true" className={ 'flex-none transition-transform ' + ( typesOpen ? 'rotate-180' : '' ) } />
                                    </button>
                                    { typesOpen && (
                                        <ul className="ms-5! ps-2! border-s border-fe-border">
                                            { customTypes.map( ( type ) => (
                                                <RailItem
                                                    key={ type.slug }
                                                    label={ type.label }
                                                    href={ type.url || urlFor( settings.page_url, type.slug ) }
                                                    active={ type.slug === active }
                                                    onSelect={ () => go( type.slug ) }
                                                />
                                            ) ) }
                                        </ul>
                                    ) }
                                </li>
                            ) }
                        </ul>
                    </nav>
                    { /* `.wpuf-logout-section`: the classic wrapper (Elementor account widget styles it). */ }
                    <div className="wpuf-logout-section">
                        <a className="wpuf-logout-link" href={ person.logout_url }>
                            <LogOut size={ 16 } aria-hidden="true" />
                            { __( 'Log out', 'wp-user-frontend' ) }
                        </a>
                    </div>
                </aside>

                { /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- delegates real link clicks */ }
                <div className="wpuf-account-content wpuf-page-enter" key={ active } onClick={ onContentClick }>
                    { body }
                </div>
            </div>
        </div>
    );
}
