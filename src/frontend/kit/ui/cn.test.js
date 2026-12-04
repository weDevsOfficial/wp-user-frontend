import cn from './cn';

describe( 'cn', () => {
    it( 'joins truthy strings and numbers', () => {
        expect( cn( 'a', false, null, undefined, '', 'b', 0, 1 ) ).toBe( 'a b 1' );
    } );

    it( 'flattens arrays and reads objects by their truthy keys', () => {
        expect( cn( [ 'a', [ 'b', false ] ], { c: true, d: false, e: 1 } ) ).toBe( 'a b c e' );
    } );

    it( 'returns an empty string for nothing', () => {
        expect( cn() ).toBe( '' );
        expect( cn( false, [], {} ) ).toBe( '' );
    } );
} );
