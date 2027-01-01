/**
 * Entry point for the React Settings app.
 *
 * Renders the redesigned WPUF settings screen. Reads/writes settings through
 * the wpuf/v1/settings REST endpoint, which persists to the exact same option
 * keys + field names the legacy settings screen used (storage parity).
 */
import { createRoot } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { useEffect, useState, useCallback, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Save, SearchX, X } from 'lucide-react';

import { request } from '@wpuf/api';
import { Button, EmptyState, Notice, PageFooter, PageHeader, PageShell, SkeletonBar, Tabs, WpufProviders, notify } from '@wpuf/components';
import SettingsNav from './components/settings/SettingsNav';
import SettingsSection, { PROVIDER_SECTIONS } from './components/settings/SettingsSection';
import { stripTags } from './components/settings/utils';
import UnsavedChanges from './components/settings/UnsavedChanges';
import MessageModal from './components/settings/MessageModal';
import ErrorBoundary from './components/settings/ErrorBoundary';
import ModuleOff from './components/settings/ModuleOff';
import { OPEN_SECTION_EVENT, openSettingsSection } from './components/settings/navigate';

// Register the store.
import './stores/settings';
import { STORE_NAME } from './stores/settings/constants';
import { addRouteGuard, getRouteQuery, inApp, onRouteQuery, registerScreen, setRouteQuery } from '../../app/client';
import focusSetting from './focusSetting';

// The `?field=` link is used up once its setting was shown.
const clearField = () => setRouteQuery( { field: null } );

// REST calls go through `@wpuf/api` (api/settings.js), which wraps core's
// window.wp.apiFetch: REST root and nonce come from core, no extra middleware.

// Closed on this page load: the boot data still says "show" when the route opens again.
let designNoticeClosed = false;

const SettingsApp = () => {
    const { ia, sections, fields, activeTab, isLoading, isSaving, isDirty, error, search } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            ia: store.getIa(),
            sections: store.getSections(),
            fields: store.getFields(),
            activeTab: store.getActiveTab(),
            isLoading: store.isLoading(),
            isSaving: store.isSaving(),
            isDirty: store.isDirty(),
            error: store.getError(),
            search: store.getSearch(),
        };
    }, [] );

    const { setActiveTab, setSearch, save, discard, loadSettings, setError } = useDispatch( STORE_NAME );

    const boot = window.wpuf_settings || {};
    // The way back to the classic UI for the whole site (Ui_Switch), from the admin boot.
    const adminBoot = ( 'undefined' !== typeof window && window.wpufAdmin ) || {};
    const classicSwitchUrl = 'classic' !== adminBoot.siteUi && adminBoot.siteSwitchUrl
        ? `${ adminBoot.siteSwitchUrl }${ adminBoot.siteSwitchUrl.includes( '?' ) ? '&' : '?' }wpuf_ui_back=${ encodeURIComponent( 'admin.php?page=wpuf-settings' ) }`
        : '';
    const [ designNotice, setDesignNotice ] = useState( !! adminBoot.designNotice && ! designNoticeClosed );
    const toggleDesignNotice = ( show ) => {
        designNoticeClosed = ! show;
        setDesignNotice( show );
    };
    const settingsArea = useRef( null );
    const closeDesignNotice = () => {
        // The button that has the focus goes away: keyboard users go on at the settings, not at the top of the page.
        settingsArea.current?.focus();
        toggleDesignNotice( false );
        request( '/wpuf/v1/admin/notices/design/dismiss', { method: 'POST' } ).catch( () => {
            toggleDesignNotice( true );
            notify( __( 'The notice could not be closed. Please try again.', 'wp-user-frontend' ), 'error' );
        } );
    };
    const [ pendingTab, setPendingTab ] = useState( null );
    const legacyOnly = Array.isArray( boot.legacy_only ) ? boot.legacy_only : [];
    const [ activeSub, setActiveSub ] = useState( null );
    // Save feedback: the toast every other admin screen shows (was an inline "Saved" chip).
    const handleSave = useCallback( async () => {
        if ( await save() ) {
            notify( __( 'Settings saved.', 'wp-user-frontend' ) );
        }
    }, [ save ] );

    const sectionTitle = ( id ) => {
        const s = sections.find( ( x ) => x.id === id );
        return s ? stripTags( s.title ) : id;
    };

    const didInit = useRef( false );

    // Load the settings payload once on mount.
    useEffect( () => {
        loadSettings();
    }, [ loadSettings ] );

    // Restore the active tab + sub-tab from the URL once the IA loads (so a
    // refresh / shared link lands on the same tab); fall back to the first tab.
    useEffect( () => {
        if ( didInit.current || ! ia.length ) {
            return;
        }
        const query = getRouteQuery();
        let urlTab = query.tab || null;
        let urlSub = query.sub || null;

        // Links from the classic screen point at a section, by hash
        // (`#wpuf_ai`, `#/ai`) or as `?tab=wpuf_payment`: open the tab that
        // holds that section, on that section. In the admin app the old
        // fragment arrives as the route's `hash` query.
        const hash = ( inApp() ? query.hash || '' : window.location.hash ).replace( /^#?\/?/, '' );
        const target = ( urlTab && ! ia.find( ( t ) => t.id === urlTab ) && urlTab ) || ( ! urlTab && hash ) || '';
        if ( target ) {
            const section = target.startsWith( 'wpuf_' ) || target === 'n8n' ? target : `wpuf_${ target }`;
            const owner = ia.find( ( t ) => Array.isArray( t.sections ) && t.sections.includes( section ) );
            if ( owner ) {
                urlTab = owner.id;
                urlSub = section;
            } else if ( ia.find( ( t ) => t.id === target ) ) {
                urlTab = target;
            }
        }

        const restoredTab = ( urlTab && ia.find( ( t ) => t.id === urlTab ) ) || ia[ 0 ];
        setActiveTab( restoredTab.id );

        // Only restore the sub-tab if it actually belongs to the restored tab,
        // so a stale/hand-edited `?sub=` doesn't show an empty panel.
        if ( urlSub && Array.isArray( restoredTab.sections ) && restoredTab.sections.includes( urlSub ) ) {
            setActiveSub( urlSub );
        }
        didInit.current = true;

        // A link to one setting (`?field=<name>`): show it once its tab renders.
        if ( query.field ) {
            focusSetting( String( query.field ), clearField );
        }
    }, [ ia, setActiveTab ] );

    // Reflect the active tab + sub-tab in the URL (replaceState — no reload, no
    // history spam) so the selection survives a refresh.
    useEffect( () => {
        if ( ! didInit.current || ! activeTab ) {
            return;
        }
        setRouteQuery( { tab: activeTab, sub: activeSub || null, hash: null } );
    }, [ activeTab, activeSub ] );

    // In the admin app, leaving the route with unsaved edits asks first (the
    // same dialog as switching tabs).
    const dirtyRef = useRef( isDirty );
    dirtyRef.current = isDirty;
    const activeTabRef = useRef( activeTab );
    activeTabRef.current = activeTab;
    const [ pendingLeave, setPendingLeave ] = useState( null );

    useEffect(
        () => addRouteGuard( () => ( dirtyRef.current ? new Promise( ( resolve ) => setPendingLeave( { resolve } ) ) : true ) ),
        []
    );

    // Warn before leaving the page with unsaved changes.
    useEffect( () => {
        const handler = ( e ) => {
            if ( isDirty ) {
                e.preventDefault();
                e.returnValue = '';
            }
        };
        window.addEventListener( 'beforeunload', handler );
        return () => window.removeEventListener( 'beforeunload', handler );
    }, [ isDirty ] );

    // Intercept tab switches when there are unsaved edits.
    const handleSelectTab = useCallback(
        ( tabId ) => {
            // Clicking a tab exits an active search to that tab.
            setSearch( '' );
            if ( tabId === activeTab ) {
                return;
            }
            if ( isDirty ) {
                setPendingTab( { tab: tabId, sub: null } );
                return;
            }
            // Real user tab switch — start the new tab at its first sub-tab.
            setActiveSub( null );
            setActiveTab( tabId );
        },
        [ activeTab, isDirty, setActiveTab, setSearch ]
    );

    // The route's `tab` changed from outside (address bar, a link to another
    // tab): follow it like a tab click, so unsaved edits still ask first.
    const selectTabRef = useRef( handleSelectTab );
    selectTabRef.current = handleSelectTab;
    useEffect(
        () => onRouteQuery( ( query ) => {
            if ( query.tab && ia.find( ( t ) => t.id === query.tab ) ) {
                selectTabRef.current( query.tab );
            } else if ( query.tab ) {
                // A section id (`?tab=wpuf_my_account`), as on the first load.
                openSettingsSection( query.tab.startsWith( 'wpuf_' ) || 'n8n' === query.tab ? query.tab : `wpuf_${ query.tab }` );
            }

            if ( query.field ) {
                focusSetting( String( query.field ), clearField );
            }
        } ),
        [ ia ]
    );

    // A note or search result asked for a section: open its tab on it.
    useEffect( () => {
        const open = ( event ) => {
            const section = event.detail && event.detail.section;
            const owner = ia.find( ( t ) => ( t.sections || [] ).includes( section ) || ( t.off || [] ).some( ( o ) => o.id === section ) );

            if ( ! owner ) {
                return;
            }

            setSearch( '' );

            // Another tab with unsaved edits asks first, as a tab click does.
            if ( owner.id !== activeTabRef.current && dirtyRef.current ) {
                setPendingTab( { tab: owner.id, sub: owner.subtabs ? section : null } );
                return;
            }

            setActiveTab( owner.id );
            setActiveSub( owner.subtabs ? section : null );
            window.scrollTo( { top: 0, behavior: 'smooth' } );
        };

        window.addEventListener( OPEN_SECTION_EVENT, open );

        return () => window.removeEventListener( OPEN_SECTION_EVENT, open );
    }, [ ia, setActiveTab, setSearch ] );

    const handleDiscard = useCallback( () => {
        discard();
        if ( pendingTab ) {
            setActiveSub( pendingTab.sub );
            setActiveTab( pendingTab.tab );
        }
        setPendingTab( null );
    }, [ discard, pendingTab, setActiveTab ] );

    // Staying: the URL shows the open tab again (a link or the address bar may
    // have moved it to the tab that was asked for).
    const handleContinue = useCallback( () => {
        setPendingTab( null );
        setRouteQuery( { tab: activeTab, sub: activeSub || null, hash: null } );
    }, [ activeTab, activeSub ] );

    const currentTab = ia.find( ( t ) => t.id === activeTab ) || ia[ 0 ];
    // Sections of switched-off Pro modules (IA `off`): a sub-tab / tab with a notice.
    const offSections = ( currentTab && currentTab.off ) || [];
    const subtabIds = currentTab ? [ ...( currentTab.sections || [] ), ...offSections.map( ( o ) => o.id ) ] : [];
    const currentSub = activeSub || subtabIds[ 0 ];
    const offShown = ! ( search && search.trim() ) && offSections.find( ( o ) => o.id === ( currentTab.subtabs ? currentSub : subtabIds[ 0 ] ) );
    // The tab that holds a section, for the search results' "Tab › Section" line.
    const ownerTitle = ( sid ) => {
        const owner = ia.find( ( t ) => ( t.sections || [] ).includes( sid ) );

        return owner ? owner.title : '';
    };

    // Global search: when a term is entered, search across EVERY section (not just
    // the active tab), so e.g. "social" finds the Social Login fields under
    // Login & Registration. Each SettingsSection renders null when it has no
    // matching field, so only sections with hits appear.
    const searching = !! ( search && search.trim() );
    const searchTerm = searching ? search.trim().toLowerCase() : '';
    const allSectionIds = [ ...new Set( ia.flatMap( ( t ) => t.sections || [] ) ) ];
    const renderedSections = searching
        ? allSectionIds
        : ( currentTab
            ? ( currentTab.sections || [] ).filter(
                ( sectionId ) => ! offShown && ( ! currentTab.subtabs || currentSub === sectionId )
            )
            : [] );

    // Whether any section has a field / title matching the search (coarse — used
    // only to decide between rendering results vs the empty state).
    const searchHasResults = ! searching || allSectionIds.some( ( sid ) => {
        const secFields = fields[ sid ] || [];
        if ( secFields.some( ( f ) =>
            `${ f.label || '' } ${ f.desc || '' } ${ f.name || '' }`.toLowerCase().includes( searchTerm )
        ) ) {
            return true;
        }
        // Provider sections can match on the provider's display name/key (e.g.
        // "facebook" / "vonage") even when no field label contains it — mirror
        // SettingsSection/ProviderTabs so the empty state isn't shown falsely.
        const providers = PROVIDER_SECTIONS[ sid ];
        if ( providers && providers.some( ( p ) =>
            ( p.label || '' ).toLowerCase().includes( searchTerm ) || ( p.key || '' ).toLowerCase().includes( searchTerm )
        ) ) {
            return true;
        }
        const sec = sections.find( ( s ) => s.id === sid );
        return sec && stripTags( sec.title ).toLowerCase().includes( searchTerm );
    } );

    return (
        <PageShell className="wpuf-settings-screen">
            <PageHeader
                utm="wpuf-settings"
                supportUrl={ boot.support_url || undefined }
            />

            { classicSwitchUrl && designNotice && (
                <Notice
                    tone="info"
                    className="mt-6"
                    title={ __( 'You are using the new User Frontend design', 'wp-user-frontend' ) }
                >
                    { /* Not the `action` prop: two buttons do not fit beside the text on a phone, so they wrap below it. */ }
                    <div className="flex w-full flex-wrap items-start gap-3">
                        <div className="min-w-0 flex-[1_1_15rem]">
                            { __( 'If something does not work as before, switch the whole site back to the classic design in one click while we fix it. Your forms, users and data stay the same, and you can switch again at any time.', 'wp-user-frontend' ) }
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <Button variant="secondary" size="sm" href={ classicSwitchUrl }>{ __( 'Switch to the classic design', 'wp-user-frontend' ) }</Button>
                            <Button variant="icon" size="sm" aria-label={ __( 'Dismiss this notice', 'wp-user-frontend' ) } onClick={ closeDesignNotice }>
                                <X className="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    </div>
                </Notice>
            ) }

            { isLoading ? (
                <div className="pt-6 pb-6">
                    <div role="status" aria-busy="true" className="flex gap-8 rounded-lg border border-gray-200 bg-white p-8 shadow-xs">
                        {/* Left nav skeleton */}
                        <div className="w-[280px] shrink-0 [&>:not([hidden])~:not([hidden])]:mt-3 [&>:not([hidden])~:not([hidden])]:mb-0">
                            <SkeletonBar className="h-9 bg-gray-100" />
                            { Array.from( { length: 8 } ).map( ( _, i ) => (
                                <SkeletonBar key={ i } className="h-9 bg-gray-100" />
                            ) ) }
                        </div>
                        {/* Content skeleton */}
                        <div className="min-w-0 flex-1 border-l border-gray-200 pl-8">
                            <SkeletonBar className="h-7 w-44 rounded-sm" />
                            <div className="my-8 border-b border-gray-200" />
                            <div className="[&>:not([hidden])~:not([hidden])]:mt-6 [&>:not([hidden])~:not([hidden])]:mb-0">
                                { Array.from( { length: 5 } ).map( ( _, i ) => (
                                    <div key={ i }>
                                        <SkeletonBar className="mb-2 h-4 w-32 rounded-sm bg-gray-100" />
                                        <SkeletonBar className="h-9 w-full bg-gray-100" />
                                    </div>
                                ) ) }
                            </div>
                        </div>
                    </div>
                </div>
            ) : (
            <div ref={ settingsArea } tabIndex={ -1 } className="pt-6 pb-6 outline-none">
            { /* Settings of other plugins the React screen cannot show (D12). */ }
            { legacyOnly.length > 0 && (
                <Notice
                    role="status"
                    data-settings-notice="classic-only"
                    tone="warning"
                    className="mb-6"
                    title={ __( 'Some settings added by other plugins cannot be edited on this screen:', 'wp-user-frontend' ) }
                >
                    { legacyOnly.join( ', ' ) }
                </Notice>
            ) }

            { error ? (
                <MessageModal
                    title={ __( 'Couldn’t save settings', 'wp-user-frontend' ) }
                    message={ error }
                    tone="error"
                    onClose={ () => setError( null ) }
                />
            ) : null }

            { /* Title row over both columns (FlyHR settings: a fixed page title; the
               section name is the card title). */ }
            <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="mt-0 mb-0 text-2xl! font-bold leading-8 text-gray-900">
                        { searching
                            ? __( 'Search results', 'wp-user-frontend' )
                            : __( 'Settings', 'wp-user-frontend' ) }
                    </h1>
                    { /* Description line as on the other screens (Transactions). */ }
                    <p className="m-0 mt-1 text-sm text-gray-500">
                        { searching
                            ? __( 'Settings that match your search, from every tab.', 'wp-user-frontend' )
                            : __( 'Choose how User Frontend works on your site: posting, accounts, payments, email and integrations.', 'wp-user-frontend' ) }
                    </p>
                </div>
            </div>

            { /* Nav beside the content; stacked above it on phones. */ }
            { /* One card holds the menu rail and the pane, a divider between them (FlyHR settings). */ }
            <div className="flex flex-col rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm md:flex-row md:items-stretch">
                <SettingsNav
                    ia={ ia }
                    // Search results span every tab: no tab is current while searching.
                    activeTab={ searching ? null : activeTab }
                    onSelect={ handleSelectTab }
                    search={ search }
                    onSearch={ setSearch }
                />

                <div className="min-w-0 max-w-full flex-1 p-4 sm:p-6">

                    { ! searching && currentTab && currentTab.notice ? (
                        <Notice tone="warning" className="mb-8">
                            { currentTab.notice }
                        </Notice>
                    ) : null }

                    { ! searching && currentTab && currentTab.subtabs && subtabIds.length > 1 ? (
                        <div className="mb-8" data-settings-subtabs="">
                            <Tabs
                                variant="pill"
                                label={ currentTab.title }
                                tabs={ subtabIds.map( ( sid ) => {
                                    const off = offSections.find( ( o ) => o.id === sid );

                                    return { id: sid, label: off ? off.title : sectionTitle( sid ) };
                                } ) }
                                value={ currentSub }
                                onChange={ setActiveSub }
                            />
                        </div>
                    ) : null }

                    { offShown ? <ModuleOff title={ offShown.title } /> : null }

                    { searching && ! searchHasResults ? (
                        // The shared empty state, in a card like the sections (every no-match screen looks the same).
                        <div className="rounded-[10px] border border-gray-200 bg-white shadow-sm">
                            <EmptyState
                                size="card"
                                icon={ SearchX }
                                showPlus={ false }
                                title={ __( 'No settings found', 'wp-user-frontend' ) }
                                description={ __( 'Try a different keyword.', 'wp-user-frontend' ) }
                                actions={
                                    <Button size="sm" variant="secondary" onClick={ () => setSearch( '' ) }>
                                        { __( 'Clear search', 'wp-user-frontend' ) }
                                    </Button>
                                }
                            />
                        </div>
                    ) : (
                        // A new tab or sub-tab enters with the app's page-change fade (not each search keystroke).
                        <div key={ searching ? 'search' : `${ activeTab }/${ activeSub || '' }` } className="wpuf-page-enter">
                            { renderedSections.map( ( sectionId ) => (
                                <ErrorBoundary key={ sectionId }>
                                    <SettingsSection
                                        sectionId={ sectionId }
                                        tabTitle={ ! searching && currentTab && ! currentTab.subtabs ? currentTab.title : null }
                                        searchTab={ searching ? ownerTitle( sectionId ) : null }
                                    />
                                </ErrorBoundary>
                            ) ) }
                        </div>
                    ) }
                </div>
            </div>
            { /* Save / Cancel: a sticky card at the end of the content, as FlyHR's
                Add Employee form (owner 2026-10-06): it follows the window bottom
                while the section is taller than the window and sits above the
                logo footer, never over it. */ }
            { /* Nothing to save on a search without results or a module-off tab (unless edits are pending). */ }
            { ( ( searchHasResults && renderedSections.length > 0 ) || isDirty ) && (
            <div className="wpuf-settings-actions sticky bottom-0 z-10 mt-6 flex items-center justify-end gap-3 rounded-[10px] border border-gray-200 bg-white px-6 py-4 shadow-[0_-1px_3px_rgba(0,0,0,0.06)]">
                { isDirty ? (
                    <span className="me-auto text-xs text-gray-400">
                        { __( 'Unsaved changes', 'wp-user-frontend' ) }
                    </span>
                ) : null }
                <Button
                    variant="secondary"
                    size="lg"
                    disabled={ ! isDirty || isSaving }
                    onClick={ () => discard() }
                >
                    { __( 'Cancel', 'wp-user-frontend' ) }
                </Button>
                <Button
                    size="lg"
                    busy={ isSaving }
                    disabled={ ! isDirty }
                    onClick={ handleSave }
                >
                    { ! isSaving && <Save size={ 16 } strokeWidth={ 2 } aria-hidden="true" /> }
                    { __( 'Save', 'wp-user-frontend' ) }
                </Button>
            </div>
            ) }
            </div>
            ) }

            <PageFooter classic="wpuf-settings" />


            { pendingTab && (
                <UnsavedChanges
                    onDiscard={ handleDiscard }
                    onContinue={ handleContinue }
                />
            ) }

            { pendingLeave && (
                <UnsavedChanges
                    onDiscard={ () => {
                        discard();
                        pendingLeave.resolve( true );
                        setPendingLeave( null );
                    } }
                    onContinue={ () => {
                        pendingLeave.resolve( false );
                        setPendingLeave( null );
                    } }
                />
            ) }
        </PageShell>
    );
};

/**
 * One settings section with its own Save / Cancel, for a dialog on another
 * screen (the Modules screen's quick setup). Same store, fields and save as
 * the Settings screen; leaving discards unsaved edits.
 *
 * @param {Object}   props
 * @param {string}   props.sectionId Section id (`wpuf_sms`).
 * @param {string[]} [props.only]    Only these fields of the section.
 * @param {Function} [props.onDone]  Called after a save and on Cancel.
 */
const SectionEditor = ( { sectionId, only, onDone } ) => {
    const { sections, isLoading, isSaving, isDirty } = useSelect( ( select ) => {
        const store = select( STORE_NAME );

        return { sections: store.getSections(), isLoading: store.isLoading(), isSaving: store.isSaving(), isDirty: store.isDirty() };
    }, [] );
    const { loadSettings, save, discard } = useDispatch( STORE_NAME );

    useEffect( () => {
        loadSettings();

        return () => discard();
    }, [ loadSettings, discard ] );

    if ( isLoading || ! sections.length ) {
        return (
            <div role="status" aria-busy="true" className="flex flex-col gap-3">
                <SkeletonBar className="h-5 w-48" />
                <SkeletonBar className="h-9 w-full" />
                <SkeletonBar className="h-9 w-full" />
            </div>
        );
    }

    if ( ! sections.some( ( section ) => section.id === sectionId ) ) {
        return <Notice tone="info">{ __( 'This module has nothing to set up here.', 'wp-user-frontend' ) }</Notice>;
    }

    return (
        <div className="wpuf-settings-dialog">
            <ErrorBoundary>
                <SettingsSection sectionId={ sectionId } bare only={ only } />
            </ErrorBoundary>
            <div className="sticky bottom-0 mt-4 flex items-center justify-end gap-3 border-0 border-t border-solid border-gray-200 bg-white pt-4">
                { isDirty && <span className="me-auto text-xs text-gray-400">{ __( 'Unsaved changes', 'wp-user-frontend' ) }</span> }
                <Button variant="secondary" disabled={ isSaving } onClick={ () => {
                    discard();
                    onDone?.();
                } }>
                    { __( 'Cancel', 'wp-user-frontend' ) }
                </Button>
                <Button busy={ isSaving } disabled={ ! isDirty } onClick={ async () => {
                    if ( await save() ) {
                        notify( __( 'Settings saved.', 'wp-user-frontend' ) );
                        onDone?.();
                    }
                } }>
                    { ! isSaving && <Save size={ 16 } strokeWidth={ 2 } aria-hidden="true" /> }
                    { __( 'Save', 'wp-user-frontend' ) }
                </Button>
            </div>
        </div>
    );
};

// Other screens mount one section in their own dialog (Pro's Modules screen):
// window.wpuf.settingsSection.mount( element, 'wpuf_sms', { onDone, only } ).
window.wpuf = window.wpuf || {};
window.wpuf.settingsSection = {
    mount: ( element, sectionId, { onDone, only } = {} ) => {
        const root = createRoot( element );

        root.render(
            <WpufProviders host>
                <SectionEditor sectionId={ sectionId } only={ only } onDone={ onDone } />
            </WpufProviders>
        );

        return () => root.unmount();
    },
};

// On its own page it mounts into #wpuf-settings-root; in the admin app the
// shell mounts it on the settings route (task 5d).
registerScreen( 'settings', [ 'wpuf-settings-root' ], ( container ) => {
    const root = createRoot( container );

    root.render(
        <WpufProviders host>
            <SettingsApp />
        </WpufProviders>
    );

    return () => root.unmount();
} );
