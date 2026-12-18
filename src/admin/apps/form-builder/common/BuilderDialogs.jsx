/**
 * The builder's dialogs on the shared ConfirmDialog (they were SweetAlert2
 * popups), in develop's look: the "Oops..." alert, the custom field data
 * tooltip, the Pro field and Pro feature upsells, the missing API keys notice
 * and the hidden taxonomy fields notice. Each `open*()` returns a promise
 * that settles when the dialog closes.
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { ConfirmDialog, dialogs } from '@wpuf/components';
import { inApp } from '../../../app/client';
import { proMessageText } from '../utils/proMessage';

const builderData = () => window.wpuf_form_builder || {};

// Inline styles for content inside the dialogs: they render in a body-level
// portal, where the builder screen's own utility classes do not reach. The
// scale is ConfirmDialog's own (14px gray-500 text, left aligned under the
// header, 12px between the parts), so these dialogs look like every other
// admin dialog: the standard 40px icon, no large pictures or 20px text.
const PRIMARY = '#059669';
const IMAGE = { display: 'block', width: '100%', borderRadius: 8, border: '1px solid #e5e7eb', boxSizing: 'border-box' };

const proMessage = () => proMessageText( ( builderData().i18n || {} ).pro_feature_msg );

/**
 * Markup from the plugin's own PHP config (translated strings with links).
 *
 * @param {Object} props
 * @param {string} props.html        Markup.
 * @param {Object} [props.style]   Inline style.
 */
function Markup( { html, style } ) {
    // eslint-disable-next-line react/no-danger -- plugin-defined field config, as develop's popup showed it.
    return <span style={ style } dangerouslySetInnerHTML={ { __html: html || '' } } />;
}

/**
 * Develop's "Oops..." alert (single-instance fields, refused drops).
 *
 * @param {string} message Message.
 *
 * @return {Promise<boolean>} Settles on close.
 */
export function showOops( message ) {
    // One look for the builder's notices: title, text, OK (no corner close).
    return dialogs.oops( message, { showClose: false } );
}

/**
 * The Frontend Posting settings (where "Show custom fields in post" is): in the
 * admin app its Settings route, else the classic settings page.
 *
 * @return {string} URL.
 */
export function frontendPostingUrl() {
    const adminUrl = ( window.ajaxurl || '' ).replace( 'admin-ajax.php', '' );

    return adminUrl + ( inApp() ? 'admin.php?page=wp-user-frontend#/settings?tab=wpuf_frontend_posting' : 'admin.php?page=wpuf-settings#wpuf_frontend_posting' );
}

/**
 * A Pro field clicked in the free palette: what it is and the upgrade link.
 *
 * @param {string} title    Field title.
 * @param {Object} fieldMsg Preview from `i18n.pro_field_message[ template ]` ({ asset_type, asset_url }), optional.
 *
 * @return {Promise<boolean>} Upgrade chosen.
 */
export function openProFieldAlert( title, fieldMsg ) {
    const data = builderData();
    const i18n = data.i18n || {};
    const upgradeText = i18n.upgrade_to_pro || __( 'Upgrade to PRO', 'wp-user-frontend' );
    const upgrade = ( close ) => {
        window.open( data.pro_link || '', '_blank' );
        close( true );
    };

    if ( ! fieldMsg ) {
        return dialogs.open( ( { close } ) => (
            <ConfirmDialog
                open
                title={ <><span style={ { color: PRIMARY } }>{ title }</span> { i18n.is_a_pro_feature || '' }</> }
                message={ proMessage() }
                icon="pro"
                showClose
                cancelText={ false }
                confirmText={ upgradeText }
                tone="primary"
                onConfirm={ () => upgrade( close ) }
                onCancel={ () => close( false ) }
            />
        ) );
    }

    return dialogs.open( ( { close } ) => (
        <ConfirmDialog
            open
            title={ <><span style={ { color: PRIMARY } }>{ title }</span> { i18n.is_a_pro_feature || '' }</> }
            message={ proMessage() }
            icon="pro"
            showClose
            cancelText={ false }
            confirmText={ upgradeText }
            tone="primary"
            width="40rem"
            onConfirm={ () => upgrade( close ) }
            onCancel={ () => close( false ) }
        >
            { /* The field's preview (video or picture) under the text. */ }
            { 'video' === fieldMsg.asset_type
                ? <iframe style={ { display: 'block', width: '100%', aspectRatio: '16 / 9', border: 0, borderRadius: 8 } } src={ fieldMsg.asset_url } title={ title } allowFullScreen />
                : <img src={ fieldMsg.asset_url } alt={ title } loading="lazy" style={ IMAGE } /> }
        </ConfirmDialog>
    ) );
}

/**
 * A field that needs settings first (reCAPTCHA / Turnstile keys, Maps API key):
 * the field's validator message, OK and its call to action ("Go to Settings"
 * or the link's own text), opened in a new tab so the form is not left.
 *
 * @param {Object} validator { msg_title, msg, cta, icon }.
 *
 * @return {Promise<*>} Settles on close.
 */
export function openValidationAlert( validator ) {
    const link = validator.cta ? new window.DOMParser().parseFromString( validator.cta, 'text/html' ).querySelector( 'a[href]' ) : null;
    // The dialog's own title and text sizes: drop the config's colour / size classes.
    const options = {
        title: <Markup html={ String( validator.msg_title || '' ).replace( /\sclass="[^"]*"/g, '' ) } />,
        message: <Markup html={ String( validator.msg || '' ).replace( /\bwpuf-text-xl\b/g, '' ) } />,
        icon: 'warning',
        tone: 'primary',
    };

    if ( ! link ) {
        return dialogs.alert( { ...options, confirmText: __( 'OK', 'wp-user-frontend' ) } );
    }

    // A link to the plugin settings says so; any other (e.g. Google's key page) keeps its own text.
    const toSettings = /[#/?&]settings\b|page=wpuf-settings/.test( link.getAttribute( 'href' ) );
    const confirmText = toSettings ? __( 'Go to Settings', 'wp-user-frontend' ) : link.textContent.trim().replace( /\.$/, '' );

    return dialogs.confirm( { ...options, cancelText: __( 'OK', 'wp-user-frontend' ), confirmText } ).then( ( go ) => {
        if ( go ) {
            window.open( link.href, '_blank', 'noopener' );
        }

        return go;
    } );
}

/**
 * Develop's save refusal: "Post Form Validation Error!" (develop used that
 * title for every form type) with the message as markup, e.g. the localized
 * `any_of_three_needed` / `email_needed` strings.
 *
 * @param {string} html       Message markup.
 * @param {string} [formType] Form type: a registration form says so in the title (develop said
 *                            "Post Form" on every builder).
 *
 * @return {Promise<boolean>} Settles on close.
 */
export function openSaveValidationError( html, formType = '' ) {
    const profile = 'wpuf_profile' === formType || 'profile' === formType;

    return dialogs.alert( {
        title: profile ? __( 'Registration Form Validation Error!', 'wp-user-frontend' ) : __( 'Post Form Validation Error!', 'wp-user-frontend' ),
        message: <Markup html={ html } />,
        confirmText: __( 'OK', 'wp-user-frontend' ),
    } );
}

/**
 * The form has third-party taxonomy fields that stay hidden without Pro
 * (standard dialog: Pro icon, the notice, a preview picture).
 *
 * @return {Promise<*>} Settles on close.
 */
export function openHiddenTaxonomies() {
    const url = builderData().asset_url || '';

    return dialogs.alert( {
        title: __( 'Pro Fields Hidden', 'wp-user-frontend' ),
        message: __( 'This form includes custom taxonomy fields from third-party plugins. These are Pro-only and are hidden in both the builder and frontend until WPUF Pro is activated.', 'wp-user-frontend' ),
        icon: 'pro',
        confirmText: __( 'OK', 'wp-user-frontend' ),
        className: 'wpuf-pro-taxonomy-warning',
        width: '40rem',
        children: <img src={ url + '/images/event-pro-field.jpeg' } alt={ __( 'Event Pro Field preview', 'wp-user-frontend' ) } style={ IMAGE } />,
    } );
}
