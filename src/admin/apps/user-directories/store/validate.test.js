import { aboutErrors, pageWidthError } from './validate';

describe( 'aboutErrors', () => {
    it( 'flags only the items missing what their type needs', () => {
        const errors = aboutErrors( [
            { id: 1, type: 'meta_field', meta_key: '' },
            { id: 2, type: 'meta_field', meta_key: 'first_name' },
            { id: 3, type: 'section', label: '  ' },
            { id: 4, type: 'section', label: 'Contact' },
            { id: 5, type: 'post_type', post_type: '' },
            { id: 6, type: 'comment', post_type: 'post' },
            { id: 7, type: 'image_file' },
        ] );

        expect( Object.keys( errors ) ).toEqual( [ '1', '2', '3', '5', '6', '7' ] );
        expect( Object.keys( errors[ 1 ] ) ).toEqual( [ 'meta', 'label' ] );
        expect( Object.keys( errors[ 2 ] ) ).toEqual( [ 'label' ] );
        expect( Object.keys( errors[ 3 ] ) ).toEqual( [ 'label' ] );
        expect( Object.keys( errors[ 5 ] ) ).toEqual( [ 'pt', 'label' ] );
    } );

    it( 'needs a label and a meta key on new or edited items only', () => {
        const saved = [
            { id: 1, type: 'meta_field', meta_key: '', label: '' },
            { id: 2, type: 'image_file', meta_key: 'photo', label: 'Photo' },
        ];
        const errors = aboutErrors( [
            { id: 1, type: 'meta_field', meta_key: '', label: '' },
            { id: 2, type: 'image_file', meta_key: '', label: ' ' },
            { id: 3, type: 'meta_field', meta_key: 'city', label: 'City' },
        ], saved );

        expect( Object.keys( errors ) ).toEqual( [ '2' ] );
        expect( Object.keys( errors[ 2 ] ) ).toEqual( [ 'meta', 'label' ] );
    } );

    it( 'accepts no items', () => {
        expect( aboutErrors( undefined ) ).toEqual( {} );
        expect( aboutErrors( [] ) ).toEqual( {} );
    } );
} );

describe( 'pageWidthError', () => {
    it( 'asks for a whole number within the limits, only for a width of your own', () => {
        [ '600', '1200', '2400' ].forEach( ( width ) => expect( pageWidthError( 'custom', width ) ).toBe( '' ) );
        [ '', '599', '2401', '900.5', 'abc' ].forEach( ( width ) => expect( pageWidthError( 'custom', width ) ).not.toBe( '' ) );
        expect( pageWidthError( 'full', '' ) ).toBe( '' );
        expect( pageWidthError( 'theme', '5' ) ).toBe( '' );
    } );
} );
