/**
 * A Pro-only control shown to free users: dimmed and disabled, and on hover
 * or keyboard focus a dashed primary border, an emerald overlay and a centred
 * "Upgrade to PRO" button (develop's pro_preview behaviour, one new-UI look
 * for settings, form settings, subscriptions and the modules tab).
 */
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import Button from './Button';
import { UPGRADE_URL } from './ProBadge';

/**
 * @param {Object} props
 * @param {*}      props.children        The previewed controls.
 * @param {string} [props.upgradeUrl]    Upgrade page (default: pricing).
 * @param {string} [props.utm]           utm_source (screen key).
 * @param {string} [props.className]     Extra classes on the box (spacing, height).
 * @param {string} [props.bodyClassName] Extra classes on the disabled fieldset.
 */
export default function ProPreview( { children, upgradeUrl, utm = 'wpuf-admin', className = '', bodyClassName = '' } ) {
    const href = addQueryArgs( upgradeUrl || UPGRADE_URL, { utm_source: utm, utm_medium: 'pro-preview' } );

    return (
        <div data-wpuf-ui="" className={ `group/pro-item relative rounded-md border border-dashed border-transparent opacity-50 transition-all hover:border-primary hover:opacity-100 focus-within:border-primary focus-within:opacity-100 ${ className }` }>
            <div className="absolute inset-0 z-20 rounded-md bg-emerald-50 opacity-0 transition-all group-hover/pro-item:opacity-50 group-focus-within/pro-item:opacity-50" />
            <div className="absolute left-1/2 top-1/2 z-30 -translate-x-1/2 -translate-y-1/2 opacity-0 transition-all group-hover/pro-item:opacity-100 focus-within:opacity-100">
                <Button href={ href } target="_blank" rel="noopener noreferrer">
                    { __( 'Upgrade to PRO', 'wp-user-frontend' ) }
                </Button>
            </div>
            { /* Display only: native controls disabled, no pointer events (a Pro badge in a label opts back in
                for its tooltip); the server ignores Pro previews too. */ }
            <fieldset disabled className={ `pointer-events-none m-0 min-w-0 border-0 p-0 ${ bodyClassName }` }>
                { children }
            </fieldset>
        </div>
    );
}
