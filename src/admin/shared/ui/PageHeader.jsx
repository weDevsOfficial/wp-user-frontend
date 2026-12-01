/**
 * Page header of the WPUF admin screens (develop look, src/admin/apps/subscriptions/components/Header.jsx):
 * logo, product title, plan + version badges, "Upgrade to PRO" (free only),
 * Headway changelog icon (`#wpuf-headway-icon`, the id the Headway widget
 * attaches to), "Submit Ideas" and "Support".
 * - variant "bleed" (forms lists, subscriptions): the white strip at the top
 *   of the gray page (FlyHR top bar), spanning the screen root's 20px side
 *   padding, 16px inside above and below, 2px bottom border;
 * - variant "card" (settings): white block, 20px padding, 2px bottom border.
 * Data comes from the boot payload (version, proVersion, plan, isPro, assetUrl).
 */
import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';
import { cn } from '@wedevs/plugin-ui';
import { Megaphone } from 'lucide-react';

import { useBoot } from '../hooks';
import { UPGRADE_URL } from './ProBadge';

export const SUPPORT_URL = 'https://wedevs.com/contact/?utm_source=wpuf-subscription';
export const IDEAS_URL = 'https://feedback.wedevs.com/b/user-frontend';

// Plan / version pills on the app's emerald scale (were Tailwind green, develop's look).
const BADGE = 'ml-2 inline-flex items-center rounded-full bg-emerald-50 px-2 py-1 text-xs text-emerald-700 ring-1 ring-inset ring-emerald-600/20';
const SHADOW = 'shadow-[0_1px_2px_0_rgba(0,0,0,0.05)]';
// develop's Ideas link: WordPress body text color (#3c434a), not the link color (measured on develop, 4.1a).
const OUTLINE = 'border border-solid border-gray-100 mr-3 text-center rounded-md px-3 py-1.5 text-[13px] font-semibold text-[#3c434a] no-underline hover:bg-slate-100 hover:text-[#3c434a] focus:bg-slate-100 focus:text-[#3c434a] focus:shadow-none';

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
    const isPro = true === boot.isPro;
    const version = isPro && boot.proVersion ? boot.proVersion : boot.version;
    const plan = isPro ? planLabel( boot.plan ) : '';

    return (
        <div
            data-wpuf-ui=""
            data-wpuf-bleed={ 'card' === variant ? undefined : '' }
            className={ cn(
                'flex justify-between items-center border-0 border-b-2 border-solid border-gray-100',
                'card' === variant ? 'bg-white p-4' : 'w-[calc(100%+40px)] -ml-5 px-5 py-3 bg-white',
                className
            ) }
        >
            <div className="flex min-w-0 justify-start items-center">
                { boot.assetUrl && <img src={ boot.assetUrl + '/images/wpuf-icon-circle.svg' } alt={ __( 'WPUF Icon', 'wp-user-frontend' ) } className="w-9 h-auto mr-3" /> }
                <h2 className="m-0 text-lg leading-6 font-semibold text-[#1d2327]">{ isPro ? __( 'WP User Frontend Pro', 'wp-user-frontend' ) : __( 'WP User Frontend', 'wp-user-frontend' ) }</h2>
                { /* Badges and button texts give way on phones (the header stays one row). */ }
                { plan && <span className={ cn( BADGE, 'hidden sm:inline-flex font-semibold' ) }>{ plan }</span> }
                { version && <span className={ cn( BADGE, 'hidden sm:inline-flex font-medium' ) }>{ 'v' + version }</span> }
                { ! isPro && (
                    <a
                        href={ addQueryArgs( UPGRADE_URL, { utm_source: utm, utm_medium: 'wpuf-header' } ) }
                        target="_blank"
                        rel="noreferrer"
                        className="flex ml-4 rounded-md bg-primary px-3 py-2 text-[13px] font-semibold text-white no-underline hover:bg-[#10b981] hover:text-white focus:text-white focus:shadow-none"
                    >
                        { __( 'Upgrade to PRO', 'wp-user-frontend' ) }
                    </a>
                ) }
            </div>
            <div className="flex shrink-0 justify-end items-center">
                { extra }
                { helpUrl && (
                    <a
                        href={ helpUrl }
                        target="_blank"
                        rel="noreferrer"
                        title={ helpLabel || __( 'Documentation', 'wp-user-frontend' ) }
                        aria-label={ helpLabel || __( 'Documentation', 'wp-user-frontend' ) }
                        className={ cn( 'mr-4 inline-flex size-8 items-center justify-center rounded-full border border-solid border-gray-100 bg-white text-gray-500 no-underline hover:bg-slate-100 hover:text-gray-700 focus:text-gray-700 focus:shadow-none', SHADOW ) }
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
                    title={ __( "What's New", 'wp-user-frontend' ) }
                    aria-label={ __( "What's New", 'wp-user-frontend' ) }
                    onClick={ toggleHeadway }
                    onKeyDown={ ( event ) => ( 'Enter' === event.key || ' ' === event.key ) && ( event.preventDefault(), toggleHeadway( event ) ) }
                    className={ cn( 'wpuf-headway-trigger relative mr-3 inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full border border-solid border-gray-100 bg-white text-gray-500 hover:bg-slate-100 hover:text-gray-700', SHADOW ) }
                >
                    <Megaphone className="pointer-events-none size-4" aria-hidden="true" />
                </span>
                <a className={ cn( OUTLINE, SHADOW, 'wpuf-feedback-link' ) } target="_blank" rel="noreferrer" href={ IDEAS_URL } title={ __( 'Submit Ideas', 'wp-user-frontend' ) }>
                    { '💡' }<span className="hidden sm:inline">{ ' ' + __( 'Submit Ideas', 'wp-user-frontend' ) }</span>
                </a>
                { supportUrl && (
                    <a
                        href={ supportUrl }
                        target="_blank"
                        rel="noreferrer"
                        className={ cn( 'rounded-md text-center bg-primary px-3 py-1.5 text-[13px] font-semibold text-white no-underline hover:bg-[#10b981] hover:text-white focus:bg-[#10b981] focus:text-white', SHADOW ) }
                    >
                        { /* develop: "Support ", two no-break spaces, then a space before the icon; icon only on phones */ }
                        <span className="hidden sm:inline">{ __( 'Support', 'wp-user-frontend' ) + ' \u00a0\u00a0 ' }</span>
                        <span className="dashicons dashicons-businessperson" aria-hidden="true"></span>
                    </a>
                ) }
            </div>
        </div>
    );
}
