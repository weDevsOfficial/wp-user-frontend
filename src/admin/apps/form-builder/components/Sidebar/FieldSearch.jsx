import { useState, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Search, X } from 'lucide-react';

export default function FieldSearch( { onSearch } ) {
    const [ value, setValue ] = useState( '' );

    const handleChange = useCallback( ( e ) => {
        const val = e.target.value;
        setValue( val );
        onSearch( val );
    }, [ onSearch ] );

    const handleClear = useCallback( () => {
        setValue( '' );
        onSearch( '' );
    }, [ onSearch ] );

    return (
        <div className="flex rounded-md bg-white border border-gray-300 shadow-xs mb-5 focus-within:border-primary">
            <input
                type="search"
                name="search"
                value={ value }
                onChange={ handleChange }
                onKeyDown={ ( e ) => 'Escape' === e.key && value && ( e.preventDefault(), handleClear() ) }
                aria-label={ __( 'Search fields', 'wp-user-frontend' ) }
                className="border-none! rounded-md! block min-w-0 grow px-3! py-1! min-h-8! text-sm! text-gray-900 placeholder:text-gray-400 ring-transparent! shadow-none! focus:shadow-none! [&::-webkit-search-cancel-button]:appearance-none"
                placeholder={ __( 'Search Field', 'wp-user-frontend' ) }
            />
            <div className="flex items-center pr-2">
                { ! value ? (
                    <Search className="size-4 text-gray-400" aria-hidden="true" />
                ) : (
                    // A clear control inside the input box: plain button keeps the input look.
                    <button
                        type="button"
                        onClick={ handleClear }
                        aria-label={ __( 'Clear search', 'wp-user-frontend' ) }
                        className="inline-flex cursor-pointer items-center rounded-sm border-0 bg-transparent p-0.5 text-gray-400 hover:text-gray-700"
                    >
                        <X className="size-4" aria-hidden="true" />
                    </button>
                ) }
            </div>
        </div>
    );
}
