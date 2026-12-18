/**
 * Webhook events under the payments list: each delivery a payment gateway
 * (PayPal, Stripe, Razorpay) sent, with what happened to it (processed, ignored,
 * failed), kept 30 days. Collapsed by default; the events load only when it
 * opens, one page at a time. Tools > Logs shows the outgoing side (Zapier,
 * n8n, SMS) with the same table (`out`, not collapsible).
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Badge, EmptyState, ErrorState, Pagination, SearchInput, Select, Tabs } from '@wpuf/components';
import { ChevronDown, Webhook } from 'lucide-react';

import { getWebhookEvents } from './api';
import TableSkeleton from './TableSkeleton';

const PER_PAGE = 20;
const TH = 'px-2 font-normal';
const TD = 'px-2 py-2.5 align-top text-[13px]';
const TONE = { processed: 'success', ignored: 'neutral', failed: 'danger' };
const LABEL = {
    processed: __( 'Processed', 'wp-user-frontend' ),
    ignored: __( 'Ignored', 'wp-user-frontend' ),
    failed: __( 'Failed', 'wp-user-frontend' ),
};
// Outgoing calls: "processed" means the service took it.
export const OUT_LABEL = { ...LABEL, processed: __( 'Sent', 'wp-user-frontend' ) };
const GATEWAY = { paypal: 'PayPal', stripe: 'Stripe', razorpay: 'Razorpay', zapier: 'Zapier', n8n: 'n8n', sms: 'SMS' };

// The payment gateways' deliveries (Transactions).
const INCOMING = {
    load: getWebhookEvents,
    title: __( 'Webhook events', 'wp-user-frontend' ),
    description: __( 'What your payment gateways sent and what happened to it, for the last 30 days.', 'wp-user-frontend' ),
    empty: __( 'PayPal, Stripe and Razorpay send an event here for each payment, renewal and cancellation. Events are kept for 30 days.', 'wp-user-frontend' ),
    search: __( 'Payment or event ID', 'wp-user-frontend' ),
    gatewayLabel: __( 'All gateways', 'wp-user-frontend' ),
    column: __( 'Gateway', 'wp-user-frontend' ),
    labels: LABEL,
};

/**
 * @param {Object}  props
 * @param {Object}  [props.focus]       { reference, at }: open the section on one payment's events (its details' link).
 * @param {Object}  [props.source]      What to list and its words (INCOMING by default).
 * @param {boolean} [props.collapsible] A closed card that loads on open (default), or the table alone, loaded at once.
 */
export default function WebhookEvents( { focus, source = INCOMING, collapsible = true } ) {
    const [ open, setOpen ] = useState( ! collapsible );
    const [ query, setQuery ] = useState( { status: 'all', gateway: '', reference: '', page: 1 } );
    const [ search, setSearch ] = useState( '' );
    const root = useRef( null );

    // A payment's "Webhook events" link: open on its id and bring the section into view.
    useEffect( () => {
        if ( ! focus?.reference ) {
            return;
        }

        setOpen( true );
        setSearch( focus.reference );
        setQuery( { status: 'all', gateway: '', reference: focus.reference, page: 1 } );
        root.current?.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
    }, [ focus ] );

    // Typing a payment id: search after a pause.
    useEffect( () => {
        const timer = setTimeout( () => setQuery( ( current ) => ( current.reference === search.trim() ? current : { ...current, reference: search.trim(), page: 1 } ) ), 300 );

        return () => clearTimeout( timer );
    }, [ search ] );
    const [ result, setResult ] = useState( null );
    const [ error, setError ] = useState( null );
    const [ attempt, setAttempt ] = useState( 0 );

    useEffect( () => {
        if ( ! open ) {
            return undefined;
        }

        const controller = new window.AbortController();

        setError( null );
        source.load( { ...query, per_page: PER_PAGE }, controller.signal )
            .then( setResult )
            .catch( ( err ) => 'AbortError' !== err?.name && setError( err ) );

        return () => controller.abort();
    }, [ open, query, attempt, source ] );

    const counts = result?.counts || {};
    const tabs = [
        { id: 'all', label: __( 'All', 'wp-user-frontend' ), count: counts.all },
        { id: 'failed', label: source.labels.failed, count: counts.failed },
        { id: 'ignored', label: source.labels.ignored, count: counts.ignored },
        { id: 'processed', label: source.labels.processed, count: counts.processed },
    ].filter( ( tab ) => 'ignored' !== tab.id || counts.ignored ); // outgoing calls are never ignored

    let content = null;

    if ( error ) {
        content = <ErrorState message={ error.message } onRetry={ () => setAttempt( ( n ) => n + 1 ) } />;
    } else if ( ! result ) {
        content = <TableSkeleton rows={ 4 } />;
    } else if ( ! result.items.length ) {
        content = (
            <EmptyState
                icon={ <Webhook size={ 24 } aria-hidden="true" /> }
                showPlus={ false }
                title={ 'all' === query.status && ! query.gateway && ! query.reference ? __( 'No webhook events yet', 'wp-user-frontend' ) : __( 'No events match these filters', 'wp-user-frontend' ) }
                description={ source.empty }
            />
        );
    } else {
        content = (
            <>
                <div className="overflow-x-auto" style={ { position: 'relative' } }>
                    <table className="w-full border-collapse text-left">
                        <thead className="border-0 border-b border-solid border-gray-200 bg-white">
                            <tr className="h-10 text-xs font-normal uppercase leading-[1.4] text-[#828282]">
                                <th scope="col" className={ TH + ' pl-4' }>{ __( 'Date', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ source.column }</th>
                                <th scope="col" className={ TH }>{ __( 'Event', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ __( 'Status', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH }>{ __( 'Reference', 'wp-user-frontend' ) }</th>
                                <th scope="col" className={ TH + ' pr-4' }>{ __( 'Details', 'wp-user-frontend' ) }</th>
                            </tr>
                        </thead>
                        <tbody>
                            { result.items.map( ( row ) => (
                                <tr key={ row.id } className="border-0 border-b border-solid border-gray-100 last:border-b-0">
                                    <td className={ TD + ' whitespace-nowrap pl-4 text-gray-500' }>{ row.date }</td>
                                    <td className={ TD + ' whitespace-nowrap text-gray-900' }>{ GATEWAY[ row.gateway ] || row.gateway }</td>
                                    <td className={ TD + ' font-mono text-xs text-gray-700' }>{ row.event || '–' }</td>
                                    <td className={ TD }><Badge tone={ TONE[ row.status ] || 'neutral' }>{ source.labels[ row.status ] || row.status }</Badge></td>
                                    <td className={ TD + ' break-all font-mono text-xs text-gray-500' }>{ row.reference || '–' }</td>
                                    <td className={ TD + ' pr-4 text-gray-700' }>{ row.message || '–' }</td>
                                </tr>
                            ) ) }
                        </tbody>
                    </table>
                </div>
                <Pagination variant="footer" currentPage={ query.page } total={ result.total } perPage={ PER_PAGE } onPageChange={ ( page ) => setQuery( { ...query, page } ) } />
            </>
        );
    }

    const table = (
        <div className={ collapsible ? 'border-0 border-t border-solid border-gray-200' : '' }>
            <div className="flex flex-wrap items-center justify-between gap-3 border-0 border-b border-solid border-gray-200 px-4 pt-3 pb-2">
                <Tabs variant="toolbar" tabs={ tabs } value={ query.status } onChange={ ( status ) => setQuery( { ...query, status, page: 1 } ) } label={ __( 'Webhook event status', 'wp-user-frontend' ) } />
                <div className="flex flex-wrap items-center gap-3">
                    <SearchInput
                        value={ search }
                        onChange={ setSearch }
                        placeholder={ source.search }
                        aria-label={ source.search }
                        className="w-56"
                    />
                    <label htmlFor="wpuf-webhook-gateway" className="sr-only">{ __( 'Gateway', 'wp-user-frontend' ) }</label>
                    <Select
                        id="wpuf-webhook-gateway"
                        value={ query.gateway }
                        onChange={ ( gateway ) => setQuery( { ...query, gateway, page: 1 } ) }
                        className="w-48"
                        options={ [ { value: '', label: source.gatewayLabel }, ...( result?.gateways || [] ).map( ( gateway ) => ( { value: gateway, label: GATEWAY[ gateway ] || gateway } ) ) ] }
                    />
                </div>
            </div>
            { content }
        </div>
    );

    if ( ! collapsible ) {
        return table;
    }

    return (
        <div ref={ root } className="mt-6 scroll-mt-24 rounded-[10px] border border-solid border-gray-200 bg-white shadow-sm">
            <button
                type="button"
                aria-expanded={ open }
                onClick={ () => setOpen( ( value ) => ! value ) }
                className="flex w-full cursor-pointer items-center justify-between gap-3 rounded-[10px] border-0 bg-transparent px-4 py-3 text-left"
            >
                <span>
                    <span className="block text-sm font-semibold text-gray-900">{ source.title }</span>
                    <span className="block text-xs text-gray-500">{ source.description }</span>
                </span>
                <ChevronDown size={ 16 } aria-hidden="true" className="shrink-0 text-gray-500" style={ { transform: open ? 'rotate(180deg)' : 'none', transition: 'transform .15s ease' } } />
            </button>
            { open && table }
        </div>
    );
}
