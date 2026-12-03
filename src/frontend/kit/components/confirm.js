/**
 * The frontend apps' dialogs (confirm, alert, login question) on the shared
 * WPUF dialog (assets/js/wpuf-dialog.js, a native <dialog> in the plugin-ui
 * design, placed inside the app root). The runtime depends on `wpuf-dialog`;
 * the browser's confirm / alert only stand in if it is missing.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';

const shared = () => window.wpufDialog;

/**
 * A confirm question.
 *
 * @param {Object}  props
 * @param {string}  props.title         Question.
 * @param {string}  [props.text]        More text.
 * @param {string}  [props.confirmText] Confirm button label.
 * @param {boolean} [props.danger]      Destructive action.
 * @param {Element} [props.root]        Container.
 * @return {Promise<boolean>} True when confirmed
 */
export default function confirmDialog( { title, text = '', confirmText = __( 'Delete', 'wp-user-frontend' ), danger = true, root } ) {
    if ( shared() ) {
        return shared().confirm( { title, text, root, confirmText, cancelText: __( 'Cancel', 'wp-user-frontend' ), tone: danger ? 'danger' : 'info' } );
    }

    return Promise.resolve( window.confirm( text ? title + '\n' + text : title ) ); // eslint-disable-line no-alert
}

/**
 * The error message of a failed submit, one "OK" button.
 *
 * @param {Object}  props
 * @param {string}  props.html   Message (any markup in it is shown as text).
 * @param {Element} [props.root] Container.
 * @return {Promise<void>} Resolves when closed
 */
export function alertDialog( { html, root } ) {
    // An inert document: markup in the message never loads or runs (a created div would fetch <img onerror>).
    const text = new window.DOMParser().parseFromString( String( html || '' ), 'text/html' ).body.textContent;

    // The session dialog already says it, with its log-in button.
    if ( session && sessionEndedText() === text ) {
        return session;
    }

    if ( shared() ) {
        return shared().alert( { text, root, tone: 'warning', okText: __( 'OK', 'wp-user-frontend' ) } );
    }

    window.alert( text ); // eslint-disable-line no-alert

    return Promise.resolve();
}

/**
 * The "login required" question, OK / Cancel.
 *
 * @param {Object}  props
 * @param {string}  props.text   Message.
 * @param {Element} [props.root] Container.
 * @return {Promise<boolean>} True on OK
 */
export function loginDialog( { text, root } ) {
    if ( shared() ) {
        return shared().confirm( { text, root, tone: 'warning', confirmText: __( 'OK', 'wp-user-frontend' ), cancelText: __( 'Cancel', 'wp-user-frontend' ) } );
    }

    return Promise.resolve( window.confirm( text ) ); // eslint-disable-line no-alert
}

let session = null;

/**
 * The text of the session dialog.
 *
 * @return {string} Text
 */
export const sessionEndedText = () => __( 'Your session has ended. Please log in again.', 'wp-user-frontend' );

/**
 * The session ended (logged out in another tab): one dialog at a time, its
 * "Log in" button opens the login page, which comes back to this page.
 *
 * @return {Promise<void>} Resolves when closed
 */
export function sessionEndedDialog() {
    if ( ! session ) {
        const login = new window.URL( window.wpufFrontendKit?.loginUrl || '/wp-login.php', window.location.href );

        login.searchParams.set( 'redirect_to', window.location.href );

        const ask = shared()
            ? shared().confirm( { text: sessionEndedText(), tone: 'warning', confirmText: __( 'Log in', 'wp-user-frontend' ), cancelText: __( 'Cancel', 'wp-user-frontend' ) } )
            : Promise.resolve( window.confirm( sessionEndedText() ) ); // eslint-disable-line no-alert

        session = ask.then( ( ok ) => {
            session = null;

            if ( ok ) {
                window.location.assign( login.toString() );
            }
        } );
    }

    return session;
}
