import { __ } from '@wordpress/i18n';

export default function CustomHtmlPreview( { field } ) {
    // An empty field shows a hint here only: the live form shows nothing for it.
    return (
        <div className="wpuf-fields">
            { field.html
                ? <div dangerouslySetInnerHTML={ { __html: field.html } } />
                : <div className="text-sm text-gray-400">{ __( 'Custom HTML: add your content in the field options.', 'wp-user-frontend' ) }</div> }
        </div>
    );
}
