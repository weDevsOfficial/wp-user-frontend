/**
 * Picture radio (settings type="pic-radio"): form style templates, login
 * layouts, SMS gateways. Compact cards (thumbnail + label) in a wrapping row;
 * the chosen one has the primary border, a soft ring and a check badge.
 *
 * The choice is drawn from the value, not from a hidden radio's `:checked`
 * state (plugin-ui's `.pui-root .opacity-0 { opacity: 0 !important }` kept a
 * `peer-checked` badge hidden, and invisible absolute radios took clicks
 * meant for the next card). The cards are a radio group: click, or arrow
 * keys to move the choice.
 *
 * @since WPUF_SINCE
 */
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Check, ChevronDown } from 'lucide-react';

import Button from './Button';
import ProBadge from './ProBadge';
import { shortList } from './values';

/**
 * @param {Object}   props
 * @param {string}   props.id       Group id (also labels the group).
 * @param {string}   [props.label]  Visible label.
 * @param {Object}   props.options  key => { label, image, pro? } (pro: shown with a Pro badge, not selectable).
 * @param {string}   props.value    Chosen key (the first one when unknown).
 * @param {Function} props.onChange ( key ) => void
 * @param {string}   [props.size]   md (compact cards, default) | lg (layout pictures).
 * @param {string}   [props.utm]    utm_source of the Pro badge.
 * @param {number}   [props.limit]  Cards before "Show more" (default: all). The chosen one is always among them.
 */
export default function PicRadio( { id, label, options = {}, value, onChange, size = 'md', utm, limit = 0 } ) {
    const all = Object.keys( options );
    const refs = useRef( {} );
    const current = all.includes( value ) ? value : ( all.find( ( key ) => ! options[ key ]?.pro ) || all[ 0 ] );
    const [ expanded, setExpanded ] = useState( false );
    // The card kept in the short list: the choice when it was made short, so no card moves while choosing.
    const [ kept, setKept ] = useState( current );
    const list = shortList( all, limit, kept );
    const short = list.includes( current ) ? list : shortList( all, limit, current );
    const keys = expanded ? all : short;
    const open = keys.filter( ( key ) => ! options[ key ]?.pro );
    const hidden = all.length - short.length;
    const large = 'lg' === size;

    const move = ( event, index ) => {
        const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[ event.key ];

        if ( ! step ) {
            return;
        }

        event.preventDefault();
        const at = open.indexOf( keys[ index ] );
        const next = open[ ( at + step + open.length ) % open.length ];
        onChange( next );

        if ( refs.current[ next ] ) {
            refs.current[ next ].focus();
        }
    };

    return (
        <div data-wpuf-ui="" className="wpuf-pic-radio">
            { label && (
                <span id={ `${ id }-label` } className="mb-2 block text-sm font-medium leading-5 text-gray-700">
                    { label }
                </span>
            ) }
            <div id={ id } role="radiogroup" aria-labelledby={ label ? `${ id }-label` : undefined } className={ large ? 'grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(200px,1fr))] sm:gap-4' : 'flex flex-wrap gap-3' }>
                { keys.map( ( key, index ) => {
                    const option = options[ key ] || {};
                    const selected = key === current;
                    const locked = !! option.pro;

                    return (
                        // The card plus, on hover or keyboard focus, a zoomed preview of its picture above it.
                        <div key={ key } className="group/pic relative">
                        <button
                            type="button"
                            role="radio"
                            aria-checked={ selected }
                            aria-disabled={ locked || undefined }
                            /* translators: %s: option name */
                            aria-label={ locked ? sprintf( __( '%s (Pro)', 'wp-user-frontend' ), option.label || key ) : undefined }
                            tabIndex={ selected ? 0 : -1 }
                            ref={ ( node ) => {
                                refs.current[ key ] = node;
                            } }
                            onClick={ () => ! locked && onChange( key ) }
                            onKeyDown={ ( event ) => move( event, index ) }
                            className={ `group relative flex ${ large ? 'w-full' : 'w-28' } ${ locked ? 'cursor-not-allowed' : 'cursor-pointer' } flex-col items-stretch overflow-hidden rounded-lg border border-solid bg-white p-0 text-left transition-colors duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 ${ selected ? 'border-primary ring-2 ring-primary/15' : 'border-gray-200 hover:border-gray-300' }` }
                        >
                            <span className={ `flex ${ large ? 'h-24 p-2 sm:h-36' : 'h-20 p-1.5' } items-center justify-center border-0 border-b border-solid border-gray-100 bg-gray-50 ${ locked ? 'opacity-60' : '' }` }>
                                { option.image ? (
                                    <img src={ option.image } alt="" className="block max-h-full max-w-full object-contain" />
                                ) : null }
                            </span>
                            <span title={ option.label || key } className={ `line-clamp-2 px-2 py-1.5 ${ large ? 'text-sm' : 'text-xs' } font-medium leading-4 ${ selected ? 'text-gray-900' : 'text-gray-600' }` }>
                                { option.label || key }
                            </span>
                            { selected && (
                                <span className="absolute right-1.5 top-1.5 flex size-4 items-center justify-center rounded-full bg-primary text-white shadow-sm" aria-hidden="true">
                                    <Check size={ 10 } strokeWidth={ 3 } />
                                </span>
                            ) }
                        </button>
                        { locked && (
                            <span className="absolute right-1.5 top-1.5 z-10">
                                <ProBadge utm={ utm } />
                            </span>
                        ) }
                        { option.image ? (
                            <span
                                aria-hidden="true"
                                className="pointer-events-none invisible absolute top-full left-1/2 z-50 mt-2 w-80 -translate-x-1/2 rounded-lg border border-solid border-gray-200 bg-white p-2 opacity-0 shadow-lg transition-opacity duration-150 group-hover/pic:visible group-hover/pic:opacity-100 group-focus-within/pic:visible group-focus-within/pic:opacity-100"
                            >
                                <img src={ option.image } alt="" className="block w-full rounded object-contain" />
                                <span className="mt-1.5 block text-center text-xs font-medium text-gray-700">{ option.label || key }</span>
                            </span>
                        ) : null }
                        </div>
                    );
                } ) }
            </div>
            { hidden > 0 && (
                <div className="mt-4 flex justify-center">
                    <Button
                        variant="secondary"
                        size="sm"
                        aria-expanded={ expanded }
                        aria-controls={ id }
                        onClick={ () => {
                            setKept( current );
                            setExpanded( ! expanded );
                        } }
                    >
                        { expanded
                            ? __( 'Show fewer', 'wp-user-frontend' )
                            /* translators: %d: number of designs not shown yet */
                            : sprintf( _n( 'Show %d more', 'Show %d more', hidden, 'wp-user-frontend' ), hidden ) }
                        <ChevronDown size={ 16 } className={ `transition-transform ${ expanded ? 'rotate-180' : '' }` } aria-hidden="true" />
                    </Button>
                </div>
            ) }
        </div>
    );
}
