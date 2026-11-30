/**
 * "No submissions yet" of a post form (Overview, Submissions): where the
 * form is shown, or add it to a new page / copy its shortcode.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { request, restPath } from '@wpuf/api';
import { Button, EmptyState } from '@wpuf/components';
import { Inbox } from 'lucide-react';
import { newPageUrl } from './FormPages';

/**
 * @param {Object} props
 * @param {number} props.formId Form ID.
 * @param {Object} [props.form] { title } once loaded.
 */
const NoSubmissions = ( { formId, form } ) => {
    const [ formPages, setFormPages ] = useState( null );
    const [ copied, setCopied ] = useState( false );

    useEffect( () => {
        let live = true;

        request( restPath( 'wpuf/v1', '/admin/forms/pages' ), { query: { ids: [ formId ] } } )
            .then( ( response ) => live && setFormPages( ( response && response.pages && response.pages[ formId ] ) || [] ) )
            .catch( () => live && setFormPages( null ) );

        return () => {
            live = false;
        };
    }, [ formId ] );

    const copyShortcode = () => {
        const text = `[wpuf_form id="${ formId }"]`;

        ( window.navigator.clipboard ? window.navigator.clipboard.writeText( text ) : Promise.reject() )
            .then( () => setCopied( true ) )
            .catch( () => setCopied( false ) );
    };

    return (
        <EmptyState
            size="card"
            icon={ Inbox }
            title={ __( 'No submissions yet', 'wp-user-frontend' ) }
            description={ formPages && formPages.length
                /* translators: %s: page titles */
                ? sprintf( __( 'The form is shown on %s. Posts submitted through it appear here.', 'wp-user-frontend' ), formPages.map( ( page ) => page.title ).join( ', ' ) )
                : __( 'Add the form to a page; posts submitted through it appear here.', 'wp-user-frontend' ) }
            actions={ formPages && formPages.length ? (
                formPages[ 0 ].view ? (
                    <Button variant="secondary" href={ formPages[ 0 ].view } target="_blank" rel="noopener noreferrer">
                        { __( 'View the page', 'wp-user-frontend' ) }
                    </Button>
                ) : null
            ) : (
                <>
                    <Button href={ newPageUrl( { post_title: form ? form.title : '' }, `[wpuf_form id="${ formId }"]` ) } target="_blank" rel="noopener noreferrer">
                        { __( 'Add to a new page', 'wp-user-frontend' ) }
                    </Button>
                    <Button variant="secondary" onClick={ copyShortcode }>
                        { copied ? __( 'Copied', 'wp-user-frontend' ) : __( 'Copy shortcode', 'wp-user-frontend' ) }
                    </Button>
                </>
            ) }
        />
    );
};

export default NoSubmissions;
