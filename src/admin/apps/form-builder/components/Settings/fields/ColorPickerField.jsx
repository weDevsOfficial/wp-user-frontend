import { ColorPicker } from '@wpuf/components';
import SettingLabel from './SettingLabel';

/**
 * Color setting (develop type="color-picker") on the shared ColorPicker
 * (4.4e): label, then the picker right after it. Shows the resolved
 * value (stored, else the default); stores the picked hex.
 */
export default function ColorPickerField( { field, name, value, onChange } ) {
    return (
        <div className="flex items-center gap-3">
            <SettingLabel field={ field } htmlFor={ name } />
            <ColorPicker
                id={ name }
                value={ value || field.default || '' }
                onChange={ ( next ) => onChange( name, next ) }
            />
        </div>
    );
}
