import { allowedChoices, ends, isFilterKey, move, range, toEntry, withChoices } from './filterSettings';

describe( 'filter settings', () => {
    const choices = [ { value: 'red', label: 'Red' }, { value: 'blue', label: 'Blue' } ];

    test( 'every option is the key alone, fewer are kept in the order of the form', () => {
        expect( withChoices( 'team', [ 'blue', 'red' ], choices ) ).toBe( 'team' );
        expect( withChoices( 'team', [ 'blue', 'gone' ], choices ) ).toEqual( { field: 'team', choices: [ 'blue' ] } );
        expect( withChoices( 'team', [], choices ) ).toEqual( { field: 'team', choices: [] } );
        expect( allowedChoices( toEntry( 'team' ), choices ) ).toEqual( choices );
        expect( allowedChoices( { field: 'team', choices: [ 'blue' ] }, choices ) ).toEqual( [ choices[ 1 ] ] );
    } );

    test( 'the order changes by moving one item', () => {
        expect( move( [ 'a', 'b', 'c' ], 2, 0 ) ).toEqual( [ 'c', 'a', 'b' ] );
        expect( move( [ 'a', 'b' ], 0, -1 ) ).toEqual( [ 'a', 'b' ] );
    } );

    test( 'internal and secret keys are no filters', () => {
        [ '', '_x', 'a b', 'wp_capabilities', 'session_tokens', 'my_password', 'pass', 'last_ip', 'user_email' ].forEach( ( key ) => expect( isFilterKey( key ) ).toBe( false ) );
        [ 'crm_score', 'compass', 'zip', 'member-level' ].forEach( ( key ) => expect( isFilterKey( key ) ).toBe( true ) );
    } );

    test( 'ranges', () => {
        expect( ends( '5', '-' ) ).toEqual( [ '5', '' ] );
        expect( ends( '2026-01-01:2026-02-01', ':' ) ).toEqual( [ '2026-01-01', '2026-02-01' ] );
        expect( range( '', '9', '-' ) ).toBe( '-9' );
        expect( range( '', '', '-' ) ).toBe( '' );
    } );
} );
