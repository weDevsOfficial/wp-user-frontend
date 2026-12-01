/**
 * A member's picture: the profile photo or Gravatar, and the initials when
 * there is none (the Gravatar URL asks for a 404 instead of a placeholder).
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { Avatar } from '@wpuf/frontend-kit';

/**
 * @param {Object} props
 * @param {Object} props.member    { avatar, initials, name }
 * @param {number} props.size      Pixels.
 * @param {string} [props.className] Extra classes.
 */
export default function MemberAvatar( { member, size, className = '' } ) {
    const [ failed, setFailed ] = useState( false );
    const url = failed ? '' : member.avatar;

    return (
        <span className={ `wpuf-ud-avatar ${ className }` } style={ { width: size, height: size } }>
            { url ? (
                <img src={ url } alt={ member.name } width={ size } height={ size } loading="lazy" onError={ () => setFailed( true ) } />
            ) : (
                <Avatar initials={ member.initials } alt={ member.name } size={ size } />
            ) }
        </span>
    );
}
