import { __, sprintf } from '@wordpress/i18n';
import { NumberInput } from '@wpuf/components';
import { CONTROL_SIZE } from '../controlSize';
import SettingLabel, { LongHelp } from './SettingLabel';

/**
 * A limit of the field: the schema keeps min / max / step in
 * `custom_attributes` (the legacy input's attributes), older fields at the top.
 *
 * @param {Object} field Field schema.
 * @param {string} key   min, max or step.
 *
 * @return {number|undefined} The limit, undefined when not set.
 */
const limit = ( field, key ) => {
    const raw = field.custom_attributes && undefined !== field.custom_attributes[ key ] ? field.custom_attributes[ key ] : field[ key ];

    return undefined === raw || null === raw || '' === raw || Number.isNaN( Number( raw ) ) ? undefined : Number( raw );
};

/**
 * Number setting on the shared NumberInput (4.6a). The value stays the string
 * as typed (legacy shape); negatives are allowed unless the field sets a
 * minimum of 0 or more, as the legacy number input. A bounded field shows its
 * range under the input and turns it red when the value is outside it (the
 * save refuses such a value on the server too).
 */
export default function NumberField( { field, name, value, onChange } ) {
    const min = limit( field, 'min' );
    const max = limit( field, 'max' );
    const step = limit( field, 'step' );
    const shown = value !== undefined && value !== null ? value : ( field.default || '' );

    let range = '';
    if ( undefined !== min && undefined !== max ) {
        /* translators: 1: lowest allowed number, 2: highest allowed number */
        range = sprintf( __( 'From %1$s to %2$s.', 'wp-user-frontend' ), min, max );
    } else if ( undefined !== min ) {
        /* translators: %s: lowest allowed number */
        range = sprintf( __( '%s or more.', 'wp-user-frontend' ), min );
    } else if ( undefined !== max ) {
        /* translators: %s: highest allowed number */
        range = sprintf( __( 'Up to %s.', 'wp-user-frontend' ), max );
    }

    const number = Number( shown );
    const offStep = step > 0 && Math.abs( ( ( number - ( min || 0 ) ) / step ) - Math.round( ( number - ( min || 0 ) ) / step ) ) > 1e-9;
    const invalid = !! range && ( '' === String( shown ) || Number.isNaN( number ) || ( undefined !== min && number < min ) || ( undefined !== max && number > max ) || offStep );
    const hintId = `${ name }-range`;

    return (
        <>
            <SettingLabel field={ field } htmlFor={ name } />
            <div>
                <NumberInput
                    id={ name }
                    className={ CONTROL_SIZE }
                    value={ shown }
                    onChange={ ( next ) => onChange( name, next ) }
                    allowNegative={ ! ( min >= 0 ) }
                    min={ min }
                    max={ max }
                    step={ step || 1 }
                    aria-invalid={ invalid || undefined }
                    aria-describedby={ range ? hintId : undefined }
                />
                { range && (
                    <p id={ hintId } className={ `m-0 mt-1 text-xs ${ invalid ? 'text-red-600' : 'text-gray-500' }` }>
                        { invalid && 1 === step && ! Number.isNaN( number ) && '' !== String( shown ) && offStep
                            ? __( 'Enter a whole number.', 'wp-user-frontend' )
                            : range }
                    </p>
                ) }
            </div>
            <LongHelp html={ field.long_help } />
        </>
    );
}
