/**
 * The profile layouts (develop's free layout-2 and Pro's layout-1..4) as
 * data: where the header sits (centred, a sidebar beside the tabs, a
 * banner row), the colour, whether there is a cover, how contact details
 * and social links show, and where the tabs line up. Profile.jsx arranges
 * the same pieces by this; user-directory.css styles the classes.
 *
 * @since WPUF_SINCE
 */

export const PROFILE_LAYOUTS = {
    // Gray sidebar beside the tabs.
    'layout-1': { shape: 'sidebar', tone: 'dark', cover: true, contact: 'list', socials: 'list', actions: 'stack', bioTitle: true },
    // Emerald, everything centred (free's profile).
    'layout-2': { shape: 'center', tone: 'emerald', cover: true, contact: 'circles', socials: 'none', actions: 'row', bioTitle: false },
    // Blue banner: identity left, actions and social icons right.
    'layout-3': { shape: 'banner', tone: 'blue', cover: true, contact: 'inline', socials: 'icons', actions: 'row', bioTitle: false },
    // Purple card with a sidebar, no cover.
    'layout-4': { shape: 'sidebar', tone: 'purple', cover: false, contact: 'list', socials: 'list', actions: 'stack', bioTitle: true, card: true },
    // Pro, since 5.0.0 (tiles.css): layout-5 and layout-8 show the cover only with a default cover set.
    // A card with a large photo, the name on it, beside the tabs.
    'layout-5': { shape: 'panel', tone: 'blue', cover: true, contact: 'rows', socials: 'icons', actions: 'stack', bioTitle: false },
    // The photo on the cover, the tabs, and a contact card beside them.
    'layout-6': { shape: 'desk', tone: 'blue', cover: true, contact: 'rows', socials: 'icons', actions: 'stack', bioTitle: false },
    // A frosted sheet over the member's cover or photo.
    'layout-7': { shape: 'glass', tone: 'blue', cover: false, contact: 'list', socials: 'icons', actions: 'row', bioTitle: false },
    // The photo, and a panel in the directory's colour.
    'layout-8': { shape: 'split', tone: 'blue', cover: true, contact: 'list', socials: 'icons', actions: 'row', bioTitle: false },
};

/**
 * A profile layout (layout-2 when unknown).
 *
 * @param {string} key Layout key.
 * @return {Object} Layout.
 */
export const profileLayoutOf = ( key ) => PROFILE_LAYOUTS[ key ] || PROFILE_LAYOUTS[ 'layout-2' ];
