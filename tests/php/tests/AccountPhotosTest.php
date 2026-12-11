<?php
/**
 * Account header photos: `wpuf/v1/account/avatar|cover` are a Pro feature
 * (403 without Pro), remove clears the user meta the profile / cover photo
 * fields write and deletes only the user's own attachment.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Account\Account_Photos;

class AccountPhotosTest extends WP_UnitTestCase {

    /**
     * @var int
     */
    private $user;

    public function set_up() {
        parent::set_up();

        $this->user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $this->user );
        do_action( 'rest_api_init' );
    }

    public function tear_down() {
        remove_all_filters( 'wpuf_account_photos_editable' );
        parent::tear_down();
    }

    private function request( $method, $route ) {
        return rest_get_server()->dispatch( new WP_REST_Request( $method, '/wpuf/v1' . $route ) );
    }

    public function test_routes_need_pro() {
        add_filter( 'wpuf_account_photos_editable', '__return_false' );

        foreach ( [ '/account/avatar', '/account/cover' ] as $route ) {
            $this->assertSame( 403, $this->request( 'DELETE', $route )->get_status(), $route );
            $this->assertSame( 403, $this->request( 'POST', $route )->get_status(), $route );
        }

        $profile = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->profile();
        $this->assertFalse( $profile['photos_editable'] );
    }

    public function test_remove_clears_the_meta_and_deletes_only_own_attachments() {
        add_filter( 'wpuf_account_photos_editable', '__return_true' );

        $own   = self::factory()->attachment->create( [ 'post_author' => $this->user ] );
        $other = self::factory()->attachment->create( [ 'post_author' => self::factory()->user->create() ] );

        update_user_meta( $this->user, 'wpuf_profile_photo', $own );
        update_user_meta( $this->user, 'wpuf_cover_photo', $other );

        $profile = $this->request( 'DELETE', '/account/avatar' )->get_data()['profile'];
        $this->assertSame( '', get_user_meta( $this->user, 'wpuf_profile_photo', true ) );
        $this->assertNull( get_post( $own ), 'own photo deleted' );
        $this->assertFalse( $profile['avatar']['custom'] );
        $this->assertTrue( $profile['photos_editable'] );

        $this->assertSame( 200, $this->request( 'DELETE', '/account/cover' )->get_status() );
        $this->assertSame( '', get_user_meta( $this->user, 'wpuf_cover_photo', true ) );
        $this->assertNotNull( get_post( $other ), 'someone else\'s attachment is kept' );
    }

    public function test_upload_without_a_file_is_refused() {
        add_filter( 'wpuf_account_photos_editable', '__return_true' );

        $response = $this->request( 'POST', '/account/cover' );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'wpuf_account_no_file', $response->get_data()['code'] );
    }

    public function test_photos_are_stored_without_the_form_field_binding() {
        $attachment = self::factory()->attachment->create( [ 'post_author' => 0 ] );
        $uploads    = $this->getMockBuilder( \WeDevs\Wpuf\Frontend\Forms\Upload_Service::class )
            ->disableOriginalConstructor()
            ->onlyMethods( [ 'upload', 'store_file' ] )
            ->getMock();

        // The form upload refuses (no profile / cover field to bind to), as on a real site.
        $uploads->method( 'upload' )->willReturn( new WP_Error( 'wpuf_upload_forbidden', 'not allowed', [ 'status' => 403 ] ) );
        $uploads->method( 'store_file' )->willReturn( $attachment );

        $photos = new Account_Photos( $uploads );

        foreach ( [ Account_Photos::PROFILE => 'wpuf_profile_photo', Account_Photos::COVER => 'wpuf_cover_photo' ] as $kind => $meta ) {
            $result = $photos->store(
                [
                    'name' => 'me.png',
                    'size' => 1024,
                ],
                $kind
            );

            $this->assertSame( $attachment, $result, $kind );
            $this->assertSame( $attachment, (int) get_user_meta( $this->user, $meta, true ), $kind );
        }

        $this->assertSame( $this->user, (int) get_post_field( 'post_author', $attachment ), 'the photo belongs to the user' );
    }

    /**
     * A member's uploaded avatar is cut to the Avatar Size setting: "120x80"
     * is 120 by 80, "150" is a 150 square, and an empty or unreadable value
     * is the default 100 by 100.
     */
    public function test_uploaded_avatar_is_cut_to_the_avatar_size_setting() {
        $attachment = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
        update_user_meta( $this->user, 'user_avatar', $attachment );

        foreach ( [ '120x80' => [ 120, 80 ], '150' => [ 150, 150 ], '' => [ 100, 100 ], '100X100' => [ 100, 100 ], 'abc' => [ 100, 100 ] ] as $setting => $size ) {
            update_option( 'wpuf_profile', [ 'avatar_size' => $setting ] );

            $this->assertNotEmpty( get_avatar_url( $this->user ) );

            $registered = wp_get_registered_image_subsizes()['wpuf_avatar_image_size'];
            $this->assertSame( $size, [ $registered['width'], $registered['height'] ], var_export( $setting, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
        }
    }
}
