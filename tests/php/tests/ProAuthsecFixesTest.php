<?php
/**
 * Pro fixes from the 5.0.0 deep review (auth / ownership): the classic
 * registration handler, profile photo ownership. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Legacy\Frontend\Profile_Form as Legacy_Profile_Form;

class ProAuthsecFixesTest extends WP_Ajax_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Legacy_Profile_Form::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function classic_register( $form_id ) {
        $_POST    = [
            '_wpnonce'   => wp_create_nonce( 'wpuf_form_add' ),
            'form_id'    => $form_id,
            'user_email' => 'classic' . $form_id . '@example.org',
        ];
        $_REQUEST = $_POST;

        $this->_last_response = '';

        try {
            ob_start();
            ( new Legacy_Profile_Form() )->user_register();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        } catch ( WPAjaxDieStopException $e ) {
            unset( $e );
        }

        return json_decode( $this->_last_response, true );
    }

    /** The classic registration handler only takes a published profile form on a site open to registration. */
    public function test_classic_register_needs_published_profile_form_and_open_registration() {
        update_option( 'users_can_register', 1 );

        $post_form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        $draft     = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'draft' ] );

        foreach ( [ $post_form, $draft, 0 ] as $form_id ) {
            $answer = $this->classic_register( $form_id );
            $this->assertFalse( $answer['success'] );
            $this->assertSame( 'Your selected form is no longer available.', $answer['data']['error'] );
        }

        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );

        update_option( 'users_can_register', 0 );
        $answer = $this->classic_register( $form );
        $this->assertSame( 'User registration disabled, please contact the admin to enable.', $answer['data']['error'] );

        // Open again: the request passes the gate (and stops later, at the form's own checks).
        update_option( 'users_can_register', 1 );
        $answer = $this->classic_register( $form );
        $this->assertNotSame( 'User registration disabled, please contact the admin to enable.', $answer['data']['error'] ?? '' );
        $this->assertNotSame( 'Your selected form is no longer available.', $answer['data']['error'] ?? '' );
        $this->assertFalse( email_exists( 'classic' . $post_form . '@example.org' ) );
    }

    private function pm_upload( callable $upload, $content ) {
        $tmp = wp_tempnam( 'note.txt' );
        file_put_contents( $tmp, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

        $ids = $upload(
            [
                'name'     => [ 'note.txt' ],
                'tmp_name' => [ $tmp ],
                'size'     => [ strlen( $content ) ],
                'type'     => [ 'text/plain' ],
            ]
        );

        return get_attached_file( $ids[0] );
    }

    /** A private message attachment with a name already in uploads gets its own file (new UI service and classic AJAX). */
    public function test_private_message_attachments_never_overwrite() {
        $pm = WPUF_PRO_ROOT . '/modules/private-message/includes/';

        require_once $pm . 'class-message-service.php';
        require_once WPUF_PRO_ROOT . '/includes/Legacy/modules/private-message/class-private-message-ajax.php';

        $legacy = new ReflectionMethod( WPUF_Private_Message_Ajax::class, 'upload_files' );
        $legacy->setAccessible( true );
        $legacy_object = ( new ReflectionClass( WPUF_Private_Message_Ajax::class ) )->newInstanceWithoutConstructor();

        $uploaders = [
            [ ( new ReflectionClass( WPUF_Message_Service::class ) )->newInstanceWithoutConstructor(), 'upload_files' ],
            function ( $files ) use ( $legacy, $legacy_object ) {
                return $legacy->invoke( $legacy_object, $files );
            },
        ];

        foreach ( $uploaders as $upload ) {
            $first  = $this->pm_upload( $upload, 'first note' );
            $second = $this->pm_upload( $upload, 'second note' );

            $this->assertNotSame( $first, $second );
            $this->assertSame( 'first note', file_get_contents( $first ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $this->assertSame( 'second note', file_get_contents( $second ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

            wp_delete_file( $first );
            wp_delete_file( $second );
        }
    }

    /** A profile photo or avatar is stored only when the attachment belongs to the user (both profile form handlers). */
    public function test_profile_photo_must_belong_to_the_user() {
        $owner  = self::factory()->user->create();
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $theirs = self::factory()->attachment->create( [ 'post_author' => $owner, 'post_mime_type' => 'image/png' ] );
        $mine   = self::factory()->attachment->create( [ 'post_author' => $member, 'post_mime_type' => 'image/png' ] );

        $refused = wpuf_process_profile_photo_attachment( $theirs, $member, 'user_avatar' );
        $this->assertFalse( $refused['success'] );
        $this->assertSame( 'Invalid attachment.', $refused['message'] );

        // Own attachment: past the ownership check (this one has no file on disk).
        $this->assertSame( 'Attachment file not found.', wpuf_process_profile_photo_attachment( $mine, $member, 'user_avatar' )['message'] );

        wp_set_current_user( $member );

        foreach ( [ Legacy_Profile_Form::class, \WeDevs\Wpuf\Pro\Frontend\Profile_Form::class ] as $handler ) {
            $_POST = [ 'wpuf_files' => [ 'avatar' => [ $theirs ] ] ];
            $handler::update_user_meta( [], $member );

            $this->assertSame( $owner, (int) get_post_field( 'post_author', $theirs ), $handler );
            $this->assertEmpty( get_user_meta( $member, 'user_avatar', true ), $handler );
        }
    }
}
