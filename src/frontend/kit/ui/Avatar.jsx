/**
 * Avatar: the photo, or the initials on the primary colour.
 *
 * @since WPUF_SINCE
 */
import cn from './cn';

const BASE = 'inline-flex items-center justify-center flex-none rounded-[50%] object-cover font-semibold overflow-hidden';

/**
 * @param {Object} props
 * @param {string} [props.url]      Image URL, else initials.
 * @param {string} [props.initials] Fallback text.
 * @param {string} [props.alt]
 * @param {number} [props.size]     Pixels.
 */
export function Avatar( { url = '', initials = '', alt = '', size = 48, className = '' } ) {
    const style = { width: size, height: size, fontSize: Math.max( 12, Math.round( size / 2.5 ) ) };

    return url ? (
        <img className={ cn( 'wpuf-avatar', BASE, 'bg-fe-hover text-fe-text', className ) } src={ url } alt={ alt } width={ size } height={ size } style={ style } />
    ) : (
        <span className={ cn( 'wpuf-avatar wpuf-avatar--initials', BASE, 'bg-fe-primary text-fe-primary-text', className ) } style={ style } aria-label={ alt || undefined } role={ alt ? 'img' : undefined }>
            { initials }
        </span>
    );
}

export default Avatar;
