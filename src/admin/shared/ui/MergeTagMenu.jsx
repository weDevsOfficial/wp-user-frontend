/**
 * Dynamic values of an email ("merge tags" such as `{username}`): one
 * "Insert dynamic value" dropdown in place of a row of tag chips. Picking a
 * value puts it at the cursor of the text field the user was in (To, Subject
 * or the message), or into the message when no field had focus.
 *
 * The tags come from the help HTML PHP already sends, in its three shapes:
 * `<strong>You may use:</strong> <code>{tag}</code>` (settings mail bodies),
 * the builder's `<span class="wpuf-pill-green">{tag}</span>` pills (with
 * pattern tags like `{custom_meta_key}` followed by "e.g: ..." examples), and
 * plain "You may use: {a} {b}" text.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@wedevs/plugin-ui';
import { Braces, ChevronDown } from 'lucide-react';
import Button from './Button';

const TAG = /^\{[\w:.-]+\}$/;
const clean = ( text ) => String( text || '' ).replace( /\s+/g, ' ' ).trim();

/**
 * The dynamic values listed in a help HTML.
 *
 * @param {string} html Help HTML (desc / long_help / description).
 *
 * @return {{ intro: string, title: string, tags: Array<{ tag: string, hint: string }> }|null}
 *         `intro`: the help text before the list (HTML), `title`: the list's own heading,
 *         or null when the help lists no tags (it is then shown as it is).
 */
export function parseMergeTags( html ) {
    const source = String( html || '' );

    // Settings mail bodies: "<text><br><strong>You may use:</strong> <code>{tag}</code> ...".
    const coded = /^([\s\S]*?)(?:<br\s*\/?>\s*)?<strong>\s*You may use:?\s*<\/strong>([\s\S]*)$/i.exec( source );

    if ( coded ) {
        const tags = Array.from( coded[ 2 ].matchAll( /<code>\s*([^<]+?)\s*<\/code>/gi ), ( found ) => ( { tag: found[ 1 ], hint: '' } ) );
        const rest = coded[ 2 ].replace( /<code>[^<]*<\/code>|<br\s*\/?>|\s/gi, '' );

        // Anything besides the tags (a sentence, a link) keeps the original help.
        return tags.length && ! rest ? { intro: coded[ 1 ].trim(), title: '', tags } : null;
    }

    // The builders' notification help: pills, pattern tags with their examples.
    if ( source.includes( 'wpuf-pill-green' ) && 'undefined' !== typeof window && window.DOMParser ) {
        const doc = new window.DOMParser().parseFromString( `<div>${ source }</div>`, 'text/html' );
        const root = doc.body.firstElementChild;
        const tags = [];
        let last = null;
        let example = false;

        const walk = ( node ) => {
            node.childNodes.forEach( ( child ) => {
                if ( 3 === child.nodeType ) {
                    const text = clean( child.textContent );

                    if ( last && last.pattern && text ) {
                        last.hint = clean( `${ last.hint } ${ text }` );
                    }

                    example = /e\.g:?$/i.test( text );

                    return;
                }

                if ( 1 !== child.nodeType || /^H\d$/.test( child.tagName ) ) {
                    return;
                }

                if ( child.classList.contains( 'wpuf-pill-green' ) ) {
                    const text = clean( child.textContent );

                    if ( example && last ) {
                        // "{custom_meta_key} e.g: {custom_website_url} for website_url meta field".
                        last.hint = clean( `${ last.hint } ${ text }` );
                    } else if ( TAG.test( text ) ) {
                        last = { tag: text, hint: '', pattern: ! child.hasAttribute( 'data-clipboard-text' ) };
                        tags.push( last );
                    }

                    example = false;

                    return;
                }

                if ( 'BR' === child.tagName ) {
                    last = null;
                    example = false;

                    return;
                }

                walk( child );
            } );
        };

        walk( root );

        const heading = root.querySelector( 'h1, h2, h3, h4, h5, h6' );

        return tags.length
            ? { intro: '', title: heading ? clean( heading.textContent ) : '', tags: tags.map( ( { tag, hint } ) => ( { tag, hint: hint.replace( /^e\.g:?\s*/i, '' ) } ) ) }
            : null;
    }

    // Plain text: "You may use: {a} {b}".
    const plain = /^([\s\S]*?)You may use:?\s*((?:\{[\w:.-]+\}[\s,]*)+)$/i.exec( source.trim() );

    if ( plain ) {
        return { intro: plain[ 1 ].trim(), title: '', tags: plain[ 2 ].match( /\{[\w:.-]+\}/g ).map( ( tag ) => ( { tag, hint: '' } ) ) };
    }

    // Tags named inside a sentence ("Keep the <code>{activation_link}</code> placeholder;
    // you can also use {sitename}."): the sentence stays, the tags go in the menu too.
    const named = [ ...new Set( source.match( /\{[a-z][\w:.-]*\}/gi ) || [] ) ];

    return named.length ? { intro: source.trim(), title: '', tags: named.map( ( tag ) => ( { tag, hint: '' } ) ) } : null;
}

/**
 * Put text at the cursor of an input or textarea that React controls: the
 * native setter plus an `input` event, so the field's onChange runs.
 *
 * @param {HTMLInputElement|HTMLTextAreaElement} el   Field.
 * @param {string}                               text Text to insert.
 */
export function insertIntoField( el, text ) {
    // Email and URL inputs have no selection API (null, and setSelectionRange throws).
    const caret = 'number' === typeof el.selectionStart;
    const start = caret ? el.selectionStart : el.value.length;
    const end = caret ? el.selectionEnd : start;
    const next = el.value.slice( 0, start ) + text + el.value.slice( end );
    const proto = 'TEXTAREA' === el.tagName ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype;

    Object.getOwnPropertyDescriptor( proto, 'value' ).set.call( el, next );
    el.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
    el.focus();

    if ( caret ) {
        el.setSelectionRange( start + text.length, start + text.length );
    }
}

const isTextField = ( el ) => !! el && ( 'TEXTAREA' === el.tagName || ( 'INPUT' === el.tagName && /^(text|email|url|search)$/.test( el.type || 'text' ) ) );

/**
 * The dropdown.
 *
 * @param {Object}   props
 * @param {Array}    props.tags     [{ tag, hint }]
 * @param {Function} [props.onPick] Called with the tag; without it the tag goes
 *                                  into the last focused text field near the menu.
 * @param {string}   [props.title]  The list's heading ("You may use in to, subject & message").
 */
export default function MergeTagMenu( { tags, onPick, title } ) {
    const anchor = useRef( null );
    const lastField = useRef( null );

    // The field the user was typing in (opening the menu moves the focus).
    useEffect( () => {
        if ( onPick ) {
            return undefined;
        }

        const remember = ( event ) => {
            if ( isTextField( event.target ) ) {
                lastField.current = event.target;
            }
        };

        document.addEventListener( 'focusin', remember );

        return () => document.removeEventListener( 'focusin', remember );
    }, [ onPick ] );

    const pick = ( tag ) => {
        if ( onPick ) {
            onPick( tag );

            return;
        }

        // The settings card around the menu: the last field the user was in, if it
        // is in this card, else the card's message box.
        let card = anchor.current;

        for ( let i = 0; card && i < 8 && ! card.querySelector( 'textarea' ); i++ ) {
            card = card.parentElement;
        }

        let scope = card;

        for ( let i = 0; scope && i < 6 && lastField.current && ! scope.contains( lastField.current ); i++ ) {
            scope = scope.parentElement;
        }

        const field = lastField.current && lastField.current.isConnected && scope && scope.contains( lastField.current )
            ? lastField.current
            : card && card.querySelector( 'textarea' );

        if ( field ) {
            // A message the user did not click into gets the value at its end.
            if ( field !== lastField.current && 'number' === typeof field.selectionStart ) {
                field.setSelectionRange( field.value.length, field.value.length );
            }

            insertIntoField( field, tag );
        }
    };

    return (
        <div ref={ anchor } className="mt-2 flex flex-wrap items-center gap-2">
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={
                        <Button variant="secondary" size="sm" data-testid="merge-tag-menu">
                            <Braces className="size-3.5" aria-hidden="true" />
                            { __( 'Insert dynamic value', 'wp-user-frontend' ) }
                            <ChevronDown className="size-3.5 text-gray-400" aria-hidden="true" />
                        </Button>
                    }
                />
                <DropdownMenuContent align="start" className="max-h-80 min-w-64 overflow-y-auto p-1 bg-white rounded-lg shadow-lg ring-1 ring-black/5 border-0">
                    { tags.map( ( { tag, hint } ) => (
                        <DropdownMenuItem
                            key={ tag }
                            onClick={ () => pick( tag ) }
                            data-testid="merge-tag-item"
                            data-tag={ tag }
                            className="flex w-full cursor-pointer flex-col items-start gap-0.5 rounded-md px-2 py-1.5 data-highlighted:bg-gray-100"
                        >
                            <span className="font-mono text-xs text-emerald-800">{ tag }</span>
                            { hint && <span className="text-xs text-gray-500">{ hint }</span> }
                        </DropdownMenuItem>
                    ) ) }
                </DropdownMenuContent>
            </DropdownMenu>
            { title && <span className="text-xs text-gray-500">{ title.replace( /:$/, '' ) }</span> }
        </div>
    );
}
