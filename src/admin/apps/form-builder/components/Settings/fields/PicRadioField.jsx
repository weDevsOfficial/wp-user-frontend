import { useCallback } from '@wordpress/element';
import { PicRadio } from '@wpuf/components';

// The Settings SMS tab's logo files (gateways/*.png); a gateway without one shows its name only.
const GATEWAY_LOGOS = { twilio: 'twilio.png', nexmo: 'vonage.png', clickatell: 'clickatell.png' };

/**
 * Picture radio field (type="pic-radio"): form style templates on the shared
 * compact card picker; the SMS module's gateway choice as the provider cards
 * of the AI settings (logo and name left, a radio right, one row).
 */
export default function PicRadioField( { field, name, value, onChange } ) {
    const select = useCallback( ( key ) => onChange( name, key ), [ name, onChange ] );
    const options = field.options || {};

    if ( /(^|\[)gateway\]?$/.test( name || '' ) ) {
        const keys = Object.keys( options );
        // Free's assets (window.wpufAdmin.assetUrl, as the page header's logo).
        const assetUrl = ( window.wpufAdmin && window.wpufAdmin.assetUrl ) || '';
        const current = keys.includes( value ) ? value : keys[ 0 ];

        return (
            <div data-wpuf-ui="" className="wpuf-pic-radio">
                { field.label && <span id={ `${ name }-label` } className="mb-2 block text-sm font-medium leading-5 text-gray-700">{ field.label }</span> }
                <div role="radiogroup" aria-labelledby={ field.label ? `${ name }-label` : undefined } className="flex flex-wrap gap-3">
                    { keys.map( ( key ) => {
                        const option = options[ key ] || {};
                        const selected = key === current;

                        return (
                            <button
                                key={ key }
                                type="button"
                                role="radio"
                                aria-checked={ selected }
                                data-value={ key }
                                onClick={ () => select( key ) }
                                className={ `relative flex min-w-[160px] flex-1 cursor-pointer flex-col items-start gap-2 rounded-lg border border-solid bg-white px-5 py-4 text-left text-sm font-medium transition focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary/40 ${ selected ? 'border-primary text-gray-900 ring-1 ring-primary' : 'border-gray-200 text-gray-600 hover:border-gray-300' }` }
                            >
                                <span className={ `absolute right-2 top-2 flex size-4 items-center justify-center rounded-full border border-solid bg-white ${ selected ? 'border-primary' : 'border-gray-300' }` } aria-hidden="true">
                                    { selected && <span className="block size-2 rounded-full bg-primary" /> }
                                </span>
                                { GATEWAY_LOGOS[ key ] && assetUrl ? (
                                    <img src={ `${ assetUrl }/images/gateways/${ GATEWAY_LOGOS[ key ] }` } alt="" className="max-h-9 max-w-[120px] object-contain" />
                                ) : null }
                                <span>{ option.label || key }</span>
                            </button>
                        );
                    } ) }
                </div>
            </div>
        );
    }

    return <PicRadio id={ name } label={ field.label } options={ options } value={ value } onChange={ select } />;
}
