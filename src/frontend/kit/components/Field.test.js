import { LIMIT_ERROR, describedBy, isReadOnly } from './Field';

describe( 'isReadOnly', () => {
    test( 'a value classic reads as set (! empty) makes the field read-only', () => {
        // The React builder stores true; older forms "yes" or [ "yes" ].
        [ true, 'yes', 1, '1', [ 'yes' ] ].forEach( ( value ) => {
            expect( isReadOnly( { read_only: value } ) ).toBe( true );
        } );
    } );

    test( 'an empty value or an explicit "no" keeps the field editable', () => {
        [ undefined, null, false, '', 0, '0', 'no', [] ].forEach( ( value ) => {
            expect( isReadOnly( { read_only: value } ) ).toBe( false );
        } );
    } );
} );

describe( 'describedBy', () => {
    test( 'points at the error message only while one is shown', () => {
        expect( describedBy( 'title_5', 'Required' ) ).toBe( 'title_5-error' );
        expect( describedBy( 'title_5', '' ) ).toBeUndefined();
        expect( describedBy( 'title_5', LIMIT_ERROR ) ).toBeUndefined();
        expect( describedBy( '', 'Required' ) ).toBeUndefined();
    } );
} );
