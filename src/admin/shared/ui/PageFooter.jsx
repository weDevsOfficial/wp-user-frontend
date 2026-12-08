/**
 * Page footer of the WPUF admin screens (FlyHR AppFooter, owner 2026-10-04,
 * design.md D26): a white band at the bottom of the gray page with the WP
 * User Frontend wordmark centered (20px, 70% opacity). Spans the screen
 * root's 20px side padding like PageHeader, 24px below the content (FlyHR's
 * panel padding); `mt-auto` keeps it at the bottom of a PageShell. WordPress's own #wpfooter is hidden on these screens.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';
import { cn } from '@wedevs/plugin-ui';

import { useBoot } from '../hooks';

/**
 * @param {Object} props
 * @param {*}      [props.children] A small line under the logo (e.g. a classic view link).
 */
export default function PageFooter( { children, className, classic, classicArgs } ) {
    const boot = useBoot();
    // ADR 0010: the way to the classic UI (one choice for the whole site), as WP ERP's app footer.
    // A screen with a classic version names it; any other screen switches the site and lands on
    // its route's old page (the classic page when there is one, else the same screen).
    const classicBase = classic && boot.classicUrls ? boot.classicUrls[ classic ] : '';
    const siteUrl = ! classic && boot.siteSwitchUrl ? addQueryArgs( boot.siteSwitchUrl, { wpuf_ui_back: routePage( boot ) } ) : '';
    const classicUrl = ( classicBase && classicArgs ? addQueryArgs( classicBase, classicArgs ) : classicBase ) || siteUrl;

    // The wrapper keeps FlyHR's 24px gap (its main panel's bottom padding)
    // between the content and the footer, and pushes it to the bottom. Layout
    // is inline: a screen's stylesheet only has the classes its own sources use.
    return (
        <div className={ cn( 'pt-6', className ) } style={ { marginTop: 'auto', paddingTop: '24px' } }>
            <footer
                data-wpuf-ui=""
                data-wpuf-bleed=""
                className="wpuf-page-footer relative -ml-5 w-[calc(100%+40px)] flex flex-col flex-wrap items-center justify-center gap-2 bg-white px-5 py-6"
            >
                { boot.assetUrl && (
                    <img
                        src={ boot.assetUrl + '/images/onboarding-logo.svg' }
                        alt={ __( 'WP User Frontend', 'wp-user-frontend' ) }
                        className="h-5 w-auto opacity-70"
                        height="20"
                    />
                ) }
                { children && <p className="m-0 text-xs text-gray-500">{ children }</p> }
                { classicUrl && (
                    // Right edge of the footer, centred on the logo row: the footer keeps its height.
                    <a
                        className="wpuf-switch-classic inline-block py-1 text-xs text-gray-500 no-underline hover:text-gray-700 hover:underline focus:text-gray-700 focus:shadow-none sm:absolute sm:right-5 sm:top-1/2 sm:-translate-y-1/2"
                        href={ classicUrl }
                    >
                        { ! classicBase && 'classic' === boot.siteUi
                            ? __( 'Switch back to the new design', 'wp-user-frontend' )
                            : __( 'Switch to the classic screens', 'wp-user-frontend' ) }
                    </a>
                ) }
            </footer>
        </div>
    );
}

/**
 * The old page URL of the app route on screen (its params filled in), or the
 * current URL outside the app / for an unknown route.
 *
 * @param {Object} boot Boot payload (`app.routes` inside the admin app).
 *
 * @return {string} Admin URL.
 */
function routePage( boot ) {
    const routes = ( boot.app && boot.app.routes ) || [];
    const path = window.location.hash.replace( /^#/, '' ).split( '?' )[ 0 ];

    for ( const route of routes ) {
        const keys = [];
        const pattern = new RegExp( '^' + route.path.replace( /:([A-Za-z_]+)/g, ( m, key ) => {
            keys.push( key );

            return '([^/]+)';
        } ) + '$' );
        const match = path ? path.match( pattern ) : null;

        if ( match && route.page ) {
            return route.page.replace( /:([A-Za-z_]+)/g, ( m, key ) => encodeURIComponent( match[ keys.indexOf( key ) + 1 ] || '' ) );
        }
    }

    return window.location.href;
}

/**
 * Minimum height that makes an element reach the bottom of the window, so a
 * short screen still has its footer at the bottom. Only the window counts:
 * the page then follows its content; with a WordPress admin menu longer than
 * the window (other plugins' items) it reaches the menu's end, so the footer
 * sits at the page end at its own height. Notices above the element take their part. Follows menu fold /
 * responsive changes (body class) and window resizes.
 *
 * @param {Object} ref Ref of the element.
 *
 * @return {number} Minimum height in px (0 until measured).
 */
export function usePageFillHeight( ref ) {
    const [ minHeight, setMinHeight ] = useState( 0 );

    useEffect( () => {
        const update = () => {
            if ( ! ref.current ) {
                return;
            }

            // The window, or WordPress's admin menu when it runs longer (other plugins'
            // items): the footer then sits at the page end at its own height instead of
            // a white band below it (the menu is hidden in the plugin menu mode).
            const menu = document.getElementById( 'adminmenuwrap' );
            const menuBottom = menu && menu.offsetHeight ? menu.getBoundingClientRect().bottom + window.scrollY : 0;
            const pageHeight = Math.max( window.innerHeight, menuBottom );
            const top = ref.current.getBoundingClientRect().top + window.scrollY;

            setMinHeight( Math.max( 0, Math.floor( pageHeight - top ) ) );
        };

        update();
        window.addEventListener( 'resize', update );
        const observer = new window.MutationObserver( update );
        observer.observe( document.body, { attributes: true, attributeFilter: [ 'class' ] } );
        const menu = document.getElementById( 'adminmenuwrap' );
        const menuSize = window.ResizeObserver && menu ? new window.ResizeObserver( update ) : null;
        menuSize?.observe( menu );

        return () => {
            window.removeEventListener( 'resize', update );
            observer.disconnect();
            menuSize?.disconnect();
        };
    }, [ ref ] );

    return minHeight;
}

/**
 * Full-height column for a screen (FlyHR shell): header, content, footer at
 * the bottom of the page even when the content is short. Used by every React
 * screen (forms lists, builder, subscriptions, settings).
 *
 * @param {Object} props
 * @param {*}      props.children Header, content and PageFooter.
 */
export function PageShell( { children, className } ) {
    const ref = useRef( null );
    const minHeight = usePageFillHeight( ref );

    return (
        <div ref={ ref } className={ className } style={ { display: 'flex', flexDirection: 'column', minHeight: minHeight ? `${ minHeight }px` : 'calc(100vh - 32px)' } }>
            { children }
        </div>
    );
}
