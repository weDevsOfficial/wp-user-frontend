<?php
/**
 * User Directory Shortcode Handler
 *
 * @package WPUF
 * @subpackage Modules/User_Directory
 * @since 4.3.0
 */

namespace WeDevs\Wpuf\Modules\User_Directory;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Shortcode Class
 *
 * Handles the [wpuf_user_listing] shortcode rendering.
 * Provides hooks for Pro version to extend functionality.
 *
 * @since 4.3.0
 */
class Shortcode {

    /**
     * Constructor
     *
     * @since 4.3.0
     */
    public function __construct() {
        $this->register_hooks();
    }

    /**
     * Register hooks
     *
     * @since 4.3.0
     *
     * @return void
     */
    private function register_hooks() {
        /**
         * Filter to allow Pro to take over shortcode registration
         *
         * When Pro is active, it can return true to prevent Free from registering its shortcode.
         * Pro will then register its own shortcode with the same name.
         *
         * @since 4.3.0
         *
         * @param bool $skip_shortcode Whether to skip Free shortcode registration. Default false.
         */
        if ( apply_filters( 'wpuf_ud_skip_free_shortcode', false ) ) {
            return;
        }

        add_shortcode( 'wpuf_user_listing', [ $this, 'render_shortcode' ] );
        add_shortcode( 'wpuf_user_listing_id', [ $this, 'render_shortcode_with_id' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );

        /**
         * Action fired after User Directory shortcodes are registered
         *
         * @since 4.3.0
         */
        do_action( 'wpuf_ud_shortcodes_registered' );
    }

    /**
     * Register frontend assets
     *
     * @since 4.3.0
     *
     * @return void
     */
    public function register_assets() {
        // Use the built Tailwind CSS file for frontend
        wp_register_style(
            'wpuf-user-directory-frontend',
            WPUF_ASSET_URI . '/css/wpuf-user-directory-free.css',
            [],
            WPUF_VERSION
        );

        wp_register_script(
            'wpuf-user-directory-frontend',
            WPUF_ASSET_URI . '/js/wpuf-user-directory-frontend.js',
            [ 'jquery' ],
            WPUF_VERSION,
            true
        );

        // Register AJAX search script
        wp_register_script(
            'wpuf-ud-search-shortcode',
            WPUF_ASSET_URI . '/js/ud-search-shortcode.js',
            [],
            WPUF_VERSION,
            true
        );

        // Register file tabs script for profile page
        wp_register_script(
            'wpuf-ud-file-tabs',
            WPUF_ASSET_URI . '/js/wpuf-ud-file-tabs.js',
            [],
            WPUF_VERSION,
            true
        );
    }

    /**
     * Render shortcode output
     *
     * @since 4.3.0
     *
     * @param array $atts Shortcode attributes.
     *
     * @return string HTML output.
     */
    public function render_shortcode( $atts ) {
        // Parse attributes
        $atts = shortcode_atts(
            [
                'id' => '',
            ],
            $atts,
            'wpuf_user_listing'
        );

        // If ID provided, use stored settings
        if ( ! empty( $atts['id'] ) ) {
            return $this->render_from_stored_settings( $atts['id'] );
        }

        // Try to get first available directory
        $directory = User_Directory::get_first_directory();

        if ( $directory ) {
            return $this->render_from_stored_settings( $directory->ID );
        }

        // No directory found
        return $this->render_no_directory_message();
    }

    /**
     * Render shortcode with ID as value
     *
     * @since 4.3.0
     *
     * @param array $atts Shortcode attributes.
     *
     * @return string HTML output.
     */
    public function render_shortcode_with_id( $atts ) {
        if ( is_array( $atts ) && ! empty( $atts ) ) {
            $directory_id = reset( $atts );

            return $this->render_from_stored_settings( $directory_id );
        }

        return '';
    }

    /**
     * Render from stored directory settings
     *
     * @since 4.3.0
     *
     * @param int $directory_id Directory post ID.
     *
     * @return string HTML output.
     */
    private function render_from_stored_settings( $directory_id ) {
        $directory_id = absint( $directory_id );

        if ( ! $directory_id ) {
            return '';
        }

        // Get directory post
        $post = get_post( $directory_id );

        if ( ! $post || User_Directory::POST_TYPE !== $post->post_type ) {
            return '';
        }

        // Parse settings
        $settings = [];

        if ( ! empty( $post->post_content ) ) {
            $settings = json_decode( $post->post_content, true );
            $settings = $settings ? $settings : [];
        }

        // Merge with defaults
        $settings = wp_parse_args( $settings, User_Directory::get_default_settings() );

        // Enqueue assets
        wp_enqueue_style( 'wpuf-user-directory-frontend' );
        wp_enqueue_script( 'wpuf-user-directory-frontend' );
        wp_enqueue_script( 'wpuf-ud-search-shortcode' );

        // Localize script with REST API data
        wp_localize_script(
            'wpuf-ud-search-shortcode',
            'wpufUserDirectorySearch',
            [
                'restUrl' => rest_url( 'wpuf/v1/user_directory/search' ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'i18n'    => [
                    'noUsersFound' => __( 'No users found matching your search criteria.', 'wp-user-frontend' ),
                    'tryAdjusting' => __( 'Try adjusting your search or filter to find what you\'re looking for.', 'wp-user-frontend' ),
                ],
            ]
        );

        // Check if viewing a profile
        $profile_user = $this->get_profile_user( $settings );

        if ( $profile_user ) {
            return $this->render_profile( $profile_user, $settings, $directory_id );
        }

        // Render directory list
        return $this->render_directory( $settings, $directory_id );
    }

    /**
     * Get profile user from URL
     *
     * @since 4.3.0
     *
     * @param array $settings Directory settings.
     *
     * @return \WP_User|null
     */
    private function get_profile_user( $settings ) {
        $user = null;

        // Check pretty URL
        $profile_slug = get_query_var( 'wpuf_user_profile' );

        if ( $profile_slug ) {
            // Decode URL-encoded characters (like %20 for spaces)
            $profile_slug = urldecode( $profile_slug );
            $profile_base = $settings['profile_base'] ?? 'username';

            if ( 'user_id' === $profile_base ) {
                $user = get_user_by( 'id', absint( $profile_slug ) );
            } else {
                $user = get_user_by( 'login', sanitize_user( $profile_slug ) );
            }
        } elseif ( isset( $_GET['wpuf_user'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            // Check query parameter
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $user = get_user_by( 'id', absint( wp_unslash( $_GET['wpuf_user'] ) ) );
        }

        // A profile is only served for a user the directory itself lists.
        return $user && $this->is_listed_user( $user, $settings ) ? $user : null;
    }

    /**
     * Whether the directory lists the user: the same roles, excluded users and
     * site membership as the directory listing (render_directory()).
     *
     * @since WPUF_SINCE
     *
     * @param \WP_User $user     User.
     * @param array    $settings Directory settings.
     *
     * @return bool
     */
    private function is_listed_user( $user, $settings ) {
        if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
            return false;
        }

        if ( ! empty( $settings['exclude_users'] ) ) {
            $exclude_ids = array_map( 'absint', explode( ',', (string) $settings['exclude_users'] ) );

            if ( in_array( (int) $user->ID, $exclude_ids, true ) ) {
                return false;
            }
        }

        if ( ! empty( $settings['roles'] ) && is_array( $settings['roles'] ) && ! in_array( 'all', $settings['roles'], true ) ) {
            $roles = array_map( 'sanitize_text_field', $settings['roles'] );

            if ( ! array_intersect( $roles, (array) $user->roles ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Render user directory list
     *
     * @since 4.3.0
     *
     * @param array $settings     Directory settings.
     * @param int   $directory_id Directory post ID.
     *
     * @return string HTML output.
     */
    private function render_directory( $settings, $directory_id ) {
        // Get current page
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset( $_GET['udpage'] ) ? absint( $_GET['udpage'] ) : 1;
        $paged = max( 1, $paged ); // Ensure paged is at least 1

        // Get search term
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = isset( $_GET['udsearch'] ) ? sanitize_text_field( wp_unslash( $_GET['udsearch'] ) ) : '';

        // Get orderby from DB settings first, then allow URL override
        $db_orderby = ! empty( $settings['orderby'] ) ? sanitize_text_field( $settings['orderby'] ) : 'ID';
        $db_order   = ! empty( $settings['order'] ) ? strtoupper( sanitize_text_field( $settings['order'] ) ) : 'DESC';

        // Allow URL params to override DB settings
        $allowed_orderby = [ 'ID', 'id', 'user_login', 'login', 'user_nicename', 'nicename', 'user_email', 'email', 'display_name', 'user_registered', 'registered' ];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $orderby_param = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
        $orderby = ! empty( $orderby_param ) && in_array( $orderby_param, $allowed_orderby, true ) ? $orderby_param : $db_orderby;

        // A visitor who may not see e-mails cannot sort by them either (wpuf-pro#2065).
        if ( in_array( $orderby_param, [ 'user_email', 'email' ], true ) && $orderby === $orderby_param && ! ( function_exists( 'wpuf_ud_show_contact_info' ) ? wpuf_ud_show_contact_info() : is_user_logged_in() ) ) {
            $orderby = $db_orderby;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $order_param = isset( $_GET['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) : '';
        $order = ! empty( $order_param ) && in_array( $order_param, [ 'ASC', 'DESC' ], true ) ? $order_param : $db_order;

        // Build user query args - check users_per_page first (admin setting), then per_page
        $per_page = absint( $settings['users_per_page'] ?? ( $settings['per_page'] ?? 12 ) );
        $per_page = max( $per_page, 1 );
        $offset   = ( $paged - 1 ) * $per_page;

        $args = [
            'number'  => $per_page,
            'offset'  => $offset,
            'orderby' => $orderby,
            'order'   => $order,
        ];

        // Roles filter - skip if 'all' is selected
        if ( ! empty( $settings['roles'] ) && is_array( $settings['roles'] ) ) {
            // Skip role filter if 'all' is in the roles array
            if ( ! \in_array( 'all', $settings['roles'], true ) ) {
                $args['role__in'] = array_map( 'sanitize_text_field', $settings['roles'] );
            }
        }

        // Exclude users
        if ( ! empty( $settings['exclude_users'] ) ) {
            $exclude_ids = array_map( 'absint', explode( ',', $settings['exclude_users'] ) );
            $args['exclude'] = $exclude_ids;
        }

        // Search
        if ( $search ) {
            $args['search'] = '*' . $search . '*';
            // E-mail only for viewers allowed to see it (wpuf-pro#2065).
            $args['search_columns'] = ( function_exists( 'wpuf_ud_show_contact_info' ) ? wpuf_ud_show_contact_info() : is_user_logged_in() ) ? [ 'user_login', 'user_nicename', 'display_name', 'user_email' ] : [ 'user_login', 'user_nicename', 'display_name' ];
        }

        /**
         * Filter user query args
         *
         * @since 4.3.0
         *
         * @param array $args         User query args.
         * @param array $settings     Directory settings.
         * @param int   $directory_id Directory post ID.
         */
        $args = apply_filters( 'wpuf_ud_free_user_query_args', $args, $settings, $directory_id );

        // Execute query
        $user_query = new \WP_User_Query( $args );
        $users      = $user_query->get_results();
        $total      = $user_query->get_total();
        $max_pages  = (int) ceil( $total / $per_page );

        // Build block ID for data attributes (use shortcode_ prefix to match Pro pattern)
        $block_id = 'shortcode_' . $directory_id;
        $page_id  = get_the_ID();

        // Build pagination data
        $pagination = [
            'total_pages'  => $max_pages,
            'current_page' => $paged,
            'per_page'     => $per_page,
            'total_items'  => $total,
        ];

        // Build all_data array for template compatibility with Pro
        $all_data = [
            'id'                      => $directory_id,
            'directory_id'            => $directory_id,
            'orderby'                 => $orderby,
            'order'                   => $order,
            'max_item'                => $per_page,
            'profile_permalink'       => $settings['profile_base'] ?? 'username',
            'enable_search'           => ! empty( $settings['enable_search'] ),
            'enable_frontend_sorting' => true, // Always enable sorting in Free
            'search_placeholder'      => __( 'Search users...', 'wp-user-frontend' ),
        ];

        // Build template data
        $template_data = [
            'users'                   => $users,
            'total'                   => $total,
            'paged'                   => $paged,
            'max_pages'               => $max_pages,
            'per_page'                => $per_page,
            'search'                  => $search,
            'orderby'                 => $orderby,
            'order'                   => $order,
            'settings'                => $settings,
            'directory_id'            => $directory_id,
            'users_per_row'           => absint( $settings['users_per_row'] ?? 3 ),
            'avatar_size'             => absint( $settings['avatar_size'] ?? 192 ),
            // Pro template compatibility
            'block_id'                => $block_id,
            'page_id'                 => $page_id,
            'directory_layout'        => 'layout-3',
            'enable_search'           => ! empty( $settings['enable_search'] ),
            'enable_frontend_sorting' => true,
            'all_data'                => $all_data,
            'pagination'              => $pagination,
        ];

        /**
         * Filter template data
         *
         * @since 4.3.0
         *
         * @param array $template_data Template data.
         * @param array $settings      Directory settings.
         * @param int   $directory_id  Directory post ID.
         */
        $template_data = apply_filters( 'wpuf_ud_free_template_data', $template_data, $settings, $directory_id );

        // Load template
        ob_start();
        $this->load_template( 'directory/layout-3', $template_data );

        return ob_get_clean();
    }

    /**
     * Render user profile
     *
     * @since 4.3.0
     *
     * @param \WP_User $user         User object.
     * @param array    $settings     Directory settings.
     * @param int      $directory_id Directory post ID.
     *
     * @return string HTML output.
     */
    private function render_profile( $user, $settings, $directory_id ) {
        // Get default tabs from settings or use Free version defaults
        $default_tabs = [ 'about', 'posts', 'comments', 'file' ];
        if ( ! empty( $settings['profile_tabs'] ) && is_array( $settings['profile_tabs'] ) ) {
            $default_tabs = $settings['profile_tabs'];
        } elseif ( ! empty( $settings['profile_tabs'] ) && is_string( $settings['profile_tabs'] ) ) {
            $default_tabs = array_map( 'trim', explode( ',', $settings['profile_tabs'] ) );
        }

        // Build profile data
        $profile_data = [
            'user'               => $user,
            'settings'           => $settings,
            'directory_id'       => $directory_id,
            'avatar_size'        => absint( $settings['avatar_size'] ?? 192 ),
            'back_url'           => $this->get_directory_url(),
            'show_avatar'        => ! empty( $settings['show_avatar'] ) || ! isset( $settings['show_avatar'] ),
            'enable_tabs'        => ! empty( $settings['enable_tabs'] ) || ! isset( $settings['enable_tabs'] ),
            'default_tabs'       => $default_tabs,
            'default_active_tab' => $settings['default_active_tab'] ?? 'about',
            'profile_size'       => $settings['profile_size'] ?? 'thumbnail',
        ];

        /**
         * Filter profile data
         *
         * @since 4.3.0
         *
         * @param array    $profile_data Profile data.
         * @param \WP_User $user         User object.
         * @param array    $settings     Directory settings.
         * @param int      $directory_id Directory post ID.
         */
        $profile_data = apply_filters( 'wpuf_ud_free_profile_data', $profile_data, $user, $settings, $directory_id );

        // Add template_data key for Pro template compatibility
        $profile_data['template_data'] = $profile_data;

        // Enqueue file tabs script for profile files tab
        wp_enqueue_script( 'wpuf-ud-file-tabs' );

        // Load template
        ob_start();
        $this->load_template( 'profile/layout-2', $profile_data );

        return ob_get_clean();
    }

    /**
     * Load template file
     *
     * @since 4.3.0
     *
     * @param string $template Template name.
     * @param array  $data     Template data.
     *
     * @return void
     */
    private function load_template( $template, $data ) {
        // Use EXTR_SKIP to prevent variable injection — filters on $data cannot overwrite existing locals
        // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
        extract( $data, EXTR_SKIP );

        $template_file = WPUF_UD_FREE_VIEWS . '/' . $template . '.php';

        /**
         * Filter template file path
         *
         * @since 4.3.0
         *
         * @param string $template_file Template file path.
         * @param string $template      Template name.
         * @param array  $data          Template data.
         */
        $template_file = apply_filters( 'wpuf_ud_free_template_path', $template_file, $template, $data );

        // Validate that template path is within allowed directories to prevent arbitrary file inclusion
        $real_path = realpath( $template_file );
        $allowed_base = realpath( WPUF_UD_FREE_VIEWS );

        if ( $real_path && $allowed_base && strpos( $real_path, $allowed_base ) === 0 ) {
            include $template_file;
        }
    }

    /**
     * Get directory URL (current page without profile params)
     *
     * @since 4.3.0
     *
     * @return string URL.
     */
    private function get_directory_url() {
        $url = remove_query_arg( [ 'wpuf_user', 'wpuf_user_profile' ] );

        return esc_url( $url );
    }

    /**
     * Generate profile URL for a user
     *
     * @since 4.3.0
     *
     * @param \WP_User $user     User object.
     * @param array    $settings Directory settings.
     *
     * @return string Profile URL.
     */
    public function get_profile_url( $user, $settings = [] ) {
        $profile_base = $settings['profile_base'] ?? 'username';
        $current_url  = get_permalink();

        if ( 'user_id' === $profile_base ) {
            $slug = $user->ID;
        } else {
            $slug = $user->user_login;
        }

        // Try pretty URL first
        $pretty_url = trailingslashit( $current_url ) . 'user/' . $slug;

        // Check if pretty URLs are enabled
        if ( get_option( 'permalink_structure' ) ) {
            return esc_url( $pretty_url );
        }

        // Fallback to query parameter
        return esc_url( add_query_arg( 'wpuf_user', $user->ID, $current_url ) );
    }

    /**
     * Render no directory message
     *
     * @since 4.3.0
     *
     * @return string HTML output.
     */
    private function render_no_directory_message() {
        $message = __( 'No user directory has been configured yet.', 'wp-user-frontend' );

        if ( current_user_can( 'manage_options' ) ) {
            $admin_url = admin_url( 'admin.php?page=wpuf_userlisting' );
            $message  .= ' <a href="' . esc_url( $admin_url ) . '">' . __( 'Create one now', 'wp-user-frontend' ) . '</a>';
        }

        /**
         * Filter the no directory message
         *
         * @since 4.3.0
         *
         * @param string $message The message HTML.
         */
        $message = apply_filters( 'wpuf_ud_no_directory_message', $message );

        return '<div class="wpuf-ud-notice">' . wp_kses_post( $message ) . '</div>';
    }
}
