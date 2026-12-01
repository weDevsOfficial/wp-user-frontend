/**
 * User Frontend > User Directories: admin app routes `#/user-directories`
 * (list) and `#/user-directories/new|:id/edit` (one setup page), on
 * `wpuf/v1/admin/user-directories` (Admin\Screens\UserDirectories).
 *
 * @since WPUF_SINCE
 */
import { createRoot } from '@wordpress/element';
import { WpufProviders } from '@wpuf/components';

import { registerScreen } from '../../app/client';
import ListPage from './components/ListPage';
import SetupPage from './components/SetupPage';
import './store';

registerScreen( 'user-directories', [ 'wpuf-user-directories-root' ], ( element, context ) => {
    const root = createRoot( element );
    const routeId = context?.route?.id || 'user-directories';
    const id = parseInt( context?.params?.id, 10 ) || 0;

    root.render(
        <WpufProviders host>
            { 'user-directories' === routeId
                ? <ListPage context={ context } />
                : <SetupPage key={ id } id={ id } context={ context } /> }
        </WpufProviders>
    );

    return () => root.unmount();
} );
