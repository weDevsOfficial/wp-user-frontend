/**
 * The directory list: toolbar, Pro's faceted filter, A-Z bar and tag
 * banner (boot.filters, the page's tag), the member cards, paging, and the empty,
 * loading and error states. While a new page loads the current cards stay
 * (dimmed) so nothing jumps; the result count shows above the list and is
 * read out to screen readers.
 *
 * @since WPUF_SINCE
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { EmptyState, Notice, Pagination, icons } from '@wpuf/frontend-kit';

import AzIndex from './AzIndex';
import FacetFilter from './FacetFilter';
import MemberCard from './MemberCard';
import MemberTile from './MemberTile';
import MemberTable from './MemberTable';
import Toolbar from './Toolbar';

const { LayoutGrid, List, Tag, Users, X } = icons;

/**
 * The tag the list is filtered by (Pro Member Tags, the classic
 * tag-active-banner.php), with a way back to the full list.
 *
 * @param {Object}   props
 * @param {Object}   props.tag     { slug, name, description }
 * @param {Function} props.onClear Drop the tag filter.
 */
function TagBanner( { tag, onClear } ) {
    return (
        <div className="wpuf-ud-tag-banner" data-tag={ tag.slug }>
            <Tag size={ 15 } aria-hidden="true" />
            <span className="wpuf-ud-tag-banner__kicker">{ __( 'Filtered by tag', 'wp-user-frontend' ) }</span>
            <strong>{ tag.name }</strong>
            { tag.description && <span className="wpuf-ud-tag-banner__desc">· { tag.description }</span> }
            <button type="button" className="wpuf-ud-tag-banner__clear" onClick={ onClear }>
                { __( 'Clear', 'wp-user-frontend' ) }
                <X size={ 14 } aria-hidden="true" />
            </button>
        </div>
    );
}

// A grid switched to the list shows its photos at a table row's size.
const TABLE_AVATAR = 64;

/**
 * Pro's Grid / List switch (classic view-switch.php): the choice is kept in
 * the classic directory's cookie, so a reload and the classic page agree.
 *
 * @param {Object}   props
 * @param {number}   props.id       Directory id.
 * @param {string}   props.view     'grid' or 'list'.
 * @param {Function} props.onChange ( view ) => void
 */
function ViewSwitch( { id, view, onChange } ) {
    const pick = ( next ) => {
        document.cookie = `wpuf_ud_view_${ id }=${ next }; path=/; max-age=31536000; samesite=lax`;
        onChange( next );
    };

    return (
        <div className="wpuf-ud-view-switch" role="group" aria-label={ __( 'Choose view', 'wp-user-frontend' ) }>
            <button type="button" aria-pressed={ 'grid' === view } aria-label={ __( 'Grid', 'wp-user-frontend' ) } title={ __( 'Grid', 'wp-user-frontend' ) } onClick={ () => pick( 'grid' ) }>
                <LayoutGrid size={ 18 } aria-hidden="true" />
            </button>
            <button type="button" aria-pressed={ 'list' === view } aria-label={ __( 'List', 'wp-user-frontend' ) } title={ __( 'List', 'wp-user-frontend' ) } onClick={ () => pick( 'list' ) }>
                <List size={ 18 } aria-hidden="true" />
            </button>
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {Object}   props.boot       Boot data (browse, avatar size, columns).
 * @param {Object}   props.layout     Layout (layouts.js).
 * @param {Object}   props.slice      Store slice.
 * @param {Function} props.hrefOf     ( member ) => profile URL.
 * @param {Function} props.pageHref   ( page ) => list URL.
 * @param {Function} props.onQuery    ( patch, options ) => void
 * @param {Function} props.onReset    Reset the query.
 * @param {Function} props.onOpen     Open a profile.
 * @param {Function} props.onRetry    Load the list again.
 * @param {Function} props.tagHref    ( slug ) => the list filtered to a tag.
 * @param {Function} props.onTag      ( slug ) => open that list in place.
 */
export default function MemberList( { boot, layout, slice, hrefOf, pageHref, onQuery, onReset, onOpen, onRetry, tagHref, onTag } ) {
    const members = slice.members || { items: [], total: 0, pages: 0, page: 1 };
    const filters = boot.filters || {};
    const facets = slice.query.facets || {};
    const searched = !! slice.query.search || !! slice.query.az_letter || !! slice.query.wpuf_tag || Object.keys( facets ).length > 0;

    return (
        <div className="wpuf-ud-list">
            <Toolbar browse={ boot.browse } query={ slice.query } onChange={ onQuery } onReset={ onReset }>
                { filters.viewSwitch && <ViewSwitch id={ boot.id } view={ slice.query.view || ( 'table' === layout.kind ? 'list' : 'grid' ) } onChange={ ( view ) => onQuery( { view, page: 1 } ) } /> }
                { ( filters.facets || [] ).length > 0 && (
                    <FacetFilter facets={ filters.facets } active={ facets } options={ members.facetOptions } expanded={ !! filters.expanded } copyLink={ !! filters.copyLink } onApply={ ( next ) => onQuery( { facets: next, page: 1 } ) } />
                ) }
            </Toolbar>

            { filters.az && <AzIndex az={ filters.az } active={ slice.query.az_letter || '' } onPick={ ( letter ) => onQuery( { az_letter: letter, page: 1 } ) } /> }
            { members.tag && <TagBanner tag={ members.tag } onClear={ () => onQuery( { wpuf_tag: '', page: 1 } ) } /> }

            { /* Visible result count (#1581), also read out when a search changes it. */ }
            <p className="wpuf-ud-result-count" aria-live="polite" data-total={ members.total }>
                { slice.loading || ! members.total ? '' : sprintf(
                    /* translators: 1: number of members shown on this page, 2: total members matched */
                    _n( 'Showing %1$s of %2$s member', 'Showing %1$s of %2$s members', members.total, 'wp-user-frontend' ),
                    members.items.length.toLocaleString(),
                    members.total.toLocaleString()
                ) }
            </p>

            { slice.error && (
                <Notice kind="error">
                    { slice.error } <button type="button" className="wpuf-ud-link" onClick={ onRetry }>{ __( 'Try again', 'wp-user-frontend' ) }</button>
                </Notice>
            ) }

            { members.items.length > 0 && 'table' === layout.kind && (
                <MemberTable members={ members.items } columns={ members.columns || boot.columns || [] } avatarSize={ layout.switched ? Math.min( boot.avatarSize || TABLE_AVATAR, TABLE_AVATAR ) : boot.avatarSize } loading={ slice.loading } hrefOf={ hrefOf } onOpen={ onOpen } />
            ) }
            { members.items.length > 0 && 'table' !== layout.kind && (
                <ul className={ `wpuf-ud-grid ${ slice.loading ? 'is-loading' : '' }` } aria-busy={ slice.loading }>
                    { members.items.map( ( member, index ) => layout.tile ? (
                        <MemberTile key={ member.id } member={ member } layout={ layout } fields={ members.fields || boot.fields } eager={ index < layout.cols } avatarSize={ boot.avatarSize } href={ hrefOf( member ) } onOpen={ onOpen } tagHref={ tagHref } onTag={ onTag } />
                    ) : (
                        <MemberCard key={ member.id } member={ member } layout={ layout } eager={ index < layout.cols } avatarSize={ boot.avatarSize } href={ hrefOf( member ) } onOpen={ onOpen } />
                    ) ) }
                </ul>
            ) }
            { ! members.items.length && ! slice.loading && ! slice.error && (
                <EmptyState
                    icon={ Users }
                    title={ members.waiting ? __( 'Search to see members', 'wp-user-frontend' ) : searched ? __( 'No users found matching your search criteria.', 'wp-user-frontend' ) : __( 'No users found.', 'wp-user-frontend' ) }
                    description={ members.waiting ? __( 'Use the search or the filters above to find members.', 'wp-user-frontend' ) : searched ? __( "Try adjusting your search or filter to find what you're looking for.", 'wp-user-frontend' ) : '' }
                    actions={ slice.query.search ? <button type="button" className="wpuf-ud-button" onClick={ onReset }>{ __( 'Clear search', 'wp-user-frontend' ) }</button> : null }
                />
            ) }

            <Pagination page={ members.page } pages={ members.pages } hrefFor={ pageHref } onChange={ ( page ) => onQuery( { page } ) } />
        </div>
    );
}
