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

        // The profile view stays with the error (its URL is the profile; Back is beside it).
        expect( registry.select( store ).getSlice( 'a' ) ).toMatchObject( { profile: { id: 5, partial: true }, profileLoading: false, error: 'This profile is not available.' } );
    } );

    it( 'drops a profile answer that arrives after Back', async () => {
        const registry = setup();
        let resolve;

        api.getDirectoryMember.mockImplementationOnce( () => new Promise( ( done ) => ( resolve = done ) ) );

        const opening = registry.dispatch( store ).openProfile( 'a', { id: 5 } );
        registry.dispatch( store ).closeProfile( 'a' );
        resolve( { id: 5, name: 'Jo' } );
        await opening;

        expect( registry.select( store ).getSlice( 'a' ).profile ).toBeNull();
    } );

    it( 'keeps profile B when profile A answers last', async () => {
        const registry = setup();
        let resolveA;

        api.getDirectoryMember
            .mockImplementationOnce( () => new Promise( ( done ) => ( resolveA = done ) ) )
            .mockResolvedValueOnce( { id: 6, name: 'B' } );

        const a = registry.dispatch( store ).openProfile( 'a', { id: 5 } );
        await registry.dispatch( store ).openProfile( 'a', { id: 6 } );
        resolveA( { id: 5, name: 'A' } );
        await a;

        expect( registry.select( store ).getSlice( 'a' ).profile ).toMatchObject( { id: 6, name: 'B' } );
    } );

    it( "never writes profile A's tab page into profile B", async () => {
        const registry = setup();
        let resolveTab;

        api.getDirectoryMember.mockResolvedValueOnce( { id: 5, name: 'A' } ).mockResolvedValueOnce( { id: 6, name: 'B' } );
        api.getDirectoryTab.mockImplementationOnce( () => new Promise( ( done ) => ( resolveTab = done ) ) );

        await registry.dispatch( store ).openProfile( 'a', { id: 5 } );
        const tab = registry.dispatch( store ).loadTab( 'a', 'posts', 1 );
        await registry.dispatch( store ).openProfile( 'a', { id: 6 } );
        resolveTab( { items: [ { id: 99 } ], total: 1, pages: 1, page: 1 } );
        await tab;

        expect( registry.select( store ).getSlice( 'a' ).tabs.posts ).toBeUndefined();
    } );
} );
