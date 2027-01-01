/**
 * Stage 3: chat on the left, live form preview on the right (resizable on
 * large screens), Regenerate and Edit with Builder (develop's
 * FormSuccessStage.vue).
 *
 * @since WPUF_SINCE
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, ConfirmDialog } from '@wpuf/components';
import { cn } from '@wedevs/plugin-ui';

import { assetUrl, config } from '../api';
import { normalizeRequired } from '../lib/fields';
import { findProFields, proFieldItems } from '../lib/proFields';
import useChatSession from '../useChatSession';
import ChatMessage from './ChatMessage';
import PreviewField from './PreviewField';
import { AiOrb, LogoBadge, PencilIcon, RegenerateIcon, SendIcon } from './icons';

const MIN_PANEL = 20;
const MAX_PANEL = 80;
const LARGE = 1024;
const PRICING_URL = 'https://wedevs.com/wp-user-frontend-pro/pricing/?utm_source=wpdashboard&utm_medium=popup';

/**
 * Whether the viewport is at least 1024px wide (side-by-side panes).
 *
 * @return {boolean} Large.
 */
function useLargeScreen() {
    const [ large, setLarge ] = useState( () => window.innerWidth >= LARGE );

    useEffect( () => {
        const check = () => setLarge( window.innerWidth >= LARGE );

        window.addEventListener( 'resize', check );

        return () => window.removeEventListener( 'resize', check );
    }, [] );

    return large;
}

/**
 * Regenerate confirmation (the standard admin dialog).
 *
 * @param {Object}   props
 * @param {boolean}  props.open      Open.
 * @param {Function} props.onConfirm Leave & regenerate.
 * @param {Function} props.onCancel  Stay.
 */
function RegenerateDialog( { open, onConfirm, onCancel } ) {
    return (
        <ConfirmDialog
            open={ open }
            title={ __( 'Are you sure you want to leave and regenerate the form?', 'wp-user-frontend' ) }
            message={ __( "If you decide to leave and regenerate the form, please be aware that you will lose the information you've currently generated.", 'wp-user-frontend' ) }
            icon="warning"
            // The admin dialog order: Cancel (the safe choice, focused) then the destructive action.
            confirmText={ __( 'Leave & Regenerate', 'wp-user-frontend' ) }
            tone="danger"
            focusCancel
            className="wpuf-ai-regenerate-dialog"
            onConfirm={ onConfirm }
            onCancel={ onCancel }
        />
    );
}

/**
 * "Pro feature detected" before Edit with Builder on a free site.
 *
 * @param {Object}   props
 * @param {Array}    props.items      Pro field items { key, label, icon }.
 * @param {Function} props.onContinue Continue without Pro.
 * @param {Function} props.onClose    Close.
 */
function ProFieldsDialog( { items, onContinue, onClose } ) {
    return (
        <ConfirmDialog
            open={ items.length > 0 }
            title={ __( 'Pro feature detected', 'wp-user-frontend' ) }
            message={ __( 'Your form includes fields that require WPUF Pro version:', 'wp-user-frontend' ) }
            icon="pro"
            confirmText={ __( 'Upgrade to Pro', 'wp-user-frontend' ) }
            cancelText={ __( 'Continue without Pro', 'wp-user-frontend' ) }
            tone="primary"
            className="wpuf-ai-pro-fields-dialog"
            onConfirm={ () => {
                window.open( PRICING_URL, '_blank' );
                onClose();
            } }
            onCancel={ onContinue }
            onDismiss={ onClose }
        >
            <div className="flex w-full flex-col gap-2">
                { items.map( ( item ) => (
                    <div key={ item.key } className="wpuf-pro-field-item flex h-11 items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-700">
                        { item.icon && <img src={ item.icon } alt="" className="size-5 shrink-0" onError={ ( event ) => ( event.currentTarget.style.display = 'none' ) } /> }
                        <span>{ item.label }</span>
                    </div>
                ) ) }
            </div>
        </ConfirmDialog>
    );
}

/**
 * @param {Object}   props
 * @param {string}   props.title           Form title.
 * @param {Array}    props.initialFields   Generated fields.
 * @param {Array}    props.initialMessages First chat messages.
 * @param {boolean}  props.saving          The form is being created.
 * @param {Function} props.onFormUpdated   Accepted change.
 * @param {Function} props.onTitle         Accepted rename.
 * @param {Function} props.onRegenerate    Back to the input stage.
 * @param {Function} props.onEditInBuilder ( fields ) => create the form and open the builder.
 */
export default function SuccessStage( { title, initialFields, initialMessages, saving, onFormUpdated, onTitle, onRegenerate, onEditInBuilder } ) {
    const chat = useChatSession( { title, initialFields, initialMessages, onFormUpdated, onTitle } );
    const [ input, setInput ] = useState( '' );
    const [ chatWidth, setChatWidth ] = useState( 30 );
    const [ resizing, setResizing ] = useState( false );
    const [ regenerateOpen, setRegenerateOpen ] = useState( false );
    const [ proItems, setProItems ] = useState( [] );
    const large = useLargeScreen();
    const container = useRef( null );
    const scroller = useRef( null );
    const messageBox = useRef( null );
    const locked = chat.updating || chat.waiting || chat.hasPendingButtons;

    useEffect( () => {
        if ( scroller.current ) {
            scroller.current.scrollTop = scroller.current.scrollHeight;
        }
    }, [ chat.messages ] );

    const send = () => {
        if ( ! input.trim() || locked ) {
            return;
        }

        const text = input;

        setInput( '' );
        chat.send( text );
    };

    const editInBuilder = () => {
        if ( ! config().isProActive ) {
            const pro = findProFields( chat.fields );

            if ( pro.length ) {
                setProItems( proFieldItems( pro, assetUrl() ) );
                return;
            }
        }

        onEditInBuilder( normalizeRequired( chat.fields ) );
    };

    const startResize = () => {
        if ( ! large || ! container.current ) {
            return;
        }

        const rect = container.current.getBoundingClientRect();
        const move = ( event ) => {
            const percent = ( ( event.clientX - rect.left ) / rect.width ) * 100;

            setChatWidth( Math.max( MIN_PANEL, Math.min( MAX_PANEL, percent ) ) );
        };
        const stop = () => {
            setResizing( false );
            document.removeEventListener( 'mousemove', move );
            document.removeEventListener( 'mouseup', stop );
            document.body.style.userSelect = '';
            document.body.style.cursor = '';
        };

        setResizing( true );
        document.body.style.userSelect = 'none';
        document.body.style.cursor = 'col-resize';
        document.addEventListener( 'mousemove', move );
        document.addEventListener( 'mouseup', stop );
    };

    let placeholder = __( 'Type your message here...', 'wp-user-frontend' );

    if ( chat.hasPendingButtons ) {
        placeholder = __( 'Please accept or reject the changes above', 'wp-user-frontend' );
    } else if ( chat.updating ) {
        placeholder = __( 'Please wait while form is being generated...', 'wp-user-frontend' );
    }

    const count = chat.fields.length;
    // Quick asks under the conversation: they fill the message box, the admin still sends.
    const suggestions = [
        __( 'Add a phone number field', 'wp-user-frontend' ),
        __( 'Make all fields required', 'wp-user-frontend' ),
        __( 'Add a file upload for attachments', 'wp-user-frontend' ),
    ];
    const ask = ( text ) => {
        setInput( text );
        window.requestAnimationFrame( () => messageBox.current?.focus() );
    };

    return (
        <div className="wpuf-ai-form-wrapper relative min-h-screen w-full bg-[#f6f7f7] font-sans">
            { /* Header bar: what this is, how many fields, and the two ways on. */ }
            <div className="flex flex-wrap items-center justify-between gap-4 border-0 border-b border-solid border-gray-200 bg-white px-6 py-4">
                <div className="flex min-w-0 items-center gap-3">
                    <LogoBadge className="size-9 shrink-0" />
                    <div className="min-w-0">
                        <div className="flex items-center gap-2">
                            <h1 className="m-0 p-0 text-lg font-semibold leading-7 text-gray-900">{ __( 'AI Form Builder', 'wp-user-frontend' ) }</h1>
                            { count > 0 && (
                                <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-100">
                                    { /* translators: %d: number of fields */ }
                                    { sprintf( _n( '%d field', '%d fields', count, 'wp-user-frontend' ), count ) }
                                </span>
                            ) }
                        </div>
                        <p className="m-0 text-[13px] text-gray-500">{ __( 'Ask for changes in the chat; the preview updates as you go.', 'wp-user-frontend' ) }</p>
                    </div>
                </div>
                <div className="flex gap-3">
                    <Button variant="secondary" size="lg" onClick={ () => setRegenerateOpen( true ) } className="wpuf-btn-regenerate">
                        <RegenerateIcon />
                        { __( 'Regenerate', 'wp-user-frontend' ) }
                    </Button>
                    <Button size="lg" onClick={ editInBuilder } busy={ saving } className="wpuf-btn-edit-builder">
                        { ! saving && <PencilIcon /> }
                        { __( 'Edit with Builder', 'wp-user-frontend' ) }
                    </Button>
                </div>
            </div>

            <div ref={ container } className="wpuf-resizable-container relative flex flex-col gap-4 p-4 sm:p-6 lg:flex-row lg:gap-0">
                { /* The conversation. */ }
                <div
                    className="wpuf-chat-box flex h-[calc(100vh-13rem)] min-w-0 shrink-0 flex-col overflow-hidden rounded-xl border border-solid border-gray-200 bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04)]"
                    style={ { width: large ? `${ chatWidth }%` : '100%' } }
                >
                    <div className="flex shrink-0 items-center gap-2 border-0 border-b border-solid border-gray-100 px-5 py-3">
                        <span className="text-sm font-semibold text-gray-900">{ __( 'Assistant', 'wp-user-frontend' ) }</span>
                        <span className="size-1.5 rounded-full bg-emerald-500" aria-hidden="true" />
                    </div>
                    <div ref={ scroller } className="wpuf-chat-scrollable flex-1 overflow-y-auto px-5 py-5" aria-live="polite">
                        <div className="flex flex-col gap-5">
                            { chat.messages.map( ( message, index ) => ( 'ai' === message.type && '...' === message.content && ! message.isProcessing ) ? null : (
                                // The "..." placeholder stays in the history sent to the API (as develop) but is not shown: an empty bubble.
                                <ChatMessage
                                    key={ index }
                                    message={ message }
                                    statusVisible={ chat.isStatusVisible( index ) }
                                    onAccept={ chat.accept }
                                    onReject={ chat.reject }
                                    onRestore={ () => chat.restore( index ) }
                                />
                            ) ) }
                        </div>
                    </div>
                    <div className="shrink-0 border-0 border-t border-solid border-gray-100 p-4">
                        { ! locked && (
                            <div className="-mx-4 mb-3 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                                { suggestions.map( ( text ) => (
                                    <button
                                        key={ text }
                                        type="button"
                                        onClick={ () => ask( text ) }
                                        className="h-7 shrink-0 cursor-pointer whitespace-nowrap rounded-full border border-solid border-gray-200 bg-white px-3 text-xs text-gray-600 transition-colors duration-150 hover:border-primary hover:text-primary"
                                    >
                                        { text }
                                    </button>
                                ) ) }
                            </div>
                        ) }
                        <div className={ cn( 'relative rounded-xl border border-solid border-gray-200 bg-white transition-[border-color,box-shadow] duration-150 focus-within:border-primary focus-within:shadow-[0_0_0_4px_rgba(16,185,129,0.12)]', locked && 'bg-gray-50' ) }>
                            <textarea
                                ref={ messageBox }
                                value={ input }
                                onChange={ ( event ) => setInput( event.target.value ) }
                                onKeyDown={ ( event ) => {
                                    if ( 'Enter' === event.key && ! event.shiftKey ) {
                                        event.preventDefault();
                                        send();
                                    }
                                } }
                                placeholder={ placeholder }
                                aria-label={ __( 'Message', 'wp-user-frontend' ) }
                                disabled={ locked }
                                rows={ 2 }
                                className={ cn(
                                    'wpuf-chat-input block max-h-[160px] min-h-[64px] w-full resize-none border-0 bg-transparent px-3.5 py-3 pr-14 text-sm text-gray-800 shadow-none outline-none focus:shadow-none focus:outline-none',
                                    locked && 'cursor-not-allowed'
                                ) }
                            />
                            <button
                                type="button"
                                onClick={ send }
                                disabled={ locked || ! input.trim() }
                                aria-label={ __( 'Send', 'wp-user-frontend' ) }
                                className={ cn( 'wpuf-send-button absolute bottom-2.5 right-2.5 flex size-9 cursor-pointer items-center justify-center rounded-lg border-0 bg-primary text-white transition-colors duration-150 hover:bg-primaryHover', ( locked || ! input.trim() ) && 'cursor-not-allowed bg-gray-200 text-gray-400 hover:bg-gray-200' ) }
                            >
                                <SendIcon />
                            </button>
                        </div>
                        <p className="m-0 mt-2 text-[11px] text-gray-400">{ __( 'Enter to send, Shift + Enter for a new line', 'wp-user-frontend' ) }</p>
                    </div>
                </div>

                { large && (
                    // Drag to resize (develop); the arrow keys do the same from the keyboard.
                    <button
                        type="button"
                        aria-label={ __( 'Resize panels', 'wp-user-frontend' ) }
                        onMouseDown={ startResize }
                        onKeyDown={ ( event ) => {
                            const step = { ArrowLeft: -2, ArrowRight: 2 }[ event.key ];

                            if ( step ) {
                                event.preventDefault();
                                setChatWidth( ( width ) => Math.max( MIN_PANEL, Math.min( MAX_PANEL, width + step ) ) );
                            }
                        } }
                        className="wpuf-resize-handle group relative z-20 flex w-4 shrink-0 cursor-col-resize items-center justify-center self-stretch border-0 bg-transparent p-0"
                    >
                        <span className={ cn( 'pointer-events-none block h-10 w-1 rounded-full bg-gray-300 transition-colors duration-150 group-hover:bg-primary group-focus-visible:bg-primary', resizing && 'bg-primary' ) } />
                    </button>
                ) }

                { /* The live preview. */ }
                <div
                    className={ cn( 'wpuf-form-preview relative flex h-[calc(100vh-13rem)] min-w-0 shrink-0 flex-col overflow-hidden rounded-xl border border-solid border-gray-200 bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04)]', chat.updating && 'wpuf-form-updating' ) }
                    style={ { width: large ? `${ 100 - chatWidth }%` : '100%' } }
                >
                    <div className="flex shrink-0 items-center justify-between gap-2 border-0 border-b border-solid border-gray-100 px-5 py-3">
                        <span className="text-sm font-semibold text-gray-900">{ __( 'Preview', 'wp-user-frontend' ) }</span>
                        { chat.updating && <span className="text-xs text-gray-500">{ __( 'Updating…', 'wp-user-frontend' ) }</span> }
                    </div>
                    { chat.updating && (
                        <div className="absolute inset-0 top-12 z-10 flex flex-col items-center justify-center bg-white/80 backdrop-blur-[1px]">
                            <AiOrb label={ __( 'Updating the form', 'wp-user-frontend' ) } />
                        </div>
                    ) }
                    <div className={ cn( 'wpuf-form-scrollable flex-1 overflow-y-auto bg-[#fbfbfb] p-4 sm:p-8', chat.updating && 'blur-[2px]' ) }>
                        <div className="mx-auto w-full max-w-[680px] rounded-xl border border-solid border-gray-200 bg-white p-6 sm:p-8">
                            { ( chat.localTitle || count > 0 ) && (
                                <div className="mb-8 border-0 border-b border-solid border-gray-100 pb-6">
                                    { chat.localTitle && <h3 className="wpuf-form-title m-0 mb-1 text-xl font-semibold leading-7 text-gray-900">{ chat.localTitle }</h3> }
                                    { count > 0 && (
                                        <p className="m-0 text-sm font-normal text-gray-500">{ chat.description || __( 'Please complete all information below', 'wp-user-frontend' ) }</p>
                                    ) }
                                </div>
                            ) }
                            { 0 === count && ! chat.updating && (
                                <div className="flex min-h-[300px] flex-col items-center justify-center">
                                    <p className="m-0 mb-2 text-center text-lg text-gray-500">
                                        { chat.waiting ? __( 'Your form is being generated', 'wp-user-frontend' ) : __( 'No form fields yet', 'wp-user-frontend' ) }
                                    </p>
                                    <p className="m-0 text-center text-base leading-6 text-gray-400">
                                        { chat.waiting ? __( 'Please wait...', 'wp-user-frontend' ) : __( 'Use the chat to create your form', 'wp-user-frontend' ) }
                                    </p>
                                </div>
                            ) }
                            { count > 0 && (
                                <div className="wpuf-form-fields flex flex-col gap-5">
                                    { chat.fields.map( ( field, index ) => <PreviewField key={ field.id || index } field={ field } /> ) }
                                </div>
                            ) }
                        </div>
                    </div>
                </div>
            </div>

            <RegenerateDialog
                open={ regenerateOpen }
                onCancel={ () => setRegenerateOpen( false ) }
                onConfirm={ () => {
                    setRegenerateOpen( false );
                    onRegenerate();
                } }
            />
            <ProFieldsDialog
                items={ proItems }
                onClose={ () => setProItems( [] ) }
                onContinue={ () => {
                    setProItems( [] );
                    // Develop's "Continue without Pro" sends the fields as they are.
                    onEditInBuilder( chat.fields );
                } }
            />
        </div>
    );
}
