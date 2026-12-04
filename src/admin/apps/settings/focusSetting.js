/**
 * Bring one setting into view and mark it for two seconds with a dotted
 * emerald outline.
 * Used when a link opens the settings on a field (`?field=<name>`, e.g. the
 * subscriptions setup checklist). The row is `[data-setting="<name>"]`
 * (FieldRenderer); it may render after the tab's data loads, so it is looked
 * for a few times before giving up.
 *
 * @since WPUF_SINCE
 */
// Inline, not Tailwind classes: `outline-dotted` sets an inherited CSS variable,
// so a focused select inside the row would draw a dotted outline too.
const MARK = { outline: '2px dotted #059669', outlineOffset: '4px', borderRadius: '6px' };
const DURATION = 2000;

/**
 * The row of a setting.
 *
 * @param {string} name Setting name.
 *
 * @return {?HTMLElement} Row.
 */
const findRow = ( name ) => document.querySelector( `[data-setting="${ window.CSS && window.CSS.escape ? window.CSS.escape( name ) : name }"]` );

/**
 * Mark a row; returns the function that takes the mark off again.
 *
 * @param {HTMLElement} row Row.
 *
 * @return {Function} Cleanup.
 */
const mark = ( row ) => {
    const before = Object.keys( MARK ).map( ( key ) => [ key, row.style[ key ] ] );

    Object.assign( row.style, MARK );

    return () => before.forEach( ( [ key, value ] ) => {
        row.style[ key ] = value;
    } );
};

/**
 * @param {string}   name       Setting name.
 * @param {Function} [onDone]   Called once the mark is off, or the row never showed.
 * @param {number}   [attempts] How many times to look for the row, 100 ms apart.
 */
export default function focusSetting( name, onDone = () => {}, attempts = 40 ) {
    if ( ! name ) {
        return;
    }

    let row = findRow( name );

    if ( ! row ) {
        if ( attempts > 0 ) {
            window.setTimeout( () => focusSetting( name, onDone, attempts - 1 ), 100 );
        } else {
            onDone();
        }

        return;
    }

    const reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
    let unmark = mark( row );

    row.scrollIntoView( { behavior: reduced ? 'auto' : 'smooth', block: 'center' } );

    // A section that re-renders once its data is in replaces the row: mark the new one.
    const follow = window.setInterval( () => {
        const current = findRow( name );

        if ( current && current !== row ) {
            unmark();
            row = current;
            unmark = mark( row );
        }
    }, 100 );

    window.setTimeout( () => {
        window.clearInterval( follow );
        unmark();
        onDone();
    }, DURATION );
}
