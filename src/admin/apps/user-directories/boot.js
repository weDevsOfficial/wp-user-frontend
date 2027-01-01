/**
 * What the screen gets up front (Admin\Screens\UserDirectories::app_globals())
 * and the way to its routes.
 *
 * @since WPUF_SINCE
 */
import { openRoute } from '../../app/client';

/**
 * @return {Object} { options, canCreate, docsUrl }
 */
export const boot = () => window.wpufUserDirectories || { options: {}, canCreate: false };

/**
 * Open a User Directories route (or its page outside the app).
 *
 * @param {string} route Route path.
 */
export const goTo = ( route ) => openRoute( route, 'admin.php?page=wp-user-frontend#' + route );
