import reducer, { DEFAULT_STATE, generateFieldId, stripSessionIds, withInnerFieldIds } from './reducer';
import { metaKeyFollowsLabel } from '../utils/metaKeyFollowsLabel';
import {
    ADD_FIELD,
    REMOVE_FIELD,
    MOVE_FIELD,
    CLONE_FIELD,
    UPDATE_FIELD,
    ADD_COLUMN_FIELD,
    REMOVE_COLUMN_FIELD,
    CLONE_COLUMN_FIELD,
    ADD_REPEAT_FIELD,
    REMOVE_REPEAT_FIELD,
    MOVE_FIELD_TO,
    CLONE_REPEAT_FIELD,
    SET_CURRENT_PANEL,
    OPEN_FIELD_SETTINGS,
    TOGGLE_PANEL_SECTION,
    UPDATE_FORM_SETTING,
    UNDO,
    REDO,
} from './constants';

// Helper to create a basic field
function makeField( overrides = {} ) {
    return {
        id: generateFieldId(),
        template: 'text_field',
        name: 'test_field',
        label: 'Test Field',
        required: 'no',
        read_only: '',
        is_meta: 'yes',
        ...overrides,
    };
}

// Helper to create a column field
function makeColumnField( overrides = {} ) {
    return {
        id: generateFieldId(),
        template: 'column_field',
        input_type: 'column_field',
        name: 'column_field',
        inner_fields: {
            'column-1': [],
            'column-2': [],
            'column-3': [],
        },
        ...overrides,
    };
}

// Helper to create a repeat field
function makeRepeatField( overrides = {} ) {
    return {
        id: generateFieldId(),
        template: 'repeat_field',
        name: 'repeat_field',
        inner_fields: [],
        ...overrides,
    };
}

describe( 'reducer', () => {
    it( 'returns default state for unknown action', () => {
        const state = reducer( undefined, { type: 'UNKNOWN' } );
        expect( state ).toEqual( DEFAULT_STATE );
    } );

    // ------- Field CRUD -------

    describe( 'ADD_FIELD', () => {
        it( 'inserts field at specified index', () => {
            const existing = makeField( { id: 1, name: 'first' } );
            const newField = makeField( { id: 2, name: 'second' } );
            const initial = { ...DEFAULT_STATE, formFields: [ existing ] };

            const state = reducer( initial, {
                type: ADD_FIELD,
                field: newField,
                index: 0,
            } );

            expect( state.formFields ).toHaveLength( 2 );
            expect( state.formFields[ 0 ].id ).toBe( 2 );
            expect( state.formFields[ 1 ].id ).toBe( 1 );
            expect( state.isDirty ).toBe( true );
        } );

        it( 'initializes icon defaults on added field', () => {
            const field = makeField( { id: 10 } );
            delete field.show_icon;
            delete field.field_icon;
            delete field.icon_position;

            const state = reducer( DEFAULT_STATE, {
                type: ADD_FIELD,
                field,
                index: 0,
            } );

            expect( state.formFields[ 0 ].show_icon ).toBe( 'no' );
            expect( state.formFields[ 0 ].field_icon ).toBe( '' );
            expect( state.formFields[ 0 ].icon_position ).toBe( 'left_label' );
        } );
    } );

    describe( 'REMOVE_FIELD', () => {
        it( 'removes field at index and resets panel', () => {
            const fields = [ makeField( { id: 1 } ), makeField( { id: 2 } ) ];
            const initial = {
                ...DEFAULT_STATE,
                formFields: fields,
                currentPanel: 'field-options',
                editingFieldId: 1,
            };

            const state = reducer( initial, { type: REMOVE_FIELD, index: 0 } );

            expect( state.formFields ).toHaveLength( 1 );
            expect( state.formFields[ 0 ].id ).toBe( 2 );
            expect( state.currentPanel ).toBe( 'form-fields-v4-1' );
            expect( state.editingFieldId ).toBe( 0 );
            expect( state.isDirty ).toBe( true );
        } );
    } );

    describe( 'MOVE_FIELD', () => {
        it( 'reorders fields from fromIndex to toIndex', () => {
            const fields = [
                makeField( { id: 1 } ),
                makeField( { id: 2 } ),
                makeField( { id: 3 } ),
            ];
            const initial = { ...DEFAULT_STATE, formFields: fields };

            const state = reducer( initial, {
                type: MOVE_FIELD,
                fromIndex: 0,
                toIndex: 2,
            } );

            expect( state.formFields.map( ( f ) => f.id ) ).toEqual( [ 2, 3, 1 ] );
            expect( state.isDirty ).toBe( true );
        } );
    } );

    describe( 'CLONE_FIELD', () => {
        it( 'clones a field and inserts after original', () => {
            const field = makeField( { id: 100, name: 'my_field' } );
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: CLONE_FIELD,
                fieldId: 100,
                newId: 200,
            } );

            expect( state.formFields ).toHaveLength( 2 );
            expect( state.formFields[ 1 ].id ).toBe( 200 );
            expect( state.formFields[ 1 ].name ).toBe( 'my_field_copy' );
            expect( state.formFields[ 1 ].is_new ).toBe( true );
        } );

        it( 'clones column field with new inner field IDs', () => {
            const innerField = makeField( { id: 50, name: 'inner' } );
            const colField = makeColumnField( { id: 100 } );
            colField.inner_fields[ 'column-1' ] = [ innerField ];
            const initial = { ...DEFAULT_STATE, formFields: [ colField ] };

            const state = reducer( initial, {
                type: CLONE_FIELD,
                fieldId: 100,
                newId: 200,
            } );

            const cloned = state.formFields[ 1 ];
            expect( cloned.id ).toBe( 200 );
            expect( cloned.inner_fields[ 'column-1' ] ).toHaveLength( 1 );
            expect( cloned.inner_fields[ 'column-1' ][ 0 ].id ).not.toBe( 50 );
            expect( cloned.inner_fields[ 'column-1' ][ 0 ].name ).toBe( 'inner_copy' );
        } );
    } );

    describe( 'UPDATE_FIELD', () => {
        it( 'updates a top-level field property', () => {
            const field = makeField( { id: 1, label: 'Old' } );
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 1,
                fieldName: 'label',
                value: 'New',
            } );

            expect( state.formFields[ 0 ].label ).toBe( 'New' );
            expect( state.isDirty ).toBe( true );
        } );

        it( 'label edits rewrite the meta key of meta fields added in this session only', () => {
            const fresh = makeField( { id: 1, name: 'text', is_meta: 'yes', is_new: true } );
            const saved = makeField( { id: 2, name: 'text_2', is_meta: 'yes' } );
            delete saved.is_new;
            const plain = makeField( { id: 3, name: '', is_meta: 'no', is_new: true } );
            // A template field is stored with is_new but was not added in this session (#1802).
            const template = makeField( { id: 4, name: '_EventCost', is_meta: 'yes', is_new: true } );
            let state = { ...DEFAULT_STATE, formFields: [ fresh, saved, plain, template ] };

            metaKeyFollowsLabel.add( 1 );
            metaKeyFollowsLabel.add( 3 );

            for ( const fieldId of [ 1, 2, 3, 4 ] ) {
                state = reducer( state, { type: UPDATE_FIELD, fieldId, fieldName: 'label', value: 'Phone No.' } );
            }

            expect( state.formFields.map( ( f ) => f.name ) ).toEqual( [ 'phone_no_', 'text_2', '', '_EventCost' ] );
        } );

        it( 'a meta key typed by hand stops following the label (#1802)', () => {
            const fresh = makeField( { id: 5, name: 'text', is_meta: 'yes', is_new: true } );
            let state = { ...DEFAULT_STATE, formFields: [ fresh ] };

            metaKeyFollowsLabel.add( 5 );
            state = reducer( state, { type: UPDATE_FIELD, fieldId: 5, fieldName: 'name', value: 'My_Key' } );
            state = reducer( state, { type: UPDATE_FIELD, fieldId: 5, fieldName: 'label', value: 'Other' } );

            expect( state.formFields[ 0 ].name ).toBe( 'My_Key' );
        } );

        it( 'does not update name on existing fields (no is_new flag)', () => {
            const field = makeField( { id: 1, name: 'existing_meta' } );
            delete field.is_new;
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 1,
                fieldName: 'name',
                value: 'new_meta',
            } );

            expect( state.formFields[ 0 ].name ).toBe( 'existing_meta' );
        } );

        it( 'allows name update on new fields', () => {
            const field = makeField( { id: 1, name: 'old', is_new: true } );
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 1,
                fieldName: 'name',
                value: 'new_name',
            } );

            expect( state.formFields[ 0 ].name ).toBe( 'new_name' );
        } );

        it( 'updates field inside column inner_fields', () => {
            const innerField = makeField( { id: 50, label: 'Old' } );
            const colField = makeColumnField( { id: 100 } );
            colField.inner_fields[ 'column-1' ] = [ innerField ];
            const initial = { ...DEFAULT_STATE, formFields: [ colField ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 50,
                fieldName: 'label',
                value: 'Updated',
            } );

            expect( state.formFields[ 0 ].inner_fields[ 'column-1' ][ 0 ].label ).toBe( 'Updated' );
        } );

        it( 'updates field inside repeat inner_fields', () => {
            const innerField = makeField( { id: 50, label: 'Old' } );
            const repeatField = makeRepeatField( { id: 100 } );
            repeatField.inner_fields = [ innerField ];
            const initial = { ...DEFAULT_STATE, formFields: [ repeatField ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 50,
                fieldName: 'label',
                value: 'Updated',
            } );

            expect( state.formFields[ 0 ].inner_fields[ 0 ].label ).toBe( 'Updated' );
        } );
    } );

    // ------- Mutual Exclusivity -------

    describe( 'mutual exclusivity (read_only / required)', () => {
        it( 'setting read_only clears required', () => {
            const field = makeField( { id: 1, required: 'yes', read_only: '' } );
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 1,
                fieldName: 'read_only',
                value: true,
            } );

            expect( state.formFields[ 0 ].read_only ).toBe( true );
            expect( state.formFields[ 0 ].required ).toBe( 'no' );
        } );

        it( 'setting required clears read_only', () => {
            const field = makeField( { id: 1, required: 'no', read_only: true } );
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 1,
                fieldName: 'required',
                value: 'yes',
            } );

            expect( state.formFields[ 0 ].required ).toBe( 'yes' );
            expect( state.formFields[ 0 ].read_only ).toBe( '' );
        } );

        it( 'no-op when setting required=no with read_only=true', () => {
            const field = makeField( { id: 1, required: 'yes', read_only: true } );
            const initial = { ...DEFAULT_STATE, formFields: [ field ] };

            const state = reducer( initial, {
                type: UPDATE_FIELD,
                fieldId: 1,
                fieldName: 'required',
                value: 'no',
            } );

            // read_only should remain true since required is being set to 'no'
            expect( state.formFields[ 0 ].required ).toBe( 'no' );
            expect( state.formFields[ 0 ].read_only ).toBe( true );
        } );
    } );

    // ------- Column Field Actions -------

    describe( 'ADD_COLUMN_FIELD', () => {
        it( 'adds a field to a column', () => {
            const colField = makeColumnField( { id: 100 } );
            colField.inner_fields[ 'column-1' ] = [ makeField( { id: 1 } ) ];
            const initial = { ...DEFAULT_STATE, formFields: [ colField ] };
            const newInner = makeField( { id: 2 } );

            const state = reducer( initial, {
                type: ADD_COLUMN_FIELD,
                columnFieldId: 100,
                column: 'column-1',
                index: 1,
                field: newInner,
            } );

            expect( state.formFields[ 0 ].inner_fields[ 'column-1' ] ).toHaveLength( 2 );
            expect( state.formFields[ 0 ].inner_fields[ 'column-1' ][ 1 ].id ).toBe( 2 );
        } );
    } );

    describe( 'REMOVE_COLUMN_FIELD', () => {
        it( 'removes a field from a column', () => {
            const colField = makeColumnField( { id: 100 } );
            colField.inner_fields[ 'column-1' ] = [ makeField( { id: 1 } ), makeField( { id: 2 } ) ];
            const initial = { ...DEFAULT_STATE, formFields: [ colField ] };

            const state = reducer( initial, {
                type: REMOVE_COLUMN_FIELD,
                columnFieldId: 100,
                column: 'column-1',
                index: 0,
            } );

            expect( state.formFields[ 0 ].inner_fields[ 'column-1' ] ).toHaveLength( 1 );
            expect( state.formFields[ 0 ].inner_fields[ 'column-1' ][ 0 ].id ).toBe( 2 );
            expect( state.currentPanel ).toBe( 'form-fields-v4-1' );
        } );
    } );

    describe( 'CLONE_COLUMN_FIELD', () => {
        it( 'clones an inner field within a column', () => {
            const inner = makeField( { id: 50, name: 'inner_field' } );
            const colField = makeColumnField( { id: 100 } );
            colField.inner_fields[ 'column-1' ] = [ inner ];
            const initial = { ...DEFAULT_STATE, formFields: [ colField ] };

            const state = reducer( initial, {
                type: CLONE_COLUMN_FIELD,
                columnFieldId: 100,
                column: 'column-1',
                innerFieldId: 50,
                newId: 51,
            } );

            const col1 = state.formFields[ 0 ].inner_fields[ 'column-1' ];
            expect( col1 ).toHaveLength( 2 );
            expect( col1[ 1 ].id ).toBe( 51 );
            expect( col1[ 1 ].name ).toBe( 'inner_field_copy' );
            expect( col1[ 1 ].is_new ).toBe( true );
        } );
    } );

    // ------- Repeat Field Actions -------

    describe( 'ADD_REPEAT_FIELD', () => {
        it( 'adds field to repeat inner_fields array', () => {
            const repeatField = makeRepeatField( { id: 100 } );
            const initial = { ...DEFAULT_STATE, formFields: [ repeatField ] };
            const newInner = makeField( { id: 50 } );

            const state = reducer( initial, {
                type: ADD_REPEAT_FIELD,
                repeatFieldId: 100,
                index: 0,
                field: newInner,
            } );

            expect( Array.isArray( state.formFields[ 0 ].inner_fields ) ).toBe( true );
            expect( state.formFields[ 0 ].inner_fields ).toHaveLength( 1 );
            expect( state.formFields[ 0 ].inner_fields[ 0 ].id ).toBe( 50 );
        } );
    } );

    describe( 'REMOVE_REPEAT_FIELD', () => {
        it( 'removes field from repeat inner_fields', () => {
            const repeatField = makeRepeatField( { id: 100 } );
            repeatField.inner_fields = [ makeField( { id: 1 } ), makeField( { id: 2 } ) ];
            const initial = { ...DEFAULT_STATE, formFields: [ repeatField ] };

            const state = reducer( initial, {
                type: REMOVE_REPEAT_FIELD,
                repeatFieldId: 100,
                index: 0,
            } );

            expect( state.formFields[ 0 ].inner_fields ).toHaveLength( 1 );
            expect( state.formFields[ 0 ].inner_fields[ 0 ].id ).toBe( 2 );
            expect( state.currentPanel ).toBe( 'form-fields-v4-1' );
        } );
    } );

    describe( 'CLONE_REPEAT_FIELD', () => {
        it( 'clones an inner field in repeat', () => {
            const inner = makeField( { id: 50, name: 'rep_inner' } );
            const repeatField = makeRepeatField( { id: 100 } );
            repeatField.inner_fields = [ inner ];
            const initial = { ...DEFAULT_STATE, formFields: [ repeatField ] };

            const state = reducer( initial, {
                type: CLONE_REPEAT_FIELD,
                repeatFieldId: 100,
                index: 0,
                newId: 51,
            } );

            expect( state.formFields[ 0 ].inner_fields ).toHaveLength( 2 );
            expect( state.formFields[ 0 ].inner_fields[ 1 ].id ).toBe( 51 );
            expect( state.formFields[ 0 ].inner_fields[ 1 ].name ).toBe( 'rep_inner_copy' );
        } );
    } );

    // ------- Panel / UI -------

    describe( 'SET_CURRENT_PANEL', () => {
        it( 'switches to field-options and auto-selects first field', () => {
            const field = makeField( { id: 1 } );
            const initial = {
                ...DEFAULT_STATE,
                formFields: [ field ],
                currentPanel: 'form-fields-v4-1',
            };

            const state = reducer( initial, {
                type: SET_CURRENT_PANEL,
                panel: 'field-options',
            } );

            expect( state.currentPanel ).toBe( 'field-options' );
            expect( state.editingFieldId ).toBe( 1 );
        } );

        it( 'resets editingFieldId when switching to form-fields-v4-1', () => {
            const initial = {
                ...DEFAULT_STATE,
                currentPanel: 'field-options',
                editingFieldId: 5,
            };

            const state = reducer( initial, {
                type: SET_CURRENT_PANEL,
                panel: 'form-fields-v4-1',
            } );

            expect( state.editingFieldId ).toBe( 0 );
        } );
    } );

    describe( 'OPEN_FIELD_SETTINGS', () => {
        it( 'opens field-options panel with the given field', () => {
            const state = reducer( DEFAULT_STATE, {
                type: OPEN_FIELD_SETTINGS,
                fieldId: 10,
            } );

            expect( state.currentPanel ).toBe( 'field-options' );
            expect( state.editingFieldId ).toBe( 10 );
        } );

        it( 'returns same state if already editing same field', () => {
            const initial = {
                ...DEFAULT_STATE,
                currentPanel: 'field-options',
                editingFieldId: 10,
            };

            const state = reducer( initial, {
                type: OPEN_FIELD_SETTINGS,
                fieldId: 10,
            } );

            expect( state ).toBe( initial );
        } );
    } );

    describe( 'TOGGLE_PANEL_SECTION', () => {
        it( 'toggles section show property', () => {
            const initial = {
                ...DEFAULT_STATE,
                panelSections: [
                    { id: 'a', show: true },
                    { id: 'b', show: false },
                ],
            };

            const state = reducer( initial, {
                type: TOGGLE_PANEL_SECTION,
                index: 0,
            } );

            expect( state.panelSections[ 0 ].show ).toBe( false );
            expect( state.panelSections[ 1 ].show ).toBe( false );
        } );
    } );

    // ------- Settings -------

    describe( 'UPDATE_FORM_SETTING', () => {
        it( 'updates a single setting key', () => {
            const initial = { ...DEFAULT_STATE, settings: { redirect_to: 'same' } };
            const state = reducer( initial, {
                type: UPDATE_FORM_SETTING,
                key: 'redirect_to',
                value: 'page',
            } );
            expect( state.settings.redirect_to ).toBe( 'page' );
            expect( state.isDirty ).toBe( true );
        } );
    } );

    // ------- ID Generation -------

    describe( 'MOVE_FIELD_TO', () => {
        const fields = [
            { id: 1, template: 'text_field' },
            { id: 2, template: 'column_field', inner_fields: { 'column-1': [ { id: 21, template: 'text_field' } ], 'column-2': [] } },
        ];

        it( 'moves a stage field into a column cell and marks the form dirty', () => {
            const state = reducer( { ...DEFAULT_STATE, formFields: fields }, {
                type: MOVE_FIELD_TO,
                from: { container: 'top', index: 0 },
                to: { container: 'column:2:column-2', index: 0 },
            } );

            expect( state.formFields.map( ( f ) => f.id ) ).toEqual( [ 2 ] );
            expect( state.formFields[ 0 ].inner_fields[ 'column-2' ] ).toEqual( [ fields[ 0 ] ] );
            expect( state.isDirty ).toBe( true );
        } );

        it( 'keeps the state for a no-op move', () => {
            const before = { ...DEFAULT_STATE, formFields: fields, isDirty: false };
            const state = reducer( before, { type: MOVE_FIELD_TO, from: { container: 'top', index: 0 }, to: { container: 'top', index: 1 } } );

            expect( state ).toBe( before );
        } );
    } );

    describe( 'generateFieldId', () => {
        it( 'produces numeric IDs', () => {
            const id = generateFieldId();
            expect( typeof id ).toBe( 'number' );
            expect( id ).toBeGreaterThanOrEqual( 999999 );
            expect( id ).toBeLessThanOrEqual( 9999999999 );
        } );
    } );
} );


describe( 'inner field ids on load', () => {
    it( 'gives column and repeat inner fields without an id a unique id, keeps existing ids', () => {
        const stored = [
            { id: 1, template: 'column_field', inner_fields: { 'column-1': [ { template: 'text_field', label: 'A' } ], 'column-2': [ { template: 'website_url', label: 'B' } ], 'column-3': [] } },
            { id: 2, template: 'repeat_field', inner_fields: [ { template: 'text_field', label: 'C' }, { id: 77, template: 'text_field', label: 'D' } ] },
            { id: 3, template: 'text_field' },
        ];
        const state = reducer( undefined, { type: 'INITIALIZE_STATE', payload: { formFields: stored } } );
        const col = state.formFields[ 0 ].inner_fields;
        const ids = [ col[ 'column-1' ][ 0 ].id, col[ 'column-2' ][ 0 ].id, state.formFields[ 1 ].inner_fields[ 0 ].id ];

        expect( ids.every( Boolean ) ).toBe( true );
        expect( new Set( ids ).size ).toBe( 3 );
        expect( state.formFields[ 1 ].inner_fields[ 1 ].id ).toBe( 77 );
        expect( state.formFields[ 2 ] ).toBe( stored[ 2 ] );
        expect( withInnerFieldIds( state.formFields )[ 0 ] ).toBe( state.formFields[ 0 ] );
    } );
} );

describe( 'stripSessionIds', () => {
    test( 'the save sends inner fields as stored: no id the builder session gave them', () => {
        const stored = [
            { id: 1, template: 'column_field', inner_fields: { 'column-1': [ { name: 'a', template: 'text_field' } ], 'column-2': [ { id: 55, name: 'b', template: 'text_field' } ] } },
            { id: 2, template: 'repeat_field', inner_fields: [ { name: 'c', template: 'text_field' } ] },
        ];
        const loaded = withInnerFieldIds( stored );

        expect( loaded[ 0 ].inner_fields[ 'column-1' ][ 0 ].id ).toBeTruthy();
        expect( loaded[ 1 ].inner_fields[ 0 ].id ).toBeTruthy();

        const saved = stripSessionIds( loaded );

        expect( saved[ 0 ].inner_fields[ 'column-1' ][ 0 ] ).toEqual( { name: 'a', template: 'text_field' } );
        expect( saved[ 0 ].inner_fields[ 'column-2' ][ 0 ] ).toEqual( { id: 55, name: 'b', template: 'text_field' } );
        expect( saved[ 1 ].inner_fields[ 0 ] ).toEqual( { name: 'c', template: 'text_field' } );
        expect( saved[ 0 ].id ).toBe( 1 );
    } );
} );

describe( 'copies, groups and history', () => {
    const base = ( formFields ) => ( { ...DEFAULT_STATE, formFields } );

    it( 'gives a copied repeat field\'s inner fields new ids and keys', () => {
        const inner = makeField( { id: 11, name: 'phone' } );
        const repeat = makeField( { id: 10, template: 'repeat_field', name: 'contacts', inner_fields: [ inner ] } );
        const state = reducer( base( [ repeat ] ), { type: CLONE_FIELD, fieldId: 10, newId: 20 } );
        const copy = state.formFields[ 1 ];

        expect( copy.name ).toBe( 'contacts_copy' );
        expect( copy.inner_fields[ 0 ].id ).not.toBe( 11 );
        expect( copy.inner_fields[ 0 ].name ).toBe( 'phone_copy' );
        expect( state.formFields[ 0 ].inner_fields[ 0 ] ).toBe( inner );
    } );

    it( 'never gives two copies the same meta key', () => {
        let state = reducer( base( [ makeField( { id: 1, name: 'city' } ) ] ), { type: CLONE_FIELD, fieldId: 1, newId: 2 } );
        state = reducer( state, { type: CLONE_FIELD, fieldId: 1, newId: 3 } );

        expect( state.formFields.map( ( f ) => f.name ).sort() ).toEqual( [ 'city', 'city_copy', 'city_copy_2' ] );
    } );

    it( 'toggles a group by its id', () => {
        const state = reducer( { ...DEFAULT_STATE, panelSections: [ { id: 'a', show: true }, { id: 'b', show: true } ] }, { type: TOGGLE_PANEL_SECTION, sectionId: 'b' } );

        expect( state.panelSections.map( ( s ) => s.show ) ).toEqual( [ true, false ] );
    } );

    it( 'undoes and redoes field changes, one step per edited option', () => {
        const field = makeField( { id: 1, label: 'A' } );
        let state = reducer( base( [ field ] ), { type: UPDATE_FIELD, fieldId: 1, fieldName: 'label', value: 'AB' } );
        state = reducer( state, { type: UPDATE_FIELD, fieldId: 1, fieldName: 'label', value: 'ABC' } );
        state = reducer( state, { type: ADD_FIELD, field: makeField( { id: 2, name: 'b' } ), index: 1 } );

        expect( state.past ).toHaveLength( 2 );

        state = reducer( state, { type: UNDO } );
        expect( state.formFields ).toHaveLength( 1 );
        expect( state.formFields[ 0 ].label ).toBe( 'ABC' );

        state = reducer( state, { type: UNDO } );
        expect( state.formFields[ 0 ].label ).toBe( 'A' );
        expect( reducer( state, { type: UNDO } ) ).toBe( state );

        state = reducer( state, { type: REDO } );
        state = reducer( state, { type: REDO } );
        expect( state.formFields ).toHaveLength( 2 );
        expect( state.isDirty ).toBe( true );
    } );

    it( 'closes the options of a field an undo removed', () => {
        let state = reducer( base( [] ), { type: ADD_FIELD, field: makeField( { id: 5 } ), index: 0 } );
        state = reducer( state, { type: OPEN_FIELD_SETTINGS, fieldId: 5 } );
        state = reducer( state, { type: UNDO } );

        expect( state.editingFieldId ).toBe( 0 );
        expect( state.currentPanel ).toBe( 'form-fields-v4-1' );
    } );
} );
