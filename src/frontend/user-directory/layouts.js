/**
 * The directory layouts (develop's free layout-3 and Pro's layout-1..10)
 * as data: how members are drawn (table, card, side card, plain), how many
 * columns at full width, the colour and the avatar shape, and which lines a
 * card shows. user-directory.css styles these classes only, so a new
 * layout is one entry here.
 *
 * @since WPUF_SINCE
 */

const CARD_LINES = [ 'email', 'website', 'phone' ];
const SIDE_LINES = [ 'email', 'website' ];

export const LAYOUTS = {
    'layout-1': { kind: 'table', cols: 1, tone: 'blue', avatar: 'round', lines: [] },
    'layout-2': { kind: 'side', cols: 2, tone: 'green', avatar: 'round', lines: SIDE_LINES },
    'layout-3': { kind: 'card', cols: 3, tone: 'purple', avatar: 'round', lines: CARD_LINES },
    'layout-4': { kind: 'plain', cols: 3, tone: 'dark', avatar: 'square', lines: CARD_LINES },
    'layout-5': { kind: 'card', cols: 4, tone: 'purple', avatar: 'round', lines: CARD_LINES },
    'layout-6': { kind: 'plain', cols: 4, tone: 'dark', avatar: 'square', lines: CARD_LINES },
    'layout-7': { kind: 'plain', cols: 2, tone: 'dark', avatar: 'square', lines: CARD_LINES },
    'layout-8': { kind: 'side', cols: 3, tone: 'blue', avatar: 'round', lines: SIDE_LINES },
    'layout-9': { kind: 'side', cols: 3, tone: 'blue', avatar: 'rounded', lines: SIDE_LINES },
    'layout-10': { kind: 'side', cols: 2, tone: 'green', avatar: 'rounded', lines: SIDE_LINES, buttonSide: true },
};

/**
 * A directory's layout. Free's layout-3 keeps develop's emerald (Pro's is purple).
 *
 * @param {string}  key Layout key.
 * @param {boolean} pro Pro is active.
 * @return {Object} Layout.
 */
export function layoutOf( key, pro ) {
    const name = LAYOUTS[ key ] ? key : 'layout-3';
    const layout = LAYOUTS[ name ];

    return 'layout-3' === name && ! pro ? { ...layout, tone: 'emerald' } : layout;
}

/**
 * The wrapper classes of a layout.
 *
 * @param {Object} layout Layout.
 * @return {string} Classes.
 */
export const layoutClasses = ( layout ) => `wpuf-ud--${ layout.kind } wpuf-ud--cols-${ layout.cols } wpuf-ud--tone-${ layout.tone } wpuf-ud--avatar-${ layout.avatar }`;
