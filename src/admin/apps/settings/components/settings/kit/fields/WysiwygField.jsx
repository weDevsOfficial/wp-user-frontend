import { useRef } from '@wordpress/element';
import { HelpTextIcon, MergeTagMenu, RichEditor, parseMergeTags } from '@wpuf/components';
import SettingLabel from './SettingLabel';

// Legacy screen: WeDevs_Settings_API::callback_wysiwyg() wp_editor( teeny, no
// media buttons, 10 rows ), i.e. WordPress core's teeny toolbar.
const LEGACY_TEENY_TOOLBAR = 'bold,italic,underline,blockquote,strikethrough,bullist,numlist,alignleft,aligncenter,alignright,undo,redo,link,fullscreen';
const LEGACY_TINYMCE = { plugins: 'colorpicker,lists,fullscreen,image,wordpress,wpeditimage,wplink', height: 100 };

/**
 * Rich text (wysiwyg) setting on the shared RichEditor (TipTap with the WordPress editor as fallback, 2026-10-14; WpEditor since 4.6a): the WordPress
 * TinyMCE editor as on the legacy screen (guest mail body, gateway
 * instructions). Same editor as the legacy wp_editor() (teeny toolbar, no
 * Add Media, 10 rows) and the same stored shape: what that form posted, the
 * content with its wpautop paragraphs removed (`format="wp"`).
 *
 * Email body fields carry their merge tags in `desc` as HTML (`You may use:
 * <code>{username}</code>`): the help text prints below the editor and the
 * tags go into an "Insert dynamic value" dropdown that inserts at the cursor.
 */
export default function WysiwygField( { field, name, value, onChange } ) {
    const editor = useRef( null );
    const parts = parseMergeTags( field.desc );

    return (
        <>
            <SettingLabel field={ { label: field.label } }>
                { ! field.desc && field.help_text && <HelpTextIcon text={ field.help_text } /> }
            </SettingLabel>
            <div className="mt-1 wpuf-wysiwyg-wrap">
                <RichEditor
                    id={ name }
                    value={ value !== undefined && value !== null ? value : ( field.default || '' ) }
                    onChange={ ( content ) => onChange( name, content ) }
                    toolbar={ LEGACY_TEENY_TOOLBAR }
                    tinymce={ LEGACY_TINYMCE }
                    mediaButtons={ false }
                    rows={ 10 }
                    label={ field.label }
                    apiRef={ editor }
                    format="wp"
                />
            </div>
            { parts && (
                <div className="mt-2 text-sm text-gray-500 wpuf-long-help">
                    { parts.intro && (
                        // eslint-disable-next-line react/no-danger
                        <div dangerouslySetInnerHTML={ { __html: parts.intro } } />
                    ) }
                    <MergeTagMenu tags={ parts.tags } onPick={ ( tag ) => editor.current && editor.current.insert( tag ) } />
                </div>
            ) }
            { field.desc && ! parts && (
                <div
                    className="mt-2 text-sm text-gray-500 wpuf-long-help"
                    // eslint-disable-next-line react/no-danger
                    dangerouslySetInnerHTML={ { __html: field.desc } }
                />
            ) }
        </>
    );
}
