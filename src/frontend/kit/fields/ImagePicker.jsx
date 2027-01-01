/**
 * The Image Upload field's picker ("Choose from your images", wpuf-pro#1990):
 * a native <dialog> listing the logged-in user's OWN images, unattached or on
 * their own posts (`GET /uploads/library`; the server decides what is listed,
 * never the browser). Search, "Load more", and a selection limited to the
 * room left in the field; images over the size limit or already in the field
 * cannot be chosen.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getLibrary } from '../api';
import { Button, EmptyState, IconButton, Input, Spinner } from '../ui';
import { Check, Image, X } from '../icons';

/**
 * @param {Object}   props
 * @param {boolean}  props.open     Shown.
 * @param {number}   props.formId   Form id.
 * @param {string}   props.field    Field name.
 * @param {number}   props.room     How many more images the field takes.
 * @param {string[]} props.have     Ids already in the field.
 * @param {number}   props.maxSize  Size limit in bytes.
 * @param {Function} props.onSelect Called with the chosen library items.
 * @param {Function} props.onClose  Called on Cancel, Escape or a click outside.
 */
export default function ImagePicker( { open, formId, field, room, have, maxSize, onSelect, onClose } ) {
    const dialog = useRef( null );
    const [ items, setItems ] = useState( [] );
    const [ page, setPage ] = useState( 1 );
    const [ pages, setPages ] = useState( 0 );
    const [ search, setSearch ] = useState( '' );
    const [ loading, setLoading ] = useState( false );
    const [ failed, setFailed ] = useState( '' );
    const [ chosen, setChosen ] = useState( [] );
    const sentinel = useRef( null );
    const list = useRef( null );

    useEffect( () => {
        const node = dialog.current;

        if ( ! node ) {
            return;
        }

        if ( open && ! node.open ) {
            setChosen( [] );
            node.showModal();
        } else if ( ! open && node.open ) {
            node.close();
        }
    }, [ open ] );

    // First page on open and on each search (typed text settles for 300 ms first).
    useEffect( () => {
        if ( ! open ) {
            return undefined;
        }

        const timer = window.setTimeout( () => load( 1, true ), search ? 300 : 0 );

        return () => window.clearTimeout( timer );
    }, [ open, search ] ); // eslint-disable-line react-hooks/exhaustive-deps

    const load = async ( next, fresh ) => {
        setLoading( true );
        setFailed( '' );

        try {
            const result = await getLibrary( formId, field, next, search );

            setItems( ( list ) => ( fresh ? result.items : [ ...list, ...result.items ] ) );
            setPage( next );
            setPages( result.pages );
        } catch ( error ) {
            setFailed( error?.message || __( 'Your images could not be loaded.', 'wp-user-frontend' ) );
        }

        setLoading( false );
    };

    // Many images: the next page loads as the list scrolls near its end ("Load more" stays for keyboards).
    useEffect( () => {
        const node = sentinel.current;

        if ( ! open || ! node || loading || page >= pages || ! window.IntersectionObserver ) {
            return undefined;
        }

        const watcher = new window.IntersectionObserver( ( entries ) => {
            if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
                watcher.disconnect();
                load( page + 1, false );
            }
        }, { root: list.current, rootMargin: '200px' } );

        watcher.observe( node );

        return () => watcher.disconnect();
    }, [ open, loading, page, pages, items.length ] ); // eslint-disable-line react-hooks/exhaustive-deps

    const blocked = ( item ) => {
        if ( have.includes( String( item.id ) ) ) {
            return __( 'In this field', 'wp-user-frontend' );
        }

        return item.size > maxSize ? __( 'Too big', 'wp-user-frontend' ) : '';
    };

    const toggle = ( item ) => {
        setChosen( ( list ) => {
            if ( list.some( ( entry ) => entry.id === item.id ) ) {
                return list.filter( ( entry ) => entry.id !== item.id );
            }

            // One image left: a click swaps the choice.
            if ( 1 === room ) {
                return [ item ];
            }

            return list.length >= room ? list : [ ...list, item ];
        } );
    };

    return (
        <dialog
            ref={ dialog }
            className="wpuf-image-picker w-[min(760px,calc(100vw-32px))] max-w-none max-h-[min(86vh,760px)] m-auto p-0 overflow-hidden border-0 rounded-fe-lg bg-fe-surface text-fe-text shadow-fe backdrop:bg-black/40"
            aria-labelledby={ `wpuf-image-picker-title-${ field }` }
            onCancel={ ( event ) => {
                event.preventDefault();
                onClose();
            } }
            onClick={ ( event ) => event.target === dialog.current && onClose() }
        >
            { open && (
                <div className="flex flex-col max-h-[min(86vh,760px)]">
                    <header className="flex flex-none items-center gap-3 px-5 py-4 border-b border-fe-border">
                        <h2 id={ `wpuf-image-picker-title-${ field }` } className="m-0 text-[16px] font-semibold">{ __( 'Choose from your images', 'wp-user-frontend' ) }</h2>
                        <IconButton className="ml-auto" size="sm" label={ __( 'Close', 'wp-user-frontend' ) } onClick={ onClose }>
                            <X size={ 18 } aria-hidden="true" />
                        </IconButton>
                    </header>

                    <div className="flex-none px-5 pt-4">
                        <Input
                            type="search"
                            value={ search }
                            placeholder={ __( 'Search your images', 'wp-user-frontend' ) }
                            aria-label={ __( 'Search your images', 'wp-user-frontend' ) }
                            onChange={ ( event ) => setSearch( event.target.value ) }
                        />
                    </div>

                    <div ref={ list } className="flex-1 min-h-[220px] overflow-y-auto px-5 py-4">
                        { failed && <p className="m-0 mb-3 text-fe-danger text-[14px]" role="alert">{ failed }</p> }

                        { ! loading && ! failed && ! items.length && (
                            <EmptyState
                                icon={ Image }
                                size="compact"
                                title={ search ? __( 'No images match your search', 'wp-user-frontend' ) : __( 'You have no images yet', 'wp-user-frontend' ) }
                                description={ __( 'Images you upload in your posts show up here.', 'wp-user-frontend' ) }
                            />
                        ) }

                        { items.length > 0 && (
                            <ul className="grid grid-cols-[repeat(auto-fill,minmax(112px,1fr))] gap-3 m-0 p-0 list-none">
                                { items.map( ( item ) => {
                                    const reason = blocked( item );
                                    const selected = chosen.some( ( entry ) => entry.id === item.id );

                                    return (
                                        <li key={ item.id } className="m-0">
                                            <button
                                                type="button"
                                                className={ `wpuf-image-picker__item relative block w-full aspect-square p-0 overflow-hidden rounded-fe bg-fe-soft border-2 ${ selected ? 'border-fe-primary' : 'border-transparent' } ${ reason ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer hover:border-fe-border' }` }
                                                aria-pressed={ selected }
                                                disabled={ !! reason }
                                                title={ reason || item.title }
                                                onClick={ () => toggle( item ) }
                                            >
                                                <img src={ item.thumb } alt={ item.title } loading="lazy" decoding="async" width="150" height="150" className="block w-full h-full object-cover" />
                                                { selected && (
                                                    <span className="absolute top-1.5 right-1.5 inline-flex p-1 rounded-full bg-fe-primary text-white" aria-hidden="true">
                                                        <Check size={ 14 } />
                                                    </span>
                                                ) }
                                                { reason && <span className="absolute left-1.5 bottom-1.5 px-1.5 py-0.5 rounded-fe bg-fe-surface text-[11px] text-fe-muted">{ reason }</span> }
                                            </button>
                                            <span className="block mt-1 overflow-hidden text-[12px] text-fe-muted whitespace-nowrap text-ellipsis" aria-hidden="true">{ item.title }</span>
                                        </li>
                                    );
                                } ) }
                            </ul>
                        ) }

                        { loading && (
                            <div className="flex justify-center py-6"><Spinner /></div>
                        ) }

                        { page < pages && <div ref={ sentinel } aria-hidden="true" className="h-px" /> }

                        { ! loading && page < pages && (
                            <div className="flex justify-center pt-4">
                                <Button variant="secondary" size="sm" onClick={ () => load( page + 1, false ) }>{ __( 'Load more', 'wp-user-frontend' ) }</Button>
                            </div>
                        ) }
                    </div>

                    <footer className="flex flex-none items-center gap-3 px-5 py-3 border-t border-fe-border">
                        <span className="text-fe-muted text-[13px]" role="status">
                            { sprintf(
                                /* translators: 1: images chosen, 2: images the field still takes */
                                __( '%1$d of %2$d chosen', 'wp-user-frontend' ),
                                chosen.length,
                                room
                            ) }
                        </span>
                        <Button variant="secondary" className="ml-auto" onClick={ onClose }>{ __( 'Cancel', 'wp-user-frontend' ) }</Button>
                        <Button disabled={ ! chosen.length } onClick={ () => onSelect( chosen ) }>{ __( 'Use selected', 'wp-user-frontend' ) }</Button>
                    </footer>
                </div>
            ) }
        </dialog>
    );
}
