/**
 * Change the profile photo and the cover photo from the profile hero (Pro,
 * `profile.photos_editable`), on the account page and the dashboard: hover
 * or focus the avatar or the cover band, pick an image, it uploads to
 * `wpuf/v1/account/avatar|cover` with progress; Remove goes back to
 * Gravatar / initials or the plain band. The page gets the fresh profile
 * through `onChange`. Without Pro the hero only shows the photos.
 *
 * @since WPUF_SINCE
 */
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import * as api from '../api';
import { Camera, ImageUp, Trash2 } from '../icons';
import confirmDialog, { alertDialog } from '../ui/dialog';
import { Button } from './primitives';
import cn from '../ui/cn';

// Shown on hover and focus of the photo (always on touch screens: the remove button).
const REVEAL = 'transition-opacity duration-150 ease-[ease] group-hover/photo:opacity-100 group-focus-within/photo:opacity-100 focus-visible:outline-none focus-visible:shadow-fe-focus';

const ROUTES = { avatar: '/account/avatar', cover: '/account/cover' };

/**
 * One photo's upload / remove state and actions.
 *
 * @param {string}   kind       avatar|cover
 * @param {Function} setProfile Called with the fresh profile.
 * @return {Object} { input, pick, onFile, remove, busy, progress }
 */
function usePhoto( kind, setProfile = () => {} ) {
    const input = useRef( null );
    const [ busy, setBusy ] = useState( false );
    const [ progress, setProgress ] = useState( 0 );

    const fail = ( error ) => alertDialog( { html: ( error && error.message ) || __( 'The photo could not be saved.', 'wp-user-frontend' ) } );

    const onFile = async ( event ) => {
        const file = event.target.files && event.target.files[ 0 ];

        event.target.value = '';

        if ( ! file ) {
            return;
        }

        setBusy( true );
        setProgress( 0 );

        try {
            const response = await api.uploadFile( ROUTES[ kind ], file, {}, setProgress );

            setProfile( response.profile );
        } catch ( error ) {
            fail( error );
        } finally {
            setBusy( false );
        }
    };

    const remove = async () => {
        const ok = await confirmDialog( {
            title: 'cover' === kind ? __( 'Remove the cover photo?', 'wp-user-frontend' ) : __( 'Remove the profile photo?', 'wp-user-frontend' ),
            confirmText: __( 'Remove', 'wp-user-frontend' ),
        } );

        if ( ! ok ) {
            return;
        }

        setBusy( true );

        try {
            const response = await ( 'cover' === kind ? api.deleteCover() : api.deleteAvatar() );

            setProfile( response.profile );
        } catch ( error ) {
            fail( error );
        } finally {
            setBusy( false );
        }
    };

    return { input, pick: () => input.current && input.current.click(), onFile, remove, busy, progress };
}

/**
 * @param {Object} props
 * @param {string} props.kind     avatar|cover
 * @param {Object} props.photo    usePhoto() result
 * @param {string} props.label    Accessible name of the file input
 */
function FileInput( { kind, photo, label } ) {
    return (
        <input
            ref={ photo.input }
            type="file"
            accept="image/png,image/jpeg,image/gif,image/webp"
            className="wpuf-sr-only"
            tabIndex={ -1 }
            aria-label={ label }
            data-wpuf-photo-input={ kind }
            onChange={ photo.onFile }
        />
    );
}

/**
 * The avatar with its hover / focus overlay.
 *
 * @param {Object}   props
 * @param {Object}   props.person     Profile
 * @param {Function} [props.onChange] Called with the fresh profile
 * @param {*}        props.children   The avatar
 */
export function AvatarPhoto( { person, onChange, children } ) {
    const photo = usePhoto( 'avatar', onChange );

    if ( ! person.photos_editable ) {
        return children;
    }

    return (
        <div className={ cn( 'wpuf-profile-photo group/photo relative flex-none -mt-10 rounded-[999px]', photo.busy && 'is-busy' ) }>
            { children }
            <button type="button" className={ cn( 'wpuf-profile-photo__change absolute inset-1 flex flex-col items-center justify-center gap-0.5 p-0 border-none border-current rounded-[999px] bg-[rgba(17,24,39,0.8)] bg-none text-white [font-family:inherit] text-[12px] font-semibold leading-[inherit] cursor-pointer', REVEAL, photo.busy ? 'opacity-100' : 'opacity-0' ) } onClick={ photo.pick } disabled={ photo.busy } aria-label={ __( 'Change profile photo', 'wp-user-frontend' ) }>
                <Camera size={ 20 } aria-hidden="true" />
                <span className="wpuf-profile-photo__text">{ photo.busy ? `${ Math.round( photo.progress * 100 ) }%` : __( 'Change', 'wp-user-frontend' ) }</span>
            </button>
            { person.avatar?.custom && ! photo.busy && (
                <button type="button" className={ cn( 'wpuf-profile-photo__remove absolute right-0.5 bottom-0.5 inline-flex items-center justify-center size-7 p-0 border border-fe-border rounded-[999px] bg-fe-surface bg-none text-fe-danger cursor-pointer opacity-0 [@media(hover:none)]:opacity-100', REVEAL ) } onClick={ photo.remove } aria-label={ __( 'Remove profile photo', 'wp-user-frontend' ) } title={ __( 'Remove profile photo', 'wp-user-frontend' ) }>
                    <Trash2 size={ 14 } aria-hidden="true" />
                </button>
            ) }
            <FileInput kind="avatar" photo={ photo } label={ __( 'Profile photo', 'wp-user-frontend' ) } />
        </div>
    );
}

/**
 * The cover band's change / remove buttons (top right, shown on hover / focus).
 *
 * @param {Object}   props
 * @param {Object}   props.person     Profile
 * @param {Function} [props.onChange] Called with the fresh profile
 */
export function CoverPhotoActions( { person, onChange } ) {
    const photo = usePhoto( 'cover', onChange );

    if ( ! person.photos_editable ) {
        return null;
    }

    return (
        <div className={ cn( 'wpuf-profile-cover__actions absolute top-3 right-3 flex gap-2 transition-opacity duration-150 ease-[ease] group-hover/hero:opacity-100 focus-within:opacity-100 [@media(hover:none)]:opacity-100', photo.busy ? 'is-busy opacity-100' : 'opacity-0' ) }>
            <Button variant="secondary" size="sm" onClick={ photo.pick } disabled={ photo.busy }>
                <ImageUp size={ 14 } aria-hidden="true" />
                { photo.busy ? `${ Math.round( photo.progress * 100 ) }%` : ( person.cover?.url ? __( 'Change cover', 'wp-user-frontend' ) : __( 'Add cover', 'wp-user-frontend' ) ) }
            </Button>
            { person.cover?.url && ! photo.busy && (
                <Button variant="secondary" size="sm" onClick={ photo.remove } aria-label={ __( 'Remove cover photo', 'wp-user-frontend' ) } title={ __( 'Remove cover photo', 'wp-user-frontend' ) }>
                    <Trash2 size={ 14 } aria-hidden="true" />
                </Button>
            ) }
            <FileInput kind="cover" photo={ photo } label={ __( 'Cover photo', 'wp-user-frontend' ) } />
        </div>
    );
}
