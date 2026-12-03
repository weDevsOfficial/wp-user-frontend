/**
 * Quick Edit of a form from the list (new UI): its name, Saved / Draft and the
 * values the list's columns show (post forms: post type, submission status,
 * post permission; registration forms: new user role). The options come from
 * the server (the builder's own lists); the route checks the user may edit
 * this form.
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { Button, Modal, Select, TextInput, notify } from '@wpuf/components';

const LABELS = {
    post_type: __( 'Post Type', 'wp-user-frontend' ),
    post_status: __( 'Post Submission Status', 'wp-user-frontend' ),
    post_permission: __( 'Post Permission', 'wp-user-frontend' ),
    role: __( 'New User Role', 'wp-user-frontend' ),
};

const STATUSES = [
    { value: 'publish', label: __( 'Active', 'wp-user-frontend' ) },
    { value: 'draft', label: __( 'Draft', 'wp-user-frontend' ) },
];

/**
 * @param {Object}   props
 * @param {Object}   props.form    The list row ({ ID, post_title }); null when closed.
 * @param {Function} props.onClose () => void
 * @param {Function} props.onSaved () => void (reload the list)
 */
export default function QuickEditDialog( { form, onClose, onSaved } ) {
    const [ data, setData ] = useState( null );
    const [ title, setTitle ] = useState( '' );
    const [ status, setStatus ] = useState( 'publish' );
    const [ values, setValues ] = useState( {} );
    const [ saving, setSaving ] = useState( false );
    const path = form ? restPath( 'wpuf/v1', `/admin/forms/${ form.ID }/quick-edit` ) : '';

    useEffect( () => {
        if ( ! form ) {
            return;
        }

        setData( null );
        request( path )
            .then( ( body ) => {
                const next = body.data;
                setData( next );
                setTitle( next.title || '' );
                setStatus( 'draft' === next.status ? 'draft' : 'publish' );
                setValues( next.values || {} );
            } )
            .catch( ( error ) => {
                notify( ( error && error.message ) || __( 'The form could not be loaded.', 'wp-user-frontend' ), 'error' );
                onClose();
            } );
    }, [ form ] ); // eslint-disable-line react-hooks/exhaustive-deps

    const save = async ( event ) => {
        event.preventDefault();

        if ( ! title.trim() ) {
            notify( __( 'Enter a form name.', 'wp-user-frontend' ), 'error' );

            return;
        }

        setSaving( true );

        try {
            await request( path, { method: 'POST', data: { title: title.trim(), status, values } } );
            notify( __( 'Form updated.', 'wp-user-frontend' ) );
            onSaved();
            onClose();
        } catch ( error ) {
            notify( ( error && error.message ) || __( 'The form could not be saved.', 'wp-user-frontend' ), 'error' );
        }

        setSaving( false );
    };

    const field = ( id, label, control ) => (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={ id } className="text-sm font-medium leading-5 text-gray-700">{ label }</label>
            { control }
        </div>
    );

    return (
        <Modal open={ !! form } onClose={ () => ! saving && onClose() } title={ __( 'Quick Edit', 'wp-user-frontend' ) } showClose={ ! saving }>
            { ! data ? (
                <p className="m-0 py-6 text-center text-sm text-gray-500" role="status">{ __( 'Loading…', 'wp-user-frontend' ) }</p>
            ) : (
                <form onSubmit={ save } className="flex flex-col gap-4" data-wpuf-quick-edit="">
                    { field( 'wpuf-qe-title', __( 'Form Name', 'wp-user-frontend' ), (
                        <TextInput id="wpuf-qe-title" className="h-9 w-full px-3 text-sm" value={ title } onChange={ ( next ) => setTitle( next ) } />
                    ) ) }
                    { field( 'wpuf-qe-status', __( 'Status', 'wp-user-frontend' ), (
                        <Select id="wpuf-qe-status" options={ STATUSES } value={ status } onChange={ setStatus } />
                    ) ) }
                    { Object.entries( data.options || {} ).map( ( [ key, options ] ) => (
                        <div key={ key }>
                            { field( `wpuf-qe-${ key }`, LABELS[ key ] || key, (
                                <Select
                                    id={ `wpuf-qe-${ key }` }
                                    options={ options }
                                    value={ values[ key ] || '' }
                                    searchable={ Object.keys( options ).length >= 8 }
                                    placeholder={ __( 'Select…', 'wp-user-frontend' ) }
                                    onChange={ ( next ) => setValues( { ...values, [ key ]: next } ) }
                                />
                            ) ) }
                        </div>
                    ) ) }
                    <div className="mt-2 flex justify-end gap-3">
                        <Button variant="secondary" type="button" onClick={ onClose } disabled={ saving }>{ __( 'Cancel', 'wp-user-frontend' ) }</Button>
                        <Button type="submit" busy={ saving } disabled={ saving }>{ __( 'Save', 'wp-user-frontend' ) }</Button>
                    </div>
                </form>
            ) }
        </Modal>
    );
}
