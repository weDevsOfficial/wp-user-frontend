import { useSelect, useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { request } from '@wpuf/api';
import { __, sprintf } from '@wordpress/i18n';
import { STORE_NAME } from '../../../../stores/settings/constants';
import { stripTags } from '../../utils';
import { Button, Select, TextInput } from '@wpuf/components';
import { RefreshCw } from 'lucide-react';
import { CONTROL_SIZE, SELECT_SIZE } from '../controlSize';
import RadioCardsField from './RadioCardsField';
import { ApiKeyLink } from './QuickLinks';
import NumberField from './NumberField';
import HtmlField from './HtmlField';

/**
 * AI configuration panel with cross-field reactivity (the legacy screen did this
 * with jQuery). Changing the provider re-filters the model list and swaps the
 * API-key field to that provider's stored key.
 *
 * Per-provider model lists + keys arrive in `extra.ai`
 * ({ models_by_provider, keys }). Provider/model/temperature save as normal
 * `wpuf_ai` fields; each provider's key persists from `extra.ai.keys` via
 * `wpuf_ai_persist_keys` — so switching providers never drops another
 * provider's saved key.
 */

export default function AISettings( { fields, renderField } ) {
    const { values, ai, dirty } = useSelect( ( select ) => {
        const store = select( STORE_NAME );
        return {
            values: store.getSectionValues( 'wpuf_ai' ),
            ai: store.getExtraValue( 'ai' ) || {},
            dirty: store.isDirty(),
        };
    }, [] );

    const { setValue, setExtraValue, setExtraSaved, setIsDirty } = useDispatch( STORE_NAME );

    const byName = ( n ) => fields.find( ( f ) => f.name === n );
    const handled = [ 'ai_provider', 'api_key_current', 'ai_model', 'temperature' ];

    const provider = values.ai_provider || ( byName( 'ai_provider' ) || {} ).default || 'openai';
    const modelsByProvider = ai.models_by_provider || {};
    const models = modelsByProvider[ provider ] || {};
    const keys = ai.keys || {};

    const providerField = byName( 'ai_provider' );
    const modelField = byName( 'ai_model' );
    const tempField = byName( 'temperature' );

    const setProvider = ( val ) => {
        setValue( 'wpuf_ai', 'ai_provider', val );
        // Re-point the model to the new provider's list when the current one
        // doesn't belong to it.
        const next = modelsByProvider[ val ] || {};
        const keysArr = Object.keys( next );
        if ( keysArr.length && ! next[ values.ai_model ] ) {
            setValue( 'wpuf_ai', 'ai_model', keysArr[ 0 ] );
        }
    };

    const setKey = ( val ) => setExtraValue( 'ai', { ...ai, keys: { ...keys, [ provider ]: val } } );

    const [ testing, setTesting ] = useState( false );
    const [ testResult, setTestResult ] = useState( null );
    const [ fetching, setFetching ] = useState( false );
    const [ fetchMsg, setFetchMsg ] = useState( null );

    const AI_BASE = '/wpuf/v1/ai-form-builder';

    const testConnection = async () => {
        setTesting( true );
        setTestResult( null );
        try {
            // The endpoint returns HTTP 400 on failure, so a resolved response is
            // a success; real failures land in catch.
            const res = await request( `${ AI_BASE }/test`, {
                method: 'POST',
                data: { provider, api_key: keys[ provider ] || '', model: values.ai_model || '' },
            } );
            setTestResult( { ok: true, message: ( res && res.message ) || __( 'Connection successful.', 'wp-user-frontend' ) } );
        } catch ( e ) {
            setTestResult( { ok: false, message: ( e && e.message ) || __( 'Connection failed.', 'wp-user-frontend' ) } );
        }
        setTesting( false );
    };

    const fetchModels = async () => {
        setFetching( true );
        setFetchMsg( null );
        let warning = null;
        try {
            if ( provider === 'google' ) {
                // Google's refresh reads the SAVED key from the DB, so a freshly
                // typed (unsaved) key won't be used — surface that on failure.
                const r = await request( `${ AI_BASE }/refresh-google-models`, { method: 'POST' } )
                    .catch( ( e ) => ( { success: false, message: e && e.message } ) );
                if ( r && r.success === false ) {
                    warning = r.message || __( 'Save your Google API key first, then fetch the latest models.', 'wp-user-frontend' );
                }
            }
            const res = await request( `${ AI_BASE }/models`, { method: 'GET' } );
            const rebuilt = {};
            Object.keys( res.models || {} ).forEach( ( id ) => {
                const m = res.models[ id ];
                const p = m && m.provider;
                if ( p ) {
                    rebuilt[ p ] = rebuilt[ p ] || {};
                    rebuilt[ p ][ id ] = ( m && m.name ) || id;
                }
            } );
            setExtraValue( 'ai', { ...ai, models_by_provider: rebuilt } );
            // A refreshed model list is not an edit: keep the screen clean when it was.
            if ( ! dirty ) {
                setExtraSaved();
                setIsDirty( false );
            }
            setFetchMsg( warning
                ? { ok: false, message: warning }
                : { ok: true, message: __( 'Model list updated.', 'wp-user-frontend' ) } );
        } catch ( e ) {
            // Non-fatal: keep the existing list.
            setFetchMsg( { ok: false, message: warning || ( e && e.message ) || __( 'Could not fetch the models.', 'wp-user-frontend' ) } );
        }
        setFetching( false );
    };

    // Any extra AI fields (e.g. descriptive text) we don't special-case.
    const passthrough = fields.filter( ( f ) => f.name && handled.indexOf( f.name ) === -1 && f.type === 'html' );

    // A provider's card says whether its key is stored (FlyHR's AI settings).
    const statusOf = ( key ) => ( ( keys[ key ] || '' ).trim()
        ? { label: __( 'Key saved', 'wp-user-frontend' ), tone: 'success' }
        : { label: __( 'Not set up', 'wp-user-frontend' ), tone: key === provider ? 'warning' : 'neutral' } );
    const providerLabel = ( ( providerField && providerField.options && providerField.options[ provider ] ) || provider );
    const modelOptions = Object.entries( models ).map( ( [ id, label ] ) => ( { value: id, label } ) );
    const ROW = 'wpuf-setting-row';
    const SPLIT = 'flex flex-col gap-3 md:flex-row md:items-center md:justify-between md:gap-6';
    const LABEL = 'm-0 text-sm font-medium leading-5 text-gray-700';
    const HELP = 'm-0 mt-0.5 text-xs leading-5 text-gray-500';

    return (
        <div>
            { passthrough.map( ( f ) => <HtmlField key={ f.name } field={ { ...f, html: f.desc || f.default } } /> ) }

            { providerField && (
                <div className="mt-3">
                    <RadioCardsField field={ providerField } name="ai_provider" value={ provider } single statusOf={ statusOf } onChange={ ( n, v ) => setProvider( v ) } />
                </div>
            ) }

            { /* API key and its test, on one row. */ }
            <div className={ ROW } data-row="custom" data-setting="api_key_current">
                <div className={ SPLIT }>
                    <div className="min-w-0">
                        <label htmlFor="api_key_current" className={ LABEL }>
                            { /* translators: %s: AI provider name */ }
                            { sprintf( __( '%s API Key', 'wp-user-frontend' ), typeof providerLabel === 'string' ? stripTags( providerLabel ) : provider ) }
                        </label>
                        <p className={ HELP }>{ stripTags( ( byName( 'api_key_current' ) || {} ).desc ) || __( 'Stored on this site.', 'wp-user-frontend' ) }</p>
                        <ApiKeyLink provider={ provider } />
                    </div>
                    <div className="flex w-full items-center gap-2 md:w-[420px] md:shrink-0">
                        <TextInput
                            id="api_key_current"
                            className={ CONTROL_SIZE }
                            value={ keys[ provider ] || '' }
                            onChange={ ( v ) => setKey( v ) }
                            placeholder={ __( 'Enter API key', 'wp-user-frontend' ) }
                        />
                        <Button variant="secondary" className="shrink-0 font-medium" onClick={ testConnection } disabled={ testing || ! ( keys[ provider ] || '' ).trim() }>
                            { testing ? __( 'Testing…', 'wp-user-frontend' ) : __( 'Test', 'wp-user-frontend' ) }
                        </Button>
                    </div>
                </div>
                { testResult && (
                    <p className={ `m-0 mt-2 text-sm font-medium ${ testResult.ok ? 'text-emerald-600' : 'text-red-600' }` } role="status">
                        { testResult.ok ? '✓ ' : '✕ ' }{ testResult.message }
                    </p>
                ) }
            </div>

            { /* Model with a refresh of the list the key can use. */ }
            { modelField && (
                <div className={ ROW } data-row="custom" data-setting="ai_model">
                    <div className={ SPLIT }>
                        <div className="min-w-0">
                            <label htmlFor="ai_model" className={ LABEL }>{ __( 'AI Model', 'wp-user-frontend' ) }</label>
                            <p className={ HELP }>{ __( 'Refresh to list the models your key can use.', 'wp-user-frontend' ) }</p>
                        </div>
                        <div className="flex w-full items-center gap-2 md:w-[420px] md:shrink-0">
                            <div className="min-w-0 flex-1">
                                <Select
                                    id="ai_model"
                                    className={ SELECT_SIZE }
                                    options={ modelOptions }
                                    value={ values.ai_model || '' }
                                    searchable={ modelOptions.length >= 8 }
                                    placeholder={ __( 'Select…', 'wp-user-frontend' ) }
                                    onChange={ ( v ) => setValue( 'wpuf_ai', 'ai_model', v ) }
                                />
                            </div>
                            <Button
                                variant="secondary"
                                size="icon"
                                className="size-9 shrink-0"
                                onClick={ fetchModels }
                                disabled={ fetching }
                                aria-label={ __( 'Fetch latest models', 'wp-user-frontend' ) }
                                title={ __( 'Fetch latest models', 'wp-user-frontend' ) }
                            >
                                <RefreshCw size={ 16 } className={ fetching ? 'animate-spin' : '' } aria-hidden="true" />
                            </Button>
                        </div>
                    </div>
                    { fetchMsg && (
                        <p className={ `m-0 mt-2 text-sm ${ fetchMsg.ok ? 'text-emerald-600' : 'text-amber-600' }` } role="status">{ fetchMsg.message }</p>
                    ) }
                </div>
            ) }

            { tempField && (
                <div className={ ROW } data-row="inline" data-setting="temperature">
                    <NumberField
                        field={ {
                            label: stripTags( tempField.label ) || __( 'Temperature', 'wp-user-frontend' ),
                            // Range 0–1 (step 0.1) — without these NumberField
                            // defaults to step=1, which makes the browser reject
                            // decimals so the value never updates / persists.
                            min: 0,
                            max: 1,
                            step: 0.1,
                            default: '0.7',
                            help_text: stripTags( tempField.desc ) || __( 'Controls randomness in responses. Lower values (0.1–0.3) are more focused; higher values (0.7–1.0) are more creative.', 'wp-user-frontend' ),
                        } }
                        name="temperature"
                        value={ values.temperature }
                        onChange={ ( n, v ) => setValue( 'wpuf_ai', 'temperature', v ) }
                    />
                </div>
            ) }
        </div>
    );
}
