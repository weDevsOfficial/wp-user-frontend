/**
 * A confetti burst centred on its container, FlyHR's onboarding "You're All
 * Set" celebration (flyhr assets/src/features/onboarding/Confetti.tsx): every
 * piece leaves the centre, arcs out and up to its own point, then falls away
 * spinning and fading. Two staggered waves, pure CSS (`wpuf-ai-confetti-burst`
 * in tools/admin-css/src/ai-form-builder.css) driven by per-piece custom
 * properties; hidden under `prefers-reduced-motion`. Shorter flights than
 * FlyHR's so the burst ends before the builder moves to the success stage.
 *
 * @since WPUF_SINCE
 */
import { useMemo } from '@wordpress/element';

const COLORS = [ '#059669', '#34d399', '#f59e0b', '#ef4444', '#3b82f6', '#ec4899', '#8b5cf6' ];
const PER_WAVE = 40;

/**
 * One piece's flight: direction and distance out, how high it rises, its spin.
 *
 * @param {number} index Piece index in its wave.
 * @param {number} wave  Wave (0 or 1).
 *
 * @return {Object} Inline style.
 */
function piece( index, wave ) {
    const angle = ( Math.PI * 2 * index ) / PER_WAVE + Math.random() * 0.6;
    const distance = 140 + Math.random() * 220;
    const size = 6 + Math.round( Math.random() * 6 );

    return {
        width: `${ size }px`,
        height: `${ size * ( 0.4 + Math.random() * 0.8 ) }px`,
        background: COLORS[ index % COLORS.length ],
        borderRadius: 0 === index % 3 ? '9999px' : '2px',
        animationDelay: `${ wave * 0.3 + Math.random() * 0.15 }s`,
        animationDuration: `${ 1.1 + Math.random() * 0.4 }s`,
        '--wpuf-dx': `${ Math.cos( angle ) * distance }px`,
        '--wpuf-dy': `${ Math.sin( angle ) * distance * 0.6 - 120 }px`,
        '--wpuf-fall': `${ 260 + Math.random() * 200 }px`,
        '--wpuf-spin': `${ ( Math.random() > 0.5 ? 1 : -1 ) * ( 360 + Math.random() * 540 ) }deg`,
    };
}

export default function Confetti() {
    // Stable across re-renders: the burst plays once.
    const pieces = useMemo( () => [ 0, 1 ].flatMap( ( wave ) => Array.from( { length: PER_WAVE }, ( _, index ) => piece( index, wave ) ) ), [] );

    return (
        <span className="pointer-events-none absolute left-1/2 top-1/2 size-0" aria-hidden="true">
            { pieces.map( ( style, index ) => <span key={ index } className="wpuf-ai-confetti-piece" style={ style } /> ) }
        </span>
    );
}
