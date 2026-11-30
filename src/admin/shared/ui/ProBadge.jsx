/**
 * "Pro" badge linking to the upgrade page (settings kit behaviour): hidden
 * when Pro is active, local image (assets/images/pro-badge.svg, 39x22),
 * opens in a new tab with UTM source per screen.
 */
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { Tooltip as PuiTooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@wedevs/plugin-ui';
import { Check } from 'lucide-react';

import { useBoot } from '../hooks';

export const UPGRADE_URL = 'https://wedevs.com/wp-user-frontend-pro/pricing/';

/**
 * @param {Object} props
 * @param {string} [props.utm]        utm_source (screen key).
 * @param {string} [props.upgradeUrl] Override the upgrade URL.
 * @param {boolean} [props.link]      false: the image only (develop subscriptions badge,
 *                                    whose hover tooltip carries the upgrade link).
 * @param {string}  [props.size]      md (39x22, default) | sm (16px tall: builder tiles).
 * @param {boolean} [props.tooltip]   true: develop's "Available in Pro" tip on hover / focus
 *                                    (settings labels and tabs, subscription fields).
 */
export default function ProBadge( { utm = 'wpuf-admin', upgradeUrl, link = true, size = 'md', tooltip = false } ) {
    const boot = useBoot();

    if ( boot.isPro ) {
        return null;
    }

    const image = 'sm' === size
        ? <img src={ ( boot.assetUrl || '' ) + '/images/pro-badge.svg' } alt={ __( 'Pro', 'wp-user-frontend' ) } className="inline-block align-middle h-4 w-auto max-w-none" />
        : <img src={ ( boot.assetUrl || '' ) + '/images/pro-badge.svg' } alt={ __( 'Pro', 'wp-user-frontend' ) } width="39" height="22" className="inline-block align-middle w-[39px] h-[22px] max-w-none" />;

    if ( ! link ) {
        return <span data-wpuf-ui="" className="inline-block align-middle leading-none">{ image }</span>;
    }

    const href = addQueryArgs( upgradeUrl || UPGRADE_URL, { utm_source: utm, utm_medium: 'pro-badge' } );

    if ( tooltip ) {
        return <ProTip href={ href } badge={ image } />;
    }

    return (
        <a data-wpuf-ui="" href={ href } target="_blank" rel="noopener noreferrer" className="inline-block align-middle leading-none">
            { image }
        </a>
    );
}

/** develop's Pro tooltip list (ProTooltip.vue / wpuf_get_pro_preview_tooltip()). */
const FEATURES = [
    __( '24/7 Priority Support', 'wp-user-frontend' ),
    __( '20+ Premium Modules', 'wp-user-frontend' ),
    __( 'User Activity and Reports', 'wp-user-frontend' ),
    __( 'Private Messaging Option', 'wp-user-frontend' ),
    __( 'License for 20 websites', 'wp-user-frontend' ),
];

/**
 * The badge with develop's "Available in Pro. Also enjoy:" tip (hoverable, so
 * its Upgrade button can be clicked), on the plugin-ui tooltip.
 *
 * @param {Object} props
 * @param {string} props.href  Upgrade URL.
 * @param {*}      props.badge Badge image.
 */
function ProTip( { href, badge } ) {
    return (
        <TooltipProvider delay={ 100 }>
            <PuiTooltip>
                <TooltipTrigger render={ <a data-wpuf-ui="" href={ href } target="_blank" rel="noopener noreferrer" className="pointer-events-auto relative z-40 inline-block align-middle leading-none" /> }>
                    { badge }
                </TooltipTrigger>
                <TooltipContent side="top" align="start" alignOffset={ -8 } positionerClassName="z-[100000]" className="w-64 max-w-xs rounded-lg bg-gray-900 p-4 text-left text-white shadow-lg">
                    <p className="text-sm font-semibold leading-5 text-white" style={ { margin: '0 0 14px' } }>{ __( 'Available in Pro. Also enjoy:', 'wp-user-frontend' ) }</p>
                    { /* Inline spacing: a screen's stylesheet only carries the classes its own sources use. */ }
                    <ul className="list-none p-0" style={ { display: 'flex', flexDirection: 'column', gap: '10px', margin: '0 0 16px' } }>
                        { FEATURES.map( ( feature ) => (
                            <li key={ feature } className="m-0 flex items-center text-xs leading-4 text-gray-100" style={ { gap: '8px' } }>
                                <span className="flex size-4 shrink-0 items-center justify-center rounded-full bg-primary"><Check size={ 10 } strokeWidth={ 3 } aria-hidden="true" /></span>
                                { feature }
                            </li>
                        ) ) }
                    </ul>
                    <a href={ href } target="_blank" rel="noopener noreferrer" className="flex w-full items-center justify-center rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white! no-underline hover:bg-primaryHover focus:bg-primaryHover">
                        { __( 'Upgrade to PRO', 'wp-user-frontend' ) }
                    </a>
                </TooltipContent>
            </PuiTooltip>
        </TooltipProvider>
    );
}
