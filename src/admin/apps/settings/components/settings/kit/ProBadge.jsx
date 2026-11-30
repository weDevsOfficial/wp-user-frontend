import { ProBadge as SharedProBadge } from '@wpuf/components';
import { settingsData } from '../../../boot';

/**
 * Pro badge of the settings screen: the shared ProBadge (pro-badge.svg linking
 * to the upgrade page, hidden when Pro is active) with the settings utm and,
 * as on develop's settings labels and tabs, the "Available in Pro" tooltip.
 */
export default function ProBadge( { utm = 'wpuf-settings', size } ) {
    return <SharedProBadge utm={ utm } upgradeUrl={ settingsData().upgrade_url } size={ size } tooltip />;
}
