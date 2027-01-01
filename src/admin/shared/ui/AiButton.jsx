/**
 * The button of the AI actions (AI Form Builder on the forms lists, Create with
 * AI on the dashboard, AI generated options in the builder): white with a green
 * border, the AI builder's sparkles and a soft green glow on hover, so every AI
 * entry point looks like the AI form builder it opens.
 *
 * @since WPUF_SINCE
 */
import { cn } from '@wedevs/plugin-ui';

/** The sparkles of the AI form builder. */
function Sparkles( { size } ) {
    return (
        <svg width={ size } height={ size } viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false" className="shrink-0">
            <g stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                <path d="M8.17766 13.2532L7.5 15.625L6.82234 13.2532C6.4664 12.0074 5.4926 11.0336 4.24682 10.6777L1.875 10L4.24683 9.32234C5.4926 8.9664 6.4664 7.9926 6.82234 6.74682L7.5 4.375L8.17766 6.74683C8.5336 7.9926 9.5074 8.9664 10.7532 9.32234L13.125 10L10.7532 10.6777C9.5074 11.0336 8.5336 12.0074 8.17766 13.2532Z" />
                <path d="M15.2157 7.26211L15 8.125L14.7843 7.26212C14.5324 6.25444 13.7456 5.46764 12.7379 5.21572L11.875 5L12.7379 4.78428C13.7456 4.53236 14.5324 3.74556 14.7843 2.73789L15 1.875L15.2157 2.73788C15.4676 3.74556 16.2544 4.53236 17.2621 4.78428L18.125 5L17.2621 5.21572C16.2544 5.46764 15.4676 6.25444 15.2157 7.26211Z" />
                <path d="M14.0785 17.1394L13.75 18.125L13.4215 17.1394C13.2348 16.5795 12.7955 16.1402 12.2356 15.9535L11.25 15.625L12.2356 15.2965C12.7955 15.1098 13.2348 14.6705 13.4215 14.1106L13.75 13.125L14.0785 14.1106C14.2652 14.6705 14.7045 15.1098 15.2644 15.2965L16.25 15.625L15.2644 15.9535C14.7045 16.1402 14.2652 16.5795 14.0785 17.1394Z" />
            </g>
        </svg>
    );
}

/**
 * @param {Object}   props
 * @param {string}   props.children  Label.
 * @param {Function} props.onClick
 * @param {string}   [props.size]    'lg' (page actions, 40px), 'md' (empty states, 36px, as Button md) or 'sm' (inline, 28px).
 * @param {string}   [props.title]
 * @param {string}   [props.className]
 */
export default function AiButton( { children, onClick, size = 'lg', title, className, ...rest } ) {
    const small = 'sm' === size;

    return (
        <button
            type="button"
            title={ title }
            onClick={ onClick }
            className={ cn(
                'inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-md border border-solid border-emerald-300 bg-white font-semibold text-emerald-700 shadow-xs transition-[background-color,border-color,box-shadow] duration-150 hover:border-emerald-400 hover:bg-emerald-50/60 hover:shadow-[0_4px_14px_-6px_rgba(16,185,129,0.45)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:cursor-not-allowed disabled:opacity-60',
                { sm: 'h-7 px-2 text-xs', md: 'h-9 px-4 text-sm' }[ size ] || 'h-10 px-4 text-sm',
                className
            ) }
            { ...rest }
        >
            <Sparkles size={ small ? 14 : 16 } />
            { children }
        </button>
    );
}
