/**
 * "Colors and Corners" of the setup page, for the directory and its profiles; the
 * colours have the choices of Settings > Appearance (PHP: Platform\UserDirectory\DirectoryStyle).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { ColorPicker, Select } from '@wpuf/components';

import Row from './Row';

const WHITE = [ '#ffffff', __( 'White', 'wp-user-frontend' ) ];
const BLACK = [ '#111827', __( 'Black', 'wp-user-frontend' ) ];
const DARK_GRAY = [ '#4b5563', __( 'Dark gray', 'wp-user-frontend' ) ];
const GRAY = [ '#6b7280', __( 'Gray', 'wp-user-frontend' ) ];
const LIGHT_GRAY = [ '#d1d5db', __( 'Light gray', 'wp-user-frontend' ) ];
const PALE_GRAY = [ '#f3f4f6', __( 'Pale gray', 'wp-user-frontend' ) ];
const NAVY = [ '#1e3a8a', __( 'Navy', 'wp-user-frontend' ) ];
const BLUE = [ '#2563eb', __( 'Blue', 'wp-user-frontend' ) ];
const TEAL = [ '#0f766e', __( 'Teal', 'wp-user-frontend' ) ];
const GREEN = [ '#047857', __( 'Green', 'wp-user-frontend' ) ];
const PURPLE = [ '#7c3aed', __( 'Purple', 'wp-user-frontend' ) ];
const PINK = [ '#be185d', __( 'Pink', 'wp-user-frontend' ) ];
const RED = [ '#dc2626', __( 'Red', 'wp-user-frontend' ) ];
const ORANGE = [ '#c2410c', __( 'Orange', 'wp-user-frontend' ) ];

// The first swatch is what the directory shows while no colour is picked (user-directory.css, kit.css).
const COLORS = [
    { key: 'primary_color', swatches: [ BLACK, BLUE, TEAL, GREEN, PURPLE, PINK, RED, ORANGE ], label: __( 'Primary Color', 'wp-user-frontend' ), help: __( 'Buttons, links, the open tab and the current page number.', 'wp-user-frontend' ) },
    { key: 'primary_text_color', swatches: [ WHITE, BLACK ], label: __( 'Button Text Color', 'wp-user-frontend' ), help: __( 'Text on primary buttons.', 'wp-user-frontend' ) },
    { key: 'text_color', swatches: [ BLACK, DARK_GRAY, NAVY, WHITE ], label: __( 'Text Color', 'wp-user-frontend' ), help: __( 'Names, headings and body text. A profile shows them on the background of the page too.', 'wp-user-frontend' ) },
    { key: 'muted_color', swatches: [ DARK_GRAY, GRAY, LIGHT_GRAY ], label: __( 'Secondary Text Color', 'wp-user-frontend' ), help: __( 'Descriptions, hints and icons.', 'wp-user-frontend' ) },
    { key: 'border_color', swatches: [ LIGHT_GRAY, PALE_GRAY, GRAY, BLACK ], label: __( 'Border Color', 'wp-user-frontend' ), help: __( 'Borders of cards, tables and inputs.', 'wp-user-frontend' ) },
    { key: 'background_color', swatches: [ WHITE, PALE_GRAY, BLACK ], label: __( 'Background Color', 'wp-user-frontend' ), help: __( 'Cards, tables, inputs and menus.', 'wp-user-frontend' ) },
];

export const COLOR_KEYS = COLORS.map( ( { key } ) => key );

/**
 * Ready colours, and the free picker beside them. The first swatch stores
 * nothing: the directory's own colour.
 *
 * @param {Object}   props
 * @param {string}   props.id       Id of the free picker.
 * @param {string}   props.label    Name of the setting.
 * @param {Array}    props.swatches [ hex, name ] pairs, the default first.
 * @param {string}   props.value    Picked colour, '' for the default.
 * @param {Function} props.onChange ( color ) => void.
 */
function SwatchPicker( { id, label, swatches, value, onChange } ) {
    const own = swatches[ 0 ][ 0 ];
    const current = value || own;

    return (
        <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
            <div role="radiogroup" aria-label={ label } className="flex flex-wrap items-center gap-2">
                { swatches.map( ( [ hex, name ] ) => (
                    <label key={ hex } title={ name } className="relative inline-flex h-8 w-8 cursor-pointer">
                        <input
                            type="radio"
                            name={ `${ id }-swatch` }
                            className="peer absolute inset-0 z-10 m-0 h-full w-full cursor-pointer opacity-0"
                            aria-label={ name }
                            checked={ hex === current.toLowerCase() }
                            onChange={ () => onChange( hex === own ? '' : hex ) }
                        />
                        <span
                            aria-hidden="true"
                            className="h-8 w-8 rounded-full border border-solid border-gray-300 ring-offset-2 peer-checked:ring-2 peer-checked:ring-emerald-600 peer-focus-visible:ring-2 peer-focus-visible:ring-gray-900"
                            style={ { backgroundColor: hex } }
                        />
                    </label>
                ) ) }
            </div>
            <ColorPicker id={ id } aria-label={ label } value={ current } onChange={ onChange } />
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft    Directory settings on screen.
 * @param {Function} props.onChange ( patch ) => void.
 */
export default function DirectoryColors( { draft, onChange } ) {
    return (
        <>
            <Row id="wpuf-ud-color-source" label={ __( 'Directory Colors', 'wp-user-frontend' ) } help={ __( 'Used by the member list and by every profile.', 'wp-user-frontend' ) }>
                <Select
                    id="wpuf-ud-color-source"
                    className="w-72"
                    options={ [
                        { value: 'default', label: __( 'Default (black)', 'wp-user-frontend' ) },
                        { value: 'theme', label: __( 'Match my theme', 'wp-user-frontend' ) },
                        { value: 'custom', label: __( 'Custom colors', 'wp-user-frontend' ) },
                    ] }
                    value={ draft.color_source }
                    onChange={ ( color_source ) => onChange( { color_source } ) }
                />
            </Row>
            { 'custom' === draft.color_source && COLORS.map( ( { key, swatches, label, help } ) => (
                <Row key={ key } id={ `wpuf-ud-${ key }` } label={ label } help={ help }>
                    <SwatchPicker id={ `wpuf-ud-${ key }` } label={ label } swatches={ swatches } value={ draft[ key ] } onChange={ ( value ) => onChange( { [ key ]: value } ) } />
                </Row>
            ) ) }
            <Row id="wpuf-ud-corner-style" label={ __( 'Corners', 'wp-user-frontend' ) } help={ __( 'Cards, buttons, inputs, labels, photos and the cover. A round photo stays round.', 'wp-user-frontend' ) }>
                <Select
                    id="wpuf-ud-corner-style"
                    className="w-72"
                    options={ [
                        { value: 'square', label: __( 'Square', 'wp-user-frontend' ) },
                        { value: 'soft', label: __( 'Soft (default)', 'wp-user-frontend' ) },
                        { value: 'round', label: __( 'Round', 'wp-user-frontend' ) },
                    ] }
                    value={ draft.corner_style }
                    onChange={ ( corner_style ) => onChange( { corner_style } ) }
                />
            </Row>
        </>
    );
}
