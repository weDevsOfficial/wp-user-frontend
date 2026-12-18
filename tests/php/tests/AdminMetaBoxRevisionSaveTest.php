<?php
/**
 * Admin "WPUF Custom Fields" meta box: a save that makes WordPress write a
 * revision used to run save_meta() again for the revision ID. Core maps the
 * revision's meta calls to the parent, and the attachment ownership check
 * failed for the revision ID, so every Image/File Upload value was deleted.
 *
 * @package WP_User_Frontend
 */
class AdminMetaBoxRevisionSaveTest extends WP_UnitTestCase {

    public function tear_down() {
        $_POST = [];
        parent::tear_down();
    }

    public function test_revision_save_keeps_the_parent_upload_values() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );

        self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $form_id,
                'post_status'  => 'publish',
                'post_content' => maybe_serialize(
                    [
                        'input_type' => 'image_upload',
                        'template'   => 'image_upload',
                        'name'       => 'blogafb1',
                        'label'      => 'Image',
                        'is_meta'    => 'yes',
                        'count'      => '1',
                        'id'         => 1,
                    ]
                ),
            ]
        );

        $post_id       = self::factory()->post->create( [ 'post_content' => 'first' ] );
        $attachment_id = self::factory()->attachment->create( [ 'post_parent' => $post_id, 'post_mime_type' => 'image/jpeg' ] );

        add_post_meta( $post_id, 'blogafb1', $attachment_id );

        $posting = \WeDevs\Wpuf\Admin\Posting::init();
        $file    = ( new ReflectionClass( $posting ) )->getFileName();

        $_POST = [
            'wpuf_cf_update'  => wp_create_nonce( plugin_basename( $file ) ),
            'wpuf_cf_form_id' => $form_id,
            'wpuf_files'      => [ 'blogafb1' => [ $attachment_id ] ],
        ];

        // A content change makes core save a revision, which fires save_post again.
        wp_update_post( [ 'ID' => $post_id, 'post_content' => 'second' ] );

        $this->assertNotEmpty( wp_get_post_revisions( $post_id ), 'a revision was written' );
        $this->assertSame( (string) $attachment_id, get_post_meta( $post_id, 'blogafb1', true ) );

        // Direct call with a revision ID changes nothing.
        $revision = current( wp_get_post_revisions( $post_id ) );
        $posting->save_meta( $revision->ID );
        $this->assertSame( (string) $attachment_id, get_post_meta( $post_id, 'blogafb1', true ) );
    }
}
