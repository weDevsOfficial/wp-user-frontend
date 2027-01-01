/**
 * The name of the directory, in the place of the page heading: edited in place
 * like the form name in the form builder, saved with the page.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, TextInput } from '@wpuf/components';
import { Check, Pencil } from 'lucide-react';

const ID = 'wpuf-ud-title';

/**
 * @param {Object}   props
 * @param {string}   props.value    Name.
 * @param {string}   [props.saved]  Saved name: an emptied field goes back to it.
 * @param {string}   [props.error]  Problem to show.
 * @param {Function} props.onChange ( name: string ) => void
 */
export default function TitleField( { value, saved, error, onChange } ) {
    const [ editing, setEditing ] = useState( false );
    // A directory without a name shows the box, so it reads as a field to fill in.
    const boxed = editing || ! value.trim() || !! error;

    // Ends the editing; the focus goes on to the pencil, not to nowhere. Without a name there is nothing to end.
    const finish = () => {
        if ( ! value.trim() && ! saved ) {
            return;
        }

        document.getElementById( ID )?.blur();
        window.requestAnimationFrame( () => document.getElementById( `${ ID }-edit` )?.focus() );
    };

    return (
        <div>
            <div className="-ml-2 flex max-w-2xl items-center gap-1">
                <div className="relative flex min-w-0 items-center">
                    <TextInput
                        id={ ID }
                        value={ value }
                        onChange={ onChange }
                        onFocus={ () => setEditing( true ) }
                        onBlur={ () => {
                            setEditing( false );

                            if ( ! value.trim() && value !== ( saved || '' ) ) {
                                onChange( saved || '' );
                            }
                        } }
                        onKeyDown={ ( event ) => 'Enter' === event.key && finish() }
                        placeholder={ __( 'Name your directory', 'wp-user-frontend' ) }
                        maxLength={ 200 }
                        aria-label={ __( 'Directory Title', 'wp-user-frontend' ) }
                        aria-invalid={ !! error }
                        aria-describedby={ error ? 'wpuf-ud-title-error' : undefined }
                        className={ `h-11 max-w-full field-sizing-content text-ellipsis px-2 text-2xl font-bold leading-8 md:text-2xl ${ value.trim() ? 'min-w-16' : 'min-w-72' } ${ boxed ? 'pr-10' : 'border-transparent bg-transparent hover:border-gray-300' }` }
                    />
                    { editing && (
                        <Button
                            variant="icon"
                            size="xs"
                            onMouseDown={ ( event ) => event.preventDefault() }
                            onClick={ finish }
                            // Tab skips it: it is gone once the field loses the focus (Enter does the same).
                            tabIndex={ -1 }
                            aria-label={ __( 'Done', 'wp-user-frontend' ) }
                            className="absolute right-2 hover:text-primary"
                        >
                            <Check size={ 18 } aria-hidden="true" />
                        </Button>
                    ) }
                </div>
                { ! boxed && (
                    <Button id={ `${ ID }-edit` } variant="icon" size="sm" onClick={ () => document.getElementById( ID )?.focus() } aria-label={ __( 'Edit the directory title', 'wp-user-frontend' ) }>
                        <Pencil size={ 16 } aria-hidden="true" />
                    </Button>
                ) }
            </div>
            { error && <p id="wpuf-ud-title-error" className="m-0 mt-1 text-xs text-red-600" role="alert">{ error }</p> }
        </div>
    );
}
