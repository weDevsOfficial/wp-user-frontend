/**
 * `wpuf/user-directories`: the User Directories screen's server data (the
 * list page with its status counts, the directory being set up) and its
 * writes, over `wpuf/v1/admin/user-directories` (../api.js). Only the latest
 * list load writes the list: an older, slower answer (search typing, tab
 * switches) is dropped. The query (tab, search, page) stays in the route.
 *
 * @since WPUF_SINCE
 */
import { createReduxStore, register } from '@wordpress/data';

import { getDirectories, getDirectory, runAction, saveDirectory } from '../api';

export const STORE_NAME = 'wpuf/user-directories';

export const initialState = {
    list: null,
    loading: true,
    error: null,
    requestId: 0,
};

export function reducer( state = initialState, action ) {
    switch ( action.type ) {
        case 'FETCH_START':
            return { ...state, loading: true, error: null, requestId: action.requestId };

        case 'FETCH_DONE':
            return action.requestId === state.requestId ? { ...state, loading: false, list: action.list } : state;

        case 'FETCH_FAIL':
            return action.requestId === state.requestId ? { ...state, loading: false, error: action.error } : state;

        case 'FETCH_CANCEL':
            return action.requestId === state.requestId ? { ...state, loading: false } : state;

        // A row changed in place (trash / restore from the list): no reload flash.
        case 'REMOVE_ROW':
            return state.list ? { ...state, list: { ...state.list, items: state.list.items.filter( ( row ) => row.id !== action.id ) } } : state;

        default:
            return state;
    }
}

let lastRequest = 0;

export const actions = {
    /**
     * Load a page of directories.
     *
     * @param {Object}      query    status, search, page, per_page.
     * @param {AbortSignal} [signal] Cancels the request.
     *
     * @return {Function} Thunk; resolves with the answer, or null.
     */
    fetchDirectories( query, signal ) {
        return async ( { dispatch } ) => {
            const requestId = ++lastRequest;

            dispatch( { type: 'FETCH_START', requestId } );

            try {
                const list = await getDirectories( query, signal );

                dispatch( { type: 'FETCH_DONE', requestId, list } );

                return list;
            } catch ( error ) {
                dispatch( { type: signal?.aborted ? 'FETCH_CANCEL' : 'FETCH_FAIL', requestId, error } );

                return null;
            }
        };
    },

    /**
     * One directory with its settings (the setup page keeps the draft).
     *
     * @param {number}      id       Directory id.
     * @param {AbortSignal} [signal] Cancels the request.
     *
     * @return {Function} Thunk; resolves with the directory.
     */
    fetchDirectory( id, signal ) {
        return () => getDirectory( id, signal );
    },

    /**
     * Create (id 0) or update a directory.
     *
     * @param {number} id       Directory id.
     * @param {string} title    Title.
     * @param {Object} settings Settings.
     *
     * @return {Function} Thunk; resolves with the saved directory.
     */
    saveDirectory( id, title, settings ) {
        return () => saveDirectory( id, title, settings );
    },

    /**
     * Trash, restore, duplicate or delete; the row leaves the current tab at once.
     *
     * @param {number} id     Directory id.
     * @param {string} action trash|restore|duplicate|delete
     *
     * @return {Function} Thunk; resolves with the answer.
     */
    runAction( id, action ) {
        return async ( { dispatch } ) => {
            const result = await runAction( id, action );

            if ( 'duplicate' !== action ) {
                dispatch( { type: 'REMOVE_ROW', id } );
            }

            return result;
        };
    },
};

export const selectors = {
    getList: ( state ) => state.list,
    isLoading: ( state ) => state.loading,
    getError: ( state ) => state.error,
};

export const store = createReduxStore( STORE_NAME, { reducer, actions, selectors } );

register( store );
