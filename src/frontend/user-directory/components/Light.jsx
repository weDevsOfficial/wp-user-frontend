/**
 * The member's photo as blurred light behind a card or a profile head;
 * without one the directory's colour stays.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';

/**
 * @param {Object} props
 * @param {string} props.src Photo.
 */
export default function Light( { src } ) {
    const [ failed, setFailed ] = useState( false );

    return (
        <span className="wpuf-ud-light" aria-hidden="true">
            { src && ! failed && <img src={ src } alt="" loading="lazy" decoding="async" onError={ () => setFailed( true ) } /> }
        </span>
    );
}
