/**
 * "Exclude specific users": search users (core `wp/v2/users`, 2+ letters,
 * after a pause) and keep the picked ones as chips. Stored as develop's
 * `{ id, name, username, avatar }` objects.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { SearchInput } from '@wpuf/components';
import { X } from 'lucide-react';

/**
 * @param {Object}   props
 * @param {string}   props.id       Input id.
 * @param {Object[]} props.value    Picked users.
 * @param {Function} props.onChange ( users ) => void
 */
export default function UserPicker( { id, value = [], onChange } ) {
    const [ term, setTerm ] = useState( '' );
    const [ results, setResults ] = useState( [] );
    const [ state, setState ] = useState( 'idle' );
    const listId = useId();
    const box = useRef( null );
    const picked = Array.isArray( value ) ? value : [];

    useEffect( () => {
        if ( term.trim().length < 2 ) {
            setResults( [] );
            setState( 'idle' );

            return undefined;
        }

        const controller = new window.AbortController();
        const timer = setTimeout( () => {
            setState( 'loading' );
            request( restPath( 'wp/v2', 'users', { search: term.trim(), per_page: 10, _fields: 'id,name,slug,avatar_urls' } ), { signal: controller.signal } )
                .then( ( users ) => {
                    setResults( users || [] );
                    setState( 'done' );
                } )
                .catch( () => ! controller.signal.aborted && setState( 'done' ) );
        }, 300 );

        return () => {
            clearTimeout( timer );
            controller.abort();
        };
    }, [ term ] );

    // Close the results on a click outside.
    useEffect( () => {
        const close = ( event ) => box.current && ! box.current.contains( event.target ) && setState( 'idle' );

        document.addEventListener( 'mousedown', close );

        return () => document.removeEventListener( 'mousedown', close );
    }, [] );

    const add = ( user ) => {
        if ( ! picked.some( ( item ) => Number( item.id ) === user.id ) ) {
            onChange( [ ...picked, { id: user.id, name: user.name, username: user.slug, avatar: user.avatar_urls?.[ 48 ] || '' } ] );
        }

        setTerm( '' );
        focusSearch();
    };

    // The chosen row or chip unmounts: keep the keyboard in the search box.
    const focusSearch = () => window.requestAnimationFrame( () => document.getElementById( id )?.focus() );

    const open = 'idle' !== state && term.trim().length >= 2;

    return (
        <div
            ref={ box }
            className="relative"
            onKeyDown={ ( event ) => {
                if ( 'Escape' === event.key && open ) {
                    event.stopPropagation();
                    setState( 'idle' );
                }
            } }
        >
            <SearchInput
                id={ id }
                value={ term }
                onChange={ setTerm }
                placeholder={ __( 'Search users by name, username or email…', 'wp-user-frontend' ) }
                aria-expanded={ open }
                aria-controls={ listId }
                className="w-full"
            />
            { open && (
                <ul id={ listId } aria-label={ __( 'Matching users', 'wp-user-frontend' ) } className="absolute z-30 m-0 mt-1 max-h-64 w-full list-none overflow-auto rounded-md border border-solid border-gray-200 bg-white p-1 shadow-lg">
                    { 'loading' === state && <li className="px-3 py-2 text-sm text-gray-500">{ __( 'Searching…', 'wp-user-frontend' ) }</li> }
                    { 'done' === state && ! results.length && <li className="px-3 py-2 text-sm text-gray-500">{ __( 'No users found', 'wp-user-frontend' ) }</li> }
                    { 'done' === state && results.map( ( user ) => (
                        <li key={ user.id }>
                            <button type="button" onClick={ () => add( user ) } className="flex w-full cursor-pointer items-center gap-3 rounded border-0 bg-transparent px-2 py-1.5 text-left hover:bg-gray-50 focus-visible:bg-gray-50">
                                { user.avatar_urls?.[ 48 ] && <img src={ user.avatar_urls[ 48 ] } alt="" className="size-7 rounded-full" /> }
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-medium text-gray-900">{ user.name }</span>
                                    <span className="block truncate text-xs text-gray-500">@{ user.slug }</span>
                                </span>
                            </button>
                        </li>
                    ) ) }
                </ul>
            ) }
            { picked.length > 0 && (
                <div className="mt-3 flex flex-wrap gap-2">
                    { picked.map( ( user ) => (
                        <span key={ user.id } className="inline-flex items-center gap-1.5 rounded-full border border-solid border-gray-200 bg-gray-50 py-1 pl-1.5 pr-1.5 text-xs font-medium text-gray-700">
                            { user.avatar ? <img src={ user.avatar } alt="" className="size-5 rounded-full" /> : null }
                            { user.name || `#${ user.id }` }
                            <button
                                type="button"
                                onClick={ () => {
                                    onChange( picked.filter( ( item ) => item.id !== user.id ) );
                                    focusSearch();
                                } }
                                className="inline-flex cursor-pointer items-center rounded-full border-0 bg-transparent p-0.5 text-gray-500 hover:bg-gray-200 hover:text-gray-900"
                                /* translators: %s: user name */
                                aria-label={ sprintf( __( 'Remove %s', 'wp-user-frontend' ), user.name || user.id ) }
                            >
                                <X size={ 12 } aria-hidden="true" />
                            </button>
                        </span>
                    ) ) }
                </div>
            ) }
        </div>
    );
}
