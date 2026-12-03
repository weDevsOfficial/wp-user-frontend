import { __, sprintf } from '@wordpress/i18n';
import { applyFilters, doAction } from '@wordpress/hooks';
import { ACTION_TYPES } from './constants';
import {
    fetchSubscriptions,
    fetchSubscriptionCounts,
    updateSubscription,
    deleteSubscription
} from '../../api/subscription';

// Internal helper to get global data
const getWpufSubscriptions = () => window.wpufSubscriptions || {};

export function setItems(items) {
    return {
        type: ACTION_TYPES.SET_ITEMS,
        items,
    };
}

export function setIsLoading(isLoading) {
    return {
        type: ACTION_TYPES.SET_IS_LOADING,
        isLoading,
    };
}

export function setIsUpdating(isUpdating) {
    return {
        type: ACTION_TYPES.SET_IS_UPDATING,
        isUpdating,
    };
}

export function setIsDirty(isDirty) {
    return {
        type: ACTION_TYPES.SET_IS_DIRTY,
        isDirty,
    };
}

export function setIsUnsavedPopupOpen(isOpen) {
    return {
        type: ACTION_TYPES.SET_IS_UNSAVED_POPUP_OPEN,
        isOpen,
    };
}

export function setCurrentStatus(status) {
    return {
        type: ACTION_TYPES.SET_CURRENT_STATUS,
        status,
    };
}

export function setItem(item) {
    return {
        type: ACTION_TYPES.SET_ITEM,
        item,
    };
}

export function setItemCopy(itemCopy) {
    return {
        type: ACTION_TYPES.SET_ITEM_COPY,
        itemCopy,
    };
}

/**
 * Message of a failed list fetch ('' clears it).
 *
 * @param {string} message Message.
 *
 * @return {Object} Action.
 */
export function setListError(message) {
    return {
        type: ACTION_TYPES.SET_LIST_ERROR,
        message,
    };
}

export function setErrors(errors) {
    return {
        type: ACTION_TYPES.SET_ERRORS,
        errors,
    };
}

export function setUpdateError(error) {
    return {
        type: ACTION_TYPES.SET_UPDATE_ERROR,
        error,
    };
}

export function setCounts(counts) {
    return {
        type: ACTION_TYPES.SET_COUNTS,
        counts,
    };
}

export function setTaxonomyRestriction(restriction) {
    return {
        type: ACTION_TYPES.SET_TAXONOMY_RESTRICTION,
        restriction,
    };
}

export function setTaxonomyViewRestriction(restriction) {
    return {
        type: ACTION_TYPES.SET_TAXONOMY_VIEW_RESTRICTION,
        restriction,
    };
}

export function modifyItem(key, value, serializeKey = null) {
    return {
        type: ACTION_TYPES.MODIFY_ITEM,
        key,
        value,
        serializeKey,
    };
}

export function resetErrors() {
    return {
        type: ACTION_TYPES.RESET_ERRORS,
    };
}

export function setError(field, message) {
    return ({ select, dispatch }) => {
        const errors = { ...select.getErrors() };
        errors[field] = {
            status: true,
            message,
        };
        dispatch.setErrors(errors);
    };
}

export function setBlankItem() {
    return ({ dispatch, select }) => {
        const item = {
            meta_value: {},
            // Top-level, as on a loaded pack: modifyItem( 'post_status' ) (Publish / Save as
            // Draft) would otherwise land in meta_value and the server would publish a draft.
            post_status: '',
        };

        const fields = select.getFields();

        for (const field of fields) {
            if (field.hasOwnProperty('type') && field.type === 'inline') {
                for (const innerField in field.fields) {
                    dispatch.populateDefaultValue(item, field.fields[innerField]);
                }
            } else {
                dispatch.populateDefaultValue(item, field);
            }
        }

        const filteredItem = applyFilters( 'wpuf.subscription.blankItem', item );
        dispatch.setItem(filteredItem);
    };
}

export function populateDefaultValue(item, field) {
    return () => {
        switch (field.db_type) {
            case 'post':
                item[field.db_key] = field.default;
                break;

            case 'meta':
                if (!item.meta_value) item.meta_value = {};
                item.meta_value[field.db_key] = field.default;
                break;

            case 'meta_serialized':
                if (!item.meta_value) item.meta_value = {};
                let serializedValue = {};
                if (item.meta_value.hasOwnProperty(field.db_key)) {
                    serializedValue = item.meta_value[field.db_key];
                    serializedValue[field.serialize_key] = field.default;
                } else {
                    serializedValue[field.serialize_key] = field.default;
                }

                item.meta_value[field.db_key] = serializedValue;
                break;
        }
    };
}

// Only the latest list request may write the list: the getItems resolver
// and the page/status fetch can overlap, and an older answer must not win.
let latestListRequest = 0;

export function fetchItems(status, offset = 0) {
    return async ({ dispatch }) => {
        const request = ++latestListRequest;
        dispatch.setIsLoading(true);
        dispatch.setCurrentStatus(status);

        const wpufSubscriptions = getWpufSubscriptions();

        const queryParams = {
            'per_page': wpufSubscriptions.perPage,
            'offset': offset,
            'post_status': status
        };

        try {
            const response = await fetchSubscriptions(queryParams);

            if (request !== latestListRequest) {
                return response;
            }

            if (response.success) {
                dispatch.setItems(response.subscriptions);
                dispatch.setListError('');
                doAction( 'wpuf.subscription.itemsLoaded', response.subscriptions );
            } else {
                dispatch.setListError(response.message || __('Something went wrong', 'wp-user-frontend'));
            }
            return response;
        } catch (error) {
            // The list shows an error with Retry instead of an empty list.
            if (request === latestListRequest) {
                dispatch.setListError((error && error.message) || __('Something went wrong', 'wp-user-frontend'));
            }
        } finally {
            if (request === latestListRequest) {
                dispatch.setIsLoading(false);
            }
        }
    };
}

// Alias for backward compatibility with Subscriptions.jsx
// Alias for getSubscriptionCount
export function getSubscriptionCount(status = 'all') {
    return fetchCounts(status);
}

export function fetchCounts(status = 'all') {
    return async ({ dispatch }) => {
        try {
            const response = await fetchSubscriptionCounts(status);

            if (response.success) {
                dispatch.setCounts(response.count);
            }
        } catch (error) {
            console.error(error);
        }
    };
}

export function updateItem( extra = {} ) {
    return async ({ select, dispatch }) => {
        const item = select.getItem();
        if (item === null) {
            return false;
        }

        dispatch.setIsUpdating(true);

        // Handle taxonomy restrictions
        const taxonomyRestriction = select.getTaxonomyRestriction();
        let allTaxonomies = [];
        for (const [key, taxonomy] of Object.entries(taxonomyRestriction)) {
            allTaxonomies = allTaxonomies.concat(taxonomy);
        }
        const taxonomyIntValue = allTaxonomies.map((item) => parseInt(item));
        const uniqueTaxonomies = [...new Set(taxonomyIntValue)];

        // We need to update the item state with these values before sending
        // But since modifyItem triggers a state update, we can just mutate a copy for the API call
        // or dispatch modifyItem actions. Dispatching is safer.
        dispatch.modifyItem('_sub_allowed_term_ids', uniqueTaxonomies);

        // Handle view taxonomy restrictions
        const taxonomyViewRestriction = select.getTaxonomyViewRestriction();
        let allViewTaxonomies = [];
        for (const [key, taxonomy] of Object.entries(taxonomyViewRestriction)) {
            allViewTaxonomies = allViewTaxonomies.concat(taxonomy);
        }
        const viewTaxonomyIntValue = allViewTaxonomies.map((item) => parseInt(item));
        const uniqueViewTaxonomies = [...new Set(viewTaxonomyIntValue)];

        dispatch.modifyItem('_sub_view_allowed_term_ids', uniqueViewTaxonomies);

        // Get the updated item after modifications
        // Note: In Redux/WordPress data, dispatches are synchronous for plain objects but we need to be careful.
        // Since we just dispatched modifyItem, the state should be updated.
        const updatedItem = applyFilters( 'wpuf.subscription.itemBeforeSave', select.getItem() );

        try {
            const response = await updateSubscription(updatedItem, extra);

            // The route answers 200 with success: false on a refused save: keep the edits dirty.
            if ( ! response || false !== response.success ) {
                dispatch.setIsDirty(false);
            }
            doAction( 'wpuf.subscription.itemSaved', response, updatedItem );
            return response;
        } catch (error) {
            dispatch.setError('fetch', __('An error occurred while updating the subscription.', 'wp-user-frontend'));
        } finally {
            dispatch.setIsUpdating(false);
        }
    };
}

export function deleteItem(id) {
    return async () => {
        try {
            const response = await deleteSubscription(id);
            return response;
        } catch (error) {
            console.error(error);
        }
    };
}

export function populateTaxonomyRestrictionData(item) {
    return ({ dispatch, select }) => {
        dispatch.setTaxonomyRestriction({});
        dispatch.setTaxonomyViewRestriction({});

        if (!item.meta_value) {
            return;
        }

        // Handle posting taxonomy restrictions
        const allowedTermIds = item.meta_value._sub_allowed_term_ids;
        if (allowedTermIds && Array.isArray(allowedTermIds)) {
            const taxonomyGroups = {};
            allowedTermIds.forEach(termId => {
                const term = select.getTermById(termId);
                if (term && term.taxonomy) {
                    if (!taxonomyGroups[term.taxonomy]) {
                        taxonomyGroups[term.taxonomy] = [];
                    }
                    taxonomyGroups[term.taxonomy].push(termId);
                }
            });
            dispatch.setTaxonomyRestriction(taxonomyGroups);
        }

        // Handle view taxonomy restrictions
        const viewAllowedTermIds = item.meta_value._sub_view_allowed_term_ids;
        if (viewAllowedTermIds && Array.isArray(viewAllowedTermIds)) {
            const viewTaxonomyGroups = {};
            viewAllowedTermIds.forEach(termId => {
                const term = select.getTermById(termId);
                if (term && term.taxonomy) {
                    const fieldId = 'view_' + term.taxonomy;
                    if (!viewTaxonomyGroups[fieldId]) {
                        viewTaxonomyGroups[fieldId] = [];
                    }
                    viewTaxonomyGroups[fieldId].push(termId);
                }
            });
            dispatch.setTaxonomyViewRestriction(viewTaxonomyGroups);
        }
    };
}

/**
 * Price and cycle rules of a plan: no negative price; a recurring plan needs a
 * price above 0 and a cycle of at least 1; a billing limit and a trial need at
 * least 1 when they are on. A 0 cycle reached PayPal as a 0 interval.
 *
 * @since WPUF_SINCE
 *
 * @param {Object} meta Plan meta values.
 * @return {Array<Array<string>>} [ [ field id, message ] ]
 */
export function planAmountErrors(meta) {
    const on = (value) => ['on', 'yes', 'true', '1', true, 1].includes(value);
    const number = (value) => ('' === value || undefined === value || null === value ? NaN : Number(value));
    // The editor writes the `_` meta keys; plans read from the list carry both spellings.
    const get = (key) => (undefined !== meta['_' + key] ? meta['_' + key] : meta[key]);
    const errors = [];
    const rawAmount = get('billing_amount');
    const amount = number(rawAmount);
    const recurring = on(get('recurring_pay'));

    if ('' !== (rawAmount ?? '') && (Number.isNaN(amount) || amount < 0)) {
        errors.push(['billing-amount', __('Enter a price of 0 or more.', 'wp-user-frontend')]);
    } else if (recurring && !(amount > 0)) {
        errors.push(['billing-amount', __('A recurring plan needs a price above 0.', 'wp-user-frontend')]);
    }

    // Expire In: -1 is "unlimited" (and 0 on older plans); any other negative number is a typo.
    const expiration = number(get('expiration_number'));

    if (!Number.isNaN(expiration) && expiration < 0 && -1 !== expiration) {
        errors.push(['wpuf-expiration-number', __('Enter an expiry of 1 or more, or -1 for no expiry.', 'wp-user-frontend')]);
    }

    if (recurring) {
        if (!(number(get('billing_cycle_number')) >= 1)) {
            errors.push(['wpuf-billing-cycle-number', __('Enter a billing cycle of 1 or more.', 'wp-user-frontend')]);
        }

        if (on(get('enable_billing_limit')) && !(number(get('billing_limit')) >= 1)) {
            errors.push(['billing-limit', __('Enter a billing limit of 1 or more.', 'wp-user-frontend')]);
        }

        if (on(get('trial_status')) && !(number(get('trial_duration')) >= 1)) {
            errors.push(['trial-period-value', __('Enter a trial length of 1 or more.', 'wp-user-frontend')]);
        }
    }

    return errors;
}

export function validateFields(mode = 'update') {
    return ({ select, dispatch }) => {
        dispatch.resetErrors();
        const item = select.getItem();

        if (mode === 'quickEdit') {
            const planName = String(item.post_title ?? '');
            if ('' === planName.trim()) {
                dispatch.setError('planName', __('This field is required', 'wp-user-frontend'));
            }
            if (planName.includes('#')) {
                dispatch.setError('planName', __('# is not supported in plan name', 'wp-user-frontend'));
            }
        } else {
            const fields = select.getFields();
            // We need to iterate over the fields structure to validate
            // For simplicity, let's assume getFields returns the flat list of fields we need to check
            // Actually getFields returns all fields, so we can iterate them

            for (const fieldData of fields) {
                let value = '';
                switch (fieldData.db_type) {
                    case 'meta':
                        value = item.meta_value[fieldData.db_key];
                        break;
                    case 'meta_serialized':
                        // This logic might need adjustment based on how meta_serialized is stored in the item
                        // In the Vue store it was accessing meta_value[db_key] which is an object
                        if (item.meta_value[fieldData.db_key]) {
                            // This part is a bit tricky without exact structure, assuming value is checked for existence/emptiness
                            // But for text fields inside serialized, we might need deeper check
                            value = item.meta_value[fieldData.db_key];
                        }
                        break;
                    case 'post':
                        value = item[fieldData.db_key];
                        break;
                    default:
                        value = '';
                        break;
                }

                if (fieldData.id === 'plan-name' && value && value.includes('#')) {
                    dispatch.setError(fieldData.id, __('# is not supported in plan name', 'wp-user-frontend'));
                }

                // Spaces only count as empty, as on the server.
                if (fieldData.is_required && (value === undefined || value === null || ('string' === typeof value && '' === value.trim()))) {
                    /* translators: %s: field label */
                    dispatch.setError(fieldData.id, sprintf(__('%s is required', 'wp-user-frontend'), fieldData.label));
                }
            }

            planAmountErrors(item.meta_value || {}).forEach(([id, message]) => dispatch.setError(id, message));
        }

        return applyFilters( 'wpuf.subscription.validateFields', !select.hasError(), item, mode );
    };
}
