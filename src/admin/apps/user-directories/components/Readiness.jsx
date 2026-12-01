/**
 * Above the setup sections: where the directory is shown (each page with
 * View / Edit, or "Add to a new page") and what the site still needs for
 * directories to work fully (DirectoryService::prerequisites(): pretty
 * permalinks, an account page), each as a notice with its one-click fix.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Button, Notice, newPageUrl } from '@wpuf/components';
import { ExternalLink, FilePlus2, Pencil } from 'lucide-react';

/**
 * @param {Object}   props
 * @param {number}   props.id     Directory id (0: not created yet).
 * @param {string}   props.title  Directory title.
 * @param {Object[]} props.pages  { id, title, view, edit } showing it.
 * @param {Object[]} props.checks Site prerequisites.
 */
export default function Readiness( { id, title, pages = [], checks = [] } ) {
    const shortcode = `[wpuf_user_listing id="${ id }"]`;

    return (
        <div className="mt-6 flex flex-col gap-3">
            { id > 0 && (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[10px] border border-solid border-gray-200 bg-white px-5 py-3 text-sm shadow-sm">
                    <span className="font-medium text-gray-900">{ __( 'Shown on', 'wp-user-frontend' ) }</span>
                    { pages.length ? pages.map( ( page ) => (
                        <span key={ page.id } className="inline-flex items-center gap-2">
                            <span className="text-gray-700">{ page.title }</span>
                            { page.view && (
                                <Button size="xs" variant="secondary" className="no-underline" href={ page.view } target="_blank" rel="noopener noreferrer">
                                    { __( 'View page', 'wp-user-frontend' ) }
                                    <ExternalLink size={ 12 } aria-hidden="true" />
                                </Button>
                            ) }
                            { page.edit && (
                                <Button size="xs" variant="secondary" className="no-underline" href={ page.edit } target="_blank" rel="noopener noreferrer">
                                    <Pencil size={ 12 } aria-hidden="true" />
                                    { __( 'Edit page', 'wp-user-frontend' ) }
                                </Button>
                            ) }
                        </span>
                    ) ) : (
                        <span className="text-gray-500">{ __( 'Not on a page yet: visitors cannot see this directory.', 'wp-user-frontend' ) }</span>
                    ) }
                    <Button size="xs" className="ml-auto no-underline" href={ newPageUrl( title, shortcode ) } target="_blank" rel="noopener noreferrer">
                        <FilePlus2 size={ 12 } aria-hidden="true" />
                        { __( 'Add to a new page', 'wp-user-frontend' ) }
                    </Button>
                </div>
            ) }

            { checks.map( ( check ) => (
                <Notice
                    key={ check.key }
                    tone={ check.tone }
                    title={ check.title }
                    action={ check.action && (
                        <Button size="sm" variant="secondary" className="no-underline" href={ check.action.url }>{ check.action.label }</Button>
                    ) }
                >
                    { check.message }
                </Notice>
            ) ) }
        </div>
    );
}
