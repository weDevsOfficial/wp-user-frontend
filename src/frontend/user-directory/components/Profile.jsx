/**
 * A member's profile (develop's profile layout-2): back to the directory,
 * cover, avatar over the cover, name, email and website, Message / Edit
 * Profile, the bio (long ones fold), then the tabs. The card's data shows
 * while the rest of the profile loads.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice, Skeleton, SkeletonLines, icons } from '@wpuf/frontend-kit';

import MemberAvatar from './MemberAvatar';
import ProfileTabs from './ProfileTabs';
import SocialIcons from './SocialIcons';

const { ArrowLeft, Globe, Mail, MessageSquare, Pencil } = icons;

const BIO_WORDS = 150;

/**
 * @param {Object}   props
 * @param {Object}   props.slice     Store slice (profile, tabs, tab).
 * @param {string}   props.backHref  The list URL.
 * @param {Function} props.onBack    Back to the list in place.
 * @param {Function} props.onTab     ( tab ) => void
 * @param {Function} props.onPage    ( tab, page ) => void
 */
export default function Profile( { slice, backHref, onBack, onTab, onPage } ) {
    const profile = slice.profile;
    const heading = useRef( null );
    const [ fullBio, setFullBio ] = useState( false );
    const words = ( profile.bio || '' ).trim().split( /\s+/ ).filter( Boolean );
    const longBio = words.length > BIO_WORDS;

    // Opened from the list: keyboards and screen readers land on the name.
    useEffect( () => heading.current?.focus( { preventScroll: true } ), [ profile.id ] );

    let website = '';

    try {
        website = profile.website ? new URL( profile.website ).host : '';
    } catch ( e ) {
        website = profile.website;
    }

    return (
        <div className="wpuf-ud-profile">
            <a className="wpuf-ud-back" href={ backHref } onClick={ ( event ) => {
                event.preventDefault();
                onBack();
            } }>
                <ArrowLeft size={ 16 } aria-hidden="true" />
                { __( 'Back to Directory', 'wp-user-frontend' ) }
            </a>

            { slice.error && <Notice kind="error">{ slice.error }</Notice> }

            <div className="wpuf-ud-profile__cover">
                { profile.cover && <img src={ profile.cover } alt={ `${ profile.name } ${ __( 'cover photo', 'wp-user-frontend' ) }` } /> }
            </div>

            <div className="wpuf-ud-profile__head">
                <MemberAvatar member={ profile } size={ 128 } className="wpuf-ud-profile__avatar" />
                <h1 ref={ heading } tabIndex={ -1 } className="wpuf-ud-profile__name">{ profile.display || profile.name }</h1>

                { ( profile.email || website ) && (
                    <div className="wpuf-ud-profile__contact">
                        { profile.email && (
                            <a href={ `mailto:${ profile.email }` }>
                                <span className="wpuf-ud-profile__icon" aria-hidden="true"><Mail size={ 18 } /></span>
                                <span><small>{ __( 'Email', 'wp-user-frontend' ) }</small>{ profile.email }</span>
                            </a>
                        ) }
                        { website && (
                            <a href={ profile.website } target="_blank" rel="noopener noreferrer nofollow">
                                <span className="wpuf-ud-profile__icon" aria-hidden="true"><Globe size={ 18 } /></span>
                                <span><small>{ __( 'Website', 'wp-user-frontend' ) }</small>{ website }</span>
                            </a>
                        ) }
                    </div>
                ) }

                <SocialIcons socials={ profile.socials } name={ profile.name } />

                { ( profile.messageUrl || profile.editUrl ) && (
                    <div className="wpuf-ud-profile__actions">
                        { profile.messageUrl && (
                            <a className="wpuf-ud-button wpuf-ud-button--icon" href={ profile.messageUrl } aria-label={ __( 'Send a message', 'wp-user-frontend' ) }>
                                <MessageSquare size={ 18 } aria-hidden="true" />
                            </a>
                        ) }
                        { profile.editUrl && (
                            <a className="wpuf-ud-button" href={ profile.editUrl }>
                                <Pencil size={ 16 } aria-hidden="true" />
                                { __( 'Edit Profile', 'wp-user-frontend' ) }
                            </a>
                        ) }
                    </div>
                ) }

                { words.length > 0 && (
                    <p className="wpuf-ud-profile__bio">
                        { longBio && ! fullBio ? words.slice( 0, BIO_WORDS ).join( ' ' ) + '…' : profile.bio }
                        { longBio && (
                            <button type="button" className="wpuf-ud-link" aria-expanded={ fullBio } onClick={ () => setFullBio( ! fullBio ) }>
                                { fullBio ? __( 'Show Less', 'wp-user-frontend' ) : __( 'Show More', 'wp-user-frontend' ) }
                            </button>
                        ) }
                    </p>
                ) }
            </div>

            { profile.partial ? (
                <div className="wpuf-ud-tabs-skeleton" aria-busy="true">
                    <Skeleton height={ 44 } />
                    <SkeletonLines lines={ 4 } />
                </div>
            ) : (
                <ProfileTabs profile={ profile } slice={ slice } onTab={ onTab } onPage={ onPage } />
            ) }
        </div>
    );
}
