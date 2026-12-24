/**
 * Input and Textarea: a text control in the kit's look (the checkout's
 * billing fields), for the account, checkout and login screens. The post
 * and registration forms keep their own field markup and sheet (forms.css).
 *
 * @since WPUF_SINCE
 */
import { forwardRef } from '@wordpress/element';
import cn from './cn';

const BASE = 'block w-full box-border py-2 px-3 border rounded-fe bg-white bg-none [font-family:inherit] text-fe-text shadow-none focus:outline-none focus:shadow-fe-focus disabled:opacity-60 disabled:cursor-not-allowed';

export const SIZES = {
    sm: 'min-h-8 text-[13px]',
    md: 'min-h-10 text-[14px]',
    lg: 'min-h-11 text-[15px]',
};

// Border colour by state (one class per state, so no two set it).
const tone = ( invalid ) => ( invalid ? 'border-fe-danger focus:border-fe-danger' : 'border-fe-border focus:border-fe-text' );

/**
 * @param {Object}  props
 * @param {string}  [props.size]    sm | md | lg
 * @param {boolean} [props.invalid] Error look, aria-invalid.
 */
export const Input = forwardRef( function Input( { size = 'md', invalid = false, className = '', type = 'text', ...rest }, ref ) {
    return <input ref={ ref } type={ type } aria-invalid={ invalid || undefined } className={ cn( 'wpuf-input', BASE, SIZES[ size ] || SIZES.md, tone( invalid ), className ) } { ...rest } />;
} );

/**
 * @param {Object}  props
 * @param {string}  [props.size]    sm | md | lg (font size)
 * @param {boolean} [props.invalid] Error look, aria-invalid.
 */
export const Textarea = forwardRef( function Textarea( { size = 'md', invalid = false, className = '', rows = 4, ...rest }, ref ) {
    return <textarea ref={ ref } rows={ rows } aria-invalid={ invalid || undefined } className={ cn( 'wpuf-textarea', BASE, SIZES[ size ] || SIZES.md, 'leading-[1.5] resize-y', tone( invalid ), className ) } { ...rest } />;
} );

export default Input;
