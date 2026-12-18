<?php
/**
 * User Directory shortcodes on the new UI
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend;

use WeDevs\Wpuf\Platform\REST\Rate_Limit;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

/**
 * `[wpuf_user_listing id="N"]` and `[wpuf_user_listing_id N]` as the React
 * directory and profile (Renderer part `user_directory`), on a site running
 * the new UI. Whichever User Directory module registered the shortcodes
 * (free or Pro) keeps its PHP render for blocks, Elementor, theme template
 * overrides and the old id-less Pro shortcode: this only answers
 * `pre_do_shortcode_tag` when the React app mounts.
 *
 * The first screen comes in the boot data (no flash, no extra request);
 * everything after that goes through `wpuf/v1/user-directories/{id}/members`.
 *
 * @since WPUF_SINCE
 */
class Frontend_User_Directory {

    /**
     * Shortcode tags.
     *
     * @since WPUF_SINCE
     */
    const TAGS = [ 'wpuf_user_listing', 'wpuf_user_listing_id' ];

    /**
     * Constructor
     *
     * @since WPUF_SINCE
     */
    public function __construct() {
        add_filter( 'pre_do_shortcode_tag', [ $this, 'render' ], 20, 3 );
        // The admin list's member preview (`?wpuf_ud_preview=<id>`).
        add_action( 'template_redirect', [ $this, 'preview' ] );
        // The directory's background Gravatar checks (free and Pro).
        add_action( 'init', [ $this, 'gravatar_cron' ] );
    }

    /**
     * The directory alone on a bare page in its own layout, for the admin
     * list's members dialog (`?wpuf_ud_preview=<id>`, site admins only).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function preview() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view for site admins.
        $id = isset( $_GET['wpuf_ud_preview'] ) ? absint( wp_unslash( $_GET['wpuf_ud_preview'] ) ) : 0;

        if ( ! $id || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        show_admin_bar( false );
        $html = do_shortcode( '[wpuf_user_listing id="' . $id . '"]' );
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
        <?php wp_head(); ?>
<style>html{margin-top:0!important}body.wpuf-ud-preview{margin:0;padding:24px;background:#fff}</style>
</head>
<body class="wpuf-ud-preview">
        <?php
        echo $html; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- the shortcode's own escaped markup.
        wp_footer();
        ?>
</body>
</html>
        <?php
        exit;
    }

    /**
     * Run the background Gravatar checks the directory queues for a page of members.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function gravatar_cron() {
        add_action(
            'wpuf_ud_check_gravatars',
            function ( $ids ) {
                wpuf()->platform()->get( MemberService::class )->check_gravatars( $ids );
            }
        );
    }

    /**
     * The React directory in place of the module's render.
     *
     * @since WPUF_SINCE
     *
     * @param false|string $output Short-circuit output
     * @param string       $tag    Shortcode tag
     * @param array|string $atts   Attributes
     *
     * @return false|string
     */
    public function render( $output, $tag, $atts ) {
        if ( false !== $output || ! in_array( $tag, self::TAGS, true ) || ! shortcode_exists( $tag ) ) {
            return $output;
        }

        $renderer = wpuf()->platform()->get( Renderer::class );

        if ( ! $renderer->mounts( 'user_directory' ) || ! wpuf()->platform()->get( DirectoryService::class )->available() ) {
            return $output;
        }

        $members  = wpuf()->platform()->get( MemberService::class );
        $id       = $this->directory_id( $tag, (array) $atts, $members );
        $settings = $id ? $members->settings( $id ) : null;

        // A directory that is gone, in the trash or not published: say so.
        if ( null === $settings && $id && in_array( get_post_type( $id ), [ false, 'wpuf_user_listing' ], true ) ) {
            return $renderer->notice( $renderer->unavailable_message( $id, 'directory' ) );
        }

        // No directory at all: the module's own notice.
        if ( null === $settings ) {
            return $output;
        }

        return $renderer->markup( 'user_directory', $this->boot( $id, $settings, $members ), $this->skeleton(), 'wpuf-ud-root alignwide' );
    }

    /**
     * Whether every User Directory on this post renders as the React app
     * (new UI, the app built, no theme override, each shortcode resolvable
     * to a directory, no User Directory block). Pro uses it to leave its
     * classic directory scripts and sheets off the page.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Post $post Post
     *
     * @return bool
     */
    public function renders_post( $post ) {
        $content = $post instanceof \WP_Post ? (string) $post->post_content : '';

        if ( '' === $content || \WeDevs\Wpuf\Admin\Ui_Switch::is_classic_site() || false !== strpos( $content, '<!-- wp:wpuf-ud/' ) || ! wpuf()->platform()->get( Renderer::class )->mounts( 'user_directory' ) ) {
            return false;
        }

        if ( ! preg_match_all( '/' . get_shortcode_regex( self::TAGS ) . '/', $content, $matches, PREG_SET_ORDER ) ) {
            return false;
        }

        $members = wpuf()->platform()->get( MemberService::class );

        foreach ( $matches as $match ) {
            $id = $this->directory_id( $match[2], (array) shortcode_parse_atts( $match[3] ), $members );

            if ( ! $id || null === $members->settings( $id ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * The directory a shortcode shows: its id; free's id-less shortcode
     * shows the first directory, Pro's id-less (legacy) one stays PHP.
     *
     * @param string        $tag     Tag
     * @param array         $atts    Attributes
     * @param MemberService $members Members
     *
     * @return int
     */
    private function directory_id( $tag, array $atts, MemberService $members ) {
        if ( 'wpuf_user_listing_id' === $tag ) {
            return absint( $atts ? reset( $atts ) : 0 );
        }

        if ( ! empty( $atts['id'] ) ) {
            return absint( $atts['id'] );
        }

        return wpuf()->platform()->get( DirectoryService::class )->is_pro() ? 0 : $members->first_id();
    }

    /**
     * Boot data: settings the app needs, the visitor's query from the URL
     * and the first screen (a page of members, or a profile).
     *
     * @param int           $id       Directory id
     * @param array         $settings Settings
     * @param MemberService $members  Members
     *
     * @return array
     */
    private function boot( $id, array $settings, MemberService $members ) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only view state from the URL.
        $browse = $members->browse( $settings );
        $query  = [
            'search'    => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '',
            'search_by' => isset( $_GET['search_by'] ) ? sanitize_key( wp_unslash( $_GET['search_by'] ) ) : '',
            'orderby' => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '',
            'order'   => isset( $_GET['order'] ) && in_array( $_GET['order'], [ 'asc', 'desc' ], true ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '',
            'page'    => isset( $_GET['dir_page'] ) ? min( 10000, max( 1, absint( $_GET['dir_page'] ) ) ) : 1,
        ];

        // The REST search limit also guards a search typed into the page URL.
        if ( '' !== $query['search'] && ! wpuf()->platform()->get( Rate_Limit::class )->allow( 'ud_search', 60 ) ) {
            $query['search']    = '';
            $query['search_by'] = '';
        }
        $tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        $key    = $this->profile_key();
        // phpcs:enable

        /**
         * Filters the visitor's list query read from the page URL (Pro: the
         * A-Z letter, member tag and facets, validated as the members route
         * validates its `wpuf_ud_member_query_params`).
         *
         * @since WPUF_SINCE
         *
         * @param array $query    { search, search_by, orderby, order, page }
         * @param array $settings Directory settings
         * @param int   $id       Directory id
         */
        $query = (array) apply_filters( 'wpuf_ud_boot_query', $query, $settings, $id );

        // The visitor's Grid / List choice; the switch needs the layout the admin set.
        $configured = sanitize_key( (string) ( $settings['directory_layout'] ?? 'layout-3' ) );
        $settings   = $members->for_view( $settings, $query );

        $user = '' !== $key ? $members->member( $settings, $key ) : null;
        $base = get_permalink();

        $boot = [
            'id'            => $id,
            'layout'        => sanitize_key( (string) ( $settings['directory_layout'] ?? 'layout-3' ) ),
            'gridLayout'    => $configured,
            'profileLayout' => sanitize_key( (string) ( $settings['profile_layout'] ?? 'layout-2' ) ),
            'browse'        => $browse,
            'pro'           => wpuf()->platform()->get( DirectoryService::class )->is_pro(),
            'columns'       => $members->columns( $settings ),
            'avatarSize'    => absint( $settings['avatar_size'] ?? 0 ) ? absint( $settings['avatar_size'] ) : 128,
            'query'         => $query,
            'links'         => [
                'base'   => $base ? $base : home_url( '/' ),
                // The modules add a /<page>/<member>/ rewrite for published pages only.
                'pretty' => (bool) get_option( 'permalink_structure' ) && is_page(),
            ],
            'members'       => $user ? null : $members->members( $id, $settings, $query ),
            'profile'       => $user ? $members->profile( $user, $settings, $id ) : null,
            'tab'           => $tab,
        ];

        /**
         * Filters a directory's boot data (Pro: the A-Z index, the faceted
         * filter and copy link settings the list shows).
         *
         * @since WPUF_SINCE
         *
         * @param array $boot     Boot data
         * @param array $settings Directory settings
         * @param int   $id       Directory id
         */
        return (array) apply_filters( 'wpuf_ud_boot', $boot, $settings, $id );
    }

    /**
     * The member asked for in the URL: the pretty `/<page>/<member>/`
     * query var, or develop's `?wpuf_user=` (free) / `?user_id=`,
     * `?username=`, `?user=`, `?id=` (Pro).
     *
     * @return string
     */
    private function profile_key() {
        $key = (string) get_query_var( 'wpuf_user_profile' );

        if ( '' !== $key ) {
            return $key;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only view state from the URL.
        foreach ( [ 'wpuf_user', 'user_id', 'username', 'user', 'id' ] as $param ) {
            if ( isset( $_GET[ $param ] ) && '' !== $_GET[ $param ] ) {
                return sanitize_text_field( wp_unslash( $_GET[ $param ] ) );
            }
        }
        // phpcs:enable

        return '';
    }

    /**
     * Placeholder cards until the app mounts.
     *
     * @return string
     */
    private function skeleton() {
        $card = '<div class="wpuf-ud-card wpuf-ud-card--skeleton"><span class="wpuf-skeleton" style="width:96px;height:96px;border-radius:999px"></span><span class="wpuf-skeleton" style="width:60%;height:18px"></span><span class="wpuf-skeleton" style="width:80%;height:12px"></span><span class="wpuf-skeleton" style="width:110px;height:36px"></span></div>';

        return '<div class="wpuf-ud wpuf-ud--boot" aria-busy="true"><div class="wpuf-ud-grid">' . str_repeat( $card, 3 ) . '</div></div>';
    }
}
