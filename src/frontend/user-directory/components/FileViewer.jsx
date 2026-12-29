/**
 * The file viewer (after FlyHR's document viewer): a modal that previews an
 * image, PDF, text, video or audio file in place, else a card with the
 * file's type; header with the name and size, footer with "Open in new tab"
 * and Download. Arrow keys and the side buttons step through the files of
 * the open list. A native <dialog>: focus stays inside, Escape and the
 * backdrop close it, focus returns to the file that opened it.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

import { fileKind } from '../fileKinds';

const { ChevronLeft, ChevronRight, Download, ExternalLink, File, FileAudio, FileText, FileVideoCamera, Image, X } = icons;

const ICONS = { image: Image, pdf: FileText, text: FileText, video: FileVideoCamera, audio: FileAudio, other: File };

function Preview( { file, kind } ) {
    switch ( kind ) {
        case 'image':
            return <img className="wpuf-ud-viewer__image max-w-full max-h-full rounded-fe object-contain" src={ file.url } alt={ file.name } />;
        case 'pdf':
            return <iframe className="wpuf-ud-viewer__frame w-full h-full border border-[color:var(--wpuf-ud-line)] rounded-fe bg-white" src={ file.url } title={ file.name } />;
        case 'text':
            // Sandboxed: an uploaded .html / .xml must not run script on the site's origin.
            return <iframe className="wpuf-ud-viewer__frame w-full h-full border border-[color:var(--wpuf-ud-line)] rounded-fe bg-white" src={ file.url } title={ file.name } sandbox="" />;
        case 'video':
            // eslint-disable-next-line jsx-a11y/media-has-caption -- members' uploads carry no captions.
            return <video className="wpuf-ud-viewer__media max-w-full max-h-full rounded-fe object-contain" src={ file.url } controls />;
        case 'audio':
            return (
                <div className="wpuf-ud-viewer__card flex flex-col items-center gap-4 text-[color:var(--wpuf-ud-faint)] text-center [&_p]:m-0 [&_p]:text-[14px]">
                    <FileAudio size={ 48 } aria-hidden="true" />
                    { /* eslint-disable-next-line jsx-a11y/media-has-caption -- members' uploads carry no captions. */ }
                    <audio src={ file.url } controls />
                </div>
            );
        default: {
            const Icon = ICONS.other;

            return (
                <div className="wpuf-ud-viewer__card flex flex-col items-center gap-4 text-[color:var(--wpuf-ud-faint)] text-center [&_p]:m-0 [&_p]:text-[14px]">
                    <Icon size={ 48 } aria-hidden="true" />
                    <p>{ __( 'No preview is available for this file.', 'wp-user-frontend' ) }</p>
                </div>
            );
        }
    }
}

/**
 * @param {Object}   props
 * @param {Object[]} props.files   The open list ({ id, name, url, mime?, ext?, size? }).
 * @param {number}   props.index   The shown file (-1: closed).
 * @param {Function} props.onIndex ( index ) => void
 * @param {Function} props.onClose Close.
 */
export default function FileViewer( { files, index, onIndex, onClose } ) {
    const dialog = useRef( null );
    const opener = useRef( null );
    const panel = useRef( null );
    const file = files[ index ];
    const open = !! file;

    useEffect( () => {
        const node = dialog.current;

        if ( ! node ) {
            return;
        }

        if ( open && ! node.open ) {
            opener.current = node.ownerDocument.activeElement;
            node.showModal();
            // The panel takes the first focus (not Close, whose ring would show on a mouse open).
            panel.current?.focus();
        } else if ( ! open && node.open ) {
            node.close();
        }
    }, [ open ] );

    // Focus back on the file that opened the viewer.
    const close = () => {
        onClose();
        window.requestAnimationFrame( () => opener.current?.focus?.() );
    };

    const step = ( by ) => files.length > 1 && onIndex( ( index + by + files.length ) % files.length );

    const kind = file ? fileKind( file ) : 'other';
    const Icon = ICONS[ kind ];

    return (
        <dialog
            ref={ dialog }
            className="wpuf-ud-viewer w-[min(1024px,calc(100vw-32px))] max-w-none h-[min(90vh,900px)] max-h-none m-auto p-0 overflow-hidden [border:0] rounded-fe-lg bg-[color:var(--wpuf-ud-surface)] shadow-[0_20px_50px_rgba(0,0,0,0.25)] text-[color:var(--wpuf-ud-text)] backdrop:bg-[rgba(17,24,39,0.6)]"
            aria-label={ file?.name }
            onCancel={ ( event ) => {
                event.preventDefault();
                close();
            } }
            onClick={ ( event ) => event.target === dialog.current && close() }
            onKeyDown={ ( event ) => {
                // Arrow keys seek inside a player or move a caret: leave them there.
                if ( event.target.closest?.( 'video, audio, input, textarea, select' ) ) {
                    return;
                }

                if ( 'ArrowRight' === event.key ) {
                    step( 1 );
                } else if ( 'ArrowLeft' === event.key ) {
                    step( -1 );
                }
            } }
        >
            { file && (
                <div ref={ panel } className="wpuf-ud-viewer__panel outline-none flex flex-col h-full" tabIndex={ -1 }>
                    <header className="wpuf-ud-viewer__head flex flex-none items-center gap-2.5 py-3.5 pr-4 pl-5 border-b border-b-[color:var(--wpuf-ud-line)] text-[color:var(--wpuf-ud-primary)]">
                        <Icon size={ 18 } aria-hidden="true" />
                        <h2 className="wpuf-ud-viewer__title min-w-0 m-0 overflow-hidden text-[color:var(--wpuf-ud-text)] text-[16px] font-semibold whitespace-nowrap text-ellipsis">{ file.name }</h2>
                        { file.size && <span className="wpuf-ud-viewer__size flex-none text-[color:var(--wpuf-ud-faint)] text-[12px]">{ file.size }</span> }
                        { files.length > 1 && (
                            /* translators: 1: file number, 2: number of files */
                            <span className="wpuf-ud-viewer__count flex-none text-[color:var(--wpuf-ud-faint)] text-[12px]">{ sprintf( __( '%1$d of %2$d', 'wp-user-frontend' ), index + 1, files.length ) }</span>
                        ) }
                        <button type="button" className="wpuf-ud-viewer__close inline-flex ml-auto p-1.5 [border:0] rounded-[var(--wpuf-ud-own-radius-sm,6px)] [background:none]! text-[color:var(--wpuf-ud-faint)]! cursor-pointer hover:bg-[color:var(--wpuf-ud-soft)]! hover:text-[color:var(--wpuf-ud-text)]!" onClick={ close } aria-label={ __( 'Close', 'wp-user-frontend' ) }>
                            <X size={ 20 } aria-hidden="true" />
                        </button>
                    </header>

                    <div className="wpuf-ud-viewer__body relative flex flex-1 items-center justify-center min-h-0 p-4 bg-[color:var(--wpuf-ud-soft)]">
                        <Preview key={ file.id } file={ file } kind={ kind } />
                        { files.length > 1 && (
                            <>
                                <button type="button" className="wpuf-ud-viewer__nav absolute top-1/2 inline-flex p-2.5 border border-[color:var(--wpuf-ud-line)] rounded-[999px] bg-[color:var(--wpuf-ud-surface)]! shadow-[0_1px_3px_rgba(0,0,0,0.12)] text-[color:var(--wpuf-ud-text)]! cursor-pointer [transform:translateY(-50%)] hover:text-[color:var(--wpuf-ud-primary)]! wpuf-ud-viewer__nav--prev left-4" onClick={ () => step( -1 ) } aria-label={ __( 'Previous file', 'wp-user-frontend' ) }>
                                    <ChevronLeft size={ 22 } aria-hidden="true" />
                                </button>
                                <button type="button" className="wpuf-ud-viewer__nav absolute top-1/2 inline-flex p-2.5 border border-[color:var(--wpuf-ud-line)] rounded-[999px] bg-[color:var(--wpuf-ud-surface)]! shadow-[0_1px_3px_rgba(0,0,0,0.12)] text-[color:var(--wpuf-ud-text)]! cursor-pointer [transform:translateY(-50%)] hover:text-[color:var(--wpuf-ud-primary)]! wpuf-ud-viewer__nav--next right-4" onClick={ () => step( 1 ) } aria-label={ __( 'Next file', 'wp-user-frontend' ) }>
                                    <ChevronRight size={ 22 } aria-hidden="true" />
                                </button>
                            </>
                        ) }
                    </div>

                    <footer className="wpuf-ud-viewer__foot flex flex-none justify-end gap-2.5 py-3 px-5 border-t border-t-[color:var(--wpuf-ud-line)]">
                        <a className="wpuf-ud-viewer__action inline-flex items-center gap-1.5 min-h-10 py-2 px-4 border border-[color:var(--wpuf-ud-border)] rounded-fe text-[color:var(--wpuf-ud-text)] text-[14px] font-medium no-underline hover:bg-[color:var(--wpuf-ud-soft)] hover:text-[color:var(--wpuf-ud-text)]" href={ file.url } target="_blank" rel="noopener noreferrer">
                            <ExternalLink size={ 16 } aria-hidden="true" />
                            { __( 'Open in new tab', 'wp-user-frontend' ) }
                        </a>
                        <a className="wpuf-ud-button" href={ file.url } download>
                            <Download size={ 16 } aria-hidden="true" />
                            { __( 'Download', 'wp-user-frontend' ) }
                        </a>
                    </footer>
                </div>
            ) }
        </dialog>
    );
}
