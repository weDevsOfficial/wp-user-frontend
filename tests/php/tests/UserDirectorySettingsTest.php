<?php
/**
 * User Directory settings: what is saved comes back as typed.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Modules\User_Directory\Api\Directory;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

/**
 * @covers \WeDevs\Wpuf\Platform\Stores\UserDirectoryStore
 * @covers \WeDevs\Wpuf\Modules\User_Directory\Api\Directory
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\DirectoryService
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\MemberService
 */
class UserDirectorySettingsTest extends WP_UnitTestCase {

    /**
     * Labels a JSON save used to break: non-Latin text, emoji and a double quote.
     */
    const LABELS = [ '性別', '写真 📷', 'Say "hi"', 'back\\slash' ];

    public function set_up() {
        parent::set_up();

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
    }

    /**
     * Stored settings of a directory, decoded.
     *
     * @param int $id Directory id
     *
     * @return array|null
     */
    private function stored( $id ) {
        return json_decode( get_post_field( 'post_content', $id ), true );
    }

    public function test_store_keeps_non_latin_text_and_quotes_on_create_update_and_duplicate() {
        $store = wpuf()->platform()->get( UserDirectoryStore::class );
        $id    = (int) $store->create( 'Members', [ 'profile_tabs_labels' => [ 'about' => self::LABELS[0] ] ] );

        $this->assertSame( self::LABELS[0], $this->stored( $id )['profile_tabs_labels']['about'] );

        $store->update( $id, 'Members', [ 'labels' => self::LABELS ] );
        $this->assertSame( self::LABELS, $this->stored( $id )['labels'] );

        $copy = (int) $store->duplicate( $id );
        $this->assertSame( self::LABELS, $this->stored( $copy )['labels'] );
    }

    public function test_classic_free_save_keeps_non_latin_text_and_quotes() {
        if ( ! class_exists( Directory::class ) ) {
            require_once WPUF_ROOT . '/modules/user-directory/User_Directory.php';
            require_once WPUF_ROOT . '/modules/user-directory/Api/Directory.php';
        }

        $api     = new Directory();
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/user_directory' );

        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( [ 'directory_title' => 'Members', 'search_placeholder' => self::LABELS[2] ] ) );

        $created = $api->create_item( $request );
        $id      = (int) $created->get_data()['post_id'];

        $this->assertIsArray( $this->stored( $id ), 'A quote must not leave invalid JSON behind.' );
        $this->assertSame( self::LABELS[2], $this->stored( $id )['search_placeholder'] );

        $request = new WP_REST_Request( 'POST', '/wpuf/v1/user_directory/' . $id );
        $request->set_url_params( [ 'id' => $id ] );
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( [ 'profile_tabs_labels' => [ 'about' => self::LABELS[0], 'posts' => self::LABELS[1] ] ] ) );

        $api->update_item( $request );

        $this->assertSame( [ 'about' => self::LABELS[0], 'posts' => self::LABELS[1] ], $this->stored( $id )['profile_tabs_labels'] );
        $this->assertSame( self::LABELS[2], $this->stored( $id )['search_placeholder'] );
    }

    /**
     * A published directory listing every role.
     *
     * @param array $settings Settings over the defaults
     *
     * @return int
     */
    private function directory( array $settings = [] ) {
        $base = wpuf()->platform()->get( DirectoryService::class )->defaults();

        return (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Members', array_merge( $base, [ 'roles' => [ 'all' ] ], $settings ) );
    }

    /**
     * A member's card in the list and their profile name, from the public routes.
     *
     * @param int $directory Directory id
     * @param int $user      User id
     *
     * @return string[] [ card name, profile name ]
     */
    private function names( $directory, $user ) {
        $items = rest_do_request( new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members" ) )->get_data()['items'];
        $card  = wp_list_filter( $items, [ 'id' => $user ] );

        return [
            reset( $card )['name'],
            rest_do_request( new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members/{$user}" ) )->get_data()['name'],
        ];
    }

    public function test_name_to_show_follows_the_directory_setting() {
        do_action( 'rest_api_init' );

        $user = self::factory()->user->create(
            [
                'role'         => 'author',
                'user_login'   => 'miki-k',
                'first_name'   => 'Miki',
                'last_name'    => 'Komatsu',
                'display_name' => 'miki',
            ]
        );

        // No setting: develop's First Last on cards, the display name on the profile.
        $this->assertSame( [ 'Miki Komatsu', 'miki' ], $this->names( $this->directory(), $user ) );
        $this->assertSame( [ 'miki', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'display_name' ] ), $user ) );
        $this->assertSame( [ 'Miki', 'Miki' ], $this->names( $this->directory( [ 'name_format' => 'first_name' ] ), $user ) );
        $this->assertSame( [ 'miki-k', 'miki-k' ], $this->names( $this->directory( [ 'name_format' => 'user_login' ] ), $user ) );

        // No first name: the display name.
        update_user_meta( $user, 'first_name', '' );
        $this->assertSame( [ 'miki', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'first_name' ] ), $user ) );
    }

    public function test_setup_screen_saves_a_known_name_format_only() {
        $service = wpuf()->platform()->get( DirectoryService::class );

        $this->assertSame( 'display_name', $service->sanitize( [ 'name_format' => 'display_name' ], [] )['name_format'] );
        $this->assertArrayNotHasKey( 'name_format', $service->sanitize( [ 'name_format' => 'user_pass' ], [] ) );
    }
}
