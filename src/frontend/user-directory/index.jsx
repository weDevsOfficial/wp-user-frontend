/**
 * The User Directory app: mounts on every `[data-wpuf-mount="user-directory"]`
 * root the `[wpuf_user_listing]` shortcode rendered
 * (Frontend_User_Directory::render()), with the first screen in the boot data.
 *
 * @since WPUF_SINCE
 */
import { dispatch } from '@wordpress/data';
import { createRoot } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { mountAll } from '@wpuf/frontend-kit';

import DirectoryApp from './components/DirectoryApp';
import { store } from './store';
import './user-directory.css';
import './tiles.css';

mountAll( 'user-directory', ( root, raw ) => {
    /**
     * Filters a directory's boot data before it mounts (Pro: its layouts).
     *
     * @param {Object} boot Boot data.
     */
    const boot = applyFilters( 'wpuf.userDirectory.boot', raw );

    dispatch( store ).init( root.id, {
        id: boot.id,
        query: boot.query,
        members: boot.members,
        profile: boot.profile,
        tab: boot.tab,
    } );

    createRoot( root ).render( <DirectoryApp mountKey={ root.id } boot={ boot } /> );
} );
