/**
 * The builder header's shortcode chip (`#ID`): click copies the shortcode.
 * Also on a post form's Overview and Submissions pages.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { writeText } from '../../../forms-list/hooks/useClipboard';

/**
 * @param {Object} props
 * @param {string} props.text  Shortcode to copy.
 * @param {string} props.label Chip text.
 */
export default function ShortcodeBadge( { text, label } ) {
    const [ copied, setCopied ] = useState( false );

    const copy = () => {
        // writeText falls back to a textarea copy on plain http admins (no Clipboard API there).
        writeText( text ).then( () => {
            setCopied( true );
            setTimeout( () => setCopied( false ), 2000 );
        } ).catch( () => {} );
    };

    return (
        <button
            type="button"
            className="group flex shrink-0 items-center px-2.5 py-1.5 rounded-md border border-gray-200 hover:border-gray-300 hover:cursor-pointer ml-3 text-gray-600 text-xs font-medium leading-none bg-gray-50"
            title={ __( 'Click to copy shortcode', 'wp-user-frontend' ) }
            onClick={ copy }
        >
            { label }
            <span className="ml-1.5">
                { copied ? (
                    <svg className="rotate-6 stroke-primary!" width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M5 13l4 4L19 7" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" stroke="currentColor" />
                    </svg>
                ) : (
                    <svg className="group-hover:rotate-6 group-hover:stroke-gray-500 stroke-gray-400" width="14" height="14" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M13.125 14.375V17.1875C13.125 17.7053 12.7053 18.125 12.1875 18.125H4.0625C3.54473 18.125 3.125 17.7053 3.125 17.1875V6.5625C3.125 6.04473 3.54473 5.625 4.0625 5.625H5.625C6.05089 5.625 6.46849 5.6605 6.875 5.7287M13.125 14.375H15.9375C16.4553 14.375 16.875 13.9553 16.875 13.4375V9.375C16.875 5.65876 14.1721 2.5738 10.625 1.9787C10.2185 1.9105 9.80089 1.875 9.375 1.875H7.8125C7.29473 1.875 6.875 2.29473 6.875 2.8125V5.7287M13.125 14.375H7.8125C7.29473 14.375 6.875 13.9553 6.875 13.4375V5.7287M16.875 11.25V9.6875C16.875 8.1342 15.6158 6.875 14.0625 6.875H12.8125C12.2947 6.875 11.875 6.45527 11.875 5.9375V4.6875C11.875 3.1342 10.6158 1.875 9.0625 1.875H8.125" stroke="#6B7280" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                ) }
            </span>
        </button>
    );
}
