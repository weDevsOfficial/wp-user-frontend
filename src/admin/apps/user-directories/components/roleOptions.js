import { __, sprintf } from '@wordpress/i18n';

/**
 * Role choices with the chosen roles the site does not have (deleted, or its plugin is off): the picker shows
 * them, so they can be taken out.
 *
 * @param {Object[]} options Choices [{ value, label }].
 * @param {string[]} chosen  Chosen roles.
 * @return {Object[]} Choices.
 */
export default function roleOptions( options, chosen ) {
    const known = options.map( ( option ) => option.value );
    const gone = ( Array.isArray( chosen ) ? chosen : [] ).filter( ( role ) => ! known.includes( role ) );

    /* translators: %s: key of a user role the site does not have */
    return [ ...options, ...gone.map( ( role ) => ( { value: role, label: sprintf( __( '%s (missing role)', 'wp-user-frontend' ), role ) } ) ) ];
}
