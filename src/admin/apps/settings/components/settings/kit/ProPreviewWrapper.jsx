import { ProPreview } from '@wpuf/components';
import { settingsData } from '../../../boot';

/**
 * A Pro-only settings field while Pro is inactive: the shared ProPreview
 * (disabled, Upgrade to PRO on hover) with the settings upgrade link.
 */
export default function ProPreviewWrapper( { children } ) {
    return <ProPreview upgradeUrl={ settingsData().upgrade_url } utm="wpuf-settings">{ children }</ProPreview>;
}
