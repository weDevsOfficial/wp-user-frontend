/**
 * The stored shapes of a directory's filters (Pro's DirectoryFilters checks them again on save).
 *
 * A visitor filter is the key of a field, or { field, choices?, custom?, label? }: `choices` are the
 * options visitors may pick (without it all of them), `custom` marks a meta key no form has.
 *
 * @since WPUF_SINCE
 */

/** A visitor filter as an object, whatever its stored shape. */
export const toEntry = ( entry ) => ( entry && 'object' === typeof entry ? entry : { field: String( entry ?? '' ) } );

/**
 * A visitor filter with these options: the key alone when every option is allowed, so that options added
 * to the form later are offered as well.
 *
 * @param {string}   field   Field key.
 * @param {string[]} allowed Options visitors may pick.
 * @param {Object[]} choices The field's options { value, label }.
 * @return {string|Object} Stored entry.
 */
export function withChoices( field, allowed, choices ) {
    const kept = choices.map( ( choice ) => choice.value ).filter( ( value ) => allowed.includes( value ) );

    return kept.length === choices.length ? field : { field, choices: kept };
}

/** The options of a field a visitor filter offers. */
export const allowedChoices = ( entry, choices ) => ( Array.isArray( entry.choices ) ? choices.filter( ( choice ) => entry.choices.map( String ).includes( choice.value ) ) : choices );

/** The list with one item moved. */
export function move( list, from, to ) {
    const next = [ ...list ];

    if ( to >= 0 && to < next.length ) {
        next.splice( to, 0, next.splice( from, 1 )[ 0 ] );
    }

    return next;
}

/** Whether a typed meta key may be a filter: internal and secret keys never are (wpuf_ud_is_filterable_key()). */
export const isFilterKey = ( key ) => /^[A-Za-z0-9][\w-]*$/.test( key )
    && ! /password|passwd|(^|[_-])pass($|[_-])|secret|token|activation|nonce|api_?key|private_?key|(^|[_-])(otp|2fa|hash|ip|ip_address)($|[_-])|user_analytics|(capabilities|user_level)$/i.test( key )
    && ! [ 'id', 'user_login', 'user_pass', 'user_email', 'user_url', 'user_nicename', 'user_status', 'display_name' ].includes( key.toLowerCase() );

/** The two ends of a stored range: "18-30" or "2026-01-01:2026-12-31"; a single value is the lower end. */
export function ends( value, separator ) {
    const [ from = '', to = '' ] = String( value ?? '' ).split( separator );

    return [ from.trim(), to.trim() ];
}

/** The stored range of two ends, '' without any. */
export const range = ( from, to, separator ) => ( from || to ? `${ from }${ separator }${ to }` : '' );
