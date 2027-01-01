/**
 * Button and IconButton: the frontend apps' one button. Native `<button>`,
 * or `<a>` with `href`; the look comes from the variant and size maps.
 *
 * The `wpuf-btn wpuf-btn--<variant>` classes stay on the element as hooks
 * (tests, the app sheets, site CSS). kit.css keeps `.wpuf-btn`,
 * `--primary` and `--secondary` for the buttons the server prints
 * (Renderer.php, templates/unauthorized.php), with the same values.
 *
 * @since WPUF_SINCE
 */
import { forwardRef } from '@wordpress/element';
import cn from './cn';
import { SPINNER } from './Spinner';

// No class here sets a property a variant, size or option sets (cn does not merge conflicting classes).
const BASE = 'items-center justify-center gap-2 border rounded-fe [font-family:inherit] font-medium leading-[1.25] bg-none transition-[background-color,color,border-color] duration-150 ease-[ease] focus-visible:outline-none focus-visible:shadow-fe-focus';

// Hover only when not disabled, at 0,3,1 (`:where()` adds nothing), so an app's
// `.x .wpuf-btn:hover:not(:disabled)` (0,4,0) still wins, as it did over kit.css.
export const VARIANTS = {
    primary: 'no-underline border-transparent bg-fe-primary text-fe-primary-text [&:where(:not(:disabled)):hover]:bg-fe-primary-hover [&:where(:not(:disabled)):hover]:text-fe-primary-text',
    secondary: 'no-underline border-fe-border bg-fe-surface text-fe-text [&:where(:not(:disabled)):hover]:bg-fe-hover',
    danger: 'no-underline border-transparent bg-fe-danger text-white [&:where(:not(:disabled)):hover]:bg-[#b91c1c] [&:where(:not(:disabled)):hover]:text-white',
    ghost: 'no-underline border-transparent bg-transparent text-fe-text [&:where(:not(:disabled)):hover]:bg-fe-hover',
    link: 'border-transparent bg-transparent text-fe-text underline',
};

export const SIZES = {
    sm: 'min-h-8 py-1 px-3 text-[13px]',
    md: 'min-h-10 py-2 px-4 text-[length:var(--wpuf-fe-size)]',
    lg: 'min-h-11 py-2.5 px-5 text-[15px]',
};

// A link-look button keeps 4px at the sides in the md size (the sm size keeps its own padding).
const LINK_MD = 'min-h-10 py-2 px-1 text-[length:var(--wpuf-fe-size)]';

export const ICON_SIZES = {
    sm: 'size-8 p-0 text-[13px]',
    md: 'size-10 p-0 text-[length:var(--wpuf-fe-size)]',
    lg: 'size-11 p-0 text-[15px]',
};

/**
 * The classes of a button look, for an element that is not a Button (a
 * disabled pack button is a `<span>`).
 *
 * @param {Object}  [props]
 * @param {string}  [props.variant] primary | secondary | danger | ghost | link
 * @param {string}  [props.size]    sm | md | lg
 * @param {boolean} [props.icon]    Square icon-only button.
 * @param {boolean} [props.block]    Full width.
 * @param {boolean} [props.disabled] The look of a disabled control on an element that cannot be disabled.
 * @return {string} Class list
 */
export function buttonClasses( { variant = 'primary', size = 'md', icon = false, block = false, disabled = false } = {} ) {
    let sizing = ( icon ? ICON_SIZES : SIZES )[ size ] || SIZES.md;

    if ( ! icon && 'link' === variant && 'md' === size ) {
        sizing = LINK_MD;
    }

    return cn(
        'wpuf-btn',
        `wpuf-btn--${ variant }`,
        'sm' === size && 'wpuf-btn--sm',
        BASE,
        block ? 'flex w-full' : 'inline-flex',
        disabled ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed',
        VARIANTS[ variant ] || VARIANTS.primary,
        sizing
    );
}

/**
 * @param {Object}  props
 * @param {string}  [props.variant] primary | secondary | danger | ghost | link
 * @param {string}  [props.size]    sm | md | lg
 * @param {boolean} [props.busy]    Shows the spinner and disables the button.
 * @param {boolean} [props.block]   Full width.
 * @param {string}  [props.href]    Renders a link with the button look.
 */
export const Button = forwardRef( function Button( { variant = 'primary', size = 'md', busy = false, block = false, icon = false, className = '', children, type = 'button', disabled, href, ...rest }, ref ) {
    const classes = cn( buttonClasses( { variant, size, icon, block } ), busy && 'is-busy', className );

    // A link with the button look (Pay Now, Browse plans); a disabled or busy one is a button.
    if ( href && ! disabled && ! busy ) {
        return (
            <a ref={ ref } href={ href } className={ classes } { ...rest }>
                { children }
            </a>
        );
    }

    return (
        <button
            ref={ ref }
            type={ type }
            className={ classes }
            disabled={ disabled || busy }
            aria-busy={ busy || undefined }
            { ...rest }
        >
            { busy && <span className={ SPINNER } aria-hidden="true" /> }
            { children }
        </button>
    );
} );

/**
 * A square button with only an icon: the label is its accessible name and tooltip.
 *
 * @param {Object} props
 * @param {string} props.label   Accessible name.
 * @param {string} [props.variant] Default ghost.
 * @param {string} [props.size]    sm | md | lg
 */
export const IconButton = forwardRef( function IconButton( { label, variant = 'ghost', size = 'md', children, ...rest }, ref ) {
    return (
        <Button ref={ ref } variant={ variant } size={ size } icon aria-label={ label } title={ label } { ...rest }>
            { children }
        </Button>
    );
} );

export default Button;
