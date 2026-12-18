/**
 * Pro's table layout (layout-1): the directory's columns (avatar, name,
 * email, website, role, posts, joined, About meta fields) and a View
 * Profile action per row; scrolls sideways on narrow screens.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

import MemberAvatar from './MemberAvatar';

const DASH = '—';

/**
 * One cell's content.
 *
 * @param {Object} member     Row data.
 * @param {string} key        Column key.
 * @param {number} avatarSize Pixels.
 * @return {*} Content.
 */
function cell( member, key, avatarSize, eager, link ) {
    switch ( key ) {
        case 'avatar':
            return <MemberAvatar member={ member } size={ avatarSize } eager={ eager } />;
        case 'name':
            return link( member.name );
        case 'display_name':
            return link( member.display );
        case 'email':
        case 'user_email':
            return member.email ? <a href={ `mailto:${ member.email }` }>{ member.email }</a> : DASH;
        case 'website':
        case 'user_url':
            return member.website ? <a href={ member.website } target="_blank" rel="noopener noreferrer nofollow">{ member.website }</a> : DASH;
        default:
            return member.cells?.[ key ] || DASH;
    }
}

/**
 * @param {Object}   props
 * @param {Object[]} props.members    Rows.
 * @param {Object[]} props.columns    { key, label }
 * @param {number}   props.avatarSize Pixels.
 * @param {boolean}  props.loading    A page is loading.
 * @param {Function} props.hrefOf     ( member ) => profile URL.
 * @param {Function} props.onOpen     Open a profile.
 */
export default function MemberTable( { members, columns, avatarSize, loading, hrefOf, onOpen } ) {
    const open = ( member ) => ( event ) => {
        if ( event.metaKey || event.ctrlKey || event.shiftKey ) {
            return;
        }

        event.preventDefault();
        onOpen( member );
    };

    return (
        <div className={ `wpuf-ud-table-wrap ${ loading ? 'is-loading' : '' }` } aria-busy={ loading }>
            <table className="wpuf-ud-table">
                <thead>
                    <tr>
                        { columns.map( ( column ) => (
                            <th key={ column.key } scope="col">{ 'avatar' === column.key ? <span className="wpuf-ud-sr">{ column.label }</span> : column.label }</th>
                        ) ) }
                        <th scope="col">{ __( 'Action', 'wp-user-frontend' ) }</th>
                    </tr>
                </thead>
                <tbody>
                    { members.map( ( member, index ) => (
                        <tr key={ member.id }>
                            { columns.map( ( column ) => <td key={ column.key }>{ cell( member, column.key, avatarSize, index < 6, ( text ) => <a className="wpuf-ud-table__name" href={ hrefOf( member ) } onClick={ open( member ) }>{ text }</a> ) }</td> ) }
                            <td>
                                <a className="wpuf-ud-button" href={ hrefOf( member ) } onClick={ open( member ) }>
                                    { __( 'View Profile', 'wp-user-frontend' ) }
                                    <span className="wpuf-ud-sr">, { member.display }</span>
                                </a>
                            </td>
                        </tr>
                    ) ) }
                </tbody>
            </table>
        </div>
    );
}
