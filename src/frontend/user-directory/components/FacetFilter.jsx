/**
 * The faceted filter (Pro, the classic facet-bar.php): a Filter button
 * (with the number of active facets) opens the panel of the fields the
 * admin let visitors filter by; Apply runs the choice on the server, Clear
 * all drops it, Copy link copies the page URL (which carries the filter).
 * A choice with no members left (given the other facets) is disabled, as
 * the classic bar. Active facets show as removable chips.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Select, icons } from '@wpuf/frontend-kit';

const { Check, Link, ListFilter, X } = icons;

const isSet = ( value ) => ( Array.isArray( value ) ? value.length > 0 : '' !== value && undefined !== value && null !== value );

/**
 * A "min-max" or "from:to" value as its two ends.
 *
 * @param {string} value     Value.
 * @param {string} separator '-' or ':'.
 * @return {string[]} [ first, second ]
 */
const ends = ( value, separator ) => {
    const [ a = '', b = '' ] = String( value || '' ).split( separator );

    return [ a.trim(), b.trim() ];
};

/**
 * What a chip says for a value.
 *
 * @param {Object}          facet Facet.
 * @param {string|string[]} value Value.
 * @return {string} Text.
 */
const display = ( facet, value ) => {
    if ( 'select' === facet.type || 'multiselect' === facet.type ) {
        return [].concat( value ).map( ( one ) => facet.choices.find( ( choice ) => choice.value === one )?.label || one ).join( ', ' );
    }

    if ( 'text' === facet.type ) {
        return String( value );
    }

    const [ a, b ] = ends( value, 'date' === facet.type ? ':' : '-' );

    if ( a && b ) {
        return `${ a } – ${ b }`;
    }

    return a ? `≥ ${ a }` : `≤ ${ b }`;
};

/**
 * Copy text, with the old textarea way where the Clipboard API is missing.
 *
 * @param {string} text Text.
 * @return {Promise} Resolves once copied.
 */
const copy = ( text ) => {
    if ( window.navigator.clipboard?.writeText ) {
        return window.navigator.clipboard.writeText( text );
    }

    const area = document.createElement( 'textarea' );

    area.value = text;
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild( area );
    area.select();
    document.execCommand( 'copy' );
    document.body.removeChild( area );

    return Promise.resolve();
};

function Range( { facet, value, onChange } ) {
    const date = 'date' === facet.type;
    const separator = date ? ':' : '-';
    const [ a, b ] = ends( value, separator );
    const set = ( first, second ) => onChange( first || second ? `${ first }${ separator }${ second }` : '' );

    return (
        <div className="wpuf-ud-facet__range">
            <input type={ date ? 'date' : 'number' } value={ a } placeholder={ date ? '' : __( 'Min', 'wp-user-frontend' ) } aria-label={ date ? sprintf( /* translators: %s: field label */ __( '%s from', 'wp-user-frontend' ), facet.label ) : sprintf( /* translators: %s: field label */ __( '%s minimum', 'wp-user-frontend' ), facet.label ) } onChange={ ( event ) => set( event.target.value, b ) } />
            <span aria-hidden="true">–</span>
            <input type={ date ? 'date' : 'number' } value={ b } placeholder={ date ? '' : __( 'Max', 'wp-user-frontend' ) } aria-label={ date ? sprintf( /* translators: %s: field label */ __( '%s to', 'wp-user-frontend' ), facet.label ) : sprintf( /* translators: %s: field label */ __( '%s maximum', 'wp-user-frontend' ), facet.label ) } onChange={ ( event ) => set( a, event.target.value ) } />
        </div>
    );
}

/**
 * @param {Object}   props
 * @param {Object[]} props.facets    { key, label, type, choices: { value, label }[] }
 * @param {Object}   props.active    Applied facets { key: value | value[] }.
 * @param {Object}   [props.options] Choices that still have members { key: value[] }.
 * @param {boolean}  props.expanded  Open on load.
 * @param {boolean}  props.copyLink  Show Copy link.
 * @param {Function} props.onApply   ( facets ) => void
 */
export default function FacetFilter( { facets, active, options, expanded, copyLink, onApply } ) {
    const [ open, setOpen ] = useState( !! expanded );
    const [ draft, setDraft ] = useState( active );
    const [ copied, setCopied ] = useState( false );
    const toggle = useRef();
    const activeKey = JSON.stringify( active );

    // Back / Forward, a removed chip or Clear all change the applied facets from outside.
    useEffect( () => setDraft( active ), [ activeKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

    const count = Object.values( active ).filter( isSet ).length;
    const set = ( key, value ) => setDraft( ( current ) => {
        const next = { ...current, [ key ]: value };

        if ( ! isSet( value ) ) {
            delete next[ key ];
        }

        return next;
    } );
    const without = ( key ) => {
        const next = { ...active };

        delete next[ key ];
        onApply( next );
    };
    const apply = () => {
        onApply( draft );
        // As the classic popover, unless the admin keeps the panel open.
        setOpen( !! expanded );
    };
    const choicesOf = ( facet ) => facet.choices.map( ( choice ) => ( {
        ...choice,
        // A choice no member holds (given the other facets) is off, unless picked.
        disabled: Array.isArray( options?.[ facet.key ] ) && ! options[ facet.key ].includes( choice.value ) && ! [].concat( draft[ facet.key ] || [] ).includes( choice.value ),
    } ) );

    return (
        <div className="wpuf-ud-facets">
            <button ref={ toggle } type="button" className="wpuf-ud-facets__toggle" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
                <ListFilter size={ 16 } aria-hidden="true" />
                { __( 'Filter', 'wp-user-frontend' ) }
                { count > 0 && <span className="wpuf-ud-facets__count">{ count }</span> }
            </button>

            { open && (
                <div className="wpuf-ud-facets__panel" role="group" aria-label={ __( 'Advanced Filter', 'wp-user-frontend' ) }>
                    <div className="wpuf-ud-facets__fields">
                        { facets.map( ( facet ) => (
                            <div key={ facet.key } className={ `wpuf-ud-facet${ 'number' === facet.type || 'date' === facet.type ? ' wpuf-ud-facet--range' : '' }` } data-field={ facet.key }>
                                <span className="wpuf-ud-facet__label">{ facet.label }</span>
                                { 'select' === facet.type && (
                                    <Select value={ draft[ facet.key ] || '' } label={ facet.label } options={ [ { value: '', label: __( 'Any', 'wp-user-frontend' ) }, ...choicesOf( facet ) ] } onChange={ ( value ) => set( facet.key, value ) } />
                                ) }
                                { 'multiselect' === facet.type && (
                                    <Select multiple value={ [].concat( draft[ facet.key ] || [] ) } label={ facet.label } placeholder={ __( 'Any', 'wp-user-frontend' ) } options={ choicesOf( facet ) } onChange={ ( value ) => set( facet.key, value ) } />
                                ) }
                                { ( 'number' === facet.type || 'date' === facet.type ) && (
                                    <Range facet={ facet } value={ draft[ facet.key ] } onChange={ ( value ) => set( facet.key, value ) } />
                                ) }
                                { 'text' === facet.type && (
                                    <div className="wpuf-ud-facet__range">
                                        <input type="text" maxLength={ 100 } value={ draft[ facet.key ] || '' } placeholder={ __( 'Contains', 'wp-user-frontend' ) } aria-label={ facet.label } onChange={ ( event ) => set( facet.key, event.target.value ) } onKeyDown={ ( event ) => 'Enter' === event.key && apply() } />
                                    </div>
                                ) }
                            </div>
                        ) ) }
                    </div>

                    <div className="wpuf-ud-facets__actions">
                        { ( count > 0 || Object.values( draft ).some( isSet ) ) && (
                            <button type="button" className="wpuf-ud-link" onClick={ () => {
                                setDraft( {} );
                                onApply( {} );
                                // This button goes away: the keyboard stays with the filter.
                                toggle.current.focus();
                            } }>{ __( 'Clear all', 'wp-user-frontend' ) }</button>
                        ) }
                        { copyLink && (
                            <button type="button" className="wpuf-ud-link wpuf-ud-facets__copy" title={ __( 'Copy a link to this filtered view', 'wp-user-frontend' ) } onClick={ () => copy( window.location.href ).then( () => {
                                setCopied( true );
                                window.setTimeout( () => setCopied( false ), 1800 );
                            } ) }>
                                { copied ? <Check size={ 16 } aria-hidden="true" /> : <Link size={ 16 } aria-hidden="true" /> }
                                <span className="sr-only" aria-live="polite">{ copied ? __( 'Link copied', 'wp-user-frontend' ) : __( 'Copy link', 'wp-user-frontend' ) }</span>
                            </button>
                        ) }
                        <button type="button" className="wpuf-ud-button wpuf-ud-button--quiet" onClick={ () => setOpen( false ) }>{ __( 'Close', 'wp-user-frontend' ) }</button>
                        <button type="button" className="wpuf-ud-button" onClick={ apply }>{ __( 'Apply', 'wp-user-frontend' ) }</button>
                    </div>
                </div>
            ) }

            { count > 0 && (
                <ul className="wpuf-ud-facets__chips">
                    { facets.filter( ( facet ) => isSet( active[ facet.key ] ) ).map( ( facet ) => (
                        <li key={ facet.key } className="wpuf-ud-chip">
                            { `${ facet.label }: ${ display( facet, active[ facet.key ] ) }` }
                            <button type="button" aria-label={ sprintf( /* translators: %s: field label */ __( 'Remove the %s filter', 'wp-user-frontend' ), facet.label ) } onClick={ () => without( facet.key ) }>
                                <X size={ 14 } aria-hidden="true" />
                            </button>
                        </li>
                    ) ) }
                </ul>
            ) }
        </div>
    );
}
