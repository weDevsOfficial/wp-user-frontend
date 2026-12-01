/**
 * `wpuf/user-directory`: every `[wpuf_user_listing]` on the page, one slice
 * per mount (key): the visitor's query (search, order, page), the member
 * list, the open profile with its tab pages, loading and errors. The server
 * sends the first screen in the boot data; later pages, searches, profiles
 * and tabs come from `wpuf/v1/user-directories/{id}/members`. The newest
 * list request wins (older answers are dropped).
 *
 * @since WPUF_SINCE
 */
import { createReduxStore, register } from '@wordpress/data';
import { api } from '@wpuf/frontend-kit';

export const STORE_NAME = 'wpuf/user-directory';

const EMPTY = { id: 0, query: {}, members: null, profile: null, tab: '', tabs: {}, loading: false, error: '', profileLoading: false, requestId: 0, profileRequest: 0 };

const sliceOf = ( state, key ) => state[ key ] || EMPTY;

const patch = ( state, key, change ) => ( { ...state, [ key ]: { ...sliceOf( state, key ), ...change } } );

const isCurrentTab = ( slice, action ) => slice.profile?.id === action.userId && slice.tabs[ action.tab ]?.requestId === action.requestId;

export function reducer( state = {}, action ) {
    const slice = sliceOf( state, action.key );

    switch ( action.type ) {
        case 'INIT':
            return patch( state, action.key, { id: action.id, query: action.query, members: action.members, profile: action.profile, tab: action.tab || '' } );

        case 'LOAD_START':
            return patch( state, action.key, { query: action.query, loading: true, error: '', requestId: action.requestId } );

        case 'LOAD_DONE':
            return action.requestId === slice.requestId ? patch( state, action.key, { members: action.members, loading: false } ) : state;

        case 'LOAD_FAIL':
            return action.requestId === slice.requestId ? patch( state, action.key, { loading: false, error: action.error } ) : state;

        case 'PROFILE_START':
            return patch( state, action.key, { profileLoading: true, error: '', profile: action.profile || null, tabs: {}, tab: action.tab || '', profileRequest: action.requestId } );

        // A late answer for a profile closed or replaced since is dropped.
        case 'PROFILE_DONE':
            return action.requestId === slice.profileRequest && slice.profile ? patch( state, action.key, { profileLoading: false, profile: action.profile } ) : state;

        // The profile view stays (its URL is the profile) and shows the error beside Back.
        case 'PROFILE_FAIL':
            return action.requestId === slice.profileRequest && slice.profile ? patch( state, action.key, { profileLoading: false, error: action.error } ) : state;

        case 'PATCH_PROFILE':
            return slice.profile ? patch( state, action.key, { profile: { ...slice.profile, ...action.patch } } ) : state;

        case 'CLOSE_PROFILE':
            return patch( state, action.key, { profile: null, tabs: {}, tab: '', profileLoading: false, profileRequest: 0, error: '' } );

        case 'SET_TAB':
            return patch( state, action.key, { tab: action.tab } );

        case 'TAB_START':
            return patch( state, action.key, { tabs: { ...slice.tabs, [ action.tab ]: { ...( slice.tabs[ action.tab ] || {} ), loading: true, error: '', page: action.page, requestId: action.requestId } } } );

        // Only the newest page of this tab, for the profile still open.
        case 'TAB_DONE':
            return isCurrentTab( slice, action ) ? patch( state, action.key, { tabs: { ...slice.tabs, [ action.tab ]: { loading: false, error: '', page: action.page, data: action.data, requestId: action.requestId } } } ) : state;

        case 'TAB_FAIL':
            return isCurrentTab( slice, action ) ? patch( state, action.key, { tabs: { ...slice.tabs, [ action.tab ]: { ...( slice.tabs[ action.tab ] || {} ), loading: false, error: action.error } } } ) : state;

        default:
            return state;
    }
}

let lastRequest = 0;

export const actions = {
    init( key, { id, query, members, profile, tab } ) {
        return { type: 'INIT', key, id, query, members, profile, tab };
    },

    /**
     * Load the list for a query (search, orderby, order, page).
     *
     * @param {string} key   Mount key.
     * @param {Object} query Query.
     */
    loadMembers( key, query ) {
        return async ( { dispatch, select } ) => {
            const requestId = ++lastRequest;

            dispatch( { type: 'LOAD_START', key, query, requestId } );

            try {
                dispatch( { type: 'LOAD_DONE', key, requestId, members: await api.getDirectoryMembers( select.getSlice( key ).id, query ) } );
            } catch ( e ) {
                dispatch( { type: 'LOAD_FAIL', key, requestId, error: e.message } );
            }
        };
    },

    /**
     * Open a member's profile: the card's data shows at once, the rest loads.
     *
     * @param {string} key  Mount key.
     * @param {Object} row  The member's card (id, name, avatar ...).
     * @param {string} tab  Tab to open.
     */
    openProfile( key, row, tab = '' ) {
        return async ( { dispatch, select } ) => {
            const requestId = ++lastRequest;

            dispatch( { type: 'PROFILE_START', key, profile: { ...row, partial: true }, tab, requestId } );

            try {
                dispatch( { type: 'PROFILE_DONE', key, requestId, profile: await api.getDirectoryMember( select.getSlice( key ).id, row.id ) } );
            } catch ( e ) {
                dispatch( { type: 'PROFILE_FAIL', key, requestId, error: e.message } );
            }
        };
    },

    /**
     * Change fields of the open profile (a new photo).
     *
     * @param {string} key   Mount key.
     * @param {Object} patch Fields.
     */
    patchProfile( key, patch ) {
        return { type: 'PATCH_PROFILE', key, patch };
    },

    closeProfile( key ) {
        return { type: 'CLOSE_PROFILE', key };
    },

    setTab( key, tab ) {
        return { type: 'SET_TAB', key, tab };
    },

    /**
     * Load a page of a profile tab (posts, comments, file).
     *
     * @param {string} key  Mount key.
     * @param {string} tab  Tab.
     * @param {number} page Page.
     */
    loadTab( key, tab, page = 1 ) {
        return async ( { dispatch, select } ) => {
            const slice = select.getSlice( key );
            const userId = slice.profile.id;
            const requestId = ++lastRequest;

            dispatch( { type: 'TAB_START', key, tab, page, requestId } );

            try {
                dispatch( { type: 'TAB_DONE', key, tab, page, userId, requestId, data: await api.getDirectoryTab( slice.id, userId, tab, page ) } );
            } catch ( e ) {
                dispatch( { type: 'TAB_FAIL', key, tab, userId, requestId, error: e.message } );
            }
        };
    },
};

export const selectors = {
    getSlice: ( state, key ) => sliceOf( state, key ),
};

export const store = createReduxStore( STORE_NAME, { reducer, actions, selectors } );

register( store );
