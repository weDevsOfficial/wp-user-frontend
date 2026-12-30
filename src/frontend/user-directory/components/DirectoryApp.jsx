/**
 * One `[wpuf_user_listing]` on the page: the list or a member's profile,
 * switched in place (no reloads). The URL follows every step so a reload
 * or a shared link opens the same view: list pages and profiles are
 * history entries (Back / Forward work), typing a search and switching a
 * profile tab only replace the current entry.
 *
 * @since WPUF_SINCE
 */
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef } from '@wordpress/element';

import { layoutClasses, layoutOf } from '../layouts';
import { syncPageTitle } from '../pageTitle';
import { store } from '../store';
import { listUrl, profileUrl } from '../urls';
import MemberList from './MemberList';
import Profile from './Profile';

const NO_QUERY = { search: '', search_by: '', orderby: '', order: '', page: 1, az_letter: '', wpuf_tag: '', facets: {}, view: '' };

/**
 * @param {Object} props
 * @param {string} props.mountKey Store slice key (the root's id).
 * @param {Object} props.boot     Boot data (Frontend_User_Directory::boot()).
 */
export default function DirectoryApp( { mountKey, boot } ) {
    const slice = useSelect( ( select ) => select( store ).getSlice( mountKey ), [ mountKey ] );
    const { loadMembers, openProfile, closeProfile, setTab, loadTab } = useDispatch( store );
    const root = useRef( null );
    // The card a profile was opened from: back on the list, the keyboard returns to it.
    const opened = useRef( '' );

    useEffect( () => {
        if ( slice.profile || ! slice.members || ! opened.current || ! root.current ) {
            return;
        }

        const link = [ ...root.current.querySelectorAll( 'a[href]' ) ].find( ( a ) => a.getAttribute( 'href' ) === opened.current );

        opened.current = '';
        link?.focus( { preventScroll: true } );
    }, [ slice.profile, slice.members ] );

    const isProfile = !! slice.profile;

    // The icons of the About fields load with the first member that opens.
    useEffect( () => {
        Object.entries( isProfile ? boot.iconStyles || {} : {} ).forEach( ( [ handle, href ] ) => {
            if ( ! document.getElementById( `${ handle }-css` ) ) {
                document.head.appendChild( Object.assign( document.createElement( 'link' ), { id: `${ handle }-css`, rel: 'stylesheet', href } ) );
            }
        } );
    }, [ boot.iconStyles, isProfile ] );

    useEffect( () => syncPageTitle( boot.pageTitle, isProfile, document.getElementById( mountKey ) ), [ boot.pageTitle, isProfile, mountKey ] );

    const query = { ...NO_QUERY, ...slice.query };

    // PHP sends an empty facets map as a list.
    if ( Array.isArray( query.facets ) ) {
        query.facets = {};
    }

    const { links, browse } = boot;
    // Pro's Grid / List switch: "list" draws a grid directory as the table, once a page with its columns is in.
    const columns = slice.members?.columns || boot.columns || [];
    const grid = layoutOf( boot.gridLayout || boot.layout, boot.pro );
    // The list keeps the directory's own colour, so switching views does not recolour the page.
    // The Grid / List switch's list: the table in the grid's colour and avatar shape (a square
    // grid stays square), its photos at a row's size (`switched`, MemberList).
    const layout = 'list' === query.view && columns.length && 'table' !== grid.kind
        ? { ...layoutOf( 'layout-1', boot.pro ), tone: grid.tone, avatar: grid.avatar, switched: true }
        : grid;

    const remember = ( view, url, replace = false, extra = {} ) => {
        const state = { wpufUd: mountKey, view, query, ...extra };

        window.history[ replace ? 'replaceState' : 'pushState' ]( state, '', url );
    };

    const toTop = () => {
        const top = root.current?.getBoundingClientRect().top;

        if ( top < 0 ) {
            root.current.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
        }
    };

    // The first entry knows its view, so Back from a later step lands right.
    useEffect( () => {
        const state = slice.profile
            ? { wpufUd: mountKey, view: 'profile', query, member: slice.profile, tab: slice.tab }
            : { wpufUd: mountKey, view: 'list', query };

        window.history.replaceState( state, '', window.location.href );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [] );

    // Back / Forward between this directory's steps.
    useEffect( () => {
        const onPop = ( event ) => {
            const state = event.state;

            if ( ! state || state.wpufUd !== mountKey ) {
                return;
            }

            if ( 'profile' === state.view ) {
                openProfile( mountKey, state.member, state.tab || '' );
                return;
            }

            closeProfile( mountKey );
            loadMembers( mountKey, state.query || NO_QUERY );
        };

        window.addEventListener( 'popstate', onPop );

        return () => window.removeEventListener( 'popstate', onPop );
    }, [ mountKey, openProfile, closeProfile, loadMembers ] );

    const onQuery = ( patch, { typing = false } = {} ) => {
        const next = { ...query, ...patch };

        loadMembers( mountKey, next );
        window.history[ typing ? 'replaceState' : 'pushState' ]( { wpufUd: mountKey, view: 'list', query: next }, '', listUrl( links, next, browse ) );

        if ( patch.page ) {
            toTop();
        }
    };

    const onOpen = ( member ) => {
        opened.current = profileUrl( links, member, query, browse );
        openProfile( mountKey, member );
        remember( 'profile', profileUrl( links, member, query, browse ), false, { member, fromList: true } );
        toTop();
    };

    const onBack = () => {
        // Came from the list: step back so the history stays one entry deep.
        if ( window.history.state?.fromList ) {
            window.history.back();
            return;
        }

        closeProfile( mountKey );
        remember( 'list', listUrl( links, query, browse ) );

        if ( ! slice.members ) {
            loadMembers( mountKey, query );
        }

        toTop();
    };

    const onTab = ( tab ) => {
        setTab( mountKey, tab );
        remember( 'profile', profileUrl( links, slice.profile, query, browse, tab === slice.profile.tabs?.[ 0 ]?.key ? '' : tab ), true, { member: slice.profile, tab, fromList: !! window.history.state?.fromList } );
    };

    const onPage = useCallback( ( tab, page ) => loadTab( mountKey, tab, page ), [ mountKey, loadTab ] );

    // A profile's tag chip: the directory filtered to that tag (the classic tag link).
    const tagQuery = ( slug ) => ( { ...NO_QUERY, wpuf_tag: slug } );
    const onTag = ( slug ) => {
        const next = tagQuery( slug );

        closeProfile( mountKey );
        loadMembers( mountKey, next );
        window.history.pushState( { wpufUd: mountKey, view: 'list', query: next }, '', listUrl( links, next, browse ) );
        toTop();
    };

    return (
        <div ref={ root } className={ `wpuf-ud ${ layoutClasses( layout ) } wpuf-ud--profile-${ boot.profileLayout }` }>
            { /* List and profile swap with the frontend's page-change fade. */ }
            <div key={ slice.profile ? 'profile' : 'list' } className="wpuf-page-enter">
                { slice.profile ? (
                    <Profile mountKey={ mountKey } slice={ slice } layoutKey={ boot.profileLayout } backHref={ listUrl( links, query, browse ) } onBack={ onBack } onTab={ onTab } onPage={ onPage } tagHref={ ( slug ) => listUrl( links, tagQuery( slug ), browse ) } onTag={ onTag } />
                ) : (
                    <MemberList
                        boot={ boot }
                        layout={ layout }
                        slice={ { ...slice, query } }
                        hrefOf={ ( member ) => profileUrl( links, member, query, browse ) }
                        pageHref={ ( page ) => listUrl( links, { ...query, page }, browse ) }
                        onQuery={ onQuery }
                        onReset={ () => onQuery( { search: '', search_by: '', orderby: browse.orderby, order: browse.order, page: 1 } ) }
                        onOpen={ onOpen }
                        onRetry={ () => loadMembers( mountKey, query ) }
                        tagHref={ ( slug ) => listUrl( links, tagQuery( slug ), browse ) }
                        onTag={ onTag }
                    />
                ) }
            </div>
        </div>
    );
}
