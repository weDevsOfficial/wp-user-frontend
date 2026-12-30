/**
 * @jest-environment jsdom
 */
import { hiddenInputs } from './formData';

describe( 'hiddenInputs', () => {
    const field = ( name, more = {} ) => ( { template: 'custom_hidden_field', name, meta_value: 'set', ...more } );
    const form = document.createElement( 'form' );

    form.innerHTML = '<input type="hidden" name="old" value="from the page"><input type="hidden" name="off" value=""><input type="hidden" name="fixed" value="changed"><input type="hidden" name="other" value="x">';

    test( 'a field the page may fill posts what the page holds, also nothing', () => {
        expect( hiddenInputs( [ field( 'old' ), field( 'off', { fixed_value: false } ) ], form ) ).toEqual( { old: 'from the page', off: '' } );
    } );

    test( 'a fixed value, another field and a field that is not on the page are left to the payload', () => {
        [ true, 'yes', 'on', 'true', 1, '1' ].forEach( ( fixed ) => {
            expect( hiddenInputs( [ field( 'fixed', { fixed_value: fixed } ) ], form ) ).toEqual( {} );
        } );

        expect( hiddenInputs( [ { template: 'text_field', name: 'other' }, field( 'gone' ), field( '' ) ], form ) ).toEqual( {} );
        expect( hiddenInputs( [ field( 'old' ) ], null ) ).toEqual( {} );
    } );
} );
