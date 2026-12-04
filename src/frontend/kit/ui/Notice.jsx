/**
 * Notice: a message box in a kind (success, error, warning, info), with an
 * optional dismiss button.
 *
 * kit.css keeps `.wpuf-notice`, `__body` and `--success` for the notices
 * the server prints (Frontend_Form.php, Form_Preview.php), with the same
 * values, and the spacing of paragraphs inside the body.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import cn from './cn';

const BASE = 'flex items-start gap-3 py-3 px-4 border rounded-fe mt-0 mx-0 mb-4';

export const KINDS = {
    success: 'bg-fe-success-soft border-[#a7f3d0] text-[#065f46]',
    error: 'bg-fe-danger-soft border-[#fecaca] text-[#991b1b]',
    warning: 'bg-fe-warning-soft border-[#fde68a] text-[#92400e]',
    info: 'bg-fe-info-soft border-[#bfdbfe] text-[#1e40af]',
};

const NEUTRAL = 'bg-fe-soft border-fe-border text-fe-text';

/**
 * @param {Object}   props
 * @param {string}   [props.kind]    success | error | info | warning
 * @param {Function} [props.onClose] Dismiss button when given.
 */
export function Notice( { kind = 'info', children, onClose, className = '', ...rest } ) {
    return (
        <div className={ cn( 'wpuf-notice', `wpuf-notice--${ kind }`, BASE, KINDS[ kind ] || NEUTRAL, className ) } role={ 'error' === kind ? 'alert' : 'status' } aria-live={ 'error' === kind ? 'assertive' : 'polite' } { ...rest }>
            <div className="wpuf-notice__body flex-1 min-w-0">{ children }</div>
            { onClose && (
                <button type="button" className="wpuf-notice__close py-0 px-1 border-none border-current bg-transparent bg-none [font-family:inherit] text-[18px] leading-none text-fe-muted cursor-pointer" onClick={ onClose } aria-label={ __( 'Dismiss', 'wp-user-frontend' ) }>
                    &times;
                </button>
            ) }
        </div>
    );
}

export default Notice;
