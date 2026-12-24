/**
 * Tabs: a row of tab buttons (WAI-ARIA tabs, automatic activation: the
 * arrow keys, Home and End move and pick). The panel is the caller's:
 * give it `id={ tabsPanelId( idBase, value ) }` and `role="tabpanel"`.
 *
 * @since WPUF_SINCE
 */
import cn from './cn';

const TAB = 'wpuf-tabs__tab relative -mb-px py-2.5 px-3 border-0 border-b-2 border-solid bg-transparent bg-none [font-family:inherit] text-[14px] font-medium leading-[1.25] cursor-pointer focus:outline-none focus-visible:outline-none focus-visible:shadow-fe-focus';

export const STATES = {
    active: 'border-fe-primary text-fe-text',
    idle: 'border-transparent text-fe-muted hover:text-fe-text',
};

export const tabsPanelId = ( idBase, value ) => `${ idBase }-panel-${ value }`;

/**
 * @param {Object}   props
 * @param {Array}    props.tabs     { value, label, count? } list.
 * @param {string}   props.value    The open tab.
 * @param {Function} props.onChange Called with the picked value.
 * @param {string}   props.idBase   Prefix of the tab and panel ids.
 * @param {string}   [props.label]  Accessible name of the list.
 */
export function Tabs( { tabs = [], value, onChange, idBase, label, className = '' } ) {
    const onKeyDown = ( event ) => {
        const at = tabs.findIndex( ( tab ) => tab.value === value );
        const to = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: tabs.length - 1 }[ event.key ];

        if ( undefined === to ) {
            return;
        }

        event.preventDefault();

        const next = tabs[ ( to + tabs.length ) % tabs.length ];

        onChange( next.value );
        event.currentTarget.querySelector( `#${ idBase }-tab-${ next.value }` )?.focus();
    };

    return (
        <div role="tablist" aria-label={ label } className={ cn( 'wpuf-tabs flex flex-wrap gap-1 border-b border-b-fe-border', className ) } onKeyDown={ onKeyDown }>
            { tabs.map( ( tab ) => {
                const selected = tab.value === value;

                return (
                    <button
                        key={ tab.value }
                        id={ `${ idBase }-tab-${ tab.value }` }
                        type="button"
                        role="tab"
                        aria-selected={ selected }
                        aria-controls={ tabsPanelId( idBase, tab.value ) }
                        tabIndex={ selected ? 0 : -1 }
                        className={ cn( TAB, selected ? STATES.active : STATES.idle ) }
                        onClick={ () => onChange( tab.value ) }
                    >
                        { tab.label }
                        { undefined !== tab.count && <span className="ms-1.5 text-fe-muted">{ tab.count }</span> }
                    </button>
                );
            } ) }
        </div>
    );
}

export default Tabs;
