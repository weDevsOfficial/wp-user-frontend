import { useState, useRef } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { Input, cn } from '@wedevs/plugin-ui';
import { ChartColumn, Check, Eye, Inbox, PencilRuler, Save, Settings } from 'lucide-react';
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
    const { post, formType } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            post: store.getPost(),
            formType: store.getFormType(),
        };
    }, [] );

    const { updateField, markDirty } = useDispatch( STORE_NAME );
    const { isSaving, saveForm } = useFormSave();
    const isDirty = useSelect( ( select ) => select( STORE_NAME ).getIsDirty(), [] );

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
                                <button
                                    type="button"
                                    onMouseDown={ ( event ) => event.preventDefault() }
                                    onClick={ ( event ) => {
                                        handleTitleConfirm();
                                        event.currentTarget.previousElementSibling?.blur();
                                    } }
                                    aria-label={ __( 'Done', 'wp-user-frontend' ) }
                                    className="absolute right-1 inline-flex size-6 items-center justify-center rounded border-0 bg-transparent p-0 text-gray-500 cursor-pointer hover:bg-gray-100 hover:text-primary"
                                >
                                    <Check className="size-4" aria-hidden="true" />
                                </button>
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
                    <div className="flex items-center gap-1 bg-gray-100 rounded-lg p-1">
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
                        title={ isDirty || isSaving ? undefined : __( 'No changes to save', 'wp-user-frontend' ) }
                    >
                        { ! isSaving && <Save size={ 16 } strokeWidth={ 2 } aria-hidden="true" /> }
                        { isSaving ? __( 'Saving Form Data', 'wp-user-frontend' ) : __( 'Save', 'wp-user-frontend' ) }
                    </Button>
                </div>
            </div>
        </div>
    );
}
