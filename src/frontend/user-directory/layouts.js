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
    // Pro, since 5.0.0: `tile` = MemberTile.jsx with the About fields ticked for the list; `fills` = the
    // photo fills the width of the card, so the size setting is its height (photoShare()).
    'layout-11': { kind: 'cover', cols: 4, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true },
    'layout-12': { kind: 'contact', cols: 4, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true },
    'layout-13': { kind: 'framed', cols: 4, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true, fills: true },
    'layout-14': { kind: 'expert', cols: 3, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true },
    'layout-15': { kind: 'portraits', cols: 4, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true, fills: true },
    'layout-16': { kind: 'story', cols: 4, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true, fills: true },
    'layout-17': { kind: 'wide', cols: 1, tone: 'blue', avatar: 'square', lines: CARD_LINES, tile: true },
    'layout-18': { kind: 'glass', cols: 4, tone: 'blue', avatar: 'round', lines: CARD_LINES, tile: true },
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
 * How high a photo that fills its card is, as a share of the design's full height: 1 at the largest
 * size setting (256), and lower with every smaller one. Never so low that the name on a portrait covers it.
 *
 * @param {number} size Image size setting, pixels.
 * @return {number} Share, up to 1.
 */
export const photoShare = ( size ) => Math.min( 1, Math.round( ( 0.55 + ( 0.45 * size ) / 256 ) * 100 ) / 100 );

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
