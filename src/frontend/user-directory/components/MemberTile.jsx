/**
 * A member in one of Pro's newer card designs (layouts.js, `tile`): the same
 * member data as MemberCard plus the About fields ticked for the list. The
 * pieces are the same in every design; the design decides which go where, and
 * tiles.css draws them. The name's link covers the whole card, so a member is
 * one stop for keyboards and screen readers; contact links and tags lie above it.
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

import { photoShare, tileFields } from '../layouts';
import Light from './Light';
import MemberAvatar from './MemberAvatar';
import { contactsOf } from './Profile';
import SocialIcons from './SocialIcons';

const { ArrowUpRight } = icons;

// The profile shows them all.
const TAGS_SHOWN = 3;

/**
 * E-mail, website and phone, as the directory shows them, with the social links.
 *
 * @param {Object}   props
 * @param {Object}   props.member Card data.
 * @param {string[]} props.lines  Contact details of the layout.
 * @param {boolean}  props.text   With the address or number written out, not only the icon.
 */
function Links( { member, lines, text } ) {
    const items = contactsOf( member ).filter( ( item ) => lines.includes( item.key ) );

    if ( ! items.length && ! member.socials?.length ) {
        return null;
    }

    return (
        <div className={ `wpuf-ud-tile__links ${ text ? 'has-text' : '' }` }>
            { items.map( ( { key, icon: Icon, label, value, href, external } ) => (
                /* translators: 1: Email, Website or Phone, 2: the address or number */
                <a key={ key } href={ href } title={ text ? undefined : value } aria-label={ sprintf( __( '%1$s: %2$s', 'wp-user-frontend' ), label, value ) } { ...( external ? { target: '_blank', rel: 'noopener noreferrer nofollow' } : {} ) }>
                    <Icon size={ text ? 15 : 18 } aria-hidden="true" />
                    { text && <span dir="ltr">{ value }</span> }
                </a>
            ) ) }
            <SocialIcons socials={ member.socials } name={ member.name } />
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {Object}   props.member     Card data (MemberService::row()).
 * @param {Object}   props.layout     Layout (layouts.js).
 * @param {Object[]} props.fields     About fields ticked for the list: { key, label }.
 * @param {boolean}  props.eager      In the first row (load its photo now).
 * @param {number}   props.avatarSize Pixels.
 * @param {string}   props.href       Profile URL.
 * @param {Function} props.onOpen     Open the profile in place.
 * @param {Function} props.tagHref    ( slug ) => the list filtered to a tag.
 * @param {Function} props.onTag      ( slug ) => open that list in place.
 */
export default function MemberTile( { member, layout, fields, eager, avatarSize, href, onOpen, tagHref, onTag } ) {
    const { title, label, text, facts } = tileFields( fields, member.cells );
    // New tab / window: let the browser follow the link.
    const inPlace = ( run ) => ( event ) => {
        if ( event.metaKey || event.ctrlKey || event.shiftKey || 1 === event.button ) {
            return;
        }

        event.preventDefault();
        run();
    };

    const photo = <span className="wpuf-ud-tile__photo" aria-hidden="true"><MemberAvatar member={ member } size={ avatarSize } eager={ eager } /></span>;
    const chip = label && <span className="wpuf-ud-tile__label">{ label }</span>;
    const name = <h3 className="wpuf-ud-tile__name"><a href={ href } onClick={ inPlace( () => onOpen( member ) ) }>{ member.name }</a></h3>;
    const job = title && <p className="wpuf-ud-tile__title">{ title }</p>;
    const bio = text && <p className="wpuf-ud-tile__text">{ text }</p>;
    const links = <Links member={ member } lines={ layout.lines } text={ 'contact' === layout.kind } />;
    // The card is the link already: what looks like a button is not a second stop.
    const more = <span className="wpuf-ud-tile__more" aria-hidden="true">{ __( 'View Profile', 'wp-user-frontend' ) }</span>;
    const list = facts.length > 0 && (
        <dl className="wpuf-ud-tile__facts">
            { facts.map( ( fact ) => <div key={ fact.key }><dt>{ fact.label }</dt><dd>{ fact.value }</dd></div> ) }
        </dl>
    );
    const foot = <div className="wpuf-ud-tile__foot">{ links }{ more }</div>;

    const designs = {
        cover: () => <><Light src={ member.avatar } />{ photo }<div className="wpuf-ud-tile__body">{ name }{ job }{ chip }{ bio }{ list }</div>{ foot }</>,
        contact: () => <>{ photo }{ chip }<div className="wpuf-ud-tile__body">{ name }{ job }{ bio }{ list }{ links }</div></>,
        framed: () => <><div className="wpuf-ud-tile__frame">{ photo }{ chip }</div><div className="wpuf-ud-tile__body">{ name }{ job }{ bio }{ links }</div>{ list }</>,
        expert: () => (
            <>
                <div className="wpuf-ud-tile__head">{ photo }<div>{ chip }{ name }{ job }</div><span className="wpuf-ud-tile__go" aria-hidden="true"><ArrowUpRight size={ 18 } /></span></div>
                { bio }
                { list }
                { member.tags?.length > 0 && (
                    <ul className="wpuf-ud-tile__tags">
                        { member.tags.slice( 0, TAGS_SHOWN ).map( ( tag ) => <li key={ tag.slug }><a href={ tagHref( tag.slug ) } onClick={ inPlace( () => onTag( tag.slug ) ) }>{ tag.name }</a></li> ) }
                        { member.tags.length > TAGS_SHOWN && <li>{ `+${ member.tags.length - TAGS_SHOWN }` }</li> }
                    </ul>
                ) }
                { links }
            </>
        ),
        portraits: () => <>{ photo }<div className="wpuf-ud-tile__bar"><div>{ name }{ job }{ label && <p className="wpuf-ud-tile__title is-label">{ label }</p> }</div>{ links }</div></>,
        story: () => <><div className="wpuf-ud-tile__frame">{ photo }{ chip }</div><div className="wpuf-ud-tile__body">{ name }{ job }{ bio }{ list }{ links }{ more }</div></>,
        wide: () => <>{ photo }<div className="wpuf-ud-tile__body">{ name }{ job }{ bio }{ links }</div><div className="wpuf-ud-tile__aside">{ chip }{ list }</div>{ more }</>,
        glass: () => <><Light src={ member.avatar } /><div className="wpuf-ud-tile__sheet">{ photo }{ name }{ job }{ chip }{ bio }{ list }{ foot }</div></>,
    };

    return <li className={ `wpuf-ud-tile wpuf-ud-tile--${ layout.kind }` } style={ layout.fills ? { '--wpuf-ud-share': photoShare( avatarSize ) } : { '--wpuf-ud-size': `${ avatarSize }px` } }>{ designs[ layout.kind ]() }</li>;
}
