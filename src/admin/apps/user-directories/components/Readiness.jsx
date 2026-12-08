/**
 * Above the setup sections: where the directory is shown (the first pages by
 * name with View / Edit, the rest in the lists' pages dialog), its shortcode
 * to copy and "Add to a new page" and what the site still needs for
 * directories to work fully (DirectoryService::prerequisites(): pretty
 * permalinks, an account page), each as a notice with its one-click fix.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Badge, Button, Notice, UsedOn, newPageUrl } from '@wpuf/components';
import { ExternalLink, FilePlus2, FileText, Pencil } from 'lucide-react';
import ShortcodeCopy from '../../forms-list/components/ShortcodeCopy';
import { copyText } from '../../tools/api';

// Pages named in the bar; the rest open the pages dialog.
const NAMED = 3;
const STATUS = {
    draft: __( 'Draft', 'wp-user-frontend' ),
    pending: __( 'Pending', 'wp-user-frontend' ),
    private: __( 'Private', 'wp-user-frontend' ),
    future: __( 'Scheduled', 'wp-user-frontend' ),
};
const ICON_LINK = 'inline-flex items-center justify-center size-6 rounded text-gray-400 no-underline hover:bg-gray-100 hover:text-gray-700 focus-visible:text-primary';

/**
 * @param {Object}   props
 * @param {number}   props.id     Directory id (0: not created yet).
 * @param {string}   props.title  Directory title.
 * @param {Object[]} props.pages  { id, title, view, edit } showing it.
 * @param {Object[]} props.checks Site prerequisites.
 */
export default function Readiness( { id, title, pages = [], checks = [] } ) {
    const shortcode = `[wpuf_user_listing id="${ id }"]`;
    const [ copied, setCopied ] = useState( '' );
    const onCopy = ( text, key ) => copyText( text ).then( () => {
        setCopied( key );
        setTimeout( () => setCopied( '' ), 1500 );
    } );

    return (
        <div className="mt-6 flex flex-col gap-3">
            { id > 0 && (
                <div className="flex flex-col gap-3 rounded-[10px] border border-solid border-gray-200 bg-white px-5 py-4 text-sm shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <span className="font-medium text-gray-900">
                            { pages.length
                                /* translators: %d: number of pages */
                                ? sprintf( _n( 'Shown on %d page', 'Shown on %d pages', pages.length, 'wp-user-frontend' ), pages.length )
                                : __( 'Shown on', 'wp-user-frontend' ) }
                        </span>
                        <div className="flex flex-wrap items-center gap-3">
                            <ShortcodeCopy shortcode={ shortcode } copiedKey="bar" currentCopiedKey={ copied } onCopy={ onCopy } />
                            <Button size="xs" variant="secondary" href={ newPageUrl( title, shortcode ) } target="_blank" rel="noopener noreferrer">
                                <FilePlus2 size={ 12 } aria-hidden="true" />
                                { __( 'Add to a new page', 'wp-user-frontend' ) }
                            </Button>
                        </div>
                    </div>
                    { pages.length ? (
                        <ul className="m-0 flex list-none flex-wrap items-center gap-2 p-0">
                            { pages.slice( 0, NAMED ).map( ( page ) => (
                                <li key={ page.id } className="m-0 inline-flex max-w-full items-center gap-1.5 rounded-md border border-solid border-gray-200 bg-gray-50 py-1 pl-2.5 pr-1">
                                    <FileText size={ 14 } className="shrink-0 text-gray-400" aria-hidden="true" />
                                    <span className="max-w-[220px] truncate text-[13px] font-medium text-gray-900" title={ page.title }>{ page.title }</span>
                                    { STATUS[ page.status ] && <Badge tone="neutral">{ STATUS[ page.status ] }</Badge> }
                                    { page.view && (
                                        /* translators: %s: page title */
                                        <a href={ page.view } target="_blank" rel="noopener noreferrer" className={ ICON_LINK } title={ __( 'View', 'wp-user-frontend' ) } aria-label={ sprintf( __( 'View %s', 'wp-user-frontend' ), page.title ) }>
                                            <ExternalLink size={ 13 } aria-hidden="true" />
                                        </a>
                                    ) }
                                    { page.edit && (
                                        /* translators: %s: page title */
                                        <a href={ page.edit } target="_blank" rel="noopener noreferrer" className={ ICON_LINK } title={ __( 'Edit', 'wp-user-frontend' ) } aria-label={ sprintf( __( 'Edit %s', 'wp-user-frontend' ), page.title ) }>
                                            <Pencil size={ 13 } aria-hidden="true" />
                                        </a>
                                    ) }
                                </li>
                            ) ) }
                            { pages.length > NAMED && (
                                <li className="m-0">
                                    { /* The lists' dialog with every page; its button reads "N pages". */ }
                                    <UsedOn pages={ pages } title={ title } shortcode={ shortcode } />
                                </li>
                            ) }
                        </ul>
                    ) : (
                        <span className="text-gray-500">{ __( 'Not on a page yet: visitors cannot see this directory. Add the shortcode to a page or create one.', 'wp-user-frontend' ) }</span>
                    ) }
                </div>
            ) }

            { checks.map( ( check ) => (
                <Notice
                    key={ check.key }
                    tone={ check.tone }
                    title={ check.title }
                    action={ check.action && (
                        <Button size="sm" variant="secondary" href={ check.action.url }>{ check.action.label }</Button>
                    ) }
                >
                    { check.message }
                </Notice>
            ) ) }
        </div>
    );
}
