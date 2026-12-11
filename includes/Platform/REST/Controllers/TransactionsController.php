<?php
/**
 * Transactions REST controller
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\REST\Controllers;

use WeDevs\Wpuf\Platform\Caps;
use WeDevs\Wpuf\Platform\REST\RestController;
use WeDevs\Wpuf\Platform\Transactions\TransactionService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `wpuf/v1/admin/transactions`: the list (status tab, search, gateway, date
 * range, sort, page) for the subscription managers, and accept / reject /
 * delete for site administrators (the classic page's accept already needed
 * `manage_options`; reject and delete had no check).
 *
 * @since WPUF_SINCE
 */
class TransactionsController extends RestController {

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'admin/transactions';

    /**
     * Resource name in error codes.
     *
     * @var string
     */
    protected $resource = 'transactions';

    /**
     * The transactions.
     *
     * @var TransactionService
     */
    private $transactions;

    /**
     * Constructor.
     *
     * @since WPUF_SINCE
     *
     * @param TransactionService|null $transactions The transactions
     */
    public function __construct( $transactions = null ) {
        $this->transactions = $transactions ? $transactions : new TransactionService();
    }

    /**
     * Register the routes.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_routes() {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => $this->permission( Caps::MANAGE_SUBSCRIPTIONS ),
                    'args'                => [
                        'status'  => [
                            'type'    => 'string',
                            'enum'    => TransactionService::STATUSES,
                            'default' => 'all',
                        ],
                        'gateway' => [
                            'type'              => 'string',
                            'default'           => '',
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                        'from'    => [
                            'type'    => 'string',
                            'default' => '',
                            'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
                        ],
                        'to'      => [
                            'type'    => 'string',
                            'default' => '',
                            'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
                        ],
                        // One user's / pack's / coupon's payments (0: all).
                        'user_id'   => [
                            'type'    => 'integer',
                            'default' => 0,
                            'minimum' => 0,
                        ],
                        'pack_id'   => [
                            'type'    => 'integer',
                            'default' => 0,
                            'minimum' => 0,
                        ],
                        'coupon_id' => [
                            'type'    => 'integer',
                            'default' => 0,
                            'minimum' => 0,
                        ],
                    ] + $this->collection_args( TransactionService::ORDERBY, 'created', [ 'per_page' => null ] ),
                ],
            ]
        );

        // Payment webhook deliveries (the screen's Webhook events section).
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/webhooks',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_webhook_events' ],
                    'permission_callback' => $this->permission( Caps::MANAGE_SUBSCRIPTIONS ),
                    'args'                => [
                        'status'    => [
                            'type'    => 'string',
                            'enum'    => array_merge( [ 'all' ], TransactionService::WEBHOOK_STATUSES ),
                            'default' => 'all',
                        ],
                        'gateway'   => [
                            'type'              => 'string',
                            'default'           => '',
                            'sanitize_callback' => 'sanitize_key',
                        ],
                        // A payment, subscription or event id (or part of one).
                        'reference' => [
                            'type'              => 'string',
                            'default'           => '',
                            'maxLength'         => 191,
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                        'page'      => [
                            'type'    => 'integer',
                            'default' => 1,
                            'minimum' => 1,
                        ],
                        'per_page'  => [
                            'type'    => 'integer',
                            'default' => 20,
                            'minimum' => 1,
                            'maximum' => 100,
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<action>accept|reject|delete)',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'run_action' ],
                    'permission_callback' => [ $this, 'can_manage_site' ],
                    'args'                => [
                        'items' => [
                            'type'     => 'array',
                            'required' => true,
                            'minItems' => 1,
                            'maxItems' => 200,
                            'items'    => [
                                'type'       => 'object',
                                'properties' => [
                                    'kind' => [
                                        'type' => 'string',
                                        'enum' => [ TransactionService::KIND_TRANSACTION, TransactionService::KIND_ORDER ],
                                    ],
                                    'id'   => [
                                        'type'    => 'integer',
                                        'minimum' => 1,
                                    ],
                                ],
                                'required'   => [ 'kind', 'id' ],
                            ],
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Who may accept, reject and delete.
     *
     * @since WPUF_SINCE
     *
     * @return true|WP_Error
     */
    public function can_manage_site() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error( 'wpuf_rest_unauthorized', __( 'You must be logged in.', 'wp-user-frontend' ), [ 'status' => 401 ] );
        }

        if ( ! Caps::can( Caps::MANAGE_SITE ) ) {
            return new WP_Error( 'wpuf_rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'wp-user-frontend' ), [ 'status' => 403 ] );
        }

        return true;
    }

    /**
     * A page of rows, the tab counts and totals. A `per_page` sent is saved
     * for the user.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_items( $request ) {
        $per_page = $request['per_page'];

        if ( $per_page ) {
            $this->transactions->save_per_page( $per_page );
        } else {
            $per_page = $this->transactions->per_page();
        }

        $result = $this->transactions->query(
            [
                'status'   => $request['status'],
                'search'   => $request['search'],
                'gateway'  => $request['gateway'],
                'from'     => $request['from'],
                'to'       => $request['to'],
                'user_id'  => (int) $request['user_id'],
                'pack_id'  => (int) $request['pack_id'],
                'coupon_id' => (int) $request['coupon_id'],
                'orderby'  => $request['orderby'],
                'order'    => $request['order'],
                'page'     => $request['page'],
                'per_page' => $per_page,
            ]
        );

        return rest_ensure_response(
            [
                'items'    => $result['items'],
                'total'    => $result['total'],
                'per_page' => (int) $per_page,
                'counts'   => $result['counts'],
                'scope'    => (object) $this->scope_labels( $request ),
            ]
        );
    }

    /**
     * Names of the user / pack / coupon a list is narrowed to (filter chips).
     * Payer names already show in the list for who may read it.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return array user_id|pack_id|coupon_id => label
     */
    private function scope_labels( $request ) {
        $labels = [];
        $user   = (int) $request['user_id'] ? get_userdata( (int) $request['user_id'] ) : false;

        if ( $user ) {
            $labels['user_id'] = $user->display_name;
        }

        foreach ( [
            'pack_id'   => 'wpuf_subscription',
            'coupon_id' => 'wpuf_coupon',
        ] as $key => $post_type ) {
            $post = (int) $request[ $key ] ? get_post( (int) $request[ $key ] ) : null;

            if ( $post && $post_type === $post->post_type ) {
                $labels[ $key ] = wp_strip_all_tags( $post->post_title );
            }
        }

        return $labels;
    }

    /**
     * Accept, reject or delete rows.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function run_action( $request ) {
        $result = $this->transactions->run( $request['action'], (array) $request['items'] );

        $messages = [
            /* translators: %d: number of payments */
            'accept' => _n( '%d payment accepted.', '%d payments accepted.', $result['done'], 'wp-user-frontend' ),
            /* translators: %d: number of payments */
            'reject' => _n( '%d payment rejected.', '%d payments rejected.', $result['done'], 'wp-user-frontend' ),
            /* translators: %d: number of transactions */
            'delete' => _n( '%d transaction deleted.', '%d transactions deleted.', $result['done'], 'wp-user-frontend' ),
        ];

        $result['message'] = sprintf( $messages[ $request['action'] ], $result['done'] );
        $result['counts']  = $this->transactions->counts();

        return rest_ensure_response( $result );
    }

    /**
     * A page of payment webhook events.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_webhook_events( $request ) {
        return rest_ensure_response(
            $this->transactions->webhook_events(
                [
                    'status'    => $request['status'],
                    'gateway'   => $request['gateway'],
                    'reference' => $request['reference'],
                    'page'      => (int) $request['page'],
                    'per_page'  => (int) $request['per_page'],
                ]
            )
        );
    }
}
