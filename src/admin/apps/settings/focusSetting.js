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
const MARK = { outline: '2px dotted transparent', outlineOffset: '4px', borderRadius: '6px', transition: 'outline-color 300ms ease, outline-offset 300ms ease' };
const COLOR = '#059669';
const FADE = 300;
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
 * Mark a row: the dotted outline fades in, and fades out again when the
 * returned function runs (no fade with reduced motion).
 *
 * @param {HTMLElement} row     Row.
 * @param {boolean}     reduced Reduced motion.
 *
 * @return {Function} Cleanup.
 */
const mark = ( row, reduced ) => {
    const before = Object.keys( MARK ).map( ( key ) => [ key, row.style[ key ] ] );
    const restore = () => before.forEach( ( [ key, value ] ) => {
        row.style[ key ] = value;
    } );

    Object.assign( row.style, MARK, reduced ? { transition: 'none' } : {} );
    // Next frame, so the change from transparent animates.
    window.requestAnimationFrame( () => {
        row.style.outlineColor = COLOR;
        row.style.outlineOffset = '6px';
    } );

    return () => {
        row.style.outlineColor = 'transparent';
        row.style.outlineOffset = '4px';
        window.setTimeout( restore, reduced ? 0 : FADE );
    };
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
    let unmark = mark( row, reduced );

    row.scrollIntoView( { behavior: reduced ? 'auto' : 'smooth', block: 'center' } );

    // A section that re-renders once its data is in replaces the row: mark the new one.
    const follow = window.setInterval( () => {
        const current = findRow( name );

        if ( current && current !== row ) {
            unmark();
            row = current;
            unmark = mark( row, reduced );
        }
    }, 100 );

    window.setTimeout( () => {
        window.clearInterval( follow );
        unmark();
        onDone();
    }, DURATION );
}
