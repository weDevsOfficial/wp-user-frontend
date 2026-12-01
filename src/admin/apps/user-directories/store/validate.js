/**
 * User Directory setup checks that run before a save (pure, tested).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

/**
 * What each About item needs before it can be saved, keyed by item id.
 *
 * @param {Object[]} items About items.
 * @return {Object} { [ itemId ]: { field: message } }
 */
export const aboutErrors = ( items ) => {
    const errors = {};

    ( Array.isArray( items ) ? items : [] ).forEach( ( item ) => {
        const own = {};

        if ( [ 'meta_field', 'image_file' ].includes( item.type ) && ! item.meta_key ) {
            own.meta = __( 'Choose a meta key.', 'wp-user-frontend' );
        }

        if ( [ 'post_type', 'comment' ].includes( item.type ) && ! item.post_type ) {
            own.pt = __( 'Choose a post type.', 'wp-user-frontend' );
        }

        if ( 'section' === item.type && ! String( item.label || '' ).trim() ) {
            own.label = __( 'Enter a section title.', 'wp-user-frontend' );
        }

        if ( Object.keys( own ).length ) {
            errors[ item.id ] = own;
        }
    } );

    return errors;
};
