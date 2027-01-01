<?php
/**
 * The classic submit handler (the one-click fallback UI) keeps an image
 * picked from the Media Library in the new UI: removing it on edit detaches
 * it, never deletes it (weDevsOfficial/wpuf-pro#1978).
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Legacy\Frontend\Frontend_Form_Ajax;

class ImageMediaPickerClassicTest extends WP_Ajax_UnitTestCase {

    const FIELD = 'zz_media1978_pics';

    private $container;

    private $saved_ajax;

    public function set_up() {
        parent::set_up();

        // A classic site answers through the classic Ajax service (init_ajax()).
        $this->container = new ReflectionProperty( wpuf(), 'container' );
        $this->container->setAccessible( true );
        $services         = $this->container->getValue( wpuf() );
        $this->saved_ajax = $services['ajax'] ?? null;
        $services['ajax'] = \WeDevs\Wpuf\Legacy\Bootstrap::ajax();
        $this->container->setValue( wpuf(), $services );
    }

    public function tear_down() {
        $services = $this->container->getValue( wpuf() );

        if ( null === $this->saved_ajax ) {
            unset( $services['ajax'] );
        } else {
            $services['ajax'] = $this->saved_ajax;
        }

        $this->container->setValue( wpuf(), $services );
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function image( $author, $parent, $uploaded ) {
        $upload = wp_upload_bits( 'zz-media1978-' . wp_generate_password( 6, false ) . '.jpg', null, 'x' );
        $id     = self::factory()->attachment->create_object(
            $upload['file'],
            $parent,
            [
                'post_mime_type' => 'image/jpeg',
                'post_author'    => $author,
            ]
        );

        if ( $uploaded ) {
            update_post_meta( $id, '_wpuf_attachment', 1 );
        }

        return $id;
    }

    public function test_classic_edit_detaches_a_removed_pick_and_deletes_a_removed_upload() {
        $author  = self::factory()->user->create( [ 'role' => 'author' ] );
        $form_id = wpuf_create_sample_form( 'zz-media1978 classic', 'wpuf_forms' );

        update_post_meta( $form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $form_id ), [ 'post_status' => 'publish', 'edit_post_status' => '_nochange' ] ) );
        self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $form_id,
                'post_status'  => 'publish',
                'menu_order'   => 99,
                'post_content' => maybe_serialize(
                    [
                        'input_type'    => 'image_upload',
                        'template'      => 'image_upload',
                        'label'         => 'Pics',
                        'name'          => self::FIELD,
                        'is_meta'       => 'yes',
                        'required'      => 'no',
                        'count'         => '3',
                        'max_size'      => '1024',
                        'media_library' => 'yes',
                        'wpuf_cond'     => [ 'condition_status' => 'no' ],
                        'id'            => 99,
                    ]
                ),
            ]
        );

        wp_set_current_user( $author );
        $post_id  = self::factory()->post->create( [ 'post_author' => $author ] );
        $picked   = $this->image( $author, $post_id, false );
        $uploaded = $this->image( $author, $post_id, true );
        $kept     = $this->image( $author, $post_id, true );

        update_post_meta( $post_id, '_wpuf_form_id', $form_id );
        update_post_meta( $post_id, self::FIELD, [ $picked, $uploaded, $kept ] );
        update_post_meta( $post_id, '_wpuf_picked_attachments', [ $picked ] );

        $_POST    = [
            '_wpnonce'           => wp_create_nonce( 'wpuf_form_add' ),
            'form_id'            => $form_id,
            'post_id'            => $post_id,
            'post_title'         => 'zz-media1978 classic post',
            'post_content'       => 'Body',
            'page_id'            => 0,
            // The removed pick is posted again too: it must not be stored back.
            'wpuf_files'         => [ self::FIELD => [ (string) $picked, (string) $kept ] ],
            'delete_attachments' => [ (string) $picked, (string) $uploaded ],
        ];
        $_REQUEST = $_POST;
        $level    = ob_get_level();

        try {
            ob_start();
            ( new Frontend_Form_Ajax() )->submit_post();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        } catch ( WPAjaxDieStopException $e ) {
            unset( $e );
        }

        if ( ob_get_level() > $level ) {
            $this->_last_response .= ob_get_clean();
        }

        $this->assertSame( 'zz-media1978 classic post', get_post( $post_id )->post_title, $this->_last_response );
        $this->assertInstanceOf( WP_Post::class, get_post( $picked ), 'the picked image stays in the library' );
        $this->assertSame( 0, (int) get_post( $picked )->post_parent, 'and is detached from the post' );
        $this->assertNull( get_post( $uploaded ), 'an uploaded image is deleted as before' );
        $this->assertSame( $kept, (int) get_post_meta( $post_id, self::FIELD, true ), 'the pick is out of the field' );
    }
}
