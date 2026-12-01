import { api } from '@wpuf/frontend-kit';
import { createRegistry } from '@wordpress/data';

import { store } from './store';

const setup = () => {
    const registry = createRegistry();

    registry.register( store );
    registry.dispatch( store ).init( 'a', { id: 9, query: { page: 1 }, members: { items: [], total: 0, pages: 0, page: 1 }, profile: null, tab: '' } );

    return registry;
};

describe( 'wpuf/user-directory store', () => {
    beforeEach( () => jest.resetAllMocks() );

    it( 'keeps only the newest list answer', async () => {
        const registry = setup();
        let resolveOld;

        api.getDirectoryMembers
            .mockImplementationOnce( () => new Promise( ( resolve ) => ( resolveOld = resolve ) ) )
            .mockResolvedValueOnce( { items: [ { id: 2 } ], total: 1, pages: 1, page: 1 } );

        const old = registry.dispatch( store ).loadMembers( 'a', { search: 'o' } );
        await registry.dispatch( store ).loadMembers( 'a', { search: 'ne' } );
        resolveOld( { items: [ { id: 1 } ], total: 1, pages: 1, page: 1 } );
        await old;

        const slice = registry.select( store ).getSlice( 'a' );

        expect( slice.members.items ).toEqual( [ { id: 2 } ] );
        expect( slice.query.search ).toBe( 'ne' );
        expect( api.getDirectoryMembers ).toHaveBeenLastCalledWith( 9, { search: 'ne' } );
    } );

    it( 'shows the card at once, then the full profile, and loads tabs for it', async () => {
        const registry = setup();

        api.getDirectoryMember.mockResolvedValue( { id: 5, name: 'Jo', tabs: [ { key: 'posts', label: 'Posts' } ] } );
        api.getDirectoryTab.mockResolvedValue( { items: [], total: 0, pages: 0, page: 1 } );

        const opening = registry.dispatch( store ).openProfile( 'a', { id: 5, name: 'Jo' } );

        expect( registry.select( store ).getSlice( 'a' ).profile.partial ).toBe( true );
        await opening;
        expect( registry.select( store ).getSlice( 'a' ).profile.partial ).toBeUndefined();

        await registry.dispatch( store ).loadTab( 'a', 'posts', 2 );

        expect( api.getDirectoryTab ).toHaveBeenCalledWith( 9, 5, 'posts', 2 );
        expect( registry.select( store ).getSlice( 'a' ).tabs.posts.page ).toBe( 2 );
    } );

    it( 'keeps the error when a profile cannot load', async () => {
        const registry = setup();

        api.getDirectoryMember.mockRejectedValue( new Error( 'This profile is not available.' ) );
        await registry.dispatch( store ).openProfile( 'a', { id: 5 } );

        expect( registry.select( store ).getSlice( 'a' ) ).toMatchObject( { profile: null, error: 'This profile is not available.' } );
    } );
} );
