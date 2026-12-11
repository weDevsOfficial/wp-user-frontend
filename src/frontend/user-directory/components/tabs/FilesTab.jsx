/**
 * The Files tab: the member's public uploads grouped by kind (images,
 * documents, videos, audio, archives, others) behind small sub-tabs, as a
 * grid of thumbnails or file tiles.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

import FileViewer from '../FileViewer';
import TabBody from './TabBody';

const { File, FileArchive, FileAudio, FileText, FileVideoCamera, Files, Image } = icons;

const ARCHIVES = [ 'zip', 'rar', '7z', 'tar', 'gz' ];

const GROUPS = [
    { key: 'images', label: __( 'Images', 'wp-user-frontend' ), icon: Image, test: ( file ) => file.mime.startsWith( 'image/' ) },
    { key: 'documents', label: __( 'Documents', 'wp-user-frontend' ), icon: FileText, test: ( file ) => /pdf|word|excel|powerpoint|officedocument|opendocument|text\//.test( file.mime ) },
    { key: 'videos', label: __( 'Videos', 'wp-user-frontend' ), icon: FileVideoCamera, test: ( file ) => file.mime.startsWith( 'video/' ) },
    { key: 'audio', label: __( 'Audio', 'wp-user-frontend' ), icon: FileAudio, test: ( file ) => file.mime.startsWith( 'audio/' ) },
    { key: 'archives', label: __( 'Archives', 'wp-user-frontend' ), icon: FileArchive, test: ( file ) => ARCHIVES.includes( file.ext ) },
];

const groupOf = ( file ) => GROUPS.find( ( group ) => group.test( file ) ) || { key: 'others', label: __( 'Others', 'wp-user-frontend' ), icon: File };

function Grid( { items } ) {
    const groups = [];

    items.forEach( ( file ) => {
        const group = groupOf( file );
        const found = groups.find( ( entry ) => entry.key === group.key );

        found ? found.items.push( file ) : groups.push( { ...group, items: [ file ] } );
    } );

    const [ open, setOpen ] = useState( groups[ 0 ]?.key );
    const [ viewing, setViewing ] = useState( -1 );
    const current = groups.find( ( group ) => group.key === open ) || groups[ 0 ];

    return (
        <>
            { groups.length > 1 && (
                <div className="wpuf-ud-files__groups" role="group" aria-label={ __( 'File types', 'wp-user-frontend' ) }>
                    { groups.map( ( group ) => (
                        <button key={ group.key } type="button" aria-pressed={ group.key === current.key } className={ group.key === current.key ? 'is-active' : '' } onClick={ () => setOpen( group.key ) }>
                            { group.label } <span className="wpuf-ud-files__count">{ group.items.length }</span>
                        </button>
                    ) ) }
                </div>
            ) }
            <ul className="wpuf-ud-files">
                { current.items.map( ( file, index ) => {
                    const Icon = current.icon;

                    return (
                        <li key={ file.id }>
                            <a href={ file.url } target="_blank" rel="noopener noreferrer" onClick={ ( event ) => {
                                // New tab / window: let the browser follow the link.
                                if ( event.metaKey || event.ctrlKey || event.shiftKey ) {
                                    return;
                                }

                                event.preventDefault();
                                setViewing( index );
                            } }>
                                { file.thumb ? <img src={ file.thumb } alt={ file.name } loading="lazy" decoding="async" /> : (
                                    <span className="wpuf-ud-files__tile"><Icon size={ 28 } aria-hidden="true" /><span>{ file.ext.toUpperCase() }</span></span>
                                ) }
                                <span className="wpuf-ud-files__name">{ file.name }</span>
                                { file.size && <span className="wpuf-ud-files__size">{ file.size }</span> }
                            </a>
                        </li>
                    );
                } ) }
            </ul>
            <FileViewer files={ current.items } index={ viewing } onIndex={ setViewing } onClose={ () => setViewing( -1 ) } />
        </>
    );
}

export default function FilesTab( { title, state, onPage } ) {
    return (
        <TabBody
            title={ title }
            state={ state }
            onPage={ onPage }
            empty={ { icon: Files, title: __( 'No files uploaded yet', 'wp-user-frontend' ), description: __( 'Files will appear here once uploaded.', 'wp-user-frontend' ) } }
        >
            { ( items ) => <Grid items={ items } /> }
        </TabBody>
    );
}
