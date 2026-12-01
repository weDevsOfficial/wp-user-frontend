/**
 * The Posts tab: the member's published posts (title, date, link), ten a page.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

import TabBody from './TabBody';

const { ExternalLink, FileText } = icons;

export default function PostsTab( { title, state, onPage } ) {
    return (
        <TabBody
            title={ title }
            state={ state }
            onPage={ onPage }
            empty={ { icon: FileText, title: __( 'No posts found', 'wp-user-frontend' ), description: __( "This user hasn't published any posts yet.", 'wp-user-frontend' ) } }
        >
            { ( items ) => (
                <table className="wpuf-ud-posts">
                    <thead>
                        <tr>
                            <th scope="col">{ __( 'Post Title', 'wp-user-frontend' ) }</th>
                            <th scope="col">{ __( 'Publish Date', 'wp-user-frontend' ) }</th>
                            <th scope="col">{ __( 'Action', 'wp-user-frontend' ) }</th>
                        </tr>
                    </thead>
                    <tbody>
                        { items.map( ( post ) => (
                            <tr key={ post.id }>
                                <td>{ post.title }</td>
                                <td>{ post.date }</td>
                                <td>
                                    <a href={ post.url } target="_blank" rel="noopener noreferrer">
                                        { __( 'Post Link', 'wp-user-frontend' ) }
                                        <ExternalLink size={ 14 } aria-hidden="true" />
                                    </a>
                                </td>
                            </tr>
                        ) ) }
                    </tbody>
                </table>
            ) }
        </TabBody>
    );
}
