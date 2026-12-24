import { fileKind } from './fileKinds';

describe( 'fileKind', () => {
    it( 'reads the mime type first, then the extension', () => {
        expect( fileKind( { mime: 'image/jpeg' } ) ).toBe( 'image' );
        expect( fileKind( { mime: 'application/pdf' } ) ).toBe( 'pdf' );
        expect( fileKind( { ext: 'MP4' } ) ).toBe( 'video' );
        expect( fileKind( { mime: '', ext: 'mp3' } ) ).toBe( 'audio' );
        expect( fileKind( { ext: 'csv' } ) ).toBe( 'text' );
    } );

    it( 'falls back to other', () => {
        expect( fileKind( { mime: 'application/zip', ext: 'zip' } ) ).toBe( 'other' );
        expect( fileKind() ).toBe( 'other' );
    } );
} );
