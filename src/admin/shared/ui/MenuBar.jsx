/**
 * The User Frontend menu inside the app, for when WordPress's left menu is
 * out of the way (ideas from WP Project Manager's plugin sidebar mode):
 *
 * - "Plugin menu" mode (the header switch, kept in localStorage): WordPress's
 *   left menu is hidden on User Frontend screens; every menu item is an icon
 *   in a floating rail on the left, which also leads back to the WordPress
 *   menu. The header row keeps its logo and buttons, no pills.
 * - WordPress's menu collapsed by hand (folded, auto-folded on a narrow
 *   screen, hidden on a phone): every menu item is a pill in the header row
 *   (what does not fit under "More"), no rail.
 *
 * Items come from WordPress's own User Frontend submenu (same labels, order
 * and links, Pro's items and menu filters included). App routes switch in
 * place. The bar ships its CSS: every screen (and Pro's) builds its own
 * Tailwind sheet, so it must not depend on a utility one of them lacks.
 *
 * @since WPUF_SINCE
 */
import { createPortal, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { cn } from '@wedevs/plugin-ui';
import { BadgeDollarSign, Blocks, ChartColumn, ChevronDown, Crown, FileText, KeyRound, LayoutDashboard, LifeBuoy, PanelLeft, PanelTop, Receipt, Settings, Tags, TicketPercent, UserPlus, Users, Wrench } from 'lucide-react';

const MENU = '#toplevel_page_wp-user-frontend .wp-submenu li:not(.wp-submenu-head) > a';
const STORE = 'wpuf-admin-menu';
const EVENT = 'wpuf-admin-menu-change';


// Icons by route (or page) of the menu items.
const ICONS = {
    dashboard: LayoutDashboard,
    'post-forms': FileText,
    'registration-forms': UserPlus,
    'user-directories': Users,
    'member-tags': Tags,
    subscriptions: BadgeDollarSign,
    transactions: Receipt,
    tools: Wrench,
    reports: ChartColumn,
    coupons: TicketPercent,
    modules: Blocks,
    help: LifeBuoy,
    settings: Settings,
    premium: Crown,
    'wpuf-premium': Crown,
    'wpuf-license': KeyRound,
    license: KeyRound,
};

export const MENU_CSS = `
/* The header is its own layer (view-transition-name): keep it, and the More menu in it, above the page. */
.wpuf-page-header{position:relative;z-index:50}
/* Plugin menu: no WordPress menu, the content clears the rail, the header and footer still span the screen. */
@media (min-width:783px){body.wpuf-menu-plugin #adminmenumain{display:none}
body.wpuf-menu-plugin .wpuf-page-header{background:transparent!important;border-bottom-color:transparent!important;padding-inline:24px!important}
body.wpuf-menu-plugin #wpcontent,body.wpuf-menu-plugin #wpfooter{margin-inline-start:0}
body.wpuf-menu-plugin #wpcontent{padding-inline-start:88px!important}body.wpuf-menu-plugin:not(.wpuf-builder-screen) #wpuf-admin-app:not([data-wpuf-app="form-builder"]):not([data-wpuf-app="ai-form-builder"]) [data-wpuf-bleed]{width:calc(var(--wpuf-app-w, calc(100% + 40px)) + 88px)!important;margin-inline-start:calc((100% - var(--wpuf-app-w, calc(100% + 40px))) / 2 - 88px)!important}}
.wpuf-menu-pills{position:relative;display:flex;align-items:center;gap:10px;min-width:0;margin:0;padding:0;list-style:none;flex-wrap:nowrap;overflow:hidden}
.wpuf-menu-pills li{margin:0;flex:none}
.wpuf-menu-pill{display:inline-flex;align-items:center;gap:9px;height:44px;padding:0 20px 0 16px;border:1px solid #e5e7eb;border-radius:10px;background:#fff;color:#374151;font-size:13.5px;font-weight:600;line-height:1;white-space:nowrap;text-decoration:none;cursor:pointer;box-shadow:0 1px 2px rgba(0,0,0,.04)}
.wpuf-menu-pill:hover,.wpuf-menu-pill:focus{border-color:#d1d5db;background:#f9fafb;color:#111827;box-shadow:none;outline:none}
.wpuf-menu-pill:focus-visible{outline:2px solid #059669;outline-offset:2px}
.wpuf-menu-pill svg{flex:none;width:18px;height:18px;color:#6b7280}
.wpuf-menu-pill[aria-current="page"],.wpuf-menu-pill[data-current]{border-color:#059669;background:#059669;color:#fff}
.wpuf-menu-pill[aria-current="page"] svg,.wpuf-menu-pill[data-current] svg{color:#fff}
.wpuf-menu-more{position:absolute;z-index:60;top:calc(100% + 6px);inset-inline-end:0;min-width:210px;margin:0;padding:6px;list-style:none;background:#fff;border:1px solid #e5e7eb;border-radius:10px;box-shadow:0 10px 24px rgba(17,24,39,.12)}
.wpuf-menu-more a{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:6px;color:#374151;font-size:13px;font-weight:500;text-decoration:none}
.wpuf-menu-more a:hover,.wpuf-menu-more a:focus{background:#f9fafb;color:#111827;box-shadow:none;outline:none}
.wpuf-menu-more a[aria-current="page"]{background:#ecfdf5;color:#047857}
.wpuf-menu-more svg{width:16px;height:16px;color:#9ca3af}
.wpuf-menu-rail{font-family:"Plus Jakarta Sans",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;box-sizing:border-box;position:fixed;z-index:49;inset-inline-start:16px;top:calc(112px + var(--wpuf-notices-h, 0px));bottom:16px;margin-block:auto;height:fit-content;max-height:calc(100vh - 128px - var(--wpuf-notices-h, 0px));display:flex;flex-direction:column;align-items:center;gap:10px;margin:0;padding:8px;list-style:none;background:#fff;border:1px solid #e5e7eb;border-radius:16px;box-shadow:0 10px 30px rgba(17,24,39,.10)}
.wpuf-menu-rail li{margin:0;position:relative}
.wpuf-menu-rail a,.wpuf-menu-rail button{display:flex;align-items:center;justify-content:center;width:44px;height:44px;padding:0;border:0;border-radius:10px;background:#f9fafb;color:#4b5563;text-decoration:none;cursor:pointer}
.wpuf-menu-rail a:hover,.wpuf-menu-rail a:focus,.wpuf-menu-rail button:hover,.wpuf-menu-rail button:focus{background:#f3f4f6;color:#111827;box-shadow:none;outline:none}
.wpuf-menu-rail a:focus-visible,.wpuf-menu-rail button:focus-visible{outline:2px solid #059669;outline-offset:2px}
.wpuf-menu-rail a[aria-current="page"]{background:#059669;color:#fff}
.wpuf-menu-rail svg{width:19px;height:19px}
.wpuf-menu-rail hr{width:24px;margin:2px 0;border:0;border-top:1px solid #e5e7eb}
.wpuf-menu-rail [data-tip]:hover::after,.wpuf-menu-rail [data-tip]:focus-visible::after{content:attr(data-tip);position:absolute;inset-inline-start:calc(100% + 10px);top:50%;transform:translateY(-50%);padding:5px 8px;border-radius:6px;background:#111827;color:#fff;font-size:12px;font-weight:500;line-height:1.2;white-space:nowrap;pointer-events:none}
@media (max-width:782px){.wpuf-menu-rail{display:none}
.wpuf-page-header{flex-wrap:wrap!important}
.wpuf-page-header .wpuf-menu-nav{order:3!important;flex:0 0 100%!important;max-width:100%;padding:10px 0 0!important;justify-content:flex-start}
.wpuf-page-header .wpuf-menu-pills{justify-content:flex-start!important;overflow-x:auto;scrollbar-width:none;padding-bottom:2px}}
/* Short screens: smaller items, so every item and the way back fit; scroll only below that. */
@media (max-height:960px){.wpuf-menu-rail.wpuf-menu-rail{gap:6px;overflow-y:auto;scrollbar-width:none}.wpuf-menu-rail a,.wpuf-menu-rail button{width:40px;height:40px}.wpuf-menu-rail svg{width:18px;height:18px}}
nav .wpuf-menu-pills button.wpuf-menu-pill,.wpuf-menu-rail button{border-radius:10px!important;font-family:inherit;margin:0}
.wpuf-menu-switch button.wpuf-menu-switch__button{border-radius:8px!important;font-family:inherit;margin:0}
.wpuf-menu-pill,.wpuf-menu-rail a,.wpuf-menu-rail button,.wpuf-menu-more a{transition:background-color .15s ease,border-color .15s ease,color .15s ease}
/* WordPress's a:focus sets a 2px radius: the pills and rail keep their corners while clicked or focused. */
.wpuf-menu-pill:focus,.wpuf-menu-pill:active,.wpuf-menu-rail a:focus,.wpuf-menu-rail a:active{border-radius:10px}
.wpuf-menu-more a:focus,.wpuf-menu-more a:active{border-radius:6px}
.wpuf-menu-more-toggle svg{transition:transform .15s ease}
.wpuf-menu-more-toggle[aria-expanded="true"] svg{transform:rotate(180deg)}
.wpuf-menu-more{animation:wpuf-menu-in .14s ease-out}
@keyframes wpuf-menu-in{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
[data-wpuf-tip]{position:relative}
[data-wpuf-tip]::after{content:attr(data-wpuf-tip);position:absolute;z-index:100;top:calc(100% + 8px);left:50%;transform:translate(-50%,-2px);padding:5px 8px;border-radius:6px;background:#111827;color:#fff;font-family:"Plus Jakarta Sans",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;font-size:12px;font-weight:500;line-height:1.2;white-space:nowrap;pointer-events:none;opacity:0;visibility:hidden;transition:opacity .12s ease,transform .12s ease,visibility .12s}
[data-wpuf-tip]:hover::after,[data-wpuf-tip]:focus-visible::after{opacity:1;visibility:visible;transform:translate(-50%,0)}
[data-wpuf-tip-end]::after{left:auto;inset-inline-end:0;transform:translateY(-2px)}
[data-wpuf-tip-end]:hover::after,[data-wpuf-tip-end]:focus-visible::after{transform:none}
@media (prefers-reduced-motion:reduce){[data-wpuf-tip]::after{transition:none}.wpuf-menu-pill,.wpuf-menu-rail a,.wpuf-menu-rail button,.wpuf-menu-more a,.wpuf-menu-more-toggle svg{transition:none}.wpuf-menu-more{animation:none}}
`;

const routeOf = ( href ) => {
    const url = new URL( href, window.location.href );

    return url.hash.replace( /^#\//, '' ).split( /[/?]/ )[ 0 ] || url.searchParams.get( 'page' ) || '';
};

/**
 * The submenu links, with the current one marked.
 *
 * @return {Object[]} { href, label, route, current }
 */
const readItems = () => {
    const hash = window.location.hash.split( '?' )[ 0 ];

    return [ ...document.querySelectorAll( MENU ) ].map( ( link ) => {
        const url = new URL( link.href, window.location.href );
        const route = url.hash.split( '?' )[ 0 ];

        return {
            href: link.href,
            label: link.textContent.trim(),
            route: routeOf( link.href ),
            // An app route: the current hash starts with it; another page: WordPress's own mark.
            current: route ? '' !== hash && ( hash === route || hash.startsWith( route + '/' ) ) : link.parentElement.classList.contains( 'current' ),
        };
    } ).filter( ( item ) => item.label );
};

// WordPress's left menu is collapsed when it is narrower than its icons-only width plus a little.
const collapsed = () => {
    const wrap = document.getElementById( 'adminmenuwrap' );

    return ! wrap || wrap.offsetWidth < 100;
};

const storedMode = () => {
    try {
        return 'plugin' === window.localStorage.getItem( STORE ) ? 'plugin' : 'wordpress';
    } catch ( e ) {
        return 'wordpress';
    }
};

/**
 * Menu state of the app page: the mode (wordpress | plugin), whether
 * WordPress's menu is collapsed, and the items.
 *
 * @return {Object} { mode, setMode, collapsed, items }
 */
export function useMenu() {
    const [ mode, setModeState ] = useState( storedMode );
    const [ folded, setFolded ] = useState( collapsed );
    const [ items, setItems ] = useState( readItems );

    useEffect( () => {
        document.body.classList.toggle( 'wpuf-menu-plugin', 'plugin' === mode );
    }, [ mode ] );

    useEffect( () => {
        const update = () => setFolded( collapsed() );
        const reread = () => setItems( readItems() );
        const changed = ( event ) => setModeState( event.detail );
        const wrap = document.getElementById( 'adminmenuwrap' );
        const resize = window.ResizeObserver && wrap ? new window.ResizeObserver( update ) : null;
        const fold = window.MutationObserver ? new window.MutationObserver( update ) : null;

        resize?.observe( wrap );
        fold?.observe( document.body, { attributes: true, attributeFilter: [ 'class' ] } );
        window.addEventListener( 'resize', update );
        window.addEventListener( 'hashchange', reread );
        window.addEventListener( EVENT, changed );

        return () => {
            resize?.disconnect();
            fold?.disconnect();
            window.removeEventListener( 'resize', update );
            window.removeEventListener( 'hashchange', reread );
            window.removeEventListener( EVENT, changed );
        };
    }, [] );

    const setMode = ( next ) => {
        try {
            window.localStorage.setItem( STORE, next );
        } catch ( e ) {}

        setModeState( next );
        window.dispatchEvent( new window.CustomEvent( EVENT, { detail: next } ) );
    };

    return { mode, setMode, collapsed: folded, items };
}

/**
 * One item: icon and label.
 *
 * @param {Object} props
 * @param {Object} props.item      { href, label, route, current }
 * @param {string} props.className Link class
 */
function ItemLink( { item, className } ) {
    const Icon = ICONS[ item.route ];

    return (
        <a href={ item.href } className={ className } aria-current={ item.current ? 'page' : undefined }>
            { Icon && <Icon aria-hidden="true" /> }
            { item.label }
        </a>
    );
}

/**
 * The header's pills: every menu item that fits, then "More" with the rest.
 *
 * @param {Object}   props
 * @param {Object[]} props.items Items.
 */
export function MenuPills( { items } ) {
    // Every item, in the menu's order; what does not fit goes under "More".
    const primary = items;
    const [ fit, setFit ] = useState( primary.length );
    const [ open, setOpen ] = useState( false );
    const list = useRef( null );

    // How many pills fit; the rest join "More".
    useLayoutEffect( () => {
        const ul = list.current;

        if ( ! ul ) {
            return;
        }

        const measure = () => {
            // Phones and small tablets: the pills have their own scrolling row (CSS), all of them.
            if ( window.matchMedia?.( '(max-width: 782px)' ).matches ) {
                setFit( primary.length );

                return;
            }

            const widths = [ ...ul.querySelectorAll( ':scope > li[data-measure]' ) ].map( ( li ) => li.offsetWidth + 4 );
            const total = widths.reduce( ( sum, width ) => sum + width, 0 );
            if ( total <= ul.clientWidth ) {
                setFit( widths.length );

                return;
            }

            let used = 0;
            let count = 0;

            for ( const width of widths ) {
                if ( used + width > ul.clientWidth - 90 ) {
                    break;
                }

                used += width;
                count++;
            }

            setFit( count );
        };
        const resize = window.ResizeObserver ? new window.ResizeObserver( measure ) : null;

        measure();
        resize?.observe( ul );

        return () => resize?.disconnect();
    }, [ items ] ); // eslint-disable-line react-hooks/exhaustive-deps -- derived from items.

    useEffect( () => {
        if ( ! open ) {
            return;
        }

        const close = ( event ) => {
            if ( 'keydown' === event.type ? 'Escape' === event.key : ! event.target.closest?.( '.wpuf-menu-more, .wpuf-menu-more-toggle' ) ) {
                setOpen( false );
            }
        };

        document.addEventListener( 'mousedown', close );
        document.addEventListener( 'keydown', close );

        return () => {
            document.removeEventListener( 'mousedown', close );
            document.removeEventListener( 'keydown', close );
        };
    }, [ open ] );

    useEffect( () => setOpen( false ), [ items ] );

    const shown = primary.slice( 0, fit );
    const rest = primary.slice( fit );

    return (
        <nav aria-label={ __( 'User Frontend menu', 'wp-user-frontend' ) } className="wpuf-menu-nav relative flex min-w-0 flex-1 justify-center px-4">
            <ul ref={ list } className="wpuf-menu-pills" style={ { width: '100%', justifyContent: 'center' } }>
                { primary.map( ( item ) => (
                    <li key={ 'm' + item.href } data-measure="" aria-hidden="true" style={ { position: 'absolute', visibility: 'hidden', pointerEvents: 'none' } }>
                        <span className="wpuf-menu-pill">{ ICONS[ item.route ] && <svg /> }{ item.label }</span>
                    </li>
                ) ) }
                { shown.map( ( item ) => (
                    <li key={ item.href }><ItemLink item={ item } className="wpuf-menu-pill" /></li>
                ) ) }
                { rest.length > 0 && (
                    <li>
                        <button
                            type="button"
                            className="wpuf-menu-pill wpuf-menu-more-toggle"
                            aria-expanded={ open }
                            data-current={ rest.some( ( item ) => item.current ) ? '' : undefined }
                            onClick={ () => setOpen( ! open ) }
                        >
                            { __( 'More', 'wp-user-frontend' ) }
                            <ChevronDown aria-hidden="true" />
                        </button>
                    </li>
                ) }
            </ul>
            { open && rest.length > 0 && (
                <ul className="wpuf-menu-more">
                    { rest.map( ( item ) => (
                        <li key={ item.href }><ItemLink item={ item } /></li>
                    ) ) }
                </ul>
            ) }
        </nav>
    );
}

/**
 * The floating icon rail of "Plugin menu" mode: every menu item, in the
 * menu's order, then the way back to WordPress's menu. Hidden on phones.
 *
 * @param {Object}   props
 * @param {Object[]} props.items   Items.
 * @param {Function} props.onLeave Back to WordPress's menu.
 */
export function MenuRail( { items, onLeave } ) {
    return createPortal(
        <nav aria-label={ __( 'More User Frontend pages', 'wp-user-frontend' ) }>
            <ul className="wpuf-menu-rail">
                { items.map( ( item ) => {
                    const Icon = ICONS[ item.route ] || FileText;

                    return (
                        <li key={ item.href }>
                            <a href={ item.href } aria-current={ item.current ? 'page' : undefined } aria-label={ item.label } data-tip={ item.label }>
                                <Icon aria-hidden="true" />
                            </a>
                        </li>
                    );
                } ) }
                <li aria-hidden="true"><hr /></li>
                <li>
                    <button type="button" onClick={ onLeave } aria-label={ __( 'Show the WordPress menu', 'wp-user-frontend' ) } data-tip={ __( 'WordPress menu', 'wp-user-frontend' ) }>
                        <PanelLeft aria-hidden="true" />
                    </button>
                </li>
            </ul>
        </nav>,
        document.body
    );
}

/**
 * The header's two-button switch (as WP Project Manager's): the plugin's own
 * menu (the rail, WordPress's menu hidden) or WordPress's menu. Not shown
 * on phones, where WordPress hides its menu anyway.
 *
 * @param {Object}   props
 * @param {string}   props.mode    wordpress | plugin
 * @param {Function} props.setMode Mode setter.
 */
export function MenuSwitch( { mode, setMode } ) {
    const BUTTON = 'wpuf-menu-switch__button inline-flex size-9 cursor-pointer items-center justify-center border-0 p-0 focus:shadow-none focus-visible:outline-2 focus-visible:outline-primary';
    const plugin = 'plugin' === mode;

    return (
        <div className="wpuf-menu-switch mr-3 hidden h-10.5 items-center gap-0.5 border border-solid border-gray-100 bg-white p-0.5 md:flex" style={ { borderRadius: 12, boxShadow: '0 1px 2px 0 rgba(0,0,0,0.05)' } } role="group" aria-label={ __( 'Menu', 'wp-user-frontend' ) }>
            <button
                type="button"
                className={ cn( BUTTON, plugin ? 'bg-emerald-50 text-primary' : 'bg-transparent text-gray-500 hover:bg-slate-100 hover:text-gray-700' ) }
                aria-pressed={ plugin }
                data-wpuf-tip={ __( 'Plugin menu', 'wp-user-frontend' ) }
                aria-label={ __( 'Plugin menu', 'wp-user-frontend' ) }
                onClick={ () => setMode( 'plugin' ) }
            >
                <PanelTop className="size-4.5" aria-hidden="true" />
            </button>
            <button
                type="button"
                className={ cn( BUTTON, ! plugin ? 'bg-emerald-50 text-primary' : 'bg-transparent text-gray-500 hover:bg-slate-100 hover:text-gray-700' ) }
                aria-pressed={ ! plugin }
                data-wpuf-tip={ __( 'WordPress menu', 'wp-user-frontend' ) }
                aria-label={ __( 'WordPress menu', 'wp-user-frontend' ) }
                onClick={ () => setMode( 'wordpress' ) }
            >
                <PanelLeft className="size-4.5" aria-hidden="true" />
            </button>
        </div>
    );
}
