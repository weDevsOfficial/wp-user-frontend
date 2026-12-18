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
                            <div className="wpuf-ud-comments__head flex items-start justify-between gap-4 [&_span]:text-[color:var(--wpuf-ud-faint)] [&_span]:text-[12px] [&_a]:flex-none [&_a]:py-1 [&_a]:px-3 [&_a]:rounded-[999px] [&_a]:bg-[color:var(--wpuf-ud-primary-wash)] [&_a]:text-[color:var(--wpuf-ud-primary)] [&_a]:text-[12px] [&_a]:font-medium [&_a]:no-underline">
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
