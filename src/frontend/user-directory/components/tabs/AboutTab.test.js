import { returnHere } from './AboutTab';

jest.mock( '@wpuf/frontend-kit', () => ( { icons: new Proxy( {}, { get: () => () => null } ) } ) );

describe( 'returnHere', () => {
    beforeEach( () => {
        global.window = { location: { href: 'https://example.test/members/stephen/?tab=about' } };
    } );

    afterEach( () => {
        delete global.window;
    } );

    it( 'sends the log in link back to the profile on screen', () => {
        const link = { href: 'https://example.test/wp-login.php' };

        returnHere( { target: { closest: ( selector ) => ( 'a.wpuf-ud-login-link' === selector ? link : null ) } } );

        expect( new URL( link.href ).searchParams.get( 'redirect_to' ) ).toBe( 'https://example.test/members/stephen/?tab=about' );
    } );

    it( 'leaves other links alone', () => {
        expect( () => returnHere( { target: { closest: () => null } } ) ).not.toThrow();
    } );
} );
