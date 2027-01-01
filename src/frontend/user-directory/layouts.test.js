import { layoutClasses, layoutOf, photoShare, tileFields } from './layouts';

describe( 'user directory layouts', () => {
    it( 'keeps free layout-3 emerald and Pro\'s purple', () => {
        expect( layoutOf( 'layout-3', false ).tone ).toBe( 'emerald' );
        expect( layoutOf( 'layout-3', true ).tone ).toBe( 'purple' );
    } );

    it( 'falls back to layout-3 and builds the classes', () => {
        expect( layoutClasses( layoutOf( 'nope', false ) ) ).toBe( 'wpuf-ud--card wpuf-ud--cols-3 wpuf-ud--tone-emerald wpuf-ud--avatar-round' );
    } );

    it( 'makes a photo that fills its card lower with every smaller image size', () => {
        const shares = [ 32, 48, 80, 128, 160, 192, 256 ].map( photoShare );

        expect( shares ).toEqual( [ ...new Set( shares ) ].sort() );
        expect( shares[ 0 ] ).toBeGreaterThanOrEqual( 0.6 );
        expect( photoShare( 256 ) ).toBe( 1 );
        expect( photoShare( 512 ) ).toBe( 1 );
    } );

    it( 'gives each ticked field its place by order, and an empty one does not move the next', () => {
        const fields = [ 'description', 'job', 'team', 'office' ].map( ( key ) => ( { key: 'meta:' + key, label: key } ) );

        expect( tileFields( fields, { 'meta:description': 'Hi', 'meta:job': '', 'meta:team': 'Design', 'meta:office': 'Rome' } ) ).toEqual( {
            title: '',
            label: 'Design',
            text: 'Hi',
            facts: [ { key: 'meta:office', label: 'office', value: 'Rome' } ],
        } );
        // PHP sends an empty map as a list.
        expect( tileFields( [], [] ) ).toEqual( { title: '', label: '', text: '', facts: [] } );
    } );
} );
