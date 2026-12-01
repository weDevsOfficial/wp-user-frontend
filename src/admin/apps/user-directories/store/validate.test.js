import { aboutErrors } from './validate';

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

        expect( Object.keys( errors ) ).toEqual( [ '1', '3', '5', '7' ] );
        expect( Object.keys( errors[ 1 ] ) ).toEqual( [ 'meta' ] );
        expect( Object.keys( errors[ 3 ] ) ).toEqual( [ 'label' ] );
        expect( Object.keys( errors[ 5 ] ) ).toEqual( [ 'pt' ] );
    } );

    it( 'accepts no items', () => {
        expect( aboutErrors( undefined ) ).toEqual( {} );
        expect( aboutErrors( [] ) ).toEqual( {} );
    } );
} );
