/**
 * What a file is, for the Files tab and the file viewer (after FlyHR's
 * document viewer): image, pdf, video, audio, text or other, from its mime
 * type or extension. One table, so a new type is one line.
 *
 * @since WPUF_SINCE
 */

const KINDS = [
    { kind: 'image', mime: ( m ) => m.startsWith( 'image/' ), exts: [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'avif' ] },
    { kind: 'pdf', mime: ( m ) => 'application/pdf' === m, exts: [ 'pdf' ] },
    { kind: 'video', mime: ( m ) => m.startsWith( 'video/' ), exts: [ 'mp4', 'webm', 'ogv', 'mov', 'm4v' ] },
    { kind: 'audio', mime: ( m ) => m.startsWith( 'audio/' ), exts: [ 'mp3', 'wav', 'm4a', 'aac', 'flac', 'oga', 'ogg' ] },
    { kind: 'text', mime: ( m ) => m.startsWith( 'text/' ), exts: [ 'txt', 'csv', 'log', 'md', 'json', 'xml' ] },
];

/**
 * @param {Object} file { mime?, ext? }
 * @return {string} image | pdf | video | audio | text | other
 */
export function fileKind( file = {} ) {
    const mime = String( file.mime || '' ).toLowerCase();
    const ext = String( file.ext || '' ).toLowerCase();
    const found = KINDS.find( ( entry ) => ( mime && entry.mime( mime ) ) || entry.exts.includes( ext ) );

    return found ? found.kind : 'other';
}
