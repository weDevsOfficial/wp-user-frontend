import { ProPreview } from '@wpuf/components';
import SettingsField from './SettingsField';
import { builderData } from '../../utils/boot';

/**
 * Renders pro_preview fields inside a disabled overlay with "Upgrade to PRO" button.
 *
 * Mirrors the Vue template in post-form-settings.php lines 206-222: develop
 * rendered these disabled with an empty name, so they were never saved. Here
 * the inputs sit in a disabled fieldset and changes are dropped.
 */
const ignoreChange = () => {};

export default function ProPreviewWrapper( { proPreview, settings } ) {
    if ( ! proPreview || ! proPreview.fields ) {
        return null;
    }

    return (
        // mt-6: the same gap under the card top or the section header as the fields get;
        // the first field inside drops its own top margin, so the box pads evenly (16px).
        <ProPreview upgradeUrl={ builderData().pro_link } utm="wpuf-form-builder" className="mt-6 p-4" bodyClassName="[&>*:first-child]:!mt-0 [&>*:first-child_.wpuf-input-container]:!mt-0">
            { Object.entries( proPreview.fields ).map( ( [ fieldName, fieldDef ] ) => (
                <SettingsField
                    key={ fieldName }
                    slotKey={ fieldName }
                    field={ fieldDef }
                    name={ fieldName }
                    value={ fieldDef.value !== undefined ? fieldDef.value : '' }
                    onChange={ ignoreChange }
                    settings={ settings }
                />
            ) ) }
        </ProPreview>
    );
}
