/**
 * A member in the directory: develop's card (avatar, name, email, website,
 * phone, social links, View Profile). The layout's look comes from the
 * list's `wpuf-ud--<layout>` class (user-directory.css).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

import MemberAvatar from './MemberAvatar';
import SocialIcons from './SocialIcons';

/**
 * @param {Object}   props
 * @param {Object}   props.member     Card data (MemberService::row()).
 * @param {number}   props.avatarSize Pixels.
 * @param {string}   props.href       Profile URL.
 * @param {Function} props.onOpen     Open the profile in place.
 */
export default function MemberCard( { member, avatarSize, href, onOpen } ) {
    const open = ( event ) => {
        // New tab / window: let the browser follow the link.
        if ( event.metaKey || event.ctrlKey || event.shiftKey || 1 === event.button ) {
            return;
        }

        event.preventDefault();
        onOpen( member );
    };

    return (
        <li className="wpuf-ud-card">
            <MemberAvatar member={ member } size={ avatarSize } />
            <div className="wpuf-ud-card__body">
                <h3 className="wpuf-ud-card__name">{ member.name }</h3>
                { member.email && <p className="wpuf-ud-card__line"><a href={ `mailto:${ member.email }` }>{ member.email }</a></p> }
                { member.website && <p className="wpuf-ud-card__line"><a href={ member.website } target="_blank" rel="noopener noreferrer nofollow">{ member.website }</a></p> }
                { member.phone && <p className="wpuf-ud-card__line"><a href={ `tel:${ member.phone }` }>{ member.phone }</a></p> }
                <SocialIcons socials={ member.socials } name={ member.name } />
            </div>
            <a className="wpuf-ud-button" href={ href } onClick={ open }>
                { __( 'View Profile', 'wp-user-frontend' ) }
                <span className="wpuf-ud-sr">, { member.display }</span>
            </a>
        </li>
    );
}
