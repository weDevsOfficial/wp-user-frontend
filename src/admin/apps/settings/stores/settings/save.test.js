import { save } from './actions';
import { saveSettings } from '../../api/settings';

jest.mock( '../../api/settings', () => ( { fetchSettings: jest.fn(), saveSettings: jest.fn() } ) );

/**
 * The thunk's { dispatch, select } over a plain state, the way the
 * registry binds them.
 *
 * @param {Object} state Store state.
 * @return {Object} Thunk arguments.
 */
const thunkArgs = ( state ) => {
    const dispatch = {
        setIsSaving: jest.fn(),
        setError: jest.fn(),
        setValues: jest.fn( ( values ) => {
            state.values = values;
            state.savedValues = values;
        } ),
        setValue: jest.fn( ( sectionId, name, value ) => {
            state.values = { ...state.values, [ sectionId ]: { ...state.values[ sectionId ], [ name ]: value } };
        } ),
        setExtraSaved: jest.fn(),
        setIsDirty: jest.fn(),
    };
    const select = {
        getValues: () => state.values,
        getSavedValues: () => state.savedValues,
        getExtra: () => state.extra,
        getSavedExtra: () => state.savedExtra,
    };

    return { dispatch, select };
};

describe( 'settings save', () => {
    it( 'keeps a field typed while the save runs on screen and unsaved', async () => {
        const state = {
            values: { general: { title: 'New', footer: 'a' } },
            savedValues: { general: { title: 'Old', footer: 'a' } },
            extra: { tax: 1 },
            savedExtra: { tax: 1 },
        };
        const args = thunkArgs( state );

        saveSettings.mockImplementationOnce( async () => {
            // The user types in another field before the response arrives.
            state.values = { general: { ...state.values.general, footer: 'b' } };

            return { success: true, data: { values: { general: { title: 'New', footer: 'a' } } } };
        } );

        expect( await save()( args ) ).toBe( true );
        expect( saveSettings ).toHaveBeenCalledWith( { general: { title: 'New' } }, {} );
        expect( state.savedValues.general.footer ).toBe( 'a' );
        expect( state.values.general ).toEqual( { title: 'New', footer: 'b' } );
        expect( args.dispatch.setExtraSaved ).toHaveBeenCalledWith( { tax: 1 } );
        expect( args.dispatch.setIsDirty ).toHaveBeenLastCalledWith( true );
    } );

    it( 'a save with no edits during it leaves the screen clean', async () => {
        const state = {
            values: { general: { title: 'New' } },
            savedValues: { general: { title: 'Old' } },
            extra: {},
            savedExtra: {},
        };
        const args = thunkArgs( state );

        saveSettings.mockResolvedValueOnce( { success: true, data: { values: { general: { title: 'New' } } } } );

        await save()( args );

        expect( args.dispatch.setValue ).not.toHaveBeenCalled();
        expect( args.dispatch.setIsDirty ).toHaveBeenLastCalledWith( false );
    } );
} );
