import { validateFields } from './actions';

jest.mock( '@wordpress/i18n', () => ( {
    __: ( text ) => text,
    sprintf: ( format, ...args ) => format.replace( '%s', args[ 0 ] ),
} ) );
jest.mock( '@wordpress/hooks', () => ( { applyFilters: ( name, value ) => value, doAction: () => {} } ) );

const run = ( item, fields, mode ) => {
    const errors = {};
    validateFields( mode )( {
        select: { getItem: () => item, getFields: () => fields, hasError: () => Object.keys( errors ).length > 0 },
        dispatch: { resetErrors: () => {}, setError: ( id, message ) => ( errors[ id ] = message ) },
    } );

    return errors;
};

describe( 'plan editor required fields', () => {
    const name = { id: 'plan-name', db_type: 'post', db_key: 'post_title', is_required: true, label: 'Plan name' };

    it( 'treats a name of spaces as empty, with a translatable message', () => {
        expect( run( { post_title: '   ', meta_value: {} }, [ name ] )[ 'plan-name' ] ).toBe( 'Plan name is required' );
        expect( run( { post_title: 'Gold', meta_value: {} }, [ name ] )[ 'plan-name' ] ).toBeUndefined();
    } );

    it( 'quick edit refuses a name of spaces too', () => {
        expect( run( { post_title: '  ', meta_value: {} }, [], 'quickEdit' ).planName ).toBe( 'This field is required' );
    } );
} );
