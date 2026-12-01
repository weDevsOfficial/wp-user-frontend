/**
 * Stage 1, "Create Form with AI": description (300 characters), optional
 * integration, prompt templates, Back and Generate (develop's
 * FormInputStage.vue).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { Button, Textarea } from '@wpuf/components';
import { ArrowLeft } from 'lucide-react';
import { cn } from '@wedevs/plugin-ui';

import { config, fetchIntegrations } from '../api';
import { SparklesIcon, Spinner } from './icons';

const MAX_DESCRIPTION = 300;

/**
 * Prompt templates for the form type and integration.
 *
 * @param {string} formType    post|profile|registration
 * @param {string} integration Integration id ('' for none).
 *
 * @return {Array} { id, label }.
 */
function promptTemplatesFor( formType, integration ) {
    const key = 'registration' === formType ? 'profile' : formType;
    const templates = ( config().promptTemplates || {} )[ key ] || {};

    return templates[ integration || '' ] || [];
}

/**
 * @param {Object}   props
 * @param {string}   props.description Description.
 * @param {string}   props.promptId    Selected prompt id.
 * @param {string}   props.integration Selected integration.
 * @param {boolean}  props.generating  A generation is running.
 * @param {Function} props.onChange    ( { description?, promptId?, integration? } ) => void.
 * @param {Function} props.onGenerate  ( { description, promptId, integration } ) => void.
 */
export default function InputStage( { description, promptId, integration, generating, onChange, onGenerate } ) {
    const formType = config().formType || 'post';
    const instructions = config().promptAIInstructions || {};
    const [ integrations, setIntegrations ] = useState( [] );
    const [ loading, setLoading ] = useState( true );
    const templates = useMemo( () => promptTemplatesFor( formType, integration ), [ formType, integration ] );

    useEffect( () => {
        let active = true;

        fetchIntegrations( formType )
            .then( ( list ) => {
                if ( ! active ) {
                    return;
                }

                // Only integrations whose plugin is active get a filter and prompts.
                list = list.filter( ( item ) => false !== item.enabled );
                setIntegrations( list );

                // A remembered integration that is gone falls back to none.
                if ( integration && ! list.some( ( item ) => item.id === integration ) ) {
                    onChange( { integration: '' } );
                }
            } )
            .catch( () => {} )
            .finally( () => active && setLoading( false ) );

        return () => {
            active = false;
        };
        // Fetched once on mount, like develop.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [] );

    const editDescription = ( value ) => {
        const next = value.slice( 0, MAX_DESCRIPTION );

        // Editing the text away from a prompt's instruction deselects the prompt.
        if ( promptId && description && next !== description && ! Object.values( instructions ).includes( next ) ) {
            onChange( { description: next, promptId: '' } );
            return;
        }

        onChange( { description: next } );
    };

    const pickPrompt = ( template ) => {
        const instruction = instructions[ template.id ] || template.label;

        onChange( { promptId: template.id, description: instruction.substring( 0, MAX_DESCRIPTION ) } );
    };

    const generate = () => {
        if ( ! description.trim() || generating ) {
            return;
        }

        onGenerate( { description, promptId, integration } );
    };

    // The integration filter: regular form first, then each active integration.
    const filters = [ { id: '', label: __( 'Regular Form', 'wp-user-frontend' ) }, ...integrations ];
    const typeLabel = 'post' === formType ? __( 'Post Form', 'wp-user-frontend' ) : __( 'Registration Form', 'wp-user-frontend' );
    const badge = ( integrations.find( ( item ) => item.id === integration ) || {} ).label || typeLabel;

    return (
        <div className="wpuf-ai-form-wrapper relative min-h-screen w-full overflow-hidden bg-[#f0f0f1] font-sans">
            { /* Back sits at the page's left edge, apart from the centred content. */ }
            <div className="absolute left-5 top-5 z-10">
                <Button variant="secondary" size="sm" onClick={ () => window.history.back() }>
                    <ArrowLeft size={ 14 } aria-hidden="true" />
                    { __( 'Back', 'wp-user-frontend' ) }
                </Button>
            </div>
            <div className="wpuf-ai-form-content mx-auto mt-8 mb-10 w-full max-w-[1040px] px-4">
                <div className="relative px-2 pt-12 pb-6">

                    <div className="mx-auto mb-8 max-w-[720px] text-center">
                        <span className="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary"><SparklesIcon /></span>
                        <h2 className="m-0 mb-2 text-[28px] font-semibold leading-9 text-gray-900">
                            { __( 'Create Form with AI', 'wp-user-frontend' ) }
                        </h2>
                        <p className="m-0 text-[15px] leading-6 text-gray-500">{ __( 'Automatically generate smart, customizable forms using AI.', 'wp-user-frontend' ) }</p>
                    </div>

                    { /* The prompt box: the description with its counter and Generate inside (one field to fill). */ }
                    <div className="mx-auto max-w-[840px] rounded-lg border border-solid border-gray-300 bg-white transition-shadow focus-within:border-primary focus-within:ring-[3px] focus-within:ring-primary/10">
                        <Textarea
                            value={ description }
                            onChange={ editDescription }
                            rows={ 4 }
                            maxLength={ MAX_DESCRIPTION }
                            placeholder={ __( 'Describe your form, e.g. a job application form that collects a resume and phone number', 'wp-user-frontend' ) }
                            aria-label={ __( 'Describe your form', 'wp-user-frontend' ) }
                            onKeyDown={ ( event ) => {
                                if ( 'Enter' === event.key && ( event.metaKey || event.ctrlKey ) ) {
                                    event.preventDefault();
                                    generate();
                                }
                            } }
                            className="wpuf-ai-description w-full resize-none border-0! bg-transparent! px-4 pt-3.5 pb-1 text-sm text-gray-700 shadow-none! focus-visible:ring-0!"
                        />
                        <div className="flex items-center justify-between gap-3 px-4 pb-3">
                            <span className="text-[13px] text-gray-500">
                                { description.length }/{ MAX_DESCRIPTION } { __( 'Characters', 'wp-user-frontend' ) }
                            </span>
                            <Button
                                onClick={ generate }
                                disabled={ ! description.trim() }
                                busy={ generating }
                                className="wpuf-ai-generate"
                            >
                                { generating ? __( 'Generating...', 'wp-user-frontend' ) : __( 'Generate Form', 'wp-user-frontend' ) }
                                { ! generating && <SparklesIcon /> }
                            </Button>
                        </div>
                    </div>

                    <div className="mx-auto mt-10 max-w-[840px]">
                        <p className="m-0 mb-4 text-center text-sm font-medium text-gray-700">{ __( 'Or, start from one of these prompts', 'wp-user-frontend' ) }</p>

                        { /* Form type filter (the integrations of develop's "Form Type (Optional)" select). */ }
                        { loading ? (
                            <p className="m-0 mb-6 flex items-center justify-center gap-2 text-[13px] text-gray-500">
                                <Spinner />
                                { __( 'Loading available integrations...', 'wp-user-frontend' ) }
                            </p>
                        ) : integrations.length > 0 && (
                            <div id="wpuf-ai-integration" role="radiogroup" aria-label={ __( 'Form Type (Optional)', 'wp-user-frontend' ) } className="mb-6 flex flex-wrap justify-center gap-2">
                                { filters.map( ( item ) => {
                                    const active = ( integration || '' ) === item.id;

                                    return (
                                        <button
                                            key={ item.id || 'regular' }
                                            type="button"
                                            role="radio"
                                            aria-checked={ active }
                                            onClick={ () => ! active && onChange( { integration: item.id, promptId: '', description: '' } ) }
                                            className={ cn(
                                                'h-9 cursor-pointer rounded-full border border-solid px-4 text-[13px] font-medium transition-colors',
                                                active ? 'border-primary bg-primary text-white' : 'border-gray-200 bg-gray-50 text-gray-700 hover:border-primary hover:text-primary'
                                            ) }
                                        >
                                            { item.label }
                                        </button>
                                    );
                                } ) }
                            </div>
                        ) }

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            { templates.map( ( template ) => {
                                const active = promptId === template.id;

                                return (
                                    <button
                                        key={ template.id }
                                        type="button"
                                        aria-pressed={ active }
                                        onClick={ () => pickPrompt( template ) }
                                        className={ cn(
                                            'flex cursor-pointer flex-col items-start gap-2 rounded-lg border border-solid bg-white p-4 text-left transition-all hover:shadow-sm',
                                            active ? 'wpuf-prompt-btn-active border-primary ring-2 ring-primary/20' : 'border-gray-200 hover:border-primary'
                                        ) }
                                    >
                                        <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-gray-600">{ badge }</span>
                                        <span data-prompt-label="" className="text-sm font-semibold leading-5 text-gray-900">{ template.label }</span>
                                        { instructions[ template.id ] && (
                                            <span className="line-clamp-3 text-[13px] leading-5 text-gray-500">{ instructions[ template.id ] }</span>
                                        ) }
                                    </button>
                                );
                            } ) }
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
