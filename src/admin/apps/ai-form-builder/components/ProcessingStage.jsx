/**
 * Stage 2, "Generating your form...": four steps 1.5 s apart; once the AI
 * answered (`done`), the celebration after 0.5 s (FlyHR's onboarding finish:
 * a popping party emoji with a confetti burst from it) and `onComplete` after
 * 2.5 s (develop's FormProcessingStage.vue timing).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { cn } from '@wedevs/plugin-ui';
import { PartyPopper } from 'lucide-react';

import { AiOrb } from './icons';
import Confetti from './Confetti';

const STEP_DELAY = 1500;
const CELEBRATE_DELAY = 500;
const COMPLETE_DELAY = 2500;

const STEPS = () => [
    __( 'Analyzing your request and detecting the form type...', 'wp-user-frontend' ),
    __( 'Finalizing the title, required fields, and labels...', 'wp-user-frontend' ),
    __( 'Almost done! Generating your form preview...', 'wp-user-frontend' ),
    __( "Here's your AI-generated form - ready to customize and use!", 'wp-user-frontend' ),
];

/**
 * Step marker: a check that pops in (done), a dot that beeps (current) or a
 * small grey dot (todo), all in the same 20px box so the text never moves.
 *
 * @param {Object} props
 * @param {string} props.state done|current|todo
 */
function StepMarker( { state } ) {
    if ( 'done' === state ) {
        return (
            <span className="wpuf-page-enter flex size-5 items-center justify-center rounded-full bg-emerald-600">
                <svg className="size-3 text-white" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                    <path fillRule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clipRule="evenodd" />
                </svg>
            </span>
        );
    }

    if ( 'current' === state ) {
        return (
            <span className="flex size-5 items-center justify-center rounded-full bg-emerald-50 ring-1 ring-emerald-200">
                { /* The beep: two rings going out of the dot, half a beat apart. */ }
                <span className="relative flex size-2.5">
                    <span className="absolute inset-0 rounded-full bg-emerald-400 opacity-60 motion-safe:animate-ping" />
                    <span className="absolute inset-0 rounded-full bg-emerald-400 opacity-60 motion-safe:animate-ping motion-safe:[animation-delay:500ms]" />
                    <span className="relative size-2.5 rounded-full bg-emerald-600" />
                </span>
            </span>
        );
    }

    return (
        <span className="flex size-5 items-center justify-center">
            <span className="block size-2 rounded-full bg-gray-300" />
        </span>
    );
}

/**
 * @param {Object}   props
 * @param {boolean}  props.done       The AI response arrived.
 * @param {Function} props.onComplete Called when the animation finished.
 */
export default function ProcessingStage( { done, onComplete } ) {
    const [ step, setStep ] = useState( 1 );
    const [ celebrate, setCelebrate ] = useState( false );

    useEffect( () => {
        const timers = [ 2, 3, 4 ].map( ( next, index ) => setTimeout( () => setStep( next ), STEP_DELAY * ( index + 1 ) ) );

        return () => timers.forEach( clearTimeout );
    }, [] );

    useEffect( () => {
        if ( ! done ) {
            return undefined;
        }

        const timers = [
            setTimeout( () => setCelebrate( true ), CELEBRATE_DELAY ),
            setTimeout( () => onComplete?.(), COMPLETE_DELAY ),
        ];

        return () => timers.forEach( clearTimeout );
        // Runs once when the response arrives.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ done ] );

    return (
        <div className="wpuf-ai-form-wrapper relative flex h-screen w-full items-center justify-center overflow-hidden bg-[#F5F5F5] font-sans" role="status" aria-live="polite">
            <div className="wpuf-ai-form-content mx-4 h-auto min-h-[416px] w-full max-w-[768px] rounded-lg border border-slate-300 bg-white p-6 sm:mx-auto sm:p-9">
                <div className="relative mb-5 flex h-24 items-center justify-center">
                    { celebrate ? (
                        <>
                            <Confetti />
                            { /* The party popper in the plugin's green (FlyHR's pop, our colours). */ }
                            <span className="wpuf-ai-celebrate flex size-20 items-center justify-center rounded-full bg-emerald-50 text-primary ring-8 ring-emerald-50/60" role="img" aria-label={ __( 'Celebration', 'wp-user-frontend' ) }>
                                <PartyPopper size={ 40 } strokeWidth={ 1.75 } aria-hidden="true" />
                            </span>
                        </>
                    ) : (
                        <AiOrb label={ __( 'Generating', 'wp-user-frontend' ) } />
                    ) }
                </div>
                <h3 className="m-0 mb-6 text-center text-xl font-semibold text-gray-900">
                    { celebrate ? __( 'Your form is ready!', 'wp-user-frontend' ) : __( 'Generating your form...', 'wp-user-frontend' ) }
                </h3>
                { /* A timeline: the line between two markers fills once the upper step is done. */ }
                <ol className="m-0 mx-auto w-full max-w-md list-none p-0">
                    { STEPS().map( ( text, index, all ) => {
                        const number = index + 1;
                        let state = 'todo';

                        if ( celebrate || step > number ) {
                            state = 'done';
                        } else if ( step === number ) {
                            state = 'current';
                        }

                        return (
                            <li key={ number } className="relative m-0 flex gap-3 pb-4 last:pb-0" aria-current={ 'current' === state ? 'step' : undefined }>
                                { number < all.length && (
                                    <span className={ cn( 'absolute left-[9.5px] top-6 bottom-1 w-px transition-colors duration-300', 'done' === state ? 'bg-emerald-500' : 'bg-gray-200' ) } aria-hidden="true" />
                                ) }
                                <span className="mt-0.5 shrink-0"><StepMarker state={ state } /></span>
                                <p className={ cn( 'm-0 flex-1 text-sm leading-6 transition-colors duration-300', {
                                    'font-medium text-gray-900': 'current' === state,
                                    'text-gray-600': 'done' === state,
                                    'text-gray-400': 'todo' === state,
                                } ) }>
                                    { text }
                                </p>
                            </li>
                        );
                    } ) }
                </ol>
            </div>
        </div>
    );
}
