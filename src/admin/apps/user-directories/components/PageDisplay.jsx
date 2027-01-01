/**
 * "Page Display" of the setup page: how the page around the directory looks
 * (PHP: Platform\UserDirectory\PageDisplay), its search box and the default cover
 * of a profile (PHP: DirectoryStyle). Free and Pro.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Checkbox, NumberInput, Select, TextInput } from '@wpuf/components';

import { PAGE_WIDTH_LIMITS } from '../store/validate';
import CoverImage from './CoverImage';
import Row from './Row';

/**
 * @param {Object}   props
 * @param {Object}   props.draft    Directory settings on screen.
 * @param {Object}   props.errors   Messages by setting.
 * @param {Function} props.onChange ( patch ) => void.
 */
export default function PageDisplay( { draft, errors, onChange } ) {
    const error = errors.page_max_width;
    const check = ( key, id, label ) => <Checkbox id={ id } label={ label } value={ draft[ key ] } onChange={ ( value ) => onChange( { [ key ]: value } ) } />;

    return (
        <>
            <Row id="wpuf-ud-page-width" label={ __( 'Page Width', 'wp-user-frontend' ) } help={ __( 'How wide the directory and its profiles are. The other pages of your site keep the width of your theme.', 'wp-user-frontend' ) }>
                <Select
                    id="wpuf-ud-page-width"
                    className="w-72"
                    options={ [
                        { value: 'theme', label: __( 'As your theme has it', 'wp-user-frontend' ) },
                        { value: 'full', label: __( 'Full width', 'wp-user-frontend' ) },
                        { value: 'custom', label: __( 'A width of your own', 'wp-user-frontend' ) },
                    ] }
                    value={ draft.page_width }
                    onChange={ ( page_width ) => onChange( { page_width } ) }
                />
            </Row>
            { 'custom' === draft.page_width && (
                <Row id="wpuf-ud-page-max-width" label={ __( 'Widest, in Pixels', 'wp-user-frontend' ) } help={ __( 'From 600 to 2400. On a narrower screen the directory takes all of it.', 'wp-user-frontend' ) } error={ error }>
                    <NumberInput
                        id="wpuf-ud-page-max-width"
                        className="h-9 w-32 px-3 text-sm"
                        min={ PAGE_WIDTH_LIMITS[ 0 ] }
                        max={ PAGE_WIDTH_LIMITS[ 1 ] }
                        value={ draft.page_max_width }
                        onChange={ ( page_max_width ) => onChange( { page_max_width } ) }
                        aria-invalid={ !! error }
                        aria-describedby={ error ? 'wpuf-ud-page-max-width-error' : undefined }
                    />
                </Row>
            ) }
            <Row label={ __( 'Site Header and Footer', 'wp-user-frontend' ) } help={ __( 'The parts of your theme above and below the directory. Without the header, visitors have no site menu on this page.', 'wp-user-frontend' ) }>
                <div className="flex flex-col gap-3">
                    { check( 'page_header', 'wpuf-ud-page-header', __( 'Show the site header', 'wp-user-frontend' ) ) }
                    { check( 'page_footer', 'wpuf-ud-page-footer', __( 'Show the site footer', 'wp-user-frontend' ) ) }
                </div>
            </Row>
            <Row label={ __( 'Page Title', 'wp-user-frontend' ) } help={ __( 'The title your theme shows on the page.', 'wp-user-frontend' ) }>
                <div className="flex flex-col gap-3">
                    { check( 'page_title', 'wpuf-ud-page-title', __( 'Show it above the directory', 'wp-user-frontend' ) ) }
                    { check( 'page_profile_title', 'wpuf-ud-page-profile-title', __( 'Show it above a profile', 'wp-user-frontend' ) ) }
                </div>
            </Row>
            <Row label={ __( 'Search Box', 'wp-user-frontend' ) } help={ __( 'Let visitors search the directory.', 'wp-user-frontend' ) }>
                <div className="flex flex-col gap-3">
                    { check( 'enable_search', 'wpuf-ud-enable-search', __( 'Show the search box', 'wp-user-frontend' ) ) }
                    { draft.enable_search && (
                        <TextInput
                            id="wpuf-ud-search-placeholder"
                            className="max-w-md"
                            maxLength={ 100 }
                            value={ draft.search_placeholder }
                            placeholder={ __( 'Search users...', 'wp-user-frontend' ) }
                            onChange={ ( search_placeholder ) => onChange( { search_placeholder } ) }
                            aria-label={ __( 'Text in the empty search box', 'wp-user-frontend' ) }
                        />
                    ) }
                </div>
            </Row>
            <Row id="wpuf-ud-cover-style" label={ __( 'Default Cover', 'wp-user-frontend' ) } help={ __( 'For a profile without a cover photo, in the profile layouts with a cover. A cover photo of the member always wins.', 'wp-user-frontend' ) } error={ errors.cover_image }>
                <div className="flex flex-col items-start gap-3">
                    <Select
                        id="wpuf-ud-cover-style"
                        className="w-72"
                        options={ [
                            { value: 'plain', label: __( 'Plain (default)', 'wp-user-frontend' ) },
                            { value: 'color', label: __( 'Primary color', 'wp-user-frontend' ) },
                            { value: 'image', label: __( 'Image', 'wp-user-frontend' ) },
                        ] }
                        value={ draft.cover_style }
                        onChange={ ( cover_style ) => onChange( { cover_style, cover_image: draft.cover_image } ) }
                    />
                    { 'image' === draft.cover_style && <CoverImage id="wpuf-ud-cover-image" value={ draft.cover_image } onChange={ ( cover_image ) => onChange( { cover_image } ) } /> }
                </div>
            </Row>
        </>
    );
}
