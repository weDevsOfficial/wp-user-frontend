<?php
/**
 * The User Directory save refuses a new or edited About item with an empty
 * label or meta key, and keeps items stored that way before loading and saving.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

/**
 * @covers \WeDevs\Wpuf\Platform\UserDirectory\DirectoryService
 */
class UserDirectoryAboutValidationTest extends WP_UnitTestCase {

    /**
     * @var DirectoryService
     */
    private $service;

    public function set_up() {
        parent::set_up();

        if ( ! post_type_exists( UserDirectoryStore::POST_TYPE ) ) {
            register_post_type( UserDirectoryStore::POST_TYPE, [ 'public' => false ] );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        add_filter( 'wpuf_ud_skip_free_limits', '__return_true' );
        $this->service = new DirectoryService( wpuf()->platform()->get( UserDirectoryStore::class ), wpuf()->platform()->get( UserStore::class ) );
    }

    public function tear_down() {
        remove_filter( 'wpuf_ud_skip_free_limits', '__return_true' );
        parent::tear_down();
    }

    public function test_new_items_need_a_label_and_a_meta_key() {
        $result = $this->service->save(
            0,
            'Members',
            [
                'about_tabs_content' => [
                    [ 'id' => 1, 'type' => 'meta_field', 'label' => 'City', 'meta_key' => 'city' ],
                    [ 'id' => 2, 'type' => 'meta_field', 'label' => '  ', 'meta_key' => 'phone' ],
                    [ 'id' => 3, 'type' => 'image_file', 'label' => 'Photo', 'meta_key' => '' ],
                    [ 'id' => 4, 'type' => 'section', 'label' => '' ],
                ],
            ]
        );

        $this->assertWPError( $result );
        $this->assertSame( 400, $result->get_error_data()['status'] );
        $this->assertSame(
            [ 'About item 2: enter a label.', 'About item 3: choose a meta key.', 'About item 4: enter a label.' ],
            $result->get_error_data()['errors']
        );

        $id = $this->service->save( 0, 'Members', [ 'about_tabs_content' => [ [ 'id' => 1, 'type' => 'meta_field', 'label' => 'City', 'meta_key' => 'city' ] ] ] );
        $this->assertIsInt( $id, 'complete items save' );
    }

    public function test_items_stored_empty_before_still_save_until_edited() {
        $id = $this->service->save( 0, 'Members', [] );
        $this->assertIsInt( $id );

        // An old directory: an About item stored with no label and no meta key.
        $settings                       = json_decode( get_post_field( 'post_content', $id ), true );
        $settings['about_tabs_content'] = [ [ 'id' => 7, 'type' => 'meta_field', 'label' => '', 'meta_key' => '' ] ];
        wp_update_post( [ 'ID' => $id, 'post_content' => wp_slash( wp_json_encode( $settings ) ) ] );

        $old   = [ 'id' => 7, 'type' => 'meta_field', 'label' => '', 'meta_key' => '' ];
        $added = [ 'id' => 8, 'type' => 'section', 'label' => 'Contact' ];

        $this->assertSame( $id, $this->service->save( $id, 'Members', [ 'about_tabs_content' => [ $old, $added ] ] ), 'the old item does not block the save' );
        $this->assertNotNull( $this->service->get( $id ), 'and the directory still loads' );

        $this->assertWPError( $this->service->save( $id, 'Members', [ 'about_tabs_content' => [ [ 'id' => 9, 'type' => 'meta_field', 'label' => '', 'meta_key' => '' ] ] ] ) );
    }
}
