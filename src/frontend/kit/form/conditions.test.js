import { visibleNames, submitAllowed } from './conditions';

const cond = ( name, operator, option = '' ) => ( { condition_status: 'yes', cond_logic: 'all', cond_field: [ name ], cond_operator: [ operator ], cond_option: [ option ] } );

/**
 * Rules on deleted fields (wpuf-pro#1839) and Step Start conditions (wpuf-pro#1811).
 */
describe( 'conditional logic', () => {
    test( 'a rule on a field deleted from the form is not met, either way', () => {
        const fields = [ { name: 'a', template: 'text_field', wpuf_cond: cond( 'gone', '!=', 'x' ) } ];

        expect( visibleNames( fields, {}, [ 'a' ] ).has( 'a' ) ).toBe( false );
        // Without the saved list (older schema) the rule keeps its old result.
        expect( visibleNames( fields, {} ).has( 'a' ) ).toBe( true );
        expect( submitAllowed( { submit_button_cond: cond( 'gone', '!=', 'x' ) }, {}, [ 'a' ] ) ).toBe( false );
    } );

    test( 'a step whose condition fails hides its fields up to the next step', () => {
        const fields = [
            { name: 'pick', template: 'radio_field' },
            { id: 2, template: 'step_start', name: 'step_one', wpuf_cond: cond( 'pick', '=', 'yes' ) },
            { name: 'inside', template: 'text_field' },
            { id: 4, template: 'step_start', name: 'step_two' },
            { name: 'after', template: 'text_field' },
        ];
        const saved = [ 'pick', 'step_one', 'inside', 'step_two', 'after' ];

        const hidden = visibleNames( fields, { pick: 'no' }, saved );
        expect( [ hidden.has( 'step_one' ), hidden.has( 'inside' ), hidden.has( 'after' ) ] ).toEqual( [ false, false, true ] );

        const shown = visibleNames( fields, { pick: 'yes' }, saved );
        expect( [ shown.has( 'step_one' ), shown.has( 'inside' ) ] ).toEqual( [ true, true ] );
    } );
} );
