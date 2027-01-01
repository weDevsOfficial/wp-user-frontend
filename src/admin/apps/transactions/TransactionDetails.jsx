/**
 * Every field of one payment: amount and status up top, then payment,
 * buyer, item and gateway sections with icons, and the payment's actions.
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { Button, Modal } from '@wpuf/components';
import { CalendarDays, CircleCheck, Clock, CreditCard, ExternalLink, FileText, Hash, Mail, MapPin, Package, Percent, Receipt, Tag, User, UserRound, Wallet } from 'lucide-react';

import StatusBadge from './StatusBadge';

/**
 * A link when the URL is there, else the text.
 *
 * @param {Object} props
 * @param {Object} props.item { title|code|name, url }.
 */
const Linked = ( { item } ) => {
    if ( ! item ) {
        return null;
    }

    const text = item.title || item.code || item.name;

    return item.url ? <a href={ item.url } className="font-medium text-primary no-underline hover:underline">{ text }</a> : text;
};

/**
 * "All payments …" under a user, pack or coupon: narrows the list to it.
 *
 * @param {Object}   props
 * @param {Function} props.onClick () => void
 * @param {*}        props.children Label.
 */
const ScopeLink = ( { onClick, children } ) => (
    <button
        type="button"
        onClick={ onClick }
        className="ms-2 cursor-pointer border-0 bg-transparent p-0 text-xs text-gray-500 hover:text-primary hover:underline"
    >
        { children }
    </button>
);

/**
 * Whether a row has something to show (a list of parts may hold only `false`).
 *
 * @param {*} value Children.
 *
 * @return {boolean} Has a value.
 */
const hasValue = ( value ) => ( Array.isArray( value ) ? value.some( hasValue ) : Boolean( value ) || 0 === value );

/**
 * @param {Object}   props
 * @param {Function} props.icon     lucide icon.
 * @param {*}        props.label    Label.
 * @param {*}        props.children Value.
 */
const Row = ( { icon: Icon, label, children } ) => (
    <div className="flex items-start gap-3 py-1.5 text-sm leading-5">
        <dt className="flex w-40 shrink-0 items-center gap-2 text-gray-500">
            <Icon size={ 15 } strokeWidth={ 1.75 } className="shrink-0 text-gray-400" aria-hidden="true" />
            { label }
        </dt>
        <dd className="m-0 min-w-0 flex-1 break-words text-gray-900">{ hasValue( children ) ? children : <span className="text-gray-400">–</span> }</dd>
    </div>
);

/**
 * @param {Object} props
 * @param {*}      props.title    Section title.
 * @param {*}      [props.action] Link at the right of the title.
 * @param {*}      props.children Rows.
 */
const Group = ( { title, action, children } ) => (
    <section className="px-5 py-4">
        <div className="mb-2 flex items-center justify-between gap-3">
            <h3 className="m-0 text-sm font-semibold text-gray-900">{ title }</h3>
            { action }
        </div>
        <dl className="m-0">{ children }</dl>
    </section>
);

/**
 * @param {Object}   props
 * @param {Object}   props.row       Payment row (null: closed).
 * @param {Function} props.onClose   () => void
 * @param {Function} props.onAction  ( action, rows ) => void
 * @param {boolean}  props.canManage Actions allowed.
 * @param {Function} [props.onScope] ( key, id ) => void: list one user's / pack's / coupon's payments.
 * @param {Function} [props.onGatewaySettings] () => void: open the payment settings.
 * @param {Function} [props.onWebhooks] ( transactionId ) => void: show this payment's webhook events.
 */
export default function TransactionDetails( { row, onClose, onAction, canManage, onScope, onGatewaySettings, onWebhooks } ) {
    if ( ! row ) {
        return null;
    }

    const address = Object.values( row.payer_address || {} ).filter( Boolean ).join( ', ' );
    const pending = 'pending' === row.status;
    const StatusIcon = pending ? Clock : CircleCheck;

    return (
        /* translators: %d: payment ID */
        <Modal open onClose={ onClose } title={ sprintf( __( 'Payment #%d', 'wp-user-frontend' ), row.id ) } className="gap-0 p-0 sm:max-w-xl" titleClassName="px-6 pt-5 pb-4">
            { /* The body scrolls between the title and the actions on a short screen. */ }
            <div className="max-h-[70vh] overflow-y-auto border-0 border-t border-solid border-gray-200 px-6 py-5">
                <div className="flex items-center gap-4 rounded-xl border border-solid border-gray-200 bg-gray-50 px-5 py-4">
                    <span className={ `inline-flex size-12 shrink-0 items-center justify-center rounded-full ${ pending ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-primary' }` } aria-hidden="true">
                        <StatusIcon size={ 24 } strokeWidth={ 1.75 } />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="m-0 text-2xl font-semibold leading-tight text-gray-900">{ row.amounts.total }</p>
                        <p className="m-0 mt-1 flex items-center gap-1.5 text-sm text-gray-500">
                            <CalendarDays size={ 14 } aria-hidden="true" />
                            { row.date }
                        </p>
                    </div>
                    <StatusBadge status={ row.status } />
                </div>

                <div className="mt-4 overflow-hidden rounded-xl border border-solid border-gray-200 bg-white [&>*]:border-0 [&>*:not(:first-child)]:border-t [&>*:not(:first-child)]:border-solid [&>*:not(:first-child)]:border-gray-200">
                    <Group title={ __( 'Payment', 'wp-user-frontend' ) }>
                        <Row icon={ Receipt } label={ __( 'Subtotal', 'wp-user-frontend' ) }>{ row.amounts.subtotal }</Row>
                        { ( row.coupon || row.amounts.discount ) && (
                            <Row icon={ Tag } label={ __( 'Coupon', 'wp-user-frontend' ) }>
                                { row.coupon && <Linked item={ row.coupon } /> }
                                { row.amounts.discount && <span className="ms-2 text-gray-500">−{ row.amounts.discount }</span> }
                                { row.coupon && onScope && <ScopeLink onClick={ () => onScope( 'coupon_id', row.coupon.id ) }>{ __( 'All payments with it', 'wp-user-frontend' ) }</ScopeLink> }
                            </Row>
                        ) }
                        <Row icon={ Receipt } label={ __( 'Cost (before tax)', 'wp-user-frontend' ) }>{ row.amounts.cost }</Row>
                        { parseFloat( row.tax ) > 0 && <Row icon={ Percent } label={ __( 'Tax', 'wp-user-frontend' ) }>{ row.amounts.tax }</Row> }
                        <div className="mt-2 flex items-center gap-3 border-0 border-t border-dashed border-gray-200 pt-3 text-sm">
                            <dt className="flex w-40 shrink-0 items-center gap-2 font-medium text-gray-900">
                                <Wallet size={ 15 } strokeWidth={ 1.75 } className="shrink-0 text-gray-400" aria-hidden="true" />
                                { __( 'Total', 'wp-user-frontend' ) }
                            </dt>
                            <dd className="m-0 flex-1 font-semibold text-gray-900">{ row.amounts.total }</dd>
                        </div>
                    </Group>

                    <Group title={ __( 'Buyer', 'wp-user-frontend' ) }>
                        <Row icon={ User } label={ __( 'User', 'wp-user-frontend' ) }>
                            { row.user && <Linked item={ row.user } /> }
                            { row.user && onScope && <ScopeLink onClick={ () => onScope( 'user_id', row.user.id ) }>{ __( 'All payments by this user', 'wp-user-frontend' ) }</ScopeLink> }
                        </Row>
                        { row.payer && <Row icon={ UserRound } label={ __( 'Payer', 'wp-user-frontend' ) }>{ row.payer }</Row> }
                        <Row icon={ Mail } label={ __( 'Email', 'wp-user-frontend' ) }>{ row.payer_email }</Row>
                        { address && <Row icon={ MapPin } label={ __( 'Address', 'wp-user-frontend' ) }>{ address }</Row> }
                    </Group>

                    <Group title={ __( 'Item', 'wp-user-frontend' ) }>
                        { row.pack && (
                            <Row icon={ Package } label={ __( 'Subscription', 'wp-user-frontend' ) }>
                                <Linked item={ row.pack } />
                                { onScope && <ScopeLink onClick={ () => onScope( 'pack_id', row.pack.id ) }>{ __( 'All payments for this pack', 'wp-user-frontend' ) }</ScopeLink> }
                            </Row>
                        ) }
                        { row.post && <Row icon={ FileText } label={ __( 'Post', 'wp-user-frontend' ) }><Linked item={ row.post } /></Row> }
                        { ! row.pack && ! row.post && <Row icon={ Package } label={ __( 'Item', 'wp-user-frontend' ) } /> }
                    </Group>

                    <Group
                        title={ __( 'Gateway', 'wp-user-frontend' ) }
                        action={ onGatewaySettings && <ScopeLink onClick={ onGatewaySettings }>{ __( 'Gateway settings', 'wp-user-frontend' ) }</ScopeLink> }
                    >
                        <Row icon={ CreditCard } label={ __( 'Method', 'wp-user-frontend' ) }>
                            <span className="inline-flex items-center gap-2">
                                { row.gateway_logo && <img src={ row.gateway_logo } alt="" className="h-4 w-5 object-contain" /> }
                                <span className="font-medium">{ row.gateway_label || row.gateway }</span>
                            </span>
                        </Row>
                        { row.transaction_id && (
                            <Row icon={ Hash } label={ __( 'Transaction ID', 'wp-user-frontend' ) }>
                                { row.transaction_id && row.transaction_url ? (
                                    /* The payment at the gateway (PayPal activity, Stripe dashboard). */
                                    <a href={ row.transaction_url } target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-primary no-underline hover:underline">
                                        { row.transaction_id }
                                        <ExternalLink size={ 14 } aria-hidden="true" />
                                        <span className="sr-only">{ __( '(opens the payment at the gateway)', 'wp-user-frontend' ) }</span>
                                    </a>
                                ) : row.transaction_id }
                                { onWebhooks && <ScopeLink onClick={ () => onWebhooks( row.transaction_id ) }>{ __( 'Webhook events', 'wp-user-frontend' ) }</ScopeLink> }
                            </Row>
                        ) }
                    </Group>
                </div>
            </div>

            { canManage && ( 'order' === row.kind || 'transaction' === row.kind ) && (
                <div className="flex justify-end gap-3 border-0 border-t border-solid border-gray-200 bg-gray-50 px-6 py-4">
                    { 'order' === row.kind && (
                        <>
                            <Button variant="danger-outline" onClick={ () => onAction( 'reject', [ row ] ) }>{ __( 'Reject', 'wp-user-frontend' ) }</Button>
                            <Button onClick={ () => onAction( 'accept', [ row ] ) }>{ __( 'Accept', 'wp-user-frontend' ) }</Button>
                        </>
                    ) }
                    { 'transaction' === row.kind && (
                        <Button variant="danger-outline" onClick={ () => onAction( 'delete', [ row ] ) }>{ __( 'Delete', 'wp-user-frontend' ) }</Button>
                    ) }
                </div>
            ) }
        </Modal>
    );
}
