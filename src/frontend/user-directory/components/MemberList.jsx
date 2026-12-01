/**
 * The directory list: toolbar, the member cards, paging, and the empty,
 * loading and error states. While a new page loads the current cards stay
 * (dimmed) so nothing jumps; the result count is read out to screen readers.
 *
 * @since WPUF_SINCE
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { EmptyState, Notice, Pagination, icons } from '@wpuf/frontend-kit';

import MemberCard from './MemberCard';
import Toolbar from './Toolbar';

const { Users } = icons;

/**
 * @param {Object}   props
 * @param {Object}   props.boot       Boot data (browse, avatar size).
 * @param {Object}   props.slice      Store slice.
 * @param {Function} props.hrefOf     ( member ) => profile URL.
 * @param {Function} props.pageHref   ( page ) => list URL.
 * @param {Function} props.onQuery    ( patch, options ) => void
 * @param {Function} props.onReset    Reset the query.
 * @param {Function} props.onOpen     Open a profile.
 * @param {Function} props.onRetry    Load the list again.
 */
export default function MemberList( { boot, slice, hrefOf, pageHref, onQuery, onReset, onOpen, onRetry } ) {
    const members = slice.members || { items: [], total: 0, pages: 0, page: 1 };
    const searched = !! slice.query.search;

    return (
        <div className="wpuf-ud-list">
            <Toolbar browse={ boot.browse } query={ slice.query } onChange={ onQuery } onReset={ onReset } />

            <p className="wpuf-ud-sr" aria-live="polite">
                { slice.loading ? '' : sprintf( /* translators: %d: number of users */ _n( '%d user found.', '%d users found.', members.total, 'wp-user-frontend' ), members.total ) }
            </p>

            { slice.error && (
                <Notice kind="error">
                    { slice.error } <button type="button" className="wpuf-ud-link" onClick={ onRetry }>{ __( 'Try again', 'wp-user-frontend' ) }</button>
                </Notice>
            ) }

            { members.items.length > 0 ? (
                <ul className={ `wpuf-ud-grid ${ slice.loading ? 'is-loading' : '' }` } aria-busy={ slice.loading }>
                    { members.items.map( ( member ) => (
                        <MemberCard key={ member.id } member={ member } avatarSize={ boot.avatarSize } href={ hrefOf( member ) } onOpen={ onOpen } />
                    ) ) }
                </ul>
            ) : ! slice.loading && ! slice.error && (
                <EmptyState
                    icon={ Users }
                    title={ searched ? __( 'No users found matching your search criteria.', 'wp-user-frontend' ) : __( 'No users found.', 'wp-user-frontend' ) }
                    description={ searched ? __( "Try adjusting your search or filter to find what you're looking for.", 'wp-user-frontend' ) : '' }
                    actions={ searched ? <button type="button" className="wpuf-ud-button" onClick={ onReset }>{ __( 'Clear search', 'wp-user-frontend' ) }</button> : null }
                />
            ) }

            <Pagination page={ members.page } pages={ members.pages } hrefFor={ pageHref } onChange={ ( page ) => onQuery( { page } ) } />
        </div>
    );
}
