/**
 * The thin line along the top of the app: it runs from the change of a screen
 * until all the screen asked for is there, not for what is done on it later.
 * The server prints the element and its styles (App\AppPage::render()), so it
 * runs before any script has loaded; this goes on from there.
 *
 * @since WPUF_SINCE
 */
import { isWaiting, onWaiting } from '@wpuf/api';

// What is there sooner needs no line, and one request after the other is one wait.
const PATIENCE = 120;

let opening = true;
let timer = null;

const update = () => {
    window.clearTimeout( timer );
    timer = window.setTimeout( () => {
        const line = document.getElementById( 'wpuf-top-line' );

        if ( ! line ) {
            return;
        }

        if ( ! isWaiting() ) {
            opening = false;

            if ( 'busy' === line.dataset.state ) {
                line.dataset.state = 'done';
            }
        } else if ( opening ) {
            line.dataset.state = 'busy';
        }
    }, PATIENCE );
};

onWaiting( update );

/** A screen is about to open. */
export default function opens() {
    opening = true;
    update();
}
