/**
 * The page title follows the list and the profile of the first directory on the page.
 */
import { NO_TITLE, syncPageTitle } from './pageTitle';

const page = () => {
    const first = {};
    const classes = new Set();
    const doc = {
        querySelector: () => first,
        body: { classList: { toggle: ( name, on ) => ( on ? classes.add( name ) : classes.delete( name ) ) } },
    };

    return { first, classes, doc };
};

describe( 'syncPageTitle', () => {
    it( 'hides and shows the title as a profile opens and closes', () => {
        const { first, classes, doc } = page();
        const show = { list: true, profile: false };

        syncPageTitle( show, true, first, doc );
        expect( classes.has( NO_TITLE ) ).toBe( true );

        syncPageTitle( show, false, first, doc );
        expect( classes.has( NO_TITLE ) ).toBe( false );
    } );

    it( 'leaves the page alone for a second directory and for boot data without the setting', () => {
        const { first, classes, doc } = page();

        syncPageTitle( { list: false, profile: false }, false, {}, doc );
        syncPageTitle( undefined, false, first, doc );
        expect( classes.size ).toBe( 0 );
    } );
} );
