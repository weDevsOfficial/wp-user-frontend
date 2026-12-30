/**
 * The sets of the icon pickers (form fields, About fields). A saved icon is its class
 * names, so the set is read from them; what was saved before is Font Awesome.
 *
 * Lucide and Hugeicons load when they are needed: a set's stylesheet once one of its
 * icons shows or its tab opens, the list of their icons with the first of those tabs.
 *
 * @since WPUF_SINCE
 */
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Tabs from './Tabs';

const SETS = [
    // Names of the projects, not translated.
    { id: 'fontawesome', label: 'Font Awesome' },
    { id: 'lucide', label: 'Lucide' },
    { id: 'hugeicons', label: 'Hugeicons' },
];

const url = ( file ) => `${ window.wpufAdmin?.assetUrl || '' }/css/icons/${ file }?ver=${ window.wpufAdmin?.version || '' }`;

/**
 * @param {string} icon Class names of an icon.
 * @return {string} Id of its set.
 */
export const iconSetOf = ( icon ) => ( icon || '' ).match( /^wpuf-icon-(lucide|hugeicons)-/ )?.[ 1 ] || 'fontawesome';

/**
 * The stylesheet of a set, once a page. Font Awesome is on these screens already.
 *
 * @param {string} set Id of the set.
 */
export function useIconSet( set ) {
    useEffect( () => {
        const id = `wpuf-icons-${ set }-css`;

        if ( 'fontawesome' === set || document.getElementById( id ) ) {
            return;
        }

        document.head.appendChild( Object.assign( document.createElement( 'link' ), { id, rel: 'stylesheet', href: url( `${ set }.css` ) } ) );
    }, [ set ] );
}

let list = null;

/** @return {Promise<Object[]>} Icons of Lucide and Hugeicons: { class, name, keywords }. A failed load is tried again. */
export function fetchIconSets() {
    list = list || window.fetch( url( 'icons.json' ) ).then( ( response ) => {
        if ( ! response.ok ) {
            throw new Error( String( response.status ) );
        }

        return response.json();
    } ).then( ( data ) => data.icons ).catch( ( error ) => {
        list = null;

        throw error;
    } );

    return list;
}

/**
 * @param {Object}   props
 * @param {string}   props.value    Id of the open set.
 * @param {Function} props.onChange ( id ) => void
 */
export default function IconSetTabs( { value, onChange } ) {
    useIconSet( value );

    return <Tabs variant="segmented" tabs={ SETS } value={ value } onChange={ onChange } label={ __( 'Icon set', 'wp-user-frontend' ) } />;
}
