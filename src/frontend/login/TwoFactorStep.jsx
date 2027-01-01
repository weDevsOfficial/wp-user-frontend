/**
 * The second step of a two-factor sign-in (TwoFactor\Login_Controller), in
 * the login form's card: the method picker when the account has more than
 * one method (`wpuf/v1/login/2fa/method`), then the code
 * (`wpuf/v1/login/2fa`). The fields are the classic step's own
 * (`wpuf_2fa_method`, `wpuf_2fa_selector_token`, `wpuf_2fa_code`,
 * `wpuf_2fa_token`) plus the login form's hidden fields, so the same
 * nonce, same-origin and status checks run. A step the server no longer
 * holds (expired, too many tries) sends the visitor back to the password
 * form with the server's message.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { RadioField, api } from '@wpuf/frontend-kit';

import { LoginFrame, SubmitRow, TextRow, go, referer, useLoginSubmit } from './parts';

/**
 * @param {Object}   props
 * @param {Object}   props.data      The login form's boot data (nonce, redirect).
 * @param {Object}   props.step      Login_Controller::pending_step().
 * @param {string}   props.message   The server's prompt for the step.
 * @param {Function} props.onStep    Called with the next step and its prompt.
 * @param {Function} props.onRestart Called with the server's messages when nothing is pending any more.
 */
export default function TwoFactorStep( { data, step, message, onStep, onRestart } ) {
    const isMethod = 'method' === step.step;
    const [ method, setMethod ] = useState( isMethod && step.choices.length ? step.choices[ 0 ].id : '' );
    const [ codeError, setCodeError ] = useState( '' );
    const codeRef = useRef( null );

    const onDone = ( response ) => ( response && response.twofa ? onStep( response.twofa, response.message ) : go( response ) );
    // Nothing pending any more: the password step again, with the server's message.
    const onFail = ( e ) => e.data && Array.isArray( e.data.twofa ) && ! e.data.twofa.length && onRestart( e.data.errors || [ e.message ] );
    const { busy, errors, setErrors, submit } = useLoginSubmit( isMethod ? api.chooseTwoFactorMethod : api.verifyTwoFactor, onDone, onFail );

    useEffect( () => {
        if ( codeRef.current ) {
            codeRef.current.focus();
        }
    }, [ step.token ] );

    const onSubmit = ( form ) => {
        if ( ! isMethod && ! /^\d{6}$/.test( codeRef.current.value.trim() ) ) {
            setCodeError( __( 'Enter the 6-digit code.', 'wp-user-frontend' ) );
            setErrors( [] );
            codeRef.current.focus();

            return;
        }

        submit( form );
    };

    const notice = errors.length ? '' : message;

    return (
        <LoginFrame id="wpuf-2fa-form" name="wpuf-2fa-form" data={ { ...data, message: '', notices: '' } } errors={ errors } notice={ notice } busy={ busy } onSubmit={ onSubmit }>
            { isMethod ? (
                <RadioField
                    field={ {
                        name: 'wpuf_2fa_method',
                        label: __( 'Verification method', 'wp-user-frontend' ),
                        options: step.choices.map( ( choice ) => ( { value: choice.id, label: choice.hint ? `${ choice.label } (${ choice.hint })` : choice.label } ) ),
                    } }
                    formId="login"
                    value={ method }
                    onChange={ setMethod }
                />
            ) : (
                <TextRow
                    field={ {
                        name: 'wpuf_2fa_code',
                        label: __( 'Verification code', 'wp-user-frontend' ),
                        /* translators: %s: where the code went, e.g. "Authenticator app" */
                        help: step.destination ? sprintf( __( 'Code sent to: %s', 'wp-user-frontend' ), step.destination ) : '',
                    } }
                    id="wpuf-2fa-code"
                    inputRef={ codeRef }
                    autoComplete="one-time-code"
                    inputMode="numeric"
                    maxLength={ 6 }
                    error={ codeError }
                    onInput={ () => codeError && setCodeError( '' ) }
                />
            ) }

            <SubmitRow
                text={ isMethod ? __( 'Continue', 'wp-user-frontend' ) : __( 'Verify', 'wp-user-frontend' ) }
                busyText={ __( 'Checking…', 'wp-user-frontend' ) }
                busy={ busy }
            >
                <input type="hidden" name={ isMethod ? 'wpuf_2fa_selector_token' : 'wpuf_2fa_token' } value={ step.token } />
                <input type="hidden" name="redirect_to" value={ data.redirect_to || '' } />
                <input type="hidden" name="wpuf_login" value="true" />
                <input type="hidden" name="wpuf-login-nonce" value={ data.nonce } />
                <input type="hidden" name="_wp_http_referer" value={ referer() } />
            </SubmitRow>
        </LoginFrame>
    );
}
