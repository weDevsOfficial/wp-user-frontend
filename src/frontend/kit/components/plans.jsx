/**
 * Subscription pieces shared by the plans app (`[wpuf_sub_pack]`,
 * `[wpuf_sub_info]`) and the account page's Subscription section:
 * PlanCard (one pack), SubscriptionCard (the user's subscription) and
 * CancelPlanForm (the classic cancel POST, after a confirm dialog).
 *
 * Data: Subscription_Schema::packs() / info(). Buying is a plain link to the
 * URL the server built (registration or the payment page); cancelling posts
 * the classic fields to the page, so Payment_Flow::user_subscription_cancel()
 * and its hooks run as before.
 *
 * @since WPUF_SINCE
 */
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Check, CalendarClock, BadgeDollarSign, ClipboardList, RotateCcw } from '../icons';
import { EmptyState } from './layout';
import confirmDialog from '../ui/dialog';
import { Button, Pill, cx } from './primitives';
import { buttonClasses } from '../ui/Button';
import cn from '../ui/cn';
import ServerHtml from './ServerHtml';

const VISIBLE_FEATURES = 5;

// Shared by PlanCard and SubscriptionCard (the price figure; its size is set per card).
const AMOUNT = 'wpuf-plan-card__amount font-bold leading-[1.2] tracking-[-0.02em] text-fe-text';
const CYCLE = 'wpuf-plan-card__cycle text-[14px] font-medium text-fe-muted';
const LIST = 'm-0 p-0 list-none';
const LIST_ITEM = 'flex items-start gap-2 m-0 text-[14px] leading-[1.45] text-fe-text';
const CHECK = 'shrink-0 mt-0.5';
const FACT = 'flex flex-col justify-center gap-1.5 min-w-0 py-3.5 px-4 bg-fe-soft';
const FACT_LABEL = 'wpuf-plan-fact__label inline-flex items-center gap-1.5 m-0 text-[12px] font-semibold leading-[1.4] tracking-[0.04em] uppercase text-fe-muted';
const FACT_VALUE = 'wpuf-plan-fact__value flex flex-wrap items-baseline gap-1.5 m-0 text-[15px] font-semibold leading-[1.4] text-fe-text';
const SUBHEAD = 'mt-0 mx-0 mb-2 text-[12px] font-semibold text-fe-muted uppercase tracking-[0.04em]';

/**
 * The classic cancel form: hidden fields from the server, a confirm, then a
 * native submit (no fetch: the handler redirects and prints its own notices).
 *
 * @param {Object} props
 * @param {Object} props.fields Field name => value (Subscription_Schema cancel fields)
 * @param {string} [props.label]
 * @param {string} [props.size]  md (next to the card's other buttons) | sm
 */
export function CancelPlanForm( { fields, label = __( 'Cancel subscription', 'wp-user-frontend' ), size = 'md' } ) {
    const form = useRef( null );
    const [ busy, setBusy ] = useState( false );

    if ( ! fields ) {
        return null;
    }

    const onSubmit = async ( event ) => {
        event.preventDefault();

        const ok = await confirmDialog( {
            title: __( 'Cancel this subscription?', 'wp-user-frontend' ),
            text: __( 'Your pack stops at once and you lose what is left of it.', 'wp-user-frontend' ),
            confirmText: __( 'Cancel subscription', 'wp-user-frontend' ),
        } );

        if ( ok && form.current ) {
            setBusy( true );
            HTMLFormElement.prototype.submit.call( form.current );
        }
    };

    return (
        <form ref={ form } method="post" action="" className="wpuf-plan-cancel m-0" onSubmit={ onSubmit }>
            { Object.keys( fields ).map( ( name ) => (
                <input key={ name } type="hidden" name={ name } value={ fields[ name ] } />
            ) ) }
            { /* name as develop's Cancel button (input[name="wpuf_user_subscription_cancel"]); the hidden fields carry what the server reads. */ }
            <Button type="submit" name="wpuf_user_subscription_cancel" value={ label } variant="danger" size={ size } busy={ busy }>{ label }</Button>
        </form>
    );
}

/**
 * One subscription pack.
 *
 * @param {Object} props
 * @param {Object} props.card  Subscription_Schema card
 * @param {string} [props.color] The "button color" setting
 */
export function PlanCard( { card, color = '' } ) {
    const [ open, setOpen ] = useState( false );
    const features = card.features || [];
    const hidden = Math.max( 0, features.length - VISIBLE_FEATURES );
    const shown = open ? features : features.slice( 0, VISIBLE_FEATURES );
    const style = color ? { '--wpuf-plan-accent': color } : undefined;

    return (
        <article
            className={ cx(
                'wpuf-plan-card',
                `wpuf-pack-${ card.id }`,
                card.featured && 'is-featured',
                card.current && 'is-current',
                '[--wpuf-plan-accent:var(--wpuf-fe-primary)] relative flex flex-1 flex-col gap-3 w-full rounded-fe-lg bg-white transition-[box-shadow,border-color] duration-150 ease-[ease]',
                // The highlighted plan: a 2px accent border (1px less padding keeps the content level), the ribbon on top.
                card.featured
                    ? 'mt-[30px] p-[23px] border-2 rounded-t-none shadow-[0_10px_24px_rgba(17,24,39,0.1)]'
                    : 'p-6 border shadow-fe hover:shadow-[0_4px_12px_rgba(17,24,39,0.08)]',
                card.current ? 'border-[#a7f3d0]' : ( card.featured ? 'border-[var(--wpuf-plan-accent)]' : 'border-fe-border' )
            ) }
            style={ style }
        >
            { /* "Highlight this plan" (pack setting): a ribbon with its label, on top of the card
               (in its 30px top margin, or the plans grid's row space: plans.css), so the card bodies of a row stay aligned. */ }
            { card.featured && (
                <div className="wpuf-plan-card__ribbon absolute right-[-2px] bottom-full left-[-2px] h-[30px] px-3 py-0 rounded-t-fe-lg bg-[var(--wpuf-plan-accent)] text-white text-[12px] font-semibold leading-[30px] tracking-[0.06em] text-center uppercase truncate">{ card.badge || __( 'Most popular', 'wp-user-frontend' ) }</div>
            ) }
            <header className="wpuf-plan-card__head flex items-start justify-between gap-3">
                <h3 className="wpuf-plan-card__title m-0 text-[17px] font-semibold leading-[1.4] text-fe-text">{ card.title }</h3>
                { card.current && <Pill tone="green">{ __( 'Current plan', 'wp-user-frontend' ) }</Pill> }
            </header>

            { card.description && <ServerHtml html={ card.description } className="wpuf-plan-card__desc text-[14px] leading-[1.5] text-fe-muted" /> }

            <div className="wpuf-plan-card__price flex flex-wrap items-baseline gap-1.5">
                <span className={ cx( AMOUNT, 'text-[30px]' ) }>{ card.price }</span>
                { ! card.free && card.cycle && <span className={ CYCLE }>{ card.cycle }</span> }
            </div>
            { card.trial && <p className="wpuf-plan-card__trial m-0 text-[13px] text-fe-muted">{ card.trial }</p> }

            <div className="wpuf-plan-card__action mt-1">
                { card.disabled || ! card.url ? (
                    <span className={ cn( buttonClasses( { variant: 'secondary', block: true, disabled: true } ), 'wpuf-plan-card__button is-disabled' ) } aria-disabled="true">{ card.button }</span>
                ) : (
                    <Button href={ card.url } block className="wpuf-plan-card__button wpuf-subscription-buy-btn">{ card.button }</Button>
                ) }
            </div>

            { features.length > 0 && (
                <div className="wpuf-plan-card__features pt-3 border-t border-t-fe-border">
                    <ul className={ cx( LIST, 'flex flex-col gap-2' ) }>
                        { shown.map( ( feature, index ) => (
                            <li key={ index } className={ LIST_ITEM }>
                                <Check size={ 16 } aria-hidden="true" className={ cx( CHECK, 'text-[var(--wpuf-plan-accent)]' ) } />
                                <span>{ feature }</span>
                            </li>
                        ) ) }
                    </ul>
                    { hidden > 0 && (
                        <button type="button" className="wpuf-plan-card__more mt-2.5 p-0 border-none border-current bg-transparent bg-none [font-family:inherit] leading-[inherit] text-[13px] font-semibold text-[var(--wpuf-plan-accent)] cursor-pointer hover:underline" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
                            { open
                                ? __( 'See less', 'wp-user-frontend' )
                                /* translators: %d: number of more features */
                                : sprintf( _n( 'See %d more feature', 'See %d more features', hidden, 'wp-user-frontend' ), hidden ) }
                        </button>
                    ) }
                </div>
            ) }
        </article>
    );
}

/**
 * What the plan includes: the first items, the rest behind "Show all".
 *
 * @param {Object}   props
 * @param {string[]} props.features Feature lines
 */
function PlanFeatures( { features } ) {
    const [ open, setOpen ] = useState( false );
    const shown = open ? features : features.slice( 0, 4 );

    return (
        <div className="wpuf-plan-status__features">
            <h4 className={ SUBHEAD }>{ __( 'Plan includes', 'wp-user-frontend' ) }</h4>
            <ul className={ cx( LIST, 'flex flex-col gap-2' ) }>
                { shown.map( ( feature ) => (
                    <li key={ feature } className={ LIST_ITEM }>
                        <Check size={ 16 } aria-hidden="true" className={ cx( CHECK, 'text-[#059669]' ) } />
                        <span>{ feature }</span>
                    </li>
                ) ) }
            </ul>
            { /* p-0! (important) beats the sm size padding: cn adds classes, it does not merge them. */ }
            { features.length > 4 && (
                <Button variant="link" size="sm" className="wpuf-plan-status__more mt-2 p-0!" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
                    { open
                        ? __( 'Show less', 'wp-user-frontend' )
                        /* translators: %d: number of plan features */
                        : sprintf( __( 'Show all (%d)', 'wp-user-frontend' ), features.length ) }
                </Button>
            ) }
        </div>
    );
}

/**
 * The user's subscription.
 *
 * @param {Object} props
 * @param {Object} props.info Subscription_Schema::info()
 */
export function SubscriptionCard( { info } ) {
    const browse = info.packs_url && (
        <Button href={ info.packs_url }>{ __( 'Browse plans', 'wp-user-frontend' ) }</Button>
    );
    let body;

    if ( 'active' === info.state || 'expired' === info.state ) {
        const expired = 'expired' === info.state;

        body = (
            <section className={ cx( 'wpuf-plan-status', expired && 'is-expired', 'flex flex-col gap-4 p-6 border border-fe-border rounded-fe-lg bg-white shadow-fe' ) }>
                <header className="wpuf-plan-status__head flex items-center gap-3">
                    <span className={ cx( 'wpuf-plan-status__icon inline-flex items-center justify-center shrink-0 size-10 rounded-fe', expired ? 'bg-fe-danger-soft text-[#b91c1c]' : 'bg-fe-success-soft text-[#047857]' ) } aria-hidden="true"><BadgeDollarSign size={ 20 } /></span>
                    <div className="wpuf-plan-status__title flex-1 min-w-0 text-[13px]">
                        <span className="wpuf-muted">{ __( 'Current plan', 'wp-user-frontend' ) }</span>
                        <h3 className="mt-0.5 mx-0 mb-0 text-[17px] font-semibold leading-[1.4] text-fe-text">{ info.pack?.title }</h3>
                    </div>
                    <Pill tone={ expired ? 'red' : 'green' }>{ expired ? __( 'Expired', 'wp-user-frontend' ) : __( 'Active', 'wp-user-frontend' ) }</Pill>
                </header>

                { /* Price and dates side by side: a label over each value (no wrapping next to a label). */ }
                <dl className="wpuf-plan-status__facts grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-px m-0 overflow-hidden border border-fe-border rounded-fe-lg bg-fe-border">
                    <div className={ cx( 'wpuf-plan-fact wpuf-plan-fact--price', FACT ) }>
                        <dt className={ FACT_LABEL }>{ __( 'Price', 'wp-user-frontend' ) }</dt>
                        <dd className={ FACT_VALUE }>
                            <span className={ cx( AMOUNT, 'text-[24px]' ) }>{ info.price }</span>
                            { info.cycle && <span className={ CYCLE }>{ info.cycle }</span> }
                        </dd>
                    </div>
                    { ( info.dates || [] ).map( ( date ) => (
                        <div className={ cx( 'wpuf-plan-fact', FACT ) } key={ date.label }>
                            <dt className={ FACT_LABEL }>
                                <CalendarClock size={ 14 } aria-hidden="true" />
                                { date.label }
                            </dt>
                            <dd className={ FACT_VALUE }>{ date.value }</dd>
                        </div>
                    ) ) }
                    { ! expired && (
                        <div className={ cx( 'wpuf-plan-fact wpuf-plan-fact--billing', FACT ) }>
                            <dt className={ FACT_LABEL }>
                                <RotateCcw size={ 14 } aria-hidden="true" />
                                { __( 'Billing', 'wp-user-frontend' ) }
                            </dt>
                            <dd className={ FACT_VALUE }>{ info.cancel ? __( 'Renews automatically', 'wp-user-frontend' ) : __( 'One-time payment', 'wp-user-frontend' ) }</dd>
                        </div>
                    ) }
                </dl>

                { /* Usage first (what the user acts on), then what the plan includes: side by side when the card has room. */ }
                { ( ( info.limits || [] ).length > 0 || ( info.features || [] ).length > 0 ) && (
                    <div className="wpuf-plan-status__body grid grid-cols-[repeat(auto-fit,minmax(min(260px,100%),1fr))] gap-x-8 gap-y-5">
                        { ( info.limits || [] ).length > 0 && (
                            <div className="wpuf-plan-status__limits">
                                <h4 className={ SUBHEAD }>{ __( 'What is left', 'wp-user-frontend' ) }</h4>
                                <ul className={ cx( LIST, 'grid grid-cols-[repeat(auto-fill,minmax(120px,1fr))] gap-2' ) }>
                                    { info.limits.map( ( limit ) => (
                                        <li key={ limit.label } className="flex flex-col gap-0.5 m-0 py-3 px-3.5 rounded-fe bg-fe-soft text-[13px]">
                                            <strong className="text-[20px] font-bold leading-[1.3] text-fe-text tabular-nums">{ limit.value }</strong>
                                            <span className="wpuf-muted">{ limit.label }</span>
                                        </li>
                                    ) ) }
                                </ul>
                            </div>
                        ) }
                        { ( info.features || [] ).length > 0 && <PlanFeatures features={ info.features } /> }
                    </div>
                ) }

                { expired && <p className="wpuf-plan-status__note m-0 text-[14px] text-[#b91c1c]">{ __( 'Your subscription has expired. Pick a plan to keep posting.', 'wp-user-frontend' ) }</p> }

                <footer className="wpuf-plan-status__actions flex flex-wrap items-center gap-2 pt-4 border-t border-t-fe-border">
                    { info.packs_url && (
                        <Button variant={ expired ? 'primary' : 'secondary' } href={ info.packs_url }>
                            { expired ? __( 'Renew subscription', 'wp-user-frontend' ) : __( 'Change plan', 'wp-user-frontend' ) }
                        </Button>
                    ) }
                    { ! expired && <CancelPlanForm fields={ info.cancel } /> }
                </footer>
            </section>
        );
    } else {
        const texts = {
            none: [ __( 'No active subscription', 'wp-user-frontend' ), __( 'You have not subscribed to any package yet.', 'wp-user-frontend' ) ],
            pending: [
                info.pack?.title
                    /* translators: %s: pack name */
                    ? sprintf( __( '%s: payment pending', 'wp-user-frontend' ), info.pack.title )
                    : __( 'Your plan is not active yet', 'wp-user-frontend' ),
                __( 'You may have processed your payment, but the pack is not active yet.', 'wp-user-frontend' ),
            ],
            missing: [ __( 'Subscription not found', 'wp-user-frontend' ), __( 'Your subscription pack is not exists. Please contact admin.', 'wp-user-frontend' ) ],
            guest: [ __( 'Log in to see your subscription', 'wp-user-frontend' ), '' ],
        };
        const [ title, text ] = texts[ info.state ] || texts.none;

        body = (
            <div role="status">
                <EmptyState
                    icon={ ClipboardList }
                    title={ title }
                    description={ text }
                    actions={ 'none' === info.state && browse }
                    className={ cx( 'wpuf-card', `wpuf-state-card--plan-${ info.state }` ) }
                />
            </div>
        );
    }

    return (
        <>
            { body }
            { info.slots?.extra && <ServerHtml html={ info.slots.extra } className="wpuf-plan-extra mt-4" slug="subscription" /> }
        </>
    );
}
