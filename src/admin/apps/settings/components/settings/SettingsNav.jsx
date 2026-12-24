/**
 * SettingsNav — left vertical tab navigation + search, driven by the IA map.
 */
import { __ } from '@wordpress/i18n';
import { SearchInput } from '@wpuf/components';
import NavIcon from './nav-icons';

export default function SettingsNav( { ia, activeTab, onSelect, search, onSearch } ) {
    return (
        <div className="w-full shrink-0 border-0 border-b border-solid border-gray-200 p-2 md:w-60 md:border-b-0 md:border-e">
            <SearchInput
                value={ search }
                onChange={ onSearch }
                placeholder={ __( 'Search settings…', 'wp-user-frontend' ) }
                aria-label={ __( 'Search settings', 'wp-user-frontend' ) }
                className="mb-2 w-full"
            />
            <nav className="[&>:not([hidden])~:not([hidden])]:mt-0.5 [&>:not([hidden])~:not([hidden])]:mb-0">
                { ia.map( ( tab ) => (
                    <button
                        type="button"
                        key={ tab.id }
                        aria-current={ activeTab === tab.id ? 'page' : undefined }
                        onClick={ () => onSelect( tab.id ) }
                        // The active colour eases in, as the admin menu's pills do.
                        style={ { transition: 'background-color .15s ease, color .15s ease' } }
                        className={ `focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary/40 flex w-full items-center gap-3 rounded-md px-3 py-2.5 text-left text-sm font-medium ${
                            activeTab === tab.id
                                ? 'bg-primary! text-white!'
                                : 'text-gray-700 hover:bg-gray-100! hover:text-gray-900!'
                        }` }
                    >
                        <NavIcon tabId={ tab.id } />
                        { tab.title }
                    </button>
                ) ) }
            </nav>
        </div>
    );
}
