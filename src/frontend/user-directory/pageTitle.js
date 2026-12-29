/**
 * The page's own title around a directory. The list and a profile each have a
 * switch, and a profile opens without loading a page, so the body class that
 * hides the title follows the view (Frontend\Directory\Page_Frame prints it for
 * the first view, with the style).
 *
 * @since WPUF_SINCE
 */
export const NO_TITLE = 'wpuf-ud-no-title';

/**
 * @param {Object}   show      { list, profile } from the boot data; absent: the page is left alone.
 * @param {boolean}  isProfile Whether a profile is open.
 * @param {Element}  root      The directory's mount. With several on a page the first one decides, as in PHP.
 * @param {Document} doc       Document.
 */
export const syncPageTitle = ( show, isProfile, root, doc = document ) => {
    if ( show && root && root === doc.querySelector( '[data-wpuf-mount="user-directory"]' ) ) {
        doc.body.classList.toggle( NO_TITLE, ! show[ isProfile ? 'profile' : 'list' ] );
    }
};
