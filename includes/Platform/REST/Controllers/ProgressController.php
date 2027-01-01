<?php
/**
 * REST: save progress of a half-filled form
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\REST\Controllers;

use WeDevs\Wpuf\Frontend\Forms\Progress_Service;
use WeDevs\Wpuf\Platform\REST\Rate_Limit;
use WeDevs\Wpuf\Platform\REST\RestController;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `GET wpuf/v1/forms/{id}/progress` (the visitor's own saved progress),
 * `PUT wpuf/v1/forms/{id}/progress` (save it) and
 * `DELETE wpuf/v1/forms/{id}/progress` ("Start over"), for post and
 * registration forms with "Save progress" on (wpuf-pro#2057). Open to guests
 * (most registration visitors): the form's progress nonce from the schema,
 * the setting, and a per-visitor rate limit gate every call; the service only
 * ever reads or writes the calling visitor's own entry.
 *
 * @since WPUF_SINCE
 */
class ProgressController extends RestController {

    /**
     * @var Progress_Service
     */
    protected $progress;

    /**
     * @var Rate_Limit
     */
    protected $limiter;

    /**
     * @since WPUF_SINCE
     *
     * @param Progress_Service $progress Progress service
     * @param Rate_Limit       $limiter  Rate limiter
     */
    public function __construct( Progress_Service $progress, Rate_Limit $limiter ) {
        $this->progress = $progress;
        $this->limiter  = $limiter;
    }

    /**
     * {@inheritDoc}
     */
    public function register_routes() {
        $args = [
            'id'         => [
                'type'     => 'integer',
                'required' => true,
                'minimum'  => 1,
            ],
            'wpuf_nonce' => [
                'type'     => 'string',
                'required' => true,
            ],
        ];

        $this->route(
            '/forms/(?P<id>\d+)/progress', WP_REST_Server::EDITABLE, 'save', [ $this, 'can_use' ], $args + [
				'values' => [
					'type'     => 'object',
					'required' => true,
				],
				'step'   => [
					'type'    => 'integer',
					'default' => 0,
					'minimum' => 0,
				],
			]
        );
        $this->route( '/forms/(?P<id>\d+)/progress', WP_REST_Server::READABLE, 'show', [ $this, 'can_use' ], $args );
        $this->route( '/forms/(?P<id>\d+)/progress', WP_REST_Server::DELETABLE, 'clear', [ $this, 'can_use' ], $args );
    }

    /**
     * The form has the setting on and the progress nonce matches. Nothing is
     * counted here: WordPress asks again for every method of the route.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return true|WP_Error
     */
    public function can_use( WP_REST_Request $request ) {
        $form_id = (int) $request['id'];

        if ( ! $this->progress->enabled( $form_id ) ) {
            return $this->error( 'progress_off', __( 'This form does not save progress.', 'wp-user-frontend' ), 404 );
        }

        // Only who may fill the form in (guests on guest forms, the form's roles).
        $access = $this->progress->can_access( $form_id );

        if ( is_wp_error( $access ) ) {
            return $access;
        }

        if ( ! wp_verify_nonce( sanitize_key( (string) $request['wpuf_nonce'] ), 'wpuf_progress_' . $form_id ) ) {
            return $this->error( 'expired', __( 'Your session has expired. Please reload the page and try again.', 'wp-user-frontend' ), 403 );
        }

        return true;
    }

    /**
     * The answer to a visitor who is over the limit. Reading has its own
     * count, so a form still opens with what was saved.
     *
     * @param string $key Limit key
     *
     * @return WP_Error|null
     */
    private function over_limit( $key ) {
        if ( $this->limiter->allow( $key, 40, MINUTE_IN_SECONDS ) ) {
            return null;
        }

        return $this->error( 'too_many', __( 'Too many saves. Please wait a moment.', 'wp-user-frontend' ), 429 );
    }

    /**
     * GET /forms/{id}/progress: the visitor's own saved progress (never in the
     * page HTML, so a page cache cannot hand it to someone else).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function show( WP_REST_Request $request ) {
        $limited = $this->over_limit( 'progress_read' );

        if ( $limited ) {
            return $limited;
        }

        $response = rest_ensure_response( [ 'progress' => $this->progress->restore( (int) $request['id'] ) ] );
        $response->header( 'Cache-Control', 'no-store, private' );

        return $response;
    }

    /**
     * PUT /forms/{id}/progress
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function save( WP_REST_Request $request ) {
        $limited = $this->over_limit( 'progress' );

        if ( $limited ) {
            return $limited;
        }

        // A guest without an entry starts a new one: a few per hour per visitor, so saves cannot fill the database.
        if ( $this->progress->is_new_guest_entry( (int) $request['id'] ) && ! $this->limiter->allow_guest( 'progress' ) ) {
            return $this->error( 'too_many', __( 'Too many saves. Please wait a moment.', 'wp-user-frontend' ), 429 );
        }

        $values = $request['values'];
        $result = $this->progress->save( (int) $request['id'], is_array( $values ) ? $values : [], (int) $request['step'] );

        return is_wp_error( $result ) ? $result : rest_ensure_response( [ 'saved' => true ] );
    }

    /**
     * DELETE /forms/{id}/progress
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|WP_Error
     */
    public function clear( WP_REST_Request $request ) {
        $limited = $this->over_limit( 'progress' );

        if ( $limited ) {
            return $limited;
        }

        $this->progress->clear( (int) $request['id'] );

        return rest_ensure_response( [ 'cleared' => true ] );
    }
}
