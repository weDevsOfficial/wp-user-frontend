/**
 * A member's social profile links (Pro's `social_fields`): develop's 24px
 * round brand marks (cards, profile banner) or the profile sidebar's
 * "Social" list (mark, network name, external-link sign).
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { icons } from '@wpuf/frontend-kit';

const { ExternalLink } = icons;

const BRANDS = {
    facebook: {
        label: 'Facebook',
        color: '#3B82F6',
        path: 'M13.5 8.5V7c0-.6.4-1 1-1h1V3.5h-2a3.5 3.5 0 0 0-3.5 3.5v1.5H8V11h2v9.5h3.5V11h2l.5-2.5h-2.5Z',
    },
    twitter: {
        label: 'X',
        color: '#111827',
        path: 'M16.6 5h2.3l-5 5.7L19.8 19h-4.6l-3.6-4.7L7.5 19H5.2l5.4-6.1L5 5h4.7l3.2 4.3L16.6 5Zm-.8 12.6h1.3L8.9 6.3H7.5l8.3 11.3Z',
    },
    linkedin: {
        label: 'LinkedIn',
        color: '#0284C7',
        path: 'M7.2 9.5h2.6V18H7.2V9.5Zm1.3-4.2a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3ZM11.4 9.5h2.5v1.2c.4-.7 1.2-1.4 2.6-1.4 2.7 0 3.2 1.8 3.2 4.1V18h-2.6v-4c0-1 0-2.2-1.4-2.2s-1.6 1-1.6 2.1V18h-2.6V9.5Z',
    },
    instagram: {
        label: 'Instagram',
        color: '#E1306C',
        path: 'M12 8.3a3.7 3.7 0 1 0 0 7.4 3.7 3.7 0 0 0 0-7.4Zm0 6.1a2.4 2.4 0 1 1 0-4.8 2.4 2.4 0 0 1 0 4.8Zm4.7-6.3a.9.9 0 1 1-1.7 0 .9.9 0 0 1 1.7 0ZM19 8.4c0-1.2-.4-2.3-1.2-3.1A4.4 4.4 0 0 0 14.6 4H9.4c-1.2 0-2.3.4-3.1 1.2A4.4 4.4 0 0 0 5 8.4v7.2c0 1.2.4 2.3 1.2 3.1.8.8 1.9 1.2 3.1 1.2h5.2c1.2 0 2.3-.4 3.1-1.2.8-.8 1.2-1.9 1.2-3.1V8.4Zm-1.5 7.4c-.1.8-.7 1.5-1.5 1.7-1 .3-3.4.3-4 .3s-3 0-4-.3c-.8-.2-1.4-.9-1.5-1.7-.3-1-.2-3.4-.2-3.8s-.1-2.8.2-3.8c.1-.8.7-1.5 1.5-1.7 1-.3 3.4-.3 4-.3s3 0 4 .3c.8.2 1.4.9 1.5 1.7.3 1 .2 3.4.2 3.8s.1 2.8-.2 3.8Z',
    },
};

/**
 * @param {Object}   props
 * @param {Object[]} props.socials { key, url }
 * @param {string}   props.name    Member name (link labels).
 */
export default function SocialIcons( { socials = [], name } ) {
    const links = socials.filter( ( social ) => BRANDS[ social.key ] );

    if ( ! links.length ) {
        return null;
    }

    return (
        <div className="wpuf-ud-socials">
            { links.map( ( social ) => {
                const brand = BRANDS[ social.key ];

                return (
                    /* translators: 1: network name, 2: member name */
                    <a key={ social.key } href={ social.url } target="_blank" rel="noopener noreferrer nofollow" aria-label={ sprintf( __( '%1$s profile of %2$s', 'wp-user-frontend' ), brand.label, name ) } style={ { backgroundColor: brand.color } }>
                        <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="#fff" d={ brand.path } /></svg>
                    </a>
                );
            } ) }
        </div>
    );
}

/**
 * The profile sidebar's "Social" list.
 *
 * @param {Object}   props
 * @param {Object[]} props.socials { key, url }
 */
export function SocialList( { socials = [] } ) {
    const links = socials.filter( ( social ) => BRANDS[ social.key ] );

    if ( ! links.length ) {
        return null;
    }

    return (
        <div className="wpuf-ud-social-list">
            <h2 className="wpuf-ud-side-title">{ __( 'Social', 'wp-user-frontend' ) }</h2>
            <ul>
                { links.map( ( social ) => {
                    const brand = BRANDS[ social.key ];

                    return (
                        <li key={ social.key }>
                            <a href={ social.url } target="_blank" rel="noopener noreferrer nofollow">
                                <span className="wpuf-ud-social-list__mark" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="12" height="12"><path fill="#fff" d={ brand.path } /></svg>
                                </span>
                                { brand.label }
                                <ExternalLink size={ 14 } aria-hidden="true" />
                            </a>
                        </li>
                    );
                } ) }
            </ul>
        </div>
    );
}
