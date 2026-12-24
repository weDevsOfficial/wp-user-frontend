import { getLegacySettingsPayload, rememberSlot, resetLegacySlots } from './LegacySlot';

const slotNode = ( value ) => ( {
    isConnected: false,
    querySelectorAll: () => [ { name: 'wpuf_settings[mc_list]', type: 'text', value, checked: false, tagName: 'INPUT', matches: () => false } ],
} );

describe( 'legacy slot registry', () => {
    it( 'sends an edited slot of the open form', () => {
        rememberSlot( 'settings-mailchimp', slotNode( 'list-a' ), true, false );

        expect( getLegacySettingsPayload() ).toEqual( { data: 'wpuf_settings%5Bmc_list%5D=list-a', keys: [ 'mc_list' ] } );
    } );

    it( 'does not carry form A\'s slot values into form B after a reset', () => {
        rememberSlot( 'settings-mailchimp', slotNode( 'list-a' ), true, false );
        resetLegacySlots();

        expect( getLegacySettingsPayload() ).toEqual( { data: '', keys: [] } );
    } );
} );
