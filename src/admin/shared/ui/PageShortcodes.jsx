/**
 * Which WPUF shortcodes each page holds, for every page picker (settings and
 * builder): the option shows the page and its shortcodes, so nobody has to
 * remember which page holds what. One request per screen, shared by every
 * picker: `wpuf/v1/admin/setup/pages` (Platform\Setup\Prerequisites, map:
 * { pages: { id: [ tags ] }, builder: [ ids ] }).
 *
 * @since WPUF_SINCE
 */
import { useEffect, useState } from '@wordpress/element';
import { request, restPath } from '../api/request';

let cache = null;
let loading = null;
const listeners = new Set();

/**
 * Share new page data with every picker (after a shortcode was added).
 *
 * @param {Object} data { requirements, map }
 */
export const publishPages = ( data ) => {
    cache = data;
    listeners.forEach( ( listener ) => listener( data ) );
};

const load = () => {
    if ( ! loading ) {
        loading = request( restPath( 'wpuf/v1', 'admin/setup/pages' ) )
            .then( publishPages )
            .catch( () => null );
    }

    return loading;
};

/**
 * The screen's page data, loaded once.
 *
 * @param {boolean} [enabled] Load it (a picker of something else passes false).
 *
 * @return {Object|null} { requirements, map }, null until loaded.
 */
export const usePages = ( enabled = true ) => {
    const [ data, setData ] = useState( cache );

    useEffect( () => {
        if ( ! enabled ) {
            return undefined;
        }

        listeners.add( setData );
        load();

        return () => listeners.delete( setData );
    }, [ enabled ] );

    return enabled ? data : null;
};

/**
 * A Select `renderOption` that shows a page with its WPUF shortcodes.
 *
 * @param {Object|null} data Page data from usePages().
 *
 * @return {Function|undefined} ( option ) => node, undefined without data.
 */
export const pageOptionRenderer = ( data ) => {
    const pages = ( data && data.map && data.map.pages ) || null;

    if ( ! pages ) {
        return undefined;
    }

    return ( option ) => (
        <span className="flex w-full min-w-0 items-center gap-2">
            <span className="truncate">{ option.label }</span>
            { ( pages[ option.value ] || [] ).map( ( tag ) => (
                <code key={ tag } className="shrink-0 rounded border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 font-mono text-[11px] leading-none text-emerald-800">{ `[${ tag }]` }</code>
            ) ) }
        </span>
    );
};
