/**
 * Shell of the single React admin app (task 5d): one admin page, one mount,
 * hash routes, like FlyHR. Moving between the React screens does not reload
 * the page.
 *
 * Screens register a mount API (`window.wpuf.app.registerScreen()`, or the
 * `window.wpufAdminScreens` queue when they load first). The shell mounts the
 * active route's screen into its old container id, after setting the
 * screen's window globals and `window.wpufAdmin` boot data, and unmounts it on
 * the next route. Routes of screens that are not in the app (`mode: 'page'`)
 * open their own page.
 *
 * @since WPUF_SINCE
 */
import { doAction } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { startWaiting } from '@wpuf/api';

import renderNotFound from './not-found';
import renderStateCard from './state-card';
import setTitle from './title';
import opens from './top-line';

const boot = window.wpufAdmin || {};
const app = boot.app || { routes: [], globals: {}, pageUrl: window.location.href };
// Built-in screen `state`: a route that only shows a state card (its `state`
// key: icon, title, text, actions), e.g. a Pro page without a licence.
const screens = {
    // State cards (not found, licence required, module off) keep the footer's way to the classic UI.
    state: { mount: ( element, { route } ) => renderStateCard( element, {
        ...( route.state || {} ),
        switchUrl: boot.siteSwitchUrl && route.page ? `${ boot.siteSwitchUrl }${ boot.siteSwitchUrl.includes( '?' ) ? '&' : '?' }wpuf_ui_back=${ encodeURIComponent( route.page ) }` : '',
        switchLabel: 'classic' === boot.siteUi ? __( 'Try the new design', 'wp-user-frontend' ) : __( 'Switch to the classic screens', 'wp-user-frontend' ),
        logoUrl: boot.assetUrl ? boot.assetUrl + '/images/onboarding-logo.svg' : '',
    } ) },
};
const guards = new Set();
// Guards also asked when only the route's query changes (back / forward inside a screen).
const queryGuards = new Set();
const queryListeners = new Set();

let current = null; // { route, params, query, key, cleanup }
let skipNext = false;
// Position of the current history entry: every entry of the app carries its
// index in `history.state.wpufIndex`, so a refused move is undone by going
// back or forward instead of overwriting the entry the user moved to.
let index = 0;
// The next hash change was answered already (a guard let it through).
let passNext = false;
// A guard is asking (the unsaved changes dialog is open).
let asking = false;

/**
 * `/post-forms/:id/edit` -> { regex, keys }.
 *
 * @param {string} path Route path.
 *
 * @return {Object} Matcher.
 */
const compile = ( path ) => {
    const keys = [];
    const pattern = path.replace( /\/:([A-Za-z_]+)/g, ( match, key ) => {
        keys.push( key );

        return '/([^/]+)';
    } );

    return { regex: new RegExp( `^${ pattern }/?$` ), keys };
};

const routes = ( app.routes || [] ).map( ( route ) => ( { ...route, matcher: compile( route.path ) } ) );

/**
 * Current hash -> { path, query }.
 *
 * @return {Object} Location.
 */
const readHash = () => {
    const hash = window.location.hash.replace( /^#/, '' );
    const [ path, search = '' ] = hash.split( '?' );

    return { path: path || '', query: Object.fromEntries( new URLSearchParams( search ) ) };
};

const buildHash = ( path, query = {} ) => {
    const search = new URLSearchParams(
        Object.entries( query ).filter( ( [ , value ] ) => undefined !== value && null !== value && '' !== value )
    ).toString();

    return `#${ path }${ search ? `?${ search }` : '' }`;
};

/**
 * The route for a path.
 *
 * @param {string} path Path.
 *
 * @return {Object|null} { route, params }.
 */
const match = ( path ) => {
    for ( const route of routes ) {
        const found = route.matcher.regex.exec( path );

        if ( found ) {
            const params = {};

            try {
                route.matcher.keys.forEach( ( key, position ) => {
                    params[ key ] = decodeURIComponent( found[ position + 1 ] );
                } );
            } catch ( error ) {
                // A malformed escape (`%E0%A4%A`) is no route: the not-found card.
                return null;
            }

            return { route, params };
        }
    }

    return null;
};

/**
 * Old page URL of a page-mode route, `:name` filled, route query kept.
 *
 * @param {Object} route  Route.
 * @param {Object} params Path params.
 * @param {Object} query  Query.
 *
 * @return {string} URL.
 */
const pageUrl = ( route, params, query ) => {
    const url = new URL( route.page.replace( /:([A-Za-z_]+)/g, ( m, key ) => encodeURIComponent( params[ key ] || '' ) ), window.location.href );

    Object.entries( query ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );

    return url.toString();
};

/**
 * Light the WPUF submenu row of the route and keep WordPress's title suffix.
 *
 * @param {Object} route Route.
 */
const syncChrome = ( route ) => {
    const menu = document.getElementById( 'toplevel_page_wp-user-frontend' );

    if ( menu ) {
        menu.classList.add( 'wp-has-current-submenu', 'wp-menu-open' );
        menu.classList.remove( 'wp-not-current-submenu' );
        menu.querySelectorAll( '.wp-submenu li' ).forEach( ( item ) => {
            const link = item.querySelector( 'a' );
            const href = link ? link.getAttribute( 'href' ) || '' : '';
            const lit = href.endsWith( `#${ route.menuPath || route.path }` ) || href.endsWith( `page=${ route.menu }` );

            item.classList.toggle( 'current', lit );

            if ( link ) {
                link.classList.toggle( 'current', lit );

                if ( lit ) {
                    link.setAttribute( 'aria-current', 'page' );
                } else {
                    link.removeAttribute( 'aria-current' );
                }
            }
        } );
    }

    setTitle( route.title );
};

/**
 * Body classes, notices and stylesheets of the active route.
 *
 * @param {Object} route Route.
 */
const syncPage = ( route ) => {
    const body = document.body;

    [ ...body.classList ].filter( ( name ) => name.startsWith( 'wpuf-route-' ) ).forEach( ( name ) => body.classList.remove( name ) );
    body.classList.add( `wpuf-route-${ route.id }` );
    routes.forEach( ( other ) => ( other.bodyClasses || [] ).forEach( ( name ) => body.classList.remove( name ) ) );
    ( route.bodyClasses || [] ).forEach( ( name ) => body.classList.add( name ) );

    routeNotices = !! route.notices;
    syncNotices();
};

/**
 * The notices area shows only while it holds a notice that takes space: a
 * dismissed notice (WordPress removes it, other plugins hide it) must not
 * leave the area's top margin as a gap above the header.
 */
let routeNotices = false;
let noticesWatched = false;

const syncNotices = () => {
    const box = document.getElementById( 'wpuf-admin-app-notices' );

    if ( ! box ) {
        return;
    }

    let shown = false;

    if ( routeNotices && '' !== box.innerHTML.trim() ) {
        box.hidden = false;
        shown = [ ...box.children ].some( ( child ) => child.getBoundingClientRect().height > 0 );
    }

    box.hidden = ! shown;

    // The notices push the header down: the Plugin menu rail starts that much lower (MenuBar's MENU_CSS).
    const style = shown ? window.getComputedStyle( box ) : null;
    const height = shown ? box.getBoundingClientRect().height + parseFloat( style.marginTop ) + parseFloat( style.marginBottom ) : 0;
    document.body.style.setProperty( '--wpuf-notices-h', `${ Math.round( height ) }px` );

    if ( ! noticesWatched && window.MutationObserver ) {
        noticesWatched = true;
        new window.MutationObserver( syncNotices ).observe( box, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'style', 'class' ] } );

        // A narrower window wraps the notice text and makes the area taller.
        if ( window.ResizeObserver ) {
            new window.ResizeObserver( syncNotices ).observe( box );
        }
    }
};

/**
 * Another screen's scripts and sheets next to the current route's (the Modules
 * screen's settings dialog shows a settings section): loads them like a route
 * change, without switching the current group off.
 *
 * @param {string} group Screen group (`wpuf-settings`).
 *
 * @return {Promise<Function>} Switches the borrowed sheets off again.
 */
const borrowStyles = async ( group ) => {
    await loadScripts( group );

    const loads = [];
    const borrowed = [];

    document.querySelectorAll( 'template[data-wpuf-route-style]' ).forEach( ( placeholder ) => {
        if ( ! ( placeholder.dataset.screens || '' ).split( ' ' ).includes( group ) || document.getElementById( placeholder.dataset.id ) ) {
            return;
        }

        const link = document.createElement( 'link' );

        link.rel = 'stylesheet';
        link.id = placeholder.dataset.id;
        link.href = placeholder.dataset.href;
        link.media = placeholder.dataset.media || 'all';
        borrowed.push( link );
        loads.push( new Promise( ( resolve ) => {
            link.addEventListener( 'load', resolve, { once: true } );
            link.addEventListener( 'error', resolve, { once: true } );
        } ) );
        placeholder.after( link, ...[ ...placeholder.content.childNodes ].map( ( node ) => node.cloneNode( true ) ) );
    } );

    await Promise.all( loads );

    Object.entries( app.styles || {} ).forEach( ( [ handle, owners ] ) => {
        if ( ! owners.includes( group ) ) {
            return;
        }

        [ `${ handle }-css`, `${ handle }-rtl-css`, `${ handle }-inline-css` ].forEach( ( id ) => {
            const node = document.getElementById( id );

            if ( node && node.disabled ) {
                node.disabled = false;
                borrowed.push( node );
            }
        } );
    } );

    return () => borrowed.forEach( ( node ) => {
        node.disabled = true;
    } );
};

/**
 * Stylesheets of the active load group on, other groups' sheets off (each
 * screen's Tailwind base differs; a screen's list and builder are separate
 * groups). Held sheets arrive as placeholders and become links the first
 * time their group opens.
 *
 * @param {string} group Load group (route `group`).
 *
 * @return {Promise} Resolves when the group's new sheets have loaded.
 */
let wantedGroup = null;
let renderToken = 0;

const activateStyles = async ( group ) => {
    const loads = [];
    const added = [];

    document.querySelectorAll( 'template[data-wpuf-route-style]' ).forEach( ( placeholder ) => {
        const owners = ( placeholder.dataset.screens || '' ).split( ' ' );
        const existing = document.getElementById( placeholder.dataset.id );

        // A sheet preloaded for this switch (preloadStyles): switch it on below.
        if ( owners.includes( group ) && existing && existing.dataset.wpufPending ) {
            delete existing.dataset.wpufPending;
            added.push( existing );

            return;
        }

        if ( ! owners.includes( group ) || existing ) {
            return;
        }

        const link = document.createElement( 'link' );

        link.rel = 'stylesheet';
        link.id = placeholder.dataset.id;
        link.href = placeholder.dataset.href;
        // Not applied until every new sheet of the group has loaded (below):
        // one sheet alone (e.g. Pro's unscoped Tailwind 3 base before Free's
        // sheets) restyled the admin menu for a few frames.
        link.media = 'print';
        link.dataset.media = placeholder.dataset.media || 'all';
        added.push( link );
        loads.push( new Promise( ( resolve ) => {
            link.addEventListener( 'load', resolve, { once: true } );
            link.addEventListener( 'error', resolve, { once: true } );
        } ) );
        placeholder.after( link, ...[ ...placeholder.content.childNodes ].map( ( node ) => node.cloneNode( true ) ) );
    } );

    // The new group's sheets first, the old group's off after: switching the
    // old ones off before a lazy sheet arrived left the page (admin menu
    // included) unstyled for a moment on a fast click.
    await Promise.all( loads );

    if ( group !== wantedGroup ) {
        return false;
    }

    added.forEach( ( link ) => {
        link.media = link.dataset.media;
    } );

    Object.entries( app.styles || {} ).forEach( ( [ handle, owners ] ) => {
        const on = owners.includes( group );

        [ `${ handle }-css`, `${ handle }-rtl-css`, `${ handle }-inline-css` ].forEach( ( id ) => {
            const node = document.getElementById( id );

            // `disabled` switches a fetched sheet (link or inline style) off and on.
            if ( node ) {
                node.disabled = ! on;
            }
        } );
    } );

    sortGroupStyles( group );

    return true;
};

/**
 * Fetch a group's new stylesheets without applying them (media `print`), so a
 * route switch can wait for them while the old screen stays on screen and
 * usable; activateStyles() then switches them on.
 *
 * @param {string} group Load group.
 *
 * @return {Promise} Resolves once every new sheet has loaded (or failed).
 */
const preloadStyles = ( group ) => {
    const loads = [];

    document.querySelectorAll( 'template[data-wpuf-route-style]' ).forEach( ( placeholder ) => {
        if ( ! ( placeholder.dataset.screens || '' ).split( ' ' ).includes( group ) || document.getElementById( placeholder.dataset.id ) ) {
            return;
        }

        const link = document.createElement( 'link' );

        link.rel = 'stylesheet';
        link.id = placeholder.dataset.id;
        link.href = placeholder.dataset.href;
        link.media = 'print';
        link.dataset.media = placeholder.dataset.media || 'all';
        link.dataset.wpufPending = '1';
        loads.push( new Promise( ( resolve ) => {
            link.addEventListener( 'load', resolve, { once: true } );
            link.addEventListener( 'error', resolve, { once: true } );
        } ) );
        placeholder.after( link, ...[ ...placeholder.content.childNodes ].map( ( node ) => node.cloneNode( true ) ) );
    } );

    return Promise.all( loads );
};

/**
 * Run one held script tag: its translations, inline scripts and file, in order.
 *
 * @param {HTMLTemplateElement} placeholder Placeholder (AppPage::route_script_tag()).
 */
const runScripts = async ( placeholder ) => {
    for ( const held of placeholder.content.querySelectorAll( 'script' ) ) {
        const script = document.createElement( 'script' );

        [ ...held.attributes ].forEach( ( { name, value } ) => script.setAttribute( name, value ) );
        script.text = held.text;
        // WordPress's CSP plugins: a nonce is not readable as an attribute once it is in the page.
        script.nonce = held.nonce;

        const done = script.src ? new Promise( ( resolve, reject ) => {
            script.addEventListener( 'load', resolve, { once: true } );
            script.addEventListener( 'error', () => reject( new Error( `Could not load ${ script.src }` ) ), { once: true } );
        } ) : null;

        placeholder.before( script );
        await done;
    }

    placeholder.remove();
};

/**
 * Load a group's bundles the first time one of its routes opens. Files are
 * fetched side by side and run one after the other, in the order the page
 * would have printed them. One that fails stays held, so the next visit
 * tries again.
 *
 * @param {string} [group] Load group; all that are left without one.
 *
 * @return {Promise} Resolves when they have run (or failed).
 */
let scriptsDone = Promise.resolve();

const loadScripts = ( group ) => {
    const held = [ ...document.querySelectorAll( 'template[data-wpuf-route-script]' ) ]
        .filter( ( placeholder ) => ! group || placeholder.dataset.screens.split( ' ' ).includes( group ) );

    held.forEach( ( placeholder ) => placeholder.content.querySelectorAll( 'script[src]' ).forEach( ( { src } ) => {
        const link = document.createElement( 'link' );

        link.rel = 'preload';
        link.as = 'script';
        link.href = src;
        document.head.append( link );
    } ) );

    // One group after the other: a quick second click waits for the scripts both need.
    scriptsDone = scriptsDone.then( async () => {
        for ( const placeholder of held.filter( ( { isConnected } ) => isConnected ) ) {
            try {
                await runScripts( placeholder );
            } catch ( error ) {
                window.console?.error( error );
                break;
            }
        }
    } );

    return scriptsDone;
};

/**
 * Put a group's stylesheets in the order its own page printed them, in the
 * slots they already take (their order against other sheets stays). Two
 * screens can print the same sheets in a different order, and rules of the
 * same specificity follow that order.
 *
 * @param {string} group Load group.
 */
const sortGroupStyles = ( group ) => {
    const order = ( ( app.styleOrder || {} )[ group ] || [] )
        .map( ( handle ) => [ `${ handle }-css`, `${ handle }-rtl-css`, `${ handle }-inline-css` ].map( ( id ) => document.getElementById( id ) ).filter( Boolean ) )
        .filter( ( nodes ) => nodes.length );
    const slots = order
        .map( ( nodes ) => nodes[ 0 ] )
        .slice()
        .sort( ( a, b ) => ( a.compareDocumentPosition( b ) & window.Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1 ) );

    if ( order.every( ( nodes, index ) => nodes[ 0 ] === slots[ index ] ) ) {
        return;
    }

    // Mark the slots, then move each group of nodes (sheet, RTL sheet, inline
    // style) into its slot in order.
    const markers = slots.map( ( node ) => {
        const marker = document.createComment( 'wpuf-style-slot' );

        node.before( marker );

        return marker;
    } );

    order.forEach( ( nodes, index ) => markers[ index ].after( ...nodes ) );
    markers.forEach( ( marker ) => marker.remove() );
};

/**
 * The one page-change motion of the admin app: a screen, a tab panel or a list
 * swapped for an editor fades up 4px over 180ms (enter only, nothing waits on
 * it; none with reduced motion). Inline, once, so every screen (free and Pro)
 * has it whichever stylesheets it loads. `backwards`: no transform is left on
 * the element afterwards (a transform would move `position: fixed` children).
 */
const motionStyles = () => {
    if ( document.getElementById( 'wpuf-motion' ) ) {
        return;
    }

    const style = document.createElement( 'style' );

    style.id = 'wpuf-motion';
    style.textContent = '@keyframes wpuf-page-in{from{opacity:0;transform:translateY(6px)}}'
        + '.wpuf-page-enter{animation:wpuf-page-in 200ms cubic-bezier(.16,1,.3,1) backwards}'
        // Route switches with the View Transitions API: the old screen fades out while the
        // new one fades in and settles; the page header stays put (view-transition-name).
        + '@keyframes wpuf-vt-out{to{opacity:0}}@keyframes wpuf-vt-in{from{opacity:0;transform:translateY(6px)}}'
        + '::view-transition-old(root){animation:90ms ease-out both wpuf-vt-out}'
        + '::view-transition-new(root){animation:160ms cubic-bezier(.16,1,.3,1) 30ms both wpuf-vt-in}'
        + '::view-transition-group(wpuf-page-header){animation-duration:0s}'
        + '@media (prefers-reduced-motion:reduce){.wpuf-page-enter{animation:none}::view-transition-old(root),::view-transition-new(root){animation:none}}';
    document.head.append( style );
};

const container = () => document.getElementById( 'wpuf-admin-app' );

/**
 * Keep the app's width in `--wpuf-app-w`: on the screens capped at FlyHR's
 * content width (pui.css) the page header and footer (`data-wpuf-bleed`) still
 * span the whole app.
 */
const trackAppWidth = () => {
    const element = container();

    if ( ! element || ! window.ResizeObserver || element.dataset.wpufWidthTracked ) {
        return;
    }

    element.dataset.wpufWidthTracked = '1';
    new window.ResizeObserver( ( [ entry ] ) => {
        element.style.setProperty( '--wpuf-app-w', `${ Math.round( entry.contentRect.width ) }px` );
    } ).observe( element );
};

const unmountCurrent = () => {
    if ( current && current.cleanup ) {
        try {
            current.cleanup();
        } catch ( error ) {
            // A failing unmount must not block navigation.
            window.console.error( error ); // eslint-disable-line no-console
        }
    }

    const root = container();

    if ( root ) {
        root.innerHTML = '';
    }
};

const showNotFound = () => {
    const root = container();

    if ( root ) {
        renderNotFound( root );
        setTitle( __( 'Page not found', 'wp-user-frontend' ) );
    }
};

/** A screen whose bundle did not load (the connection, a blocked or missing file). */
const showNotLoaded = () => {
    const root = container();

    if ( root ) {
        renderStateCard( root, {
            icon: 'compass',
            title: __( 'This screen could not be loaded', 'wp-user-frontend' ),
            text: __( 'A file it needs did not arrive. Check your connection and try again. If it keeps happening, a cache or security plugin may be blocking the file.', 'wp-user-frontend' ),
            actions: [
                { label: __( 'Try again', 'wp-user-frontend' ), reload: true, primary: true },
                { label: __( 'Go back', 'wp-user-frontend' ), back: true },
            ],
            logoUrl: boot.assetUrl ? boot.assetUrl + '/images/onboarding-logo.svg' : '',
        } );
        setTitle( __( 'This screen could not be loaded', 'wp-user-frontend' ) );
    }
};

/**
 * Show the route of the current hash; the line along the top runs meanwhile.
 */
const render = async () => {
    const stopWaiting = startWaiting();

    try {
        await showRoute();
    } finally {
        stopWaiting();
    }
};

const showRoute = async () => {
    // A newer navigation wins: a route still waiting for its sheets when the
    // next click comes must not mount after it (fast clicks left two screens).
    const token = ++renderToken;
    const { path, query } = readHash();
    const found = match( path );

    if ( ! found ) {
        unmountCurrent();
        current = null;
        showNotFound();

        return;
    }

    const { route, params } = found;

    if ( 'page' === route.mode ) {
        window.location.replace( pageUrl( route, params, query ) );

        return;
    }

    const key = `${ route.id }:${ JSON.stringify( params ) }`;

    // Same route and params: only the query changed (e.g. back/forward inside
    // a screen). The screen follows it without a remount.
    if ( current && current.key === key ) {
        const tabChanged = ( current.query || {} ).tab !== query.tab;
        const notify = async () => {
            current.query = query;
            queryListeners.forEach( ( listener ) => listener( query ) );
            // Let React commit before the transition captures the new state.
            await new Promise( ( resolve ) => window.setTimeout( resolve, 0 ) );
        };

        // A tab switch (Settings sections, Tools tabs...) cross-fades like a route;
        // other query changes (search, paging, filters) stay instant.
        if ( tabChanged && 'function' === typeof document.startViewTransition && ! window.matchMedia?.( '(prefers-reduced-motion: reduce)' ).matches ) {
            const transition = document.startViewTransition( notify );

            transition.ready.catch( () => {} );
            await transition.updateCallbackDone.catch( ( error ) => {
                // swap() or a screen's mount threw: the old screen is gone, so say so.
                window.console?.error( error );

                if ( ! current ) {
                    showNotFound();
                }
            } );
        } else {
            await notify();
        }

        return;
    }

    // The new route's bundles and sheets load first, with the old screen (or the
    // page's skeleton) still there: the switch itself then never feels stuck.
    const group = route.group || route.screen;

    opens();
    await Promise.all( [ loadScripts( group ), preloadStyles( group ) ] );

    if ( token !== renderToken ) {
        return;
    }

    // A load step that did not name its bundle: it may be among the ones left.
    if ( ! screens[ route.app ] ) {
        await loadScripts();

        if ( token !== renderToken ) {
            return;
        }
    }

    const screen = screens[ route.app ];

    // Never by a reload: every address of a screen in the app leads back here.
    if ( ! screen ) {
        unmountCurrent();
        current = null;
        showNotLoaded();

        return;
    }

    // A screen to switch away from, a browser with view transitions and no
    // reduced motion: cross-fade the old screen into the new one.
    const animate = !! current && 'function' === typeof document.startViewTransition && ! window.matchMedia?.( '(prefers-reduced-motion: reduce)' ).matches;

    if ( animate ) {
        const transition = document.startViewTransition( () => swap( { route, params, query, key, screen, token, animate } ) );

        transition.ready.catch( () => {} );
        await transition.updateCallbackDone.catch( () => {} );

        return;
    }

    await swap( { route, params, query, key, screen, token, animate } );
};

/**
 * Unmount the current screen and mount the route's (inside a view transition
 * when animated: the new screen is painted before the callback resolves).
 *
 * @param {Object} next Route, params, query, key, screen, render token, animate.
 */
const swap = async ( { route, params, query, key, screen, token, animate } ) => {
    unmountCurrent();
    // Nothing is mounted until this render finishes: a quick way back to the
    // old route must render it again, not be taken for a query change.
    current = null;
    queryListeners.clear();
    guards.clear();
    queryGuards.clear();

    // The screen reads its window globals and boot data as on its own page.
    const group = route.group || route.screen;

    Object.entries( ( app.globals || {} )[ group ] || {} ).forEach( ( [ name, value ] ) => {
        window[ name ] = value;
    } );
    window.wpufAdmin = { ...( ( boot.screens || {} )[ route.boot ] || boot ), app };

    syncChrome( route );
    syncPage( route );
    wantedGroup = group;

    motionStyles();

    await activateStyles( group );

    if ( token !== renderToken ) {
        return;
    }

    const element = document.createElement( 'div' );

    element.id = route.container || `wpuf-route-${ route.id }`;
    // The view transition animates it; otherwise the screen fades in.
    element.className = `${ route.containerClass || '' }${ animate ? '' : ' wpuf-page-enter' }`.trim();
    // Screen of the mounted route: pui.css caps every screen but the builders
    // at FlyHR's content width.
    container().dataset.wpufApp = route.app;
    trackAppWidth();
    container().append( element );

    current = { route, params, query, key, cleanup: null };

    const cleanup = screen.mount( element, {
        route,
        params,
        query,
        navigate,
        isAppRoute,
        getQuery,
        setQuery,
        addGuard,
        onQuery: ( listener ) => {
            queryListeners.add( listener );

            return () => queryListeners.delete( listener );
        },
    } );

    current.cleanup = 'function' === typeof cleanup ? cleanup : screen.unmount || null;

    doAction( 'wpuf.admin.routeChanged', { route, params, query } );

    // The plugin menu (MenuBar) hides WordPress's menu only on screens that show it:
    // a screen without the page header (the form builder) keeps WordPress's menu.
    window.setTimeout( () => {
        if ( current && current.key === key && ! container()?.querySelector( '.wpuf-page-header' ) ) {
            document.body.classList.remove( 'wpuf-menu-plugin' );
        }
    }, 0 );

    // In a view transition the new state is captured when this resolves: let
    // React commit the screen first. Not requestAnimationFrame: rendering is
    // paused during the transition's update, so a frame callback only ran at
    // the browser's 4s timeout (every switch took 4s).
    if ( animate ) {
        await new Promise( ( resolve ) => window.setTimeout( resolve, 0 ) );
    }
};

/**
 * Write the entry's index into its history state (the URL stays).
 *
 * @param {number} position Index.
 * @param {string} [url]    New URL of the entry.
 */
const stamp = ( position, url ) => window.history.replaceState( { ...( window.history.state || {} ), wpufIndex: position }, '', url );

/**
 * Index of the entry the browser is on. An entry without one is new (a link,
 * a typed hash): it comes right after the entry we were on.
 *
 * @return {number} Index.
 */
const entryIndex = () => {
    const state = window.history.state;

    if ( state && Number.isInteger( state.wpufIndex ) ) {
        return state.wpufIndex;
    }

    stamp( index + 1 );

    return index + 1;
};

const onHashChange = async ( event ) => {
    const from = index;
    const at = entryIndex();

    index = at;

    if ( skipNext ) {
        skipNext = false;

        return;
    }

    if ( passNext ) {
        passNext = false;
        render();

        return;
    }

    const previous = event && event.oldURL ? new URL( event.oldURL ).hash : ( current ? buildHash( current.route.path, current.query ) : '' );
    const target = window.location.hash;

    // Back to the entry we were on, without touching the one the user moved to.
    const undo = () => {
        if ( at === from ) {
            // A replace (navigate with `replace`): the entry gets its old URL back.
            stamp( at, previous );

            return;
        }

        skipNext = true;
        window.history.go( from - at );
    };

    // One question at a time: another move while the dialog is open is undone.
    if ( asking ) {
        undo();

        return;
    }

    const next = readHash();
    const found = match( next.path );
    const leaving = current && ( ! found || `${ found.route.id }:${ JSON.stringify( found.params ) }` !== current.key );
    const asked = leaving ? [ ...guards ] : [ ...queryGuards ];

    // Guards that answer at once (nothing unsaved) let the move happen as is.
    const pending = current ? asked.map( ( guard ) => guard( next ) ) : [];

    if ( pending.some( ( answer ) => false === answer ) ) {
        undo();

        return;
    }

    if ( pending.some( ( answer ) => answer && 'function' === typeof answer.then ) ) {
        // The old URL is back while the screen asks (unsaved changes).
        undo();
        asking = true;

        let answers = [];

        try {
            answers = await Promise.all( pending );
        } finally {
            asking = false;
        }

        if ( answers.some( ( answer ) => false === answer ) ) {
            return;
        }

        if ( at === from ) {
            stamp( at, target );
            render();

            return;
        }

        // To the entry the user had moved to, this time without asking.
        passNext = true;
        window.history.go( at - from );

        return;
    }

    render();
};

/**
 * Whether a path opens a route inside the app (not a page-mode route).
 *
 * @param {string} path Route path, query allowed.
 *
 * @return {boolean} In the app.
 */
function isAppRoute( path ) {
    const found = match( path.replace( /^#/, '' ).split( '?' )[ 0 ] );

    return !! found && 'page' !== found.route.mode;
}

/**
 * Go to a route.
 *
 * @param {string}  path            Route path (may include `?query`).
 * @param {Object}  options         Options.
 * @param {boolean} options.replace Replace the history entry.
 * @param {boolean} options.adopt   The mounted screen takes the new route as
 *                                  its own (same screen, e.g. a new form's
 *                                  edit route): URL and current route change,
 *                                  no remount. Needs `replace`.
 */
function navigate( path, { replace = false, adopt = false } = {} ) {
    const hash = path.startsWith( '#' ) ? path : `#${ path }`;

    if ( replace && adopt && current ) {
        const [ routePath, search = '' ] = hash.replace( /^#/, '' ).split( '?' );
        const found = match( routePath );

        if ( found && found.route.app === current.route.app ) {
            stamp( index, hash );
            current = {
                ...current,
                route: found.route,
                params: found.params,
                query: Object.fromEntries( new URLSearchParams( search ) ),
                key: `${ found.route.id }:${ JSON.stringify( found.params ) }`,
            };
            syncChrome( found.route );
            syncPage( found.route );
            doAction( 'wpuf.admin.routeChanged', { route: found.route, params: found.params, query: current.query } );

            return;
        }
    }

    if ( replace ) {
        stamp( index, hash );
        onHashChange( null );
    } else {
        window.location.hash = hash;
    }
}

/**
 * Query of the current route.
 *
 * @return {Object} Query.
 */
function getQuery() {
    return readHash().query;
}

/**
 * Change the current route's query without a remount.
 *
 * @param {Object}  query           Query (replaces the old one).
 * @param {Object}  options         Options.
 * @param {boolean} options.replace Replace the history entry (default true).
 */
function setQuery( query, { replace = true } = {} ) {
    const { path } = readHash();
    const hash = buildHash( path, query );

    if ( current ) {
        current.query = query;
    }

    if ( replace ) {
        stamp( index, hash );
    } else {
        // No hashchange fires for the same hash: the flag would swallow the next real one.
        if ( window.location.hash !== hash ) {
            skipNext = true;
            window.location.hash = hash;
        }
    }
}

/**
 * Register a guard asked before leaving the route (cleared on route change).
 *
 * @param {Function} guard         ( next ) => boolean|Promise<boolean>.
 * @param {Object}   options       Options.
 * @param {boolean}  options.query Also ask when only the query changes
 *                                 (back / forward inside the screen).
 *
 * @return {Function} Remove the guard.
 */
function addGuard( guard, { query = false } = {} ) {
    guards.add( guard );

    if ( query ) {
        queryGuards.add( guard );
    }

    return () => {
        guards.delete( guard );
        queryGuards.delete( guard );
    };
}

/**
 * Register a screen's mount API.
 *
 * @param {string} id  Screen id (a route's `app`).
 * @param {Object} api { mount( element, context ) => cleanup?, unmount? }.
 */
function registerScreen( id, api ) {
    screens[ id ] = api;
}

window.wpuf = window.wpuf || {};
window.wpuf.app = { registerScreen, navigate, getQuery, setQuery, addGuard, borrowStyles, routes: () => routes, current: () => current };

// Screens that loaded before the shell queued their API.
( Array.isArray( window.wpufAdminScreens ) ? window.wpufAdminScreens : [] ).forEach( ( [ id, api ] ) => registerScreen( id, api ) );
window.wpufAdminScreens = { push: ( [ id, api ] ) => registerScreen( id, api ) };

/**
 * Start: the server's route (old page redirect) wins, a legacy `#section`
 * fragment travels as `hash` in the route query, then the URL is made clean
 * (page + hash route) so menu clicks stay hash changes.
 */
const start = () => {
    let initial = app.initialRoute || '';
    // With a server route (old page redirect) any fragment came from the old
    // URL: old pages never used hash routes, so it is a section hash
    // (`#wpuf_ai`, `#/ai`) for the screen.
    const legacyHash = initial && window.location.hash ? window.location.hash.slice( 1 ) : '';

    if ( initial && legacyHash ) {
        initial += `${ initial.includes( '?' ) ? '&' : '?' }hash=${ encodeURIComponent( legacyHash ) }`;
    }

    if ( ! initial ) {
        // The Dashboard is the landing route where it exists (not on a classic site).
        const landing = routes.some( ( route ) => '/dashboard' === route.path ) ? '/dashboard' : '/post-forms';

        initial = window.location.hash.startsWith( '#/' ) ? window.location.hash.slice( 1 ) : landing;
    }

    // A reload keeps the entry's index (history.state survives it).
    index = window.history.state && Number.isInteger( window.history.state.wpufIndex ) ? window.history.state.wpufIndex : 0;
    stamp( index, `${ app.pageUrl }#${ initial }` );
    window.addEventListener( 'hashchange', onHashChange );
    render();
};

if ( 'loading' === document.readyState ) {
    document.addEventListener( 'DOMContentLoaded', start );
} else {
    start();
}
