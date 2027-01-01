/**
 * Spinner: the loading ring, alone (SPINNER, used by the busy Button) or
 * with an accessible label.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import cn from './cn';

// The keyframes (wpuf-spin) stay in kit.css.
export const SPINNER = 'wpuf-spinner inline-block size-4 border-2 border-current border-r-transparent rounded-[50%] align-middle animate-[wpuf-spin_0.7s_linear_infinite]';

/** A loading spinner with an accessible label. */
export function Spinner( { label = __( 'Loading…', 'wp-user-frontend' ), className = '' } ) {
    return (
        <span className={ cn( 'wpuf-spinner-wrap inline-flex items-center text-fe-muted', className ) } role="status">
            <span className={ SPINNER } aria-hidden="true" />
            <span className="wpuf-sr-only">{ label }</span>
        </span>
    );
}

export default Spinner;
