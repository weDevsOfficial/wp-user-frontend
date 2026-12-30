/**
 * A member's profile in the directory's profile layout (profileLayouts.js):
 * back to the directory, cover, avatar, name, contact details, Message /
 * Edit Profile, social links, the bio (long ones fold), then the tabs.
 * The pieces are the same in every layout; the layout decides where they
 * sit (centred, sidebar beside the tabs, banner) and how contact and
 * social links show. The card's data shows while the rest loads.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useDispatch } from '@wordpress/data';
import { AvatarPhoto, CoverPhotoActions, Notice, Skeleton, SkeletonLines, icons } from '@wpuf/frontend-kit';

import { store } from '../store';

import { profileLayoutOf } from '../profileLayouts';
import Light from './Light';
import MemberAvatar from './MemberAvatar';
import ProfileTabs from './ProfileTabs';
import SocialIcons, { SocialList } from './SocialIcons';

const { ArrowLeft, Globe, Mail, MapPin, MessageSquare, Pencil, Phone } = icons;

const BIO_WORDS = 150;

const hostOf = ( url ) => {
    try {
        return new URL( url ).host;
    } catch ( e ) {
        return url;
    }
};

/**
 * The member's contact details: email, website, phone, address (as each layout shows them).
 *
 * @param {Object} profile Profile data.
 * @return {Object[]} { key, icon, label, value, href, external }
 */
export const contactsOf = ( profile ) => [
    profile.email && { key: 'email', icon: Mail, label: __( 'Email', 'wp-user-frontend' ), value: profile.email, href: `mailto:${ profile.email }` },
    profile.website && { key: 'website', icon: Globe, label: __( 'Website', 'wp-user-frontend' ), value: hostOf( profile.website ), href: profile.website, external: true },
    profile.phone && { key: 'phone', icon: Phone, label: __( 'Phone', 'wp-user-frontend' ), value: profile.phone, href: `tel:${ profile.phone }` },
    profile.address && { key: 'address', icon: MapPin, label: __( 'Address', 'wp-user-frontend' ), value: profile.address },
].filter( Boolean );

function Contact( { profile, variant, children } ) {
    const items = contactsOf( profile ).filter( ( item ) => 'inline' !== variant || [ 'email', 'website' ].includes( item.key ) );

    // In the centred row Message is one more item, not a button.
    if ( 'circles' === variant && profile.messageUrl ) {
        items.push( { key: 'message', icon: MessageSquare, label: __( 'Message', 'wp-user-frontend' ), value: __( 'Send a message', 'wp-user-frontend' ), href: profile.messageUrl } );
    }

    if ( ! items.length ) {
        return children || null;
    }

    return (
        <ul className={ `wpuf-ud-contact wpuf-ud-contact--${ variant }` }>
            { items.map( ( item ) => {
                const Icon = item.icon;
                const value = [ 'circles', 'rows' ].includes( variant ) ? <span><small>{ item.label }</small>{ item.value }</span> : <span>{ item.value }</span>;
                const icon = 'inline' === variant ? null : <span className="wpuf-ud-contact__icon" aria-hidden="true"><Icon size={ 'circles' === variant ? 18 : 16 } /></span>;

                return (
                    <li key={ item.key }>
                        { item.href ? (
                            <a href={ item.href } { ...( item.external ? { target: '_blank', rel: 'noopener noreferrer nofollow' } : {} ) }>{ icon }{ value }</a>
                        ) : (
                            <span className="wpuf-ud-contact__text">{ icon }{ value }</span>
                        ) }
                    </li>
                );
            } ) }
            { children && <li>{ children }</li> }
        </ul>
    );
}

const hasActions = ( profile ) => !! ( profile.messageUrl || profile.editUrl );

function Actions( { profile, variant, labelled } ) {
    if ( ! hasActions( profile ) ) {
        return null;
    }

    const stack = 'stack' === variant;

    return (
        <div className={ `wpuf-ud-actions wpuf-ud-actions--${ variant }` }>
            { profile.editUrl && (
                <a className="wpuf-ud-button" href={ profile.editUrl }>
                    { stack ? <>{ __( 'Edit Profile', 'wp-user-frontend' ) }<Pencil size={ 16 } aria-hidden="true" /></> : <><Pencil size={ 16 } aria-hidden="true" />{ __( 'Edit Profile', 'wp-user-frontend' ) }</> }
                </a>
            ) }
            { profile.messageUrl && (
                <a className={ stack || labelled ? 'wpuf-ud-button' : 'wpuf-ud-button wpuf-ud-button--icon' } href={ profile.messageUrl } aria-label={ stack || labelled ? undefined : __( 'Send a message', 'wp-user-frontend' ) }>
                    { stack && <>{ __( 'Message', 'wp-user-frontend' ) }<MessageSquare size={ 16 } aria-hidden="true" /></> }
                    { ! stack && labelled && <><MessageSquare size={ 16 } aria-hidden="true" />{ __( 'Message', 'wp-user-frontend' ) }</> }
                    { ! stack && ! labelled && <MessageSquare size={ 18 } aria-hidden="true" /> }
                </a>
            ) }
        </div>
    );
}

const TAGS_SHOWN = 6;

/**
 * The member's tags (Pro Member Tags, the classic profile header): each
 * opens the directory filtered to it; past six, "+N more" shows the rest.
 *
 * @param {Object}   props
 * @param {Object[]} props.tags   { slug, name }
 * @param {Function} props.hrefOf ( slug ) => filtered list URL.
 * @param {Function} props.onTag  ( slug ) => void
 */
function Tags( { tags, hrefOf, onTag } ) {
    const [ all, setAll ] = useState( false );

    if ( ! tags?.length ) {
        return null;
    }

    const more = tags.length - TAGS_SHOWN;

    return (
        <div className="wpuf-ud-tags">
            <h2 className="wpuf-ud-side-title">{ __( 'Tags', 'wp-user-frontend' ) }</h2>
            <ul>
                { ( all ? tags : tags.slice( 0, TAGS_SHOWN ) ).map( ( tag ) => (
                    <li key={ tag.slug }>
                        <a className="wpuf-ud-tag" href={ hrefOf( tag.slug ) } onClick={ ( event ) => {
                            event.preventDefault();
                            onTag( tag.slug );
                        } }>{ tag.name }</a>
                    </li>
                ) ) }
                { ! all && more > 0 && (
                    <li>
                        <button type="button" className="wpuf-ud-tag wpuf-ud-tag--more" onClick={ () => setAll( true ) }>
                            { /* translators: %d: number of more tags */ sprintf( _n( '+%d more', '+%d more', more, 'wp-user-frontend' ), more ) }
                        </button>
                    </li>
                ) }
            </ul>
        </div>
    );
}

function Bio( { bio, titled } ) {
    const [ full, setFull ] = useState( false );
    const words = ( bio || '' ).trim().split( /\s+/ ).filter( Boolean );

    if ( ! words.length ) {
        return null;
    }

    const long = words.length > BIO_WORDS;

    return (
        <div className="wpuf-ud-bio">
            { titled && <h2 className="wpuf-ud-side-title">{ __( 'Bio', 'wp-user-frontend' ) }</h2> }
            <p>
                { long && ! full ? words.slice( 0, BIO_WORDS ).join( ' ' ) + '…' : bio }
                { long && (
                    <button type="button" className="wpuf-ud-link" aria-expanded={ full } onClick={ () => setFull( ! full ) }>
                        { full ? __( 'Show Less', 'wp-user-frontend' ) : __( 'Show More', 'wp-user-frontend' ) }
                    </button>
                ) }
            </p>
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {string}   props.mountKey  Store slice key.
 * @param {Object}   props.slice     Store slice (profile, tabs, tab).
 * @param {string}   props.layoutKey Profile layout key.
 * @param {string}   props.backHref  The list URL.
 * @param {Function} props.onBack    Back to the list in place.
 * @param {Function} props.onTab     ( tab ) => void
 * @param {Function} props.onPage    ( tab, page ) => void
 * @param {Function} props.tagHref   ( slug ) => the list filtered to a tag.
 * @param {Function} props.onTag     ( slug ) => open that list in place.
 */
export default function Profile( { mountKey, slice, layoutKey, backHref, onBack, onTab, onPage, tagHref, onTag } ) {
    const profile = slice.profile;
    const layout = profileLayoutOf( layoutKey );
    const heading = useRef( null );

    // Opened from the list: keyboards and screen readers land on the name.
    useEffect( () => heading.current?.focus( { preventScroll: true } ), [ profile.id ] );

    const name = <h1 ref={ heading } tabIndex={ -1 } className="wpuf-ud-profile__name">{ profile.display || profile.name }</h1>;
    const { patchProfile } = useDispatch( store );

    // The kit's photo controls (account page) speak the account profile's shape.
    const person = { photos_editable: !! profile.photosEditable, avatar: { url: profile.avatar, custom: !! profile.customPhoto }, cover: { url: profile.cover } };
    const onPhotos = ( fresh ) => fresh && patchProfile( mountKey, { avatar: fresh.avatar?.url || '', customPhoto: !! fresh.avatar?.custom, cover: fresh.cover?.url || '' } );

    const tags = <Tags tags={ profile.tags } hrefOf={ tagHref } onTag={ onTag } />;
    // The About tab already shows the bio (Pro's About item on `description`): not twice (#1955).
    const bio = ( profile.about?.items || [] ).some( ( item ) => 'meta' === item.type && 'description' === item.key ) ? '' : profile.bio;
    const avatar = (
        <AvatarPhoto person={ person } onChange={ onPhotos }>
            <MemberAvatar key={ profile.avatar } member={ profile } size={ 128 } eager className="wpuf-ud-profile__avatar" />
        </AvatarPhoto>
    );
    const tabs = profile.partial ? (
        <div className="wpuf-ud-tabs-skeleton" aria-busy="true">
            <Skeleton height={ 44 } />
            <SkeletonLines lines={ 4 } />
        </div>
    ) : (
        <ProfileTabs profile={ profile } slice={ slice } onTab={ onTab } onPage={ onPage } />
    );

    let body;

    if ( 'sidebar' === layout.shape ) {
        body = (
            <div className="wpuf-ud-profile__grid">
                <aside className="wpuf-ud-profile__side">
                    { avatar }
                    { name }
                    <Contact profile={ profile } variant={ layout.contact } />
                    { tags }
                    <Actions profile={ profile } variant={ layout.actions } />
                    { 'list' === layout.socials && <SocialList socials={ profile.socials } /> }
                    <Bio bio={ bio } titled={ layout.bioTitle } />
                </aside>
                <div className="wpuf-ud-profile__main">{ tabs }</div>
            </div>
        );
    } else if ( 'banner' === layout.shape ) {
        body = (
            <>
                <div className="wpuf-ud-profile__banner">
                    <div className="wpuf-ud-profile__identity">
                        { avatar }
                        { name }
                        <Contact profile={ profile } variant={ layout.contact } />
                        { tags }
                    </div>
                    <div className="wpuf-ud-profile__aside">
                        <Actions profile={ profile } variant={ layout.actions } />
                        { 'icons' === layout.socials && <SocialIcons socials={ profile.socials } name={ profile.name } /> }
                    </div>
                </div>
                <Bio bio={ bio } titled={ layout.bioTitle } />
                { tabs }
            </>
        );
    } else if ( 'panel' === layout.shape ) {
        body = (
            <div className="wpuf-ud-profile__grid">
                <aside className="wpuf-ud-profile__card">
                    <div className="wpuf-ud-profile__photo">
                        { avatar }
                        <div className="wpuf-ud-profile__bar">{ name }</div>
                    </div>
                    <div className="wpuf-ud-profile__details">
                        <Bio bio={ bio } titled={ layout.bioTitle } />
                        <Contact profile={ profile } variant={ layout.contact } />
                        { tags }
                        <SocialIcons socials={ profile.socials } name={ profile.name } />
                        <Actions profile={ profile } variant={ layout.actions } />
                    </div>
                </aside>
                <div className="wpuf-ud-profile__main">{ tabs }</div>
            </div>
        );
    } else if ( 'desk' === layout.shape ) {
        body = (
            <>
                <div className="wpuf-ud-profile__top">
                    { avatar }
                    <div>
                        { name }
                        <Bio bio={ bio } titled={ layout.bioTitle } />
                    </div>
                </div>
                <div className="wpuf-ud-profile__grid">
                    { ( contactsOf( profile ).length > 0 || hasActions( profile ) || profile.socials?.length > 0 || profile.tags?.length > 0 ) && (
                        <aside className="wpuf-ud-profile__card">
                            { contactsOf( profile ).length > 0 && <h2>{ __( 'Contact', 'wp-user-frontend' ) }</h2> }
                            <Contact profile={ profile } variant={ layout.contact } />
                            { tags }
                            <SocialIcons socials={ profile.socials } name={ profile.name } />
                            <Actions profile={ profile } variant={ layout.actions } />
                        </aside>
                    ) }
                    <div className="wpuf-ud-profile__main">{ tabs }</div>
                </div>
            </>
        );
    } else if ( 'glass' === layout.shape || 'split' === layout.shape ) {
        body = (
            <>
                <div className="wpuf-ud-profile__stage">
                    { 'glass' === layout.shape && <Light key={ profile.cover || profile.avatar } src={ profile.cover || profile.avatar } /> }
                    <div className="wpuf-ud-profile__photo">{ avatar }</div>
                    <div className="wpuf-ud-profile__sheet">
                        { name }
                        <Bio bio={ bio } titled={ layout.bioTitle } />
                        <Contact profile={ profile } variant={ layout.contact } />
                        { tags }
                        <SocialIcons socials={ profile.socials } name={ profile.name } />
                        <Actions profile={ profile } variant={ layout.actions } labelled />
                    </div>
                </div>
                { tabs }
            </>
        );
    } else {
        body = (
            <>
                <div className="wpuf-ud-profile__head">
                    { avatar }
                    { name }
                    <Contact profile={ profile } variant={ layout.contact }>
                        { profile.editUrl && <Actions profile={ { editUrl: profile.editUrl } } variant={ layout.actions } /> }
                    </Contact>
                    { tags }
                    { 'icons' === layout.socials && <SocialIcons socials={ profile.socials } name={ profile.name } /> }
                    <Bio bio={ bio } titled={ layout.bioTitle } />
                </div>
                { tabs }
            </>
        );
    }

    return (
        <div className={ `wpuf-ud-profile wpuf-ud-profile--${ layout.shape } wpuf-ud--tone-${ layout.tone } ${ layout.cover ? 'has-cover' : 'no-cover' } ${ layout.card ? 'is-card' : '' }` }>
            <a className="wpuf-ud-back" href={ backHref } onClick={ ( event ) => {
                event.preventDefault();
                onBack();
            } }>
                <ArrowLeft size={ 16 } aria-hidden="true" />
                { __( 'Back to Directory', 'wp-user-frontend' ) }
            </a>

            { slice.error && <Notice kind="error">{ slice.error }</Notice> }

            { layout.cover && (
                <div className="wpuf-ud-profile__cover">
                    { profile.cover && <img src={ profile.cover } alt={ `${ profile.name } ${ __( 'cover photo', 'wp-user-frontend' ) }` } decoding="async" fetchpriority="high" /> }
                    <CoverPhotoActions person={ person } onChange={ onPhotos } />
                </div>
            ) }

            <div className="wpuf-ud-profile__body">{ body }</div>
        </div>
    );
}

