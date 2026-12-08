/**
 * Page header of the WPUF admin screens (develop look, src/admin/apps/subscriptions/components/Header.jsx):
 * logo, product title, plan + version badges, "Upgrade to PRO" (free only),
 * Headway changelog icon (`#wpuf-headway-icon`, the id the Headway widget
 * attaches to), "Submit Ideas" and "Support" (icon buttons).
 * - variant "bleed" (forms lists, subscriptions): the white strip at the top
 *   of the gray page (FlyHR top bar), spanning the screen root's 20px side
 *   padding, 16px inside above and below, 2px bottom border;
 * - variant "card" (settings): white block, 20px padding, 2px bottom border.
 * Data comes from the boot payload (version, proVersion, plan, isPro, assetUrl).
 * In the plugin menu mode (or with WordPress's menu collapsed) the main
 * sections show as pills in this row and the rest in a rail (MenuBar.jsx).
 */
import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';
import { cn } from '@wedevs/plugin-ui';
import { Crown, Headset, Lightbulb, Megaphone } from 'lucide-react';

import { useBoot } from '../hooks';
import { UPGRADE_URL } from './ProBadge';
import { MENU_CSS, MenuPills, MenuRail, MenuSwitch, useMenu } from './MenuBar';

export const SUPPORT_URL = 'https://wedevs.com/contact/?utm_source=wpuf-subscription';
export const IDEAS_URL = 'https://feedback.wedevs.com/b/user-frontend';

// Plan / version pills on the app's emerald scale (were Tailwind green, develop's look).
const BADGE = 'ml-2 inline-flex items-center rounded-full bg-emerald-50 px-2 py-1 text-xs text-emerald-700 ring-1 ring-inset ring-emerald-600/20';
// Round icon buttons of the header (help, What's New, Submit Ideas, Support).
const ICON_BUTTON = 'inline-flex size-10.5 shrink-0 items-center justify-center rounded-full border border-solid no-underline focus:shadow-none';
const SHADOW = 'shadow-[0_1px_2px_0_rgba(0,0,0,0.05)]';

/**
 * "pro-business" -> "Pro Business".
 *
 * @param {string} plan Plan slug.
 *
 * @return {string} Label.
 */
export function planLabel( plan ) {
    return String( plan || '' )
        .split( '-' )
        .filter( Boolean )
        .map( ( word ) => word.charAt( 0 ).toUpperCase() + word.slice( 1 ) )
        .join( ' ' );
}

/**
 * @param {Object} props
 * @param {string} [props.variant]    bleed|card
 * @param {string} [props.utm]        utm_source of the upgrade link.
 * @param {string} [props.supportUrl] Support link (screens differ).
 * @param {*}      [props.extra]      Extra links before the Headway icon (e.g. "Classic view").
 * @param {string} [props.helpUrl]    The screen's docs page: a help icon before the
 *                                    Headway icon (was the "Learn more" footer band, D26).
 * @param {string} [props.helpLabel]  Its accessible name / tooltip.
 */
export default function PageHeader( { variant = 'bleed', utm = 'wpuf-header', supportUrl = SUPPORT_URL, extra, helpUrl, helpLabel, className } ) {
    // The Headway changelog widget: its script ran before this header printed the
    // selector, so start it now (once; it adds its badge to the span).
    useEffect( () => {
        const icon = document.getElementById( 'wpuf-headway-icon' );

        if ( icon && ! icon.querySelector( '.HW_badge_cont' ) && window.Headway && window.HW_config && 'function' === typeof window.Headway.init ) {
            window.Headway.init( window.HW_config );
        }
    }, [] );

    // "What's New" opens the Headway popup (WP Project Manager's top bar).
    const toggleHeadway = ( event ) => {
        event.stopPropagation();

        if ( window.Headway && 'function' === typeof window.Headway.toggle ) {
            window.Headway.toggle( event.nativeEvent );
        }
    };

    const boot = useBoot();
    // The plugin's own menu (pills in this row, a rail on the left) or WordPress's menu collapsed.
    const menu = useMenu();
    const own = 'card' !== variant;
    const plugin = own && 'plugin' === menu.mode;
    const top = own && ( plugin || menu.collapsed );
    const isPro = true === boot.isPro;
    const version = isPro && boot.proVersion ? boot.proVersion : boot.version;
    const plan = isPro ? planLabel( boot.plan ) : '';

    return (
        <>
        { /* The menu's and the header tooltips' CSS (shipped here: every screen builds its own sheet). */ }
        <style>{ MENU_CSS }</style>
        <div
            data-wpuf-ui=""
            data-wpuf-bleed={ 'card' === variant ? undefined : '' }
            // Route switches cross-fade the page; the header stays put (src/admin/app).
            style={ own ? { viewTransitionName: 'wpuf-page-header' } : undefined }
            className={ cn(
                'wpuf-page-header flex justify-between items-center border-0 border-b-2 border-solid border-gray-100',
                'card' === variant ? 'bg-white p-4' : 'w-[calc(100%+40px)] -ml-5 px-5 py-3 bg-white',
                className
            ) }
        >
            <div className="flex min-w-0 justify-start items-center">
                { boot.assetUrl && <img src={ boot.assetUrl + '/images/wpuf-icon-circle.svg' } alt={ __( 'WPUF Icon', 'wp-user-frontend' ) } className="w-10.5 h-auto mr-3" /> }
                { /* With the menu bar below, the logo names the plugin; the long name gives way. */ }
                <p className={ cn( 'm-0 text-lg leading-6 font-semibold text-[#1d2327]', top && 'sr-only' ) }>{ isPro ? __( 'WP User Frontend Pro', 'wp-user-frontend' ) : __( 'WP User Frontend', 'wp-user-frontend' ) }</p>
                { /* ... but the edition stays on screen. */ }
                { top && (
                    <span aria-hidden="true" className={ cn( BADGE, 'ml-0 font-semibold', ! isPro && 'bg-gray-100 text-gray-700 ring-gray-500/20' ) }>
                        { isPro ? __( 'Pro', 'wp-user-frontend' ) : __( 'Free', 'wp-user-frontend' ) }
                    </span>
                ) }
                { /* Badges and button texts give way on phones (the header stays one row). */ }
                { plan && <span className={ cn( BADGE, 'hidden sm:inline-flex font-semibold' ) }>{ plan }</span> }
                { version && <span className={ cn( BADGE, 'hidden sm:inline-flex font-medium' ) }>{ 'v' + version }</span> }
                { ! isPro && (
                    <a
                        href={ addQueryArgs( UPGRADE_URL, { utm_source: utm, utm_medium: 'wpuf-header' } ) }
                        target="_blank"
                        rel="noreferrer"
                        data-wpuf-tip={ __( 'Upgrade to PRO', 'wp-user-frontend' ) }
                        aria-label={ __( 'Upgrade to PRO', 'wp-user-frontend' ) }
                        className={ cn( ICON_BUTTON, SHADOW, 'ml-3 border-primary bg-primary text-white hover:bg-[#10b981] hover:text-white focus:bg-[#10b981] focus:text-white' ) }
                    >
                        <Crown className="pointer-events-none size-4.5" aria-hidden="true" />
                    </a>
                ) }
            </div>
            { top && <MenuPills items={ menu.items } rail={ plugin } /> }
            { plugin && <MenuRail items={ menu.items } onLeave={ () => menu.setMode( 'wordpress' ) } /> }
            <div className="flex shrink-0 justify-end items-center">
                { own && <MenuSwitch mode={ menu.mode } setMode={ menu.setMode } /> }
                { extra }
                { helpUrl && (
                    <a
                        href={ helpUrl }
                        target="_blank"
                        rel="noreferrer"
                        data-wpuf-tip={ helpLabel || __( 'Documentation', 'wp-user-frontend' ) }
                        aria-label={ helpLabel || __( 'Documentation', 'wp-user-frontend' ) }
                        className={ cn( 'mr-4 inline-flex size-10.5 items-center justify-center rounded-full border border-solid border-gray-100 bg-white text-gray-500 no-underline hover:bg-slate-100 hover:text-gray-700 focus:text-gray-700 focus:shadow-none', SHADOW ) }
                    >
                        <svg className="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                            <circle cx="10" cy="10" r="7.5" />
                            <path d="M7.9 7.6a2.2 2.2 0 0 1 4.2.9c0 1.5-2.1 1.9-2.1 3.1M10 14.2h.01" />
                        </svg>
                    </a>
                ) }
                { /* What's New: Headway puts its badge in here; styled as a dot (pui.css, as WP Project Manager). */ }
                <span
                    id="wpuf-headway-icon"
                    role="button"
                    tabIndex={ 0 }
                    data-wpuf-tip={ __( "What's New", 'wp-user-frontend' ) }
                    aria-label={ __( "What's New", 'wp-user-frontend' ) }
                    onClick={ toggleHeadway }
                    onKeyDown={ ( event ) => ( 'Enter' === event.key || ' ' === event.key ) && ( event.preventDefault(), toggleHeadway( event ) ) }
                    className={ cn( 'wpuf-headway-trigger relative mr-3 inline-flex size-10.5 shrink-0 cursor-pointer items-center justify-center rounded-full border border-solid border-gray-100 bg-white text-gray-500 hover:bg-slate-100 hover:text-gray-700', SHADOW ) }
                >
                    <Megaphone className="pointer-events-none size-4.5" aria-hidden="true" />
                </span>
                { /* Icon buttons like What's New (owner 2026-12-08): the names are tooltips and accessible names. */ }
                <a
                    className={ cn( ICON_BUTTON, SHADOW, 'wpuf-feedback-link mr-3 border-gray-100 bg-white text-amber-500 hover:bg-slate-100 hover:text-amber-600 focus:text-amber-600' ) }
                    target="_blank"
                    rel="noreferrer"
                    href={ IDEAS_URL }
                    data-wpuf-tip={ __( 'Submit Ideas', 'wp-user-frontend' ) }
                    aria-label={ __( 'Submit Ideas', 'wp-user-frontend' ) }
                >
                    <Lightbulb className="pointer-events-none size-4.5" aria-hidden="true" />
                </a>
                { supportUrl && (
                    <a
                        href={ supportUrl }
                        target="_blank"
                        rel="noreferrer"
                        data-wpuf-tip={ __( 'Support', 'wp-user-frontend' ) }
                        data-wpuf-tip-end=""
                        aria-label={ __( 'Support', 'wp-user-frontend' ) }
                        className={ cn( ICON_BUTTON, SHADOW, 'border-primary bg-primary text-white hover:bg-[#10b981] hover:text-white focus:bg-[#10b981] focus:text-white' ) }
                    >
                        <Headset className="pointer-events-none size-4.5" aria-hidden="true" />
                    </a>
                ) }
            </div>
        </div>
        </>
    );
}
