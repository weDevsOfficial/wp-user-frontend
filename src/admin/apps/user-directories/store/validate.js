/**
 * User Directory setup checks that run before a save (pure, tested).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

/**
 * What each About item needs before it can be saved, keyed by item id. An
 * item saved before with the same empty meta key or label is left alone, so
 * an old directory still saves (the server applies the same rule).
 *
 * @param {Object[]} items   About items.
 * @param {Object[]} [saved] About items as last saved.
 * @return {Object} { [ itemId ]: { field: message } }
 */
export const aboutErrors = ( items, saved = [] ) => {
    const errors = {};
    const before = {};

    ( Array.isArray( saved ) ? saved : [] ).forEach( ( item ) => {
        before[ item.id ] = item;
    } );

    ( Array.isArray( items ) ? items : [] ).forEach( ( item ) => {
        const own = {};
        const old = before[ item.id ];
        const label = String( item.label || '' ).trim();
        const metaKey = String( item.meta_key || '' ).trim();

        if ( [ 'meta_field', 'image_file' ].includes( item.type ) && ! metaKey && ! ( old && ! String( old.meta_key || '' ).trim() ) ) {
            own.meta = __( 'Choose a meta key.', 'wp-user-frontend' );
        }

        if ( [ 'post_type', 'comment' ].includes( item.type ) && ! item.post_type ) {
            own.pt = __( 'Choose a post type.', 'wp-user-frontend' );
        }

        if ( ! label && ! ( old && ! String( old.label || '' ).trim() ) ) {
            own.label = 'section' === item.type
                ? __( 'Enter a section title.', 'wp-user-frontend' )
                : __( 'Enter a label.', 'wp-user-frontend' );
        }

        if ( Object.keys( own ).length ) {
            errors[ item.id ] = own;
        }
    } );

    return errors;
};
