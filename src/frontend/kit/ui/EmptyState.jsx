/**
 * EmptyState: the one empty state of the frontend apps (the admin
 * EmptyState "card" look), in two sizes.
 *
 * @since WPUF_SINCE
 */
import cn from './cn';
import { Inbox } from '../icons';

export const SIZES = {
    section: {
        box: 'py-12 px-6',
        icon: 'size-16',
        title: 'mt-4 text-[16px]',
        text: 'mt-1 text-[14px]',
        actions: 'mt-4',
    },
    compact: {
        box: 'pt-4 px-0 pb-2',
        icon: 'size-10',
        title: 'mt-3 text-[14px]',
        text: 'mt-0.5 text-[13px]',
        actions: 'mt-3',
    },
};

/**
 * The one empty state of the frontend apps (the admin EmptyState "card"
 * look): a tinted round badge with a muted icon, a title, an optional muted
 * line and an optional action. Size "section" fills a page section or list
 * card; "compact" fits a small side card.
 *
 * @param {Object}   props
 * @param {Function} [props.icon]        Icon component from the kit's icons (default Inbox).
 * @param {*}        props.title         Title.
 * @param {*}        [props.description] Muted text under the title.
 * @param {*}        [props.actions]     Button(s).
 * @param {string}   [props.size]        section | compact
 * @param {string}   [props.className]   Extra classes.
 */
export function EmptyState( { icon: Icon = Inbox, title, description, actions, size = 'section', className = '' } ) {
    const compact = 'compact' === size;
    const look = SIZES[ compact ? 'compact' : 'section' ];

    return (
        <div className={ cn( 'wpuf-empty-state', `wpuf-empty-state--${ compact ? 'compact' : 'section' }`, 'flex flex-col items-center text-fe-text text-center', look.box, className ) }>
            <span className={ cn( 'wpuf-empty-state__icon inline-flex flex-none items-center justify-center rounded-[999px] bg-fe-hover text-fe-faint', look.icon ) } aria-hidden="true"><Icon size={ compact ? 18 : 28 } strokeWidth={ 1.75 } /></span>
            <p className={ cn( 'wpuf-empty-state__title mb-0 mx-0 font-semibold leading-[1.5] text-fe-text', look.title ) }>{ title }</p>
            { description && <p className={ cn( 'wpuf-empty-state__text max-w-[420px] mb-0 mx-0 leading-[1.5] text-fe-muted', look.text ) }>{ description }</p> }
            { actions && <div className={ cn( 'wpuf-empty-state__actions flex flex-wrap justify-center gap-2', look.actions ) }>{ actions }</div> }
        </div>
    );
}

export default EmptyState;
