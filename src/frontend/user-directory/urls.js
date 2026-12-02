/**
 * The directory's URLs, the same ones the server reads on a reload
 * (Frontend_User_Directory::boot()): the list keeps the visitor's query
 * in `search`, `orderby`, `order`, `dir_page`, and Pro's `az_letter`,
 * `wpuf_tag` and `facets[<field>]` (`facets[<field>][]` for several
 * values), the classic directory's names; a profile is
 * `/<page>/<member>/` (pretty permalinks on a page) or `?wpuf_user=<id>`,
 * and carries the list query so "Back to Directory" restores it; a
 * profile tab other than the first adds `tab`.
 *
 * @since WPUF_SINCE
 */

const LIST_KEYS = [ 'search', 'search_by', 'orderby', 'order', 'dir_page', 'az_letter', 'wpuf_tag' ];

/**
 * Facet selections as URL parameters: `facets[field]` for one value,
 * `facets[field][]` (a list) for several.
 *
 * @param {Object} facets { field: value | value[] }
 * @return {Object} Parameters.
 */
export function facetParams( facets = {} ) {
    const params = {};

    Object.entries( facets || {} ).forEach( ( [ field, value ] ) => {
        if ( Array.isArray( value ) ) {
            if ( value.length ) {
                params[ `facets[${ field }][]` ] = value.map( String );
            }
        } else if ( '' !== value && undefined !== value && null !== value ) {
            params[ `facets[${ field }]` ] = String( value );
        }
    } );

    return params;
}

/**
 * The list query as URL parameters (defaults left out).
 *
 * @param {Object} query  { search, orderby, order, page }
 * @param {Object} browse The directory's defaults { orderby, order }
 * @return {Object} Parameters.
 */
export function listParams( query = {}, browse = {} ) {
    const params = {};

    if ( query.search ) {
        params.search = query.search;
    }

    if ( query.search && query.search_by ) {
        params.search_by = query.search_by;
    }

    if ( query.orderby && query.orderby !== browse.orderby ) {
        params.orderby = query.orderby;
    }

    if ( query.order && query.order !== browse.order ) {
        params.order = query.order;
    }

    if ( query.page > 1 ) {
        params.dir_page = String( query.page );
    }

    if ( query.az_letter ) {
        params.az_letter = query.az_letter;
    }

    if ( query.wpuf_tag ) {
        params.wpuf_tag = query.wpuf_tag;
    }

    return { ...params, ...facetParams( query.facets ) };
}

/**
 * A URL: base + parameters (the base's own query kept, list keys replaced).
 *
 * @param {string} base   Page URL.
 * @param {Object} params Parameters.
 * @return {string} URL.
 */
function withParams( base, params ) {
    const url = new URL( base, 'http://localhost' );

    [ ...LIST_KEYS, 'tab', 'wpuf_user', ...[ ...url.searchParams.keys() ].filter( ( key ) => key.startsWith( 'facets[' ) ) ].forEach( ( key ) => url.searchParams.delete( key ) );
    Object.entries( params ).forEach( ( [ key, value ] ) => [].concat( value ).forEach( ( one ) => url.searchParams.append( key, one ) ) );

    return /^https?:/.test( base ) ? url.toString() : url.pathname + url.search;
}

/**
 * The list URL for a query.
 *
 * @param {Object} links  { base, pretty }
 * @param {Object} query  List query.
 * @param {Object} browse Directory defaults.
 * @return {string} URL.
 */
export function listUrl( links, query, browse ) {
    return withParams( links.base, listParams( query, browse ) );
}

/**
 * A member's profile URL (list query kept for the way back).
 *
 * @param {Object} links  { base, pretty }
 * @param {Object} member { id, slug }
 * @param {Object} query  List query.
 * @param {Object} browse Directory defaults.
 * @param {string} tab    Tab, '' for the first.
 * @return {string} URL.
 */
export function profileUrl( links, member, query, browse, tab = '' ) {
    const params = listParams( query, browse );

    if ( tab ) {
        params.tab = tab;
    }

    if ( links.pretty ) {
        const base = links.base.replace( /\/?(\?.*)?$/, '/' );

        return withParams( base + encodeURIComponent( member.slug ) + '/', params );
    }

    return withParams( links.base, { wpuf_user: String( member.id ), ...params } );
}

/**
 * The list query in a URL's parameters.
 *
 * @param {string} search Location search (`?a=b`).
 * @return {Object} { search, search_by, orderby, order, page, az_letter, wpuf_tag, facets }
 */
export function queryFromSearch( search ) {
    const params = new URLSearchParams( search );
    const facets = {};

    params.forEach( ( value, key ) => {
        const match = key.match( /^facets\[([^\]]+)\](\[\])?$/ );

        if ( match ) {
            facets[ match[ 1 ] ] = match[ 2 ] ? [ ...( facets[ match[ 1 ] ] || [] ), value ] : value;
        }
    } );

    return {
        search: params.get( 'search' ) || '',
        search_by: params.get( 'search_by' ) || '',
        orderby: params.get( 'orderby' ) || '',
        order: params.get( 'order' ) || '',
        page: Math.max( 1, parseInt( params.get( 'dir_page' ), 10 ) || 1 ),
        az_letter: params.get( 'az_letter' ) || '',
        wpuf_tag: params.get( 'wpuf_tag' ) || '',
        facets,
    };
}
