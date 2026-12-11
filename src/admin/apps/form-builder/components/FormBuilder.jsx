import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Monitor } from 'lucide-react';
import { dispatch, select, useSelect } from '@wordpress/data';
import { STORE_NAME } from '../store';
import Header from './Header/Header';
import { RegistrationClosedNotice } from './Header/FormUsage';
import Sidebar from './Sidebar/Sidebar';
import BuilderCanvas from './Canvas/BuilderCanvas';
import BuilderDnd from './Dnd/BuilderDnd';
import FormSettings from './Settings/FormSettings';
import useDirtyState from '../hooks/useDirtyState';
import { Button, PageFooter, PageShell } from '@wpuf/components';
import LegacySlot, { getLegacySlots } from '../common/LegacySlot';
import { foldMenu, unfoldMenu } from '../skeleton';
import { getRouteQuery, inApp, setRouteQuery } from '../../../app/client';
import { adminUrl, builderData } from '../utils/boot';

// The three builder columns need about this much room; below it the builder
// asks for a larger screen instead of squeezing (owner 2026-12-01).
const SMALL_SCREEN = '(max-width: 1023px)';

/**
 * Whether the window is narrower than the builder needs (follows resizes).
 *
 * @return {boolean} Small screen.
 */
function useSmallScreen() {
    const [ small, setSmall ] = useState( () => window.matchMedia( SMALL_SCREEN ).matches );

    useEffect( () => {
        const query = window.matchMedia( SMALL_SCREEN );
        const onChange = () => setSmall( query.matches );

        query.addEventListener( 'change', onChange );

        return () => query.removeEventListener( 'change', onChange );
    }, [] );

    return small;
}

/**
 * The builder on a small screen: a card asking for a larger one, with the way
 * back to the forms list.
 */
function SmallScreenNotice() {
    const isProfileForm = builderData().post?.post_type === 'wpuf_profile';
    const formsUrl = inApp()
        ? `#${ isProfileForm ? '/registration-forms' : '/post-forms' }`
        : adminUrl() + ( isProfileForm ? 'admin.php?page=wpuf-profile-forms' : 'admin.php?page=wpuf-post-forms' );

    return (
        <div className="mx-4 mt-6 mb-6 flex flex-col items-center rounded-[10px] border border-solid border-gray-200 bg-white px-6 py-12 text-center shadow-sm" role="status" data-wpuf-builder-small-screen="">
            <span className="flex size-14 items-center justify-center rounded-full bg-emerald-50 text-primary" aria-hidden="true">
                <Monitor size={ 28 } strokeWidth={ 1.75 } />
            </span>
            <h2 className="m-0 mt-5 text-lg font-semibold leading-7 text-gray-900">{ __( 'The form builder needs a larger screen', 'wp-user-frontend' ) }</h2>
            <p className="m-0 mt-2 max-w-md text-sm leading-6 text-gray-500">
                { __( 'Open this form on a computer or widen the window to at least 1024 pixels to add fields and edit the form.', 'wp-user-frontend' ) }
            </p>
            <Button className="mt-6" href={ formsUrl }>{ __( 'Back to forms', 'wp-user-frontend' ) }</Button>
        </div>
    );
}
import { REVEAL_EVENT } from '../hooks/useFormSave';
import PartialEntries from './PartialEntries';

export default function FormBuilder() {
    const { formType } = useSelect( ( select ) => {
        return {
            formType: select( STORE_NAME ).getFormType(),
        };
    }, [] );

    // The open tab lives in the URL (`?tab=settings`), so a reload or a shared
    // link opens the same tab.
    const [ activeTab, setActiveTab ] = useState( () => ( { settings: 'form-settings', partial: 'partial-entries' }[ getRouteQuery().tab ] || 'form-editor' ) );
    const changeTab = ( tab ) => {
        setActiveTab( tab );
        setRouteQuery( { 'form-settings': { tab: 'settings' }, 'partial-entries': { tab: 'partial', section: null } }[ tab ] || { tab: null, section: null } );
    };
    const postId = useSelect( ( select ) => ( select( STORE_NAME ).getPost() || {} ).ID || 0, [] );

    useDirtyState();

    // The Taxonomies palette lists the taxonomies of the chosen post type and
    // follows the Post Type setting as it changes.
    const postType = useSelect( ( select ) => ( select( STORE_NAME ).getSettings() || {} ).post_type || 'post', [] );

    useEffect( () => {
        const taxonomies = ( builderData().wp_post_types || {} )[ postType ];

        dispatch( STORE_NAME ).setPanelSectionFields( 'taxonomies', taxonomies ? Object.keys( taxonomies ) : [] );
    }, [ postType ] );

    // A refused save opens the tab its problem is in (useFormSave revealProblem).
    useEffect( () => {
        const onReveal = ( event ) => changeTab( event.detail.tab );

        window.addEventListener( REVEAL_EVENT, onReveal );

        return () => window.removeEventListener( REVEAL_EVENT, onReveal );
    }, [] ); // eslint-disable-line react-hooks/exhaustive-deps

    // Fields that are not React state (legacy PHP slots: Pro module and
    // integration settings) mark the form dirty when the user edits them, so
    // Save (enabled only with changes) stays available for them.
    useEffect( () => {
        const onEdit = ( event ) => {
            if ( ! event.isTrusted || ! event.target.closest || ! event.target.closest( '#wpuf-form-builder [data-wpuf-legacy-slot]' ) ) {
                return;
            }

            if ( ! select( STORE_NAME ).getIsDirty() ) {
                dispatch( STORE_NAME ).markDirty();
            }
        };

        document.addEventListener( 'input', onEdit, true );
        document.addEventListener( 'change', onEdit, true );

        return () => {
            document.removeEventListener( 'input', onEdit, true );
            document.removeEventListener( 'change', onEdit, true );
        };
    }, [] );

    // The WordPress menu folds to its icon rail while the builder is open, so the
    // canvas gets the room (FlyForms builder layout); it opens again on leave
    // unless the user had it folded already.
    useEffect( () => {
        foldMenu();

        return unfoldMenu;
    }, [] );

    const smallScreen = useSmallScreen();

    if ( smallScreen ) {
        return (
            <PageShell className={ `wpuf-form-builder wpuf-form-builder-${ formType }` }>
                <SmallScreenNotice />
                <PageFooter className="px-5" />
            </PageShell>
        );
    }

    return (
        <PageShell className={ `wpuf-form-builder wpuf-form-builder-${ formType }` }>
            <Header activeTab={ activeTab } onTabChange={ changeTab } />
            <RegistrationClosedNotice />

            { activeTab === 'form-editor' && (
                // One drag-and-drop context for the palette and the canvas (D16).
                <BuilderDnd>
                    { /* Three white cards on the gray page, detached by the same 12px gap as the header
                         above (owner 2026-11-30; was one card with inner borders). Rings, not borders,
                         so the stage keeps develop's sizes. */ }
                    { /* Narrow screens (782px): the canvas keeps a usable width and the builder scrolls sideways
                         instead of squeezing the fields to a few pixels. */ }
                    <div className="wpuf-page-enter relative flex gap-3 p-px h-[calc(100vh-132px)] min-h-[480px] mx-4 mt-3 mb-4" style={ { overflowX: 'auto', overflowY: 'hidden' } }>
                        { /* Three columns (FlyForms builder): field palette, canvas, field options.
                             Each scroller is positioned, so the visually hidden inputs of plugin-ui's
                             radios / checkboxes (position: absolute) stay inside it; unpositioned,
                             they anchored to the page and stretched its scroll (owner 2026-10-14). */ }
                        <div className="relative w-[300px] xl:w-[320px] 2xl:w-[340px] shrink-0 h-full overflow-auto rounded-lg bg-white ring-1 ring-gray-200">
                            <Sidebar panel="fields" />
                        </div>
                        <div className="relative min-w-0 flex-1 h-full px-6 py-5 overflow-auto rounded-lg bg-white ring-1 ring-gray-200" style={ { minWidth: '420px' } }>
                            <BuilderCanvas />
                        </div>
                        <div className="relative w-[320px] xl:w-[340px] 2xl:w-[380px] shrink-0 h-full overflow-auto rounded-lg bg-white ring-1 ring-gray-200">
                            <Sidebar panel="options" />
                        </div>
                    </div>
                </BuilderDnd>
            ) }

            { activeTab === 'form-settings' && (
                <FormSettings />
            ) }

            { activeTab === 'partial-entries' && postId ? <PartialEntries formId={ postId } /> : null }

            { /* Tab contents other plugins printed on wpuf-form-builder-tab-contents-{type}. */ }
            <LegacySlot id="tab-contents" html={ getLegacySlots().tabs.contents } className="m-4" />

            { /* FlyHR logo footer, as the other shared-layer screens (D26); px-5 = the
                 20px its full-bleed band reaches out by. */ }
            { /* The editor fills the window (FlyForms builder); the footer stays on Settings. */ }
            { activeTab !== 'form-editor' && <PageFooter className="px-5" /> }
        </PageShell>
    );
}
