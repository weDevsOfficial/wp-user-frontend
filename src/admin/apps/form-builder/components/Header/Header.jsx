import { useEffect, useState, useRef } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { Input, cn } from '@wedevs/plugin-ui';
import { ChartColumn, Check, Eye, Hourglass, Inbox, PencilRuler, Redo2, Save, Settings, Undo2 } from 'lucide-react';
import { Button } from '@wpuf/components';
import { STORE_NAME } from '../../store';
import useFormSave from '../../hooks/useFormSave';
import LegacySlot, { getLegacySlots } from '../../common/LegacySlot';
import { openRoute } from '../../../../app/client';
import { builderData } from '../../utils/boot';
import { addQueryArgs } from '@wordpress/url';
import { FormUsage } from './FormUsage';
import FormSwitcher from './FormSwitcher';
import ShortcodeBadge from './ShortcodeBadge';

export default function Header( { activeTab, onTabChange } ) {
    const { post, formType, saveProgress } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        const value = ( store.getSettings() || {} ).save_progress;

        return {
            post: store.getPost(),
            formType: store.getFormType(),
            // Save progress on (wpuf-pro#2057): the Partial entries tab.
            saveProgress: true === value || 'true' === value || 'on' === value || 'yes' === value,
        };
    }, [] );

    const { markDirty, undo, redo } = useDispatch( STORE_NAME );
    const { isSaving, saveForm } = useFormSave();
    const { isDirty, canUndo, canRedo } = useSelect( ( select ) => ( {
        isDirty: select( STORE_NAME ).getIsDirty(),
        canUndo: select( STORE_NAME ).canUndo(),
        canRedo: select( STORE_NAME ).canRedo(),
    } ), [] );

    // Cmd/Ctrl+S saves; Cmd/Ctrl+Z / Shift+Z (or Ctrl+Y) undo and redo field
    // changes. A text box keeps its own undo.
    const keys = useRef( {} );
    keys.current = { isDirty, isSaving, saveForm, undo, redo };

    useEffect( () => {
        const onKey = ( event ) => {
            if ( ! ( event.metaKey || event.ctrlKey ) || event.altKey ) {
                return;
            }

            const key = event.key.toLowerCase();
            const now = keys.current;

            if ( 's' === key ) {
                event.preventDefault();

                if ( now.isDirty && ! now.isSaving ) {
                    now.saveForm();
                }

                return;
            }

            if ( 'z' !== key && 'y' !== key ) {
                return;
            }

            if ( event.target.closest && event.target.closest( 'input, textarea, select, [contenteditable="true"], .mce-content-body' ) ) {
                return;
            }

            event.preventDefault();

            if ( 'y' === key || event.shiftKey ) {
                now.redo();
            } else {
                now.undo();
            }
        };

        window.addEventListener( 'keydown', onKey );

        return () => window.removeEventListener( 'keydown', onKey );
    }, [] );

    const [ isTitleEditing, setIsTitleEditing ] = useState( false );
    const [ title, setTitle ] = useState( post.post_title || '' );

    const data = builderData();
    const previewUrl = data.preview_url || '';
    const forms = data.forms || [];
    const shortcodes = data.shortcodes || [];

    const handleTitleChange = ( e ) => {
        setTitle( e.target.value );
        // The title is saved from the form element, not the store: a rename
        // alone must still enable Save and the leave prompt.
        markDirty();
    };

    // An emptied name goes back to the last one: a form saved without a name had a blank header.
    const lastTitle = useRef( post.post_title || '' );

    const keepTitle = () => {
        setIsTitleEditing( false );

        if ( title.trim() ) {
            lastTitle.current = title;
        } else {
            setTitle( lastTitle.current );
        }
    };

    const handleTitleBlur = keepTitle;
    const handleTitleConfirm = keepTitle;

    const isPostForm = 'wpuf_forms' === formType || 'post' === formType;
    const submissionsPath = `/post-forms/${ post.ID }/submissions`;
    const submissionsUrl = `admin.php?page=wp-user-frontend#${ submissionsPath }`;
    const overviewPath = `/post-forms/${ post.ID }/overview`;
    const overviewUrl = `admin.php?page=wp-user-frontend#${ overviewPath }`;

    const tabs = [
        { id: 'form-editor', label: __( 'Form Editor', 'wp-user-frontend' ), icon: PencilRuler },
        { id: 'form-settings', label: __( 'Settings', 'wp-user-frontend' ), icon: Settings },
        ...( saveProgress && post.ID ? [ { id: 'partial-entries', label: __( 'Partial entries', 'wp-user-frontend' ), icon: Hourglass } ] : [] ),
    ];

    return (
        <div className="bg-white rounded-lg ring-1 ring-gray-200 mx-4 mt-4 px-4 py-2.5">
            { /* Below lg the name row and the tabs + actions row stack: one row ran out of room at 782px. */ }
            <div className="flex items-center justify-between gap-4 max-lg:flex-wrap max-lg:gap-y-2">
                <div className="flex min-w-0 flex-1 items-center max-lg:basis-full">
                    <img
                        src={ `${ data.asset_url || '' }/images/wpuf-icon-circle.svg` }
                        alt={ __( 'WPUF Icon', 'wp-user-frontend' ) }
                        className="mr-1.5 size-7 shrink-0"
                    />
                    { /* The form name (plugin-ui Input, edited in place; saved with the form) and the form switcher. */ }
                    { /* The name keeps at least 8rem; a long name shrinks rather than run under the tabs. */ }
                    <div className="flex min-w-0 items-center gap-0.5" style={ { flexShrink: 1, minWidth: '8rem', maxWidth: '22rem' } }>
                        <div className="relative flex min-w-0 items-center">
                            <Input
                                value={ title }
                                onChange={ handleTitleChange }
                                onFocus={ () => setIsTitleEditing( true ) }
                                onBlur={ handleTitleBlur }
                                onKeyDown={ ( event ) => 'Enter' === event.key && event.currentTarget.blur() }
                                type="text"
                                name="post_title"
                                aria-label={ __( 'Form name', 'wp-user-frontend' ) }
                                className={ cn(
                                    'h-8 min-w-24 max-w-[22rem] wpuf-field-sizing-content px-2 text-sm font-medium text-gray-900 shadow-none',
                                    isTitleEditing ? 'pr-8' : 'border-transparent bg-transparent hover:border-gray-200'
                                ) }
                            />
                            { isTitleEditing && (
                                <Button
                                    variant="icon"
                                    size="xs"
                                    onMouseDown={ ( event ) => event.preventDefault() }
                                    onClick={ ( event ) => {
                                        handleTitleConfirm();
                                        event.currentTarget.previousElementSibling?.blur();
                                    } }
                                    aria-label={ __( 'Done', 'wp-user-frontend' ) }
                                    className="absolute right-1 size-6 hover:text-primary"
                                >
                                    <Check className="size-4" aria-hidden="true" />
                                </Button>
                            ) }
                        </div>
                        { ! isTitleEditing && forms.length > 1 && <FormSwitcher forms={ forms } current={ post.ID } formType={ formType } /> }
                    </div>

                    { /* Shortcode copy badges */ }
                    { shortcodes.map( ( sc, i ) => {
                        const scKey = sc.type || i;
                        const clipText = sc.type
                            ? `[${ sc.name } type="${ sc.type }" id="${ post.ID }"]`
                            : `[${ sc.name } id="${ post.ID }"]`;
                        const label = sc.type ? `${ sc.type.charAt( 0 ).toUpperCase() + sc.type.slice( 1 ) }: #${ post.ID }` : `#${ post.ID }`;

                        return <ShortcodeBadge key={ scKey } text={ clipText } label={ label } />;
                    } ) }
                    { /* Where the form is shown, or a new page with its shortcode. */ }
                    { post.ID ? (
                        <FormUsage
                            post={ post }
                            shortcode={ shortcodes[ 0 ]
                                ? ( shortcodes[ 0 ].type ? `[${ shortcodes[ 0 ].name } type="${ shortcodes[ 0 ].type }" id="${ post.ID }"]` : `[${ shortcodes[ 0 ].name } id="${ post.ID }"]` )
                                : `[wpuf_form id="${ post.ID }"]` }
                        />
                    ) : null }
                </div>
                <div className="flex shrink-0 items-center">
                    <div role="tablist" aria-label={ __( 'Form builder', 'wp-user-frontend' ) } className="flex items-center gap-1 bg-gray-100 rounded-lg p-1">
                        { /* Post forms: the form's numbers, on the list's Overview page. */ }
                        { isPostForm && post.ID ? (
                            <a
                                onClick={ ( e ) => {
                                    e.preventDefault();
                                    openRoute( overviewPath, overviewUrl );
                                } }
                                className="wpuf-nav-tab inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium leading-5 rounded-md text-gray-500 hover:text-gray-900 focus:shadow-none hover:cursor-pointer wpuf-transition-all"
                                href={ overviewUrl }
                                title={ __( 'Overview', 'wp-user-frontend' ) }
                                data-testid="builder-tab-overview"
                                role="tab"
                                aria-selected={ false }
                            >
                                <ChartColumn className="size-4" aria-hidden="true" />
                                <span className="max-xl:sr-only">{ __( 'Overview', 'wp-user-frontend' ) }</span>
                            </a>
                        ) : null }
                        { tabs.map( ( tab ) => (
                            <a
                                key={ tab.id }
                                onClick={ ( e ) => {
                                    e.preventDefault();
                                    onTabChange( tab.id );
                                } }
                                className={ `wpuf-nav-tab inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium leading-5 rounded-md hover:text-gray-900 focus:shadow-none hover:cursor-pointer wpuf-transition-all ${ activeTab === tab.id ? 'wpuf-nav-tab-active bg-white text-gray-900 shadow-xs' : 'text-gray-500' }` }
                                href={ `#${ tab.id }` }
                                title={ tab.label }
                                data-testid={ `builder-tab-${ tab.id }` }
                                role="tab"
                                aria-selected={ activeTab === tab.id }
                            >
                                <tab.icon className="size-4" aria-hidden="true" />
                                <span className="max-xl:sr-only">{ tab.label }</span>
                            </a>
                        ) ) }
                        { /* Post forms: the posts the form created, on the list's Submissions page. */ }
                        { isPostForm && post.ID ? (
                            <a
                                onClick={ ( e ) => {
                                    e.preventDefault();
                                    openRoute( submissionsPath, submissionsUrl );
                                } }
                                className="wpuf-nav-tab inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium leading-5 rounded-md text-gray-500 hover:text-gray-900 focus:shadow-none hover:cursor-pointer wpuf-transition-all"
                                href={ submissionsUrl }
                                title={ __( 'Submissions', 'wp-user-frontend' ) }
                                data-testid="builder-tab-submissions"
                                role="tab"
                                aria-selected={ false }
                            >
                                <Inbox className="size-4" aria-hidden="true" />
                                <span className="max-xl:sr-only">{ __( 'Submissions', 'wp-user-frontend' ) }</span>
                            </a>
                        ) : null }
                        { /* empty:hidden: an empty slot added a gap to the tab track. */ }
                        <div id="wpuf-pro-tab-slot" className="empty:hidden" />
                        { /* Tabs other plugins printed on wpuf-form-builder-tabs-{type}. */ }
                        <LegacySlot id="tab-nav" html={ getLegacySlots().tabs.nav } className="flex items-center" />
                    </div>
                </div>
                <div className="flex min-w-0 flex-1 items-center justify-end gap-2">
                    { 'form-editor' === activeTab && (
                        <div className="flex items-center">
                            <Button variant="icon" size="md" onClick={ undo } disabled={ ! canUndo } aria-label={ __( 'Undo', 'wp-user-frontend' ) } aria-keyshortcuts="Control+Z Meta+Z" title={ __( 'Undo (Ctrl/Cmd+Z)', 'wp-user-frontend' ) }>
                                <Undo2 className="size-4" aria-hidden="true" />
                            </Button>
                            <Button variant="icon" size="md" onClick={ redo } disabled={ ! canRedo } aria-label={ __( 'Redo', 'wp-user-frontend' ) } aria-keyshortcuts="Control+Shift+Z Meta+Shift+Z" title={ __( 'Redo (Ctrl/Cmd+Shift+Z)', 'wp-user-frontend' ) }>
                                <Redo2 className="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    ) }
                    { previewUrl && (
                        <Button
                            variant="secondary"
                            size="lg"
                            // addQueryArgs: with plain permalinks the page URL already has `?page_id=`.
                            href={ addQueryArgs( previewUrl, { wpuf_preview: 1, form_id: post.ID } ) }
                            target="_blank"
                            rel="noopener noreferrer"
                            title={ isDirty ? __( 'Preview shows the last saved version. Save first to see your changes.', 'wp-user-frontend' ) : undefined }
                        >
                            { __( 'Preview', 'wp-user-frontend' ) }
                            <Eye size={ 16 } strokeWidth={ 1.5 } className="text-gray-500" aria-hidden="true" />
                        </Button>
                    ) }
                    <Button
                        size="lg"
                        onClick={ saveForm }
                        busy={ isSaving }
                        disabled={ ! isDirty }
                        aria-keyshortcuts="Control+S Meta+S"
                        title={ isDirty || isSaving ? __( 'Save (Ctrl/Cmd+S)', 'wp-user-frontend' ) : __( 'No changes to save', 'wp-user-frontend' ) }
                    >
                        { ! isSaving && <Save size={ 16 } strokeWidth={ 2 } aria-hidden="true" /> }
                        { isSaving ? __( 'Saving Form Data', 'wp-user-frontend' ) : __( 'Save', 'wp-user-frontend' ) }
                    </Button>
                </div>
            </div>
        </div>
    );
}
