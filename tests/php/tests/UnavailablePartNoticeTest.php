<?php
/**
 * A form or user directory that is gone, in the trash or not published shows a
 * notice by status: visitors a short line, editors what to do.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Renderer;

/**
 * Unavailable part notice tests.
 */
class UnavailablePartNoticeTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        // The test site may not register them (module or admin boot).
        foreach ( [ 'wpuf_forms', 'wpuf_user_listing' ] as $type ) {
            if ( ! post_type_exists( $type ) ) {
                register_post_type( $type );
            }
        }
    }

    private function renderer() {
        return wpuf()->platform()->get( Renderer::class );
    }

    public function test_message_follows_the_status_and_the_viewer() {
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'trash' ] );
        $dir  = self::factory()->post->create( [ 'post_type' => 'wpuf_user_listing', 'post_status' => 'draft' ] );

        wp_set_current_user( 0 );
        $this->assertSame( 'This form is not available right now.', $this->renderer()->unavailable_message( $form ) );
        $this->assertSame( 'This user directory is not available right now.', $this->renderer()->unavailable_message( $dir, 'directory' ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertSame( 'This form is in the trash. Restore it to show it here.', $this->renderer()->unavailable_message( $form ) );
        $this->assertSame( 'This user directory is not published. Publish it to show it here.', $this->renderer()->unavailable_message( $dir, 'directory' ) );

        $this->assertSame( 'Your selected form is no longer available.', $this->renderer()->unavailable_message( 999999 ) );
    }

    public function test_notice_escapes_and_wraps_the_message() {
        $html = $this->renderer()->notice( 'Hi <script>x</script>' );

        $this->assertStringContainsString( 'wpuf-frontend wpuf-form-gate', $html );
        $this->assertStringNotContainsString( '<script>', $html );
    }
}
