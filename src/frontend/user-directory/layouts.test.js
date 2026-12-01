import { LAYOUTS, layoutClasses, layoutOf } from './layouts';

describe( 'user directory layouts', () => {
    it( 'covers develop\'s ten layouts', () => {
        expect( Object.keys( LAYOUTS ) ).toHaveLength( 10 );
        expect( layoutOf( 'layout-1', true ).kind ).toBe( 'table' );
        expect( layoutOf( 'layout-10', true ).buttonSide ).toBe( true );
    } );

    it( 'keeps free layout-3 emerald and Pro\'s purple', () => {
        expect( layoutOf( 'layout-3', false ).tone ).toBe( 'emerald' );
        expect( layoutOf( 'layout-3', true ).tone ).toBe( 'purple' );
    } );

    it( 'falls back to layout-3 and builds the classes', () => {
        expect( layoutClasses( layoutOf( 'nope', false ) ) ).toBe( 'wpuf-ud--card wpuf-ud--cols-3 wpuf-ud--tone-emerald wpuf-ud--avatar-round' );
    } );
} );
