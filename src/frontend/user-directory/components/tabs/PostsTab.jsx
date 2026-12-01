/**
 * The Posts tab: the member's published posts in the account page's posts
 * table (kit PostsTable: featured image, title, status, date, view),
 * ten a page.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { PostsTable, icons } from '@wpuf/frontend-kit';

import TabBody from './TabBody';

const { FileText } = icons;

export default function PostsTab( { title, state, onPage } ) {
    return (
        <TabBody
            title={ title }
            state={ state }
            onPage={ onPage }
            empty={ { icon: FileText, title: __( 'No posts found', 'wp-user-frontend' ), description: __( "This user hasn't published any posts yet.", 'wp-user-frontend' ) } }
        >
            { ( items ) => (
                <div className="wpuf-card wpuf-posts-card">
                    <PostsTable items={ items } columns={ { thumbnail: true } } busy={ !! state?.loading } />
                </div>
            ) }
        </TabBody>
    );
}
