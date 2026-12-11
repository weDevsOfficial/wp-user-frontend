<?php
/**
 * Forms REST controller (admin)
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\REST\Controllers;

use WeDevs\Wpuf\Platform\Stores\Stores;

use WeDevs\Wpuf\Builder\BuilderBoot;
use WeDevs\Wpuf\Builder\FormSave;
use WeDevs\Wpuf\Platform\Caps;
use WeDevs\Wpuf\Platform\REST\RestController;
use WeDevs\Wpuf\Platform\Stores\FormStore;
use WeDevs\Wpuf\Platform\Stores\Normalizers;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `wpuf/v1/admin/forms/{id}` for post and registration forms:
 *
 * - GET reads a form for the builder, POST saves it (Builder\FormSave; body
 *   `{ success, data: { form_fields, form_settings } }`), DELETE deletes it
 *   permanently with its fields;
 * - POST `/duplicate`, `/trash`, `/restore` do what the forms list row actions do
 *   (same store calls), for React screens that work without a page reload;
 * - POST `/template` saves the form as a template; GET `admin/forms/templates`
 *   lists the saved ones of a form type and DELETE `admin/forms/templates/{id}`
 *   removes one ("My Templates" of the template picker; a form is created from
 *   one with POST `admin/forms` and `template: saved_<id>`).
 *
 * Every route needs the manage-forms capability; the `{id}` routes need an id
 * that is a builder form (the templates routes: a saved template).
 *
 * @since WPUF_SINCE
 */
class FormsController extends RestController {

    /**
     * Resource name used in error codes.
     *
     * @var string
     */
    protected $resource = 'form';

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'admin/forms';

    /**
     * Template key prefix of a saved template in the picker (`saved_<id>`).
     *
     * @since WPUF_SINCE
     */
    const SAVED_TEMPLATE_PREFIX = 'saved_';

    /**
     * Form store.
     *
     * @var FormStore
     */
    private $forms;

    /**
     * Builder save.
     *
     * @var FormSave
     */
    private $saver;

    /**
     * Constructor
     *
     * @since WPUF_SINCE
     *
     * @param FormStore $forms Form store
     * @param FormSave  $saver Builder save
     */
    public function __construct( FormStore $forms, FormSave $saver ) {
        $this->forms = $forms;
        $this->saver = $saver;
    }

    /**
     * Register the routes.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_routes() {
        $string = [
            'type'     => 'string',
            'required' => false,
        ];

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            [
                'args' => [
                    'id' => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item' ],
                    'permission_callback' => [ $this, 'get_item_permissions_check' ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'update_item_permissions_check' ],
                    'args'                => [
                        'form_data'            => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                        'form_fields'          => $string,
                        'notifications'        => $string,
                        'settings'             => $string,
                        'integrations'         => $string,
                        'legacy_settings'      => $string,
                        'legacy_settings_keys' => $string,
                        'touched'              => $string,
                        // The form's post_modified_gmt the builder loaded (or got back from its
                        // last save); `overwrite` '1' saves over a newer copy anyway.
                        'modified'             => $string,
                        'overwrite'            => $string,
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_item' ],
                    'permission_callback' => [ $this, 'delete_item_permissions_check' ],
                ],
            ]
        );

        // The posts and pages that show each listed form (forms list "Pages" column).
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/pages',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_pages' ],
                    'permission_callback' => $this->permission( Caps::MANAGE_FORMS ),
                    'args'                => [
                        'ids' => [
                            'type'     => 'array',
                            'items'    => [ 'type' => 'integer' ],
                            'required' => true,
                            'maxItems' => 100,
                        ],
                    ],
                ],
            ]
        );

        // A new form for the builder's "new form" route (the builder page's
        // `action=add-new` did the same before opening the form).
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => $this->permission( Caps::MANAGE_FORMS ),
                    'args'                => [
                        'type'     => [
                            'type'     => 'string',
                            'required' => true,
                            'enum'     => array_keys( BuilderBoot::SCREENS ),
                        ],
                        'template' => [
                            'type'              => 'string',
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_key',
                        ],
                    ],
                ],
            ]
        );

        // The builder's data for one form (the React admin app opens builders
        // without a page load). Same permission as reading the form.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/builder',
            [
                'args' => [
                    'id' => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_builder' ],
                    'permission_callback' => [ $this, 'get_item_permissions_check' ],
                ],
            ]
        );

        // Half-filled entries of a form (save progress, wpuf-pro#2057): read like the form, delete like it.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/partial-entries',
            [
                'args' => [
                    'id'       => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                    'page'     => [
                        'type'    => 'integer',
                        'default' => 1,
                        'minimum' => 1,
                    ],
                    'per_page' => [
                        'type'    => 'integer',
                        'default' => 20,
                        'minimum' => 1,
                        'maximum' => 100,
                    ],
                    'visitor'  => [
                        'type'    => 'string',
                        'enum'    => [ 'all', 'user', 'guest' ],
                        'default' => 'all',
                    ],
                    'search'   => [
                        'type'              => 'string',
                        'default'           => '',
                        'maxLength'         => 100,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_partial_entries' ],
                    'permission_callback' => [ $this, 'get_item_permissions_check' ],
                ],
            ]
        );
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/partial-entries/(?P<entry>[\d]+)',
            [
                'args' => [
                    'id'    => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                    'entry' => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_partial_entry' ],
                    'permission_callback' => [ $this, 'delete_item_permissions_check' ],
                ],
            ]
        );

        foreach ( [ 'duplicate', 'publish', 'trash', 'restore' ] as $action ) {
            register_rest_route(
                $this->namespace,
                '/' . $this->rest_base . '/(?P<id>[\d]+)/' . $action,
                [
                    'args' => [
                        'id' => [
                            'type'              => 'integer',
                            'required'          => true,
                            'sanitize_callback' => 'absint',
                        ],
                    ],
                    [
                        'methods'             => WP_REST_Server::CREATABLE,
                        'callback'            => [ $this, $action . '_item' ],
                        // Trash and restore need the delete cap, like WordPress's own trash.
                        // Publish edits the form like duplicate does.
                        'permission_callback' => [ $this, in_array( $action, [ 'duplicate', 'publish' ], true ) ? 'update_item_permissions_check' : 'delete_item_permissions_check' ],
                    ],
                ]
            );
        }

        // Quick edit from the forms list (new UI): the values its columns show.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/quick-edit',
            [
                'args' => [
                    'id' => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_quick_edit' ],
                    'permission_callback' => [ $this, 'update_item_permissions_check' ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'save_quick_edit' ],
                    'permission_callback' => [ $this, 'update_item_permissions_check' ],
                ],
            ]
        );

        // Save a form as a template (forms list "Save as Template").
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/template',
            [
                'args' => [
                    'id' => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'save_template_item' ],
                    'permission_callback' => [ $this, 'update_item_permissions_check' ],
                    'args'                => [
                        'title' => [
                            'type'              => 'string',
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                    ],
                ],
            ]
        );

        // The saved templates of a form type (template picker "My Templates").
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/templates',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_templates' ],
                    'permission_callback' => $this->permission( Caps::MANAGE_FORMS ),
                    'args'                => [
                        'type' => [
                            'type'     => 'string',
                            'required' => true,
                            'enum'     => array_keys( BuilderBoot::SCREENS ),
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/templates/(?P<id>[\d]+)',
            [
                'args' => [
                    'id' => [
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_template_item' ],
                    'permission_callback' => $this->permission( Caps::MANAGE_FORMS ),
                ],
            ]
        );
    }

    /**
     * The quick edit options of a form type: the builder's own lists, so quick
     * edit offers and accepts exactly what the builder does.
     *
     * @param string $type wpuf_forms or wpuf_profile
     *
     * @return array<string, array<string, string>> Setting key => [ value => label ]
     */
    private function quick_edit_options( $type ) {
        if ( 'wpuf_profile' === $type ) {
            return [ 'role' => wpuf_get_user_roles() ];
        }

        $wanted = [ 'post_type', 'post_status', 'post_permission' ];
        $found  = [];
        $walk   = function ( $items ) use ( &$walk, &$found, $wanted ) {
            foreach ( (array) $items as $key => $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }

                if ( in_array( $key, $wanted, true ) && isset( $item['options'] ) && is_array( $item['options'] ) && ! isset( $found[ $key ] ) ) {
                    $found[ $key ] = $item['options'];
                    continue;
                }

                $walk( $item );
            }
        };

        $walk( wpuf_get_post_form_builder_setting_menu_contents() );

        return $found;
    }

    /**
     * GET /admin/forms/{id}/quick-edit: the form's name, status and list values,
     * with the options to pick from.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_quick_edit( $request ) {
        $form_id  = (int) $request['id'];
        $type     = get_post_type( $form_id );
        $options  = $this->quick_edit_options( $type );
        $settings = $this->forms->read_settings( $form_id );
        $values   = [];

        foreach ( array_keys( $options ) as $key ) {
            $values[ $key ] = isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ? $settings[ $key ] : '';
        }

        return rest_ensure_response(
            [
                'success' => true,
                'data'    => [
                    'id'      => $form_id,
                    'type'    => $type,
                    'title'   => get_the_title( $form_id ),
                    'status'  => get_post_status( $form_id ),
                    'values'  => $values,
                    'options' => $options,
                ],
            ]
        );
    }

    /**
     * POST /admin/forms/{id}/quick-edit: save the name, Saved / Draft and the
     * list values; each value must be one of the builder's options.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function save_quick_edit( $request ) {
        $form_id = (int) $request['id'];

        if ( 'trash' === get_post_status( $form_id ) ) {
            return $this->error( 'trashed', __( 'Restore the form from the trash before editing it.', 'wp-user-frontend' ), 409 );
        }

        $title  = sanitize_text_field( (string) $request->get_param( 'title' ) );
        $status = sanitize_key( (string) $request->get_param( 'status' ) );

        if ( '' === $title ) {
            return $this->error( 'empty_title', __( 'Enter a form name.', 'wp-user-frontend' ), 400 );
        }

        if ( ! in_array( $status, [ 'publish', 'draft' ], true ) ) {
            return $this->error( 'invalid_status', __( 'Invalid form status.', 'wp-user-frontend' ), 400 );
        }

        $options  = $this->quick_edit_options( get_post_type( $form_id ) );
        $values   = (array) $request->get_param( 'values' );
        $settings = $this->forms->read_settings( $form_id );

        foreach ( $options as $key => $choices ) {
            if ( ! isset( $values[ $key ] ) ) {
                continue;
            }

            $value = sanitize_text_field( (string) $values[ $key ] );

            if ( ! array_key_exists( $value, $choices ) ) {
                return $this->error( 'invalid_value', __( 'One of the values is not a valid choice.', 'wp-user-frontend' ), 400 );
            }

            $settings[ $key ] = $value;
        }

        $result = $this->forms->update(
            $form_id,
            [
                'post_title'  => $title,
                'post_status' => $status,
            ]
        );

        if ( ! $result || is_wp_error( $result ) ) {
            return $this->error( 'not_saved', __( 'The form could not be saved.', 'wp-user-frontend' ), 500 );
        }

        $this->forms->write_settings( $form_id, $settings );

        return $this->get_quick_edit( $request );
    }

    /**
     * GET /admin/forms/pages: the posts and pages that show each form
     * (published, or editable by the user), with view and edit links.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_pages( $request ) {
        $ids = array_map( 'absint', (array) $request['ids'] );

        _prime_post_caches( $ids, false, false );

        $ids      = array_filter( $ids, [ $this->forms, 'is_form' ] );
        $out      = [];
        $embedded = $this->forms->embedding_posts( $ids );

        _prime_post_caches( array_merge( [], ...array_values( $embedded ) ), false, false );

        foreach ( $embedded as $form_id => $post_ids ) {
            $out[ $form_id ] = [];

            foreach ( $post_ids as $post_id ) {
                $post = get_post( $post_id );

                // Only what the user may see: a published post, or one they can edit.
                if ( ! $post || ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post_id ) ) ) {
                    continue;
                }

                $type = get_post_type_object( $post->post_type );

                $out[ $form_id ][] = [
                    'id'     => (int) $post_id,
                    'title'  => '' !== $post->post_title ? wp_strip_all_tags( $post->post_title ) : __( '(no title)', 'wp-user-frontend' ),
                    'status' => $post->post_status,
                    'type'   => $type ? $type->labels->singular_name : $post->post_type,
                    'view'   => 'publish' === $post->post_status ? get_permalink( $post ) : '',
                    'edit'   => current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id, 'raw' ) : '',
                ];
            }
        }

        return rest_ensure_response( [ 'pages' => (object) $out ] );
    }

    /**
     * The builder's data for a form: `wpuf_form_builder`, `wpuf_single_objects`
     * and `wpuf_mixins`, built as on the builder screen (Builder\BuilderBoot).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_builder( $request ) {
        $data = ( new BuilderBoot() )->boot( (int) $request['id'] );

        if ( is_wp_error( $data ) ) {
            return $data;
        }

        return rest_ensure_response(
            [
                'success' => true,
                'data'    => $data,
            ]
        );
    }

    /**
     * Create a sample form of a type, as the builder page's `action=add-new`
     * did (registration forms need Pro).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function create_item( $request ) {
        $type = (string) $request['type'];

        if ( 'wpuf_profile' === $type && ! wpuf_is_pro_active() ) {
            return $this->error( 'invalid_type', __( 'Registration forms need WP User Frontend Pro.', 'wp-user-frontend' ), 400 );
        }

        $template = (string) $request['template'];

        if ( '' !== $template ) {
            $form_id = $this->create_from_template( $template, $type );

            if ( is_wp_error( $form_id ) ) {
                return $form_id;
            }
        } else {
            $title   = 'wpuf_profile' === $type ? 'Sample Registration Form' : 'Sample Form';
            $form_id = wpuf_create_sample_form( $title, $type, true );

            if ( ! $form_id ) {
                return $this->error( 'not_created', __( 'The form could not be created.', 'wp-user-frontend' ), 500 );
            }

            $this->store_shown_settings( $form_id, $type );

            // A blank form is not in the forms list until the builder's first save
            // publishes it (FormStore::save()); WordPress deletes auto drafts nobody
            // saved. A form from a template is published at once, as develop did.
            $this->forms->update( $form_id, [ 'post_status' => 'auto-draft' ] );
        }

        $response = rest_ensure_response(
            [
                'success' => true,
                'data'    => [ 'id' => (int) $form_id ],
            ]
        );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * A form from a template picker card, stored as the card's link did
     * (`admin_action_post_form_template`, Pro's `wpuf_profile_form_template`).
     * Post forms use the free template registry; other form types are created
     * through the `wpuf_admin_form_from_template` filter (Pro hooks it for
     * registration templates).
     *
     * @param string $template Template key
     * @param string $type     Form post type
     *
     * @return int|\WP_Error Form id
     */
    private function create_from_template( $template, $type ) {
        // A template saved from a form ("My Templates"): `saved_<id>`.
        if ( 0 === strpos( $template, self::SAVED_TEMPLATE_PREFIX ) ) {
            $template_id = absint( substr( $template, strlen( self::SAVED_TEMPLATE_PREFIX ) ) );

            if ( $this->forms->template_form_type( $template_id ) !== $type ) {
                return $this->error( 'invalid_template', __( 'This template is not available.', 'wp-user-frontend' ), 400 );
            }

            $form_id = $this->forms->create_from_saved_template( $template_id );

            return $form_id ? $form_id : $this->error( 'not_created', __( 'The form could not be created.', 'wp-user-frontend' ), 500 );
        }

        $form_id = null;

        if ( 'wpuf_forms' === $type ) {
            // The admin container only exists on wp-admin requests, not on REST ones.
            $templates = wpuf()->admin ? wpuf()->admin->form_template : null;
            $templates = $templates ? $templates : new \WeDevs\Wpuf\Admin\Forms\Post\Templates\Post_Form_Templates();
            $object    = $templates->get_template_object( $template );

            // A card the picker shows as not installed (its integration is off) is refused too.
            if ( $object && method_exists( $object, 'is_enabled' ) && ! $object->is_enabled() ) {
                return $this->error( 'invalid_template', __( 'This template is not available.', 'wp-user-frontend' ), 400 );
            }

            $form_id = false === $object ? null : $templates->create_from_template( $template );
        }

        /**
         * Create a form of this type from a template picker card.
         *
         * @since WPUF_SINCE
         *
         * @param int|false|\WP_Error|null $form_id  Form id; null when nothing created it yet
         * @param string                   $template Template key
         * @param string                   $type     Form post type
         */
        $form_id = apply_filters( 'wpuf_admin_form_from_template', $form_id, $template, $type );

        if ( is_wp_error( $form_id ) ) {
            return $form_id;
        }

        if ( null === $form_id ) {
            return $this->error( 'invalid_template', __( 'This template is not available.', 'wp-user-frontend' ), 400 );
        }

        if ( ! $form_id || get_post_type( (int) $form_id ) !== $type ) {
            return $this->error( 'not_created', __( 'The form could not be created.', 'wp-user-frontend' ), 500 );
        }

        return (int) $form_id;
    }

    /**
     * A new form stores the values its builder shows while nothing is stored
     * (the selects' first options, Pro's post expiration), as develop's first
     * builder save did. Later saves store them only when the builder is edited
     * (FormSave), so an untouched save changes nothing stored.
     *
     * @param int    $form_id Form id
     * @param string $type    Form post type
     *
     * @return void
     */
    private function store_shown_settings( $form_id, $type ) {
        $settings = Stores::forms()->read_settings( $form_id );

        if ( 'wpuf_profile' === $type ) {
            $settings = Normalizers::registration_form_selects( $settings );

            if ( wpuf_is_pro_active() ) {
                $settings = Normalizers::registration_user_status( $settings );
            }
        } else {
            $settings = Normalizers::post_form_selects( $settings );

            if ( wpuf_is_pro_active() ) {
                $settings = Normalizers::post_expiration( $settings );
            }
        }

        Stores::forms()->write_settings( $form_id, $settings );
    }

    /**
     * Read permission: manage forms, and edit this form.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return true|\WP_Error
     */
    public function get_item_permissions_check( $request ) {
        return $this->form_permission( $request );
    }

    /**
     * Save permission: manage forms, and edit this form.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return true|\WP_Error
     */
    public function update_item_permissions_check( $request ) {
        return $this->form_permission( $request );
    }

    /**
     * Delete permission (also trash and restore): manage forms, and delete this form.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return true|\WP_Error
     */
    public function delete_item_permissions_check( $request ) {
        return $this->form_permission( $request, 'delete_post' );
    }

    /**
     * GET admin/forms/{id}/partial-entries: a page of the form's half-filled entries.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_partial_entries( $request ) {
        $list = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Forms\Progress_Service::class )->admin_list( (int) $request['id'], (int) $request['page'], (int) $request['per_page'], (string) $request['visitor'], (string) $request['search'] );

        return rest_ensure_response( $list );
    }

    /**
     * DELETE admin/forms/{id}/partial-entries/{entry}
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function delete_partial_entry( $request ) {
        $deleted = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Forms\Progress_Service::class )->delete_entry( (int) $request['id'], (int) $request['entry'] );

        return $deleted ? rest_ensure_response( [ 'deleted' => true ] ) : $this->error( 'not_found', __( 'This entry was not found.', 'wp-user-frontend' ), 404 );
    }

    /**
     * A builder form for the builder.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_item( $request ) {
        $form = $this->forms->find( (int) $request['id'] );

        if ( null === $form ) {
            return $this->error( 'not_found', __( 'Invalid form id', 'wp-user-frontend' ), 404 );
        }

        return rest_ensure_response(
            [
                'success' => true,
                'data'    => [
                    'id'            => $form->get_id(),
                    'post_type'     => $form->get_type(),
                    'post_title'    => $form->get_title(),
                    'post_status'   => $form->get_status(),
                    'form_fields'   => $form->get_fields(),
                    'form_settings' => $form->get_settings(),
                    'notifications' => $form->get_notifications(),
                    'integrations'  => $form->get_integrations(),
                ],
            ]
        );
    }

    /**
     * Save a form from the builder payload.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $form_data = [];
        parse_str( (string) $request['form_data'], $form_data );

        // The form id in the builder's own fields must be the route's form.
        if ( empty( $form_data['wpuf_form_id'] ) || absint( $form_data['wpuf_form_id'] ) !== (int) $request['id'] ) {
            return $this->error( 'invalid_id', __( 'Invalid form id', 'wp-user-frontend' ), 400 );
        }

        // Saved in another tab or by another user since this builder loaded: do not
        // overwrite that silently. Callers that send no `modified` are not checked.
        $modified = (string) $request['modified'];

        if ( '' !== $modified && empty( $request['overwrite'] ) && get_post_field( 'post_modified_gmt', (int) $request['id'] ) !== $modified ) {
            return $this->error( 'conflict', __( 'This form was changed in another window or by another user after you opened it.', 'wp-user-frontend' ), 409 );
        }

        $post_data = [];

        foreach ( [ 'form_fields', 'notifications', 'settings', 'integrations', 'legacy_settings', 'legacy_settings_keys', 'touched' ] as $key ) {
            if ( null !== $request[ $key ] ) {
                $post_data[ $key ] = (string) $request[ $key ];
            }
        }

        $result = $this->saver->save( $post_data, $form_data );

        if ( is_wp_error( $result ) ) {
            $result->add_data( [ 'status' => 400 ] );

            return $result;
        }

        $result['modified'] = get_post_field( 'post_modified_gmt', (int) $request['id'] );

        return rest_ensure_response(
            [
                'success' => true,
                'data'    => $result,
            ]
        );
    }

    /**
     * Delete a form permanently with its fields (the list's Delete Permanently).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function delete_item( $request ) {
        $form_id = (int) $request['id'];

        if ( ! $this->forms->delete_permanently( $form_id ) ) {
            return $this->error( 'not_deleted', __( 'The form could not be deleted.', 'wp-user-frontend' ), 500 );
        }

        return rest_ensure_response(
            [
                'success' => true,
                'data'    => [
                    'id'      => $form_id,
                    'deleted' => true,
                ],
            ]
        );
    }

    /**
     * Duplicate a form as a draft (the list's Duplicate).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function duplicate_item( $request ) {
        $new_id = $this->forms->duplicate( (int) $request['id'] );

        if ( ! $new_id ) {
            return $this->error( 'not_duplicated', __( 'The form could not be duplicated.', 'wp-user-frontend' ), 500 );
        }

        $response = rest_ensure_response(
            [
                'success' => true,
                'data'    => [ 'id' => (int) $new_id ],
            ]
        );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * Save a form as a template (the list's Save as Template).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function save_template_item( $request ) {
        $template_id = $this->forms->save_as_template( (int) $request['id'], (string) $request['title'] );

        if ( ! $template_id ) {
            return $this->error( 'not_saved', __( 'The template could not be saved.', 'wp-user-frontend' ), 500 );
        }

        $response = rest_ensure_response(
            [
                'success' => true,
                'data'    => [ 'id' => (int) $template_id ],
            ]
        );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * The saved templates of a form type.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response
     */
    public function get_templates( $request ) {
        return rest_ensure_response(
            [
                'success' => true,
                'data'    => $this->forms->templates( (string) $request['type'] ),
            ]
        );
    }

    /**
     * Delete a saved template.
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function delete_template_item( $request ) {
        if ( ! $this->forms->delete_template( (int) $request['id'] ) ) {
            return $this->error( 'not_found', __( 'Invalid template id', 'wp-user-frontend' ), 404 );
        }

        return rest_ensure_response( [ 'success' => true ] );
    }

    /**
     * Publish a draft form (the list's Publish).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function publish_item( $request ) {
        $form_id = (int) $request['id'];

        // A trashed form is restored first (Restore), not published from the trash.
        if ( 'trash' === get_post_status( $form_id ) ) {
            return $this->error( 'trashed', __( 'Restore the form from the trash before publishing it.', 'wp-user-frontend' ), 409 );
        }

        $result = $this->forms->publish( $form_id );

        if ( ! $result || is_wp_error( $result ) ) {
            return $this->error( 'not_published', __( 'The form could not be published.', 'wp-user-frontend' ), 500 );
        }

        return $this->status_response( $form_id );
    }

    /**
     * Move a form to the trash (the list's Trash).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function trash_item( $request ) {
        $form_id = (int) $request['id'];

        if ( ! $this->forms->trash( $form_id ) ) {
            return $this->error( 'not_trashed', __( 'The form could not be moved to the trash.', 'wp-user-frontend' ), 500 );
        }

        return $this->status_response( $form_id );
    }

    /**
     * Restore a form from the trash (the list's Restore).
     *
     * @since WPUF_SINCE
     *
     * @param WP_REST_Request $request Request
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function restore_item( $request ) {
        $form_id = (int) $request['id'];

        if ( 'trash' !== get_post_status( $form_id ) ) {
            return $this->error( 'not_in_trash', __( 'The form is not in the trash.', 'wp-user-frontend' ), 400 );
        }

        if ( ! $this->forms->restore( $form_id ) ) {
            return $this->error( 'not_restored', __( 'The form could not be restored.', 'wp-user-frontend' ), 500 );
        }

        return $this->status_response( $form_id );
    }

    /**
     * `{ success, data: { id, status } }` for a form.
     *
     * @param int $form_id Form id
     *
     * @return \WP_REST_Response
     */
    private function status_response( $form_id ) {
        return rest_ensure_response(
            [
                'success' => true,
                'data'    => [
                    'id'     => $form_id,
                    'status' => get_post_status( $form_id ),
                ],
            ]
        );
    }

    /**
     * Logged in (401), may manage forms (403), the id is a builder form (404)
     * and the user may edit (or delete) it (403).
     *
     * @param WP_REST_Request $request  Request
     * @param string          $meta_cap `edit_post` or `delete_post`
     *
     * @return true|\WP_Error
     */
    private function form_permission( $request, $meta_cap = 'edit_post' ) {
        $allowed = call_user_func( $this->permission( Caps::MANAGE_FORMS ) );

        if ( true !== $allowed ) {
            return $allowed;
        }

        $form_id = (int) $request['id'];

        if ( ! $this->forms->is_form( $form_id ) ) {
            return $this->error( 'not_found', __( 'Invalid form id', 'wp-user-frontend' ), 404 );
        }

        // Both form post types map edit_post / delete_post to wpuf_admin_role() (the
        // cap checked above). They are registered with the admin layer, which a REST
        // request without Pro does not load: check the object cap only when registered.
        if ( post_type_exists( get_post_type( $form_id ) ) && ! current_user_can( $meta_cap, $form_id ) ) {
            $message = 'delete_post' === $meta_cap
                ? __( 'Sorry, you are not allowed to delete this form.', 'wp-user-frontend' )
                : __( 'Sorry, you are not allowed to edit this form.', 'wp-user-frontend' );

            return $this->error( 'forbidden', $message, 403 );
        }

        return true;
    }
}
