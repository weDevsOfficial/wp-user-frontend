<?php
/**
 * REST: the admin Dashboard numbers
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\REST\Controllers;

use WeDevs\Wpuf\AI\Services\Provider_Settings;
use WeDevs\Wpuf\Platform\Caps;
use WeDevs\Wpuf\Platform\Onboarding\Pages;
use WeDevs\Wpuf\Platform\REST\RestController;
use WeDevs\Wpuf\Platform\Setup\Prerequisites;
use WeDevs\Wpuf\Platform\Stores\Stores;
use WP_REST_Server;

/**
 * `wpuf/v1/admin/dashboard`: what User Frontend > Dashboard shows (stat
 * tiles, recent forms, the getting started checklist), read in a few grouped
 * queries. For the WPUF admin role.
 *
 * @since WPUF_SINCE
 */
class AdminDashboardController extends RestController {

    /**
     * Resource name for error codes.
     *
     * @var string
     */
    protected $resource = 'admin_dashboard';

    /**
     * Days of the stat period.
     *
     * @var int
     */
    const DAYS = 30;

    /**
     * {@inheritDoc}
     */
    public function register_routes() {
        $this->route( '/admin/dashboard', WP_REST_Server::READABLE, 'get_summary', $this->permission( Caps::MANAGE_FORMS ) );
    }

    /**
     * GET /admin/dashboard
     *
     * @since WPUF_SINCE
     *
     * @return \WP_REST_Response
     */
    public function get_summary() {
        $is_pro   = wpuf_is_pro_active();
        $payments = wpuf_is_checkbox_or_toggle_on( Stores::settings()->get( 'wpuf_payment', 'enable_payment', 'on' ) );
        $types    = $is_pro ? [ 'wpuf_forms', 'wpuf_profile' ] : [ 'wpuf_forms' ];
        $forms    = $this->form_counts( $types );
        $posts    = $this->submission_counts();
        $pages    = $this->page_flags();
        $user     = wp_get_current_user();
        $gateways = ( new Prerequisites() )->active_gateways();
        $plans    = Stores::subscriptions()->published_count();
        $revenue  = $payments ? $this->revenue() : null;

        return rest_ensure_response(
            [
                'first_name' => '' !== $user->first_name ? $user->first_name : $user->display_name,
                'is_pro'     => $is_pro,
                'payments'   => $payments,
                'ai'         => (bool) wpuf()->platform()->get( Provider_Settings::class )->status()['configured'],
                'days'       => self::DAYS,
                'stats'      => [
                    'post_forms'         => $forms['wpuf_forms'],
                    'registration_forms' => $is_pro ? $forms['wpuf_profile'] : null,
                    'submissions'        => [
                        'current'  => $posts['current'],
                        'previous' => $posts['previous'],
                    ],
                    'members'            => $this->member_counts(),
                    'revenue'            => $revenue,
                ],
                'recent_forms' => $this->recent_forms( $types ),
                'checklist'    => [
                    'pages'      => $pages['pages'],
                    'form'       => $forms['wpuf_forms'] > 0,
                    'placed'     => $pages['placed'],
                    'payments'   => ! empty( $gateways ) || $plans > 0,
                    'submission' => $posts['total'] > 0,
                ],
            ]
        );
    }

    /**
     * Forms per type (not trashed).
     *
     * @param string[] $types Post types
     *
     * @return int[] type => count
     */
    private function form_counts( array $types ) {
        $rows = Stores::forms()->count_by_type( $types );
        $out  = [
            'wpuf_forms'   => 0,
            'wpuf_profile' => 0,
        ];

        foreach ( (array) $rows as $row ) {
            $out[ $row->post_type ] = (int) $row->total;
        }

        return $out;
    }

    /**
     * Posts submitted through a WPUF form: this period, the one before, all.
     *
     * @return int[] current, previous, total
     */
    private function submission_counts() {
        // post_date: drafts have no GMT date yet.
        list( $start, $before ) = $this->periods( 'site' );
        $row                    = Stores::submissions()->period_counts( $start, $before );

        return [
            'current'  => $row ? (int) $row->current : 0,
            'previous' => $row ? (int) $row->previous : 0,
            'total'    => $row ? (int) $row->total : 0,
        ];
    }

    /**
     * WordPress users registered this period and the one before (all users,
     * not only those who signed up through a WPUF form).
     *
     * @return int[] current, previous
     */
    private function member_counts() {
        // user_registered is stored in GMT.
        list( $start, $before ) = $this->periods( 'gmt' );
        $row                    = Stores::users()->registered_counts( $start, $before );

        return [
            'current'  => $row ? (int) $row->current : 0,
            'previous' => $row ? (int) $row->previous : 0,
        ];
    }

    /**
     * Completed payments this period and the one before (what the buyer paid,
     * as the Transactions screen totals them).
     *
     * @return array current (price text), current_raw, previous_raw
     */
    private function revenue() {
        // Rows are stored with current_time( 'mysql' ): site time.
        list( $start, $before ) = $this->periods( 'site' );
        $row                    = Stores::transactions()->completed_revenue( $start, $before );
        $current  = $row ? (float) $row->current : 0.0;
        $previous = $row ? (float) $row->previous : 0.0;

        return [
            'current'      => html_entity_decode( wp_strip_all_tags( wpuf_format_price( $current ) ), ENT_QUOTES, 'UTF-8' ),
            'current_raw'  => $current,
            'previous_raw' => $previous,
        ];
    }

    /**
     * The last five forms edited.
     *
     * @param string[] $types Post types
     *
     * @return array[]
     */
    private function recent_forms( array $types ) {
        $posts = Stores::forms()->recent( $types, 5 );

        return array_map(
            function ( $post ) {
                return [
                    'id'       => (int) $post->ID,
                    'title'    => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'wp-user-frontend' ),
                    'type'     => 'wpuf_profile' === $post->post_type ? 'registration' : 'post',
                    'status'   => $post->post_status,
                    'modified' => mysql_to_rfc3339( $post->post_modified_gmt ),
                ];
            },
            $posts
        );
    }

    /**
     * Whether the plugin's pages exist (published pages holding the dashboard,
     * account and login shortcodes) and whether a published page or post holds
     * a form (shortcode or block). One content read.
     *
     * @return bool[] pages, placed
     */
    private function page_flags() {
        $rows   = Stores::posts()->published_with_wpuf_content();
        $lookup = new Pages();
        $found  = [];
        $placed = false;

        foreach ( (array) $rows as $row ) {
            $content = (string) $row->post_content;
            $placed  = $placed || $lookup->content_has_shortcode( $content, 'wpuf_form' ) || false !== strpos( $content, 'wp:wpuf/post-form' );

            if ( 'page' !== $row->post_type ) {
                continue;
            }

            foreach ( [ 'wpuf_dashboard', 'wpuf_account', 'wpuf-login' ] as $tag ) {
                if ( $lookup->content_has_shortcode( $content, $tag ) ) {
                    $found[ $tag ] = true;
                }
            }
        }

        return [
            'pages'  => 3 === count( $found ),
            'placed' => $placed,
        ];
    }

    /**
     * Start of this period and of the one before, in GMT or site time.
     *
     * @param string $clock gmt|site
     *
     * @return string[] [ start, before ] (MySQL datetimes)
     */
    private function periods( $clock ) {
        $now = 'gmt' === $clock ? time() : (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with site-time rows.

        return [
            gmdate( 'Y-m-d H:i:s', $now - self::DAYS * DAY_IN_SECONDS ),
            gmdate( 'Y-m-d H:i:s', $now - 2 * self::DAYS * DAY_IN_SECONDS ),
        ];
    }
}
