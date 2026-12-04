/**
 * What every data tab shares: its title, a skeleton on the first load,
 * the error, the empty state, paging; the rows dim while a page loads.
 *
 * @since WPUF_SINCE
 */
import { EmptyState, Notice, Pagination, SkeletonRows } from '@wpuf/frontend-kit';

/**
 * @param {Object}   props
 * @param {string}   props.title    Tab title.
 * @param {Object}   props.state    { loading, error, data: { items, page, pages } }
 * @param {Function} props.onPage   ( page ) => void
 * @param {Object}   props.empty    { icon, title, description }
 * @param {*}        props.children ( items ) => rows
 */
export default function TabBody( { title, state = {}, onPage, empty, children } ) {
    const data = state.data;

    return (
        <section className="wpuf-ud-tab">
            <h2 className="wpuf-ud-tab__title mt-0 mx-0 mb-5 text-[color:var(--wpuf-ud-text)] text-[20px] font-semibold">{ title }</h2>
            { state.error && <Notice kind="error">{ state.error }</Notice> }
            { ! data && ! state.error && <SkeletonRows rows={ 4 } cols={ 3 } /> }
            { data && ! data.items.length && <EmptyState { ...empty } /> }
            { data && data.items.length > 0 && (
                <div className={ state.loading ? 'is-loading' : '' } aria-busy={ !! state.loading }>
                    { children( data.items ) }
                </div>
            ) }
            { data && <Pagination page={ data.page } pages={ data.pages } onChange={ onPage } /> }
        </section>
    );
}
