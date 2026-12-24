import { __ } from '@wordpress/i18n';
import { builderData } from '../../utils/boot';

export default function EmptyState() {
    const data = builderData();
    const assetUrl = data.asset_url || '';

    return (
        <div className="flex flex-col items-center justify-center h-[80vh]">
            { /* The picture's "+" looks clickable: it takes you to the field search. */ }
            <button
                type="button"
                className="border-0 bg-transparent p-0 cursor-pointer"
                aria-label={ __( 'Search fields to add', 'wp-user-frontend' ) }
                onClick={ () => {
                    const search = document.querySelector( '#wpuf-form-builder input[name="search"]' );

                    if ( search ) {
                        search.focus();
                    }
                } }
            >
                <img src={ `${ assetUrl }/images/form-blank-state.svg` } alt="" />
            </button>
            <h2 className="text-lg text-gray-800 mt-8 mb-2">
                { __( 'Add fields and build your desired form', 'wp-user-frontend' ) }
            </h2>
            <p className="text-sm text-gray-500">
                { __( 'Add the necessary field and build your form.', 'wp-user-frontend' ) }
            </p>
        </div>
    );
}
