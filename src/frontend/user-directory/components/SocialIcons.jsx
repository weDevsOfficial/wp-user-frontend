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

// Font Awesome Free brand marks (CC BY 4.0; the plugin ships Font Awesome), each with its own viewBox.
const BRANDS = {
    facebook: {
        label: 'Facebook',
        color: '#1877F2',
        box: '0 0 320 512',
        path: 'M279.14 288l14.22-92.66h-88.91v-60.13c0-25.35 12.42-50.06 52.24-50.06h40.42V6.26S260.43 0 225.36 0c-73.22 0-121.08 44.38-121.08 124.72v70.62H22.89V288h81.39v224h100.17V288z',
    },
    twitter: {
        label: 'X',
        color: '#111827',
        box: '0 0 512 512',
        path: 'M389.2 48h70.6L305.6 224.2 487 464H345L233.7 318.6 106.5 464H35.8L200.7 275.5 26.8 48H172.4L272.9 180.9 389.2 48zM364.4 421.8h39.1L151.1 88h-42L364.4 421.8z',
    },
    linkedin: {
        label: 'LinkedIn',
        color: '#0A66C2',
        box: '0 0 448 512',
        path: 'M100.28 448H7.4V148.9h92.88zM53.79 108.1C24.09 108.1 0 83.5 0 53.8a53.79 53.79 0 0 1 107.58 0c0 29.7-24.1 54.3-53.79 54.3zM447.9 448h-92.68V302.4c0-34.7-.7-79.2-48.29-79.2-48.29 0-55.69 37.7-55.69 76.7V448h-92.78V148.9h89.08v40.8h1.3c12.4-23.5 42.69-48.3 87.88-48.3 94 0 111.28 61.9 111.28 142.3V448z',
    },
    instagram: {
        label: 'Instagram',
        color: '#E1306C',
        box: '0 0 448 512',
        path: 'M224.1 141c-63.6 0-114.9 51.3-114.9 114.9s51.3 114.9 114.9 114.9S339 319.5 339 255.9 287.7 141 224.1 141zm0 189.6c-41.1 0-74.7-33.5-74.7-74.7s33.5-74.7 74.7-74.7 74.7 33.5 74.7 74.7-33.6 74.7-74.7 74.7zm146.4-194.3c0 14.9-12 26.8-26.8 26.8-14.9 0-26.8-12-26.8-26.8s12-26.8 26.8-26.8 26.8 12 26.8 26.8zm76.1 27.2c-1.7-35.9-9.9-67.7-36.2-93.9-26.2-26.2-58-34.4-93.9-36.2-37-2.1-147.9-2.1-184.9 0-35.8 1.7-67.6 9.9-93.9 36.1s-34.4 58-36.2 93.9c-2.1 37-2.1 147.9 0 184.9 1.7 35.9 9.9 67.7 36.2 93.9s58 34.4 93.9 36.2c37 2.1 147.9 2.1 184.9 0 35.9-1.7 67.7-9.9 93.9-36.2 26.2-26.2 34.4-58 36.2-93.9 2.1-37 2.1-147.8 0-184.8zM398.8 388c-7.8 19.6-22.9 34.7-42.6 42.6-29.5 11.7-99.5 9-132.1 9s-102.7 2.6-132.1-9c-19.6-7.8-34.7-22.9-42.6-42.6-11.7-29.5-9-99.5-9-132.1s-2.6-102.7 9-132.1c7.8-19.6 22.9-34.7 42.6-42.6 29.5-11.7 99.5-9 132.1-9s102.7-2.6 132.1 9c19.6 7.8 34.7 22.9 42.6 42.6 11.7 29.5 9 99.5 9 132.1s2.7 102.7-9 132.1z',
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
                        <svg viewBox={ brand.box } width="12" height="12" aria-hidden="true"><path fill="#fff" d={ brand.path } /></svg>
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
                                    <svg viewBox={ brand.box } width="11" height="11"><path fill="#fff" d={ brand.path } /></svg>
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
