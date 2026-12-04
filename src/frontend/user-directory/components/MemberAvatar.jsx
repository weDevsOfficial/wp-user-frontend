/**
 * A member's picture: the profile photo or Gravatar, and the initials when
 * there is none or it fails. Lazy by default (eager for what shows first),
 * decoded off the main thread, on a grey box of its size that fades into
 * the photo, so nothing shifts while it loads.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { Avatar } from '@wpuf/frontend-kit';

/**
 * @param {Object}  props
 * @param {Object}  props.member      { avatar, initials, name }
 * @param {number}  props.size        Pixels.
 * @param {boolean} [props.eager]     In view at once (first row, profile): load now.
 * @param {string}  [props.className] Extra classes.
 */
export default function MemberAvatar( { member, size, eager = false, className = '' } ) {
    const [ failed, setFailed ] = useState( false );
    const [ loaded, setLoaded ] = useState( false );
    const url = failed ? '' : member.avatar;

    return (
        <span className={ `wpuf-ud-avatar ${ url && ! loaded ? 'is-loading' : '' } ${ className }` } style={ { width: size, height: size } }>
            { url ? (
                <img
                    src={ url }
                    alt={ member.name }
                    width={ size }
                    height={ size }
                    loading={ eager ? 'eager' : 'lazy' }
                    decoding="async"
                    onLoad={ () => setLoaded( true ) }
                    onError={ () => setFailed( true ) }
                />
            ) : (
                <Avatar initials={ member.initials } alt={ member.name } size={ size } />
            ) }
        </span>
    );
}
