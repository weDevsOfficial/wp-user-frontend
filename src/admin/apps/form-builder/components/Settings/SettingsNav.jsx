import { __ } from '@wordpress/i18n';
import { useMemo } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { applyFilters } from '@wordpress/hooks';
import { ProBadge, SearchInput } from '@wpuf/components';
import { STORE_NAME } from '../../store';
import { builderData } from '../../utils/boot';
import { Blocks } from 'lucide-react';

/**
 * Settings sidebar navigation — mirrors the Vue template in post-form-settings.php.
 *
 * Structure: top-level groups (headers) with always-visible sub-items.
 * No collapse/expand — all sub-items rendered flat, exactly like Vue.
 */
const BADGE_MENUS = [ 'post_expiration' ];

// Sections open from the keyboard too (Tab, then Enter or Space); the browser draws the focus outline.
const keyboardProps = ( open, current ) => ( {
    role: 'button',
    tabIndex: 0,
    'aria-current': current ? 'page' : undefined,
    onKeyDown: ( event ) => {
        if ( 'Enter' === event.key || ' ' === event.key ) {
            event.preventDefault();
            open();
        }
    },
} );

export default function SettingsNav( { activeTab, onTabChange, search = '', onSearch } ) {
    const data = builderData();
    const isProActive = useSelect( ( select ) => select( STORE_NAME ).getIsProActive(), [] );

    const settingsTitles = useMemo( () => {
        const titles = data.settings_titles || {};
        return applyFilters( 'wpuf.formBuilder.settingsTabs', titles );
    }, [] ); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <div className="w-60 shrink-0 border-0 border-e border-solid border-gray-200 p-2">
            { /* Search across every section (as the plugin Settings screen). */ }
            { onSearch && (
                <SearchInput
                    value={ search }
                    onChange={ onSearch }
                    placeholder={ __( 'Search settings…', 'wp-user-frontend' ) }
                    aria-label={ __( 'Search form settings', 'wp-user-frontend' ) }
                    className="mb-2 w-full"
                />
            ) }
            { Object.entries( settingsTitles ).map( ( [ topKey, topItem ] ) => {
                const subItems = topItem.sub_items || {};
                const hasSubItems = Object.keys( subItems ).length > 0;

                // Modules header is clickable when it has no sub-items (Vue behavior)
                const isClickableHeader = ! hasSubItems;
                const isHeaderActive = isClickableHeader && activeTab === topKey;

                return (
                    <div key={ topKey }>
                        { /* Top-level section header */ }
                        <div className="mb-1 flex justify-between items-center">
                            <h2
                                id={ isClickableHeader ? `${ topKey }-menu` : undefined }
                                onClick={ isClickableHeader ? () => onTabChange( topKey ) : undefined }
                                { ...( isClickableHeader ? keyboardProps( () => onTabChange( topKey ), isHeaderActive ) : {} ) }
                                className={ `group/sidebar-item m-0 flex items-center w-full rounded-md wpuf-transition-all duration-200 ease-in-out ${ isClickableHeader ? 'py-2.5 px-3 gap-3 text-sm! font-medium hover:bg-gray-100 hover:cursor-pointer' : 'gap-2 px-3 pt-3 pb-1 text-xs! font-semibold uppercase tracking-wide' } ${ isHeaderActive ? 'bg-primary! active_settings_tab text-white! hover:bg-primary!' : 'text-gray-500' }` }
                            >
                                { topItem.icon && (
                                    <span
                                        className={ `inline-flex [&>svg]:w-4 [&>svg]:h-4 ${ isHeaderActive ? 'icon-white' : '[&_.custom-stroke]:stroke-gray-400' }` }
                                        dangerouslySetInnerHTML={ { __html: topItem.icon } }
                                    />
                                ) }
                                { /* A clickable header the server sent without an icon (Modules with Pro off). */ }
                                { ! topItem.icon && isClickableHeader && (
                                    <Blocks size={ 16 } strokeWidth={ 1.75 } aria-hidden="true" className={ isHeaderActive ? 'text-white' : 'text-gray-400' } />
                                ) }
                                <span>{ topItem.label }</span>
                            </h2>
                        </div>

                        { /* Sub-items list */ }
                        { hasSubItems && (
                            <div className="mb-2">
                                <ul className="wpuf-sidebar-menu list-none m-0 [&>:not([hidden])~:not([hidden])]:mt-0.5 [&>:not([hidden])~:not([hidden])]:mb-0">
                                    { Object.entries( subItems ).map( ( [ subKey, subItem ] ) => {
                                        const isActive = activeTab === subKey;

                                        return (
                                            <li
                                                key={ subKey }
                                                onClick={ () => onTabChange( subKey ) }
                                                { ...keyboardProps( () => onTabChange( subKey ), isActive ) }
                                                className={ `group/sidebar-item m-0 py-2.5 px-3 hover:cursor-pointer rounded-md wpuf-transition-all duration-200 ease-in-out items-center flex justify-between ${ isActive ? 'bg-primary active_settings_tab' : 'hover:bg-gray-100' }` }
                                                data-settings={ subKey }
                                            >
                                                <a
                                                    className={ `text-sm font-medium wpuf-transition-all duration-200 ease-in-out focus:shadow-none focus:outline-hidden flex items-center gap-3 ${ isActive ? 'text-white!' : 'text-gray-700 group-hover/sidebar-item:text-gray-900!' }` }
                                                >
                                                    { subItem.icon && (
                                                        <span
                                                            className={ `inline-flex [&>svg]:w-4 [&>svg]:h-4 ${ isActive ? 'icon-white' : '[&_.custom-stroke]:stroke-gray-400 group-hover/sidebar-item:[&_.custom-stroke]:stroke-gray-600' }` }
                                                            dangerouslySetInnerHTML={ { __html: subItem.icon } }
                                                        />
                                                    ) }
                                                    <span>{ subItem.label }</span>
                                                </a>
                                                { ! isProActive && BADGE_MENUS.includes( subKey ) && (
                                                    <ProBadge link={ false } />
                                                ) }
                                            </li>
                                        );
                                    } ) }
                                </ul>
                            </div>
                        ) }
                    </div>
                );
            } ) }
        </div>
    );
}
