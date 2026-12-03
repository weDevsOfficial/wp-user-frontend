<?php
/**
 * User Directory settings: what is saved comes back as typed.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Modules\User_Directory\Api\Directory;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;

/**
 * @covers \WeDevs\Wpuf\Platform\Stores\UserDirectoryStore
 * @covers \WeDevs\Wpuf\Modules\User_Directory\Api\Directory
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
}
