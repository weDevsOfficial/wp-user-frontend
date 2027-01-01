/**
 * Number input (value stays the string as typed) and its range variant.
 * Negative numbers are blocked unless allowNegative (develop behaviour): the
 * `-` key, a pasted `-` and the spinner (min 0 by default). A `max` is kept
 * while typing; a `min` when the field is left (typing 15 with min 10 passes
 * through 1).
 */
import { Input, cn } from '@wedevs/plugin-ui';

import { CONTROL_CLASS, READONLY_CLASS } from './TextInput';
import { numberKeyAllowed } from './values';

/**
 * @param {Object}   props
 * @param {string}   [props.value]         Value (string as typed).
 * @param {Function} [props.onChange]      ( value: string, event ) => void
 * @param {boolean}  [props.allowNegative] Allow `-`.
 * @param {string}   [props.variant]       'number' (default) or 'range'.
 * @param {*}        [props.min]           Lowest value (0 by default without allowNegative).
 * @param {*}        [props.max]           Highest value.
 */
export default function NumberInput( { value, onChange, allowNegative = false, variant = 'number', className, onKeyDown, onBlur, min, max, ...props } ) {
    const low = undefined === min || '' === min ? ( allowNegative ? undefined : 0 ) : Number( min );
    const high = undefined === max || '' === max ? undefined : Number( max );
    const change = ( event ) => onChange?.( event.target.value, event );

    if ( 'range' === variant ) {
        return (
            <input
                data-wpuf-ui=""
                type="range"
                value={ value ?? '' }
                onChange={ change }
                min={ min }
                max={ max }
                className={ cn( 'w-full accent-primary cursor-pointer', className ) }
                { ...props }
            />
        );
    }

    return (
        <Input
            type="number"
            value={ value ?? '' }
            min={ low }
            max={ high }
            onChange={ ( event ) => {
                let next = event.target.value;

                if ( ! allowNegative && next.startsWith( '-' ) ) {
                    next = next.slice( 1 );
                }

                if ( undefined !== high && '' !== next && Number( next ) > high ) {
                    next = String( high );
                }

                onChange?.( next, event );
            } }
            onBlur={ ( event ) => {
                if ( undefined !== low && '' !== event.target.value && Number( event.target.value ) < low ) {
                    onChange?.( String( low ), event );
                }
                onBlur?.( event );
            } }
            onKeyDown={ ( event ) => {
                if ( ! numberKeyAllowed( event.key, allowNegative ) ) {
                    event.preventDefault();
                }
                onKeyDown?.( event );
            } }
            className={ cn( CONTROL_CLASS, props.readOnly && READONLY_CLASS, className ) }
            { ...props }
        />
    );
}
