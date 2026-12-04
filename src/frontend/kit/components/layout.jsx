/**
 * The FlyHR profile layout pieces (frontend-react-architecture.md 2.1), as
 * our own components: Card with a title and divider, DetailList of label
 * and value rows, StatCard with a tinted icon tile, RailItem (active =
 * primary pill), Pagination. Styled with Tailwind classes; the
 * `wpuf-` BEM classes stay as hooks. The boxes other apps also print as
 * plain classes (`.wpuf-card`, the rail row, `.wpuf-pagination`, the
 * server's state card) keep their kit.css rules.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Button, cx } from './primitives';
import ServerHtml from './ServerHtml';
import { ClipboardList, Lock } from '../icons';
import { Card, CardBody, CardFooter, CardHeader } from '../ui/Card';
import { EmptyState } from '../ui/EmptyState';
import { Pagination } from '../ui/Pagination';

// The primitives live in ../ui; these names stay importable from here.
export { Card, CardBody, CardFooter, CardHeader, EmptyState, Pagination };

const DETAIL_COLUMNS = {
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-2 lg:grid-cols-3',
};

const STAT_TONE = {
    gray: 'bg-[rgba(17,24,39,0.08)] text-fe-primary',
    green: 'bg-fe-success-soft text-fe-success',
    violet: 'bg-[#f5f3ff] text-[#7c3aed]',
    amber: 'bg-fe-warning-soft text-fe-warning',
    blue: 'bg-fe-info-soft text-fe-info',
};


/** A `dl` grid of rows; rows without a value are not rendered (the FlyHR rule). */
export function DetailList( { items = [], columns = 3, className = '' } ) {
    const rows = items.filter( ( item ) => item && '' !== item.value && null !== item.value && undefined !== item.value && ( ! Array.isArray( item.value ) || item.value.length ) );

    if ( ! rows.length ) {
        return <p className="wpuf-muted">{ __( 'Nothing to show yet.', 'wp-user-frontend' ) }</p>;
    }

    return (
        <dl className={ cx( 'wpuf-details', `wpuf-details--${ columns }`, 'grid gap-x-6 gap-y-5 m-0 grid-cols-1', DETAIL_COLUMNS[ columns ], className ) }>
            { rows.map( ( item ) => (
                <div key={ item.label } className="wpuf-details__item flex items-start gap-2.5 min-w-0">
                    { item.icon && <span className="wpuf-details__icon inline-flex items-center justify-center flex-none size-7 mt-0.5 rounded-fe bg-[rgba(17,24,39,0.08)] text-fe-primary" aria-hidden="true">{ item.icon }</span> }
                    <div className="wpuf-details__text min-w-0">
                        <dt className="m-0 text-[12px] font-medium tracking-[0.04em] uppercase text-fe-muted">{ item.label }</dt>
                        <dd className="mt-0.5 mx-0 mb-0 text-[length:var(--wpuf-fe-size)] text-fe-text wrap-anywhere">{ Array.isArray( item.value ) ? item.value.join( ', ' ) : item.value }</dd>
                    </div>
                </div>
            ) ) }
        </dl>
    );
}

/**
 * @param {Object} props
 * @param {*}      props.icon  A rendered icon element.
 * @param {string} props.label
 * @param {*}      props.value
 * @param {string} [props.sub]
 * @param {string} [props.tone] gray | green | violet | amber | blue
 * @param {string} [props.href] Makes the card a link.
 */
export function StatCard( { icon, label, value, sub, tone = 'gray', href, onClick } ) {
    const Tag = href ? 'a' : ( onClick ? 'button' : 'div' );
    const props = href ? { href } : ( onClick ? { type: 'button', onClick } : {} );

    return (
        <Tag
            className={ cx(
                'wpuf-stat',
                `wpuf-stat--${ tone }`,
                'flex items-center gap-3 p-4 min-w-0 border border-fe-border rounded-fe-lg bg-fe-surface shadow-fe text-fe-text no-underline [font:inherit] text-start',
                'div' === Tag ? 'cursor-default' : 'cursor-pointer hover:border-[#d1d5db] focus-visible:outline-none focus-visible:shadow-[var(--wpuf-fe-focus),var(--wpuf-fe-shadow)]'
            ) }
            { ...props }
        >
            <span className={ cx( 'wpuf-stat__icon inline-flex items-center justify-center flex-none size-11 rounded-fe-lg', STAT_TONE[ tone ] || STAT_TONE.gray ) } aria-hidden="true">{ icon }</span>
            <span className="wpuf-stat__text flex flex-auto flex-col min-w-0">
                <span className="wpuf-stat__value text-[24px] font-bold leading-[1.2] truncate">{ value }</span>
                <span className="wpuf-stat__label text-[12px] text-fe-muted">{ sub ? `${ label } · ${ sub }` : label }</span>
            </span>
        </Tag>
    );
}

/** One row of the left rail: a real link (the URL is the contract), intercepted by the app. */
export function RailItem( { icon, label, href, active = false, onSelect, badge } ) {
    return (
        <li>
            <a
                href={ href }
                className={ cx(
                    'wpuf-account-nav-item',
                    active ? 'active bg-fe-primary text-fe-primary-text' : 'hover:bg-fe-hover hover:text-fe-text',
                    'focus-visible:outline-none focus-visible:shadow-fe-focus'
                ) }
                aria-current={ active ? 'page' : undefined }
                onClick={ ( event ) => {
                    if ( onSelect && ! event.metaKey && ! event.ctrlKey && ! event.shiftKey && 0 === event.button ) {
                        event.preventDefault();
                        onSelect();
                    }
                } }
            >
                { icon && <span className="wpuf-account-nav-item__icon inline-flex flex-none" aria-hidden="true">{ icon }</span> }
                <span className="wpuf-account-nav-item__label flex-1 min-w-0 truncate">{ label }</span>
                { badge ? <span className="wpuf-account-nav-item__badge text-[11px] py-px px-[7px] rounded-[999px] bg-fe-danger text-white">{ badge }</span> : null }
            </a>
        </li>
    );
}


/**
 * A form that cannot be filled in right now (no fields yet, closed, login
 * needed, limit reached): a centred card with a tinted icon, a title, the
 * server's message and an optional button, instead of a bare notice.
 *
 * @param {Object} props
 * @param {Object} props.state Schema state: reason, title, message (HTML from the server), action { label, url }
 */
export function StateCard( { state = {} } ) {
    const Icon = 'empty' === state.reason ? ClipboardList : Lock;

    return (
        <div className={ cx( 'wpuf-state-card', state.reason && `wpuf-state-card--${ state.reason }` ) } role="status">
            <span className="wpuf-state-card__icon" aria-hidden="true"><Icon size={ 22 } /></span>
            { state.title && <h3 className="wpuf-state-card__title">{ state.title }</h3> }
            { state.message && <ServerHtml html={ state.message } className="wpuf-state-card__text" /> }
            { state.action?.url && (
                <Button href={ state.action.url }>{ state.action.label }</Button>
            ) }
        </div>
    );
}
