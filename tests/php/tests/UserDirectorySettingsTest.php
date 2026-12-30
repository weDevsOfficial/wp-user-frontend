<?php
/**
 * User Directory settings: what is saved comes back as typed.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Modules\User_Directory\Api\Directory;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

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
     * A member's card name in the list and their profile heading, from the public routes.
     *
     * @param int $directory Directory id
     * @param int $user      User id
     *
     * @return string[] [ card name, profile heading ]
     */
    private function names( $directory, $user ) {
        $items = rest_do_request( new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members" ) )->get_data()['items'];
        $card  = wp_list_filter( $items, [ 'id' => $user ] );

        return [
            reset( $card )['name'],
            rest_do_request( new WP_REST_Request( 'GET', "/wpuf/v1/user-directories/{$directory}/members/{$user}" ) )->get_data()['display'],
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

        // Cards follow the setting (none: develop's First Last); the profile heading stays the display name.
        $this->assertSame( [ 'Miki Komatsu', 'miki' ], $this->names( $this->directory(), $user ) );
        $this->assertSame( [ 'Miki Komatsu', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'full_name' ] ), $user ) );
        $this->assertSame( [ 'miki', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'display_name' ] ), $user ) );
        $this->assertSame( [ 'Miki', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'first_name' ] ), $user ) );
        $this->assertSame( [ 'miki-k', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'user_login' ] ), $user ) );

        // No first name: the display name.
        update_user_meta( $user, 'first_name', '' );
        $this->assertSame( [ 'miki', 'miki' ], $this->names( $this->directory( [ 'name_format' => 'first_name' ] ), $user ) );
    }

    public function test_setup_screen_saves_name_contact_and_table_columns() {
        $pro = function ( $options ) {
            $options['pro'] = true;

            return $options;
        };

        add_filter( 'wpuf_ud_admin_options', $pro );

        // A fresh service: options() is cached per instance.
        $service = new DirectoryService( wpuf()->platform()->get( UserDirectoryStore::class ), wpuf()->platform()->get( UserStore::class ) );
        $out     = $service->sanitize(
            [
                'name_format' => 'display_name',
                'show_email'  => false,
                'show_phone'  => 'true',
                'columns'     => [ 'role', 'user_pass', 'display_name', 'role' ],
            ],
            []
        );

        remove_filter( 'wpuf_ud_admin_options', $pro );

        $this->assertSame( 'display_name', $out['name_format'] );
        $this->assertFalse( $out['show_email'] );
        $this->assertTrue( $out['show_phone'] );
        // Known columns only, once each, in the admin's order.
        $this->assertSame( [ 'role', 'display_name' ], $out['columns'] );

        $this->assertArrayNotHasKey( 'name_format', $service->sanitize( [ 'name_format' => 'user_pass' ], [] ) );
    }

    public function test_table_has_no_email_column_while_show_email_is_off_or_for_a_logged_out_visitor() {
        $members  = wpuf()->platform()->get( MemberService::class );
        $settings = [ 'directory_layout' => 'layout-1', 'columns' => [ 'display_name', 'user_email' ], 'show_avatar_in_table' => false ];

        $this->assertSame( [ 'display_name', 'user_email' ], wp_list_pluck( $members->columns( $settings ), 'key' ) );
        $this->assertSame( [ 'display_name' ], wp_list_pluck( $members->columns( [ 'show_email' => false ] + $settings ), 'key' ) );

        wp_set_current_user( 0 );
        $this->assertSame( [ 'display_name' ], wp_list_pluck( $members->columns( $settings ), 'key' ) );
    }

    public function test_new_directory_lists_subscribers_only_and_saved_ones_keep_all() {
        $service = wpuf()->platform()->get( DirectoryService::class );

        $this->assertSame( [ 'subscriber' ], $service->options()['defaults']['roles'], 'A new directory must not list administrators by default.' );

        // A saved directory with no roles of its own still lists everyone, as before.
        $this->assertNotSame( [ 'subscriber' ], $service->defaults()['roles'] );
    }

    public function test_free_offers_only_the_128_avatar_and_reads_a_stored_pro_size_as_128() {
        $service = wpuf()->platform()->get( DirectoryService::class );

        if ( $service->is_pro() ) {
            $this->markTestSkipped( 'Pro offers every avatar size.' );
        }

        $free = wp_list_pluck( wp_list_filter( $service->options()['avatar_sizes'], [ 'pro' => false ] ), 'value' );

        $this->assertSame( [ '128' ], array_values( $free ) );
        $this->assertSame( '128', $service->defaults()['avatar_size'] );

        // develop's free wizard saved 192 by default: free shows 128, the stored value is kept for Pro.
        $id = (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Members', [ 'avatar_size' => '192' ] );

        $this->assertSame( '128', $service->get( $id )['settings']['avatar_size'] );
        $this->assertSame( '192', $this->stored( $id )['avatar_size'] );

        // A Pro size sent by the screen is refused; 128 is saved.
        $service->save( $id, 'Members', [ 'avatar_size' => '256' ] );
        $this->assertSame( '192', $this->stored( $id )['avatar_size'] );
        $service->save( $id, 'Members', [ 'avatar_size' => '128' ] );
        $this->assertSame( '128', $this->stored( $id )['avatar_size'] );
    }

    public function test_members_excluded_by_plain_ids_in_4x_stay_excluded_after_a_save_of_the_setup_screen() {
        $service = wpuf()->platform()->get( DirectoryService::class );
        $user    = self::factory()->user->create_and_get( [ 'display_name' => 'Left Out' ] );
        $id      = (int) wpuf()->platform()->get( UserDirectoryStore::class )->create( 'Members', [ 'exclude_users' => $user->ID . ', 999999' ] );
        $screen  = $service->get( $id )['settings'];

        $this->assertSame( [ $user->ID, 999999 ], wp_list_pluck( $screen['excluded_users'], 'id' ) );
        $this->assertSame( 'Left Out', $screen['excluded_users'][0]['name'] );

        $service->save( $id, 'Members', $screen );
        $this->assertSame( [ $user->ID, 999999 ], $service->excluded_ids( $this->stored( $id ) ) );

        // Taking everyone off the list is still possible.
        $service->save( $id, 'Members', [ 'excluded_users' => [] ] );
        $this->assertSame( [], $service->get( $id )['settings']['excluded_users'] );
    }
}
