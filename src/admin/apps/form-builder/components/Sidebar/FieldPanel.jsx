import { useState, useMemo, useCallback } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { STORE_NAME } from '../../store';
import { openProFieldAlert, openValidationAlert } from '../../common/BuilderDialogs';
import { filterPanelSections } from '../../extensions/hooks';
import useAddField from '../../hooks/useAddField';
import FieldSearch from './FieldSearch';
import FieldGroup from './FieldGroup';
import FieldItem from './FieldItem';
import { builderData } from '../../utils/boot';

export default function FieldPanel() {
    const { panelSections, fieldSettings, postType } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            panelSections: store.getPanelSections(),
            fieldSettings: store.getFieldSettings(),
            postType: ( store.getSettings() || {} ).post_type || 'post',
        };
    }, [] );

    const [ searchTerm, setSearchTerm ] = useState( '' );

    const data = builderData();

    // Filter sections by search term
    const filteredSections = useMemo( () => {
        // The Events Calendar field group is only offered on event forms (#1807).
        let sections = filterPanelSections( panelSections ).map( ( section ) => (
            'events-calendar' === section.id
                ? { ...section, fields: 'tribe_events' === postType ? data.tec_fields || [] : [] }
                : section
        ) );

        if ( ! searchTerm ) {
            return sections;
        }

        const term = searchTerm.toLowerCase();
        const matchedFields = Object.keys( fieldSettings ).filter( ( key ) =>
            fieldSettings[ key ].title && fieldSettings[ key ].title.toLowerCase().includes( term )
        );

        return sections.map( ( section ) => ( {
            ...section,
            fields: section.fields.filter( ( field ) => matchedFields.includes( field ) ),
        } ) );
    }, [ panelSections, fieldSettings, searchTerm, postType ] );

    const handleAddField = useAddField();

    const handleProAlert = useCallback( ( template ) => {
        const config = fieldSettings[ template ];
        const title = config ? config.title : template;
        const proFieldMsg = ( data.i18n || {} ).pro_field_message || {};

        openProFieldAlert( title, proFieldMsg[ template ] );
    }, [ fieldSettings ] );

    const handleValidationAlert = useCallback( ( template ) => {
        const config = fieldSettings[ template ];

        if ( ! config || ! config.validator || ! config.validator.msg ) {
            return;
        }

        openValidationAlert( config.validator );
    }, [ fieldSettings ] );

    return (
        <div>
            <FieldSearch onSearch={ setSearchTerm } />
            <div className="wpuf-form-builder-form-fields">
                { filteredSections.map( ( section, index ) => (
                    <FieldGroup key={ section.id } section={ section } index={ index }>
                        { section.fields.map( ( template ) => (
                            <FieldItem
                                key={ template }
                                template={ template }
                                onAdd={ handleAddField }
                                onProAlert={ handleProAlert }
                                onValidationAlert={ handleValidationAlert }
                            />
                        ) ) }
                    </FieldGroup>
                ) ) }
                { searchTerm && ! filteredSections.some( ( section ) => section.fields.length ) && (
                    // A search with no match: say so instead of an empty panel.
                    <p className="m-0 px-1 py-6 text-center text-sm text-gray-500">
                        { sprintf(
                            /* translators: %s: the search term */
                            __( 'No fields match "%s".', 'wp-user-frontend' ),
                            searchTerm
                        ) }
                    </p>
                ) }
            </div>

            <div className="mt-8 p-4 rounded-lg text-center border border-gray-200 bg-white">
                <h2 className="text-gray-800 text-sm! font-semibold m-0! mb-1!">
                    { __( 'Got an idea for a new field?', 'wp-user-frontend' ) }
                </h2>
                <p className="text-gray-500 text-[13px] mt-0! mb-3!">
                    { __( 'We\'d love to hear it!', 'wp-user-frontend' ) }
                </p>
                <a
                    className="wpuf-btn-primary px-3! py-1.5! text-[13px]!"
                    target="_blank"
                    rel="noopener noreferrer"
                    href="https://feedback.wedevs.com/b/user-frontend"
                >
                    { __( 'Share Your Idea', 'wp-user-frontend' ) }
                </a>
            </div>
        </div>
    );
}
