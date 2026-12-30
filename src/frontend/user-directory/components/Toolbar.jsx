/**
 * The directory's search and sort bar (develop's header): search box,
 * "Sort By", an order toggle and Reset (icon buttons). Searching waits for a pause in typing.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Select, icons } from '@wpuf/frontend-kit';

const { Search, X, RotateCcw, ArrowUpNarrowWide, ArrowDownWideNarrow } = icons;

/**
 * @param {Object}   props
 * @param {Object}   props.browse   { search, placeholder, sort, orderby, order }
 * @param {Object}   props.query    Current query.
 * @param {Function} props.onChange ( patch, { typing } ) => void
 * @param {Function} props.onReset  Back to the directory's defaults.
 * @param {*}        [props.children] More controls of the same row: Pro's view switch and filter.
 */
export default function Toolbar( { browse, query, onChange, onReset, children } ) {
    const [ text, setText ] = useState( query.search || '' );
    const timer = useRef( 0 );
    // The debounced search calls the newest handler (a sort picked meanwhile is kept).
    const latest = useRef( onChange );

    latest.current = onChange;

    // Back / forward and Reset change the query from outside; the box keeps what is being typed.
    useEffect( () => setText( ( current ) => ( current.trim() === ( query.search || '' ) ? current : query.search || '' ) ), [ query.search ] );

    useEffect( () => () => window.clearTimeout( timer.current ), [] );

    const type = ( value ) => {
        setText( value );
        window.clearTimeout( timer.current );
        timer.current = window.setTimeout( () => latest.current( { search: value.trim(), page: 1 }, { typing: true } ), 300 );
    };

    const orderby = query.orderby || browse.orderby;
    const order = query.order || browse.order;
    const changed = !! query.search || !! query.search_by || orderby !== browse.orderby || order !== browse.order;
    const searchBy = browse.searchBy || [];

    return (
        <div className="wpuf-ud-toolbar">
            { browse.search ? (
                <div className="wpuf-ud-search">
                    <Search size={ 18 } aria-hidden="true" />
                    <input
                        type="search"
                        value={ text }
                        placeholder={ browse.placeholder }
                        aria-label={ __( 'Search users', 'wp-user-frontend' ) }
                        onChange={ ( event ) => type( event.target.value ) }
                        onKeyDown={ ( event ) => {
                            if ( 'Enter' === event.key ) {
                                window.clearTimeout( timer.current );
                                onChange( { search: text.trim(), page: 1 } );
                            }
                        } }
                    />
                    { text && (
                        <button type="button" className="wpuf-ud-search__clear" aria-label={ __( 'Clear search', 'wp-user-frontend' ) } onClick={ () => {
                            window.clearTimeout( timer.current );
                            setText( '' );
                            onChange( { search: '', page: 1 } );
                        } }>
                            <X size={ 16 } aria-hidden="true" />
                        </button>
                    ) }
                </div>
            ) : <span /> }

            <div className="wpuf-ud-sort">
                { browse.search && searchBy.length > 0 && (
                    <Select
                        value={ query.search_by || '' }
                        label={ __( 'Search By', 'wp-user-frontend' ) }
                        options={ [ { value: '', label: __( 'All fields', 'wp-user-frontend' ) }, ...searchBy ] }
                        onChange={ ( value ) => onChange( { search_by: value, page: 1 } ) }
                    />
                ) }
                { /* Sort field and its direction read as one control. */ }
                <div className="wpuf-ud-sortpair">
                { browse.sort.length > 0 && (
                    <Select value={ orderby } label={ __( 'Sort By', 'wp-user-frontend' ) } options={ browse.sort } onChange={ ( value ) => onChange( { orderby: value, page: 1 } ) } />
                ) }
                <button
                    type="button"
                    className="wpuf-ud-iconbtn wpuf-ud-iconbtn--order"
                    aria-label={ 'asc' === order ? __( 'Ascending order, switch to descending', 'wp-user-frontend' ) : __( 'Descending order, switch to ascending', 'wp-user-frontend' ) }
                    title={ 'asc' === order ? __( 'Ascending', 'wp-user-frontend' ) : __( 'Descending', 'wp-user-frontend' ) }
                    onClick={ () => onChange( { order: 'asc' === order ? 'desc' : 'asc', page: 1 } ) }
                >
                    { 'asc' === order ? <ArrowUpNarrowWide size={ 18 } aria-hidden="true" /> : <ArrowDownWideNarrow size={ 18 } aria-hidden="true" /> }
                </button>
                </div>
                <button type="button" className="wpuf-ud-iconbtn" aria-label={ __( 'Reset search and sort', 'wp-user-frontend' ) } title={ __( 'Reset', 'wp-user-frontend' ) } onClick={ onReset } disabled={ ! changed }>
                    <RotateCcw size={ 18 } aria-hidden="true" />
                </button>
            </div>

            { children }
        </div>
    );
}
