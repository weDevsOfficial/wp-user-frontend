<?php
/**
 * User directory service
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\UserDirectory;

use WeDevs\Wpuf\Platform\Models\UserDirectory;
use WeDevs\Wpuf\Platform\Stores\Stores;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WP_Error;

/**
 * User Directories in the new UI: the one settings schema (options, defaults,
 * what free may change) shared by the admin screen and the frontend, and the
 * directory writes (through UserDirectoryStore). Pro unlocks options through
 * develop's filters (`wpuf_ud_directory_layouts`, `wpuf_ud_profile_layouts`,
 * ...) and adds its own data through `wpuf_ud_admin_options`.
 *
 * Saved settings keep every key the free and Pro shortcodes read, including
 * the aliases (`orderby` / `default_sort_by`, `users_per_page` / `per_page` /
 * `max_item_per_page`, `excluded_users` / `exclude_users`), and keys this
 * screen does not edit stay as stored.
 *
 * @since WPUF_SINCE
 */
class DirectoryService {

    /**
     * Free plan: one directory.
     */
    const FREE_LIMIT = 1;

    /**
     * About tab item types (Pro).
     */
    const ABOUT_TYPES = [ 'meta_field', 'section', 'post_type', 'comment', 'image_file' ];

    /**
     * Social profiles a directory can show (Pro).
     */
    const SOCIALS = [ 'facebook', 'linkedin', 'twitter', 'instagram' ];

    /**
     * Table layout columns the setup screen picks from (keys both the React
     * and the classic table render).
     */
    const TABLE_COLUMNS = [ 'name', 'display_name', 'user_login', 'user_email', 'user_url', 'role', 'posts', 'joined' ];

    /**
     * @var UserDirectoryStore
     */
    private $directories;

    /**
     * @var UserStore
     */
    private $users;

    /**
     * Options, built once per request.
     *
     * @var array|null
     */
    private $options = null;

    /**
     * @since WPUF_SINCE
     *
     * @param UserDirectoryStore $directories Directory store
     * @param UserStore          $users       User store
     */
    public function __construct( UserDirectoryStore $directories, UserStore $users ) {
        $this->directories = $directories;
        $this->users       = $users;
    }

    /**
     * Whether the User Directory runs on this site (free module on, or Pro's).
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public function available() {
        // Pro's module keeps directories without registering the post type.
        return $this->is_pro() || post_type_exists( UserDirectoryStore::POST_TYPE );
    }

    /**
     * Whether Pro's User Directory is active (every option unlocked).
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public function is_pro() {
        return class_exists( 'WPUF_User_Listing' );
    }

    /**
     * Whether free's one directory exists already.
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public function reached_limit() {
        if ( $this->is_pro() ) {
            return false;
        }

        $counts = $this->directories->status_counts();

        return $counts['total'] >= self::FREE_LIMIT;
    }

    /**
     * Everything the setup screen chooses from. Each option list is
     * `[ { value, label, pro, image? } ]`; `pro` = locked on free.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function options() {
        if ( null !== $this->options ) {
            return $this->options;
        }

        $free_images = WPUF_ASSET_URI . '/images/user-directory/';
        $new_images  = $free_images . 'new/'; // The classic screen keeps its own pictures.

        $directory_layouts = [
            'layout-3' => [
                'name'    => __( 'Round Grid (3x)', 'wp-user-frontend' ),
                'image'   => $new_images . 'directory-layout-3.png',
                'is_free' => true,
            ],
            'layout-1' => [
                'name'    => __( 'Classic Table', 'wp-user-frontend' ),
                'image'   => $new_images . 'directory-layout-1.png',
                'is_free' => false,
            ],
            'layout-2' => [
                'name'    => __( 'Round Sidecard (2x)', 'wp-user-frontend' ),
                'image'   => $new_images . 'directory-layout-2.png',
                'is_free' => false,
            ],
            'layout-4' => [
                'name'    => __( 'Square Grid (3x)', 'wp-user-frontend' ),
                'image'   => $new_images . 'directory-layout-4.png',
                'is_free' => false,
            ],
            'layout-5' => [
                'name'    => __( 'Round Grid (4x)', 'wp-user-frontend' ),
                'image'   => $new_images . 'directory-layout-5.png',
                'is_free' => false,
            ],
            'layout-6' => [
                'name'    => __( 'Square Grid (4x)', 'wp-user-frontend' ),
                'image'   => $new_images . 'directory-layout-6.png',
                'is_free' => false,
            ],
        ];

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $directory_layouts = apply_filters( 'wpuf_ud_directory_layouts', $directory_layouts, $free_images );

        $profile_layouts = [
            'layout-2' => [
                'name'    => __( 'Centered', 'wp-user-frontend' ),
                'image'   => $new_images . 'profile-layout-2.png',
                'is_free' => true,
            ],
            'layout-1' => [
                'name'    => __( 'Navigator', 'wp-user-frontend' ),
                'image'   => $new_images . 'profile-layout-1.png',
                'is_free' => false,
            ],
            'layout-3' => [
                'name'    => __( 'Spotlight', 'wp-user-frontend' ),
                'image'   => $new_images . 'profile-layout-3.png',
                'is_free' => false,
            ],
        ];

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $profile_layouts = apply_filters( 'wpuf_ud_profile_layouts', $profile_layouts, $free_images );

        $avatar_sizes = [];

        foreach ( [ 32, 48, 80, 128, 160, 192, 256 ] as $size ) {
            $avatar_sizes[ (string) $size ] = [
                'label'   => $size . ' × ' . $size,
                // Owner 2026-12-08: only 128 is free (develop's wizard allowed only 128 too).
                'is_free' => 128 === $size,
            ];
        }

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $avatar_sizes = apply_filters( 'wpuf_ud_avatar_sizes', $avatar_sizes );

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $free_sizes    = (array) apply_filters( 'wpuf_ud_free_profile_sizes', [ 'thumbnail', 'medium' ] );
        $profile_sizes = [];

        foreach ( wp_get_registered_image_subsizes() as $name => $size ) {
            $profile_sizes[ $name ] = [
                'label'   => ucfirst( str_replace( '_', ' ', $name ) ) . ' (' . $size['width'] . 'x' . $size['height'] . ')',
                'is_free' => in_array( $name, $free_sizes, true ),
            ];
        }

        $profile_sizes['full'] = [
            'label'   => __( 'Full', 'wp-user-frontend' ),
            'is_free' => in_array( 'full', $free_sizes, true ),
        ];

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $profile_sizes = apply_filters( 'wpuf_ud_profile_sizes', $profile_sizes );

        $orderby = [
            'ID'              => [
                'label' => __( 'User ID', 'wp-user-frontend' ),
                'is_free' => true,
            ],
            'user_login'      => [
                'label' => __( 'Username', 'wp-user-frontend' ),
                'is_free' => false,
            ],
            'user_email'      => [
                'label' => __( 'Email', 'wp-user-frontend' ),
                'is_free' => false,
            ],
            'display_name'    => [
                'label' => __( 'Display Name', 'wp-user-frontend' ),
                'is_free' => false,
            ],
            'user_registered' => [
                'label' => __( 'Registration Date', 'wp-user-frontend' ),
                'is_free' => false,
            ],
        ];

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $orderby = apply_filters( 'wpuf_ud_orderby_options', $orderby );

        // The values the shortcodes store and read (lowercase `id`, `registered`).
        $sort_values = [
            'ID' => 'id',
            'user_registered' => 'registered',
        ];
        $sort        = [];

        foreach ( $orderby as $key => $option ) {
            $value = isset( $sort_values[ $key ] ) ? $sort_values[ $key ] : $key;

            // develop listed post_count but no shortcode sorts by it.
            if ( 'post_count' !== $value ) {
                $sort[ $value ] = $option;
            }
        }

        $tabs = [
            'about'    => [
                'label' => __( 'About', 'wp-user-frontend' ),
                'default' => 'About',
                'is_active' => true,
                'is_free' => true,
            ],
            'posts'    => [
                'label' => __( 'Posts', 'wp-user-frontend' ),
                'default' => 'Posts',
                'is_active' => true,
                'is_free' => false,
            ],
            'file'     => [
                'label' => __( 'Files', 'wp-user-frontend' ),
                'default' => 'File/Image',
                'is_active' => true,
                'is_free' => false,
            ],
            'comments' => [
                'label' => __( 'Comments', 'wp-user-frontend' ),
                'default' => 'Comments',
                'is_active' => true,
                'is_free' => false,
            ],
        ];

        /** This filter is documented in modules/user-directory/Admin_Menu.php */
        $tabs = apply_filters( 'wpuf_ud_profile_tabs', $tabs );

        $roles = [];

        foreach ( wp_roles()->get_names() as $role => $name ) {
            $roles[] = [
                'value' => $role,
                'label' => translate_user_role( $name ),
            ];
        }

        $options = [
            'pro'               => $this->is_pro(),
            'limit'             => $this->is_pro() ? 0 : self::FREE_LIMIT,
            'roles'             => $roles,
            'directory_layouts' => $this->option_list( $directory_layouts, 'name' ),
            'profile_layouts'   => $this->option_list( $profile_layouts, 'name' ),
            'avatar_sizes'      => $this->option_list( $avatar_sizes, 'label' ),
            'profile_sizes'     => $this->option_list( $profile_sizes, 'label' ),
            'sort'              => $this->option_list( $sort, 'label' ),
            'tabs'              => $this->option_list( $tabs, 'label' ),
            // The "directory created" screen (develop's wizard success step).
            'images'            => [
                'icon'   => WPUF_ASSET_URI . '/images/onboarding/icon.svg',
                'blocks' => '',
            ],
            'permalinks'        => [
                [
                    'value' => 'username',
                    'label' => __( 'Username', 'wp-user-frontend' ),
                    'pro' => false,
                ],
                [
                    'value' => 'user_id',
                    'label' => __( 'User ID', 'wp-user-frontend' ),
                    'pro' => false,
                ],
            ],
            'socials'           => [
                [
                    'value' => 'facebook',
                    'label' => 'Facebook',
                    'pro' => true,
                ],
                [
                    'value' => 'twitter',
                    'label' => __( 'X (Twitter)', 'wp-user-frontend' ),
                    'pro' => true,
                ],
                [
                    'value' => 'linkedin',
                    'label' => 'LinkedIn',
                    'pro' => true,
                ],
                [
                    'value' => 'instagram',
                    'label' => 'Instagram',
                    'pro' => true,
                ],
            ],
            'name_formats'      => [
                [
                    'value' => 'display_name',
                    'label' => __( 'Display Name (the user\'s own choice)', 'wp-user-frontend' ),
                ],
                [
                    'value' => 'full_name',
                    'label' => __( 'First and Last Name', 'wp-user-frontend' ),
                ],
                [
                    'value' => 'first_name',
                    'label' => __( 'First Name', 'wp-user-frontend' ),
                ],
                [
                    'value' => 'user_login',
                    'label' => __( 'Username', 'wp-user-frontend' ),
                ],
            ],
            // The table layout's columns (the avatar has its own checkbox).
            'table_columns'     => array_map(
                function ( $key ) {
                    return [
                        'value' => $key,
                        'label' => MemberService::column_labels()[ $key ],
                    ];
                },
                self::TABLE_COLUMNS
            ),
            // Pro's About tab data (post types, meta keys, icons, packs).
            'about'             => null,
            // A new directory lists subscribers only: staff and administrators join only when ticked (#1932).
            // Saved directories keep their roles (defaults() still fills missing keys there).
            'defaults'          => array_merge( $this->defaults(), [ 'roles' => [ 'subscriber' ] ] ),
        ];

        if ( $options['pro'] ) {
            foreach ( [ 'directory_layouts', 'profile_layouts', 'avatar_sizes', 'profile_sizes', 'sort', 'tabs', 'socials' ] as $list ) {
                foreach ( $options[ $list ] as $i => $option ) {
                    $options[ $list ][ $i ]['pro'] = false;
                }
            }
        }

        /**
         * Filters what the User Directory setup screen chooses from (Pro adds
         * its layouts and the About tab data: `about` => post_types, meta_keys,
         * icons_url, packs).
         *
         * @since WPUF_SINCE
         *
         * @param array $options Options
         */
        $this->options = (array) apply_filters( 'wpuf_ud_admin_options', $options );

        return $this->options;
    }

    /**
     * Settings of a new directory (develop's defaults; Pro's through the filter).
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function defaults() {
        $defaults = [
            'directory_layout'   => 'layout-3',
            'profile_layout'     => 'layout-2',
            'per_page'           => 12,
            'users_per_row'      => 3,
            'orderby'            => 'ID',
            'order'              => 'DESC',
            'roles'              => [],
            'exclude_users'      => '',
            'profile_base'       => 'username',
            'avatar_size'        => $this->is_pro() ? '192' : '128',
            'profile_size'       => 'medium',
            'searchable_fields'  => [ 'display_name', 'user_login' ],
            'enable_search'      => true,
            'enable_pagination'  => true,
            'profile_tabs'       => [ 'about', 'posts', 'file', 'comments' ],
            'profile_tabs_order' => [ 'about', 'posts', 'file', 'comments' ],
            'about_fields'       => [],
        ] + PageDisplay::DEFAULTS + DirectoryStyle::DEFAULTS;

        /** This filter is documented in modules/user-directory/User_Directory.php */
        $defaults = apply_filters( 'wpuf_ud_free_default_settings', $defaults );

        /**
         * Filters the settings of a new directory (Pro: its schema defaults).
         *
         * @since WPUF_SINCE
         *
         * @param array $defaults Settings
         */
        return (array) apply_filters( 'wpuf_ud_directory_defaults', $defaults );
    }

    /**
     * What the site needs for directories to work fully, as notices with a
     * one-click fix: pretty permalinks (profile links), an account page (Edit
     * Profile, photo changes). Filterable for add-ons.
     *
     * @since WPUF_SINCE
     *
     * @return array[] { key, tone, title, message, action: { label, url } }
     */
    public function prerequisites() {
        $checks = [];

        if ( ! get_option( 'permalink_structure' ) ) {
            $checks[] = [
                'key'     => 'permalinks',
                'tone'    => 'warning',
                'title'   => __( 'Profile links use plain permalinks', 'wp-user-frontend' ),
                'message' => __( 'Profiles open as ?wpuf_user=ID links. Choose any other permalink structure to give each member a clean /directory/username/ address.', 'wp-user-frontend' ),
                'action'  => [
                    'label' => __( 'Permalink settings', 'wp-user-frontend' ),
                    'url'   => admin_url( 'options-permalink.php' ),
                ],
            ];
        }

        if ( ! Stores::settings()->get( 'wpuf_my_account', 'account_page', 0 ) ) {
            $checks[] = [
                'key'     => 'account_page',
                'tone'    => 'info',
                'title'   => __( 'No account page set', 'wp-user-frontend' ),
                'message' => __( 'Members viewing their own profile get an Edit Profile button once an account page is set.', 'wp-user-frontend' ),
                'action'  => [
                    'label' => __( 'Set the account page', 'wp-user-frontend' ),
                    'url'   => wpuf_admin_app_url( '/settings', [ 'tab' => 'wpuf_my_account', 'field' => 'account_page' ] ),
                ],
            ];
        }

        /**
         * Filters the directory prerequisites shown on the User Directories screens.
         *
         * @since WPUF_SINCE
         *
         * @param array[] $checks { key, tone, title, message, action: { label, url } }
         */
        return (array) apply_filters( 'wpuf_ud_prerequisites', $checks );
    }

    /**
     * How many users a role / exclusion choice lists (the setup page's live
     * "no members yet" warning).
     *
     * @since WPUF_SINCE
     *
     * @param array $settings `roles`, `excluded_users` / `exclude_users`, `max_item`
     *
     * @return int
     */
    public function member_count( array $settings ) {
        $counts = $this->users->count_by_role_sets(
            [
                'one' => [
                    'roles'   => $this->roles_of( $settings ),
                    'exclude' => $this->excluded_ids( $settings ),
                    'max'     => (int) ( $settings['max_item'] ?? 0 ),
                ],
            ]
        );

        return (int) ( $counts['one'] ?? 0 );
    }

    /**
     * A page of directories for the list: id, title, status, members, shortcode.
     *
     * @since WPUF_SINCE
     *
     * @param array $args `status`, `search`, `page`, `per_page`
     *
     * @return array `items`, `total`, `counts`
     */
    public function list_page( array $args ) {
        $models = $this->directories->page( $args );
        $sets   = [];

        foreach ( $models as $model ) {
            $settings                     = $model->get_settings();
            $sets[ $model->get_id() ]     = [
                'roles'   => $this->roles_of( $settings ),
                'exclude' => $this->excluded_ids( $settings ),
                'max'     => isset( $settings['max_item'] ) ? (int) $settings['max_item'] : 0,
            ];
        }

        $members = $this->users->count_by_role_sets( $sets );
        $pages   = $this->pages_of( array_keys( $sets ) );
        $items   = [];

        foreach ( $models as $model ) {
            $items[] = [
                'id'          => $model->get_id(),
                'title'       => $model->get_title(),
                'status'      => $model->get_status(),
                'members'     => isset( $members[ $model->get_id() ] ) ? $members[ $model->get_id() ] : 0,
                'members_url' => 'publish' === $model->get_status() ? add_query_arg( 'wpuf_ud_preview', $model->get_id(), home_url( '/' ) ) : '',
                'shortcode'   => '[wpuf_user_listing id="' . $model->get_id() . '"]',
                'pages'       => $pages[ $model->get_id() ] ?? [],
            ];
        }

        return [
            'items'  => $items,
            'total'  => $this->directories->count( $args ),
            'counts' => $this->directories->status_counts(),
        ];
    }

    /**
     * The posts and pages showing each directory that the user may see (a
     * published post, or one they can edit), with view and edit links.
     *
     * @since WPUF_SINCE
     *
     * @param int[] $ids Directory ids
     *
     * @return array Directory id => [ { id, title, status, type, view, edit } ]
     */
    public function pages_of( array $ids ) {
        // Free's id-less shortcode shows the oldest published directory.
        $first = $this->is_pro() ? [] : $this->directories->query(
            [
                'status'   => 'publish',
                'per_page' => 1,
                'order'    => 'ASC',
            ]
        );
        $found = $this->directories->embedding_posts( $ids, $first ? (int) reset( $first ) : 0 );
        $all   = array_unique( array_merge( [], ...array_values( $found ) ) );
        $out   = [];

        if ( $all ) {
            _prime_post_caches( $all, false, false );
        }

        foreach ( $found as $id => $post_ids ) {
            $out[ $id ] = [];

            foreach ( $post_ids as $post_id ) {
                $post = get_post( $post_id );

                if ( ! $post || ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post_id ) ) ) {
                    continue;
                }

                $type = get_post_type_object( $post->post_type );

                $out[ $id ][] = [
                    'id'     => (int) $post_id,
                    'title'  => '' !== $post->post_title ? wp_strip_all_tags( $post->post_title ) : __( '(no title)', 'wp-user-frontend' ),
                    'status' => $post->post_status,
                    'type'   => $type ? $type->labels->singular_name : $post->post_type,
                    'view'   => 'publish' === $post->post_status ? get_permalink( $post ) : '',
                    'edit'   => current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
                ];
            }
        }

        return $out;
    }

    /**
     * One directory for the setup screen: title + settings (defaults filled).
     *
     * @since WPUF_SINCE
     *
     * @param int $id Directory id
     *
     * @return array|null
     */
    public function get( $id ) {
        $model = $this->directories->find( $id );

        if ( ! $model ) {
            return null;
        }

        $settings = array_merge( $this->defaults(), $model->get_settings() );

        // 4.x could store the ids alone. The setup screen reads and saves the list, and would drop them.
        if ( empty( $settings['excluded_users'] ) && ! empty( $settings['exclude_users'] ) ) {
            $settings['excluded_users'] = $this->sanitize_excluded(
                array_map(
                    function ( $id ) {
                        $user = get_userdata( $id );

                        return [
                            'id'       => $id,
                            'name'     => $user ? $user->display_name : '#' . $id,
                            'username' => $user ? $user->user_login : '',
                        ];
                    }, $this->excluded_ids( $settings )
                )
            );
        }

        return [
            'id'       => $model->get_id(),
            'title'    => $model->get_title(),
            'status'   => $model->get_status(),
            'settings' => $this->free_avatar_size( $settings ),
            // The pages that show it (setup page quick actions: View page / Add to a new page).
            'pages'    => $this->pages_of( [ $model->get_id() ] )[ $model->get_id() ] ?? [],
        ];
    }

    /**
     * Create (id 0) or update a directory.
     *
     * @since WPUF_SINCE
     *
     * @param int    $id    Directory id, 0 for a new one
     * @param string $title Title
     * @param array  $input Settings from the screen
     *
     * @return int|WP_Error Directory id
     */
    public function save( $id, $title, array $input ) {
        $title = sanitize_text_field( $title );

        if ( $id ) {
            $model = $this->directories->find( $id );

            if ( ! $model ) {
                return new WP_Error( 'wpuf_user_directory_not_found', __( 'Directory not found.', 'wp-user-frontend' ), [ 'status' => 404 ] );
            }

            $stored = $model->get_settings();
            $title  = '' !== $title ? $title : $model->get_title();
        } else {
            if ( $this->reached_limit() ) {
                return new WP_Error( 'wpuf_user_directory_limit', __( 'You can only create 1 directory in the free version. Upgrade to Pro for unlimited directories.', 'wp-user-frontend' ), [ 'status' => 403 ] );
            }

            $stored = $this->defaults();
            $title  = '' !== $title ? $title : __( 'Unnamed Directory', 'wp-user-frontend' );
        }

        if ( isset( $input['about_tabs_content'] ) && is_array( $input['about_tabs_content'] ) ) {
            $problems = $this->about_problems( $input['about_tabs_content'], (array) ( $stored['about_tabs_content'] ?? [] ) );

            if ( $problems ) {
                return new WP_Error(
                    'wpuf_user_directory_about_invalid',
                    __( 'Fix the About tab before saving:', 'wp-user-frontend' ) . "\n• " . implode( "\n• ", $problems ),
                    [
                        'status' => 400,
                        'errors' => $problems,
                    ]
                );
            }
        }

        $settings = array_merge( $stored, $this->sanitize( $input, $stored ) );

        /** This filter is documented in modules/user-directory/Api/Directory.php */
        if ( ! apply_filters( 'wpuf_ud_skip_free_limits', $this->is_pro(), $settings ) ) {
            /** This filter is documented in modules/user-directory/Api/Directory.php */
            $settings = (array) apply_filters( 'wpuf_ud_free_limited_settings', $settings );
        }

        return $id ? $this->directories->update( $id, $title, $settings ) : $this->directories->create( $title, $settings );
    }

    /**
     * The avatar size a site may show: a size free does not offer reads as
     * 128 (develop's free wizard saved 192 by default while it offered only
     * 128). The stored value is kept, so it shows again once Pro is active.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Directory settings
     *
     * @return array
     */
    public function free_avatar_size( array $settings ) {
        // Pro offers every size (and its About data makes options() costly on the frontend).
        if ( $this->is_pro() ) {
            return $settings;
        }

        $size = (string) ( $settings['avatar_size'] ?? '' );

        foreach ( $this->options()['avatar_sizes'] as $option ) {
            if ( $option['value'] === $size ) {
                if ( ! empty( $option['pro'] ) ) {
                    $settings['avatar_size'] = '128';
                }

                break;
            }
        }

        return $settings;
    }

    /**
     * The settings the screen may write, validated against the options. A
     * value free may not choose keeps the stored one (a site back on free
     * keeps what Pro saved).
     *
     * @since WPUF_SINCE
     *
     * @param array $input  Settings from the screen
     * @param array $stored Stored settings
     *
     * @return array
     */
    public function sanitize( array $input, array $stored ) {
        $options = $this->options();
        $out     = [];

        $pick = function ( $key, $group, $value ) use ( $options, &$out ) {
            $value = (string) $value;

            foreach ( $options[ $group ] as $option ) {
                if ( (string) $option['value'] === $value ) {
                    if ( empty( $option['pro'] ) ) {
                        $out[ $key ] = $value;
                    }

                    return;
                }
            }
        };

        foreach ( [
            'directory_layout' => 'directory_layouts',
            'profile_layout' => 'profile_layouts',
            'profile_size' => 'profile_sizes',
            'avatar_size' => 'avatar_sizes',
            'profile_base' => 'permalinks',
        ] as $key => $list ) {
            if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
                $pick( $key, $list, $input[ $key ] );
            }
        }

        // Sort: the shortcodes read `orderby` / `order`, Pro's screen `default_sort_*`.
        if ( isset( $input['orderby'] ) && is_scalar( $input['orderby'] ) ) {
            $orderby = 'ID' === $input['orderby'] ? 'id' : (string) $input['orderby'];
            $about   = $this->about_meta_keys( isset( $input['about_tabs_content'] ) ? $input['about_tabs_content'] : ( $stored['about_tabs_content'] ?? [] ) );

            if ( $options['pro'] && in_array( $orderby, $about, true ) ) {
                $out['orderby'] = $orderby;
            } else {
                $pick( 'orderby', 'sort', $orderby );
            }

            if ( isset( $out['orderby'] ) ) {
                $out['default_sort_by'] = $out['orderby'];
            }
        }

        if ( isset( $input['order'] ) && is_scalar( $input['order'] ) ) {
            $out['order']              = 'asc' === strtolower( (string) $input['order'] ) ? 'asc' : 'desc';
            $out['default_sort_order'] = $out['order'];
        }

        if ( isset( $input['roles'] ) ) {
            $roles = $this->role_keys( $input['roles'] );

            // No role picked lists everyone, as develop reads an empty list.
            $out['roles'] = ( ! $roles || in_array( 'all', $roles, true ) ) ? [ 'all' ] : $roles;
        }

        if ( isset( $input['excluded_users'] ) && is_array( $input['excluded_users'] ) ) {
            $out['excluded_users'] = $this->sanitize_excluded( $input['excluded_users'] );
            $out['exclude_users']  = implode( ',', wp_list_pluck( $out['excluded_users'], 'id' ) );
        }

        if ( isset( $input['users_per_page'] ) ) {
            $per_page                 = min( 100, max( 1, absint( $input['users_per_page'] ) ) );
            $out['users_per_page']    = $per_page;
            $out['per_page']          = $per_page;
            $out['max_item_per_page'] = $per_page;
        }

        if ( array_key_exists( 'max_item', $input ) ) {
            $max             = is_numeric( $input['max_item'] ) ? (int) $input['max_item'] : 0;
            $out['max_item'] = $max > 0 ? $max : -1;
        }

        if ( isset( $input['profile_tabs'] ) || isset( $input['profile_tabs_order'] ) ) {
            $tabs    = wp_list_pluck( $options['tabs'], 'value' );
            $order   = array_values( array_unique( array_intersect( array_map( 'sanitize_key', (array) ( $input['profile_tabs_order'] ?? $tabs ) ), $tabs ) ) );
            $order   = array_merge( $order, array_values( array_diff( $tabs, $order ) ) );
            // Free reorders its tabs but cannot switch one off (develop).
            $enabled = $options['pro'] ? array_values( array_intersect( $order, array_map( 'sanitize_key', (array) ( $input['profile_tabs'] ?? $tabs ) ) ) ) : $order;

            $out['profile_tabs']       = $enabled;
            $out['profile_tabs_order'] = $order;
        }

        if ( isset( $input['name_format'] ) && is_scalar( $input['name_format'] ) ) {
            $pick( 'name_format', 'name_formats', $input['name_format'] );
        }

        $out += PageDisplay::sanitize( $input ) + DirectoryStyle::sanitize( $input );

        if ( isset( $input['search_placeholder'] ) && is_scalar( $input['search_placeholder'] ) ) {
            $out['search_placeholder'] = mb_substr( sanitize_text_field( (string) $input['search_placeholder'] ), 0, 100 );
        }

        foreach ( [ 'show_email', 'show_phone', 'enable_search' ] as $key ) {
            if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
                $out[ $key ] = (bool) rest_sanitize_boolean( $input[ $key ] );
            }
        }

        if ( ! $options['pro'] ) {
            return $out;
        }

        if ( isset( $input['columns'] ) && is_array( $input['columns'] ) ) {
            // The admin's order.
            $out['columns'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', $input['columns'] ), self::TABLE_COLUMNS ) ) );
        }

        if ( isset( $input['profile_tabs_labels'] ) && is_array( $input['profile_tabs_labels'] ) ) {
            $out['profile_tabs_labels'] = [];

            foreach ( $input['profile_tabs_labels'] as $tab => $label ) {
                $label = sanitize_text_field( (string) $label );

                if ( '' !== $label && in_array( $tab, wp_list_pluck( $options['tabs'], 'value' ), true ) ) {
                    $out['profile_tabs_labels'][ $tab ] = $label;
                }
            }
        }

        if ( isset( $input['social_fields'] ) ) {
            $out['social_fields'] = array_values( array_intersect( array_map( 'sanitize_key', (array) $input['social_fields'] ), self::SOCIALS ) );
        }

        if ( isset( $input['show_avatar_in_table'] ) ) {
            $out['show_avatar_in_table'] = (bool) rest_sanitize_boolean( $input['show_avatar_in_table'] );
        }

        if ( isset( $input['about_tabs_content'] ) && is_array( $input['about_tabs_content'] ) ) {
            $out['about_tabs_content'] = $this->sanitize_about( $input['about_tabs_content'] );
        }

        /**
         * Filters the directory settings the setup screen may write (Pro: the
         * A-Z index, faceted filter, copy link and member tag settings). Only
         * keys in the returned list are saved; the rest keep their stored value.
         *
         * @since WPUF_SINCE
         *
         * @param array $out     Sanitized settings
         * @param array $input   Settings from the screen (raw)
         * @param array $stored  Stored settings
         * @param array $options What the screen chooses from (options())
         */
        return (array) apply_filters( 'wpuf_ud_sanitize_settings', $out, $input, $stored, $options );
    }

    /**
     * Chosen roles, as they are. A role the site does not have at the moment (deleted, or its plugin is off) stays
     * and matches nobody: without it an empty choice would be left, which means everybody (wpuf-pro#2117).
     *
     * @since WPUF_SINCE
     *
     * @param mixed $roles Role keys, also `all`, `guest` and `logged_in`
     *
     * @return string[]
     */
    public function role_keys( $roles ) {
        $roles = array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) $roles, 'is_scalar' ) ) );

        return array_values( array_unique( array_filter( $roles, 'strlen' ) ) );
    }

    /**
     * Roles a directory lists ([] = every role). Only roles the site has: WordPress leaves a deleted role on its
     * members, but their profiles do not open any more. When no chosen role is left, a role nobody has.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return string[]
     */
    public function roles_of( array $settings ) {
        $roles = isset( $settings['roles'] ) ? $settings['roles'] : [];

        if ( is_string( $roles ) ) {
            $roles = '' === $roles ? [] : explode( ',', $roles );
        }

        $roles = array_map( 'trim', (array) $roles );

        if ( ! $roles || in_array( 'all', $roles, true ) ) {
            return [];
        }

        $known = array_intersect( $roles, array_map( 'strval', array_keys( wp_roles()->get_names() ) ) );

        return $known ? array_values( $known ) : [ 'wpuf-missing-role' ];
    }

    /**
     * Excluded user ids (Pro's `excluded_users` objects, else free's CSV),
     * read from the settings alone (no user lookups).
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Settings
     *
     * @return int[]
     */
    public function excluded_ids( array $settings ) {
        $ids = [];

        if ( ! empty( $settings['excluded_users'] ) && is_array( $settings['excluded_users'] ) ) {
            foreach ( $settings['excluded_users'] as $user ) {
                if ( is_array( $user ) ) {
                    $ids[] = absint( $user['id'] ?? 0 );
                } elseif ( is_object( $user ) ) {
                    $ids[] = absint( $user->id ?? 0 );
                } else {
                    $ids[] = absint( $user );
                }
            }
        } elseif ( ! empty( $settings['exclude_users'] ) ) {
            $csv = $settings['exclude_users'];
            $ids = array_map( 'absint', is_array( $csv ) ? $csv : explode( ',', (string) $csv ) );
        }

        return array_values( array_unique( array_filter( $ids ) ) );
    }

    /**
     * Excluded users as `{ id, name, username, avatar }`; ids must exist.
     *
     * @param array $users Users from the screen (objects or ids)
     *
     * @return array[]
     */
    private function sanitize_excluded( array $users ) {
        $out = [];

        foreach ( $users as $user ) {
            $id = is_array( $user ) ? absint( $user['id'] ?? ( $user['ID'] ?? 0 ) ) : absint( $user );

            if ( ! $id || isset( $out[ $id ] ) ) {
                continue;
            }

            $out[ $id ] = [
                'id'       => $id,
                'name'     => is_array( $user ) ? sanitize_text_field( (string) ( $user['name'] ?? '' ) ) : '',
                'username' => is_array( $user ) ? sanitize_user( (string) ( $user['username'] ?? '' ) ) : '',
                'avatar'   => is_array( $user ) ? esc_url_raw( (string) ( $user['avatar'] ?? '' ) ) : '',
            ];
        }

        return array_values( $out );
    }

    /**
     * Meta keys of the About tab's meta fields (Pro's custom sort options).
     *
     * @param mixed $items About items
     *
     * @return string[]
     */
    private function about_meta_keys( $items ) {
        $keys = [];

        foreach ( (array) $items as $item ) {
            if ( is_array( $item ) && in_array( $item['type'] ?? '', [ 'meta_field', 'meta' ], true ) && ! empty( $item['meta_key'] ) ) {
                $keys[] = sanitize_text_field( (string) $item['meta_key'] );
            }
        }

        return $keys;
    }

    /**
     * About items that may not be saved: an empty label, or an empty meta key
     * on a meta field or image/file item. An item saved before with the same
     * empty value is left alone, so an old directory still loads and saves.
     *
     * @since WPUF_SINCE
     *
     * @param array $items  Items from the screen.
     * @param array $stored Items as stored.
     *
     * @return string[] One message per problem, naming the item.
     */
    private function about_problems( array $items, array $stored ) {
        $before = [];

        foreach ( $stored as $item ) {
            if ( is_array( $item ) && isset( $item['id'] ) ) {
                $before[ (string) $item['id'] ] = $item;
            }
        }

        $blank = function ( $item, $key ) {
            return '' === trim( sanitize_text_field( (string) ( is_array( $item ) && isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) ? $item[ $key ] : '' ) ) );
        };

        $problems = [];
        $position = 0;

        foreach ( array_slice( $items, 0, 100 ) as $item ) {
            if ( ! is_array( $item ) || ! in_array( $item['type'] ?? '', self::ABOUT_TYPES, true ) ) {
                continue;
            }

            ++$position;
            $old = isset( $item['id'] ) && is_scalar( $item['id'] ) && isset( $before[ (string) $item['id'] ] ) ? $before[ (string) $item['id'] ] : null;

            if ( $blank( $item, 'label' ) && ! ( $old && $blank( $old, 'label' ) ) ) {
                /* translators: %d: position of the item in the About tab list */
                $problems[] = sprintf( __( 'About item %d: enter a label.', 'wp-user-frontend' ), $position );
            }

            if ( in_array( $item['type'], [ 'meta_field', 'image_file' ], true ) && $blank( $item, 'meta_key' ) && ! ( $old && $blank( $old, 'meta_key' ) ) ) {
                /* translators: %d: position of the item in the About tab list */
                $problems[] = sprintf( __( 'About item %d: choose a meta key.', 'wp-user-frontend' ), $position );
            }
        }

        return $problems;
    }

    /**
     * Pro's About tab items, each key checked by type.
     *
     * @param array $items Items from the screen.
     *
     * @return array[]
     */
    private function sanitize_about( array $items ) {
        $roles = function ( $value ) {
            $value = $this->role_keys( $value );

            return $value ? $value : [ 'all' ];
        };

        $out = [];

        foreach ( array_slice( $items, 0, 100 ) as $item ) {
            if ( ! is_array( $item ) || ! in_array( $item['type'] ?? '', self::ABOUT_TYPES, true ) ) {
                continue;
            }

            $type  = $item['type'];
            $clean = [
                'id'                 => is_numeric( $item['id'] ?? '' ) ? (int) $item['id'] : (int) round( microtime( true ) * 1000 ),
                'type'               => $type,
                'label'              => sanitize_text_field( (string) ( $item['label'] ?? '' ) ),
                'profile_user_roles' => $roles( $item['profile_user_roles'] ?? [] ),
                'viewer_roles'       => $roles( $item['viewer_roles'] ?? [] ),
            ];

            if ( in_array( $type, [ 'meta_field', 'image_file' ], true ) ) {
                $clean['meta_key'] = sanitize_text_field( (string) ( $item['meta_key'] ?? '' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a stored setting, not a query arg.
            }

            if ( in_array( $type, [ 'meta_field', 'section' ], true ) ) {
                $clean['field_icon'] = $this->sanitize_icon( (string) ( $item['field_icon'] ?? '' ) );
            }

            if ( in_array( $type, [ 'post_type', 'comment' ], true ) ) {
                $clean['post_type'] = sanitize_key( (string) ( $item['post_type'] ?? '' ) );
                $clean['count']     = max( 1, absint( $item['count'] ?? 5 ) );
            }

            if ( 'meta_field' === $type ) {
                $packs = array_values(
                    array_filter(
                        array_map( 'strval', (array) ( $item['viewer_subscription_packs'] ?? [] ) ),
                        function ( $pack ) {
                            return 'all' === $pack || ctype_digit( $pack );
                        }
                    )
                );

                $clean['viewer_subscription_packs'] = $packs && ! in_array( 'all', $packs, true ) ? $packs : [ 'all' ];
                // "Require Either" only joins a pack rule; with every pack allowed it would open the field to all.
                $clean['viewer_access_logic']       = 'or' === ( $item['viewer_access_logic'] ?? '' ) && [ 'all' ] !== $clean['viewer_subscription_packs'] ? 'or' : 'and';
                $clean['field_view_type']           = 'show_custom_message' === ( $item['field_view_type'] ?? '' ) ? 'show_custom_message' : 'hide';
                $clean['custom_message']            = mb_substr( sanitize_textarea_field( (string) ( $item['custom_message'] ?? '' ) ), 0, 500 );
                $clean['show_in_listing']           = (bool) rest_sanitize_boolean( $item['show_in_listing'] ?? false );
                $clean['search_by_meta']            = (bool) rest_sanitize_boolean( $item['search_by_meta'] ?? false );
            }

            $out[] = $clean;
        }

        return $out;
    }

    /**
     * An About field icon: a Font Awesome class list, or an image URL.
     *
     * @param string $icon Icon
     *
     * @return string
     */
    private function sanitize_icon( $icon ) {
        if ( preg_match( '#^(https?:)?//|^/#', $icon ) ) {
            return esc_url_raw( $icon );
        }

        return trim( preg_replace( '/[^a-z0-9 _-]/i', '', $icon ) );
    }

    /**
     * Option map (develop's `key => { name|label, image?, is_free }`) as a list.
     *
     * @param array  $map   Options
     * @param string $label Label key
     *
     * @return array[]
     */
    private function option_list( array $map, $label ) {
        $list = [];

        foreach ( $map as $value => $option ) {
            $option = (array) $option;
            $item   = [
                'value' => (string) $value,
                'label' => isset( $option[ $label ] ) ? (string) $option[ $label ] : (string) $value,
                'pro'   => empty( $option['is_free'] ),
            ];

            if ( ! empty( $option['image'] ) ) {
                $item['image'] = (string) $option['image'];
            }

            $list[] = $item;
        }

        return $list;
    }
}
