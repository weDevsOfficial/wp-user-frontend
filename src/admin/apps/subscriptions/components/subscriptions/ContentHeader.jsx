/**
 * DESCRIPTION: ContentHeader component for Subscriptions page
 * DESCRIPTION: Displays title, the current status's description and "Add Subscription" button
 */
import { __ } from '@wordpress/i18n';
import { Plus } from 'lucide-react';
import { Button } from '@wpuf/components';

const ContentHeader = ( { currentSubscriptionStatus = 'all', allCount = {}, onAddSubscription, editing = '' } ) => {
	// Same rule as the Vue ContentHeader: no header button in Trash, nor on an
	// empty "All" list (the empty state carries its own Add button).
	const shouldShowButton = ! (
		currentSubscriptionStatus === 'trash' ||
		( currentSubscriptionStatus === 'all' && 0 === ( allCount.all || 0 ) )
	);

	// What the current status list holds, under the page title.
	const descriptions = {
		all: __( 'Manage and monitor all your subscriptions. Edit details or create new ones as needed', 'wp-user-frontend' ),
		publish: __( 'Oversee all active subscriptions currently available for users', 'wp-user-frontend' ),
		draft: __( 'Handle subscriptions that are saved as drafts but not yet published', 'wp-user-frontend' ),
		trash: __( 'Review deleted subscriptions. Restore or permanently delete them as required', 'wp-user-frontend' ),
	};

	// The plan editor's own line (new / edit).
	const editingText = {
		new: __( 'Set the price, limits and access of the new plan', 'wp-user-frontend' ),
		edit: __( 'Change the price, limits and access of this plan', 'wp-user-frontend' ),
	};

	return (
		<div className="flex items-center justify-between gap-4 mt-6">
			<div className="min-w-0">
				<h1 className="text-2xl font-bold leading-8 text-gray-900 my-0">
					{ __( 'Subscriptions', 'wp-user-frontend' ) }
				</h1>
				<p className="m-0 mt-1 text-sm text-gray-500">
					{ editing ? editingText[ editing ] : descriptions[ currentSubscriptionStatus ] || descriptions.all }
				</p>
			</div>

			<div className="flex justify-end h-max">
				{ shouldShowButton && onAddSubscription && (
					<Button size="lg" onClick={ onAddSubscription }>
						<Plus size={ 16 } aria-hidden="true" />
						{ __( 'Add Subscription', 'wp-user-frontend' ) }
					</Button>
				) }
			</div>
		</div>
	);
};

export default ContentHeader;
