import { mediaPicks } from './Upload';

const image = ( id, extra = {} ) => ( { id, type: 'image', url: `https://example.test/${ id }.jpg`, title: `img ${ id }`, filesizeInBytes: 1000, ...extra } );

describe( 'mediaPicks', () => {
    it( 'adds picked images as rows that are not deleted on remove', () => {
        const { items, skipped } = mediaPicks( [ image( 5, { sizes: { thumbnail: { url: 'thumb.jpg' } } } ) ], { have: [], room: 2, maxSize: 2048 } );

        expect( skipped ).toBe( '' );
        expect( items ).toEqual( [ { id: '5', url: 'https://example.test/5.jpg', thumb: 'thumb.jpg', title: 'img 5', stored: false, picked: true } ] );
    } );

    it( 'skips non-images and ids already in the field', () => {
        const { items } = mediaPicks( [ image( 1 ), { id: 2, type: 'application' }, image( 3 ), image( 3 ) ], { have: [ '1' ], room: 5, maxSize: 2048 } );

        expect( items.map( ( item ) => item.id ) ).toEqual( [ '3' ] );
    } );

    it( 'keeps the size limit', () => {
        const { items, skipped } = mediaPicks( [ image( 1, { filesizeInBytes: 4096 } ), image( 2 ) ], { have: [], room: 5, maxSize: 2048 } );

        expect( items.map( ( item ) => item.id ) ).toEqual( [ '2' ] );
        expect( skipped ).toBe( 'size' );
    } );

    it( 'keeps the file count', () => {
        const { items, skipped } = mediaPicks( [ image( 1 ), image( 2 ), image( 3 ) ], { have: [ '9' ], room: 2, maxSize: 2048 } );

        expect( items.map( ( item ) => item.id ) ).toEqual( [ '1', '2' ] );
        expect( skipped ).toBe( 'count' );
    } );
} );
