/**
 * Pagination: Previous, up to five page numbers around the current page,
 * Next. Real links (hrefFor) the app intercepts.
 *
 * kit.css keeps `.wpuf-pagination` (the row) for the server's pagination
 * markup (wpuf_pagination()).
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import cn from './cn';

// No text colour here: the current page and the others set their own (a shared one won by CSS order).
const LINK = 'inline-flex items-center min-h-8 py-1 px-3 border rounded-fe no-underline text-[13px]';

/**
 * @param {Object}   props
 * @param {number}   props.page     Current page.
 * @param {number}   props.pages    Page count.
 * @param {Function} props.onChange Called with the picked page.
 * @param {Function} [props.hrefFor] URL of a page.
 */
export function Pagination( { page, pages, onChange, hrefFor } ) {
    if ( pages <= 1 ) {
        return null;
    }

    const numbers = [];

    for ( let n = Math.max( 1, page - 2 ); n <= Math.min( pages, page + 2 ); n++ ) {
        numbers.push( n );
    }

    const link = ( n, label, className = '' ) => (
        <a
            key={ typeof label === 'string' ? label : n }
            href={ hrefFor ? hrefFor( n ) : '#' }
            className={ cn( 'wpuf-pagination__link', LINK, n === page ? 'is-current bg-fe-primary border-fe-primary text-fe-primary-text' : 'text-fe-text border-fe-border hover:bg-fe-hover', className ) }
            aria-current={ n === page ? 'page' : undefined }
            onClick={ ( event ) => {
                event.preventDefault();
                onChange( n );
            } }
        >
            { label }
        </a>
    );

    return (
        /* translators: %1$d: current page, %2$d: total pages */
        <nav className="wpuf-pagination" aria-label={ sprintf( __( 'Page %1$d of %2$d', 'wp-user-frontend' ), page, pages ) }>
            { page > 1 && link( page - 1, __( 'Previous', 'wp-user-frontend' ), 'wpuf-pagination__prev' ) }
            { numbers.map( ( n ) => link( n, String( n ) ) ) }
            { page < pages && link( page + 1, __( 'Next', 'wp-user-frontend' ), 'wpuf-pagination__next' ) }
        </nav>
    );
}

export default Pagination;
