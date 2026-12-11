/**
 * One chat bubble. Develop rendered every AI message with v-html (AI-returned
 * labels and error texts went into the page as markup); here a message is
 * data: plain text (line breaks and **bold** kept), or the generation summary
 * as a list.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Fragment } from '@wordpress/element';
import { cn } from '@wedevs/plugin-ui';
import { Button } from '@wpuf/components';

import { LogoBadge, RestoreIcon, TypingDots } from './icons';

/**
 * Text with `**bold**` spans and line breaks, no markup from the text.
 *
 * @param {Object} props
 * @param {string} props.text Text.
 */
function RichText( { text } ) {
    return String( text || '' ).split( /(\*\*[^*]+\*\*)/g ).map( ( part, index ) => {
        if ( /^\*\*[^*]+\*\*$/.test( part ) ) {
            return <strong key={ index }>{ part.slice( 2, -2 ) }</strong>;
        }

        return <Fragment key={ index }>{ part }</Fragment>;
    } );
}

/**
 * The first summary: title, fields, description.
 *
 * @param {Object} props
 * @param {Object} props.summary { title, items, description }.
 */
function Summary( { summary } ) {
    return (
        <>
            { /* Develop's English sentence, kept so the history sent to the API is unchanged. */ }
            { `Perfect! I've created a "${ summary.title }" form for you with the following fields:` }
            <ul className="m-0 my-2.5 flex list-none flex-col gap-2 p-0">
                { summary.items.map( ( item, index ) => (
                    <li key={ index } className="m-0 flex items-start gap-2 whitespace-normal">
                        <svg className="mt-1 size-3.5 shrink-0 text-primary" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fillRule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clipRule="evenodd" />
                        </svg>
                        <span className="min-w-0">
                            <span className="font-medium text-gray-900">{ item.label }</span>
                            { item.required && <span className="ml-1.5 rounded bg-red-50 px-1.5 py-px text-[11px] font-medium text-red-600">{ __( 'Required', 'wp-user-frontend' ) }</span> }
                            { item.description && <span className="block text-[13px] leading-5 text-gray-500">{ item.description }</span> }
                        </span>
                    </li>
                ) ) }
            </ul>
            { summary.description }
        </>
    );
}

/**
 * @param {Object}   props
 * @param {Object}   props.message       Message.
 * @param {boolean}  props.statusVisible Status line shown.
 * @param {boolean}  props.applying      Accept / Reject running.
 * @param {Function} props.onAccept      Accept the pending change.
 * @param {Function} props.onReject      Reject the pending change.
 * @param {Function} props.onRestore     Restore this message's checkpoint.
 */
export default function ChatMessage( { message, statusVisible, applying, onAccept, onReject, onRestore } ) {
    if ( 'user' === message.type ) {
        return (
            <div className="wpuf-message-user flex justify-end">
                { /* The bubble wraps its text up to most of the panel. */ }
                <div className="flex w-full justify-end">
                    <div className="max-w-[85%] whitespace-pre-line rounded-2xl rounded-br-md bg-primary px-4 py-2.5 text-sm font-normal leading-6 text-white shadow-[0_1px_2px_rgba(16,24,40,0.08)]">
                        { message.content }
                    </div>
                </div>
            </div>
        );
    }

    let body;

    if ( message.isProcessing ) {
        body = <TypingDots />;
    } else if ( message.summary ) {
        body = <Summary summary={ message.summary } />;
    } else {
        body = <RichText text={ message.content } />;
    }

    return (
        <div className="wpuf-message-ai flex items-start gap-3" data-error={ message.isError || undefined }>
            { /* Develop's nested flex: the bubble wraps its text up to the panel width. */ }
            <div className="flex items-start gap-3">
            <LogoBadge className="size-7 shrink-0" />
            <div className="flex-1">
                <div className={ cn( 'wpuf-message-bubble-ai w-full rounded-2xl rounded-tl-md bg-gray-50 px-4 py-3 text-sm text-gray-700 ring-1 ring-gray-100' ) }>
                    <div className="m-0 whitespace-pre-line text-sm leading-6 text-gray-700">{ body }</div>
                    { message.showButtons && (
                        <div className="wpuf-message-actions mt-4 flex gap-3">
                            <Button variant="secondary" size="sm" onClick={ onAccept } disabled={ applying } className="wpuf-btn-accept">
                                { __( 'Accept', 'wp-user-frontend' ) }
                            </Button>
                            <Button variant="secondary" size="sm" onClick={ onReject } disabled={ applying } className="wpuf-btn-reject">
                                { __( 'Reject', 'wp-user-frontend' ) }
                            </Button>
                        </div>
                    ) }
                    { message.acceptedStatus && <div className="wpuf-accepted-status mt-2 text-xs text-primary">{ message.acceptedStatus }</div> }
                    { message.hasCheckpoint && message.checkpointSaved && (
                        <div className="wpuf-checkpoint-actions mt-2 flex items-center gap-2">
                            <Button
                                variant="secondary"
                                size="sm"
                                onClick={ onRestore }
                                title={ __( 'Restore form to this checkpoint', 'wp-user-frontend' ) }
                                className="wpuf-btn-restore border-primary text-xs text-primary enabled:hover:bg-primary enabled:hover:text-white"
                            >
                                <RestoreIcon />
                                { __( 'Restore to this checkpoint', 'wp-user-frontend' ) }
                            </Button>
                        </div>
                    ) }
                </div>
                { message.status && statusVisible && (
                    <div className="wpuf-message-status mt-2 text-right text-[13px] font-normal italic text-primary">
                        { message.status }
                    </div>
                ) }
            </div>
            </div>
        </div>
    );
}
