/**
 * The profile tabs (About, Posts, Files, Comments, in the directory's order
 * and labels): a keyboard tablist (arrows, Home, End), one panel at a time,
 * each tab's page loaded the first time it opens.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { ServerHtml, SkeletonLines, loadAssets } from '@wpuf/frontend-kit';

import AboutTab from './tabs/AboutTab';
import CommentsTab from './tabs/CommentsTab';
import FilesTab from './tabs/FilesTab';
import PostsTab from './tabs/PostsTab';

const PANELS = { posts: PostsTab, comments: CommentsTab, file: FilesTab };

/**
 * A server-built panel (Pro's Activity): its scripts and sheets first, then the markup.
 *
 * @param {Object} props
 * @param {string} props.html   Markup.
 * @param {Object} props.assets { scripts, styles } (Account_Service::assets_since()).
 */
function SectionPanel( { html, assets } ) {
    const [ ready, setReady ] = useState( false );

    useEffect( () => {
        let live = true;

        loadAssets( assets || {} ).then( () => live && setReady( true ) );

        return () => {
            live = false;
        };
    }, [ assets ] );

    // A tab's hook output: its scripts run, as on the classic profile.
    return ready ? <ServerHtml html={ html } scripts /> : <SkeletonLines lines={ 4 } />;
}

/**
 * @param {Object}   props
 * @param {Object}   props.profile Profile data (tabs, about).
 * @param {Object}   props.slice   Store slice (tab, tabs).
 * @param {Function} props.onTab   ( tab ) => void
 * @param {Function} props.onPage  ( tab, page ) => void
 */
export default function ProfileTabs( { profile, slice, onTab, onPage } ) {
    const tabs = profile.tabs || [];
    const active = tabs.some( ( tab ) => tab.key === slice.tab ) ? slice.tab : tabs[ 0 ]?.key;
    const buttons = useRef( {} );
    const state = slice.tabs[ active ];

    // A data tab loads its first page when it opens.
    useEffect( () => {
        if ( PANELS[ active ] && ! state ) {
            onPage( active, 1 );
        }
    }, [ active, state, onPage ] );

    if ( ! tabs.length ) {
        return null;
    }

    const move = ( event, index ) => {
        const last = tabs.length - 1;
        const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: last }[ event.key ];

        if ( undefined === next ) {
            return;
        }

        event.preventDefault();

        const tab = tabs[ ( next + tabs.length ) % tabs.length ];

        onTab( tab.key );
        buttons.current[ tab.key ]?.focus();
    };

    const Panel = PANELS[ active ];

    return (
        <div className="wpuf-ud-tabs">
            <div className="wpuf-ud-tabs__nav" role="tablist">
                { tabs.map( ( tab, index ) => (
                    <button
                        key={ tab.key }
                        ref={ ( node ) => ( buttons.current[ tab.key ] = node ) }
                        type="button"
                        role="tab"
                        id={ `wpuf-ud-tab-${ profile.id }-${ tab.key }` }
                        aria-controls={ `wpuf-ud-panel-${ profile.id }-${ tab.key }` }
                        aria-selected={ tab.key === active }
                        tabIndex={ tab.key === active ? 0 : -1 }
                        className={ tab.key === active ? 'is-active' : '' }
                        onClick={ () => onTab( tab.key ) }
                        onKeyDown={ ( event ) => move( event, index ) }
                    >
                        { tab.label }
                    </button>
                ) ) }
            </div>

            <div className="wpuf-ud-tabs__panel" role="tabpanel" id={ `wpuf-ud-panel-${ profile.id }-${ active }` } aria-labelledby={ `wpuf-ud-tab-${ profile.id }-${ active }` }>
                { Panel && <Panel title={ tabs.find( ( tab ) => tab.key === active )?.label } state={ state } onPage={ ( page ) => onPage( active, page ) } /> }
                { 'about' === active && <AboutTab profile={ profile } /> }
                { /* Server-built panels (Pro's Activity) arrive as HTML in profile.sections. */ }
                { ! Panel && 'about' !== active && profile.sections?.[ active ] && <SectionPanel html={ profile.sections[ active ] } assets={ profile.assets } /> }
            </div>
        </div>
    );
}
