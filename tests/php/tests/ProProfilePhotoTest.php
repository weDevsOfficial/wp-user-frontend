<?php
/**
 * Avatar / profile photo / cover photo uploads: a real image is saved even
 * when its compressed bytes happen to hold "<?" and a space, while a file
 * that is not an image (PHP renamed to .jpg) or that carries a full PHP open
 * tag is still refused, and the form tells the visitor before saving. The
 * Profile Photo of a Pro registration / profile form is kept: the plain
 * custom-field loop no longer overwrites it with an empty value, a removed
 * photo is still cleared. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Frontend\Profile_Form;

class ProProfilePhotoTest extends WP_UnitTestCase {

    private $meta_vars = [
        [
            'input_type' => 'profile_photo',
            'template'   => 'profile_photo',
            'name'       => 'wpuf_profile_photo',
            'is_meta'    => 'yes',
            'max_size'   => 1024,
        ],
    ];

    public function set_up() {
        parent::set_up();

        if ( ! function_exists( 'wpuf_process_profile_photo_attachment' ) || ! class_exists( Profile_Form::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    public function tear_down() {
        $_POST = [];

        parent::tear_down();
    }

    /**
     * An attachment owned by the user, made from the test JPEG with bytes added.
     *
     * @param int    $user    Owner.
     * @param string $name    File name.
     * @param string $content File content.
     *
     * @return int Attachment ID
     */
    private function upload( $user, $name, $content ) {
        $file = get_temp_dir() . $name;

        file_put_contents( $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

        $id = self::factory()->attachment->create_upload_object( $file );

        wp_update_post( [ 'ID' => $id, 'post_author' => $user ] );
        wp_delete_file( $file );

        return $id;
    }

    private function jpeg() {
        return file_get_contents( DIR_TESTDATA . '/images/33772.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
    }

    public function test_a_real_image_with_short_tag_bytes_is_saved() {
        $user  = self::factory()->user->create();
        $photo = $this->upload( $user, 'phone-photo.jpg', $this->jpeg() . "\x3c\x3f\x0a\x3c\x3f\x3d\x3c\x3f\x20" );

        $result = wpuf_process_profile_photo_attachment( $photo, $user, 'user_avatar', 5 * 1024 * 1024 );

        $this->assertTrue( $result['success'], $result['message'] );
        $this->assertSame( (string) $photo, (string) get_user_meta( $user, 'user_avatar', true ) );
    }

    public function test_a_file_that_is_not_an_image_or_holds_php_is_refused() {
        $user    = self::factory()->user->create();
        $renamed = $this->upload( $user, 'renamed.jpg', "<?php echo 'x';\n" );
        $hidden  = $this->upload( $user, 'polyglot.jpg', $this->jpeg() . '<?php echo 1;' );

        $this->assertFalse( wpuf_process_profile_photo_attachment( $renamed, $user, 'user_avatar' )['success'], 'PHP renamed to .jpg' );
        $this->assertSame( 'File contains potentially malicious content.', wpuf_process_profile_photo_attachment( $hidden, $user, 'user_avatar' )['message'] );
        $this->assertSame( '', (string) get_user_meta( $user, 'user_avatar', true ) );
    }

    public function test_the_form_reports_a_refused_image_before_saving() {
        $user    = self::factory()->user->create();
        $renamed = $this->upload( $user, 'renamed.jpg', "<?php echo 'x';\n" );
        $photo   = $this->upload( $user, 'phone-photo.jpg', $this->jpeg() . "\x3c\x3f\x0a" );

        wp_set_current_user( $user );

        $this->assertSame( [], Profile_Form::photo_upload_error( [ 'wpuf_files' => [ 'avatar' => [ (string) $photo ] ] ] ) );
        $this->assertArrayHasKey( 'wpuf_cover_photo', Profile_Form::photo_upload_error( [ 'wpuf_files' => [ 'wpuf_cover_photo' => [ (string) $renamed ] ] ] ) );

        // Another user's upload is not checked here (update_user_meta() skips it).
        wp_set_current_user( self::factory()->user->create() );
        $this->assertSame( [], Profile_Form::photo_upload_error( [ 'wpuf_files' => [ 'avatar' => [ (string) $renamed ] ] ] ) );
    }

    public function test_uploaded_photo_is_kept_and_a_removed_one_cleared() {
        $user  = self::factory()->user->create();
        $photo = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );

        // The member's own upload: a profile photo must belong to the user.
        wp_update_post( [ 'ID' => $photo, 'post_author' => $user ] );
        wp_set_current_user( $user );

        $_POST = [ 'wpuf_files' => [ 'wpuf_profile_photo' => [ (string) $photo ] ] ];
        Profile_Form::update_user_meta( $this->meta_vars, $user );

        $this->assertSame( (string) $photo, (string) get_user_meta( $user, 'wpuf_profile_photo', true ) );

        // Saved again without a file: the member removed it.
        $_POST = [];
        Profile_Form::update_user_meta( $this->meta_vars, $user );

        $this->assertSame( '', (string) get_user_meta( $user, 'wpuf_profile_photo', true ) );
    }
}
