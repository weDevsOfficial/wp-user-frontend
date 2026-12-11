import { useFieldClasses } from '../../hooks/useFieldClasses';
import HelpText from './HelpText';

/**
 * The multiselect as the form shows it: a closed dropdown box (it opens a
 * checked list on the page) with the chosen options, else the placeholder.
 */
export default function MultiSelectPreview( { field } ) {
    const { builderClassNames } = useFieldClasses( field );
    const options = field.options || {};
    const selected = Array.isArray( field.selected ) ? field.selected : ( field.selected ? [ field.selected ] : [] );
    // `selected` holds option labels or values (older forms): show the labels.
    const chosen = selected.map( ( item ) => options[ item ] || item ).filter( Boolean );
    const text = chosen.length ? chosen.join( ', ' ) : ( field.first || '' );

    return (
        <div className="wpuf-fields">
            <select className={ builderClassNames( 'dropdown' ) } value="" readOnly aria-label={ field.label }>
                <option value="">{ text }</option>
            </select>
            <HelpText text={ field.help } className="wpuf-help" />
        </div>
    );
}
