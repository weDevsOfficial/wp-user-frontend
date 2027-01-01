/**
 * Static HTML help text for field settings (Vue field-html_help_text).
 *
 * Renders option_field.text as HTML (PHP builds it with kses-safe markup). A code
 * sample's `<br>` line breaks become real new lines in its `<pre>` block (styled
 * in tools/admin-css/src/forms.css), and `HOOK_NAME` shows the field's own hook
 * name (Action Hook), escaped, so the sample can be copied as it is.
 */
const escapeHtml = ( text ) => String( text ).replace( /[&<>"']/g, ( char ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ char ] ) );

export default function HtmlHelpText( { optionField, field } ) {
    const hook = field && 'action_hook' === field.input_type && field.label ? escapeHtml( field.label ) : '';
    const html = String( optionField.text || '' )
        .replace( /<pre>([\s\S]*?)<\/pre>/gi, ( block, code ) => `<pre>${ code.replace( /<br\s*\/?>/gi, '\n' ) }</pre>` )
        .replace( /HOOK_NAME/g, hook || 'HOOK_NAME' );

    return (
        <div
            className="panel-field-opt panel-field-html-help-text"
            dangerouslySetInnerHTML={ { __html: html } }
        />
    );
}
