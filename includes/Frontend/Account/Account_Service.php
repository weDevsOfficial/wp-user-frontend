<?php
/**
 * The account page's data and actions, scoped to the current user
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Account;

use WeDevs\Wpuf\Data\Country_State;
use WeDevs\Wpuf\Platform\Stores\Stores;
use WP_Error;
use WP_Post;
use stdClass;

/**
 * What `templates/account.php` and `dashboard/*.php` compute inline, as
 * methods the REST controller and the classic AJAX actions share. Every
 * method works on `get_current_user_id()`; no user id is accepted from the
 * caller. The section rules (`show_subscriptions`, `show_billing_address`,
 * `enable_payment`, the `wpuf_account_sections` filter, the default tab) are
 * the ones `account.php:62-80` applies, so the React rail and the classic
 * sidebar always list the same sections.
 *
 * @since WPUF_SINCE
 */
class Account_Service {

    /**
     * Sections WPUF renders natively in React; every other slug is served as
     * server HTML through `section_html()`.
     *
     * @since WPUF_SINCE
     */
    const NATIVE = [ 'dashboard', 'edit-profile', 'change-password' ];

    /**
     * Lucide icon per core section (the PHP switch of `account.php:87-113`).
     *
     * @since WPUF_SINCE
     */
    const ICONS = [
        'dashboard'       => 'house',
        'subscription'    => 'badge-dollar-sign',
        'edit-profile'    => 'user-round',
        'change-password' => 'shield-check',
        'billing-address' => 'map-pin',
        'submit-post'     => 'square-pen',
        'invoices'        => 'receipt',
        'message'         => 'message-circle',
    ];

    /**
     * The sections of the account page, in order, with the rules of `account.php`.
     *
     * @since WPUF_SINCE
     *
     * @return array[] slug, label, icon, kind ('native' | 'html' | 'posts' | 'subscription'), url, active (default tab)
     */
    public function sections() {
        $default_tab = $this->saved_default_tab();
        $payments    = wpuf_is_checkbox_or_toggle_on( Stores::settings()->get( 'wpuf_payment', 'enable_payment', 'on' ) );
        $cpts        = $this->allowed_post_types();
        $out         = [];

        foreach ( wpuf_get_account_sections() as $section => $label ) {
            if ( is_array( $label ) ) {
                $section = $label['slug'];
                $label   = $label['label'];
            }

            if ( 'subscription' === $section && ( 'off' === Stores::settings()->get( 'wpuf_my_account', 'show_subscriptions', 'on' ) || ! $payments ) ) {
                continue;
            }

            if ( 'billing-address' === $section && ( 'off' === Stores::settings()->get( 'wpuf_my_account', 'show_billing_address', 'on' ) || ! $payments ) ) {
                continue;
            }

            $is_posts = in_array( $section, $cpts, true );

            $out[] = [
                'slug'      => (string) $section,
                'label'     => (string) $label,
                'icon'      => isset( self::ICONS[ $section ] ) ? self::ICONS[ $section ] : ( $is_posts ? 'files' : 'file-text' ),
                'kind'      => $this->kind( $section, $is_posts ),
                'post_type' => $is_posts ? $section : '',
                'url'       => add_query_arg( [ 'section' => $section ], $this->page_url() ),
                'active'    => $section === $default_tab,
            ];
        }

        // The saved tab may be empty or a section that is hidden now: the first one opens.
        if ( $out && ! in_array( true, wp_list_pluck( $out, 'active' ), true ) ) {
            $out[0]['active'] = true;
        }

        return $out;
    }

    /**
     * The section the account opens on: the saved "active tab" when it is one
     * of the sections, else the first section.
     *
     * @since WPUF_SINCE
     *
     * @return string Section slug
     */
    public function default_tab() {
        foreach ( $this->sections() as $section ) {
            if ( $section['active'] ) {
                return $section['slug'];
            }
        }

        return 'dashboard';
    }

    /**
     * The saved "active tab" setting.
     *
     * @return string
     */
    private function saved_default_tab() {
        return (string) Stores::settings()->get( 'wpuf_my_account', 'account_page_active_tab', 'dashboard' );
    }

    /**
     * How a section is served: native React or the PHP output of its hook.
     * Posts sections fall back to HTML when a third party hooks the posts
     * table, so its columns still print.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug     Section slug
     * @param bool   $is_posts Whether the slug is an enabled post type
     *
     * @return string
     */
    private function kind( $slug, $is_posts ) {
        if ( $is_posts ) {
            $hooked = has_action( 'wpuf_account_posts_top' ) || has_action( 'wpuf_account_posts_head_col' ) || has_action( 'wpuf_account_posts_row_col' ) || has_action( 'wpuf_account_posts_nopost' );

            return $hooked ? 'html' : 'posts';
        }

        if ( 'edit-profile' === $slug && has_filter( 'wpuf_account_edit_profile_content' ) ) {
            return 'html';
        }

        // A native section another plugin adds output to is served as its PHP
        // output, so that output still shows.
        if ( in_array( $slug, self::NATIVE, true ) && $this->hooked_by_others( 'wpuf_account_content_' . $slug ) ) {
            return 'html';
        }

        // The Subscription section is the plans app's card unless the classic one is kept
        // (a theme override of dashboard/subscription.php, a filter on the classic markup).
        if ( 'subscription' === $slug ) {
            $renderer = wpuf()->platform()->has( \WeDevs\Wpuf\Frontend\Renderer::class ) ? wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Renderer::class ) : null;

            return $renderer && $renderer->mounts( 'plan_info' ) && ! has_filter( 'wpuf_sub_info' ) ? 'subscription' : 'html';
        }

        return in_array( $slug, self::NATIVE, true ) ? 'native' : 'html';
    }

    /**
     * The dashboard's quick links, as the classic dashboard builds them: the
     * account sections after `wpuf_my_account_tab_links` (Pro hides Edit
     * Profile there), without the dashboard itself and without Subscription
     * when the tab is off.
     *
     * @since WPUF_SINCE
     *
     * @return array[] slug, label, url
     */
    public function quick_links() {
        $tabs = apply_filters( 'wpuf_my_account_tab_links', wpuf_get_account_sections() );
        $out  = [];

        if ( 'off' === Stores::settings()->get( 'wpuf_my_account', 'show_subscriptions', 'on' ) ) {
            unset( $tabs['subscription'] );
        }

        foreach ( (array) $tabs as $section => $label ) {
            // The classic list also takes [ slug, label ] items.
            if ( is_array( $label ) ) {
                $section = isset( $label['slug'] ) ? $label['slug'] : '';
                $label   = isset( $label['label'] ) ? $label['label'] : '';
            }

            if ( '' === (string) $section || 'dashboard' === $section ) {
                continue;
            }

            $out[] = [
                'slug'  => (string) $section,
                'label' => wp_strip_all_tags( (string) $label ),
                'url'   => add_query_arg( [ 'section' => $section ], $this->page_url() ),
            ];
        }

        return $out;
    }

    /**
     * Whether a hook has callbacks other than the plugin's own section
     * renderers (Frontend_Account).
     *
     * @since WPUF_SINCE
     *
     * @param string $hook Hook name
     *
     * @return bool
     */
    private function hooked_by_others( $hook ) {
        global $wp_filter;

        if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
            return false;
        }

        foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $function = $callback['function'];

                if ( ! ( is_array( $function ) && is_object( $function[0] ) && $function[0] instanceof \WeDevs\Wpuf\Frontend\Frontend_Account ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Post types with a section on the page (`cp_on_acc_page`).
     *
     * @since WPUF_SINCE
     *
     * @return string[]
     */
    public function allowed_post_types() {
        $types = Stores::settings()->get( 'wpuf_my_account', 'cp_on_acc_page', [ 'post' ] );

        return array_values( array_filter( array_map( 'strval', is_array( $types ) ? $types : [ $types ] ) ) );
    }

    /**
     * The account page URL (the current page when the shortcode renders).
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function page_url() {
        // The page the account is shown on (the shortcode or a page builder
        // widget), as the classic template linked its sections.
        $rest = defined( 'REST_REQUEST' ) && REST_REQUEST;

        if ( ! $rest && ! wp_doing_ajax() && ! is_admin() && is_singular() ) {
            $current = get_permalink( get_queried_object_id() );

            if ( $current ) {
                return $current;
            }
        }

        $page_id = (int) Stores::settings()->get( 'wpuf_my_account', 'account_page', 0 );
        $url     = $page_id ? get_permalink( $page_id ) : get_permalink();

        return $url ? $url : home_url( '/' );
    }

    /**
     * Whether the current user may change the profile and cover photo from the
     * account header: a Pro feature (the profile and cover photo fields).
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public function photos_editable() {
        /**
         * Filters whether the account header offers to change the profile and cover photo.
         *
         * @since WPUF_SINCE
         *
         * @param bool $editable Pro is active
         */
        return (bool) apply_filters( 'wpuf_account_photos_editable', wpuf_is_pro_active() && is_user_logged_in() );
    }

    /**
     * The current user as the profile header and overview show them.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function profile() {
        $user   = wp_get_current_user();
        $avatar = wpuf_get_user_avatar_data( $user, 96 );
        // The cover photo field (Pro) saves an attachment id here; no cover falls back to the theme band.
        $cover_id  = Stores::users()->cover_id( $user->ID );
        $photo_id  = Stores::users()->profile_photo_id( $user->ID );
        $cover_url = $cover_id ? wp_get_attachment_image_url( $cover_id, 'full' ) : '';
        $roles  = wp_roles()->get_names();
        $role   = ! empty( $user->roles ) ? $user->roles[0] : '';

        $profile = [
            'id'           => (int) $user->ID,
            'username'     => (string) $user->user_login,
            'display_name' => (string) $user->display_name,
            'first_name'   => (string) $user->first_name,
            'last_name'    => (string) $user->last_name,
            'email'        => (string) $user->user_email,
            'website'      => (string) $user->user_url,
            'bio'          => (string) $user->description,
            'role'         => $role,
            'role_label'   => isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : ucfirst( $role ),
            'registered'   => (string) $user->user_registered,
            // The site's date format and timezone, as the dashboard shows it (Dashboard_Overview).
            'member_since' => $user->user_registered ? date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ) : '',
            'avatar'       => [
                'url'      => $avatar['url'] ? (string) $avatar['url'] : '',
                'initials' => (string) $avatar['initials'],
                // A photo the user uploaded that still exists (Gravatar and initials are not
                // removable). Display fallback as the User Directory: photo, real Gravatar, initials.
                'custom'   => $photo_id > 0 && (bool) wp_get_attachment_url( $photo_id ),
            ],
            // Changing the photos is a Pro feature (the profile / cover photo fields).
            'photos_editable' => $this->photos_editable(),
            'cover'        => [
                'url' => $cover_url ? (string) $cover_url : '',
            ],
            // The social profile fields (Pro's User Directory fields), as links.
            'social'       => $this->social_links( $user->ID ),
            'edit_url'     => add_query_arg( [ 'section' => 'edit-profile' ], $this->page_url() ),
            // wp_logout_url() escapes & as &amp; for markup; in JSON the browser would read `amp;_wpnonce` and log nobody out.
            'logout_url'   => html_entity_decode( wp_logout_url( $this->page_url() ), ENT_QUOTES, 'UTF-8' ),
        ];

        /**
         * Filters the profile data the account page shows for the current user.
         *
         * @since WPUF_SINCE
         *
         * @param array    $profile Profile data
         * @param \WP_User $user    The user
         */
        return apply_filters( 'wpuf_account_profile', $profile, $user );
    }

    /**
     * The overview stats: posts per enabled type, the subscription when
     * payments are on, the billing address when shown. Pro adds its own
     * through the filter.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function stats() {
        $user_id = get_current_user_id();
        $stats   = [];

        foreach ( $this->allowed_post_types() as $type ) {
            $object = get_post_type_object( $type );

            if ( ! $object ) {
                continue;
            }

            $counts = $this->status_counts( $type, $user_id );

            $stats[] = [
                'id'      => 'posts_' . $type,
                'kind'    => 'posts',
                'label'   => (string) $object->labels->name,
                'value'   => array_sum( $counts ),
                'detail'  => $counts,
                'section' => $type,
            ];
        }

        if ( wpuf_is_checkbox_or_toggle_on( Stores::settings()->get( 'wpuf_payment', 'enable_payment', 'on' ) ) && 'off' !== Stores::settings()->get( 'wpuf_my_account', 'show_subscriptions', 'on' ) ) {
            $stats[] = $this->subscription_stat();
        }

        if ( wpuf_is_checkbox_or_toggle_on( Stores::settings()->get( 'wpuf_payment', 'enable_payment', 'on' ) ) && 'off' !== Stores::settings()->get( 'wpuf_my_account', 'show_billing_address', 'on' ) ) {
            $address = $this->readable_address( wpuf_get_user()->get_billing_address( true ) );

            $stats[] = [
                'id'      => 'billing',
                'kind'    => 'billing',
                'label'   => __( 'Billing Address', 'wp-user-frontend' ),
                'value'   => is_array( $address ) ? array_values( array_filter( array_map( 'strval', $address ) ) ) : [],
                // The same address by field (add_line_1, add_line_2, city, state, zip_code, country), for the address card.
                'detail'  => is_array( $address ) ? array_map( 'strval', $address ) : [],
                'section' => 'billing-address',
            ];
        }

        /**
         * Filters the stats the account overview shows for the current user.
         *
         * @since WPUF_SINCE
         *
         * @param array $stats   Stats (id, kind, label, value, detail, section)
         * @param int   $user_id The user
         */
        return array_values( (array) apply_filters( 'wpuf_account_stats', $stats, $user_id ) );
    }

    /**
     * The billing address with the country and state names instead of their codes.
     *
     * @since WPUF_SINCE
     *
     * @param mixed $address Stored `wpuf_address_fields`
     *
     * @return mixed
     */
    private function readable_address( $address ) {
        if ( ! is_array( $address ) ) {
            return $address;
        }

        $places  = new Country_State();
        $country = isset( $address['country'] ) ? (string) $address['country'] : '';

        if ( ! empty( $address['state'] ) ) {
            $states           = $places->getStates( $country );
            $address['state'] = isset( $states[ $address['state'] ] ) ? $states[ $address['state'] ] : $address['state'];
        }

        if ( '' !== $country ) {
            $countries          = $places->countries();
            $address['country'] = isset( $countries[ $country ] ) ? $countries[ $country ] : $country;
        }

        return $address;
    }

    /**
     * The user's social profile links: the `wpuf_social_*` fields hold a user
     * name or a full URL (the User Directory builds the URL the same way).
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     *
     * @return array[] network, label, url
     */
    private function social_links( $user_id ) {
        $networks = [
            'facebook'  => [ 'Facebook', 'https://facebook.com/' ],
            'twitter'   => [ 'X', 'https://x.com/' ],
            'instagram' => [ 'Instagram', 'https://instagram.com/' ],
            'dribbble'  => [ 'Dribbble', 'https://dribbble.com/' ],
            'linkedin'  => [ 'LinkedIn', 'https://linkedin.com/in/' ],
        ];
        $links    = [];

        foreach ( $networks as $network => $info ) {
            $value = trim( (string) get_user_meta( $user_id, 'wpuf_social_' . $network, true ) );

            if ( '' === $value ) {
                continue;
            }

            if ( preg_match( '#^https?://#i', $value ) ) {
                $url = esc_url_raw( $value );
            } elseif ( preg_match( '/^@?[A-Za-z0-9._-]+$/', $value ) ) {
                $url = esc_url_raw( $info[1] . ltrim( $value, '@' ) );
            } else {
                continue;
            }

            if ( $url ) {
                $links[] = [
                    'network' => $network,
                    'label'   => $info[0],
                    'url'     => $url,
                ];
            }
        }

        return $links;
    }

    /**
     * The user's current pack as one stat (`dashboard/subscription.php` facts).
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    private function subscription_stat() {
        $stat = [
            'id'      => 'subscription',
            'kind'    => 'subscription',
            'label'   => __( 'Subscription', 'wp-user-frontend' ),
            'value'   => '',
            'detail'  => [],
            'section' => 'subscription',
        ];

        $wpuf_user = wpuf_get_user();
        $pack_id   = $wpuf_user->subscription()->current_pack_id();

        if ( ! $pack_id ) {
            $stat['value'] = __( 'No pack', 'wp-user-frontend' );

            return $stat;
        }

        $current = $wpuf_user->subscription()->current_pack();
        $pack    = wpuf()->subscription->get_subscription( $pack_id );

        $stat['value']  = $pack ? (string) $pack->post_title : __( 'Unknown pack', 'wp-user-frontend' );
        $stat['detail'] = [
            'status'  => ! is_wp_error( $current ) && isset( $current['status'] ) ? (string) $current['status'] : '',
            'expire'  => ! is_wp_error( $current ) && isset( $current['expire'] ) ? (string) $current['expire'] : '',
            // The date as the Subscription section prints it; `expire` stays the stored value.
            'expire_label' => ! is_wp_error( $current ) && ! empty( $current['expire'] ) ? ( 'unlimited' === $current['expire'] ? __( 'Unlimited', 'wp-user-frontend' ) : wpuf_get_date( wpuf_date2mysql( $current['expire'] ) ) ) : '',
            'posts'   => ! is_wp_error( $current ) && isset( $current['posts'] ) && is_array( $current['posts'] ) ? $current['posts'] : [],
            'pack_id' => (int) $pack_id,
        ];

        // The Subscription section's facts, so the Overview card says the same.
        $info = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Subscriptions\Subscription_Schema::class )->info( false );

        $stat['detail']['state']  = isset( $info['state'] ) ? (string) $info['state'] : '';
        $stat['detail']['price']  = isset( $info['price'] ) ? (string) $info['price'] : '';
        $stat['detail']['cycle']  = isset( $info['cycle'] ) ? (string) $info['cycle'] : '';
        $stat['detail']['dates']  = isset( $info['dates'] ) ? (array) $info['dates'] : [];
        $stat['detail']['limits'] = isset( $info['limits'] ) ? (array) $info['limits'] : [];

        return $stat;
    }

    /**
     * Status counts of the user's posts of one type (the statuses the posts table lists).
     *
     * @since WPUF_SINCE
     *
     * @param string $type    Post type
     * @param int    $user_id User id
     *
     * @return array status => count
     */
    private function status_counts( $type, $user_id ) {
        return Stores::submissions()->status_counts( $user_id, $type );
    }

    /**
     * One page of the user's posts of a type (the query of `dashboard/posts.php`).
     *
     * @since WPUF_SINCE
     *
     * @param string $type     Post type (must be an enabled section)
     * @param int    $page     Page number
     * @param int    $per_page Items per page (0 = the `per_page` setting)
     *
     * @return array|WP_Error items, total, pages, page, per_page, post_type (label), columns
     */
    public function posts( $type, $page = 1, $per_page = 0 ) {
        $type = sanitize_key( $type );

        if ( ! in_array( $type, $this->allowed_post_types(), true ) || ! post_type_exists( $type ) ) {
            return new WP_Error( 'wpuf_account_unknown_section', __( 'This section is not available.', 'wp-user-frontend' ), [ 'status' => 404 ] );
        }

        $per_page = $per_page > 0 ? min( 100, (int) $per_page ) : (int) Stores::settings()->get( 'wpuf_dashboard', 'per_page', 10 ); // The setting's default.
        $args     = [
            'author'         => get_current_user_id(),
            'post_status'    => [ 'draft', 'future', 'pending', 'publish', 'private' ],
            'post_type'      => $type,
            'posts_per_page' => max( 1, $per_page ),
            'paged'          => max( 1, (int) $page ),
        ];

        /** This filter is documented in templates/dashboard/posts.php */
        $query  = Stores::submissions()->author_page( apply_filters( 'wpuf_dashboard_query', $args ) );
        $object = get_post_type_object( $type );
        $items  = [];

        foreach ( $query['posts'] as $post ) {
            $items[] = $this->post_row( $post );
        }

        $payments = wpuf_is_checkbox_or_toggle_on( Stores::settings()->get( 'wpuf_payment', 'enable_payment', 'on' ) ) && 'off' !== Stores::settings()->get( 'wpuf_dashboard', 'show_payment_column', 'on' );

        return [
            'items'     => $items,
            'total'     => $query['total'],
            'pages'     => $query['pages'],
            'page'      => $args['paged'],
            'per_page'  => $args['posts_per_page'],
            'post_type' => [
                'name'     => $type,
                'label'    => (string) $object->labels->name,
                'singular' => (string) $object->labels->singular_name,
            ],
            'columns'   => [
                // The account page always shows the image with the title (owner 2026-12-08);
                // [wpuf_dashboard] keeps its own setting and attribute (Dashboard_Service).
                'thumbnail' => true,
                'payment'   => $payments,
            ],
        ];
    }

    /**
     * One row of the posts table (the account Posts section and the
     * `[wpuf_dashboard]` list share it).
     *
     * @since WPUF_SINCE
     *
     * @param WP_Post $post Post
     *
     * @return array
     */
    public function post_row( WP_Post $post ) {
        $status      = (string) $post->post_status;
        $viewable    = ! in_array( $status, [ 'draft', 'future', 'pending' ], true );
        $payment     = (string) Stores::submissions()->payment_status( $post->ID );
        // No "Pay Now" for a draft whose form charges nothing any more.
        $payment     = '' !== $payment && wpuf_is_free_draft( $post->ID ) ? '' : $payment;
        $edit_page   = (int) Stores::settings()->get( 'wpuf_frontend_posting', 'edit_page_id' );
        // Not wp_nonce_url(): it HTML-escapes the URL (&amp;), which is right in an attribute and wrong in JSON.
        // Same rules as the classic posts table: wpuf_is_post_editable() (the
        // enable_post_edit, pending / published edit and edit lock settings)
        // and the enable_post_del setting.
        $edit_url    = $edit_page && wpuf_is_post_editable( $post ) ? add_query_arg(
            [
                'pid'      => $post->ID,
                '_wpnonce' => wp_create_nonce( 'wpuf_edit' ),
            ],
            get_permalink( $edit_page )
        ) : '';
        $can_delete  = $this->deletion_allowed() && ( (int) $post->post_author === get_current_user_id() || current_user_can( 'delete_post', $post->ID ) );
        $pay_url     = '';
        $payment_url = get_permalink( Stores::settings()->get( 'wpuf_payment', 'payment_page' ) );

        if ( '' !== $payment && 'completed' !== $payment && $payment_url ) {
            $pay_url = add_query_arg(
                [
                    'action'  => 'wpuf_pay',
                    'type'    => 'post',
                    'post_id' => $post->ID,
                ],
                trailingslashit( $payment_url )
            );
        }

        $thumb = get_the_post_thumbnail_url( $post, Stores::settings()->get( 'wpuf_dashboard', 'ft_img_size', 'thumbnail' ) );

        // The classic table's "No Image" picture when a site changed it (`wpuf_no_image`);
        // otherwise the app's own empty tile.
        if ( ! $thumb && has_filter( 'wpuf_no_image' ) ) {
            $thumb = apply_filters( 'wpuf_no_image', WPUF_ASSET_URI . '/images/no-image.png' );
        }

        return [
            'id'             => (int) $post->ID,
            'title'          => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
            'status'         => $status,
            'status_label'   => $this->status_label( $status ),
            'date'           => (string) $post->post_date,
            'date_gmt'       => (string) $post->post_date_gmt,
            // In the site's date format, like "Member since" (#1948).
            'date_label'     => (string) get_the_date( '', $post ),
            'permalink'      => $viewable ? (string) get_permalink( $post ) : '',
            'preview_url'    => $viewable ? '' : (string) get_preview_post_link( $post ),
            'edit_url'       => $edit_url,
            'can_delete'     => $can_delete,
            'featured'       => in_array( (int) $post->ID, (array) Stores::settings()->wp_option( 'sticky_posts' ), true ),
            'thumbnail'      => $thumb ? (string) $thumb : '',
            'payment_status' => $payment,
            'pay_url'        => $pay_url,
            'comments'       => (int) $post->comment_count,
        ];
    }

    /**
     * Whether users may delete their posts from the account page (Settings >
     * Dashboard > "Users can delete post?", as the classic posts table).
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    private function deletion_allowed() {
        return wpuf_is_checkbox_or_toggle_on( Stores::settings()->get( 'wpuf_dashboard', 'enable_post_del', 'yes' ) );
    }

    /**
     * The status label `wpuf_show_post_status()` prints, after its
     * `wpuf_show_post_status` filter (as text: the app draws the pill).
     *
     * @since WPUF_SINCE
     *
     * @param string $status Post status
     *
     * @return string
     */
    private function status_label( $status ) {
        if ( ! in_array( $status, [ 'publish', 'draft', 'pending', 'future', 'private' ], true ) ) {
            return $status;
        }

        ob_start();
        wpuf_show_post_status( $status );

        $label = trim( wp_strip_all_tags( (string) ob_get_clean() ) );

        // The rows say "Draft" like the Drafts tab and "Published" like the admin screens; the classic
        // "Offline" and "Live" stay in the classic list, a filtered label stays as filtered.
        $renamed = [
            'draft'   => [ __( 'Offline', 'wp-user-frontend' ), __( 'Draft', 'wp-user-frontend' ) ],
            'publish' => [ __( 'Live', 'wp-user-frontend' ), __( 'Published', 'wp-user-frontend' ) ],
        ];

        return isset( $renamed[ $status ] ) && $renamed[ $status ][0] === $label ? $renamed[ $status ][1] : $label;
    }

    /**
     * Trash one of the user's posts (the `?action=del` rule of `dashboard/posts.php`).
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return true|WP_Error
     */
    public function delete_post( $post_id ) {
        $post = get_post( absint( $post_id ) );

        if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $this->allowed_post_types(), true ) ) {
            return new WP_Error( 'wpuf_account_post_not_found', __( 'Post not found.', 'wp-user-frontend' ), [ 'status' => 404 ] );
        }

        if ( ! $this->deletion_allowed() ) {
            return new WP_Error( 'wpuf_account_delete_disabled', __( 'Deleting posts is turned off.', 'wp-user-frontend' ), [ 'status' => 403 ] );
        }

        $is_author = (int) $post->post_author === get_current_user_id();

        if ( ! $is_author && ! current_user_can( 'delete_post', $post->ID ) ) {
            return new WP_Error( 'wpuf_account_forbidden', __( 'You are not the post author. Cheating huh!', 'wp-user-frontend' ), [ 'status' => 403 ] );
        }

        if ( ! wp_trash_post( $post->ID ) ) {
            return new WP_Error( 'wpuf_account_delete_failed', __( 'The post could not be deleted.', 'wp-user-frontend' ), [ 'status' => 500 ] );
        }

        return true;
    }

    /**
     * The PHP output of one section (`do_action( "wpuf_account_content_{$slug}" )`,
     * with the arguments `account.php:144` passes), for the sections React
     * does not render itself and for every third-party slug.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug    Section slug
     * @param int    $pagenum Page number the section's template may read
     *
     * @return string|WP_Error
     */
    public function section_html( $slug, $pagenum = 1 ) {
        $slug     = sanitize_text_field( $slug );
        $sections = wpuf_get_account_sections();
        $known    = [];

        foreach ( $sections as $section => $label ) {
            $known[] = is_array( $label ) ? $label['slug'] : $section;
        }

        if ( ! in_array( $slug, $known, true ) ) {
            return new WP_Error( 'wpuf_account_unknown_section', __( 'This section is not available.', 'wp-user-frontend' ), [ 'status' => 404 ] );
        }

        // The dashboard templates read the request the way the page would carry it,
        // and build their links (pagination: add_query_arg()) from the page URL,
        // not from the REST route this may run under.
        $get             = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $uri             = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $pagenum         = max( 1, (int) $pagenum );
        $_GET['section'] = $slug;
        $_GET['pagenum'] = $pagenum;

        $page_path = wp_parse_url( $this->page_url(), PHP_URL_PATH );

        $_SERVER['REQUEST_URI'] = add_query_arg(
            [
                'section' => $slug,
                'pagenum' => $pagenum,
            ],
            $page_path ? $page_path : '/'
        );

        ob_start();

        try {
            /** This action is documented in templates/account.php */
            do_action( 'wpuf_account_content_' . $slug, $sections, $slug );
        } finally {
            $html = ob_get_clean();
            $_GET = $get;

            if ( null === $uri ) {
                unset( $_SERVER['REQUEST_URI'] );
            } else {
                $_SERVER['REQUEST_URI'] = $uri;
            }
        }

        return (string) $html;
    }

    /**
     * The scripts and sheets a section enqueued while it rendered (the
     * handles not in the queues given), with their dependencies, so the
     * account app can load what the page lacks before it shows the section
     * without a page load. Per script: src, localized data, inline before /
     * after parts and translations; per sheet: src and inline after part.
     *
     * @since WPUF_SINCE
     *
     * @param array $scripts Script queue before the section rendered
     * @param array $styles  Style queue before the section rendered
     *
     * @return array{scripts: array, styles: array}
     */
    public function assets_since( array $scripts, array $styles ) {
        return [
            'scripts' => $this->dependency_assets( wp_scripts(), array_diff( wp_scripts()->queue, $scripts ), true ),
            'styles'  => $this->dependency_assets( wp_styles(), array_diff( wp_styles()->queue, $styles ), false ),
        ];
    }

    /**
     * Resolve handles with their dependencies in load order and describe each.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Dependencies $registry wp_scripts() or wp_styles()
     * @param array            $handles  Newly enqueued handles
     * @param bool             $script   Scripts (true) or sheets (false)
     *
     * @return array
     */
    protected function dependency_assets( $registry, array $handles, $script ) {
        if ( empty( $handles ) ) {
            return [];
        }

        // A copy resolves the order without touching what the request has printed.
        $resolver        = clone $registry;
        $resolver->to_do = [];
        $resolver->done  = [];
        $resolver->all_deps( array_values( $handles ) );

        $out = [];

        foreach ( $resolver->to_do as $handle ) {
            $item = isset( $registry->registered[ $handle ] ) ? $registry->registered[ $handle ] : null;

            if ( ! $item ) {
                continue;
            }

            $src = '';

            if ( $item->src ) {
                $src = $item->src;

                if ( ! preg_match( '|^(https?:)?//|', $src ) && ! ( $registry->content_url && 0 === strpos( $src, $registry->content_url ) ) ) {
                    $src = $registry->base_url . $src;
                }

                $ver = null === $item->ver ? '' : ( $item->ver ? $item->ver : $registry->default_version );

                if ( '' !== $ver ) {
                    $src = add_query_arg( 'ver', $ver, $src );
                }
            }

            $after = $registry->get_data( $handle, 'after' );
            $asset = [
                'handle' => $handle,
                'src'    => $src ? esc_url_raw( $src ) : '',
                'after'  => is_array( $after ) ? implode( "\n", array_filter( $after, 'is_string' ) ) : '',
            ];

            if ( $script ) {
                $before        = $registry->get_data( $handle, 'before' );
                $data          = $registry->get_data( $handle, 'data' );
                $translations  = method_exists( $registry, 'print_translations' ) ? $registry->print_translations( $handle, false ) : '';
                $asset['data'] = is_string( $data ) ? $data : '';

                $asset['before']       = is_array( $before ) ? implode( "\n", array_filter( $before, 'is_string' ) ) : '';
                $asset['translations'] = is_string( $translations ) ? $translations : '';
            }

            $out[] = $asset;
        }

        return $out;
    }

    /**
     * Free Edit profile (the body of the old `Frontend_Account::update_profile()`).
     *
     * @since WPUF_SINCE
     *
     * @param array $input first_name, last_name, email, current_password, pass1, pass2 (unslashed)
     *
     * @return true|WP_Error
     */
    public function update_profile( array $input ) {
        // The admin-side hooks the classic admin-ajax profile update has.
        wpuf()->boot_submission_hooks();

        $current_user     = wp_get_current_user();
        $first_name       = ! empty( $input['first_name'] ) ? sanitize_text_field( $input['first_name'] ) : '';
        $last_name        = ! empty( $input['last_name'] ) ? sanitize_text_field( $input['last_name'] ) : '';
        $email            = ! empty( $input['email'] ) ? sanitize_text_field( $input['email'] ) : '';
        $current_password = ! empty( $input['current_password'] ) ? sanitize_text_field( $input['current_password'] ) : '';
        $pass1            = ! empty( $input['pass1'] ) ? sanitize_text_field( $input['pass1'] ) : '';
        $pass2            = ! empty( $input['pass2'] ) ? sanitize_text_field( $input['pass2'] ) : '';

        if ( ! $current_user->ID ) {
            return new WP_Error( 'wpuf_account_login', __( 'You must be logged in.', 'wp-user-frontend' ), [ 'status' => 401 ] );
        }

        if ( empty( $first_name ) ) {
            return $this->invalid( 'first_name', __( 'First Name is a required field.', 'wp-user-frontend' ) );
        }

        if ( empty( $last_name ) ) {
            return $this->invalid( 'last_name', __( 'Last Name is a required field.', 'wp-user-frontend' ) );
        }

        if ( empty( $email ) ) {
            return $this->invalid( 'email', __( 'Email is a required field.', 'wp-user-frontend' ) );
        }

        $user             = new stdClass();
        $user->ID         = $current_user->ID;
        $user->first_name = $first_name;
        $user->last_name  = $last_name;

        $email = sanitize_email( $email );

        if ( ! is_email( $email ) ) {
            return $this->invalid( 'email', __( 'Please provide a valid email address.', 'wp-user-frontend' ) );
        }

        if ( email_exists( $email ) && $email !== $current_user->user_email ) {
            return $this->invalid( 'email', __( 'This email address is already registered.', 'wp-user-frontend' ) );
        }

        $user->user_email = $email;

        // A new email takes over password resets: it needs the current password,
        // so a stolen session alone cannot move the account to another address.
        $email_changed = strtolower( $email ) !== strtolower( $current_user->user_email );

        if ( $email_changed && ( empty( $current_password ) || ! wp_check_password( $current_password, $current_user->user_pass, $current_user->ID ) ) ) {
            return $this->invalid( 'current_password', __( 'Enter your current password to change your email address.', 'wp-user-frontend' ) );
        }

        if ( ! $email_changed && ! empty( $current_password ) && empty( $pass1 ) && empty( $pass2 ) ) {
            return $this->invalid( 'pass1', __( 'Please fill out all password fields.', 'wp-user-frontend' ) );
        }

        if ( ! empty( $pass1 ) && empty( $current_password ) ) {
            return $this->invalid( 'current_password', __( 'Please enter your current password.', 'wp-user-frontend' ) );
        }

        if ( ! empty( $pass1 ) && empty( $pass2 ) ) {
            return $this->invalid( 'pass2', __( 'Please re-enter your password.', 'wp-user-frontend' ) );
        }

        if ( ( ! empty( $pass1 ) || ! empty( $pass2 ) ) && $pass1 !== $pass2 ) {
            return $this->invalid( 'pass2', __( 'New passwords do not match.', 'wp-user-frontend' ) );
        }

        if ( ! empty( $pass1 ) && ! wp_check_password( $current_password, $current_user->user_pass, $current_user->ID ) ) {
            return $this->invalid( 'current_password', __( 'Your current password is incorrect.', 'wp-user-frontend' ) );
        }

        if ( $pass1 ) {
            $user->user_pass = $pass1;
        }

        $result = wp_update_user( $user );

        if ( is_wp_error( $result ) ) {
            return $this->invalid( 'current_password', __( 'Your current password is incorrect.', 'wp-user-frontend' ) );
        }

        return true;
    }

    /**
     * Change password (the body of the old `Frontend_Account::change_password()`).
     *
     * @since WPUF_SINCE
     *
     * @param array $input current_password, pass1, pass2 (unslashed)
     *
     * @return true|WP_Error
     */
    public function change_password( array $input ) {
        // A password is text: a list (pass1[]=...) would be cast to the word "Array".
        $current_user     = wp_get_current_user();
        $current_password = ! empty( $input['current_password'] ) && is_string( $input['current_password'] ) ? $input['current_password'] : '';
        $pass1            = ! empty( $input['pass1'] ) && is_string( $input['pass1'] ) ? $input['pass1'] : '';
        $pass2            = ! empty( $input['pass2'] ) && is_string( $input['pass2'] ) ? $input['pass2'] : '';

        if ( ! $current_user->ID ) {
            return new WP_Error( 'wpuf_account_login', __( 'You must be logged in.', 'wp-user-frontend' ), [ 'status' => 401 ] );
        }

        if ( empty( $current_password ) ) {
            return $this->invalid( 'current_password', __( 'Please enter your current password.', 'wp-user-frontend' ) );
        }

        if ( empty( $pass1 ) ) {
            return $this->invalid( 'pass1', __( 'Please enter a new password.', 'wp-user-frontend' ) );
        }

        if ( empty( $pass2 ) ) {
            return $this->invalid( 'pass2', __( 'Please confirm your new password.', 'wp-user-frontend' ) );
        }

        if ( $pass1 !== $pass2 ) {
            return $this->invalid( 'pass2', __( 'New passwords do not match.', 'wp-user-frontend' ) );
        }

        if ( ! wp_check_password( $current_password, $current_user->user_pass, $current_user->ID ) ) {
            return $this->invalid( 'current_password', __( 'Your current password is incorrect.', 'wp-user-frontend' ) );
        }

        $result = wp_update_user(
            [
                'ID'        => $current_user->ID,
                'user_pass' => $pass1,
            ]
        );

        if ( is_wp_error( $result ) ) {
            return new WP_Error( 'wpuf_account_password_failed', __( 'Could not update password. Please try again.', 'wp-user-frontend' ), [ 'status' => 500 ] );
        }

        return true;
    }

    /**
     * A validation error that names the field.
     *
     * @since WPUF_SINCE
     *
     * @param string $field   Field name
     * @param string $message Message
     *
     * @return WP_Error
     */
    private function invalid( $field, $message ) {
        return new WP_Error(
            'wpuf_account_invalid',
            $message,
            [
                'status' => 422,
                'field'  => $field,
            ]
        );
    }
}
