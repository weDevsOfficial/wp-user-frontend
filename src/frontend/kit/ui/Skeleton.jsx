/**
 * Skeleton placeholders: a pulsing block, text lines, table rows, form rows.
 *
 * kit.css keeps `.wpuf-skeleton` and its size classes for the boot markup
 * the server prints (Renderer.php, Frontend_Account.php, ...), with the
 * same values; the keyframes (wpuf-shimmer) stay there too.
 *
 * @since WPUF_SINCE
 */
import cn from './cn';

const BLOCK = 'wpuf-skeleton block rounded-fe bg-[linear-gradient(90deg,#e5e7eb_25%,#f3f4f6_37%,#e5e7eb_63%)] bg-[length:400%_100%] animate-[wpuf-shimmer_1.4s_ease_infinite] motion-reduce:animate-none';

/** A grey block that pulses; width / height as CSS values. */
export function Skeleton( { width = '100%', height = 14, radius, className = '', style = {} } ) {
    return <span className={ cn( BLOCK, className ) } style={ { width, height, borderRadius: radius, ...style } } aria-hidden="true" />;
}

/** N lines of text. */
export function SkeletonLines( { lines = 3, className = '' } ) {
    return (
        <div className={ cn( 'wpuf-skeleton-lines grid gap-2', className ) } aria-hidden="true">
            { Array.from( { length: lines } ).map( ( _, index ) => (
                <Skeleton key={ index } width={ index === lines - 1 ? '60%' : '100%' } />
            ) ) }
        </div>
    );
}

/** The shape of a form while its schema loads (the form sheets lay out its rows). */
export function SkeletonFormRows( { rows = 4 } ) {
    return (
        <ul className="wpuf-form wpuf-skeleton-form" aria-hidden="true">
            { Array.from( { length: rows } ).map( ( _, index ) => (
                <li key={ index } className="wpuf-el wpuf-skeleton-row">
                    <div className="wpuf-label"><Skeleton width="40%" /></div>
                    <div className="wpuf-fields"><Skeleton height={ 38 } radius={ 8 } /></div>
                </li>
            ) ) }
            <li className="wpuf-submit"><Skeleton width={ 120 } height={ 40 } radius={ 8 } /></li>
        </ul>
    );
}

/** Table rows while a list loads. */
export function SkeletonRows( { rows = 5, cols = 4 } ) {
    return (
        <div className="wpuf-skeleton-rows" aria-hidden="true">
            { Array.from( { length: rows } ).map( ( _, row ) => (
                <div key={ row } className="wpuf-skeleton-rows__row flex gap-4 py-3.5 px-4 border-b border-b-fe-border">
                    { Array.from( { length: cols } ).map( ( __unused, col ) => (
                        <Skeleton key={ col } width={ 0 === col ? '40%' : '15%' } />
                    ) ) }
                </div>
            ) ) }
        </div>
    );
}

export default Skeleton;
