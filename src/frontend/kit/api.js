/**
 * The REST client of the frontend apps (frontend-react-architecture.md 4.4,
 * 4.5): apiFetch for JSON, XMLHttpRequest for uploads (progress). Every
 * error becomes an Error with `code`, `status` and the server's `data`.
 *
 * @since WPUF_SINCE
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

import { sessionEndedDialog, sessionEndedText } from './ui/dialog';

const BASE = '/wpuf/v1';

export const fail = ( error ) => {
    // Logged out in another tab: WordPress answers "Cookie check failed" (apiFetch
    // has already tried a fresh nonce). Say it in plain words, with a way back in.
    if ( 'rest_cookie_invalid_nonce' === error?.code ) {
        sessionEndedDialog();
        error = { ...error, message: sessionEndedText() };
    }

    const message = error?.message || __( 'Something went wrong. Check your connection and try again.', 'wp-user-frontend' );

    throw Object.assign( new Error( message ), {
        code: error?.code || 'unknown',
        status: error?.data?.status,
        data: error?.data || {},
    } );
};

const query = ( params = {} ) => {
    const search = new URLSearchParams();

    Object.entries( params ).forEach( ( [ key, value ] ) => {
        if ( '' !== value && undefined !== value && null !== value ) {
            search.append( key, value );
        }
    } );

    const string = search.toString();

    return string ? '?' + string : '';
};

const get = ( path, params ) => apiFetch( { path: BASE + path + query( params ) } ).catch( fail );
const send = ( path, method, data ) => apiFetch( { path: BASE + path, method, data } ).catch( fail );

// Post form.
export const getSchema = ( formId, { postId = 0, pageId = 0 } = {} ) => get( `/forms/${ formId }/schema`, { post_id: postId || '', page_id: pageId || '' } );
// The form's nonce dies with the session (a new login) or after a day open; the
// REST nonce renews itself, so take a fresh form nonce once instead of making
// the user reload and lose what they typed.
const freshNonce = ( formId, call ) => ( data ) => call( data ).catch( ( error ) => {
    if ( 'wpuf_submit_expired' !== error.code ) {
        throw error;
    }

    return getSchema( formId ).then( ( schema ) => {
        if ( ! schema?.nonces?.submit ) {
            throw error;
        }

        return call( { ...data, wpuf_nonce: schema.nonces.submit } );
    } );
} );
export const submitForm = ( formId, data ) => freshNonce( formId, ( body ) => send( `/forms/${ formId }/submissions`, 'POST', body ) )( data );
export const updateForm = ( formId, postId, data ) => freshNonce( formId, ( body ) => send( `/forms/${ formId }/submissions/${ postId }`, 'PUT', body ) )( data );
// A draft request that never answers must not keep the form locked: give up after a minute.
export const DRAFT_TIMEOUT = 60000;
export const saveDraft = ( formId, data, timeout = DRAFT_TIMEOUT ) => {
    const controller = new AbortController();
    const timer = setTimeout( () => controller.abort(), timeout );

    return apiFetch( { path: BASE + `/forms/${ formId }/drafts`, method: 'POST', data, signal: controller.signal } )
        .catch( ( error ) => fail( controller.signal.aborted ? { code: 'timeout', message: __( 'The draft could not be saved. Check your connection and try again.', 'wp-user-frontend' ) } : error ) )
        .finally( () => clearTimeout( timer ) );
};
export const getTerms = ( formId, taxonomy, parent = 0 ) => get( `/forms/${ formId }/terms`, { taxonomy, parent } );
export const searchTerms = ( formId, taxonomy, search ) => get( `/forms/${ formId }/terms`, { taxonomy, search } );
export const getEmbed = ( formId, url ) => send( `/forms/${ formId }/embed`, 'POST', { url } );
export const getStates = ( formId, country ) => get( `/forms/${ formId }/states`, { country } );
// Pro registration / profile forms.
export const getRegistrationSchema = ( formId, pageId = 0 ) => get( `/registration/${ formId }/schema`, { page_id: pageId || '' } );
export const submitRegistration = ( formId, data ) => send( `/registration/${ formId }/submissions`, 'POST', data );
export const updateRegistration = ( formId, data ) => send( `/registration/${ formId }/profile`, 'PUT', data );
export const checkUsername = ( value ) => get( '/registration/username-check', { value } );

// The `[wpuf-login]` screens (LoginController): the form's fields as posted.
export const logIn = ( data ) => send( '/login', 'POST', data );
export const requestPasswordReset = ( data ) => send( '/login/lost-password', 'POST', data );
export const resetPassword = ( data ) => send( '/login/reset-password', 'POST', data );
export const verifyTwoFactor = ( data ) => send( '/login/2fa', 'POST', data );
export const chooseTwoFactorMethod = ( data ) => send( '/login/2fa/method', 'POST', data );

// Checkout (the pay page): the billing address with the item's tax, the
// states of a country, and Pro's coupons (the page's `wpuf_nonce`).
export const saveBillingAddress = ( data ) => send( '/account/billing-address', 'PUT', data );
export const getBillingStates = ( country ) => get( '/account/billing-address/states', { country } );
// `itemId` is the pack, or the post of a pay-per-post payment (`type` 'post').
export const applyCoupon = ( itemId, coupon, nonce, type = 'pack' ) => send( '/coupons/apply', 'POST', { pack_id: itemId, coupon, type, wpuf_nonce: nonce } );
export const cancelCoupon = ( itemId, nonce, type = 'pack' ) => send( '/coupons/cancel', 'POST', { pack_id: itemId, type, wpuf_nonce: nonce } );

// Save progress of a half-filled form (wpuf-pro#2057): the visitor's own entry only.
export const getProgress = ( formId, nonce ) => get( `/forms/${ formId }/progress`, { wpuf_nonce: nonce } );
export const saveProgress = ( formId, nonce, values, step ) => send( `/forms/${ formId }/progress`, 'PUT', { wpuf_nonce: nonce, values, step } );
export const clearProgress = ( formId, nonce ) => send( `/forms/${ formId }/progress` + query( { wpuf_nonce: nonce } ), 'DELETE' );
export const getLibrary = ( formId, field, page = 1, search = '' ) => get( '/uploads/library', { form_id: formId, field, page, search } );
export const deleteUpload = ( attachmentId, nonce = '' ) => send( `/uploads/${ attachmentId }` + query( { wpuf_nonce: nonce } ), 'DELETE' );

// Account.
export const getAccount = () => get( '/account' );
export const getAccountPosts = ( type, page = 1, perPage = 0 ) => apiFetch( { path: BASE + '/account/posts' + query( { type, page, per_page: perPage || '' } ), parse: false } )
    .then( async ( response ) => {
        const data = await response.json();

        if ( ! response.ok ) {
            fail( data );
        }

        return data;
    } )
    .catch( fail );
export const deleteAccountPost = ( postId ) => send( `/account/posts/${ postId }`, 'DELETE' );
export const getSubscription = () => get( '/account/subscription' );

// `[wpuf_dashboard]`: the shortcode attributes go back exactly as the page
// rendered them, with their signature (DashboardController).
export const getDashboardPosts = ( { atts, sig }, page = 1, { status = '', search = '', type = '', overview = '' } = {} ) => get( '/dashboard/posts', { atts, sig, page, status, search, type, overview } );
export const deleteDashboardPost = ( { atts, sig }, postId ) => send( `/dashboard/posts/${ postId }` + query( { atts, sig } ), 'DELETE' );
// User Directory (public): members, a member's profile, a profile tab.
// Pro's facets go as the classic directory sends them: facets[field]=v, facets[field][]=v1&facets[field][]=v2.
const facetQuery = ( facets ) => {
    const search = new URLSearchParams();

    Object.entries( facets || {} ).forEach( ( [ field, value ] ) => [].concat( value ).forEach( ( one ) => search.append( Array.isArray( value ) ? `facets[${ field }][]` : `facets[${ field }]`, one ) ) );

    return search.toString();
};
export const getDirectoryMembers = ( id, { search = '', search_by: searchBy = '', orderby = '', order = '', page = 1, az_letter: azLetter = '', wpuf_tag: tag = '', facets = {}, view = '' } = {}, signal ) => {
    const path = `${ BASE }/user-directories/${ id }/members` + query( { search, search_by: searchBy, orderby, order, page, az_letter: azLetter, wpuf_tag: tag, view } );
    const more = facetQuery( facets );

    return apiFetch( { path: more ? path + ( path.includes( '?' ) ? '&' : '?' ) + more : path, signal } ).catch( fail );
};
export const getDirectoryMember = ( id, userId ) => get( `/user-directories/${ id }/members/${ userId }` );
export const getDirectoryTab = ( id, userId, tab, page = 1 ) => get( `/user-directories/${ id }/members/${ userId }/${ tab }`, { page } );
export const getSection = ( slug, pagenum = 1 ) => get( `/account/sections/${ encodeURIComponent( slug ) }`, { pagenum } );
export const updateProfile = ( data ) => send( '/account/profile', 'PUT', data );
export const updatePassword = ( data ) => send( '/account/password', 'PUT', data );
export const deleteAvatar = () => send( '/account/avatar', 'DELETE' );
export const deleteCover = () => send( '/account/cover', 'DELETE' );

/**
 * A fresh REST nonce from WordPress' nonce endpoint (the one apiFetch uses
 * when its nonce expired), kept for the next requests too.
 *
 * @return {Promise<string>} Nonce, '' when none could be had.
 */
const refreshNonce = () => {
    if ( ! apiFetch.nonceEndpoint ) {
        return Promise.resolve( '' );
    }

    return window.fetch( apiFetch.nonceEndpoint, { credentials: 'same-origin' } )
        .then( ( response ) => ( response.ok ? response.text() : '' ) )
        .then( ( nonce ) => {
            nonce = String( nonce || '' ).trim();

            if ( nonce && apiFetch.nonceMiddleware ) {
                apiFetch.nonceMiddleware.nonce = nonce;
            }

            return nonce;
        } )
        .catch( () => '' );
};

/**
 * Upload one file with progress (apiFetch has no progress events).
 *
 * @param {string}   path       Route under wpuf/v1 ('/uploads' or '/account/avatar')
 * @param {File}     file       The file
 * @param {Object}   fields     Extra body fields (form_id, type, wpuf_nonce, image_only)
 * @param {Function} onProgress 0..1
 * @param {Object}   [options]  { signal }
 * @return {Promise<Object>} The route's answer
 */
export const uploadFile = ( path, file, fields = {}, onProgress = null, { signal } = {} ) => {
    const settings = window.wpApiSettings || {};
    const root = ( settings.root || '/wp-json/' ).replace( /\/$/, '' );

    const attempt = ( nonce, retried ) => new Promise( ( resolve, reject ) => {
        const xhr = new window.XMLHttpRequest();
        const body = new window.FormData();

        body.append( 'wpuf_file', file, file.name );
        Object.entries( fields ).forEach( ( [ key, value ] ) => body.append( key, value ) );

        xhr.open( 'POST', root + BASE + path );
        xhr.withCredentials = true;

        if ( nonce ) {
            xhr.setRequestHeader( 'X-WP-Nonce', nonce );
        }

        if ( xhr.upload && onProgress ) {
            xhr.upload.addEventListener( 'progress', ( event ) => {
                if ( event.lengthComputable ) {
                    onProgress( event.loaded / event.total );
                }
            } );
        }

        xhr.addEventListener( 'load', () => {
            let data = {};

            try {
                data = JSON.parse( xhr.responseText || '{}' );
            } catch ( e ) {
                data = {};
            }

            if ( xhr.status >= 200 && xhr.status < 300 ) {
                resolve( data );
            } else if ( 413 === xhr.status ) {
                // The web server refused the body before WordPress saw it.
                reject( Object.assign( new Error( __( 'File size is too big for the server.', 'wp-user-frontend' ) ), { code: 'too_large', status: 413, data: {} } ) );
            } else if ( 'rest_cookie_invalid_nonce' === data.code && ! retried ) {
                // The page sat open past the nonce's life: a fresh one, one more try.
                refreshNonce().then( ( fresh ) => ( fresh ? attempt( fresh, true ) : fail( data ) ) ).then( resolve, reject );
            } else {
                try {
                    fail( data );
                } catch ( error ) {
                    reject( error );
                }
            }
        } );
        xhr.addEventListener( 'error', () => reject( Object.assign( new Error( __( 'The upload failed. Check your connection and try again.', 'wp-user-frontend' ) ), { code: 'network' } ) ) );
        xhr.addEventListener( 'abort', () => reject( Object.assign( new Error( __( 'Upload cancelled.', 'wp-user-frontend' ) ), { code: 'aborted' } ) ) );

        if ( signal ) {
            signal.addEventListener( 'abort', () => xhr.abort() );
        }

        xhr.send( body );
    } );

    // The REST nonce apiFetch keeps current (it refreshes it), else the page's.
    return attempt( apiFetch.nonceMiddleware?.nonce || settings.nonce || '', false );
};
