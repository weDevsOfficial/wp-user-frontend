/**
 * The directory's search and sort bar (develop's header): search box,
 * "Sort By", order and Reset. Searching waits for a pause in typing.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

const { Search, X } = icons;

/**
 * @param {Object}   props
 * @param {Object}   props.browse   { search, placeholder, sort, orderby, order }
 * @param {Object}   props.query    Current query.
 * @param {Function} props.onChange ( patch, { typing } ) => void
 * @param {Function} props.onReset  Back to the directory's defaults.
 */
export default function Toolbar( { browse, query, onChange, onReset } ) {
    const [ text, setText ] = useState( query.search || '' );
    const timer = useRef( 0 );

    // Back / forward and Reset change the query from outside.
    useEffect( () => setText( query.search || '' ), [ query.search ] );

    useEffect( () => () => window.clearTimeout( timer.current ), [] );

    const type = ( value ) => {
        setText( value );
        window.clearTimeout( timer.current );
        timer.current = window.setTimeout( () => onChange( { search: value.trim(), page: 1 }, { typing: true } ), 300 );
    };

    const orderby = query.orderby || browse.orderby;
    const order = query.order || browse.order;
    const changed = !! query.search || orderby !== browse.orderby || order !== browse.order;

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
                { browse.sort.length > 0 && (
                    <select value={ orderby } aria-label={ __( 'Sort By', 'wp-user-frontend' ) } onChange={ ( event ) => onChange( { orderby: event.target.value, page: 1 } ) }>
                        { browse.sort.map( ( option ) => <option key={ option.value } value={ option.value }>{ option.label }</option> ) }
                    </select>
                ) }
                <select value={ order } aria-label={ __( 'Order', 'wp-user-frontend' ) } onChange={ ( event ) => onChange( { order: event.target.value, page: 1 } ) }>
                    <option value="asc">{ __( 'ASC', 'wp-user-frontend' ) }</option>
                    <option value="desc">{ __( 'DESC', 'wp-user-frontend' ) }</option>
                </select>
                <button type="button" className="wpuf-ud-button" onClick={ onReset } disabled={ ! changed }>{ __( 'Reset', 'wp-user-frontend' ) }</button>
            </div>
        </div>
    );
}
