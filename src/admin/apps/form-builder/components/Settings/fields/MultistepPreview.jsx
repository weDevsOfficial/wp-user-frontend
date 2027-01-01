import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { STORE_NAME } from '../../../store';

/**
 * Live preview of the multistep progress (Pro's Multi-Step settings), under
 * the colour pickers: the form's own step titles in the chosen progressbar
 * type and colours, as the frontend form draws them (Active Text Color,
 * Active Background Color, Background Color). The second step is shown as
 * the current one, so done, current and upcoming are all visible.
 *
 * @since WPUF_SINCE
 *
 * @param {Object} props
 * @param {Object} props.settings Resolved form settings.
 * @return {JSX.Element} Preview.
 */
export default function MultistepPreview( { settings } ) {
    const fields = useSelect( ( select ) => select( STORE_NAME ).getFormFields(), [] );
    const titles = ( fields || [] ).filter( ( field ) => field && 'step_start' === field.template ).map( ( field ) => field.label || '' );
    /* translators: %d: step number */
    const steps = titles.length ? titles : [ 1, 2, 3 ].map( ( number ) => sprintf( __( 'Step %d', 'wp-user-frontend' ), number ) );
    const current = steps.length > 1 ? 1 : 0;
    const activeBg = settings.ms_active_bgcolor || '#00a0d2';
    const activeText = settings.ms_ac_txt_color || '#ffffff';
    const inactive = settings.ms_bgcolor || '#e4e4e4';
    const progressive = 'progressive' === settings.multistep_progressbar_type;
    const percent = Math.round( ( ( current + 1 ) * 100 ) / steps.length );

    return (
        <div className="wpuf-input-container mt-6">
            <p className="text-sm font-medium leading-5 text-gray-700 my-1.5">{ __( 'Preview', 'wp-user-frontend' ) }</p>
            <div className="rounded-lg border border-solid border-gray-200 bg-white px-6 py-5" aria-hidden="true">
                { progressive ? (
                    <>
                        <div className="flex items-center gap-2 text-sm font-semibold text-gray-900">
                            { /* translators: 1: current step, 2: total steps */ }
                            <span>{ sprintf( __( 'Step %1$d of %2$d', 'wp-user-frontend' ), current + 1, steps.length ) }</span>
                            <span className="truncate font-medium text-gray-500">{ steps[ current ] }</span>
                            <span className="ml-auto tabular-nums">{ percent }%</span>
                        </div>
                        <div className="mt-2 rounded-full" style={ { height: 8, background: inactive } }>
                            <div className="rounded-full" style={ { height: 8, width: `${ percent }%`, background: activeBg } } />
                        </div>
                    </>
                ) : (
                    <div className="flex">
                        { steps.map( ( title, index ) => {
                            const reached = index <= current;

                            return (
                                <div key={ index } className="flex-1 min-w-0" style={ { position: 'relative', textAlign: 'center' } }>
                                    { index > 0 && <span style={ { position: 'absolute', top: 15, right: 'calc(50% + 20px)', left: 'calc(-50% + 20px)', height: 2, background: reached ? activeBg : inactive } } /> }
                                    <span
                                        className="inline-flex items-center justify-center rounded-full text-xs font-semibold"
                                        style={ { width: 32, height: 32, border: `2px solid ${ reached ? activeBg : inactive }`, background: reached ? activeBg : '#ffffff', color: reached ? activeText : '#6b7280' } }
                                    >
                                        { index < current ? (
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                                        ) : index + 1 }
                                    </span>
                                    <span className={ `block truncate text-xs mt-2 ${ index === current ? 'font-semibold text-gray-900' : 'text-gray-500' }` }>{ title }</span>
                                </div>
                            );
                        } ) }
                    </div>
                ) }
            </div>
        </div>
    );
}
