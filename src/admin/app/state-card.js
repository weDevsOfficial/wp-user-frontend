/**
 * A full-page state card of the admin app (not found, licence required, ...),
 * in the kit EmptyState's look. Such a route loads no screen sheet (nor React),
 * so the card is plain DOM and brings its few rules itself, once.
 *
 * @since WPUF_SINCE
 */

const CSS = `
.wpuf-app-state{box-sizing:border-box;margin:24px 0 0;padding:56px 24px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;box-shadow:0 1px 2px rgba(0,0,0,.05);text-align:center;color:#111827;font-family:"Plus Jakarta Sans",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.wpuf-app-state__icon{display:flex;align-items:center;justify-content:center;width:160px;height:160px;margin:0 auto;border-radius:9999px;background:#ecfdf5;color:#94a3b8}
.wpuf-app-state h2{margin:32px 0 0;font-size:24px;line-height:32px;font-weight:700;color:#111827}
.wpuf-app-state p{margin:12px auto 0;max-width:448px;font-size:14px;line-height:24px;color:#6b7280}
.wpuf-app-state__actions{display:flex;flex-wrap:wrap;justify-content:center;gap:12px;margin-top:32px}
.wpuf-app-state__actions a{display:inline-flex;align-items:center;box-sizing:border-box;height:36px;padding:0 16px;border:1px solid #d1d5db;border-radius:6px;background:#fff;color:#374151;font-size:14px;font-weight:500;text-decoration:none;box-shadow:none}
.wpuf-app-state__actions a:hover,.wpuf-app-state__actions a:focus{background:#f9fafb;color:#374151}
.wpuf-app-state__actions a.is-primary{border-color:transparent;background:#059669;color:#fff}
.wpuf-app-state__actions a.is-primary:hover,.wpuf-app-state__actions a.is-primary:focus{background:#10b981;color:#fff}
.wpuf-app-state__footer{position:relative;display:flex;align-items:center;justify-content:center;box-sizing:border-box;margin:24px 0 0;padding:24px 20px;background:#fff}
.wpuf-app-state__footer img{display:block;height:20px;width:auto;opacity:.7}
.wpuf-app-state__switch{position:absolute;top:50%;right:20px;transform:translateY(-50%);font-size:12px;color:#6b7280;text-decoration:none}
.wpuf-app-state__switch:hover,.wpuf-app-state__switch:focus{color:#374151;text-decoration:underline;box-shadow:none}`;

// lucide icons (the kit's set) as markup.
const ICONS = {
    compass: '<circle cx="12" cy="12" r="10"/><path d="m16.24 7.76-1.804 5.411a2 2 0 0 1-1.265 1.265L7.76 16.24l1.804-5.411a2 2 0 0 1 1.265-1.265z"/>',
    lock: '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
};

/**
 * Show a state card in a container.
 *
 * @param {HTMLElement} root            Container.
 * @param {Object}      card
 * @param {string}      [card.icon]     compass | lock.
 * @param {string}      card.title      Heading.
 * @param {string}      [card.text]     Explanation.
 * @param {Array}       [card.actions]  { label, href, primary, back, reload } list (back: history.back(), reload: the page again).
 * @param {string}      [card.className] Extra class on the card.
 * @param {string}      [card.switchUrl]   The footer's classic / new UI switch.
 * @param {string}      [card.switchLabel] Its label.
 * @param {string}      [card.logoUrl]     The footer logo (the screens' PageFooter look).
 */
export default function renderStateCard( root, { icon = 'compass', title = '', text = '', actions = [], className = '', switchUrl = '', switchLabel = '', logoUrl = '' } = {} ) {
    if ( ! document.getElementById( 'wpuf-app-state-css' ) ) {
        const style = document.createElement( 'style' );

        style.id = 'wpuf-app-state-css';
        style.textContent = CSS;
        document.head.append( style );
    }

    const box = document.createElement( 'div' );

    box.className = `wpuf-app-state ${ className }`.trim();
    box.setAttribute( 'role', 'status' );
    box.innerHTML = `<div class="wpuf-app-state__icon"><svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ ICONS[ icon ] || ICONS.compass }</svg></div><h2></h2><p></p><div class="wpuf-app-state__actions"></div>`;
    // Texts go in as text.
    box.querySelector( 'h2' ).textContent = title;
    box.querySelector( 'p' ).textContent = text;

    if ( ! text ) {
        box.querySelector( 'p' ).remove();
    }

    const bar = box.querySelector( '.wpuf-app-state__actions' );

    actions.forEach( ( action ) => {
        const link = document.createElement( 'a' );

        link.href = action.back || action.reload ? '#' : action.href || '#';
        link.textContent = action.label || '';

        if ( action.primary ) {
            link.className = 'is-primary';
        }

        if ( action.back || action.reload ) {
            link.setAttribute( 'role', 'button' );
            link.addEventListener( 'click', ( event ) => {
                event.preventDefault();

                if ( action.reload ) {
                    window.location.reload();
                } else {
                    window.history.back();
                }
            } );
        }

        bar.append( link );
    } );

    root.append( box );

    // The footer bar every screen ends with (PageFooter): logo, and the UI switch on the right.
    if ( logoUrl || switchUrl ) {
        const footer = document.createElement( 'footer' );
        footer.className = 'wpuf-app-state__footer';

        if ( logoUrl ) {
            const logo = document.createElement( 'img' );
            logo.src = logoUrl;
            logo.alt = 'WP User Frontend';
            footer.append( logo );
        }

        if ( switchUrl ) {
            const link = document.createElement( 'a' );
            link.className = 'wpuf-app-state__switch wpuf-switch-classic';
            link.href = switchUrl;
            link.textContent = switchLabel;
            footer.append( link );
        }

        root.append( footer );
    }

    // Line up with the screens whatever container this route got (a route container
    // spans the content area, the app root is 20px in): the card 20px from the
    // content edge, the footer across the whole content area (PageFooter's bleed).
    const area = document.getElementById( 'wpcontent' );

    if ( area ) {
        const own = root.getBoundingClientRect();
        const content = area.getBoundingClientRect();
        const left = Math.max( 0, Math.round( own.left - content.left ) );
        const right = Math.max( 0, Math.round( content.right - own.right ) );
        const footer = root.querySelector( '.wpuf-app-state__footer' );

        // The sheets of the screen before may give every child of the app the full width.
        box.style.width = 'auto';
        box.style.marginLeft = `${ Math.max( 0, 20 - left ) }px`;
        box.style.marginRight = `${ Math.max( 0, 20 - right ) }px`;

        if ( footer ) {
            footer.style.marginLeft = `-${ left }px`;
            footer.style.marginRight = `-${ right }px`;
        }
    }
}
