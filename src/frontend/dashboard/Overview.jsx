/**
 * The overview blocks: the status cards (a click filters the list), the
 * "needs your attention" card, and the side cards: plan, recent comments,
 * recent payments. Data from Dashboard_Overview; each block only when the
 * owner switched it on (the server sends nothing otherwise).
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { Avatar, Button, Card, EmptyState, Pill, StatCard, cx, icons } from '@wpuf/frontend-kit';

const { AlertCircle, BadgeDollarSign, CalendarClock, CheckCircle2, Clock, FileText, Lock, MessageSquare, Receipt } = icons;

const STAT_ICONS = {
    publish: CheckCircle2,
    pending: Clock,
    draft: FileText,
    future: CalendarClock,
};

/**
 * @param {Object}   props
 * @param {Array}    props.stats    Status cards.
 * @param {string}   props.active   Status filter in use.
 * @param {Function} props.onSelect Called with a status ('' clears).
 */
export function StatusCards( { stats, active, onSelect } ) {
    return (
        <div className="wpuf-dashboard-stats grid grid-cols-4 gap-4 @max-[720px]:grid-cols-2" role="group" aria-label={ __( 'Posts by status', 'wp-user-frontend' ) }>
            { stats.map( ( stat ) => {
                const Icon = STAT_ICONS[ stat.status ] || FileText;
                const on = active === stat.status;

                return (
                    <div key={ stat.status } className={ cx( 'wpuf-dashboard-stats__item', on && 'is-active' ) }>
                        <StatCard
                            icon={ <Icon size={ 20 } strokeWidth={ 1.9 } /> }
                            label={ stat.label }
                            value={ stat.count }
                            tone={ stat.tone }
                            onClick={ () => onSelect( on ? '' : stat.status ) }
                        />
                    </div>
                );
            } ) }
        </div>
    );
}

// A row of the plan limits and payments lists: label left, value right, a line between rows.
const ROW = 'flex items-center justify-between gap-3 m-0 py-2 px-0 border-b border-b-fe-border last:[border-bottom:0]';

const TONE_ICON = { danger: Lock, warning: AlertCircle, info: AlertCircle };

// Row background and icon colour per tone (the icon span inherits the colour).
const ATTENTION_TONE = {
    warning: 'bg-fe-warning-soft [&>.wpuf-dashboard-attention__icon]:text-fe-warning',
    danger: 'bg-fe-danger-soft [&>.wpuf-dashboard-attention__icon]:text-fe-danger',
    info: 'bg-fe-info-soft [&>.wpuf-dashboard-attention__icon]:text-fe-info',
};

/**
 * @param {Object}   props
 * @param {Array}    props.items    Attention items.
 * @param {Function} props.onFilter Called with a status for an item that filters the list.
 */
export function Attention( { items, onFilter } ) {
    return (
        <Card className="wpuf-dashboard-attention" title={ __( 'Needs your attention', 'wp-user-frontend' ) }>
            <ul className="wpuf-dashboard-attention__list flex flex-col gap-2 m-0 p-0 list-none">
                { items.map( ( item ) => {
                    const Icon = TONE_ICON[ item.tone ] || AlertCircle;

                    return (
                        <li key={ item.key } className={ cx( `wpuf-dashboard-attention__item is-${ item.tone }`, 'flex items-center gap-3 m-0 py-2.5 px-3 rounded-fe @max-[480px]:flex-wrap', ATTENTION_TONE[ item.tone ] || ATTENTION_TONE.warning ) }>
                            <span className="wpuf-dashboard-attention__icon inline-flex" aria-hidden="true"><Icon size={ 16 } /></span>
                            <span className="wpuf-dashboard-attention__text flex-auto min-w-0">{ item.text }</span>
                            { item.action?.url && <Button size="sm" variant="secondary" href={ item.action.url }>{ item.action.label }</Button> }
                            { item.action?.filter && <Button size="sm" variant="secondary" onClick={ () => onFilter( item.action.filter ) }>{ item.action.label }</Button> }
                        </li>
                    );
                } ) }
            </ul>
        </Card>
    );
}

/**
 * The plan in a side card: name, state, price, dates, what is left.
 *
 * @param {Object} props
 * @param {Object} props.plan Plan data (Subscription_Schema::info()).
 */
export function PlanCard( { plan } ) {
    const active = 'active' === plan.state;
    const expired = 'expired' === plan.state;
    const states = {
        none: __( 'You have not subscribed to any package yet.', 'wp-user-frontend' ),
        pending: __( 'You may have processed your payment, but the pack is not active yet.', 'wp-user-frontend' ),
        missing: __( 'Your subscription pack is not exists. Please contact admin.', 'wp-user-frontend' ),
    };

    return (
        <Card className="wpuf-dashboard-side wpuf-dashboard-plan" title={ __( 'My plan', 'wp-user-frontend' ) }>
            { active || expired ? (
                <>
                    <div className="wpuf-dashboard-plan__head flex items-center gap-3">
                        <span className="wpuf-dashboard-side__tile inline-flex flex-[0_0_auto] items-center justify-center size-10 text-fe-text bg-fe-hover rounded-[12px]" aria-hidden="true"><BadgeDollarSign size={ 18 } /></span>
                        <div className="wpuf-dashboard-plan__name flex flex-auto flex-col min-w-0">
                            <strong>{ plan.pack?.title }</strong>
                            <span className="wpuf-muted">{ plan.price }{ plan.cycle ? ` · ${ plan.cycle }` : '' }</span>
                        </div>
                        <Pill tone={ expired ? 'red' : 'green' }>{ expired ? __( 'Expired', 'wp-user-frontend' ) : __( 'Active', 'wp-user-frontend' ) }</Pill>
                    </div>
                    { ( plan.dates || [] ).length > 0 && (
                        <dl className="wpuf-dashboard-side__facts flex flex-wrap gap-4 mt-4 mx-0 mb-0">
                            { plan.dates.map( ( date ) => (
                                <div key={ date.label }>
                                    <dt className="text-[11px] font-medium tracking-[0.04em] uppercase text-fe-muted">{ date.label }</dt>
                                    <dd className="mt-0.5 mx-0 mb-0 font-medium">{ date.value }</dd>
                                </div>
                            ) ) }
                        </dl>
                    ) }
                    { ( plan.limits || [] ).length > 0 && (
                        <div className="wpuf-dashboard-plan__limits">
                            <h4 className="mt-4 mx-0 mb-2 text-[12px] font-medium tracking-[0.04em] uppercase text-fe-muted">{ __( 'What is left', 'wp-user-frontend' ) }</h4>
                            <ul className="flex flex-col m-0 p-0 list-none">
                                { plan.limits.map( ( limit ) => (
                                    <li key={ limit.label } className={ cx( ROW, limit.empty && 'is-empty' ) }>
                                        <span>{ limit.label }</span>
                                        <strong className={ cx( limit.empty && 'text-fe-danger' ) }>{ limit.value }</strong>
                                    </li>
                                ) ) }
                            </ul>
                        </div>
                    ) }
                    { plan.packs_url && (
                        <Button variant={ expired ? 'primary' : 'secondary' } href={ plan.packs_url } className="wpuf-dashboard-side__button w-full mt-4">
                            { expired ? __( 'Renew subscription', 'wp-user-frontend' ) : __( 'Change plan', 'wp-user-frontend' ) }
                        </Button>
                    ) }
                </>
            ) : (
                <EmptyState
                    size="compact"
                    icon={ BadgeDollarSign }
                    title={ states[ plan.state ] || states.none }
                    actions={ plan.packs_url && <Button href={ plan.packs_url }>{ __( 'Browse plans', 'wp-user-frontend' ) }</Button> }
                />
            ) }
        </Card>
    );
}

/**
 * @param {Object} props
 * @param {Array}  props.comments Recent comments.
 */
export function CommentsCard( { comments } ) {
    return (
        <Card className="wpuf-dashboard-side wpuf-dashboard-comments" title={ __( 'Recent comments', 'wp-user-frontend' ) }>
            { ! comments.length ? (
                <EmptyState size="compact" icon={ MessageSquare } title={ __( 'No comments on your posts yet.', 'wp-user-frontend' ) } />
            ) : (
                <ul className="wpuf-dashboard-feed flex flex-col m-0 p-0 list-none">
                    { comments.map( ( comment ) => (
                        <li key={ comment.id } className="flex gap-3 m-0 py-2.5 px-0 border-b border-b-fe-border first:pt-0 last:pb-0 last:[border-bottom:0]">
                            <Avatar url={ comment.avatar } alt="" size={ 32 } />
                            <div className="wpuf-dashboard-feed__body min-w-0">
                                <p className="wpuf-dashboard-feed__title m-0 font-medium [&_a]:text-fe-text [&_a]:no-underline [&_a:hover]:underline">
                                    { /* translators: 1: comment author, 2: post title */ }
                                    <a href={ comment.url }>{ sprintf( __( '%1$s on %2$s', 'wp-user-frontend' ), comment.author, comment.post ) }</a>
                                </p>
                                <p className="wpuf-dashboard-feed__text mt-0.5 mx-0 mb-0 text-[13px] text-fe-muted">{ comment.excerpt }</p>
                                <span className="wpuf-dashboard-feed__when text-[12px] text-fe-faint">{ comment.when }</span>
                            </div>
                        </li>
                    ) ) }
                </ul>
            ) }
        </Card>
    );
}

const PAYMENT_TONE = { completed: 'green', pending: 'amber', failed: 'red', cancel: 'gray' };

const paymentLabel = ( status ) => ( {
    completed: __( 'Completed', 'wp-user-frontend' ),
    pending: __( 'Pending', 'wp-user-frontend' ),
    failed: __( 'Failed', 'wp-user-frontend' ),
    cancel: __( 'Cancelled', 'wp-user-frontend' ),
}[ status ] || status );

/**
 * @param {Object} props
 * @param {Object} props.payments { items, total, all_url }.
 */
export function PaymentsCard( { payments } ) {
    const all = payments.all_url && payments.total > payments.items.length
        ? <a className="wpuf-dashboard-side__more text-[13px] text-fe-text underline" href={ payments.all_url }>{ __( 'View all', 'wp-user-frontend' ) }</a>
        : null;

    return (
        <Card className="wpuf-dashboard-side wpuf-dashboard-payments" title={ __( 'Recent payments', 'wp-user-frontend' ) } actions={ all }>
            { ! payments.items.length ? (
                <EmptyState size="compact" icon={ Receipt } title={ __( 'No payments yet.', 'wp-user-frontend' ) } />
            ) : (
                <ul className="wpuf-dashboard-payments__list flex flex-col m-0 p-0 list-none">
                    { payments.items.map( ( payment ) => (
                        <li key={ payment.id } className={ ROW }>
                            <div className="flex flex-col min-w-0">
                                <strong>{ payment.item || __( 'Payment', 'wp-user-frontend' ) }</strong>
                                <span className="wpuf-muted">{ payment.date }</span>
                            </div>
                            <div className="wpuf-dashboard-payments__amount flex flex-col min-w-0 items-end gap-1">
                                <strong>{ payment.amount }</strong>
                                <Pill tone={ PAYMENT_TONE[ payment.status ] || 'gray' }>{ paymentLabel( payment.status ) }</Pill>
                            </div>
                        </li>
                    ) ) }
                </ul>
            ) }
        </Card>
    );
}
