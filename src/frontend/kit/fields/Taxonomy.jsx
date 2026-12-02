/**
 * The taxonomy field in the classic markup of Form_Field_Post_Taxonomy
 * (`div.wpuf-fields.wpuf_<name>_<type>_<id>_<form>`):
 *
 * - select: `select.<tax>.wpuf_<name>_<form>` with `level-N` options (wp_dropdown_categories)
 * - multiselect: the same, `multiple`, class `multiselect`
 * - checkbox: `ul.wpuf-category-checklist > li[.wpuf-checkbox-inline] > label.selectit > input`
 *   (WPUF_Walker_Category_Checklist, children nested in `ul.children`)
 * - text / ajax: `input.textfield` of comma separated names with the term
 *   suggestions the classic `suggest()` gives (`/forms/{id}/terms?search=`)
 *
 * Terms come from the schema (`choices`, the field's exclusions applied
 * server-side). Value: a list of term ids (names for text / ajax).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import Field from '../components/Field';
import Select from '../components/Select';
import SuggestInput from './Suggest';
import { MultiSelect } from './basic';

const asList = ( value ) => ( Array.isArray( value ) ? value.map( String ) : ( value ? [ String( value ) ] : [] ) ).filter( ( v ) => '' !== v && '-1' !== v && '0' !== v );

/** Nested terms in display order with their depth. */
const flatTree = ( choices, parent = 0, depth = 0 ) => choices
    .filter( ( term ) => Number( term.parent || 0 ) === Number( parent ) )
    .flatMap( ( term ) => [ { ...term, depth }, ...flatTree( choices, term.id, depth + 1 ) ] );


/** The checklist rows, children nested like the classic walker prints them. */
function Checklist( { choices, parent, field, formId, chosen, toggle, onBlur } ) {
    const rows = choices.filter( ( term ) => Number( term.parent || 0 ) === Number( parent ) );

    if ( ! rows.length ) {
        return null;
    }

    return rows.map( ( term ) => {
        const children = choices.some( ( child ) => Number( child.parent || 0 ) === Number( term.id ) );

        return (
            <li key={ term.id } className={ 'yes' === field.show_inline ? 'wpuf-checkbox-inline' : '' } id={ `${ field.name }-${ term.id }` } data-label={ field.label }>
                <label className="selectit">
                    <input
                        className={ `wpuf_${ field.name }_${ formId }` }
                        value={ term.id }
                        type="checkbox"
                        name={ `${ field.name }[]` }
                        id={ `in-${ field.name }-${ term.id }` }
                        checked={ chosen.includes( String( term.id ) ) }
                        onChange={ () => toggle( String( term.id ) ) }
                        onBlur={ onBlur }
                    />
                    { ' ' }{ term.name }
                </label>
                { children && (
                    <ul className="children">
                        <Checklist choices={ choices } parent={ term.id } field={ field } formId={ formId } chosen={ chosen } toggle={ toggle } onBlur={ onBlur } />
                    </ul>
                ) }
            </li>
        );
    } );
}

/**
 * "Most used" terms under a Text Input or Multi Select field (#1798), as
 * Form_Field_Post_Taxonomy::most_used_terms() prints them: a click adds the
 * term; picked terms (and, for Multi Select, terms the field does not offer) hide.
 */
function MostUsed( { field, type, value, chosen, onChange } ) {
    const offered = ( field.choices || [] ).map( ( term ) => String( term.id ) );
    const names = String( Array.isArray( value ) ? value.join( ', ' ) : ( value ?? '' ) ).split( ',' ).map( ( name ) => name.trim().toLowerCase() ).filter( Boolean );
    const terms = ( field.most_used || [] ).filter( ( term ) => (
        'multiselect' === type
            ? offered.includes( String( term.id ) ) && ! chosen.includes( String( term.id ) )
            : ! names.includes( term.name.toLowerCase() )
    ) );

    if ( ! terms.length ) {
        return null;
    }

    const add = ( term ) => {
        if ( 'multiselect' === type ) {
            onChange( [ ...chosen, String( term.id ) ] );

            return;
        }

        const current = String( Array.isArray( value ) ? value.join( ', ' ) : ( value ?? '' ) ).trim().replace( /,\s*$/, '' );

        onChange( current ? `${ current }, ${ term.name }` : term.name );
    };

    return (
        <div className="wpuf-term-list" data-type={ type }>
            <span className="wpuf-term-list-title">{ __( 'Most used', 'wp-user-frontend' ) }</span>
            { terms.map( ( term ) => (
                <button key={ term.id } type="button" className="wpuf-term-list-item" data-term-id={ term.id } data-term-name={ term.name } onClick={ () => add( term ) }>
                    { term.name }
                </button>
            ) ) }
        </div>
    );
}

export default function TaxonomyField( { field, value, onChange, onBlur, formId, error } ) {
    const id = `${ field.name }_${ formId }`;
    const type = field.type || 'select';
    const choices = field.choices || [];
    const options = flatTree( choices );
    const chosen = asList( value );
    const fieldsClass = `wpuf_${ field.name }_${ type }_${ field.id || 0 }_${ formId }`;
    const selectClass = `${ field.name } wpuf_${ field.name }_${ formId }`;
    const toggle = ( termId ) => onChange( chosen.includes( termId ) ? chosen.filter( ( item ) => item !== termId ) : [ ...chosen, termId ] );

    let control;

    if ( 'checkbox' === type ) {
        control = (
            <ul className="wpuf-category-checklist">
                <Checklist choices={ choices } parent={ 0 } field={ field } formId={ formId } chosen={ chosen } toggle={ toggle } onBlur={ onBlur } />
            </ul>
        );
    } else if ( 'text' === type || 'ajax' === type ) {
        control = (
            <SuggestInput
                taxonomy={ field.name }
                formId={ formId }
                value={ value }
                onChange={ onChange }
                onBlur={ onBlur }
                inputProps={ { id, name: field.name, className: `textfield wpuf_${ field.name }_${ formId }`, size: 40 } }
            />
        );
    } else if ( 'multiselect' === type ) {
        control = (
            <div className={ `${ field.name } multiselect wpuf_${ field.name }_${ formId }` }>
                <MultiSelect
                    id={ id }
                    options={ options.map( ( term ) => ( { value: String( term.id ), label: term.name, depth: term.depth } ) ) }
                    selected={ chosen }
                    placeholder={ field.first || __( '- Select -', 'wp-user-frontend' ) }
                    onChange={ onChange }
                    onBlur={ onBlur }
                    invalid={ !! error }
                />
            </div>
        );
    } else {
        control = (
            <Select
                id={ id }
                name={ field.name }
                className={ selectClass }
                value={ chosen[ 0 ] || '' }
                options={ options.map( ( term ) => ( { value: String( term.id ), label: term.name, depth: term.depth } ) ) }
                placeholder={ field.first || '--select--' }
                required={ 'yes' === field.required }
                invalid={ !! error }
                onChange={ ( next ) => onChange( next ? [ next ] : [] ) }
                onBlur={ onBlur }
            />
        );
    }

    return (
        // Classic prints data-type / data-required on div.wpuf-fields for the checkbox list.
        <Field field={ field } id={ id } error={ error } fieldsClass={ fieldsClass } fieldsAttrs={ 'checkbox' === type ? { 'data-type': 'tax-checkbox', 'data-required': field.required } : {} }>
            { control }
            { ( 'text' === type || 'multiselect' === type ) && field.most_used && <MostUsed field={ field } type={ type } value={ value } chosen={ chosen } onChange={ onChange } /> }
            <span className="wpuf-wordlimit-message wpuf-help" />
        </Field>
    );
}
