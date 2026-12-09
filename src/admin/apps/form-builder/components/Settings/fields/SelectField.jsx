import { __ } from '@wordpress/i18n';
import { Select, pageOptionRenderer, usePages } from '@wpuf/components';
import { hasEmptyOption, orderedOptions } from './settingOptions';
import SettingLabel from './SettingLabel';

/**
 * Select setting (develop type="select", selectize) on the shared Select
 * (4.4e). Shows the resolved value; with nothing stored and no default it
 * shows "- Select -" and writes nothing until a pick (Q6: an untouched save
 * keeps the stored settings).
 */
// The builder's page pickers (redirect after submit or update, pay-per-post success page).
const PAGE_SETTING = /(?:^|\[)(page_id|edit_page_id|ppp_payment_success_page)\]?$/;

export default function SelectField( { field, name, value, onChange } ) {
    // A page picker (searchable, a long list) shows the WPUF shortcodes each page holds.
    const isPage = PAGE_SETTING.test( String( name ) );
    const renderOption = pageOptionRenderer( usePages( isPage ) );

    return (
        <>
            <SettingLabel field={ field } htmlFor={ name } />
            <Select
                id={ name }
                options={ orderedOptions( field.options ) }
                value={ '' === value && ! hasEmptyOption( field.options ) ? undefined : value }
                placeholder={ __( '- Select -', 'wp-user-frontend' ) }
                onChange={ ( next ) => onChange( name, next ) }
                renderOption={ renderOption }
                searchable={ isPage }
            />
        </>
    );
}
