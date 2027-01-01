<?php
/**
 * User Directory members REST controller (frontend)
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\REST\Controllers;

use WeDevs\Wpuf\Platform\REST\Rate_Limit;
use WeDevs\Wpuf\Platform\REST\RestController;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `wpuf/v1/user-directories/{id}/members`: what a published directory
 * shows visitors, as JSON for the React directory and profile.
 *
 * - `GET members` (search, orderby, order, page, and the parameters Pro adds
 *   through `wpuf_ud_member_query_params`): one page of members
 * - `GET members/{user}`: a member's profile
 * - `GET members/{user}/(posts|comments|file)` (page): a profile tab
 *
 * Public by design (the directory page is public), so: only published
 * directories (404 otherwise), only members the directory lists, the
 * contact fields per `wpuf_ud_show_contact_info`, searches rate limited.
 *
 * @since WPUF_SINCE
 */
class UserDirectoryMembersController extends RestController {

    /**
     * @var string
     */
    protected $resource = 'user_directory_member';

    /**
     * @var MemberService
     */
    private $members;

    /**
     * @var Rate_Limit
     */
    private $limiter;

    /**
     * Constructor
     *
     * @since WPUF_SINCE
     *
     * @param MemberService $members Members
     * @param Rate_Limit    $limiter Rate limit
     */
    public function __construct( MemberService $members, Rate_Limit $limiter ) {
        $this->members = $members;
        $this->limiter = $limiter;
    }

    /**
     * Register the routes.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_routes() {
        $base = '/user-directories/(?P<id>\d+)/members';
        $id   = [
            'id' => [
                'type'     => 'integer',
                'required' => true,
                'minimum'  => 1,
            ],
        ];
        $user = $id + [
            'user' => [
                'type'     => 'integer',
                'required' => true,
                'minimum'  => 1,
            ],
        ];
        $page = [
            'page' => [
                'type'    => 'integer',
                'default' => 1,
                'minimum' => 1,
                'maximum' => 10000,
            ],
        ];

        $this->route(
            $base,
            WP_REST_Server::READABLE,
            'get_members',
            [ $this, 'can_read' ],
            $id + $page + [
                'search'  => [
                    'type'              => 'string',
                    'default'           => '',
                    'maxLength'         => 100,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'orderby'   => [
                    'type'              => 'string',
                    'default'           => '',
                    'maxLength'         => 64,
                    'sanitize_callback' => 'sanitize_key',
                ],
                'search_by' => [
                    'type'              => 'string',
                    'default'           => '',
                    'maxLength'         => 64,
                    'sanitize_callback' => 'sanitize_key',
                ],
                'order'   => [
                    'type'    => 'string',
                    'default' => '',
                    'enum'    => [ '', 'asc', 'desc' ],
                ],
            ] + $this->members->query_params()
        );
        $this->route( $base . '/(?P<user>\d+)', WP_REST_Server::READABLE, 'get_member', [ $this, 'can_read' ], $user );
        $this->route(
            $base . '/(?P<user>\d+)/(?P<tab>posts|comments|file)',
            WP_REST_Server::READABLE,
            'get_tab',
            [ $this, 'can_read' ],
            $user + $page + [
                'tab' => [
                    'type'     => 'string',
                    'required' => true,
                    'enum'     => [ 'posts', 'comments', 'file' ],
                ],
            ]
        );
    }

    /**
     * Anyone may read a published directory.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return true|WP_Error
     */
    public function can_read( WP_REST_Request $request ) {
        if ( null === $this->members->settings( (int) $request['id'] ) ) {
            return $this->error( 'not_found', __( 'This directory is not available.', 'wp-user-frontend' ), 404 );
        }

        return true;
    }

    /**
     * One page of members.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function get_members( WP_REST_Request $request ) {
        $search = (string) $request['search'];

        // Searching and filtering (an add-on's `facets`) walk the users table: keep scrapers to a human pace.
        if ( ( '' !== $search || ! empty( $request['facets'] ) ) && ! $this->limiter->allow( 'ud_search', 60 ) ) {
            return $this->error( 'too_many_requests', __( 'Too many searches. Please wait a moment and try again.', 'wp-user-frontend' ), 429 );
        }

        $id    = (int) $request['id'];
        $query = [
            'search'    => $search,
            'search_by' => (string) $request['search_by'],
            'orderby'   => (string) $request['orderby'],
            'order'     => (string) $request['order'],
            'page'      => (int) $request['page'],
        ];

        // Pro's parameters (A-Z letter, tag, facets), sanitized by their own callbacks.
        foreach ( array_keys( $this->members->query_params() ) as $key ) {
            if ( null !== $request->get_param( $key ) && ! isset( $query[ $key ] ) ) {
                $query[ $key ] = $request->get_param( $key );
            }
        }

        return rest_ensure_response( $this->members->members( $id, $this->members->settings( $id ), $query ) );
    }

    /**
     * A member's profile.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function get_member( WP_REST_Request $request ) {
        // Profiles carry contact details: no walking every member id (security pass 2026-12-10).
        if ( ! $this->limiter->allow( 'ud_profile', 60 ) ) {
            return $this->error( 'too_many', __( 'Too many requests. Please wait a moment.', 'wp-user-frontend' ), 429 );
        }

        $id       = (int) $request['id'];
        $settings = $this->members->settings( $id );
        $user     = $this->member( $settings, $request );

        return is_wp_error( $user ) ? $user : rest_ensure_response( $this->members->profile( $user, $settings, $id ) );
    }

    /**
     * A page of a profile tab.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function get_tab( WP_REST_Request $request ) {
        if ( ! $this->limiter->allow( 'ud_profile', 60 ) ) {
            return $this->error( 'too_many', __( 'Too many requests. Please wait a moment.', 'wp-user-frontend' ), 429 );
        }

        $settings = $this->members->settings( (int) $request['id'] );
        $user     = $this->member( $settings, $request );
        $tab      = (string) $request['tab'];

        if ( is_wp_error( $user ) ) {
            return $user;
        }

        if ( ! in_array( $tab, wp_list_pluck( $this->members->tabs( $settings ), 'key' ), true ) ) {
            return $this->error( 'not_found', __( 'This tab is not available.', 'wp-user-frontend' ), 404 );
        }

        return rest_ensure_response( $this->members->tab( $user, $settings, $tab, (int) $request['page'] ) );
    }

    /**
     * The requested member, when the directory lists them.
     *
     * @param array           $settings Settings
     * @param WP_REST_Request $request  Request
     *
     * @return \WP_User|WP_Error
     */
    private function member( array $settings, WP_REST_Request $request ) {
        $user = get_user_by( 'id', (int) $request['user'] );

        if ( ! $user || ! $this->members->lists( $settings, $user ) ) {
            return $this->error( 'not_found', __( 'This profile is not available.', 'wp-user-frontend' ), 404 );
        }

        return $user;
    }
}
