/**
 * The classic form posted every named input inside it (jQuery serialize),
 * so inputs printed by hooks (`wpuf_form_fields_top`, action-hook fields,
 * server-rendered fields such as Pro's pricing fields) reached the
 * handlers. The React payload is built from state; this adds the named
 * inputs of the form's DOM that the payload does not already carry, with
 * PHP's bracket names turned into nested objects / lists.
 *
 * @since WPUF_SINCE
 */

/** `a[b][]` => [ 'a', 'b', '' ] */
const pathOf = ( name ) => {
    const match = /^([^[\]]+)((?:\[[^\]]*\])*)$/.exec( name );

    if ( ! match ) {
        return [ name ];
    }

    const rest = match[ 2 ] ? match[ 2 ].slice( 1, -1 ).split( '][' ) : [];

    return [ match[ 1 ], ...rest ];
};

const assign = ( target, path, value ) => {
    let node = target;

    path.forEach( ( key, index ) => {
        const last = index === path.length - 1;
        const nextIsList = ! last && '' === path[ index + 1 ];

        if ( '' === key ) {
            if ( last ) {
                node.push( value );
            } else {
                const child = nextIsList ? [] : {};

                node.push( child );
                node = child;
            }

            return;
        }

        if ( last ) {
            node[ key ] = value;

            return;
        }

        if ( undefined === node[ key ] || 'object' !== typeof node[ key ] ) {
            node[ key ] = nextIsList ? [] : {};
        }

        node = node[ key ];
    } );
};

/**
 * @param {Object}          body The payload built from state.
 * @param {HTMLFormElement} form The rendered form.
 * @return {Object} The payload with the unmanaged inputs added.
 */
export function mergeFormInputs( body, form ) {
    if ( ! form || 'function' !== typeof window.FormData ) {
        return body;
    }

    const extra = {};

    new window.FormData( form ).forEach( ( value, name ) => {
        if ( ! name || 'string' !== typeof value ) {
            return;
        }

        const path = pathOf( name );

        // The payload owns every key it already has (React-managed fields).
        if ( Object.prototype.hasOwnProperty.call( body, path[ 0 ] ) || 'submit' === path[ 0 ] ) {
            return;
        }

        assign( extra, path, value );
    } );

    return { ...extra, ...body };
}

/** Switches are stored as true, "yes" or "on". */
const isOn = ( value ) => [ true, 1, '1', 'yes', 'on', 'true' ].includes( value );

/**
 * What the page holds in the Hidden Fields a script may fill (no fixed value): the classic form
 * posted the input as it was. The server saves the builder's value for the fixed ones.
 *
 * @since WPUF_SINCE
 *
 * @param {Object[]}         fields Form fields, columns in line.
 * @param {HTMLElement|null} form   Form element.
 * @return {Object} { name: value }
 */
export function hiddenInputs( fields, form ) {
    const out = {};

    fields.filter( ( field ) => 'custom_hidden_field' === field.template && field.name && ! isOn( field.fixed_value ) ).forEach( ( field ) => {
        const input = [ ...( form?.querySelectorAll( 'input[type="hidden"]' ) || [] ) ].find( ( one ) => one.name === field.name );

        if ( input ) {
            out[ field.name ] = input.value;
        }
    } );

    return out;
}
