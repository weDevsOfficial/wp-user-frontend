/**
 * "Used on" cell of a list (forms, user directories): the posts and pages
 * that show the item. One page shows inline with its Edit link; several open
 * a dialog with View / Edit for each; none shows a muted "Not on a page".
 * The dialog ends with "Add to a new page" (WordPress's new page screen with
 * the shortcode in it, newPageUrl()).
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { ExternalLink, FileText, Plus } from 'lucide-react';

import Badge from './Badge';
import Button from './Button';
import Modal from './Modal';

const STATUS = {
    draft: __( 'Draft', 'wp-user-frontend' ),
    pending: __( 'Pending', 'wp-user-frontend' ),
    private: __( 'Private', 'wp-user-frontend' ),
    future: __( 'Scheduled', 'wp-user-frontend' ),
};

const LINK = 'inline-flex items-center gap-1 text-[13px] font-medium text-gray-900 no-underline hover:text-primary hover:underline focus-visible:text-primary';

/**
 * WordPress's new page screen with a shortcode in it (core
 * `post-new.php?post_type=page&post_title=&content=`, relative to wp-admin):
 * nothing is created until the admin publishes.
 *
 * @param {string} title     Page title.
 * @param {string} shortcode Shortcode.
 *
 * @return {string} URL.
 */
export const newPageUrl = ( title, shortcode ) => addQueryArgs( 'post-new.php', {
    post_type: 'page',
    post_title: title,
    // The new page screen escapes quotes in prefilled content (`&quot;`),
    // which breaks the attributes: send values without quotes (valid
    // shortcode syntax while a value has no spaces).
    content: shortcode.replace( /"([^"\s]*)"/g, '$1' ),
} );

/**
 * @param {Object}   props
 * @param {Object[]} props.pages     { id, title, status, type, view, edit }
 * @param {string}   props.title     The item's name (dialog title).
 * @param {string}   props.shortcode Shortcode a new page gets.
 * @param {*}        [props.note]    Line under the cell (e.g. a draft warning).
 */
export default function UsedOn( { pages, title, shortcode, note = null } ) {
    const [ open, setOpen ] = useState( false );

    if ( ! pages.length ) {
        return <span className="text-gray-400">{ __( 'Not on a page', 'wp-user-frontend' ) }</span>;
    }

    if ( 1 === pages.length ) {
        const page = pages[ 0 ];

        return (
            <div>
                <div className="flex items-center gap-2">
                    <a
                        href={ page.view || page.edit }
                        target="_blank"
                        rel="noopener noreferrer"
                        className={ LINK }
                        /* translators: 1: post type label, 2: title */
                        title={ sprintf( __( '%1$s: %2$s', 'wp-user-frontend' ), page.type, page.title ) }
                    >
                        <span className="max-w-[180px] truncate">{ page.title }</span>
                        <ExternalLink size={ 12 } className="shrink-0 text-gray-400" aria-hidden="true" />
                    </a>
                    { STATUS[ page.status ] && <Badge tone="neutral">{ STATUS[ page.status ] }</Badge> }
                    { page.edit && page.view && (
                        <a href={ page.edit } target="_blank" rel="noopener noreferrer" className="text-xs text-gray-500 no-underline hover:text-primary hover:underline">
                            { __( 'Edit', 'wp-user-frontend' ) }
                        </a>
                    ) }
                </div>
                { note }
            </div>
        );
    }

    return (
        <>
            <button
                type="button"
                onClick={ () => setOpen( true ) }
                className="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-medium text-gray-900 hover:text-primary hover:underline focus-visible:text-primary"
            >
                <FileText size={ 14 } className="text-gray-400" aria-hidden="true" />
                { /* translators: %d: number of pages */ }
                { sprintf( _n( '%d page', '%d pages', pages.length, 'wp-user-frontend' ), pages.length ) }
            </button>
            { note }
            <Modal
                open={ open }
                onClose={ () => setOpen( false ) }
                /* translators: %s: form or directory name */
                title={ sprintf( __( 'Pages showing %s', 'wp-user-frontend' ), title ) }
                className="sm:max-w-2xl"
            >
                { /* The lists' table look: uppercase gray header, 56px rows. */ }
                <div data-wpuf-ui="" className="overflow-hidden rounded-[10px] border border-solid border-gray-200">
                    <table className="w-full border-collapse text-left">
                        <thead className="border-0 border-b border-solid border-gray-200 bg-white">
                            <tr className="h-10 text-xs font-normal uppercase leading-[1.4] text-[#828282]">
                                <th scope="col" className="px-4 font-normal">{ __( 'Title', 'wp-user-frontend' ) }</th>
                                <th scope="col" className="px-2 font-normal">{ __( 'Type', 'wp-user-frontend' ) }</th>
                                <th scope="col" className="px-2 font-normal">{ __( 'Status', 'wp-user-frontend' ) }</th>
                                <th scope="col" className="px-4 font-normal">
                                    <span className="sr-only">{ __( 'Actions', 'wp-user-frontend' ) }</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            { pages.map( ( page ) => (
                                <tr key={ page.id } className="h-14 border-0 border-b border-solid border-gray-200 bg-white last:border-b-0 hover:bg-gray-50">
                                    <td className="max-w-[220px] px-4 py-2.5 align-middle text-[13px] font-medium text-gray-900">
                                        <span className="block truncate" title={ page.title }>{ page.title }</span>
                                    </td>
                                    <td className="whitespace-nowrap px-2 py-2.5 align-middle text-[13px] text-gray-500">{ page.type }</td>
                                    <td className="whitespace-nowrap px-2 py-2.5 align-middle">
                                        <Badge tone={ 'publish' === page.status ? 'primary' : 'neutral' }>
                                            { STATUS[ page.status ] || __( 'Published', 'wp-user-frontend' ) }
                                        </Badge>
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-2.5 align-middle">
                                        <div className="flex justify-end gap-2">
                                            { page.view && (
                                                <Button size="xs" variant="secondary" href={ page.view } target="_blank" rel="noopener noreferrer">
                                                    { __( 'View', 'wp-user-frontend' ) }
                                                    <ExternalLink size={ 12 } aria-hidden="true" />
                                                </Button>
                                            ) }
                                            { page.edit && (
                                                <Button size="xs" variant="secondary" href={ page.edit } target="_blank" rel="noopener noreferrer">
                                                    { __( 'Edit', 'wp-user-frontend' ) }
                                                </Button>
                                            ) }
                                        </div>
                                    </td>
                                </tr>
                            ) ) }
                        </tbody>
                    </table>
                </div>
                <div className="mt-4 flex justify-end">
                    <Button size="sm" href={ newPageUrl( title, shortcode ) } target="_blank" rel="noopener noreferrer">
                        <Plus size={ 14 } aria-hidden="true" />
                        { __( 'Add to a new page', 'wp-user-frontend' ) }
                    </Button>
                </div>
            </Modal>
        </>
    );
}
