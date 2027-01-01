<?php
/**
 * Directory members (frontend)
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\UserDirectory;

use WeDevs\Wpuf\Icon_Sets;
use WeDevs\Wpuf\Platform\Stores\MemberContentStore;
use WeDevs\Wpuf\Platform\Stores\Stores;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WP_User;

/**
 * What a published directory shows visitors: its members (search, sort,
 * paging), one member's profile and the profile tabs. Only users the
 * directory lists (roles, exclusions) can be viewed; email and phone follow
 * develop's `wpuf_ud_show_contact_info`; visitors never search or sort by
 * email or username unless the directory itself is set to that order.
 * Pro adds its layouts' fields through the `wpuf_ud_member_row` and
 * `wpuf_ud_member_profile` filters.
 *
 * @since WPUF_SINCE
 */
class MemberService {

    /**
     * Pro's card layouts that show the About fields ticked for the list (src/frontend/user-directory/layouts.js, `tile`).
     */
    const FIELD_LAYOUTS = [ 'layout-11', 'layout-12', 'layout-13', 'layout-14', 'layout-15', 'layout-16', 'layout-17', 'layout-18' ];

    /**
     * The card and profile layouts (Pro) whose photo fills a large area, and the pixels to load for it.
     */
    const PHOTO_LAYOUTS  = [ 'layout-13', 'layout-15', 'layout-16' ];
    const PHOTO_PROFILES = [ 'layout-5', 'layout-8' ];
    const PHOTO_SIZE     = 480;


    /**
     * Posts and comments per profile tab page (develop).
     *
     * @since WPUF_SINCE
     */
    const TAB_PER_PAGE = 10;

    /**
     * Order values a visitor may pick => WP_User_Query `orderby`.
     *
     * @since WPUF_SINCE
     */
    const ORDERBY = [
        'id'           => 'ID',
        'display_name' => 'display_name',
        'registered'   => 'registered',
        'user_login'   => 'login',
        'user_email'   => 'email',
    ];

    /**
     * @var DirectoryService
     */
    private $directories;

    /**
     * @var UserDirectoryStore
     */
    private $store;

    /**
     * @var UserStore
     */
    private $users;

    /**
     * @var MemberContentStore
     */
    private $content;

    /**
     * Members of the page being built whose Gravatar was never checked.
     *
     * @var int[]
     */
    private $unchecked = [];

    /**
     * Published post counts of the members being built (table `posts` column).
     *
     * @var array
     */
    private $posts = [];

    /**
     * Gravatar checks of the members being built (UserStore::gravatar_states()).
     *
     * @var array
     */
    private $gravatars = [];

    /**
     * Settings per directory id, for this request.
     *
     * @var array
     */
    private $settings = [];

    /**
     * Constructor
     *
     * @since WPUF_SINCE
     *
     * @param DirectoryService   $directories Directory schema and defaults
     * @param UserDirectoryStore $store       Directories
     * @param UserStore          $users       Users
     * @param MemberContentStore $content     Posts, comments, files
     */
    public function __construct( DirectoryService $directories, UserDirectoryStore $store, UserStore $users, MemberContentStore $content ) {
        $this->directories = $directories;
        $this->store       = $store;
        $this->users       = $users;
        $this->content     = $content;
    }

    /**
     * Settings of a published directory (defaults filled), null otherwise or
     * while no User Directory module is on (as develop, whose routes then do not exist).
     *
     * @since WPUF_SINCE
     *
     * @param int $id Directory id
     *
     * @return array|null
     */
    public function settings( $id ) {
        $id = (int) $id;

        if ( ! array_key_exists( $id, $this->settings ) ) {
            // The model alone: DirectoryService::get() also scans posts for the admin's "Used on" list.
            $model                 = $id && $this->directories->available() ? $this->store->find( $id ) : null;
            $this->settings[ $id ] = $model && 'publish' === $model->get_status() ? $this->directories->free_avatar_size( array_merge( $this->directories->defaults(), $model->get_settings() ) ) : null;

            // Free has develop's one layout pair: a directory saved with Pro's layouts falls back to it.
            if ( $this->settings[ $id ] && ! $this->directories->is_pro() ) {
                $this->settings[ $id ]['directory_layout'] = 'layout-3';
                $this->settings[ $id ]['profile_layout']   = 'layout-2';
            }
        }

        return $this->settings[ $id ];
    }

    /**
     * The settings for the visitor's Grid / List choice (Pro's view switch,
     * the `view` query key): "list" shows a grid directory as the table.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Directory settings
     * @param array $query    Visitor's query
     *
     * @return array
     */
    public function for_view( array $settings, array $query ) {
        if ( 'list' === ( $query['view'] ?? '' ) ) {
            $settings['directory_layout'] = 'layout-1';
        }

        return $settings;
    }

    /**
     * The first published directory (free's `[wpuf_user_listing]` with no id).
     *
     * @since WPUF_SINCE
     *
     * @return int
     */
    public function first_id() {
        $first = $this->store->query(
            [
                'status'   => 'publish',
                'per_page' => 1,
                'order'    => 'ASC',
            ]
        );

        return $first ? (int) reset( $first ) : 0;
    }

    /**
     * How a visitor may browse the directory: search, the order choices,
     * the stored order, paging.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return array
     */
    public function browse( array $settings ) {
        $stored  = $this->stored_orderby( $settings );
        $options = $this->directories->options();
        $choices = [];

        foreach ( $options['sort'] as $option ) {
            $allowed = isset( self::ORDERBY[ $option['value'] ] ) && ! in_array( $option['value'], [ 'user_login', 'user_email' ], true );

            if ( ( $allowed && empty( $option['pro'] ) ) || $option['value'] === $stored ) {
                $choices[] = [
                    'value' => $option['value'],
                    'label' => $option['label'],
                ];
            }
        }

        // Pro: the About meta fields sort too (develop's sort field offered them).
        foreach ( $this->sort_meta( $settings ) as $key => $label ) {
            $choices[] = [
                'value' => $key,
                'label' => $label,
            ];
        }

        return [
            'search'      => $this->has_search( $settings ),
            'placeholder' => ! empty( $settings['search_placeholder'] ) ? (string) $settings['search_placeholder'] : __( 'Search users...', 'wp-user-frontend' ),
            'sort'        => $choices,
            'orderby'     => $stored,
            'order'       => 'ASC' === strtoupper( (string) ( $settings['order'] ?? 'DESC' ) ) ? 'asc' : 'desc',
            'perPage'     => $this->per_page( $settings ),
            'searchBy'    => $this->search_fields( $settings ),
        ];
    }

    /**
     * Whether visitors may search the directory (never saved: yes). Without the
     * search box a search in the URL or a request is not used either.
     *
     * @param array $settings Settings
     *
     * @return bool
     */
    private function has_search( array $settings ) {
        return ! isset( $settings['enable_search'] ) || in_array( $settings['enable_search'], [ true, 1, '1', 'yes', 'on', 'true' ], true );
    }

    /**
     * What a visitor may search in (Pro's "Search By"): name, username, first
     * and last name, and the About meta fields marked "search by". Free: none
     * (the search covers name and username). Never the email.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return array[] { value, label }
     */
    public function search_fields( array $settings ) {
        if ( ! $this->directories->is_pro() ) {
            return [];
        }

        $fields = [
            [
                'value' => 'display_name',
                'label' => __( 'Name', 'wp-user-frontend' ),
            ],
            [
                'value' => 'user_login',
                'label' => __( 'Username', 'wp-user-frontend' ),
            ],
            [
                'value' => 'first_name',
                'label' => __( 'First Name', 'wp-user-frontend' ),
            ],
            [
                'value' => 'last_name',
                'label' => __( 'Last Name', 'wp-user-frontend' ),
            ],
        ];

        if ( ! self::shows_login( $settings ) ) {
            unset( $fields[1] );
            $fields = array_values( $fields );
        }

        foreach ( (array) ( $settings['about_tabs_content'] ?? [] ) as $item ) {
            if ( is_array( $item ) && in_array( $item['type'] ?? '', [ 'meta_field', 'meta' ], true ) && ! empty( $item['search_by_meta'] ) && ! empty( $item['meta_key'] ) && 'user_email' !== $item['meta_key'] && ! self::is_secret_key( $item['meta_key'] ) ) {
                // A field this visitor may not see is no search choice either: the match count would tell its values (wpuf-pro#2029).
                if ( ! self::viewer_may_see( $item ) ) {
                    continue;
                }

                $fields[] = [
                    'value' => sanitize_key( $item['meta_key'] ),
                    'label' => ! empty( $item['label'] ) ? (string) $item['label'] : sanitize_key( $item['meta_key'] ),
                ];
            }
        }

        return $fields;
    }

    /**
     * One page of members.
     *
     * @since WPUF_SINCE
     *
     * @param int   $id       Directory id
     * @param array $settings Settings
     * @param array $query    `search`, `search_by`, `orderby`, `order`, `page`
     *
     * @return array { items, total, pages, page }
     */
    public function members( $id, array $settings, array $query ) {
        $settings = $this->for_view( $settings, $query );
        $per_page = $this->per_page( $settings );
        $max      = (int) ( $settings['max_item'] ?? 0 );
        $page     = max( 1, (int) ( $query['page'] ?? 1 ) );
        $orderby  = $this->orderby( $settings, (string) ( $query['orderby'] ?? '' ) );
        $search   = $this->has_search( $settings ) ? trim( (string) ( $query['search'] ?? '' ) ) : '';
        $args     = [
            'number'  => $per_page,
            'offset'  => ( $page - 1 ) * $per_page,
            'orderby' => self::ORDERBY[ $orderby ] ?? 'meta_value',
            'order'   => 'asc' === $this->order( $settings, (string) ( $query['order'] ?? '' ) ) ? 'ASC' : 'DESC',
        ];

        if ( ! isset( self::ORDERBY[ $orderby ] ) ) {
            $args['meta_key'] = $orderby; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- an About meta field the admin chose as the order.
        }

        $args += $this->audience( $settings );

        $field = (string) ( $query['search_by'] ?? '' );
        $field = in_array( $field, wp_list_pluck( $this->search_fields( $settings ), 'value' ), true ) ? $field : '';

        if ( '' !== $search && '' !== $field && ! in_array( $field, [ 'display_name', 'user_login' ], true ) ) {
            // A meta field (first / last name, About fields "search by").
            $args['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the visitor's chosen field.
                [
                    'key'     => $field,
                    'value'   => $search,
                    'compare' => 'LIKE',
                ],
            ];
        } elseif ( '' !== $search ) {
            $args['search']         = '*' . $search . '*';
            $args['search_columns'] = $field ? [ $field ] : ( self::shows_login( $settings ) ? [ 'user_login', 'user_nicename', 'display_name' ] : [ 'user_nicename', 'display_name' ] );
        }

        // A capped directory never shows rows past the cap.
        if ( $max > 0 && $args['offset'] + $per_page > $max ) {
            $args['number'] = max( 0, $max - $args['offset'] );
        }

        /**
         * Filters the member query of a directory page (Pro: the A-Z letter,
         * facets, pre-filters and tag filter). Also documented in
         * modules/user-directory/Shortcode.php, which passes no visitor query.
         *
         * @since WPUF_SINCE `$query` added.
         *
         * @param array $args     WP_User_Query args
         * @param array $settings Directory settings
         * @param int   $id       Directory id
         * @param array $query    The visitor's query (search, page, and the
         *                        `wpuf_ud_member_query_params` keys)
         */
        $args = apply_filters( 'wpuf_ud_free_user_query_args', $args, $settings, $id, $query );

        if ( $args['number'] > 0 ) {
            $result = $this->users->members( $args );
        } else {
            // A page past the cap: no rows, but the real (capped) total for the pager.
            $count  = $this->users->members(
                array_merge(
                    $args,
                    [
                        'number' => 1,
                        'offset' => 0,
                    ]
                )
            );
            $result = [
                'users' => [],
                'total' => $count['total'],
            ];
        }
        $total  = $max > 0 ? min( $max, $result['total'] ) : $result['total'];
        $rows   = [];

        $this->gravatars = $this->users->gravatar_states( $result['users'] );
        $this->posts     = in_array( 'posts', wp_list_pluck( $this->columns( $settings ), 'key' ), true ) && $result['users']
            ? count_many_users_posts( wp_list_pluck( $result['users'], 'ID' ), 'post', true )
            : [];

        foreach ( $result['users'] as $user ) {
            $rows[] = $this->row( $user, $settings, $id );
        }

        $this->queue_gravatar_checks();

        /**
         * Filters a page of members (Pro: which facet options still match,
         * the active member tag).
         *
         * @since WPUF_SINCE
         *
         * @param array $page     { items, total, pages, page }
         * @param array $settings Directory settings
         * @param int   $id       Directory id
         * @param array $query    The visitor's query
         */
        return (array) apply_filters(
            'wpuf_ud_members_page',
            [
                'items' => $rows,
                'total' => $total,
                'pages'   => (int) ceil( $total / $per_page ),
                'page'    => $page,
                'columns' => $this->columns( $settings ),
                'fields'  => $this->fields( $settings ),
            ],
            $settings,
            $id,
            $query
        );
    }

    /**
     * Extra list query parameters the members route accepts, as REST args
     * (each with its own sanitize and validate callbacks). Free has none;
     * Pro adds `az_letter`, `wpuf_tag` and `facets`, the classic directory's
     * URL parameters, so shared links work on both UIs.
     *
     * @since WPUF_SINCE
     *
     * @return array Param name => REST arg schema
     */
    public function query_params() {
        /**
         * Filters the extra list query parameters of the members route.
         *
         * @since WPUF_SINCE
         *
         * @param array $params Param name => REST arg schema
         */
        return (array) apply_filters( 'wpuf_ud_member_query_params', [] );
    }

    /**
     * A member the directory lists, by id, login (username base) or id.
     *
     * @since WPUF_SINCE
     *
     * @param array  $settings Settings
     * @param string $key      Login or id from the URL
     *
     * @return WP_User|null
     */
    public function member( array $settings, $key ) {
        $key = rawurldecode( (string) $key );

        if ( '' === $key ) {
            return null;
        }

        $by_id = 'user_id' === ( $settings['profile_base'] ?? 'username' );
        // Username links: a login made of digits ("42") is that user, not user #42.
        $user = $by_id ? get_user_by( 'id', absint( $key ) ) : get_user_by( 'login', sanitize_user( $key ) );

        // Develop's ?wpuf_user=ID links, and a login slug on an id-based directory.
        if ( ! $user && ctype_digit( $key ) ) {
            $user = get_user_by( 'id', absint( $key ) );
        }

        if ( ! $user ) {
            $user = get_user_by( 'login', sanitize_user( $key ) );
        }

        return $user && $this->lists( $settings, $user ) ? $user : null;
    }

    /**
     * Whether the directory lists this user (its roles, its exclusions).
     *
     * @since WPUF_SINCE
     *
     * @param array   $settings Settings
     * @param WP_User $user     User
     *
     * @return bool
     */
    public function lists( array $settings, WP_User $user ) {
        // The list query only returns this site's users; a profile must not reach other network users.
        if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
            return false;
        }

        $audience = $this->audience( $settings );

        if ( ! empty( $audience['exclude'] ) && in_array( (int) $user->ID, $audience['exclude'], true ) ) {
            return false;
        }

        $listed = empty( $audience['role__in'] ) || (bool) array_intersect( $audience['role__in'], (array) $user->roles );

        /**
         * Filters whether the directory lists a user, for the profile and its tabs (Pro: the pre-filters).
         *
         * @since WPUF_SINCE
         *
         * @param bool    $listed   Whether the roles and the exclusions let the user in
         * @param WP_User $user     User
         * @param array   $settings Directory settings
         */
        return (bool) apply_filters( 'wpuf_ud_lists_member', $listed, $user, $settings );
    }

    /**
     * A member's card in the list.
     *
     * @since WPUF_SINCE
     *
     * @param WP_User $user     Member
     * @param array   $settings Settings
     * @param int     $id       Directory id
     *
     * @return array
     */
    public function row( WP_User $user, array $settings, $id ) {
        return $this->card( $user, $settings, $id, true );
    }

    /**
     * A member's card data, for the list (the directory's Show Email / Show
     * Phone settings apply, as the classic rows) or for the profile (they do
     * not, as the classic profile).
     *
     * @param WP_User $user     Member
     * @param array   $settings Settings
     * @param int     $id       Directory id
     * @param bool    $listed   For the list
     *
     * @return array
     */
    private function card( WP_User $user, array $settings, $id, $listed ) {
        /** This filter is documented in modules/user-directory/Helpers.php */
        $contact = (bool) apply_filters( 'wpuf_ud_show_contact_info', is_user_logged_in(), $user );
        $shown   = [
            'user_email'         => $contact && ( ! $listed || self::enabled( $settings, 'show_email' ) ),
            'wpuf_profile_phone' => $contact && ( ! $listed || self::enabled( $settings, 'show_phone' ) ),
        ];
        $first   = trim( (string) $user->first_name );
        $last    = trim( (string) $user->last_name );
        $row     = [
            'id'       => (int) $user->ID,
            'slug'     => 'user_id' === ( $settings['profile_base'] ?? 'username' ) ? (string) $user->ID : $user->user_login,
            // The directory's "Name to show" (unset: develop's First Last); the profile heading uses `display`.
            'name'     => $this->name_of( $user, (string) ( $settings['name_format'] ?? 'full_name' ) ),
            'display'  => $user->display_name,
            'initials' => $this->initials( $user, $first, $last ),
            'avatar'   => $this->avatar( $user, in_array( $settings['directory_layout'] ?? '', self::PHOTO_LAYOUTS, true ) ? self::PHOTO_SIZE : $this->avatar_size( $settings ) ),
            'email'    => $shown['user_email'] ? $user->user_email : '',
            'website'  => esc_url_raw( $user->user_url ),
            'phone'    => $shown['wpuf_profile_phone'] ? (string) $this->users->meta( $user->ID, 'wpuf_profile_phone' ) : '',
            'socials'  => $this->socials( $user, $settings ),
        ];

        if ( in_array( $settings['directory_layout'] ?? '', array_merge( [ 'layout-1' ], self::FIELD_LAYOUTS ), true ) ) {
            $row['cells'] = $this->cells( $user, $settings, $shown );
        }

        /**
         * Filters a member's card data in a directory (Pro: its layouts' fields).
         *
         * @since WPUF_SINCE
         *
         * @param array   $row      Card data
         * @param WP_User $user     Member
         * @param array   $settings Directory settings
         * @param int     $id       Directory id
         */
        return (array) apply_filters( 'wpuf_ud_member_row', $row, $user, $settings, $id );
    }

    /**
     * The table layout's columns (develop's resolution): the saved
     * `columns`, else avatar + display name + email; the avatar per
     * `show_avatar_in_table`; then the About meta fields marked "show in
     * listing".
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return array[] { key, label }
     */
    public function columns( array $settings ) {
        if ( 'layout-1' !== ( $settings['directory_layout'] ?? '' ) ) {
            return [];
        }

        $labels = self::column_labels();
        $keys   = $settings['columns'] ?? [];
        $keys   = array_values( array_filter( array_map( 'sanitize_key', is_array( $keys ) ? $keys : explode( ',', (string) $keys ) ) ) );

        // develop: the old default (username + name) shows the email instead of the username.
        if ( [ 'user_login', 'display_name' ] === $keys ) {
            $keys = [ 'user_email', 'display_name' ];
        }

        if ( ! $keys ) {
            $keys = [ 'avatar', 'display_name', 'user_email' ];
        }

        // Show Email off, or a visitor who may not see emails (#1937): no Email column at all, not a column of dashes.
        /** This filter is documented in wp-user-frontend/modules/user-directory/Helpers.php */
        if ( ! self::enabled( $settings, 'show_email' ) || ! apply_filters( 'wpuf_ud_show_contact_info', is_user_logged_in(), null ) ) {
            $keys = array_values( array_diff( $keys, [ 'email', 'user_email' ] ) );
        }

        $avatar = ! isset( $settings['show_avatar_in_table'] ) || in_array( $settings['show_avatar_in_table'], [ true, 1, '1', 'yes', 'on', 'true' ], true );
        $keys   = array_values( array_diff( $keys, [ 'avatar' ] ) );

        if ( $avatar ) {
            array_unshift( $keys, 'avatar' );
        }

        $columns = [];

        foreach ( $keys as $key ) {
            if ( isset( $labels[ $key ] ) ) {
                $columns[] = [
                    'key'   => $key,
                    'label' => $labels[ $key ],
                ];
            }
        }

        foreach ( $this->listed_meta( $settings ) as $key => $label ) {
            $columns[] = [
                'key'   => 'meta:' . $key,
                'label' => $label,
            ];
        }

        return $columns;
    }

    /**
     * The About fields on a card, in the admin's order (layouts of FIELD_LAYOUTS): the ones
     * ticked for the list that the viewer may see. Their values are the row's `cells`.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return array[] { key, label }
     */
    public function fields( array $settings ) {
        $fields = [];

        if ( in_array( $settings['directory_layout'] ?? '', self::FIELD_LAYOUTS, true ) ) {
            foreach ( $this->listed_meta( $settings ) as $key => $label ) {
                $fields[] = [
                    'key'   => 'meta:' . $key,
                    'label' => $label,
                ];
            }
        }

        return $fields;
    }

    /**
     * The table layout's column keys and labels (aliases included).
     *
     * @since WPUF_SINCE
     *
     * @return array Key => label
     */
    public static function column_labels() {
        return [
            'avatar'       => __( 'Avatar', 'wp-user-frontend' ),
            'name'         => __( 'Name', 'wp-user-frontend' ),
            'display_name' => __( 'Display Name', 'wp-user-frontend' ),
            'user_login'   => __( 'Username', 'wp-user-frontend' ),
            'email'        => __( 'Email', 'wp-user-frontend' ),
            'user_email'   => __( 'Email', 'wp-user-frontend' ),
            'website'      => __( 'Website', 'wp-user-frontend' ),
            'user_url'     => __( 'Website', 'wp-user-frontend' ),
            'role'         => __( 'Role', 'wp-user-frontend' ),
            'posts'        => __( 'Posts', 'wp-user-frontend' ),
            'joined'       => __( 'Joined', 'wp-user-frontend' ),
            'bio'          => __( 'Bio', 'wp-user-frontend' ),
        ];
    }

    /**
     * A member's name in the directory's format, the display name when that is empty.
     *
     * @param WP_User $user   Member
     * @param string  $format display_name|full_name|first_name|user_login
     *
     * @return string
     */
    private function name_of( WP_User $user, $format ) {
        switch ( $format ) {
            case 'full_name':
                $name = $user->first_name . ' ' . $user->last_name;
                break;

            case 'first_name':
            case 'user_login':
                $name = $user->get( $format );
                break;

            default:
                $name = $user->display_name;
        }

        $name = trim( (string) $name );

        return '' !== $name ? $name : $user->display_name;
    }

    /**
     * The table cells, or the About fields of a card, that are not in the row already.
     *
     * @param WP_User $user     Member
     * @param array   $settings Settings
     * @param array   $shown    Contact field => may show (user_email, wpuf_profile_phone)
     *
     * @return array Column key => text
     */
    private function cells( WP_User $user, array $settings, array $shown ) {
        $names = wp_roles()->get_names();
        $roles = array_map(
            function ( $role ) use ( $names ) {
                return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;
            },
            (array) $user->roles
        );
        $cells = [
            'user_login' => $user->user_login,
            'role'       => implode( ', ', $roles ),
            'posts'      => (string) (int) ( $this->posts[ $user->ID ] ?? 0 ),
            'joined'     => mysql2date( get_option( 'date_format' ), $user->user_registered ),
            'bio'        => self::plain( wp_trim_words( (string) $user->description, 20 ) ),
        ];

        foreach ( array_keys( $this->listed_meta( $settings ) ) as $key ) {
            if ( self::is_secret_key( $key ) ) {
                continue;
            }

            // Email-like core fields follow the contact rule, as on the card.
            $value = isset( $shown[ $key ] ) && ! $shown[ $key ] ? '' : $user->get( $key );

            $cells[ 'meta:' . $key ] = is_array( $value ) ? implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : self::plain( $value );
        }

        // Only the columns or card fields the directory shows (the username stays private unless chosen).
        return array_intersect_key( $cells, array_flip( wp_list_pluck( array_merge( $this->columns( $settings ), $this->fields( $settings ) ), 'key' ) ) );
    }

    /**
     * A stored value as plain text: the app prints text, so `&amp;`, as WordPress stores a bio, is "&" again.
     *
     * @param mixed $value Value
     *
     * @return string
     */
    private static function plain( $value ) {
        return html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
    }

    /**
     * Whether an on/off directory setting is on (unset: on, as the classic
     * directory reads Show Email / Show Phone).
     *
     * @since WPUF_SINCE
     *
     * @param array  $settings Settings
     * @param string $key      Setting
     *
     * @return bool
     */
    public static function enabled( array $settings, $key ) {
        return ! isset( $settings[ $key ] ) || in_array( $settings[ $key ], [ true, 1, '1', 'yes', 'on', 'true' ], true );
    }

    /**
     * Whether the directory already shows members' login names (username
     * profile links, a Username column or names shown as the login), so a
     * search on the login reveals nothing new.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return bool
     */
    public static function shows_login( array $settings ) {
        $columns = $settings['columns'] ?? [];
        $columns = is_array( $columns ) ? $columns : explode( ',', (string) $columns );

        return 'user_id' !== ( $settings['profile_base'] ?? 'username' )
            || in_array( 'user_login', array_map( 'trim', $columns ), true )
            || 'user_login' === ( $settings['name_format'] ?? '' );
    }

    /**
     * User fields no directory may publish, whatever an admin picks as a meta key.
     *
     * @since WPUF_SINCE
     *
     * @param string $key Meta key or user field
     *
     * @return bool
     */
    public static function is_secret_key( $key ) {
        $key = strtolower( (string) $key );

        return in_array( $key, [ 'user_pass', 'user_activation_key', 'session_tokens', '_application_passwords', 'community-events-location', 'default_password_nag' ], true )
            || (bool) preg_match( '/(capabilities|user_level)$/', $key );
    }

    /**
     * Whether the viewer may see an About field's value (its viewer roles and
     * packs). Without the add-on's check only a field without limits (fail closed).
     *
     * @param array $item About item
     *
     * @return bool
     */
    private static function viewer_may_see( array $item ) {
        if ( function_exists( 'wpuf_ud_viewer_may_see_value' ) ) {
            return wpuf_ud_viewer_may_see_value( $item );
        }

        return [ 'all' ] === array_values( (array) ( $item['viewer_roles'] ?? $item['viewer_role'] ?? [ 'all' ] ) )
            && [ 'all' ] === array_values( (array) ( $item['viewer_subscription_packs'] ?? [ 'all' ] ) );
    }

    /**
     * About meta fields shown in the table (`show_in_listing`) that the viewer may see: key => label.
     *
     * @param array $settings Settings
     *
     * @return array
     */
    private function listed_meta( array $settings ) {
        $listed = [];

        foreach ( (array) ( $settings['about_tabs_content'] ?? [] ) as $item ) {
            if ( is_array( $item ) && in_array( $item['type'] ?? '', [ 'meta_field', 'meta' ], true ) && ! empty( $item['meta_key'] ) && ! empty( $item['show_in_listing'] ) && self::viewer_may_see( $item ) ) {
                $key            = sanitize_key( $item['meta_key'] );
                $listed[ $key ] = ! empty( $item['label'] ) ? (string) $item['label'] : $key;
            }
        }

        return $listed;
    }

    /**
     * A member's profile header and tabs.
     *
     * @since WPUF_SINCE
     *
     * @param WP_User $user     Member
     * @param array   $settings Settings
     * @param int     $id       Directory id
     *
     * @return array
     */
    public function profile( WP_User $user, array $settings, $id ) {
        $this->users->prime_photos( [ $user ] );
        $this->gravatars = $this->users->gravatar_states( [ $user ] );

        $viewer  = get_current_user_id();
        $own     = $viewer && (int) $user->ID === $viewer;
        $account = Stores::settings()->get( 'wpuf_my_account', 'account_page' );
        $account = $account ? get_permalink( $account ) : '';
        $cover   = (int) $this->users->meta( $user->ID, UserStore::COVER_PHOTO );
        $profile = $this->card( $user, $settings, $id, false ) + [
            'cover'      => $cover ? (string) wp_get_attachment_image_url( $cover, 'full' ) : '',
            'bio'        => html_entity_decode( (string) $user->description, ENT_QUOTES, 'UTF-8' ),
            'address'    => $this->address( $user ),
            'own'        => $own,
            'editUrl'    => $own && $account ? add_query_arg( 'section', 'edit-profile', $account ) : '',
            'messageUrl' => defined( 'WPUF_PM_DIR' ) && $viewer && ! $own && $account ? add_query_arg( 'section', 'message', $account ) . '#/user/' . (int) $user->ID : '',
            'tabs'       => $this->tabs( $settings ),
        ];

        // Own profile: change the photos as on the account page (Pro, Account_Service).
        $profile['photosEditable'] = $own && wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->photos_editable();
        $profile['customPhoto']    = (bool) $this->users->meta( $user->ID, UserStore::PROFILE_PHOTO );

        $profile['avatar'] = $this->avatar( $user, in_array( $settings['profile_layout'] ?? '', self::PHOTO_PROFILES, true ) ? self::PHOTO_SIZE : 128 );
        $this->queue_gravatar_checks();
        $profile += $this->sections( $user, $profile['tabs'] );

        /**
         * Filters a member's profile data (Pro: its layouts, About tab, uploads).
         *
         * @since WPUF_SINCE
         *
         * @param array   $profile  Profile data
         * @param WP_User $user     Member
         * @param array   $settings Directory settings
         * @param int     $id       Directory id
         */
        $profile = (array) apply_filters( 'wpuf_ud_member_profile', $profile, $user, $settings, $id );

        // Icons of the About fields, and ones a member or an add-on wrote into what shows there.
        $profile['iconStyles'] = Icon_Sets::styles( [ $profile['about'] ?? [], $profile['sections'] ?? [] ] );

        return $profile;
    }

    /**
     * The `address` meta as one line (a WPUF address field stores its parts).
     *
     * @param WP_User $user Member
     *
     * @return string
     */
    private function address( WP_User $user ) {
        $address = $this->users->meta( $user->ID, 'address' );

        if ( is_array( $address ) ) {
            $address = implode( ', ', array_filter( array_map( 'strval', $address ) ) );
        }

        return wp_strip_all_tags( (string) $address );
    }

    /**
     * Server-built tab panels: develop's `wpuf_ud_profile_sections` action
     * (Pro's Activity app prints its mount there) when the Activity tab is
     * on, with the scripts and sheets it queued so the profile can load them
     * when it opens without a page load.
     *
     * @param WP_User $user Member
     * @param array[] $tabs Profile tabs
     *
     * @return array { sections: { activity?: string }, assets: { scripts, styles } }
     */
    private function sections( WP_User $user, array $tabs ) {
        $out = [
            'sections' => [],
            'assets'   => [
                'scripts' => [],
                'styles'  => [],
            ],
        ];

        if ( ! in_array( 'activity', wp_list_pluck( $tabs, 'key' ), true ) ) {
            return $out;
        }

        $scripts = wp_scripts()->queue;
        $styles  = wp_styles()->queue;

        ob_start();
        /** This action is documented in wpuf-pro/modules/user-directory/templates/shortcodes/profile/template-parts/activity-1.php */
        do_action( 'wpuf_ud_profile_sections', (int) $user->ID );
        $html = trim( (string) ob_get_clean() );

        if ( '' !== $html ) {
            $out['sections']['activity'] = $html;
            $out['assets']               = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->assets_since( $scripts, $styles );
        }

        return $out;
    }

    /**
     * The profile tabs in their saved order, with their labels.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return array[] { key, label }
     */
    public function tabs( array $settings ) {
        $labels  = wp_list_pluck( $this->directories->options()['tabs'], 'label', 'value' );
        $custom  = isset( $settings['profile_tabs_labels'] ) && is_array( $settings['profile_tabs_labels'] ) ? $settings['profile_tabs_labels'] : [];
        $order   = ! empty( $settings['profile_tabs_order'] ) ? (array) $settings['profile_tabs_order'] : array_keys( $labels );
        $enabled = isset( $settings['profile_tabs'] ) ? (array) $settings['profile_tabs'] : $order;
        $tabs    = [];

        foreach ( $order as $key ) {
            if ( isset( $labels[ $key ] ) && in_array( $key, $enabled, true ) && ( 'activity' !== $key || class_exists( 'WPUF_User_Activity' ) ) ) {
                $tabs[] = [
                    'key'   => $key,
                    'label' => ! empty( $custom[ $key ] ) ? (string) $custom[ $key ] : $labels[ $key ],
                ];
            }
        }

        return $tabs;
    }

    /**
     * A page of one profile tab: posts, comments or files.
     *
     * @since WPUF_SINCE
     *
     * @param WP_User $user     Member
     * @param array   $settings Settings
     * @param string  $tab      posts | comments | file
     * @param int     $page     Page (from 1)
     *
     * @return array { items, total, pages, page }
     */
    public function tab( WP_User $user, array $settings, $tab, $page ) {
        $page = max( 1, (int) $page );

        if ( 'posts' === $tab ) {
            $result = $this->content->posts( $user->ID, $page, self::TAB_PER_PAGE );
            $items  = array_map(
                function ( $post ) {
                    // The account page's posts table rows (kit PostsTable), read only.
                    return [
                        'id'           => (int) $post->ID,
                        'title'        => get_the_title( $post ),
                        'permalink'    => get_permalink( $post ),
                        'thumbnail'    => (string) get_the_post_thumbnail_url( $post, 'thumbnail' ),
                        'status'       => 'publish',
                        'status_label' => __( 'Published', 'wp-user-frontend' ),
                        'date'         => get_the_date( 'Y-m-d', $post ),
                        'date_label'   => get_the_date( '', $post ),
                        'featured'     => is_sticky( $post->ID ),
                    ];
                },
                $result['posts']
            );

            return $this->page_of( $items, $result['total'], $page );
        }

        if ( 'comments' === $tab ) {
            $result = $this->content->comments( $user->ID, $page, self::TAB_PER_PAGE );
            $items  = array_map(
                function ( $comment ) {
                    return [
                        'id'    => (int) $comment->comment_ID,
                        'post'  => get_the_title( (int) $comment->comment_post_ID ),
                        'date'  => get_comment_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $comment ),
                        'url'   => get_comment_link( $comment ),
                        'text'  => wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 30 ),
                    ];
                },
                $result['comments']
            );

            return $this->page_of( $items, $result['total'], $page );
        }

        $size  = ! empty( $settings['profile_size'] ) ? (string) $settings['profile_size'] : 'thumbnail';
        $width = 'full' === $size ? 1536 : (int) get_option( $size . '_size_w', 150 );

        /** This filter is documented in modules/user-directory/views/profile/template-parts/file-2.php */
        $width = apply_filters( 'wpuf_profile_gallery_image_size', $width > 0 ? $width : 150 );

        // Develop passes a pixel width; a callback may also answer with a registered size name.
        if ( is_string( $width ) && ! is_numeric( $width ) && ( 'full' === $width || in_array( $width, get_intermediate_image_sizes(), true ) ) ) {
            $size = $width;
        }
        $files = array_map(
            function ( $file ) use ( $size ) {
                $path = get_attached_file( $file->ID );

                return [
                    'id'    => (int) $file->ID,
                    'name'  => get_the_title( $file ),
                    'url'   => (string) wp_get_attachment_url( $file->ID ),
                    'thumb' => wp_attachment_is_image( $file ) ? (string) wp_get_attachment_image_url( $file->ID, $size ) : '',
                    'mime'  => (string) $file->post_mime_type,
                    'ext'   => strtolower( (string) pathinfo( (string) $path, PATHINFO_EXTENSION ) ),
                    'size'  => $path && file_exists( $path ) ? size_format( filesize( $path ) ) : '',
                ];
            },
            $this->content->files( $user->ID )
        );

        return [
            'items' => $files,
            'total' => count( $files ),
            'pages' => 1,
            'page'  => 1,
        ];
    }

    /**
     * WP_User_Query role and exclusion arguments of a directory.
     *
     * @param array $settings Settings
     *
     * @return array
     */
    private function audience( array $settings ) {
        $args    = [];
        $roles   = $this->directories->roles_of( $settings );
        $exclude = $this->directories->excluded_ids( $settings );

        if ( $roles ) {
            $args['role__in'] = array_values( $roles );
        }

        if ( $exclude ) {
            $args['exclude'] = $exclude;
        }

        return $args;
    }

    /**
     * The directory's own order, as one of ORDERBY's keys.
     *
     * @param array $settings Settings
     *
     * @return string
     */
    private function stored_orderby( array $settings ) {
        $stored = strtolower( (string) ( $settings['orderby'] ?? 'id' ) );
        $map    = [
            'user_registered' => 'registered',
            'username'        => 'user_login',
            'login'           => 'user_login',
            'email'           => 'user_email',
        ];
        $stored = $map[ $stored ] ?? $stored;

        if ( isset( self::ORDERBY[ $stored ] ) ) {
            return $stored;
        }

        $raw = (string) ( $settings['orderby'] ?? '' );

        return isset( $this->sort_meta( $settings )[ $raw ] ) ? $raw : 'id';
    }

    /**
     * Pro's About meta fields usable as an order: meta key => label.
     *
     * @param array $settings Settings
     *
     * @return array
     */
    private function sort_meta( array $settings ) {
        $keys = [];

        if ( ! $this->directories->is_pro() ) {
            return $keys;
        }

        $stored = (string) ( $settings['orderby'] ?? '' );

        foreach ( (array) ( $settings['about_tabs_content'] ?? [] ) as $item ) {
            $key = is_array( $item ) && 'meta_field' === ( $item['type'] ?? '' ) ? (string) ( $item['meta_key'] ?? '' ) : '';

            // A field this visitor may not see is no sort choice either (its order would tell its values); the directory's own order stays.
            if ( '' !== $key && $key !== $stored && ! self::viewer_may_see( $item ) ) {
                continue;
            }

            if ( '' !== $key && ! isset( self::ORDERBY[ $key ] ) && ! self::is_secret_key( $key ) ) {
                $keys[ $key ] = '' !== (string) ( $item['label'] ?? '' ) ? (string) $item['label'] : $key;
            }
        }

        return $keys;
    }

    /**
     * A visitor's order choice, kept to the choices browse() offers.
     *
     * @param array  $settings Settings
     * @param string $asked    Requested value
     *
     * @return string
     */
    private function orderby( array $settings, $asked ) {
        $choices = wp_list_pluck( $this->browse( $settings )['sort'], 'value' );

        return in_array( $asked, $choices, true ) ? $asked : $this->stored_orderby( $settings );
    }

    /**
     * The visitor's order (asc / desc), else the directory's own.
     *
     * @param array  $settings Settings
     * @param string $asked    Requested order
     *
     * @return string asc | desc
     */
    private function order( array $settings, $asked ) {
        $asked = strtolower( $asked );

        return in_array( $asked, [ 'asc', 'desc' ], true ) ? $asked : $this->browse( $settings )['order'];
    }

    /**
     * Members per page (1-100).
     *
     * @param array $settings Settings
     *
     * @return int
     */
    private function per_page( array $settings ) {
        $per_page = (int) ( $settings['users_per_page'] ?? $settings['per_page'] ?? 12 );

        return min( 100, max( 1, $per_page ) );
    }

    /**
     * Avatar size of the cards (px).
     *
     * @param array $settings Settings
     *
     * @return int
     */
    private function avatar_size( array $settings ) {
        $size = absint( $settings['avatar_size'] ?? 0 );

        return $size ? $size : 128;
    }

    /**
     * Profile photo, else the Gravatar when develop's background check found
     * one (the card shows initials otherwise). An unchecked member gets the
     * check queued, as develop does.
     *
     * @param WP_User $user User
     * @param int     $size Pixels
     *
     * @return string
     */
    private function avatar( WP_User $user, $size ) {
        $photo = (int) $this->users->meta( $user->ID, UserStore::PROFILE_PHOTO );
        $file  = $size > 150 ? 'medium' : 'thumbnail';
        $url   = $photo ? wp_get_attachment_image_url( $photo, $size > 300 ? 'medium_large' : $file ) : '';

        if ( $url ) {
            return (string) $url;
        }

        $state = $this->gravatars[ $user->ID ] ?? '';

        if ( '' === $state ) {
            $this->unchecked[ (int) $user->ID ] = $user;
        }

        return 'yes' === $state ? (string) get_avatar_url( $user->ID, [ 'size' => $size * 2 ] ) : '';
    }

    /**
     * Avatar URLs by the profile rule, for other screens (private messages):
     * the profile photo, else a Gravatar known to exist, else '' (the screen
     * shows initials). Unchecked Gravatars are queued for the background check.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_User[] $users Users
     * @param int        $size  Pixels
     *
     * @return string[] User id => URL ('' for initials)
     */
    public function avatars( array $users, $size = 96 ) {
        $users = array_filter(
            $users,
            function ( $user ) {
                return $user instanceof WP_User;
            }
        );

        update_meta_cache( 'user', array_map( 'intval', wp_list_pluck( $users, 'ID' ) ) );
        $this->users->prime_photos( $users );
        $this->gravatars = $this->users->gravatar_states( $users );
        $urls            = [];

        foreach ( $users as $user ) {
            $urls[ (int) $user->ID ] = $this->avatar( $user, (int) $size );
        }

        $this->queue_gravatar_checks();

        return $urls;
    }

    /**
     * One background check for every member of the page whose Gravatar was
     * never checked (cron `wpuf_ud_check_gravatars`): a single event, not a
     * write per member; the same page asks again only until it has run.
     *
     * @return void
     */
    private function queue_gravatar_checks() {
        $users           = $this->unchecked;
        $ids             = array_keys( $users );
        $this->unchecked = [];

        if ( ! $ids ) {
            return;
        }

        // As develop: pending for an hour, so another page or order does not queue them again.
        foreach ( $users as $user ) {
            $this->users->set_gravatar_state( $user, 'pending', HOUR_IN_SECONDS );
        }

        sort( $ids );

        if ( ! wp_next_scheduled( 'wpuf_ud_check_gravatars', [ $ids ] ) ) {
            wp_schedule_single_event( time(), 'wpuf_ud_check_gravatars', [ $ids ] );
        }
    }

    /**
     * Check the queued members' Gravatars (cron `wpuf_ud_check_gravatars`).
     *
     * @since WPUF_SINCE
     *
     * @param int[] $ids User ids
     *
     * @return void
     */
    public function check_gravatars( $ids ) {
        foreach ( array_slice( array_map( 'absint', (array) $ids ), 0, 100 ) as $id ) {
            $this->check_gravatar( $id );
        }
    }

    /**
     * Develop's background Gravatar check (cron `wpuf_ud_check_gravatar`).
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     * @param int $size    Pixels
     *
     * @return void
     */
    public function check_gravatar( $user_id, $size = 128 ) {
        $user = get_user_by( 'id', (int) $user_id );

        if ( ! $user ) {
            return;
        }

        $response = wp_remote_head( 'https://www.gravatar.com/avatar/' . md5( strtolower( trim( $user->user_email ) ) ) . '?d=404&s=' . absint( $size ), [ 'timeout' => 5 ] );
        $found    = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response );

        $this->users->set_gravatar_state( $user, $found ? 'yes' : 'no', DAY_IN_SECONDS );
    }

    /**
     * Initials as develop: first + last, else two words of the name, else two letters.
     *
     * @param WP_User $user  User
     * @param string  $first First name
     * @param string  $last  Last name
     *
     * @return string
     */
    private function initials( WP_User $user, $first, $last ) {
        if ( '' !== $first && '' !== $last ) {
            return strtoupper( mb_substr( $first, 0, 1 ) . mb_substr( $last, 0, 1 ) );
        }

        $words = preg_split( '/\s+/', trim( $user->display_name ? $user->display_name : $user->user_login ) );

        if ( count( $words ) > 1 ) {
            return strtoupper( mb_substr( $words[0], 0, 1 ) . mb_substr( $words[1], 0, 1 ) );
        }

        return strtoupper( mb_substr( (string) $words[0], 0, 2 ) );
    }

    /**
     * Social profile links the directory shows (meta holds the username).
     *
     * @param WP_User $user     User
     * @param array   $settings Settings
     *
     * @return array[] { key, url }
     */
    private function socials( WP_User $user, array $settings ) {
        $bases = [
            'facebook'  => 'https://facebook.com/',
            'twitter'   => 'https://x.com/',
            'linkedin'  => 'https://linkedin.com/in/',
            'instagram' => 'https://instagram.com/',
        ];
        $out   = [];

        foreach ( (array) ( $settings['social_fields'] ?? [] ) as $key ) {
            $handle = isset( $bases[ $key ] ) ? trim( (string) $this->users->meta( $user->ID, 'wpuf_social_' . $key ) ) : '';

            if ( '' !== $handle ) {
                $out[] = [
                    'key' => $key,
                    // A full profile URL is kept as typed (develop prefixed it with the base a second time).
                    'url' => esc_url_raw( preg_match( '#^https?://#i', $handle ) ? $handle : $bases[ $key ] . ltrim( $handle, '@/' ) ),
                ];
            }
        }

        return $out;
    }

    /**
     * A tab page.
     *
     * @param array $items Items
     * @param int   $total Total
     * @param int   $page  Page
     *
     * @return array
     */
    private function page_of( array $items, $total, $page ) {
        return [
            'items' => $items,
            'total' => (int) $total,
            'pages' => (int) ceil( $total / self::TAB_PER_PAGE ),
            'page'  => (int) $page,
        ];
    }
}
