/**
 * The image of the default cover, from the media library. Stored as the
 * attachment id, so the page gets a size that fits.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wpuf/components';

/**
 * @param {Object}   props
 * @param {string}   props.id       Id of the button.
 * @param {number}   props.value    Attachment id, 0 for none.
 * @param {Function} props.onChange ( id ) => void.
 */
export default function CoverImage( { id, value, onChange } ) {
    const [ url, setUrl ] = useState( '' );

    useEffect( () => {
        let current = true;
        const attachment = value ? window.wp?.media?.attachment( value ) : null;

        setUrl( '' );
        attachment?.fetch().then( () => current && setUrl( attachment.get( 'sizes' )?.medium?.url || attachment.get( 'url' ) || '' ) );

        return () => {
            current = false;
        };
    }, [ value ] );

    const choose = () => {
        const frame = window.wp?.media?.( {
            title: __( 'Default Cover', 'wp-user-frontend' ),
            button: { text: __( 'Use this image', 'wp-user-frontend' ) },
            library: { type: 'image' },
            multiple: false,
        } );

        frame?.on( 'select', () => onChange( frame.state().get( 'selection' ).first().id ) );
        frame?.open();
    };

    // The Remove button goes with the image: the focus moves to the one that stays.
    const remove = () => {
        onChange( 0 );
        document.getElementById( id )?.focus();
    };

    return (
        <>
            { url && <img src={ url } alt={ __( 'Default cover', 'wp-user-frontend' ) } className="h-24 w-72 rounded-md border border-solid border-gray-200 object-cover" /> }
            <div className="flex gap-3">
                <Button id={ id } variant="secondary" onClick={ choose }>
                    { value ? __( 'Change Image', 'wp-user-frontend' ) : __( 'Choose Image', 'wp-user-frontend' ) }
                </Button>
                { !! value && <Button variant="link" onClick={ remove }>{ __( 'Remove', 'wp-user-frontend' ) }</Button> }
            </div>
        </>
    );
}
