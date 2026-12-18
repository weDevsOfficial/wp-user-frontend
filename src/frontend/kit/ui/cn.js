/**
 * Joins class names, clsx style: strings and numbers as they are, arrays
 * flattened, objects by their truthy keys; false, null, undefined and ''
 * dropped. No merging of conflicting Tailwind classes: a primitive's
 * variant maps never set the same property twice, and a caller's
 * `className` adds classes, it does not override them.
 *
 * @since WPUF_SINCE
 *
 * @param {...*} parts Class values
 * @return {string} Class list
 */
export default function cn( ...parts ) {
    const out = [];

    parts.forEach( function add( part ) {
        if ( ! part ) {
            return;
        }

        if ( Array.isArray( part ) ) {
            part.forEach( add );
        } else if ( 'object' === typeof part ) {
            Object.keys( part ).forEach( ( key ) => part[ key ] && out.push( key ) );
        } else {
            out.push( String( part ) );
        }
    } );

    return out.join( ' ' );
}
