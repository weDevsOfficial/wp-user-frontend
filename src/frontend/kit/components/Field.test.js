import { LIMIT_ERROR, describedBy, isReadOnly, markInvalid } from './Field';

describe( 'isReadOnly', () => {
    test( 'a value classic reads as set (! empty) makes the field read-only', () => {
        // The React builder stores true; older forms "yes" or [ "yes" ].
        [ true, 'yes', 1, '1', [ 'yes' ] ].forEach( ( value ) => {
            expect( isReadOnly( { read_only: value } ) ).toBe( true );
        } );
    } );

    test( 'an empty value or an explicit "no" keeps the field editable', () => {
        [ undefined, null, false, '', 0, '0', 'no', [] ].forEach( ( value ) => {
            expect( isReadOnly( { read_only: value } ) ).toBe( false );
        } );
    } );
} );

describe( 'describedBy', () => {
    test( 'points at the error message only while one is shown', () => {
        expect( describedBy( 'title_5', 'Required' ) ).toBe( 'title_5-error' );
        expect( describedBy( 'title_5', '' ) ).toBeUndefined();
        expect( describedBy( 'title_5', LIMIT_ERROR ) ).toBeUndefined();
        expect( describedBy( '', 'Required' ) ).toBeUndefined();
    } );
} );

describe( 'markInvalid', () => {
    const element = ( attrs = {} ) => ( {
        attrs: { ...attrs },
        getAttribute( name ) {
            return name in this.attrs ? this.attrs[ name ] : null;
        },
        setAttribute( name, value ) {
            this.attrs[ name ] = value;
        },
        removeAttribute( name ) {
            delete this.attrs[ name ];
        },
        hasAttribute( name ) {
            return name in this.attrs;
        },
    } );
    const rowWith = ( control, extras = [], attrs = {} ) => {
        const row = element( attrs );
        row.ownerDocument = { getElementById: ( id ) => ( control && 'title_5' === id ? control : null ) };
        row.contains = ( el ) => el === control || extras.includes( el );
        row.querySelectorAll = ( selector ) => ( selector.includes( 'upload-trigger' ) ? [] : extras );

        return row;
    };

    test( 'flags the labelled control, keeps its help id and adds the message id', () => {
        const input = element( { 'aria-describedby': 'help_5' } );
        markInvalid( rowWith( input ), 'title_5', true, 'title_5-error' );
        expect( input.attrs ).toEqual( { 'aria-invalid': 'true', 'aria-describedby': 'help_5 title_5-error', 'data-wpuf-invalid': 'title_5-error' } );

        markInvalid( rowWith( input ), 'title_5', false, undefined );
        expect( input.attrs ).toEqual( { 'aria-describedby': 'help_5' } );
    } );

    test( 'leaves alone what a field set itself', () => {
        const part = element( { 'aria-invalid': 'true', 'aria-describedby': 'addr_5_city-error' } );
        markInvalid( rowWith( null, [ part ] ), 'addr_5', false, undefined );
        expect( part.attrs ).toEqual( { 'aria-invalid': 'true', 'aria-describedby': 'addr_5_city-error' } );
    } );

    test( 'a row without a control under the id flags every control in it (term checklist)', () => {
        const boxes = [ element(), element() ];
        markInvalid( rowWith( null, boxes ), 'category_5', true, 'category_5-error' );
        boxes.forEach( ( box ) => expect( box.attrs[ 'aria-invalid' ] ).toBe( 'true' ) );
    } );

    test( 'a group row (radios) is flagged itself', () => {
        const row = rowWith( element(), [], { role: 'radiogroup' } );
        markInvalid( row, 'title_5', true, 'title_5-error' );
        expect( row.attrs[ 'aria-invalid' ] ).toBe( 'true' );
        expect( row.attrs[ 'aria-describedby' ] ).toBe( 'title_5-error' );
    } );
} );
