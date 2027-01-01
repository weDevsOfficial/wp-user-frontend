/**
 * Whether the admin app waits for something: a screen on its way or an answer
 * of the server. The loading line along the top follows it (src/admin/app/top-line.js).
 *
 * @since WPUF_SINCE
 */
let waiting = 0;
const listeners = new Set();

const tell = () => listeners.forEach( ( listener ) => listener() );

/**
 * Call it when a wait starts, and what it returns when it is over.
 *
 * @return {Function} Ends the wait (once).
 */
export function startWaiting() {
    let over = false;

    waiting++;
    tell();

    return () => {
        if ( ! over ) {
            over = true;
            waiting--;
            tell();
        }
    };
}

export const isWaiting = () => waiting > 0;

export function onWaiting( listener ) {
    listeners.add( listener );

    return () => listeners.delete( listener );
}
