/**
 * The About tab. Free: develop's placeholder pointing at Pro's About
 * builder; Pro renders its items through `profile.about` (Pro bundle).
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { EmptyState, icons } from '@wpuf/frontend-kit';

const { UserRound } = icons;

/**
 * @param {Object} props
 * @param {Object} props.profile Profile data.
 */
export default function AboutTab( { profile } ) {
    /**
     * Filters the About tab's content (Pro: the directory's About items).
     *
     * @param {*}      content null for the free placeholder.
     * @param {Object} profile Profile data.
     */
    const content = applyFilters( 'wpuf.userDirectory.about', null, profile );

    return content || (
        <EmptyState
            icon={ UserRound }
            title={ __( 'About Tab', 'wp-user-frontend' ) }
            description={ __( 'Display custom profile fields, social links, and more information about users.', 'wp-user-frontend' ) }
        />
    );
}
