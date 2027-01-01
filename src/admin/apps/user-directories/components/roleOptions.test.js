import roleOptions from './roleOptions';

const site = [ { value: 'all', label: 'All' }, { value: 'editor', label: 'Editor' } ];

test( 'a chosen role the site does not have stays in the choices', () => {
    expect( roleOptions( site, [ 'editor', 'shop_guide' ] ) ).toEqual( [ ...site, { value: 'shop_guide', label: 'shop_guide (missing role)' } ] );
} );

test( 'the choices are as they are without one', () => {
    expect( roleOptions( site, [ 'all' ] ) ).toEqual( site );
    expect( roleOptions( site, undefined ) ).toEqual( site );
} );
