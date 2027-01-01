/**
 * "Used on" cell of the forms lists: the posts and pages that show the form
 * (shortcode, block or Elementor widget; `wpuf/v1/admin/forms/pages`),
 * through the shared UsedOn cell, with a note when the form is a draft.
 *
 * @since WPUF_SINCE
 */
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { SkeletonBar, UsedOn, newPageUrl as sharedNewPageUrl } from '@wpuf/components';

import { store } from '../store';

/**
 * WordPress's new page screen with the form's shortcode in it.
 *
 * @param {Object} form      Form row (post_title).
 * @param {string} shortcode Shortcode.
 *
 * @return {string} URL.
 */
export const newPageUrl = ( form, shortcode ) => sharedNewPageUrl( form.post_title, shortcode );

/**
 * @param {Object} props
 * @param {Object} props.form      Form row (ID, post_title, form_status).
 * @param {string} props.shortcode Shortcode a new page gets.
 */
export default function FormPages( { form, shortcode } ) {
    const pages = useSelect( ( select ) => select( store ).getPages( form.ID ), [ form.ID ] );

    if ( undefined === pages ) {
        return <SkeletonBar className="h-3.5 w-24" />;
    }

    if ( null === pages ) {
        return <span className="text-gray-400">&mdash;</span>;
    }

    // A draft form on a page shows visitors an error instead of the form.
    const note = pages.length && 'publish' !== form.form_status ? (
        <span className="mt-1 block text-xs text-amber-700" title={ __( 'Visitors see "Please make sure you\'ve published your form." Publish the form from its menu.', 'wp-user-frontend' ) }>
            { __( 'Draft: not shown to visitors', 'wp-user-frontend' ) }
        </span>
    ) : null;

    return <UsedOn pages={ pages } title={ form.post_title } shortcode={ shortcode } note={ note } />;
}
