import { dispatch, select } from '@wordpress/data';
import { request } from '@wpuf/api';

import { STORE_NAME } from './index';

const page = ( items ) => ( { items, total: items.length, total_pages: 1, counts: { all: items.length, publish: items.length, trash: 0 }, can_create: true } );

describe( 'wpuf/user-directories', () => {
    beforeEach( () => request.mockReset() );

    test( 'loads a page of directories', async () => {
        request.mockResolvedValueOnce( page( [ { id: 1, title: 'Team', status: 'publish' } ] ) );

        await dispatch( STORE_NAME ).fetchDirectories( { status: 'all', page: 1, per_page: 10 } );

        expect( request.mock.calls[ 0 ][ 0 ] ).toBe( '/wpuf/v1/admin/user-directories?status=all&page=1&per_page=10' );
        expect( select( STORE_NAME ).getList().items ).toHaveLength( 1 );
        expect( select( STORE_NAME ).isLoading() ).toBe( false );
    } );

    test( 'drops an older answer', async () => {
        let slow;

        request
            .mockImplementationOnce( () => new Promise( ( resolve ) => ( slow = resolve ) ) )
            .mockResolvedValueOnce( page( [ { id: 2, title: 'New' } ] ) );

        const first = dispatch( STORE_NAME ).fetchDirectories( { search: 'o' } );
        await dispatch( STORE_NAME ).fetchDirectories( { search: 'ne' } );

        slow( page( [ { id: 3, title: 'Old' } ] ) );
        await first;

        expect( select( STORE_NAME ).getList().items[ 0 ].id ).toBe( 2 );
    } );

    test( 'trash removes the row at once; duplicate keeps the list', async () => {
        request.mockResolvedValueOnce( page( [ { id: 2 }, { id: 4 } ] ) );
        await dispatch( STORE_NAME ).fetchDirectories( {} );

        request.mockResolvedValueOnce( { id: 2, status: 'trash' } );
        await dispatch( STORE_NAME ).runAction( 2, 'trash' );

        expect( request.mock.calls[ 1 ][ 0 ] ).toBe( '/wpuf/v1/admin/user-directories/2/trash' );
        expect( request.mock.calls[ 1 ][ 1 ].method ).toBe( 'POST' );
        expect( select( STORE_NAME ).getList().items.map( ( row ) => row.id ) ).toEqual( [ 4 ] );

        request.mockResolvedValueOnce( { id: 9 } );
        await dispatch( STORE_NAME ).runAction( 4, 'duplicate' );
        expect( select( STORE_NAME ).getList().items.map( ( row ) => row.id ) ).toEqual( [ 4 ] );

        request.mockResolvedValueOnce( { deleted: true } );
        await dispatch( STORE_NAME ).runAction( 4, 'delete' );
        expect( request.mock.calls[ 3 ][ 1 ].method ).toBe( 'DELETE' );
    } );

    test( 'saves to the collection (new) or the item (existing)', async () => {
        request.mockResolvedValue( { id: 5 } );

        await dispatch( STORE_NAME ).saveDirectory( 0, 'A', { roles: [ 'all' ] } );
        await dispatch( STORE_NAME ).saveDirectory( 5, 'A', {} );

        expect( request.mock.calls[ 0 ][ 0 ] ).toBe( '/wpuf/v1/admin/user-directories' );
        expect( request.mock.calls[ 1 ][ 0 ] ).toBe( '/wpuf/v1/admin/user-directories/5' );
        expect( request.mock.calls[ 0 ][ 1 ].data ).toEqual( { title: 'A', settings: { roles: [ 'all' ] } } );
    } );

    test( 'a failure keeps the error; a cancelled load is no error', async () => {
        request.mockRejectedValueOnce( new Error( 'offline' ) );
        expect( await dispatch( STORE_NAME ).fetchDirectories( {} ) ).toBeNull();
        expect( select( STORE_NAME ).getError().message ).toBe( 'offline' );

        const controller = new AbortController();

        controller.abort();
        request.mockRejectedValueOnce( new Error( 'aborted' ) );
        await dispatch( STORE_NAME ).fetchDirectories( {}, controller.signal );
        expect( select( STORE_NAME ).getError() ).toBeNull();
    } );
} );
