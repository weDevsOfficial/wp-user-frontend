/**
 * `[wpuf_sub_pack]`: the classic list's notices, the user's active pack
 * with its cancel form, the listing hooks' output and the pack cards.
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { CancelPlanForm, EmptyState, Notice, PlanCard, ServerHtml, icons } from '@wpuf/frontend-kit';

export default function Plans( { data } ) {
    const cards = data.cards || [];

    return (
        <div className="wpuf-plans">
            { ( data.notices || [] ).map( ( notice, index ) => (
                <Notice key={ index } kind={ notice.kind }>
                    { notice.title && <strong className="wpuf-plans__notice-title block mb-0.5">{ notice.title }</strong> }
                    { notice.text }
                </Notice>
            ) ) }

            { data.active && (
                <div className="wpuf-plans__active flex flex-wrap items-center justify-between gap-3 py-4 px-5 border border-fe-border rounded-fe-lg bg-fe-soft [&_p]:m-0">
                    <div>
                        <p className="wpuf-plans__active-title font-semibold">{ __( 'You have a subscription pack activated.', 'wp-user-frontend' ) }</p>
                        { /* translators: %s: pack name */ }
                        <p className="wpuf-muted">{ sprintf( __( 'Pack name: %s', 'wp-user-frontend' ), data.active.title ) }</p>
                    </div>
                    <CancelPlanForm fields={ data.active.cancel } />
                </div>
            ) }

            { data.slots?.before && <ServerHtml html={ data.slots.before } slug="plans-before" /> }

            { cards.length > 0 ? (
                <ul className="wpuf_packs wpuf-plans__grid grid grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-4 items-stretch m-0 p-0 list-none">
                    { cards.map( ( card ) => (
                        <li key={ card.id } className={ `wpuf-pack-${ card.id } flex max-w-90 m-0 p-0 before:content-none [&::marker]:content-none` }>
                            <PlanCard card={ card } color={ data.color } />
                        </li>
                    ) ) }
                </ul>
            ) : data.pay ? null : (
                <EmptyState icon={ icons.BadgeDollarSign } title={ __( 'No subscription packs are available right now.', 'wp-user-frontend' ) } className="wpuf-plans__empty" />
            ) }

            { data.slots?.after && <ServerHtml html={ data.slots.after } slug="plans-after" /> }
        </div>
    );
}
