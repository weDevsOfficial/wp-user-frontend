/**
 * The builder's header bar on a post form's Overview and Submissions pages:
 * the same card, form name with the form switcher, `#ID` shortcode chip,
 * "Add to a page" chip, the centred tabs and Preview, so Overview / Form
 * Editor / Settings / Submissions read as one screen. Nothing to save here,
 * so no Save button (Preview is the same height, the bar keeps its height).
 *
 * @since WPUF_SINCE
 */
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, SkeletonBar } from '@wpuf/components';
import { ChartColumn, Eye, Inbox, PencilRuler, Settings } from 'lucide-react';
import { foldMenu, unfoldMenu } from '../../form-builder/skeleton';
import FormSwitcher from '../../form-builder/components/Header/FormSwitcher';
import ShortcodeBadge from '../../form-builder/components/Header/ShortcodeBadge';
import { FormUsage } from '../../form-builder/components/Header/FormUsage';
import { adminScript } from '../boot';

// The builder header's tab classes; below 1280px the tabs show their icon only.
const TAB = 'wpuf-nav-tab inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium leading-5 rounded-md no-underline hover:text-gray-900 focus:shadow-none hover:cursor-pointer wpuf-transition-all';

/**
 * @param {Object} props
 * @param {number} props.formId Form ID.
 * @param {Object} [props.form] { id, title, preview_url, forms } once loaded.
 * @param {string} props.active overview|submissions
 */
const FormBar = ( { formId, form, active } ) => {
    // The WordPress menu folds to its icon rail like on Form Editor and
    // Settings, and opens again on leave unless the user had it folded already.
    useEffect( () => {
        foldMenu();

        return unfoldMenu;
    }, [] );

    const tabs = [
        { id: 'overview', href: `#/post-forms/${ formId }/overview`, icon: ChartColumn, label: __( 'Overview', 'wp-user-frontend' ) },
        { id: 'edit', href: `#/post-forms/${ formId }/edit`, icon: PencilRuler, label: __( 'Form Editor', 'wp-user-frontend' ) },
        { id: 'settings', href: `#/post-forms/${ formId }/edit?tab=settings`, icon: Settings, label: __( 'Settings', 'wp-user-frontend' ) },
        { id: 'submissions', href: `#/post-forms/${ formId }/submissions`, icon: Inbox, label: __( 'Submissions', 'wp-user-frontend' ) },
    ];
    const shortcode = `[wpuf_form id="${ formId }"]`;
    const forms = ( form && form.forms ) || [];

    return (
        <div className="bg-white rounded-lg ring-1 ring-gray-200 mx-4 mt-4 px-4 py-2.5">
            { /* As the builder header: below lg the name row and the tabs row stack. */ }
            <div className="flex items-center justify-between gap-4 max-lg:flex-wrap max-lg:gap-y-2">
                <div className="flex min-w-0 flex-1 items-center max-lg:basis-full">
                    <img
                        src={ `${ adminScript().asset_url || '' }/images/wpuf-icon-circle.svg` }
                        alt={ __( 'WPUF Icon', 'wp-user-frontend' ) }
                        className="mr-1.5 size-7 shrink-0"
                    />
                    { /* The builder's name box (read-only here) and form switcher; switching keeps this tab. */ }
                    <div className="flex min-w-0 items-center gap-0.5" style={ { flexShrink: 1, minWidth: '8rem', maxWidth: '22rem' } }>
                        { form ? (
                            <span className="inline-flex h-8 min-w-24 max-w-[22rem] items-center truncate rounded-md border border-solid border-transparent px-2 text-sm font-medium text-gray-900">
                                { form.title }
                            </span>
                        ) : <SkeletonBar className="mx-2 h-4 w-40" /> }
                        { forms.length > 1 && (
                            <FormSwitcher forms={ forms } current={ formId } formType="wpuf_forms" urlOf={ ( id ) => `#/post-forms/${ id }/${ active }` } />
                        ) }
                    </div>
                    { form ? (
                        <>
                            <ShortcodeBadge text={ shortcode } label={ `#${ formId }` } />
                            <FormUsage post={ { ID: formId, post_title: form.title } } shortcode={ shortcode } />
                        </>
                    ) : null }
                </div>
                <div className="flex shrink-0 items-center">
                    <div className="flex items-center gap-1 bg-gray-100 rounded-lg p-1" role="tablist">
                        { tabs.map( ( tab ) => (
                            <a
                                key={ tab.id }
                                href={ tab.href }
                                title={ tab.label }
                                role="tab"
                                aria-selected={ active === tab.id }
                                className={ `${ TAB } ${ active === tab.id ? 'wpuf-nav-tab-active bg-white text-gray-900 shadow-xs' : 'text-gray-500' }` }
                            >
                                <tab.icon className="size-4" aria-hidden="true" />
                                <span className="max-xl:sr-only">{ tab.label }</span>
                            </a>
                        ) ) }
                    </div>
                </div>
                <div className="flex min-w-0 flex-1 items-center justify-end gap-2">
                    { form && form.preview_url ? (
                        <Button variant="secondary" size="lg" href={ form.preview_url } target="_blank" rel="noopener noreferrer">
                            { __( 'Preview', 'wp-user-frontend' ) }
                            <Eye size={ 16 } strokeWidth={ 1.5 } className="text-gray-500" aria-hidden="true" />
                        </Button>
                    ) : null }
                </div>
            </div>
        </div>
    );
};

export default FormBar;
