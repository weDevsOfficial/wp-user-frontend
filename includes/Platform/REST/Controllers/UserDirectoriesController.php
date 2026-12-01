<?php
/**
 * User directories REST controller
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\REST\Controllers;

use WeDevs\Wpuf\Platform\Caps;
use WeDevs\Wpuf\Platform\REST\RestController;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `wpuf/v1/admin/user-directories`: User Frontend > User Directories in the
 * new UI (list, setup, trash / restore / duplicate / delete). The menu page
 * needs `manage_options` (develop), so every route does too. develop's
 * `wpuf/v1/user_directory` routes stay for the classic screen and blocks.
 *
 * @since WPUF_SINCE
 */
class UserDirectoriesController extends RestController {

    /**
     * @var string
     */
    protected $rest_base = 'admin/user-directories';

    /**
     * @var string
     */
    protected $resource = 'user_directory';

    /**
     * @var DirectoryService
     */
    private $service;

    /**
     * @var UserDirectoryStore
     */
    private $store;

    /**
     * @since WPUF_SINCE
     *
     * @param DirectoryService   $service Directory service
     * @param UserDirectoryStore $store   Directory store
     */
    public function __construct( DirectoryService $service, UserDirectoryStore $store ) {
        $this->service = $service;
        $this->store   = $store;
    }

    /**
     * Register routes (only while a User Directory module runs).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_routes() {
        if ( ! $this->service->available() ) {
            return;
        }

        $permission = $this->permission( Caps::MANAGE_SITE );
        $id         = [
            'id' => [
                'type'     => 'integer',
                'minimum'  => 1,
                'required' => true,
            ],
        ];
        $save       = [
            'title'    => [
                'type'      => 'string',
                'default'   => '',
                'maxLength' => 200,
            ],
            'settings' => [
                'type'    => 'object',
                'default' => [],
            ],
        ];

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => $permission,
                    'args'                => [
                        'status'   => [
                            'type'    => 'string',
                            'enum'    => [ 'all', 'publish', 'draft', 'trash' ],
                            'default' => 'all',
                        ],
                        'search'   => [
                            'type'              => 'string',
                            'default'           => '',
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                        'page'     => [
                            'type'    => 'integer',
                            'minimum' => 1,
                            'default' => 1,
                        ],
                        'per_page' => [
                            'type'    => 'integer',
                            'minimum' => 1,
                            'maximum' => 100,
                            'default' => 10,
                        ],
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => $permission,
                    'args'                => $save,
                ],
            ]
        );

        // How many users a roles / exclusion choice lists (the setup page's "no members yet" warning).
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/member-count',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_member_count' ],
                    'permission_callback' => $permission,
                    'args'                => [
                        'roles'   => [
                            'type'    => 'array',
                            'items'   => [ 'type' => 'string' ],
                            'default' => [],
                        ],
                        'exclude' => [
                            'type'    => 'array',
                            'items'   => [ 'type' => 'integer' ],
                            'default' => [],
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>\d+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item' ],
                    'permission_callback' => $permission,
                    'args'                => $id,
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => $permission,
                    'args'                => $id + $save,
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_item' ],
                    'permission_callback' => $permission,
                    'args'                => $id,
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>\d+)/(?P<action>trash|restore|duplicate)',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'run_action' ],
                    'permission_callback' => $permission,
                    'args'                => $id,
                ],
            ]
        );
    }

    /**
     * A page of directories with the status counts.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_items( $request ) {
        $status = $request['status'];
        $page   = $this->service->list_page(
            [
                'status'   => 'all' === $status ? '' : $status,
                'search'   => $request['search'],
                'page'     => $request['page'],
                'per_page' => $request['per_page'],
            ]
        );

        return rest_ensure_response(
            [
                'items'       => $page['items'],
                'total'       => $page['total'],
                'total_pages' => (int) ceil( $page['total'] / $request['per_page'] ),
                'counts'      => $page['counts'],
                'can_create'  => ! $this->service->reached_limit(),
            ]
        );
    }

    /**
     * One directory with its settings.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_item( $request ) {
        $directory = $this->service->get( $request['id'] );

        return $directory ? rest_ensure_response( $directory ) : $this->not_found();
    }

    /**
     * Create a directory.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function create_item( $request ) {
        return $this->saved( $this->service->save( 0, $request['title'], (array) $request['settings'] ), 201 );
    }

    /**
     * Update a directory.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        if ( ! $this->store->exists( $request['id'] ) ) {
            return $this->not_found();
        }

        return $this->saved( $this->service->save( $request['id'], $request['title'], (array) $request['settings'] ), 200 );
    }

    /**
     * Delete a directory for good.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function delete_item( $request ) {
        if ( ! $this->store->exists( $request['id'] ) ) {
            return $this->not_found();
        }

        if ( ! $this->store->delete( $request['id'] ) ) {
            return $this->error( 'delete_failed', __( 'Failed to delete directory.', 'wp-user-frontend' ), 500 );
        }

        return rest_ensure_response( [ 'deleted' => true ] );
    }

    /**
     * Trash, restore or duplicate (duplicate is Pro's).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function run_action( $request ) {
        $id = (int) $request['id'];

        if ( ! $this->store->exists( $id ) ) {
            return $this->not_found();
        }

        switch ( $request['action'] ) {
            case 'trash':
                $done = $this->store->trash( $id );
                break;

            case 'restore':
                $done = $this->store->restore( $id );
                break;

            default:
                if ( ! $this->service->is_pro() ) {
                    return $this->error( 'pro_only', __( 'Duplicating a directory needs the Pro version.', 'wp-user-frontend' ), 403 );
                }

                return $this->saved( $this->store->duplicate( $id ), 201 );
        }

        if ( ! $done ) {
            return $this->error( 'action_failed', __( 'The directory could not be changed.', 'wp-user-frontend' ), 500 );
        }

        return rest_ensure_response( $this->service->get( $id ) );
    }

    /**
     * The saved directory, or the save error.
     *
     * @param int|\WP_Error $id     Directory id
     * @param int           $status HTTP status
     *
     * @return \WP_REST_Response|\WP_Error
     */
    private function saved( $id, $status ) {
        if ( is_wp_error( $id ) ) {
            $data = $id->get_error_data();

            return $this->error( 'save_failed', $id->get_error_message(), is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 500 );
        }

        $response = rest_ensure_response( $this->service->get( $id ) );
        $response->set_status( $status );

        return $response;
    }

    /**
     * @return \WP_Error
     */
    private function not_found() {
        return $this->error( 'not_found', __( 'Directory not found.', 'wp-user-frontend' ), 404 );
    }

    /**
     * GET /admin/user-directories/member-count: users the given roles list.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_member_count( $request ) {
        $roles = array_values( array_intersect( array_map( 'sanitize_key', (array) $request['roles'] ), array_merge( [ 'all' ], array_keys( wp_roles()->get_names() ) ) ) );

        return rest_ensure_response(
            [
                'count' => $this->service->member_count(
                    [
                        'roles'         => $roles,
                        'exclude_users' => array_map( 'absint', (array) $request['exclude'] ),
                    ]
                ),
            ]
        );
    }
}
