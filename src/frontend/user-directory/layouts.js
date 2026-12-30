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
    // Pro, since 5.0.0: `tile` = MemberTile.jsx with the About fields ticked for the list; `photo` = the
    // smallest and largest photo the image size setting gives (none: the photo fills its area).
    'layout-11': { kind: 'cover', cols: 4, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true, photo: [ 64, 112 ] },
    'layout-12': { kind: 'contact', cols: 4, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true, photo: [ 48, 80 ] },
    'layout-13': { kind: 'framed', cols: 4, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true },
    'layout-14': { kind: 'expert', cols: 3, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true, photo: [ 48, 96 ] },
    'layout-15': { kind: 'portraits', cols: 4, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true },
    'layout-16': { kind: 'story', cols: 4, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true },
    'layout-17': { kind: 'wide', cols: 1, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true, photo: [ 80, 160 ] },
    'layout-18': { kind: 'glass', cols: 4, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true, photo: [ 64, 128 ] },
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
 * The photo size of a tile: the image size setting, within what the design has room for.
 *
 * @param {Object} layout Layout.
 * @param {number} size   Image size setting, pixels.
 * @return {number} Pixels.
 */
export const photoSize = ( { photo }, size ) => ( photo ? Math.min( photo[ 1 ], Math.max( photo[ 0 ], size ) ) : size );

/**
 * What a tile shows of the About fields ticked for the list, by their order: the line under the
 * name, the label, then facts. The bio is the text wherever it stands. Empty values leave no gap.
 *
 * @param {Object[]} fields { key, label }
 * @param {Object}   cells  Key => text.
 * @return {Object} { title, label, text, facts }
 */
export function tileFields( fields = [], cells = {} ) {
    const value = ( field ) => ( field && cells?.[ field.key ] ) || '';
    const [ title, label, ...facts ] = fields.filter( ( field ) => 'meta:description' !== field.key );

    return {
        title: value( title ),
        label: value( label ),
        text: cells?.[ 'meta:description' ] || '',
        facts: facts.map( ( field ) => ( { ...field, value: value( field ) } ) ).filter( ( field ) => field.value ),
    };
}

/**
 * The wrapper classes of a layout.
 *
 * @param {Object} layout Layout.
 * @return {string} Classes.
 */
export const layoutClasses = ( layout ) => `wpuf-ud--${ layout.kind } wpuf-ud--cols-${ layout.cols } wpuf-ud--tone-${ layout.tone } wpuf-ud--avatar-${ layout.avatar }`;
