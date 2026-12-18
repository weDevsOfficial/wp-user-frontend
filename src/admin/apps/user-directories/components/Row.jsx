/**
 * One setting of the setup page (FlyHR settings row): label and help on the
 * left, the control on the right on wide screens, stacked on narrow ones.
 *
 * @since WPUF_SINCE
 */

/**
 * @param {Object} props
 * @param {string} [props.id]    Control id (label `for`).
 * @param {*}      props.label   Label.
 * @param {*}      [props.help]  Help text under the label.
 * @param {*}      [props.badge] After the label (Pro badge).
 * @param {string} [props.error] Validation message under the control.
 * @param {*}      props.children Control.
 */
export default function Row( { id, label, help, badge, error, children } ) {
    return (
        <div className="grid gap-2 border-0 border-b border-solid border-gray-100 px-6 py-5 last:border-b-0 lg:grid-cols-[320px_minmax(0,1fr)] lg:gap-8">
            <div className="min-w-0">
                <div className="flex items-center gap-2">
                    { id ? (
                        <label htmlFor={ id } className="text-sm font-medium leading-5 text-gray-700">{ label }</label>
                    ) : (
                        <span className="text-sm font-medium leading-5 text-gray-700">{ label }</span>
                    ) }
                    { badge }
                </div>
                { help && <p className="m-0 mt-0.5 text-xs leading-5 text-gray-500">{ help }</p> }
            </div>
            <div className="min-w-0">
                { children }
                { error && <p id={ id ? `${ id }-error` : undefined } role="alert" className="m-0 mt-1.5 text-xs text-red-600">{ error }</p> }
            </div>
        </div>
    );
}
