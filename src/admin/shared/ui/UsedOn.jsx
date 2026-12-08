/**
 * "Used on" cell of a list (forms, user directories): the posts and pages
 * that show the item. One page or several open the same dialog with View /
 * Edit for each ("1 page", "3 pages"); none offers "Add to a page" right away.
 * The dialog ends with "Add to a new page" (WordPress's new page screen with
 * the shortcode in it, newPageUrl()).
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { ExternalLink, FileText, Pencil, Plus } from 'lucide-react';

import Badge from './Badge';
import Button from './Button';
import Modal from './Modal';

const STATUS = {
    draft: __( 'Draft', 'wp-user-frontend' ),
    pending: __( 'Pending', 'wp-user-frontend' ),
    private: __( 'Private', 'wp-user-frontend' ),
    future: __( 'Scheduled', 'wp-user-frontend' ),
};

// "Add to a page" and "N pages" are chips: icon (and count) only, the words on hover /
// keyboard focus. Added to the page once (not once per row); inline styles below, as the
// lists' table resets link and button spacing.
const CHIP_CSS = '.wpuf-used-on-chip .wpuf-used-on-chip__label{display:none;white-space:nowrap}.wpuf-used-on-chip:hover,.wpuf-used-on-chip:focus-visible{border-color:#059669!important;color:#059669!important}.wpuf-used-on-chip:hover .wpuf-used-on-chip__label,.wpuf-used-on-chip:focus-visible .wpuf-used-on-chip__label{display:inline}';
const CHIP = { display: 'inline-flex', alignItems: 'center', gap: 4, height: 24, minWidth: 24, padding: '0 7px', boxSizing: 'border-box', borderRadius: 999, background: '#fff', fontSize: 13, fontWeight: 500, lineHeight: 1, cursor: 'pointer', textDecoration: 'none', transition: 'border-color .15s ease, color .15s ease' };

const chipStyles = () => {
    if ( document.getElementById( 'wpuf-used-on-chip' ) ) {
        return;
    }

    const style = document.createElement( 'style' );

    style.id = 'wpuf-used-on-chip';
    style.textContent = CHIP_CSS;
    document.head.append( style );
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

    chipStyles();

    if ( ! pages.length ) {
        // Quick action: the new page screen with the shortcode in it.
        // Only the icon until hover or keyboard focus shows the words (a column of
        // "Add to a page" rows was noise); screen readers get the name either way.
        return (
            <a
                href={ newPageUrl( title, shortcode ) }
                target="_blank"
                rel="noopener noreferrer"
                aria-label={ __( 'Add to a page', 'wp-user-frontend' ) }
                className="wpuf-used-on-chip justify-center text-gray-500"
                style={ { ...CHIP, padding: '0 5px', border: '1px dashed #d1d5db' } }
            >
                <Plus size={ 12 } className="shrink-0" aria-hidden="true" />
                <span className="wpuf-used-on-chip__label" aria-hidden="true">{ __( 'Add to a page', 'wp-user-frontend' ) }</span>
            </a>
        );
    }

    return (
        <>
            <button
                type="button"
                onClick={ () => setOpen( true ) }
                /* translators: %d: number of pages */
                aria-label={ sprintf( _n( 'Shown on %d page', 'Shown on %d pages', pages.length, 'wp-user-frontend' ), pages.length ) }
                className="wpuf-used-on-chip text-gray-900"
                style={ { ...CHIP, border: '1px solid #e5e7eb' } }
            >
                <FileText size={ 13 } className="shrink-0 text-gray-400" aria-hidden="true" />
                { pages.length }
                <span className="wpuf-used-on-chip__label" aria-hidden="true">{ _n( 'page', 'pages', pages.length, 'wp-user-frontend' ) }</span>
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
                                                    <Pencil size={ 12 } aria-hidden="true" />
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
