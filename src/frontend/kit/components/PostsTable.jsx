/**
 * The user's posts table, shared by the account Posts section and the
 * `[wpuf_dashboard]` list: title with its featured image (+ Featured), the optional
 * dashboard columns (category, meta fields, excerpt), status pill, date,
 * payment, and the row actions (view, edit, delete). Columns and rows come
 * from the server (Account_Service::post_row(), Dashboard_Service).
 * The table, cell and row-action rules stay in kit.css: Pro's invoices
 * list prints the same `wpuf-table` markup without this component.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Button, Pill } from './primitives';
import { Eye, FileText, Pencil, Trash2 } from '../icons';

const THUMB = 'wpuf-table__thumb block shrink-0 size-10 rounded-fe object-cover bg-fe-hover';

const TONE = {
    publish: 'green',
    pending: 'amber',
    draft: 'gray',
    future: 'blue',
    private: 'gray',
};

/**
 * The classic payment column: no payment -> Not Applicable, unpaid -> Pay Now, paid -> Completed.
 *
 * @param {Object} props
 * @param {Object} props.post Row.
 */
function Payment( { post } ) {
    if ( ! post.payment_status ) {
        // A dash on screen (the word repeated on every row is noise); screen readers still hear it.
        return (
            <span className="wpuf-muted">
                <span aria-hidden="true">–</span>
                <span className="sr-only">{ __( 'Not Applicable', 'wp-user-frontend' ) }</span>
            </span>
        );
    }

    if ( 'completed' === post.payment_status ) {
        return <Pill tone="green">{ __( 'Completed', 'wp-user-frontend' ) }</Pill>;
    }

    return post.pay_url
        ? <Button variant="secondary" size="sm" href={ post.pay_url }>{ __( 'Pay Now', 'wp-user-frontend' ) }</Button>
        : <Pill tone="amber">{ __( 'Pending', 'wp-user-frontend' ) }</Pill>;
}

/**
 * @param {Object}   props
 * @param {string}   props.type       Post type(s), as classes (the classic `items-table <type>`).
 * @param {Object[]} props.items      Rows.
 * @param {Object}   props.columns    { payment, category, excerpt, meta: [ { key, label } ] } (the image always shows with the title).
 * @param {number}   [props.deleting] ID of the row being deleted.
 * @param {Function} [props.onDelete] Called with the row.
 * @param {boolean}  [props.busy]     A page is loading.
 */
export default function PostsTable( { type = 'post', items, columns = {}, deleting = 0, onDelete, busy = false } ) {
    const meta = columns.meta || [];

    return (
        <div className="wpuf-table-wrap" aria-busy={ busy || undefined }>
            <table className={ `items-table ${ type } wpuf-table` }>
                <thead>
                    <tr className="items-list-header">
                        <th scope="col">{ __( 'Title', 'wp-user-frontend' ) }</th>
                        { columns.category && <th scope="col">{ __( 'Category', 'wp-user-frontend' ) }</th> }
                        { meta.map( ( column ) => <th scope="col" key={ column.key }>{ column.label }</th> ) }
                        { columns.excerpt && <th scope="col">{ __( 'Excerpt', 'wp-user-frontend' ) }</th> }
                        <th scope="col">{ __( 'Status', 'wp-user-frontend' ) }</th>
                        <th scope="col">{ __( 'Date', 'wp-user-frontend' ) }</th>
                        { columns.payment && <th scope="col">{ __( 'Payment', 'wp-user-frontend' ) }</th> }
                        <th scope="col" className="wpuf-table__actions">{ __( 'Options', 'wp-user-frontend' ) }</th>
                    </tr>
                </thead>
                <tbody>
                    { items.map( ( post ) => (
                        <tr key={ post.id }>
                            { /* The featured image sits with the title on every row (an icon when the post has none). */ }
                            <td data-label={ __( 'Title', 'wp-user-frontend' ) } className="wpuf-table__title font-medium">
                                <span className="flex items-center gap-3 min-w-0">
                                    { ! columns.thumbnail ? null : post.thumbnail ? (
                                        <img className={ THUMB } src={ post.thumbnail } alt="" loading="lazy" />
                                    ) : (
                                        <span className={ `${ THUMB } wpuf-table__thumb--empty inline-flex items-center justify-center text-fe-muted` } aria-hidden="true"><FileText size={ 16 } /></span>
                                    ) }
                                    <span className="min-w-0">
                                        { post.permalink ? <a href={ post.permalink } className="text-fe-text no-underline hover:underline">{ post.title }</a> : post.title }
                                        { post.featured && <Pill tone="amber" className="ms-2">{ __( 'Featured', 'wp-user-frontend' ) }</Pill> }
                                    </span>
                                </span>
                            </td>
                            { columns.category && (
                                <td data-label={ __( 'Category', 'wp-user-frontend' ) } className="wpuf-table__terms">
                                    { ( post.terms || [] ).map( ( term, index ) => (
                                        <span key={ term.name + index }>
                                            { index > 0 && ', ' }
                                            { term.url ? <a href={ term.url } className="text-inherit">{ term.name }</a> : term.name }
                                        </span>
                                    ) ) }
                                </td>
                            ) }
                            { meta.map( ( column ) => (
                                <td data-label={ column.label } key={ column.key }>{ post.meta?.[ column.key ] || '' }</td>
                            ) ) }
                            { columns.excerpt && (
                                <td data-label={ __( 'Excerpt', 'wp-user-frontend' ) } className="wpuf-table__excerpt max-w-[320px] text-fe-muted">{ post.excerpt || '' }</td>
                            ) }
                            <td data-label={ __( 'Status', 'wp-user-frontend' ) }>
                                <Pill tone={ TONE[ post.status ] || 'gray' }>{ post.status_label }</Pill>
                            </td>
                            <td data-label={ __( 'Date', 'wp-user-frontend' ) } className="wpuf-table__nowrap whitespace-nowrap">{ post.date_label || post.date.slice( 0, 10 ) }</td>
                            { columns.payment && (
                                <td data-label={ __( 'Payment', 'wp-user-frontend' ) } className="wpuf-table__nowrap whitespace-nowrap"><Payment post={ post } /></td>
                            ) }
                            <td data-label={ __( 'Options', 'wp-user-frontend' ) } className="wpuf-table__actions">
                                <div className="wpuf-row-actions">
                                    { ( post.permalink || post.preview_url ) && (
                                        <Button variant="ghost" size="sm" href={ post.permalink || post.preview_url } target="_blank" rel="noopener noreferrer" title={ __( 'View', 'wp-user-frontend' ) }>
                                            <Eye size={ 16 } aria-hidden="true" />
                                            <span className="wpuf-sr-only">{ __( 'View', 'wp-user-frontend' ) }</span>
                                        </Button>
                                    ) }
                                    { post.edit_url && (
                                        <Button variant="ghost" size="sm" href={ post.edit_url } title={ __( 'Edit', 'wp-user-frontend' ) }>
                                            <Pencil size={ 16 } aria-hidden="true" />
                                            <span className="wpuf-sr-only">{ __( 'Edit', 'wp-user-frontend' ) }</span>
                                        </Button>
                                    ) }
                                    { post.can_delete && onDelete && (
                                        <Button variant="ghost" size="sm" className="wpuf-row-actions__delete" busy={ deleting === post.id } onClick={ () => onDelete( post ) } title={ __( 'Delete', 'wp-user-frontend' ) }>
                                            <Trash2 size={ 16 } aria-hidden="true" />
                                            <span className="wpuf-sr-only">{ __( 'Delete', 'wp-user-frontend' ) }</span>
                                        </Button>
                                    ) }
                                </div>
                            </td>
                        </tr>
                    ) ) }
                </tbody>
            </table>
        </div>
    );
}
