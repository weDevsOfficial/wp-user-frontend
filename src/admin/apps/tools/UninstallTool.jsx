/**
 * Uninstall Settings: what uninstall.php removes when the plugin is deleted.
 * Same switches as the classic Tools page (option `wpuf_uninstall`).
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Checkbox, Notice, notify } from '@wpuf/components';
import { Trash2 } from 'lucide-react';

import { runTool } from './api';
import ToolCard from './ToolCard';

const FIELDS = [
    [ 'delete_settings', __( 'Delete Plugin Settings (settings shared with WP User Frontend Pro are kept while Pro is installed)', 'wp-user-frontend' ) ],
    [ 'delete_database', __( 'Delete Database Tables', 'wp-user-frontend' ) ],
    [ 'delete_forms', __( 'Delete WPUF Forms', 'wp-user-frontend' ) ],
    [ 'delete_pages', __( 'Delete WPUF Pages', 'wp-user-frontend' ) ],
];

/**
 * @param {Object} props
 * @param {Object} props.tools window.wpufTools.
 */
export default function UninstallTool( { tools } ) {
    const [ values, setValues ] = useState( tools.uninstall || {} );
    const [ busy, setBusy ] = useState( false );

    const save = async () => {
        setBusy( true );

        try {
            const result = await runTool( 'uninstall', values );

            setValues( result.settings );
            notify( result.message );
        } catch ( error ) {
            notify( error.message, 'error' );
        } finally {
            setBusy( false );
        }
    };

    return (
        <ToolCard danger icon={ Trash2 } title={ __( 'Uninstall Settings', 'wp-user-frontend' ) }>
            <Notice tone="error" title={ __( 'Caution:', 'wp-user-frontend' ) }>
                { __( 'Check these to remove the data and tables WP User Frontend created from the database when the plugin is deleted. WP User Frontend Pro\'s own data is not removed. Nothing is removed when the plugins are only deactivated.', 'wp-user-frontend' ) }
            </Notice>
            <div className="mt-4 flex flex-col gap-3">
                { FIELDS.map( ( [ key, label ] ) => (
                    <Checkbox
                        key={ key }
                        id={ `wpuf-uninstall-${ key }` }
                        label={ label }
                        value={ !! values[ key ] }
                        onChange={ ( on ) => setValues( { ...values, [ key ]: on } ) }
                    />
                ) ) }
            </div>
            <Button className="mt-4" busy={ busy } onClick={ save }>{ __( 'Save Changes', 'wp-user-frontend' ) }</Button>
        </ToolCard>
    );
}
