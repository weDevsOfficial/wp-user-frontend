/**
 * `wpuf/v1/admin/user-directories` calls.
 *
 * @since WPUF_SINCE
 */
import { request, restPath } from '@wpuf/api';

const BASE = 'admin/user-directories';

export const getDirectories = ( query, signal ) => request( restPath( 'wpuf/v1', BASE, query ), { signal } );

export const getDirectory = ( id, signal ) => request( restPath( 'wpuf/v1', `${ BASE }/${ id }` ), { signal } );

/**
 * @param {number} id       Directory id, 0 for a new one.
 * @param {string} title    Title.
 * @param {Object} settings Settings.
 *
 * @return {Promise<Object>} The saved directory.
 */
export const saveDirectory = ( id, title, settings ) => request( restPath( 'wpuf/v1', id ? `${ BASE }/${ id }` : BASE ), {
    method: 'POST',
    data: { title, settings },
} );

/**
 * @param {number} id     Directory id.
 * @param {string} action trash|restore|duplicate|delete
 *
 * @return {Promise<Object>} The directory (or { deleted }).
 */
export const runAction = ( id, action ) => ( 'delete' === action
    ? request( restPath( 'wpuf/v1', `${ BASE }/${ id }` ), { method: 'DELETE' } )
    : request( restPath( 'wpuf/v1', `${ BASE }/${ id }/${ action }` ), { method: 'POST' } ) );
