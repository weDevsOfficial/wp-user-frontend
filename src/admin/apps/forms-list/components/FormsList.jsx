/**
 * FormsList component — main orchestrator for the forms list page.
 *
 * @since WPUF_SINCE
 */
import { useState, useEffect, useCallback, useMemo, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { applyFilters } from '@wordpress/hooks';
import { select as selectData, useDispatch } from '@wordpress/data';
import { AIConfigModal, Button, ErrorState, Notice, Pagination, SearchInput, Tabs, notify, useConfirm } from '@wpuf/components';

import useFormsFetch, { PER_PAGE } from '../hooks/useFormsFetch';
import { store as formsListStore } from '../store';
import useClipboard from '../hooks/useClipboard';

import SelectionBar from './SelectionBar';
import FormsTable from './FormsTable';
import TableSkeleton from './TableSkeleton';
import EmptyState from './EmptyState';
import CreateButtons from './CreateButtons';
import TemplatePicker from './TemplatePicker';
import QuickEditDialog from './QuickEditDialog';
import { newPageUrl } from './FormPages';
import { getRouteQuery, inApp, openRoute, setRouteQuery } from '../../../app/client';
import { addQueryArgs } from '@wordpress/url';
import { adminScript, formTemplates } from '../boot';

const FormsList = ( {
    postType = 'wpuf_forms',
    formType = 'post',
    pageSlug = 'wpuf-post-forms',
    pageTitle = 'Post Forms',
} ) => {
    const filteredPageTitle = applyFilters( 'wpuf.formsList.pageTitle', pageTitle, formType );
    // Pro hides the AI entry on the registration list when the free AI handler is missing.
    const aiFormBuilderAvailable = applyFilters( 'wpuf.formsList.aiFormBuilderAvailable', true, formType );

    const isPlainPermalink = wpuf_forms_list.is_plain_permalink;
    const permalinkUrl = wpuf_forms_list.permalink_settings_url;
    const aiConfigured = wpuf_forms_list.ai_configured || false;
    const aiSettingsUrl = wpuf_forms_list.ai_settings_url || '';
    const initialCounts = wpuf_forms_list.post_counts || {};

    const newFormUrl = adminScript().admin_url + 'admin.php?page=wpuf-' + formType + '-forms&action=add-new';
    // Route base of this list in the admin app (task 5d).
    const routeBase = 'profile' === formType ? '/registration-forms' : '/post-forms';

    // Newest first until a sortable header is clicked (server default).
    const [ sort, setSort ] = useState( null );
    const { forms, loading, error, pagination, counts, notices, fetchForms } = useFormsFetch( { postType, sort } );
    // The page-load counts until the list has answered once, then the live ones.
    const postCounts = counts || initialCounts;
    const { copiedKey, copyToClipboard } = useClipboard();
    const [ confirm, confirmDialog ] = useConfirm();

    const [ currentTab, setCurrentTab ] = useState( 'any' );
    const [ searchTerm, setSearchTerm ] = useState( '' );
    const [ selectedForms, setSelectedForms ] = useState( [] );
    const [ perPage, setPerPage ] = useState( PER_PAGE );
    const [ showAIConfigModal, setShowAIConfigModal ] = useState( false );
    const [ showTemplates, setShowTemplates ] = useState( false );
    // Admin\Forms\Template_Picker; missing with an older Pro (it prints the PHP modal).
    const templateData = formTemplates() || null;

    const debounceTimerRef = useRef( null );

    // Fetch on mount and whenever the tab, the page size or the sort changes (page 1, current search).
    useEffect( () => {
        fetchForms( 1, currentTab, searchTerm, perPage );
    }, [ currentTab, perPage, sort ] );

    // Debounced search
    const handleSearchChange = useCallback( ( value ) => {
        setSearchTerm( value );

        if ( debounceTimerRef.current ) {
            clearTimeout( debounceTimerRef.current );
        }

        debounceTimerRef.current = setTimeout( () => {
            fetchForms( 1, currentTab, value, perPage );
        }, 500 );
    }, [ currentTab, perPage, fetchForms ] );

    // Cleanup debounce timer on unmount
    useEffect( () => {
        return () => {
            if ( debounceTimerRef.current ) {
                clearTimeout( debounceTimerRef.current );
            }
        };
    }, [] );

    // Back from a page editor tab ("Add to a new page", "Edit"): refresh "Used on".
    const { fetchPages } = useDispatch( formsListStore );

    useEffect( () => {
        const refresh = () => {
            if ( forms.length ) {
                fetchPages( forms.map( ( form ) => form.ID ) );
            }
        };

        window.addEventListener( 'focus', refresh );

        return () => window.removeEventListener( 'focus', refresh );
    }, [ forms, fetchPages ] );

    // A new page of rows clears the selection.
    useEffect( () => {
        setSelectedForms( [] );
    }, [ forms ] );

    const selectAllChecked = forms.length > 0 && selectedForms.length === forms.length;

    const handleSelectAll = useCallback( () => {
        setSelectedForms( selectAllChecked ? [] : forms.map( ( form ) => form.ID ) );
    }, [ selectAllChecked, forms ] );

    const handleSelectForm = useCallback( ( formId ) => {
        setSelectedForms( ( prev ) => {
            if ( prev.includes( formId ) ) {
                return prev.filter( ( id ) => id !== formId );
            }
            return [ ...prev, formId ];
        } );
    }, [] );

    const handlePageChange = useCallback( ( page ) => {
        fetchForms( page, currentTab, searchTerm, perPage );
    }, [ currentTab, searchTerm, perPage, fetchForms ] );

    const retry = useCallback( () => {
        fetchForms( pagination.current_page, currentTab, searchTerm, perPage );
    }, [ pagination, currentTab, searchTerm, perPage, fetchForms ] );

    // Builder page URL (edit, when the admin app is off).
    const buildAdminUrl = useCallback( ( formId, action ) => {
        const params = new URLSearchParams( {
            page: pageSlug,
            id: formId.toString(),
            action,
        } );

        return `${ adminScript().admin_url }admin.php?${ params.toString() }`;
    }, [ pageSlug ] );

    // In the admin app the builder is a route of the same page.
    const editUrl = useCallback(
        ( formId ) => ( inApp() ? `#${ routeBase }/${ formId }/edit` : buildAdminUrl( formId, 'edit' ) ),
        [ buildAdminUrl, routeBase ]
    );

    // Row and bulk actions over the admin forms REST routes (same form store
    // calls as the classic list actions), then the list reloads in place: no
    // page load. A failed request shows its error and leaves the list as it is.
    // develop's list action notices (Admin_Form_Handler), now as toasts.
    const MESSAGES = {
        /* translators: %d: number of forms */
        trash: ( n ) => sprintf( _n( '%d form moved to the trash.', '%d forms moved to the trash.', n, 'wp-user-frontend' ), n ),
        /* translators: %d: number of forms */
        restore: ( n ) => sprintf( _n( '%d form restored from the trash.', '%d forms restored from the trash.', n, 'wp-user-frontend' ), n ),
        /* translators: %d: number of forms */
        delete: ( n ) => sprintf( _n( '%d form permanently deleted.', '%d forms permanently deleted.', n, 'wp-user-frontend' ), n ),
        duplicate: () => __( 'Form duplicated successfully.', 'wp-user-frontend' ),
        /* translators: %d: number of forms */
        publish: ( n ) => sprintf( _n( '%d form published. It now shows on its pages.', '%d forms published. They now show on their pages.', n, 'wp-user-frontend' ), n ),
    };

    const [ acting, setActing ] = useState( false );
    const [ quickEdit, setQuickEdit ] = useState( null );

    const runAction = useCallback( async ( action, ids ) => {
        if ( ! MESSAGES[ action ] || acting ) {
            return false;
        }

        setActing( true );

        let copyId = 0;

        try {
            for ( const id of ids ) {
                const body = await request(
                    restPath( 'wpuf/v1', 'delete' === action ? `/admin/forms/${ id }` : `/admin/forms/${ id }/${ action }` ),
                    { method: 'delete' === action ? 'DELETE' : 'POST' }
                );

                copyId = ( body && body.data && body.data.id ) || copyId;
            }
        } catch ( requestError ) {
            setActing( false );
            notify( ( requestError && requestError.message ) || __( 'Something went wrong. Please try again.', 'wp-user-frontend' ), 'error' );

            return false;
        }

        setActing( false );
        setSelectedForms( [] );
        // A copy: develop's notice linked it ("View form."), here the toast action does.
        notify(
            MESSAGES[ action ]( ids.length ),
            'success',
            'duplicate' === action && copyId ? {
                action: {
                    label: __( 'View form', 'wp-user-frontend' ),
                    onClick: () => openRoute( `${ routeBase }/${ copyId }/edit`, buildAdminUrl( copyId, 'edit' ) ),
                },
            } : undefined
        );

        // The page may be empty now (last rows trashed or deleted): step back one.
        const page = 'duplicate' !== action && ids.length >= forms.length && pagination.current_page > 1 ? pagination.current_page - 1 : pagination.current_page;

        fetchForms( page, currentTab, searchTerm, perPage );

        return true;
    }, [ acting, forms, pagination, currentTab, searchTerm, perPage, fetchForms, routeBase, buildAdminUrl ] ); // eslint-disable-line react-hooks/exhaustive-deps

    // The shortcode a new page gets: registration forms register, post forms post.
    // (The same filter as getShortcode(), which is declared further down.)
    const pageShortcode = useCallback(
        ( form ) => ( 'wpuf_profile' === postType
            ? `[wpuf_profile type="registration" id="${ form.ID }"]`
            : applyFilters( 'wpuf.formsList.getShortcode', `[wpuf_form id="${ form.ID }"]`, form.ID, formType ) ),
        [ postType, formType ]
    );

    // What stops working when a form goes: its pages, its posts' edit links, the settings that pick it.
    const formImpact = ( form ) => {
        const lines = [];
        const pages = selectData( formsListStore ).getPages( form.ID );

        if ( Array.isArray( pages ) && pages.length ) {
            /* translators: 1: number of pages, 2: page titles */
            lines.push( sprintf( _n( 'It is shown on %1$d page (%2$s), which will show an error instead.', 'It is shown on %1$d pages (%2$s), which will show an error instead.', pages.length, 'wp-user-frontend' ), pages.length, pages.map( ( page ) => page.title ).join( ', ' ) ) );
        }

        const posts = Number( form.post_count ) || 0;

        if ( posts ) {
            /* translators: %d: number of posts */
            lines.push( sprintf( _n( '%d post was made with it; its frontend edit link uses this form.', '%d posts were made with it; their frontend edit links use this form.', posts, 'wp-user-frontend' ), posts ) );
        }

        ( form.settings_roles || [] ).forEach( ( ref ) => {
            /* translators: %s: setting role, e.g. Default post form */
            lines.push( sprintf( __( 'Settings use it as: %s.', 'wp-user-frontend' ), ref.label ) );
        } );

        return lines.length ? ' ' + lines.join( ' ' ) : '';
    };

    // "View in frontend": a page that shows the form, else its preview (the builder's).
    const viewUrl = ( form ) => {
        const pages = selectData( formsListStore ).getPages( form.ID );
        const page = Array.isArray( pages ) ? pages.find( ( item ) => item.view ) : null;

        if ( page ) {
            return page.view;
        }

        const preview = wpuf_forms_list.preview_url || '';

        return preview ? addQueryArgs( preview, { wpuf_preview: 1, form_id: form.ID } ) : '';
    };

    // Row action handler
    const handleAction = useCallback( async ( action, form ) => {
        // WordPress's new page screen with the shortcode in it (nothing saved until published).
        // The first page that shows the form, else the builder's preview of it.
        if ( 'view' === action ) {
            const url = viewUrl( form );

            if ( url ) {
                window.open( url, '_blank', 'noopener' );
            }

            return;
        }

        if ( 'add_page' === action ) {
            window.open( newPageUrl( form, pageShortcode( form ) ), '_blank', 'noopener' );

            return;
        }

        // Quick Edit: name, status and the list's values in a dialog.
        if ( 'quick_edit' === action ) {
            setQuickEdit( form );

            return;
        }

        // Edit: the builder route in the admin app (no page load), else its page.
        if ( 'edit' === action ) {
            openRoute( `${ routeBase }/${ form.ID }/edit`, buildAdminUrl( form.ID, 'edit' ) );

            return;
        }

        const name = form.post_title || __( '(no title)', 'wp-user-frontend' );
        // Save as Template: a copy of the form for "My Templates" in the template picker.
        if ( 'save_template' === action ) {
            const asked = await confirm( {
                title: __( 'Save as Template', 'wp-user-frontend' ),
                /* translators: %s: form title */
                message: sprintf( __( 'Save "%s" with all its fields and settings as a template? New forms can start from it under My Templates in Add New.', 'wp-user-frontend' ), name ),
                confirmText: __( 'Save as Template', 'wp-user-frontend' ),
                tone: 'primary',
                icon: 'info',
            } );

            if ( ! asked ) {
                return;
            }

            try {
                await request( restPath( 'wpuf/v1', `/admin/forms/${ form.ID }/template` ), { method: 'POST' } );
                /* translators: %s: form title */
                notify( sprintf( __( '"%s" was saved as a template.', 'wp-user-frontend' ), name ), 'success' );
            } catch ( requestError ) {
                notify( requestError?.message || __( 'The template could not be saved.', 'wp-user-frontend' ), 'error' );
            }

            return;
        }

        const impact = formImpact( form );
        const asks = {
            delete: {
                title: __( 'Delete Permanently', 'wp-user-frontend' ),
                /* translators: %s: form title */
                message: sprintf( __( 'Delete "%s" permanently? This action cannot be undone.', 'wp-user-frontend' ), name ) + impact,
                confirmText: __( 'Delete Permanently', 'wp-user-frontend' ),
            },
            trash: {
                title: __( 'Move to Trash', 'wp-user-frontend' ),
                /* translators: %s: form title */
                message: sprintf( __( 'Move "%s" to the trash? You can restore it from the Trash tab.', 'wp-user-frontend' ), name ) + impact,
                confirmText: __( 'Move to Trash', 'wp-user-frontend' ),
            },
            duplicate: {
                title: __( 'Duplicate Form', 'wp-user-frontend' ),
                /* translators: %s: form title */
                message: sprintf( __( 'Create a copy of "%s" with all its fields and settings?', 'wp-user-frontend' ), name ),
                confirmText: __( 'Duplicate', 'wp-user-frontend' ),
                tone: 'primary',
                icon: 'info',
            },
        };

        if ( asks[ action ] && ! await confirm( asks[ action ] ) ) {
            return;
        }

        await runAction( action, [ form.ID ] );
    }, [ buildAdminUrl, confirm, routeBase, runAction, pageShortcode ] );

    // Bulk action handler (develop's bulk request to the server list action)
    const handleBulkAction = useCallback( async ( bulkAction ) => {
        if ( ! bulkAction || selectedForms.length === 0 ) {
            return;
        }

        const count = selectedForms.length;
        const bulkAsks = {
            delete: {
                title: __( 'Delete Permanently', 'wp-user-frontend' ),
                /* translators: %d: number of forms */
                message: sprintf( _n( 'Delete %d form permanently? This action cannot be undone.', 'Delete %d forms permanently? This action cannot be undone.', count, 'wp-user-frontend' ), count ),
                confirmText: __( 'Delete Permanently', 'wp-user-frontend' ),
            },
            trash: {
                title: __( 'Move to Trash', 'wp-user-frontend' ),
                /* translators: %d: number of forms */
                message: sprintf( _n( 'Move %d form to the trash? You can restore it from the Trash tab.', 'Move %d forms to the trash? You can restore them from the Trash tab.', count, 'wp-user-frontend' ), count ),
                confirmText: __( 'Move to Trash', 'wp-user-frontend' ),
            },
        };

        if ( bulkAsks[ bulkAction ] && ! await confirm( bulkAsks[ bulkAction ] ) ) {
            return;
        }

        await runAction( bulkAction, [ ...selectedForms ] );
    }, [ selectedForms, confirm, runAction ] );

    // Open the template picker, or go to the blank form when the screen has no templates.
    const openModal = useCallback( ( event ) => {
        event?.preventDefault();

        if ( templateData ) {
            setShowTemplates( true );
            return;
        }

        openRoute( `${ routeBase }/new`, newFormUrl );
    }, [ newFormUrl, routeBase, templateData ] );

    // `?new=template` (the Dashboard's Create a Form links) opens the template picker once.
    useEffect( () => {
        if ( 'template' !== getRouteQuery().new ) {
            return;
        }

        setRouteQuery( { new: undefined } );
        openModal();
    }, [ openModal ] );

    // AI Form Builder handler
    const openAIFormBuilder = useCallback( ( event ) => {
        event?.preventDefault();

        if ( ! aiConfigured ) {
            setShowAIConfigModal( true );
            return;
        }

        const action = formType === 'profile' ? 'wpuf_profile_form_template' : 'post_form_template';

        const params = new URLSearchParams( {
            action,
            template: 'ai_form',
            _wpnonce: wpuf_forms_list.template_nonce,
        } );

        openRoute( `${ routeBase }/ai`, adminScript().admin_url + 'admin.php?' + params.toString() );
    }, [ aiConfigured, formType, routeBase ] );

    // Shortcode getter with Pro filter
    const getShortcode = useCallback( ( formId ) => {
        const shortcode = `[wpuf_form id="${ formId }"]`;
        return applyFilters( 'wpuf.formsList.getShortcode', shortcode, formId, formType );
    }, [ formType ] );

    // Copy shortcode handler (develop failed silently, e.g. on plain http)
    const handleCopyShortcode = useCallback( ( text, key ) => {
        copyToClipboard( text, key ).catch( () => {
            notify( __( 'Could not copy the shortcode. Please copy it manually.', 'wp-user-frontend' ), 'error' );
        } );
    }, [ copyToClipboard ] );

    // Menu items based on current tab (develop items)
    const menuItems = useMemo( () => {
        if ( currentTab === 'trash' ) {
            return [
                { key: 'restore', label: __( 'Restore', 'wp-user-frontend' ) },
                { key: 'delete', label: __( 'Delete Permanently', 'wp-user-frontend' ), destructive: true },
            ];
        }

        return [
            { key: 'edit', label: __( 'Edit', 'wp-user-frontend' ) },
            { key: 'quick_edit', label: __( 'Quick Edit', 'wp-user-frontend' ) },
            // Only on drafts: a draft form shows visitors an error instead of the form.
            { key: 'publish', label: __( 'Publish', 'wp-user-frontend' ), when: ( form ) => 'publish' !== form.form_status },
            { key: 'view', label: __( 'View in frontend', 'wp-user-frontend' ), when: ( form ) => !! viewUrl( form ) },
            { key: 'duplicate', label: __( 'Duplicate', 'wp-user-frontend' ) },
            { key: 'save_template', label: __( 'Save as Template', 'wp-user-frontend' ) },
            { key: 'add_page', label: __( 'Add to a new page', 'wp-user-frontend' ) },
            { key: 'trash', label: __( 'Trash', 'wp-user-frontend' ), destructive: true },
        ];
    }, [ currentTab ] );

    const tabs = Object.entries( postCounts ).map( ( [ key, value ] ) => ( {
        id: key === 'all' ? 'any' : key,
        label: value.label,
        count: value.count,
    } ) );

    // Determine empty state type
    const getEmptyStateType = () => {
        if ( searchTerm !== '' ) {
            return 'search';
        }
        if ( currentTab === 'any' ) {
            return 'empty';
        }
        return 'tab-empty';
    };

    const aiHandler = aiFormBuilderAvailable ? openAIFormBuilder : null;

    const closeTemplates = useCallback( () => setShowTemplates( false ), [] );
    // The AI card: the picker closes first, so the "not configured" dialog is on top.
    const pickAI = useCallback( ( event ) => {
        setShowTemplates( false );
        openAIFormBuilder( event );
    }, [ openAIFormBuilder ] );

    let content;

    if ( loading ) {
        content = <TableSkeleton />;
    } else if ( error ) {
        content = (
            <ErrorState
                title={ __( 'Could not load the forms', 'wp-user-frontend' ) }
                message={ error.message }
                onRetry={ retry }
            />
        );
    } else if ( forms.length === 0 ) {
        content = (
            <EmptyState
                type={ getEmptyStateType() }
                formType={ formType }
                onAddNew={ openModal }
                onAIFormBuilder={ aiHandler }
                onClearSearch={ () => handleSearchChange( '' ) }
                onShowAll={ () => setCurrentTab( 'any' ) }
            />
        );
    } else {
        content = (
            <>
                <FormsTable
                    forms={ forms }
                    selectedForms={ selectedForms }
                    selectAllChecked={ selectAllChecked }
                    onSelectAll={ handleSelectAll }
                    onSelectForm={ handleSelectForm }
                    onAction={ handleAction }
                    editUrl={ editUrl }
                    postType={ postType }
                    formType={ formType }
                    getShortcode={ getShortcode }
                    copiedKey={ copiedKey }
                    onCopyShortcode={ handleCopyShortcode }
                    menuItems={ menuItems }
                    sort={ sort }
                    onSort={ setSort }
                />

                <Pagination
                    variant="footer"
                    currentPage={ pagination.current_page }
                    total={ pagination.total_items }
                    perPage={ pagination.per_page }
                    onPageChange={ handlePageChange }
                    onPerPageChange={ setPerPage }
                />
            </>
        );
    }

    return (
        <div>
            { /* Permalink Notice */ }
            { isPlainPermalink && (
                <Notice
                    tone="warning"
                    className="mt-6"
                    title={ __( 'WordPress REST API Issue Detected', 'wp-user-frontend' ) }
                    action={
                        <a href={ permalinkUrl } className="font-medium text-amber-900 underline hover:text-amber-900">
                            { __( 'Go to Permalink Settings', 'wp-user-frontend' ) }
                        </a>
                    }
                >
                    { __( 'Your WordPress permalinks are set to "Plain" which may cause issues with fetching the forms. For better functionality, please consider changing your permalink structure.', 'wp-user-frontend' ) }
                </Notice>
            ) }

            { /* Page title and action buttons */ }
            <div className="flex flex-wrap justify-between items-center gap-3 mt-6">
                <div className="min-w-0">
                    <h1 className="m-0 p-0 text-2xl font-bold leading-8 text-gray-900">
                        { filteredPageTitle }
                    </h1>
                    <p className="m-0 mt-1 text-sm text-gray-500">
                        { 'profile' === formType
                            ? __( 'Forms people use to sign up and to edit their profile.', 'wp-user-frontend' )
                            : __( 'Forms your users fill in to submit posts from the frontend.', 'wp-user-frontend' ) }
                    </p>
                </div>
                <CreateButtons onAddNew={ openModal } onAIFormBuilder={ aiHandler } />
            </div>

            { /* Registration lists: sign-ups closed in WordPress, users to approve. */ }
            { notices && false === notices.registration_open && (
                <Notice
                    tone="warning"
                    className="mt-6"
                    title={ __( 'New user registration is turned off in WordPress', 'wp-user-frontend' ) }
                    action={ notices.can_open ? (
                        <Button size="sm" variant="secondary" href={ notices.registration_url }>
                            { __( 'Allow sign-ups', 'wp-user-frontend' ) }
                        </Button>
                    ) : null }
                >
                    { __( 'Visitors see "User registration disabled" instead of these forms. Turn on "Anyone can register" in the WordPress settings.', 'wp-user-frontend' ) }
                </Notice>
            ) }
            { notices && notices.pending_users > 0 && (
                <Notice
                    tone="info"
                    className="mt-4"
                    title={ sprintf(
                        /* translators: %d: number of users */
                        _n( '%d user is waiting for approval', '%d users are waiting for approval', notices.pending_users, 'wp-user-frontend' ),
                        notices.pending_users
                    ) }
                    action={
                        <Button size="sm" variant="secondary" href={ notices.pending_users_url }>
                            { __( 'Review users', 'wp-user-frontend' ) }
                        </Button>
                    }
                >
                    { __( 'Forms with admin approval keep new users pending until you approve them.', 'wp-user-frontend' ) }
                </Notice>
            ) }

            { /* List card (FlyHR): toolbar with status tabs + search, selection
                 bar, table or state, footer pagination. */ }
            <div className="mt-6 rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
                <div className="flex flex-wrap items-center justify-between gap-3 border-0 border-b border-solid border-gray-200 px-4 pt-3 pb-2">
                    <Tabs
                        variant="toolbar"
                        tabs={ tabs }
                        value={ currentTab }
                        onChange={ setCurrentTab }
                        label={ __( 'Form status', 'wp-user-frontend' ) }
                    />
                    <SearchInput
                        value={ searchTerm }
                        onChange={ handleSearchChange }
                        placeholder={ __( 'Search Forms', 'wp-user-frontend' ) }
                        className="wpuf-form-search-box"
                    />
                </div>

                { selectedForms.length > 0 && (
                    <SelectionBar
                        count={ selectedForms.length }
                        currentTab={ currentTab }
                        onAction={ handleBulkAction }
                        onClear={ () => setSelectedForms( [] ) }
                    />
                ) }

                { content }
            </div>

            <QuickEditDialog
                form={ quickEdit }
                onClose={ () => setQuickEdit( null ) }
                onSaved={ () => fetchForms( pagination.current_page, currentTab, searchTerm, perPage ) }
            />

            { templateData && (
                <TemplatePicker
                    open={ showTemplates }
                    onClose={ closeTemplates }
                    data={ templateData }
                    onAI={ aiHandler ? pickAI : null }
                />
            ) }

            <AIConfigModal
                isOpen={ showAIConfigModal }
                onClose={ () => setShowAIConfigModal( false ) }
                onGoToSettings={ () => {
                    window.location.href = aiSettingsUrl;
                } }
            />

            { confirmDialog }
        </div>
    );
};

export default FormsList;
