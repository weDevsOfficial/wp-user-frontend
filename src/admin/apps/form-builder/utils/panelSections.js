import { filterPanelSections } from '../extensions/hooks';
import { builderData } from './boot';

/**
 * The field groups the builder offers (sidebar and the canvas "+" list): the
 * add-on filter, then the Events Calendar group filled only on event forms
 * (#1807; PHP ships it empty).
 *
 * @param {Array}  panelSections Groups from the store.
 * @param {string} postType      The form's post type.
 * @return {Array} Groups.
 */
export function offeredSections( panelSections, postType ) {
    return filterPanelSections( panelSections ).map( ( section ) => (
        'events-calendar' === section.id
            ? { ...section, fields: 'tribe_events' === postType ? builderData().tec_fields || [] : [] }
            : section
    ) );
}
