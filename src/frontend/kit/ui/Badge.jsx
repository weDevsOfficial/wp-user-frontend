/**
 * Badge (the kit's Pill): a small rounded label in a tone.
 *
 * @since WPUF_SINCE
 */
import cn from './cn';

const BASE = 'inline-flex items-center gap-1 py-0.5 px-2.5 rounded-[999px] text-[12px] font-medium leading-[1.5] whitespace-nowrap';

export const TONES = {
    gray: 'bg-fe-hover text-fe-text',
    green: 'bg-fe-success-soft text-[#065f46]',
    amber: 'bg-fe-warning-soft text-[#92400e]',
    red: 'bg-fe-danger-soft text-[#991b1b]',
    blue: 'bg-fe-info-soft text-[#1e40af]',
    black: 'bg-fe-primary text-fe-primary-text',
};

/**
 * @param {Object} props
 * @param {string} [props.tone] gray | green | amber | red | blue | black
 */
export function Badge( { tone = 'gray', children, className = '' } ) {
    return <span className={ cn( 'wpuf-pill', `wpuf-pill--${ tone }`, BASE, TONES[ tone ] || TONES.gray, className ) }>{ children }</span>;
}

export default Badge;
