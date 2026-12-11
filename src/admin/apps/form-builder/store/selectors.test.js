import {
    getEditingField,
    getEditingFieldConfig,
} from './selectors';
import { DEFAULT_STATE } from './reducer';

describe( 'selectors', () => {
    describe( 'getEditingField', () => {
        it( 'returns null when editingFieldId is 0', () => {
            expect( getEditingField( DEFAULT_STATE ) ).toBeNull();
        } );

        it( 'finds top-level field by id', () => {
            const field = { id: 10, template: 'text_field', label: 'Name' };
            const state = {
                ...DEFAULT_STATE,
                formFields: [ field ],
                editingFieldId: 10,
            };
            expect( getEditingField( state ) ).toEqual( field );
        } );

        it( 'finds field inside column inner_fields (object format)', () => {
            const innerField = { id: 50, template: 'text_field', label: 'Inner' };
            const colField = {
                id: 100,
                template: 'column_field',
                inner_fields: {
                    'column-1': [ innerField ],
                    'column-2': [],
                    'column-3': [],
                },
            };
            const state = {
                ...DEFAULT_STATE,
                formFields: [ colField ],
                editingFieldId: 50,
            };
            expect( getEditingField( state ) ).toEqual( innerField );
        } );

        it( 'finds field inside repeat inner_fields (array format)', () => {
            const innerField = { id: 60, template: 'text_field', label: 'Repeat Inner' };
            const repeatField = {
                id: 200,
                template: 'repeat_field',
                inner_fields: [ innerField ],
            };
            const state = {
                ...DEFAULT_STATE,
                formFields: [ repeatField ],
                editingFieldId: 60,
            };
            expect( getEditingField( state ) ).toEqual( innerField );
        } );

        it( 'returns null when field id not found anywhere', () => {
            const state = {
                ...DEFAULT_STATE,
                formFields: [ { id: 1, template: 'text_field' } ],
                editingFieldId: 999,
            };
            expect( getEditingField( state ) ).toBeNull();
        } );
    } );

    describe( 'getEditingFieldConfig', () => {
        it( 'returns field settings for the editing field template', () => {
            const fieldSettings = {
                text_field: {
                    field_props: { label: 'Text' },
                    settings: [ { name: 'label', type: 'text' } ],
                },
            };
            const state = {
                ...DEFAULT_STATE,
                formFields: [ { id: 1, template: 'text_field' } ],
                editingFieldId: 1,
                fieldSettings,
            };

            const config = getEditingFieldConfig( state );
            expect( config ).toEqual( fieldSettings.text_field );
        } );

        it( 'returns null when no editing field', () => {
            expect( getEditingFieldConfig( DEFAULT_STATE ) ).toBeNull();
        } );

        it( 'returns null when template not in fieldSettings', () => {
            const state = {
                ...DEFAULT_STATE,
                formFields: [ { id: 1, template: 'unknown_type' } ],
                editingFieldId: 1,
                fieldSettings: {},
            };
            expect( getEditingFieldConfig( state ) ).toBeNull();
        } );
    } );
} );
