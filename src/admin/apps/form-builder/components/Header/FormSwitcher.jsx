/**
 * The builder header's form switcher, also on a post form's Overview and
 * Submissions pages (no builder store needed).
 *
 * @since WPUF_SINCE
 */
import { useState, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger, Input, cn } from '@wedevs/plugin-ui';
import { Check, ChevronDown, Search } from 'lucide-react';
import { getRouteQuery, inApp } from '../../../../app/client';

/**
 * Builder URL of another form of the same type: its app route in the admin
 * app, else its builder page. The store's form type is the post type.
 *
 * @param {string} formType Form post type (`wpuf_forms`, `wpuf_profile`).
 * @param {number} id       Form ID.
 *
 * @return {string} URL.
 */
const formEditUrl = ( formType, id ) => {
    const profile = 'wpuf_profile' === formType || 'profile' === formType;

    // Another form opens on the same builder tab and settings section.
    const query = getRouteQuery();
    const keep = 'settings' === query.tab ? `tab=settings${ query.section ? `&section=${ encodeURIComponent( query.section ) }` : '' }` : '';

    if ( inApp() ) {
        return `#/${ profile ? 'registration' : 'post' }-forms/${ id }/edit${ keep ? `?${ keep }` : '' }`;
    }

    return `admin.php?page=wpuf-${ profile ? 'profile' : 'post' }-forms&action=edit&id=${ id }${ keep ? `&${ keep }` : '' }`;
};

/**
 * The builder's form switcher: plugin-ui's DropdownMenu with the forms of the
 * same type, the open one checked; a search box once the list is long.
 *
 * @param {Object} props
 * @param {Array}  props.forms    [{ id, title }].
 * @param {number} props.current  Open form id.
 * @param {string} props.formType Form post type.
 * @param {Function} [props.urlOf] ( id ) => URL of another form (default: its builder, same tab).
 */
export default function FormSwitcher( { forms, current, formType, urlOf } ) {
    const [ search, setSearch ] = useState( '' );
    const shown = useMemo( () => {
        const term = search.trim().toLowerCase();

        return term ? forms.filter( ( form ) => String( form.title || '' ).toLowerCase().includes( term ) ) : forms;
    }, [ forms, search ] );

    return (
        <DropdownMenu onOpenChange={ ( open ) => ! open && setSearch( '' ) }>
            <DropdownMenuTrigger
                aria-label={ __( 'Switch form', 'wp-user-frontend' ) }
                className="inline-flex size-8 shrink-0 items-center justify-center rounded-md border-0 bg-transparent p-0 text-gray-500 cursor-pointer hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary/30 data-popup-open:bg-gray-100 [&[data-popup-open]>svg]:rotate-180"
            >
                <ChevronDown className="size-4 transition-transform" aria-hidden="true" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-72 max-w-[calc(100vw-2rem)] p-1 bg-white rounded-lg shadow-lg ring-1 ring-black/5 border-0">
                { forms.length > 8 && (
                    <div
                        className="relative mb-1 p-1"
                        // Typing goes to the box, not the menu's type-ahead; Escape / Tab / arrows still reach the menu.
                        onKeyDown={ ( event ) => ! [ 'Escape', 'Tab', 'ArrowDown', 'ArrowUp' ].includes( event.key ) && event.stopPropagation() }
                    >
                        <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-gray-400" aria-hidden="true" />
                        <Input
                            type="search"
                            value={ search }
                            onChange={ ( event ) => setSearch( event.target.value ) }
                            placeholder={ __( 'Search forms…', 'wp-user-frontend' ) }
                            aria-label={ __( 'Search forms', 'wp-user-frontend' ) }
                            className="h-8 pl-8 text-sm"
                        />
                    </div>
                ) }
                <div className="max-h-80 overflow-y-auto">
                    { shown.map( ( form ) => {
                        const active = Number( form.id ) === Number( current );

                        return (
                            <DropdownMenuItem
                                key={ form.id }
                                onClick={ () => {
                                    if ( ! active ) {
                                        window.location.assign( urlOf ? urlOf( form.id ) : formEditUrl( formType, form.id ) );
                                    }
                                } }
                                className={ cn( 'flex w-full items-center gap-2 rounded-md px-2 py-2 text-sm cursor-pointer data-highlighted:bg-gray-100 data-highlighted:text-gray-900', active ? 'font-medium text-gray-900' : 'text-gray-700' ) }
                            >
                                <span className="min-w-0 flex-1 truncate">{ form.title || __( '(no title)', 'wp-user-frontend' ) }</span>
                                <span className="shrink-0 text-xs text-gray-400">#{ form.id }</span>
                                { active && <Check className="size-4 shrink-0 text-primary" aria-hidden="true" /> }
                            </DropdownMenuItem>
                        );
                    } ) }
                    { ! shown.length && <p className="m-0 px-2 py-3 text-center text-sm text-gray-500">{ __( 'No forms found', 'wp-user-frontend' ) }</p> }
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
