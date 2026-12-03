/**
 * Captchas the server renders into the form (Really Simple Captcha): a
 * submit that passed the captcha but failed later used up its challenge, so
 * the form takes fresh markup for them from the schema route.
 *
 * @since WPUF_SINCE
 */

export const SERVER_CAPTCHAS = [ 'really_simple_captcha' ];

/**
 * The fields with new markup for some of them (column fields recursed).
 *
 * @param {Array}  fields Schema fields.
 * @param {Object} html   Markup by field name.
 *
 * @return {Array} Fields.
 */
export function withFieldHtml( fields, html ) {
    return ( fields || [] ).map( ( field ) => {
        let next = Object.prototype.hasOwnProperty.call( html, field.name ) ? { ...field, html: html[ field.name ] } : field;

        if ( 'column_field' === field.template && field.inner_fields ) {
            const inner = {};

            Object.entries( field.inner_fields ).forEach( ( [ column, list ] ) => {
                inner[ column ] = withFieldHtml( list, html );
            } );
            next = { ...next, inner_fields: inner };
        }

        return next;
    } );
}

/**
 * Markup of the server-rendered captchas in a schema, by field name.
 *
 * @param {Array} fields Flattened schema fields.
 *
 * @return {Object} Markup by name.
 */
export function captchaHtml( fields ) {
    const html = {};

    ( fields || [] ).forEach( ( field ) => {
        if ( SERVER_CAPTCHAS.includes( field.template ) && field.server_rendered ) {
            html[ field.name ] = field.html || '';
        }
    } );

    return html;
}
