import { useFieldClasses } from '../../hooks/useFieldClasses';
import HelpText from './HelpText';

export default function DropdownPreview( { field } ) {
    const { builderClassNames } = useFieldClasses( field );
    const options = field.options || {};
    const hasOptions = Object.keys( options ).length > 0;
    // `selected` is an option value; older forms stored the label.
    const selected = field.selected || '';
    const current = undefined !== options[ selected ] ? selected : ( Object.keys( options ).find( ( key ) => options[ key ] === selected ) || '' );

    return (
        <div className="wpuf-fields">
            <select className={ builderClassNames( 'dropdown' ) } value={ current } readOnly>
                { field.first && <option value="">{ field.first }</option> }
                { hasOptions && Object.entries( options ).map( ( [ val, label ] ) => (
                    <option key={ val } value={ val }>
                        { label }
                    </option>
                ) ) }
            </select>
            <HelpText text={ field.help } />
        </div>
    );
}
