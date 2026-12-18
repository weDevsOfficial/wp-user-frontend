<?php

namespace WeDevs\Wpuf\Legacy\Admin;

// Classic admin screens (ADR 0010): develop's Admin_Form_Handler (4.3.x) as it was. Removed with the classic screens.

use WeDevs\Wpuf\Admin\Forms;
use WeDevs\Wpuf\Pro\Admin\List_Table_Profile_Forms;

class Admin_Form_Handler {

    public function __construct() {
        add_action( 'wpuf_load_post_forms', [ $this, 'post_forms_actions' ] );
        add_action( 'wpuf_load_profile_forms', [ $this, 'profile_forms_actions' ] );
        add_action( 'admin_notices', [ $this, 'admin_notices' ] );
        add_action( 'removable_query_args', [ $this, 'removable_query_args' ] );
    }

    /**
     * Check current page actions
     *
     * @since 2.5
     *
     * @param int $page_id
     * @param int $bulk_action
     *
     * @return bool
     */
    public function verify_current_page_screen( $page_id, $bulk_action ) {
        if ( empty( $_GET['_wpnonce'] ) || empty( $_GET['page'] ) ) {
            return false;
        }

        if ( $_GET['page'] != $page_id ) {
            return false;
        }

        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';

        if ( isset( $nonce ) && ! wp_verify_nonce( $nonce, $bulk_action ) ) {
            return false;
        }

        return true;
    }

    /**
     * Handle Post Forms list table action
     *
     * @since 2.5
     *
     * @return void
     */
    public function post_forms_actions() {
        // Nonce validation
        if ( ! $this->verify_current_page_screen( 'wpuf-post-forms', 'bulk-post-forms' ) ) {
            return;
        }

        // Check permission if not wpuf admin then go out from here
        if ( ! current_user_can( wpuf_admin_role() ) ) {
            wp_die( esc_html( __( 'You do not have sufficient permissions to do this action', 'wp-user-frontend' ) ) );
        }

//        $post_forms = new Forms\Post\Templates\List_Table_Admin_Post_Forms();
//        $action     = $post_forms->current_action();

        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

        if ( ! $action ) {
            return;
        }

        // Added to develop's copy: the ids must be post forms (develop acted on any post id).
        $ids = ! empty( $_GET['id'] ) ? [ wp_unslash( $_GET['id'] ) ] : [];
        $ids = ! empty( $_GET['post'] ) && is_array( $_GET['post'] ) ? array_merge( $ids, wp_unslash( $_GET['post'] ) ) : $ids;

        foreach ( $ids as $form_id ) {
            if ( 'wpuf_forms' !== get_post_type( absint( $form_id ) ) ) {
                wp_die( esc_html__( 'You do not have sufficient permissions to do this action', 'wp-user-frontend' ) );
            }
        }

        $remove_query_args = [
            '_wp_http_referer',
            '_wpnonce',
            'action',
            'id',
            'post',
            'action2',
        ];

        $add_query_args = [];

        switch ( $action ) {
            case 'post_form_search':
                $remove_query_args[] = 'post_form_search';
                $redirect = remove_query_arg( $remove_query_args, $_SERVER['REQUEST_URI'] );
                break;

            case 'trash':

                if ( !empty( $_GET['id'] ) ) {
                    $id  = intval( wp_unslash( $_GET['id'] ) );
                    delete_post_meta( $id, '_wp_trash_meta_status' );
                    delete_post_meta( $id, '_wp_trash_meta_time' );
                    delete_post_meta( $id, '_wp_desired_post_slug' );

                    wp_trash_post( $id  );

                    $add_query_args['trashed'] = 1;
                } elseif ( !empty( $_GET['post'] ) ) {
                    $posts = isset( $_GET['post'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_GET['post'] ) ) : [];
                    foreach ( $posts as $post_id ) {
                        delete_post_meta( $post_id, '_wp_trash_meta_status' );
                        delete_post_meta( $post_id, '_wp_trash_meta_time' );
                        delete_post_meta( $post_id, '_wp_desired_post_slug' );

                        wp_trash_post( $post_id  );
                    }

                    $add_query_args['trashed'] = count( $_GET['post'] );
                }

                break;

            case 'restore':
                if ( !empty( $_GET['id'] ) ) {
                    $id = intval( wp_unslash( $_GET['id'] ) );
                    $trash_meta_status = get_post_meta( $id, '_wp_trash_meta_status', true );

                    $args = [
                        'ID'            => $id,
                        'post_status'   => $trash_meta_status,
                    ];

                    wp_update_post( $args );

                    $add_query_args['untrashed'] = 1;
                } elseif ( !empty( $_GET['post'] ) ) {

                    $posts = array_map( 'sanitize_text_field', wp_unslash( $_GET['post'] ) );

                    foreach ( $posts as $post_id ) {
                        $trash_meta_status = get_post_meta( $post_id, '_wp_trash_meta_status', true );

                        $args = [
                            'ID'            => $post_id,
                            'post_status'   => $trash_meta_status,
                        ];

                        wp_update_post( $args  );

                        $add_query_args['untrashed'] = count( $posts );
                    }
                }

                break;

            case 'delete':

                if ( !empty( $_GET['id'] ) ) {

                    $id = intval( wp_unslash( $_GET['id'] ) );
                    wp_delete_post( $id  );

                    $add_query_args['deleted'] = 1;
                } elseif ( !empty( $_GET['post'] ) ) {
                    $posts = array_map( 'sanitize_text_field', wp_unslash( $_GET['post'] ) );
                    foreach ( $posts as $post_id ) {
                        wp_delete_post( $post_id  );
                    }

                    $add_query_args['deleted'] = count( $posts );
                }

                $add_query_args['post_status'] = 'trash';

                break;

            case 'duplicate':
                if ( !empty( $_GET['id'] ) ) {
                    $id = intval( wp_unslash( $_GET['id'] ) );
                    $add_query_args['duplicated'] = wpuf_duplicate_form( $id );
                }

                break;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] )  ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $redirect = remove_query_arg( $remove_query_args, $request_uri );

        $redirect = add_query_arg( $add_query_args, $redirect );

        wp_redirect( $redirect );
        exit();
    }

    /**
     * Handle Profile Forms list table action
     *
     * @since 2.5
     *
     * @return void
     */
    public function profile_forms_actions() {
        // Nonce validation
        if ( !$this->verify_current_page_screen( 'wpuf-profile-forms', 'bulk-profile-forms' ) ) {
            return;
        }

        // Check permission if not wpuf admin then go out from here
        if ( !current_user_can( wpuf_admin_role() ) ) {
            wp_die( esc_html( __( 'You do not have sufficient permissions to do this action', 'wp-user-frontend' ) ) );
        }

        // Added to develop's copy: the ids must be profile forms (develop acted on any post id).
        $ids = ! empty( $_GET['id'] ) ? [ wp_unslash( $_GET['id'] ) ] : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint() below.
        $ids = ! empty( $_GET['post'] ) && is_array( $_GET['post'] ) ? array_merge( $ids, wp_unslash( $_GET['post'] ) ) : $ids; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint() below.

        foreach ( $ids as $form_id ) {
            if ( 'wpuf_profile' !== get_post_type( absint( $form_id ) ) ) {
                wp_die( esc_html__( 'You do not have sufficient permissions to do this action', 'wp-user-frontend' ) );
            }
        }

        $profile_forms = new List_Table_Profile_Forms();
        $action        = $profile_forms->current_action();

        if ( $action ) {
            $remove_query_args = [
                '_wp_http_referer', '_wpnonce', 'action', 'id', 'post', 'action2',
            ];

            $add_query_args = [];

            switch ( $action ) {
                case 'profile_form_search':
                    $remove_query_args[] = 'profile_form_search';
                    $redirect = remove_query_arg( $remove_query_args, $_SERVER['REQUEST_URI'] );

                    break;

                case 'trash':

                    if ( !empty( $_GET['id'] ) ) {
                        $id = intval( wp_unslash( $_GET['id'] ) );
                        delete_post_meta( $id, '_wp_trash_meta_status' );
                        delete_post_meta( $id, '_wp_trash_meta_time' );
                        delete_post_meta( $id, '_wp_desired_post_slug' );

                        wp_trash_post( $id  );

                        $add_query_args['trashed'] = 1;
                    } elseif ( !empty( $_GET['post'] ) ) {
                        $posts = array_map( 'sanitize_text_field', wp_unslash( $_GET['post'] ) );

                        foreach ( $posts as $post_id ) {
                            delete_post_meta( $post_id, '_wp_trash_meta_status' );
                            delete_post_meta( $post_id, '_wp_trash_meta_time' );
                            delete_post_meta( $post_id, '_wp_desired_post_slug' );

                            wp_trash_post( $post_id  );
                        }

                        $add_query_args['trashed'] = count( $_GET['post'] );
                    }

                    break;

                case 'restore':
                    if ( !empty( $_GET['id'] ) ) {
                        $id = intval( wp_unslash( $_GET['id'] ) );
                        $trash_meta_status = get_post_meta( $id, '_wp_trash_meta_status', true );

                        $args = [
                            'ID'            => $id,
                            'post_status'   => $trash_meta_status,
                        ];

                        wp_update_post( $args );

                        $add_query_args['untrashed'] = 1;
                    } elseif ( !empty( $_GET['post'] ) ) {
                        $posts = array_map( 'sanitize_text_field', wp_unslash( $_GET['post'] ) );

                        foreach ( $posts as $post_id ) {
                            $trash_meta_status = get_post_meta( $post_id, '_wp_trash_meta_status', true );

                            $args = [
                                'ID'            => $post_id,
                                'post_status'   => $trash_meta_status,
                            ];

                            wp_update_post( $args  );

                            $add_query_args['untrashed'] = count( $_GET['post'] );
                        }
                    }

                    break;

                case 'delete':

                    if ( !empty( $_GET['id'] ) ) {
                        $id = intval( wp_unslash( $_GET['id'] ) );

                        wp_delete_post( $id  );

                        $add_query_args['deleted'] = 1;
                    } elseif ( !empty( $_GET['post'] ) ) {
                        $posts = array_map( 'sanitize_text_field', wp_unslash( $_GET['post'] ) );

                        foreach ( $posts as $post_id ) {
                            wp_delete_post( $post_id  );
                        }

                        $add_query_args['deleted'] = count( $posts );
                    }

                    $add_query_args['post_status'] = 'trash';

                    break;

                case 'duplicate':
                    if ( !empty( $_GET['id'] ) ) {
                        $id = intval( wp_unslash( $_GET['id'] ) );
                        $add_query_args['duplicated'] = wpuf_duplicate_form( $id );
                    }

                    break;
            }

            $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

            $redirect = remove_query_arg( $remove_query_args, $request_uri );

            $redirect = add_query_arg( $add_query_args, $redirect );

            wp_redirect( $redirect );
            exit();
        }
    }

    /**
     * Print notices for WordPress
     *
     * @since 2.5
     *
     * @param string $text
     * @param string $type
     *
     * @return void
     */
    public function display_notice( $text, $type = 'updated' ) {
        printf( '<div class="%s"><p>%s</p></div>', esc_attr( $type ), wp_kses_post( $text ) );
    }

    /**
     * Admin notices
     *
     * @since 2.5
     *
     * @return void
     */
    public function admin_notices() {
        if ( !empty( $_GET['page'] ) && 'wpuf-post-forms' === $_GET['page'] ) {
            if ( !empty( $_GET['trashed'] ) ) {
                $trashed = sanitize_text_field( wp_unslash( $_GET['trashed'] ) );
                $notice = sprintf(
                    // translators: %d is the number of forms
                    _n( '%d form moved to the trash.', '%d forms moved to the trash.', $trashed, 'wp-user-frontend' ),
                    $trashed
                );
                $this->display_notice( $notice );
            } elseif ( !empty( $_GET['untrashed'] ) ) {
                $untrashed = isset( $_GET['untrashed'] ) ? sanitize_text_field( wp_unslash( $_GET['untrashed'] ) ) : '';

                $notice = sprintf(
                    // translators: %d is the number of forms
                    _n( '%d form restored from the trash.', '%d forms restored from the trash.', $untrashed, 'wp-user-frontend' ),
                    $untrashed
                );
                $this->display_notice( $notice );
            } elseif ( !empty( $_GET['deleted'] ) ) {
                $deleted = sanitize_text_field( wp_unslash( $_GET['deleted'] ) );

                $notice = sprintf(
                    // translators: %d is the number of forms
                    _n( '%d form permanently deleted.', '%d forms permanently deleted.', $deleted, 'wp-user-frontend' ),
                    $deleted
                );
                $this->display_notice( $notice );
            } elseif ( !empty( $_GET['duplicated'] ) ) {
                $duplicated = sanitize_text_field( wp_unslash( $_GET['duplicated'] ) );

                $form_url = admin_url( 'admin.php?page=wpuf-post-forms&action=edit&id=' . $duplicated );
                $notice   = sprintf(
                    // translators: %s is the form url
                    __( 'Form duplicated successfully. <a href="%s">View form.</a>', 'wp-user-frontend' ),
                    $form_url
                );
                $this->display_notice( $notice );
            }
        }

        if ( !empty( $_GET['page'] ) && 'wpuf-profile-forms' === $_GET['page'] ) {
            if ( !empty( $_GET['trashed'] ) ) {
                $trashed = sanitize_text_field( wp_unslash( $_GET['trashed'] ) );

                $notice = sprintf(
                    // translators: %s is the form url
                    _n( '%d form moved to the trash.', '%d forms moved to the trash.', $trashed, 'wp-user-frontend' ),
                    $trashed
                );
                $this->display_notice( $notice );
            } elseif ( !empty( $_GET['untrashed'] ) ) {
                $untrashed = sanitize_text_field( wp_unslash( $_GET['untrashed'] ) );

                $notice = sprintf(
                    // translators: %d is the number of forms
                    _n( '%d form restored from the trash.', '%d forms restored from the trash.', $untrashed, 'wp-user-frontend' ),
                    $untrashed
                );
                $this->display_notice( $notice );
            } elseif ( !empty( $_GET['deleted'] ) ) {
                $deleted = sanitize_text_field( wp_unslash( $_GET['deleted'] ) );

                $notice = sprintf(
                    // translators: %d is the number of form
                    _n( '%d form permanently deleted.', '%d forms permanently deleted.', $deleted, 'wp-user-frontend' ),
                    $deleted
                );
                $this->display_notice( $notice );
            } elseif ( !empty( $_GET['duplicated'] ) ) {
                $duplicated = sanitize_text_field( wp_unslash( $_GET['duplicated'] ) );

                $form_url = admin_url( 'admin.php?page=wpuf-profile-forms&action=edit&id=' . $duplicated );
                $notice   = sprintf(
                    // translators: %s is the form url
                    __( 'Form duplicated successfully. <a href="%s">View form.</a>', 'wp-user-frontend' ),
                    $form_url
                );
                $this->display_notice( $notice );
            }
        }
    }

    /**
     * Add custom query args to the wp removable query args
     *
     * @since 2.5
     *
     * @param array $args
     *
     * @return array
     */
    public function removable_query_args() {
        $args[] = 'duplicated';

        return $args;
    }
}
