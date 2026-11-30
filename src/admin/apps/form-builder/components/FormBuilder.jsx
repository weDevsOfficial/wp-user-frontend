import { useState, useEffect } from '@wordpress/element';
import { dispatch, select, useSelect } from '@wordpress/data';
import { STORE_NAME } from '../store';
import Header from './Header/Header';
import { RegistrationClosedNotice } from './Header/FormUsage';
import Sidebar from './Sidebar/Sidebar';
import BuilderCanvas from './Canvas/BuilderCanvas';
import BuilderDnd from './Dnd/BuilderDnd';
import FormSettings from './Settings/FormSettings';
import useDirtyState from '../hooks/useDirtyState';
import { PageFooter, PageShell } from '@wpuf/components';
import LegacySlot, { getLegacySlots } from '../common/LegacySlot';
import { foldMenu, unfoldMenu } from '../skeleton';
import { getRouteQuery, setRouteQuery } from '../../../app/client';
import { REVEAL_EVENT } from '../hooks/useFormSave';

export default function FormBuilder() {
    const { formType } = useSelect( ( select ) => {
        return {
            formType: select( STORE_NAME ).getFormType(),
        };
    }, [] );

    // The open tab lives in the URL (`?tab=settings`), so a reload or a shared
    // link opens the same tab.
    const [ activeTab, setActiveTab ] = useState( () => ( 'settings' === getRouteQuery().tab ? 'form-settings' : 'form-editor' ) );
    const changeTab = ( tab ) => {
        setActiveTab( tab );
        setRouteQuery( 'form-settings' === tab ? { tab: 'settings' } : { tab: null, section: null } );
    };

    useDirtyState();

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
                    <div className="relative flex gap-3 p-px h-[calc(100vh-132px)] min-h-[480px] mx-4 mt-3 mb-4" style={ { overflowX: 'auto', overflowY: 'hidden' } }>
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

            { /* Tab contents other plugins printed on wpuf-form-builder-tab-contents-{type}. */ }
            <LegacySlot id="tab-contents" html={ getLegacySlots().tabs.contents } className="m-4" />

            { /* FlyHR logo footer, as the other shared-layer screens (D26); px-5 = the
                 20px its full-bleed band reaches out by. */ }
            { /* The editor fills the window (FlyForms builder); the footer stays on Settings. */ }
            { activeTab !== 'form-editor' && <PageFooter className="px-5" /> }
        </PageShell>
    );
}
