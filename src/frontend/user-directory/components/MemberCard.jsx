/**
 * A member in the directory: develop's card (avatar, name, the layout's
 * lines among email / website / phone, social links, View Profile). The
 * look comes from the list's layout classes (layouts.js, user-directory.css).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

import MemberAvatar from './MemberAvatar';
import SocialIcons from './SocialIcons';

/**
 * @param {Object}   props
 * @param {Object}   props.member     Card data (MemberService::row()).
 * @param {Object}   props.layout     Layout (layouts.js).
 * @param {boolean}  props.eager      In the first row (load its photo now).
 * @param {number}   props.avatarSize Pixels.
 * @param {string}   props.href       Profile URL.
 * @param {Function} props.onOpen     Open the profile in place.
 */
export default function MemberCard( { member, layout, eager, avatarSize, href, onOpen } ) {
    const shows = ( line ) => layout.lines.includes( line ) && member[ line ];

    const open = ( event ) => {
        // New tab / window: let the browser follow the link.
        if ( event.metaKey || event.ctrlKey || event.shiftKey || 1 === event.button ) {
            return;
        }

        event.preventDefault();
        onOpen( member );
    };

    const button = (
        <a className="wpuf-ud-button" href={ href } onClick={ open }>
            { __( 'View Profile', 'wp-user-frontend' ) }
            <span className="wpuf-ud-sr">, { member.display }</span>
        </a>
    );

    return (
        <li className="wpuf-ud-card">
            { /* The photo opens the profile too; one tab stop per member (the name). */ }
            <a className="wpuf-ud-card__photo" href={ href } onClick={ open } tabIndex={ -1 } aria-hidden="true">
                <MemberAvatar member={ member } size={ avatarSize } eager={ eager } />
            </a>
            <div className="wpuf-ud-card__body">
                <div className="wpuf-ud-card__info">
                    <h3 className="wpuf-ud-card__name"><a href={ href } onClick={ open }>{ member.name }</a></h3>
                    { shows( 'email' ) && <p className="wpuf-ud-card__line"><a href={ `mailto:${ member.email }` }>{ member.email }</a></p> }
                    { shows( 'website' ) && <p className="wpuf-ud-card__line"><a href={ member.website } target="_blank" rel="noopener noreferrer nofollow">{ member.website }</a></p> }
                    { shows( 'phone' ) && <p className="wpuf-ud-card__line"><a href={ `tel:${ member.phone }` }>{ member.phone }</a></p> }
                    <SocialIcons socials={ member.socials } name={ member.name } />
                </div>
                { ! layout.buttonSide && button }
            </div>
            { layout.buttonSide && button }
        </li>
    );
}
