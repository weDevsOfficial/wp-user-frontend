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
import { ArrowLeft, Check, FileText } from 'lucide-react';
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

    const isMac = /Mac|iPhone|iPad/.test( window.navigator.platform || '' );

    return (
        <div className="wpuf-ai-form-wrapper relative min-h-screen w-full overflow-hidden bg-[#f6f7f7] font-sans">
            { /* A soft green glow behind the hero: the AI screen's own feel, nothing that moves. */ }
            <div className="pointer-events-none absolute inset-x-0 top-0 h-[420px] bg-[radial-gradient(60%_60%_at_50%_0%,rgba(16,185,129,0.12),rgba(16,185,129,0)_70%)]" aria-hidden="true" />
            <div className="absolute left-5 top-5 z-10">
                <Button variant="secondary" size="sm" onClick={ () => window.history.back() }>
                    <ArrowLeft size={ 14 } aria-hidden="true" />
                    { __( 'Back', 'wp-user-frontend' ) }
                </Button>
            </div>
            <div className="wpuf-ai-form-content relative mx-auto w-full max-w-[880px] px-4 pb-16 pt-20">
                <div className="mb-8 flex flex-col items-center text-center">
                    <span className="mb-5 flex size-14 items-center justify-center rounded-2xl bg-white text-primary shadow-[0_1px_2px_rgba(16,24,40,0.06),0_8px_24px_-8px_rgba(16,185,129,0.35)] ring-1 ring-emerald-100">
                        <span className="flex scale-125"><SparklesIcon /></span>
                    </span>
                    <h2 className="m-0 mb-2 text-[30px] font-semibold leading-9 tracking-[-0.01em] text-gray-900">
                        { __( 'Create a form with AI', 'wp-user-frontend' ) }
                    </h2>
                    <p className="m-0 max-w-[560px] text-[15px] leading-6 text-gray-500">{ __( 'Describe the form you need in plain words. You can change every field in the builder afterwards.', 'wp-user-frontend' ) }</p>
                </div>

                { /* The composer: the description, then the form type, the counter and Generate. */ }
                <div className="rounded-2xl border border-solid border-gray-200 bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04),0_12px_32px_-16px_rgba(16,24,40,0.18)] transition-[border-color,box-shadow] duration-150 focus-within:border-primary focus-within:shadow-[0_0_0_4px_rgba(16,185,129,0.12),0_12px_32px_-16px_rgba(16,24,40,0.18)]">
                    <Textarea
                        value={ description }
                        onChange={ editDescription }
                        rows={ 4 }
                        maxLength={ MAX_DESCRIPTION }
                        placeholder={ __( 'e.g. A job application form that collects a resume, phone number and a short cover letter', 'wp-user-frontend' ) }
                        aria-label={ __( 'Describe your form', 'wp-user-frontend' ) }
                        onKeyDown={ ( event ) => {
                            if ( 'Enter' === event.key && ( event.metaKey || event.ctrlKey ) ) {
                                event.preventDefault();
                                generate();
                            }
                        } }
                        className="wpuf-ai-description w-full resize-none border-0! bg-transparent! px-5 pt-4 pb-2 text-[15px] text-gray-800 shadow-none! focus-visible:ring-0!"
                    />
                    <div className="flex flex-wrap items-center justify-between gap-3 border-0 border-t border-solid border-gray-100 px-3 py-2.5">
                        <div className="flex min-w-0 flex-wrap items-center gap-2">
                            { /* Form type (develop's "Form Type (Optional)"): only when an integration is active. */ }
                            { loading ? (
                                <span className="flex items-center gap-2 px-2 text-[13px] text-gray-500">
                                    <Spinner />
                                    { __( 'Loading available integrations...', 'wp-user-frontend' ) }
                                </span>
                            ) : integrations.length > 0 && (
                                <div id="wpuf-ai-integration" role="radiogroup" aria-label={ __( 'Form Type (Optional)', 'wp-user-frontend' ) } className="flex flex-wrap items-center gap-1 rounded-lg bg-gray-100 p-0.5">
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
                                                    'h-7 cursor-pointer rounded-md border-0 px-3 text-[13px] font-medium transition-colors duration-150',
                                                    active ? 'bg-white text-gray-900 shadow-[0_1px_2px_rgba(16,24,40,0.1)]' : 'bg-transparent text-gray-600 hover:text-gray-900'
                                                ) }
                                            >
                                                { item.label }
                                            </button>
                                        );
                                    } ) }
                                </div>
                            ) }
                        </div>
                        <div className="ml-auto flex items-center gap-3">
                            <span className={ cn( 'text-xs tabular-nums', description.length >= MAX_DESCRIPTION ? 'text-amber-600' : 'text-gray-400' ) } aria-live="polite">
                                { description.length } / { MAX_DESCRIPTION }
                            </span>
                            <kbd className="hidden rounded border border-solid border-gray-200 bg-gray-50 px-1.5 py-0.5 font-sans text-[11px] text-gray-500 sm:inline">{ isMac ? '⌘ Enter' : 'Ctrl Enter' }</kbd>
                            <Button
                                onClick={ generate }
                                disabled={ ! description.trim() }
                                busy={ generating }
                                className="wpuf-ai-generate"
                            >
                                { ! generating && <SparklesIcon /> }
                                { generating ? __( 'Generating...', 'wp-user-frontend' ) : __( 'Generate Form', 'wp-user-frontend' ) }
                            </Button>
                        </div>
                    </div>
                </div>

                { templates.length > 0 && (
                    <div className="mt-12">
                        <p className="m-0 mb-4 text-sm font-medium text-gray-700">{ __( 'Or start from an example', 'wp-user-frontend' ) }</p>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            { templates.map( ( template ) => {
                                const active = promptId === template.id;

                                return (
                                    <button
                                        key={ template.id }
                                        type="button"
                                        aria-pressed={ active }
                                        onClick={ () => pickPrompt( template ) }
                                        className={ cn(
                                            'group relative flex cursor-pointer items-start gap-3 rounded-xl border border-solid bg-white p-4 text-left transition-[border-color,box-shadow,transform] duration-150 hover:-translate-y-px hover:shadow-[0_8px_20px_-12px_rgba(16,24,40,0.25)]',
                                            active ? 'wpuf-prompt-btn-active border-primary shadow-[0_0_0_3px_rgba(16,185,129,0.12)]' : 'border-gray-200 hover:border-gray-300'
                                        ) }
                                    >
                                        <span className={ cn( 'flex size-8 shrink-0 items-center justify-center rounded-lg transition-colors', active ? 'bg-primary text-white' : 'bg-gray-100 text-gray-500 group-hover:bg-emerald-50 group-hover:text-primary' ) } aria-hidden="true">
                                            { active ? <Check size={ 16 } /> : <FileText size={ 16 } /> }
                                        </span>
                                        <span className="min-w-0">
                                            <span data-prompt-label="" className="block text-sm font-semibold leading-5 text-gray-900">{ template.label }</span>
                                            { instructions[ template.id ] && (
                                                <span className="mt-1 line-clamp-2 block text-[13px] leading-5 text-gray-500">{ instructions[ template.id ] }</span>
                                            ) }
                                        </span>
                                    </button>
                                );
                            } ) }
                        </div>
                    </div>
                ) }
            </div>
        </div>
    );
}
