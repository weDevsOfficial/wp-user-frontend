/**
 * The A-Z index bar (Pro, the classic az-index.php): "All" and one button
 * per letter; letters no member starts with are dimmed and disabled. A pick
 * narrows the list on the server (`az_letter`), together with the search,
 * facets and tag.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { cn } from '@wpuf/frontend-kit';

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
            className={ cn(
                'wpuf-ud-az__letter inline-flex items-center justify-center min-w-[30px] py-1 px-2 [border:0] rounded-[var(--wpuf-ud-own-radius-sm,4px)] [font-family:inherit] [font-style:inherit] text-[14px] font-medium leading-[20px]',
                active === letter ? 'bg-[color:var(--wpuf-ud-primary)]! text-[color:var(--wpuf-ud-primary-text)]!' : 'bg-[color:var(--wpuf-ud-surface)]! text-[color:var(--wpuf-ud-body)]! hover:bg-[color:var(--wpuf-ud-own-soft,#f3f4f6)]!',
                'cursor-pointer disabled:bg-[color:var(--wpuf-ud-surface)]! disabled:text-[color:var(--wpuf-ud-border)]! disabled:cursor-not-allowed'
            ) }
            aria-pressed={ active === letter }
            disabled={ ! enabled }
            onClick={ () => onPick( letter ) }
        >
            { label }
        </button>
    );

    return (
        <nav className="wpuf-ud-az flex flex-wrap items-center gap-1 mt-0 mx-0 mb-4" aria-label={ __( 'Alphabetical index', 'wp-user-frontend' ) } data-index-by={ az.by }>
            { button( '', __( 'All', 'wp-user-frontend' ), true ) }
            { LETTERS.map( ( letter ) => button( letter, letter, ! available.length || available.includes( letter ) || active === letter ) ) }
        </nav>
    );
}
