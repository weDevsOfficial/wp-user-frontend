/**
 * The Comments tab: the member's approved comments on published posts.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

import TabBody from './TabBody';

const { MessageCircle } = icons;

export default function CommentsTab( { title, state, onPage } ) {
    return (
        <TabBody
            title={ title }
            state={ state }
            onPage={ onPage }
            empty={ { icon: MessageCircle, title: __( 'No comments found', 'wp-user-frontend' ), description: __( "This user hasn't posted any comments yet.", 'wp-user-frontend' ) } }
        >
            { ( items ) => (
                <ul className="wpuf-ud-comments">
                    { items.map( ( comment ) => (
                        <li key={ comment.id }>
                            <div className="wpuf-ud-comments__head">
                                <div>
                                    <h4>{ comment.post }</h4>
                                    <span>{ comment.date }</span>
                                </div>
                                <a href={ comment.url }>{ __( 'View', 'wp-user-frontend' ) }</a>
                            </div>
                            <p>{ comment.text }</p>
                        </li>
                    ) ) }
                </ul>
            ) }
        </TabBody>
    );
}
