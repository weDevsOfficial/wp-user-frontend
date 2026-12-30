/**
 * About tab field icon (Pro): a Font Awesome, Lucide or Hugeicons icon from the
 * free plugin's icon list (loaded on first open) or an uploaded image (media library).
 * Value: the icon class (`fas fa-user`, `wpuf-icon-lucide-user`) or the image URL.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, IconSetTabs, Notice, SearchInput, Tabs, fetchIconSets, iconSetOf, useIconSet } from '@wpuf/components';
import { X } from 'lucide-react';

// Font Awesome; the other sets are cached by fetchIconSets().
let iconsCache = null;

const isImage = ( value ) => /^(https?:)?\/\/|^\//.test( value || '' );

/**
 * @param {Object}   props
 * @param {string}   props.id       Trigger id.
 * @param {string}   props.value    Icon class or image URL.
 * @param {string}   props.iconsUrl Font Awesome list (JSON).
 * @param {Function} props.onChange ( value ) => void
 */
export default function IconPicker( { id, value, iconsUrl, onChange } ) {
    const [ open, setOpen ] = useState( false );
    const [ tab, setTab ] = useState( 'icon' );
    const [ set, setSet ] = useState( () => iconSetOf( value ) );
    const [ term, setTerm ] = useState( '' );
    const [ icons, setIcons ] = useState( iconsCache || [] );
    const [ loadError, setLoadError ] = useState( false );
    const box = useRef( null );

    useEffect( () => {
        if ( ! open || ! iconsUrl ) {
            return;
        }

        setLoadError( false );

        if ( 'fontawesome' !== set ) {
            fetchIconSets().then( setIcons ).catch( () => setLoadError( true ) );

            return;
        }

        // Another picker loaded the list after this one mounted.
        if ( iconsCache ) {
            setIcons( iconsCache );

            return;
        }

        window.fetch( iconsUrl ).then( ( response ) => {
            if ( ! response.ok ) {
                throw new Error( String( response.status ) );
            }

            return response.json();
        } ).then( ( data ) => {
            iconsCache = data.icons || [];
            setIcons( iconsCache );
        } ).catch( () => setLoadError( true ) );
    }, [ open, iconsUrl, set ] );

    useIconSet( iconSetOf( value ) );

    useEffect( () => {
        const close = ( event ) => box.current && ! box.current.contains( event.target ) && setOpen( false );

        document.addEventListener( 'mousedown', close );

        return () => document.removeEventListener( 'mousedown', close );
    }, [] );

    const found = useMemo( () => {
        const needle = term.trim().toLowerCase();

        // `keywords` is a string in config/icons-config.json (an array in older copies).
        const ofSet = icons.filter( ( icon ) => set === iconSetOf( icon.class ) );

        return needle ? ofSet.filter( ( icon ) => `${ icon.name } ${ icon.class } ${ [].concat( icon.keywords || [] ).join( ' ' ) }`.toLowerCase().includes( needle ) ) : ofSet;
    }, [ icons, set, term ] );
    // The grid draws the first 240 matches; the count tells the real total.
    const shown = found.slice( 0, 240 );

    // Focus returns to the trigger once the picker closes or the chosen icon goes.
    const backToTrigger = () => window.requestAnimationFrame( () => document.getElementById( id )?.focus() );

    const upload = () => {
        const frame = window.wp?.media?.( {
            title: __( 'Select Icon Image', 'wp-user-frontend' ),
            button: { text: __( 'Use as Icon', 'wp-user-frontend' ) },
            library: { type: 'image' },
            multiple: false,
        } );

        frame?.on( 'select', () => {
            const image = frame.state().get( 'selection' ).first().toJSON();

            onChange( image.sizes?.thumbnail?.url || image.url );
            setOpen( false );
            backToTrigger();
        } );
        frame?.open();
    };

    return (
        <div
            ref={ box }
            className="relative"
            onKeyDown={ ( event ) => {
                if ( 'Escape' === event.key && open ) {
                    event.stopPropagation();
                    setOpen( false );
                    backToTrigger();
                }
            } }
        >
            <div className="flex items-center gap-2">
                <button
                    id={ id }
                    type="button"
                    onClick={ () => setOpen( ! open ) }
                    aria-expanded={ open }
                    className="flex h-9 min-w-0 flex-1 cursor-pointer items-center gap-2 rounded-md border border-solid border-gray-300 bg-white px-3 text-left text-sm text-gray-900 hover:border-gray-400"
                >
                    { value && ( isImage( value ) ? <img src={ value } alt="" className="size-4 object-contain" /> : <i className={ value } aria-hidden="true" /> ) }
                    <span className={ `truncate ${ value ? '' : 'text-gray-400' }` }>
                        { value ? ( isImage( value ) ? __( 'Custom image', 'wp-user-frontend' ) : value ) : __( 'Select an icon or upload an image', 'wp-user-frontend' ) }
                    </span>
                </button>
                { value && (
                    <button type="button" onClick={ () => {
                        onChange( '' );
                        backToTrigger();
                    } } className="cursor-pointer border-0 bg-transparent p-1 text-gray-400 hover:text-gray-700" aria-label={ __( 'Remove icon', 'wp-user-frontend' ) }>
                        <X size={ 16 } aria-hidden="true" />
                    </button>
                ) }
            </div>
            { open && (
                <div className="absolute z-40 mt-1 w-full min-w-72 rounded-md border border-solid border-gray-200 bg-white p-3 shadow-lg">
                    <Tabs
                        variant="segmented"
                        tabs={ [ { id: 'icon', label: __( 'Select Icon', 'wp-user-frontend' ) }, { id: 'image', label: __( 'Upload Image', 'wp-user-frontend' ) } ] }
                        value={ tab }
                        onChange={ setTab }
                        label={ __( 'Icon source', 'wp-user-frontend' ) }
                    />
                    { 'icon' === tab ? (
                        <div className="mt-3">
                            <div className="mb-2"><IconSetTabs value={ set } onChange={ setSet } /></div>
                            <SearchInput value={ term } onChange={ setTerm } placeholder={ __( 'Search icons…', 'wp-user-frontend' ) } className="w-full" />
                            { /* The list did not load: say so (opening the picker again retries) instead of "0 icons found". */ }
                            { loadError && (
                                <Notice tone="error" className="mt-2" role="alert">
                                    { __( 'The icon list could not be loaded. Close the picker and open it again to retry, or upload an image.', 'wp-user-frontend' ) }
                                </Notice>
                            ) }
                            <p className="m-0 mt-2 text-xs text-gray-500" aria-live="polite">
                                { /* translators: %d: number of icons */ }
                                { sprintf( _n( '%d icon found', '%d icons found', found.length, 'wp-user-frontend' ), found.length ) }
                            </p>
                            <div className="mt-2 grid max-h-56 grid-cols-6 gap-1 overflow-auto">
                                { shown.map( ( icon ) => (
                                    <button
                                        key={ icon.class }
                                        type="button"
                                        title={ icon.name }
                                        aria-label={ icon.name }
                                        onClick={ () => {
                                            onChange( icon.class );
                                            setOpen( false );
                                            backToTrigger();
                                        } }
                                        className={ `flex aspect-square cursor-pointer items-center justify-center rounded border border-solid text-gray-700 hover:border-primary hover:text-primary ${ value === icon.class ? 'border-primary bg-primary/5 text-primary' : 'border-gray-100 bg-white' }` }
                                    >
                                        <i className={ icon.class } aria-hidden="true" />
                                    </button>
                                ) ) }
                            </div>
                        </div>
                    ) : (
                        <div className="mt-3 flex items-center gap-3">
                            { isImage( value ) && <img src={ value } alt="" className="size-10 rounded border border-solid border-gray-200 object-contain" /> }
                            <Button variant="secondary" onClick={ upload }>{ isImage( value ) ? __( 'Replace', 'wp-user-frontend' ) : __( 'Upload Image', 'wp-user-frontend' ) }</Button>
                        </div>
                    ) }
                </div>
            ) }
        </div>
    );
}
