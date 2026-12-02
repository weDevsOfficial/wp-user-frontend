/**
 * The A-Z index bar (Pro, the classic az-index.php): "All" and one button
 * per letter; letters no member starts with are dimmed and disabled. A pick
 * narrows the list on the server (`az_letter`), together with the search,
 * facets and tag.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split( '' );

/**
 * @param {Object}   props
 * @param {Object}   props.az     { by, letters } (letters with members; empty: all enabled).
 * @param {string}   props.active Active letter, '' for All.
 * @param {Function} props.onPick ( letter ) => void
 */
export default function AzIndex( { az, active, onPick } ) {
    const available = az.letters || [];
    const button = ( letter, label, enabled ) => (
        <button
            key={ letter || 'all' }
            type="button"
            className="wpuf-ud-az__letter"
            aria-pressed={ active === letter }
            disabled={ ! enabled }
            onClick={ () => onPick( letter ) }
        >
            { label }
        </button>
    );

    return (
        <nav className="wpuf-ud-az" aria-label={ __( 'Alphabetical index', 'wp-user-frontend' ) } data-index-by={ az.by }>
            { button( '', __( 'All', 'wp-user-frontend' ), true ) }
            { LETTERS.map( ( letter ) => button( letter, letter, ! available.length || available.includes( letter ) || active === letter ) ) }
        </nav>
    );
}
