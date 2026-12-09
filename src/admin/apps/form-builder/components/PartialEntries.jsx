/**
 * The builder's "Partial entries" tab (save progress, wpuf-pro#2057): the
 * half-filled entries visitors left on this form, newest first. Each row shows
 * who (a user, or a guest), when it was saved, the step and how many fields
 * hold a value; "View" opens the values as text, "Delete" removes the entry.
 * Read and deleted through `wpuf/v1/admin/forms/{id}/partial-entries`
 * (the form's own permissions).
 *
 * @since WPUF_SINCE
 */
import { Fragment, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';
import { request, restPath } from '@wpuf/api';
import { Badge, Button, EmptyState, ErrorState, Pagination, notify, useConfirm } from '@wpuf/components';
import { Hourglass } from 'lucide-react';

const TH = 'px-3 py-2 font-normal text-left';
const TD = 'px-3 py-2.5 align-middle text-[13px]';

const when = ( gmt ) => ( gmt ? dateI18n( `${ getSettings().formats.date } ${ getSettings().formats.time }`, `${ gmt.replace( ' ', 'T' ) }Z` ) : '' );

/**
 * @param {Object} props
 * @param {number} props.formId Form ID.
 */
export default function PartialEntries( { formId } ) {
    const [ page, setPage ] = useState( 1 );
    const [ data, setData ] = useState( null );
    const [ error, setError ] = useState( null );
    const [ open, setOpen ] = useState( 0 );
    const [ busy, setBusy ] = useState( 0 );
    const [ reload, setReload ] = useState( 0 );
    const [ confirm, confirmDialog ] = useConfirm();
    const perPage = 20;

    useEffect( () => {
        setError( null );
        request( restPath( 'wpuf/v1', `/admin/forms/${ formId }/partial-entries?page=${ page }&per_page=${ perPage }` ) )
            .then( setData )
            .catch( ( failure ) => setError( failure ) );
    }, [ formId, page, reload ] );

    const remove = async ( entry ) => {
        const asked = await confirm( {
            title: __( 'Delete this partial entry?', 'wp-user-frontend' ),
            message: __( 'What the visitor typed is deleted. They start the form from the beginning next time.', 'wp-user-frontend' ),
            confirmText: __( 'Delete', 'wp-user-frontend' ),
        } );

        if ( ! asked ) {
            return;
        }

        setBusy( entry.id );

        try {
            await request( restPath( 'wpuf/v1', `/admin/forms/${ formId }/partial-entries/${ entry.id }` ), { method: 'DELETE' } );
            notify( __( 'Partial entry deleted.', 'wp-user-frontend' ) );
            setReload( ( value ) => value + 1 );
        } catch ( failure ) {
            notify( failure?.message || __( 'Something went wrong. Please try again.', 'wp-user-frontend' ), 'error' );
        } finally {
            setBusy( 0 );
        }
    };

    let content;

    if ( error ) {
        content = <ErrorState onRetry={ () => setReload( ( value ) => value + 1 ) } />;
    } else if ( ! data ) {
        content = <p className="m-0 px-4 py-6 text-sm text-gray-500">{ __( 'Loading…', 'wp-user-frontend' ) }</p>;
    } else if ( ! data.items.length ) {
        content = (
            <EmptyState
                icon={ Hourglass }
                title={ __( 'No partial entries', 'wp-user-frontend' ) }
                description={ __( 'When a visitor leaves this form before sending it, what they typed shows here until they finish it or it expires.', 'wp-user-frontend' ) }
            />
        );
    } else {
        content = (
            <>
                <table className="w-full border-collapse">
                    <thead className="text-xs text-gray-500 border-b border-gray-200">
                        <tr>
                            <th className={ TH }>{ __( 'Visitor', 'wp-user-frontend' ) }</th>
                            <th className={ TH }>{ __( 'Filled in', 'wp-user-frontend' ) }</th>
                            <th className={ TH }>{ __( 'Last saved', 'wp-user-frontend' ) }</th>
                            <th className={ TH }>{ __( 'Expires', 'wp-user-frontend' ) }</th>
                            <th className={ TH }><span className="sr-only">{ __( 'Actions', 'wp-user-frontend' ) }</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        { data.items.map( ( entry ) => (
                            <Fragment key={ entry.id }>
                                <tr className="border-b border-gray-100">
                                    <td className={ TD }>
                                        { entry.user ? (
                                            <>
                                                <span className="font-medium text-gray-900">{ entry.user.name }</span>
                                                <span className="block text-gray-500">{ entry.user.email }</span>
                                            </>
                                        ) : <Badge tone="neutral">{ __( 'Guest', 'wp-user-frontend' ) }</Badge> }
                                    </td>
                                    <td className={ TD }>
                                        { sprintf(
                                            /* translators: %d: number of fields */
                                            _n( '%d field', '%d fields', entry.values.length, 'wp-user-frontend' ),
                                            entry.values.length
                                        ) }
                                        { entry.step > 0 && (
                                            <span className="block text-gray-500">
                                                { sprintf(
                                                    /* translators: %d: step number */
                                                    __( 'On step %d', 'wp-user-frontend' ),
                                                    entry.step + 1
                                                ) }
                                            </span>
                                        ) }
                                    </td>
                                    <td className={ TD }>{ when( entry.updated ) }</td>
                                    <td className={ TD }>{ when( entry.expires ) }</td>
                                    <td className={ `${ TD } text-right whitespace-nowrap` }>
                                        <Button variant="secondary" size="sm" aria-expanded={ open === entry.id } onClick={ () => setOpen( open === entry.id ? 0 : entry.id ) }>
                                            { open === entry.id ? __( 'Hide', 'wp-user-frontend' ) : __( 'View', 'wp-user-frontend' ) }
                                        </Button>
                                        { ' ' }
                                        <Button variant="danger-outline" size="sm" disabled={ busy === entry.id } onClick={ () => remove( entry ) }>{ __( 'Delete', 'wp-user-frontend' ) }</Button>
                                    </td>
                                </tr>
                                { open === entry.id && (
                                    <tr className="border-b border-gray-100 bg-gray-50">
                                        <td colSpan={ 5 } className="px-3 py-3">
                                            <dl className="m-0 grid grid-cols-[minmax(120px,220px)_1fr] gap-x-4 gap-y-1.5 text-[13px]">
                                                { entry.values.map( ( row, index ) => (
                                                    <Fragment key={ index }>
                                                        <dt className="text-gray-500">{ row.label }</dt>
                                                        <dd className="m-0 text-gray-900 break-words">{ row.value || '-' }</dd>
                                                    </Fragment>
                                                ) ) }
                                            </dl>
                                        </td>
                                    </tr>
                                ) }
                            </Fragment>
                        ) ) }
                    </tbody>
                </table>
                { data.total > perPage && (
                    <div className="px-3 py-3 border-t border-gray-200">
                        <Pagination variant="summary" currentPage={ page } onPageChange={ setPage } total={ data.total } perPage={ perPage } />
                    </div>
                ) }
            </>
        );
    }

    return (
        <div className="wpuf-page-enter mx-4 mt-3 mb-4 rounded-lg bg-white ring-1 ring-gray-200">
            <div className="flex items-center gap-2 px-4 py-3 border-b border-gray-200">
                <h2 className="m-0 text-base font-semibold text-gray-900">{ __( 'Partial entries', 'wp-user-frontend' ) }</h2>
                { data && <Badge tone="neutral">{ data.total }</Badge> }
            </div>
            { content }
            { confirmDialog }
        </div>
    );
}
