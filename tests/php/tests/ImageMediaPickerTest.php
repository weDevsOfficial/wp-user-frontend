<?php
/**
 * The Image Upload field's "Allow choosing from the Media Library" option
 * (weDevsOfficial/wpuf-pro#1978, #1990): who gets the picker, the user's own
 * image library, and the server rules for a picked image on submit and draft.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Forms\Form_Schema;
use WeDevs\Wpuf\Frontend\Forms\Submission_Validator;
use WeDevs\Wpuf\Frontend\Forms\Upload_Service;

class ImageMediaPickerTest extends WP_UnitTestCase {

    const FIELD = 'zz_media1978_pics';

    private $form_id;

    private $field_post;

    private $author;

    private $other;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );

        $this->form_id    = wpuf_create_sample_form( 'zz-media1978 form', 'wpuf_forms' );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $this->form_id ), [ 'draft_post' => 'true' ] ) );
        $this->field_post = self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $this->form_id,
                'post_status'  => 'publish',
                'menu_order'   => 99,
                'post_content' => maybe_serialize( $this->field_settings( 'yes' ) ),
            ]
        );

        $this->author = self::factory()->user->create( [ 'role' => 'author' ] );
        $this->other  = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $this->author );
    }

    public function tear_down() {
        unset( $_REQUEST['query'] );
        delete_option( 'wpuf_general' );

        parent::tear_down();
    }

    private function field_settings( $media_library ) {
        return [
            'input_type'    => 'image_upload',
            'template'      => 'image_upload',
            'label'         => 'Pics',
            'name'          => self::FIELD,
            'is_meta'       => 'yes',
            'required'      => 'no',
            'count'         => '2',
            'max_size'      => '1',
            'media_library' => $media_library,
            'wpuf_cond'     => [ 'condition_status' => 'no' ],
            'id'            => 99,
        ];
    }

    private function set_option( $media_library ) {
        wp_update_post(
            [
                'ID'           => $this->field_post,
                'post_content' => maybe_serialize( $this->field_settings( $media_library ) ),
            ]
        );
    }

    private function image( $author, $parent = 0, $bytes = 10 ) {
        $upload = wp_upload_bits( 'zz-media1978-' . wp_generate_password( 6, false ) . '.jpg', null, str_repeat( 'x', $bytes ) );

        return self::factory()->attachment->create_object(
            $upload['file'],
            $parent,
            [
                'post_mime_type' => 'image/jpeg',
                'post_author'    => $author,
            ]
        );
    }

    private function send( $route, array $files, array $extra = [], $method = 'POST' ) {
        $request = new WP_REST_Request( $method, '/wpuf/v1/forms/' . $this->form_id . '/' . $route );

        foreach (
            $extra + [
                'form_id'      => $this->form_id,
                'post_title'   => 'zz-media1978 post',
                'post_content' => 'Body',
                'page_id'      => 0,
                'wpuf_nonce'   => wp_create_nonce( 'wpuf_form_add' ),
                'wpuf_files'   => [ self::FIELD => $files ],
            ] as $key => $value
        ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    /**
     * The post the request made (a submission answers no id, a draft does).
     */
    private function made_post( $response ) {
        $data = $response->get_data();

        if ( ! empty( $data['post_id'] ) ) {
            return (int) $data['post_id'];
        }

        $posts = get_posts(
            [
                'post_status' => 'any',
                'title'       => 'zz-media1978 post',
                'orderby'     => 'ID',
                'order'       => 'DESC',
                'numberposts' => 1,
                'fields'      => 'ids',
            ]
        );

        return (int) reset( $posts );
    }

    private function stored_ids( $post_id ) {
        return array_map( 'intval', (array) get_post_meta( $post_id, self::FIELD, true ) );
    }

    public function test_submit_keeps_own_library_image_and_refuses_someone_elses() {
        $own      = $this->image( $this->author );
        $others   = $this->image( $this->other );
        $attached = $this->image( $this->author, self::factory()->post->create( [ 'post_author' => $this->other ] ) );

        $response = $this->send( 'submissions', [ $own, $others ] );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $post_id = $this->made_post( $response );
        $this->assertSame( [ $own ], $this->stored_ids( $post_id ) );
        $this->assertSame( 0, (int) get_post( $others )->post_parent, 'someone else\'s image stays untouched' );

        // An image attached to another user's post is never taken over (an own post: wpuf-pro#1990 reuse).
        $response = $this->send( 'submissions', [ $attached ] );
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [], array_filter( $this->stored_ids( $this->made_post( $response ) ) ) );
        $this->assertNotSame( $this->made_post( $response ), (int) get_post( $attached )->post_parent );
    }

    public function test_draft_keeps_own_library_image_and_refuses_someone_elses() {
        $own    = $this->image( $this->author );
        $others = $this->image( $this->other );

        $response = $this->send( 'drafts', [ $own, $others ] );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( [ $own ], $this->stored_ids( $this->made_post( $response ) ) );
        $this->assertSame( 0, (int) get_post( $others )->post_parent );
    }

    public function test_validator_checks_type_and_size_of_picks_only_with_the_option_on() {
        $validator = new Submission_Validator();
        $big       = $this->image( $this->author, 0, 2048 );
        $pdf       = self::factory()->attachment->create_object( 'zz-media1978.pdf', 0, [ 'post_mime_type' => 'application/pdf' ] );
        $on        = [ $this->field_settings( 'yes' ) ];
        $off       = [ $this->field_settings( '' ) ];

        $this->assertSame( 'File size is too big. The limit is 1 kB.', $validator->validate( $on, [ 'wpuf_files' => [ self::FIELD => [ $big ] ] ] ) );
        $this->assertSame( 'Choose an image in Pics.', $validator->validate( $on, [ 'wpuf_files' => [ self::FIELD => [ $pdf ] ] ] ) );
        $this->assertSame( '', $validator->validate( $on, [ 'wpuf_files' => [ self::FIELD => [ $this->image( $this->author ) ] ] ] ) );
        $this->assertSame( 'You can upload at most 2 files.', $validator->validate( $on, [ 'wpuf_files' => [ self::FIELD => [ 1, 2, 3 ] ] ] ) );

        // Option off: the field checks exactly what it checked before.
        $this->assertSame( '', $validator->validate( $off, [ 'wpuf_files' => [ self::FIELD => [ $big ] ] ] ) );
    }

    public function test_picker_needs_the_option_and_a_login() {
        $on = $this->field_settings( 'yes' );

        $this->assertTrue( Upload_Service::can_pick_media( $on ) );
        $this->assertFalse( Upload_Service::can_pick_media( $this->field_settings( '' ) ) );
        $this->assertFalse( Upload_Service::can_pick_media( array_merge( $on, [ 'template' => 'file_upload' ] ) ) );

        // The picker lists only the user's own images, so upload_files is not needed (wpuf-pro#1990).
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertTrue( Upload_Service::can_pick_media( $on ) );

        wp_set_current_user( 0 );
        $this->assertFalse( Upload_Service::can_pick_media( $on ) );
    }

    private function schema_field() {
        $schema = wpuf()->platform()->get( Form_Schema::class )->build( $this->form_id );

        foreach ( $schema['fields'] as $field ) {
            if ( self::FIELD === $field['name'] ) {
                return [ $field, $schema['needs'] ];
            }
        }

        $this->fail( 'field missing from the schema' );
    }

    public function test_schema_offers_the_picker_only_when_allowed() {
        list( $field ) = $this->schema_field();
        $this->assertTrue( $field['media_picker'] );

        $this->set_option( '' );
        list( $field ) = $this->schema_field();
        $this->assertArrayNotHasKey( 'media_picker', $field );
    }

    private function library( $field = self::FIELD, $search = '' ) {
        $request = new WP_REST_Request( 'GET', '/wpuf/v1/uploads/library' );
        $request->set_query_params( [ 'form_id' => $this->form_id, 'field' => $field, 'search' => $search ] );

        return rest_do_request( $request );
    }

    private function listed( $response ) {
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        return array_map( 'intval', wp_list_pluck( $response->get_data()['items'], 'id' ) );
    }

    public function test_library_lists_only_the_users_own_images() {
        $own_post   = self::factory()->post->create( [ 'post_author' => $this->author ] );
        $other_post = self::factory()->post->create( [ 'post_author' => $this->other ] );

        $loose     = $this->image( $this->author );
        $on_own    = $this->image( $this->author, $own_post );
        $on_others = $this->image( $this->author, $other_post );
        $theirs    = $this->image( $this->other );
        $theirs_on = $this->image( $this->other, $other_post );
        $document  = self::factory()->attachment->create_object( 'zz-media1990.pdf', 0, [ 'post_mime_type' => 'application/pdf', 'post_author' => $this->author ] );

        $ids = $this->listed( $this->library() );
        sort( $ids );
        $this->assertSame( [ $loose, $on_own ], $ids, 'own images, unattached or on own posts' );
        $this->assertNotContains( $on_others, $ids );
        $this->assertNotContains( $theirs, $ids );
        $this->assertNotContains( $theirs_on, $ids );
        $this->assertNotContains( $document, $ids );

        // An editor, a subscriber: still only their own images.
        $editor = self::factory()->user->create( [ 'role' => 'editor' ] );
        wp_set_current_user( $editor );
        $this->assertSame( [], $this->listed( $this->library() ) );

        $subscriber = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $subscriber );
        $mine = $this->image( $subscriber );
        $this->assertSame( [ $mine ], $this->listed( $this->library() ) );

        // A field without the option, or no field: refused. Logged out: refused.
        $this->assertSame( 403, $this->library( 'post_title' )->get_status() );
        $this->set_option( '' );
        $this->assertSame( 403, $this->library()->get_status() );
        wp_set_current_user( 0 );
        $this->assertSame( 401, $this->library()->get_status() );
    }

    /**
     * An image uploaded through the form (Upload_Handler marks every WPUF upload).
     */
    private function uploaded_image( $author ) {
        $id = $this->image( $author );
        update_post_meta( $id, '_wpuf_attachment', 1 );

        return $id;
    }

    /**
     * Submit a new post with these images, then edit it removing $removed.
     */
    private function submit_then_remove( array $ids, $removed, array $kept ) {
        $response = $this->send( 'submissions', $ids );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $post_id = $this->made_post( $response );

        $edit = $this->send(
            'submissions/' . $post_id,
            // The removed id is posted again too: a detached pick must not be stored back.
            [ $removed ] + $kept,
            [
                'post_id'            => $post_id,
                'delete_attachments' => [ (string) $removed ],
            ],
            'PUT'
        );
        $this->assertSame( 200, $edit->get_status(), wp_json_encode( $edit->get_data() ) );

        return $post_id;
    }

    public function test_picked_image_removed_on_edit_is_detached_and_kept() {
        $picked   = $this->image( $this->author );
        $uploaded = $this->uploaded_image( $this->author );

        $response = $this->send( 'submissions', [ $picked, $uploaded ] );
        $this->assertSame( 200, $response->get_status() );
        $post_id = $this->made_post( $response );
        $this->assertSame( [ $picked ], get_post_meta( $post_id, '_wpuf_picked_attachments', true ), 'only the pick is recorded' );
        $this->assertSame( $post_id, (int) get_post( $picked )->post_parent );

        $edit = $this->send(
            'submissions/' . $post_id,
            [ $picked, $uploaded ],
            [
                'post_id'            => $post_id,
                'delete_attachments' => [ (string) $picked ],
            ],
            'PUT'
        );
        $this->assertSame( 200, $edit->get_status(), wp_json_encode( $edit->get_data() ) );

        $this->assertInstanceOf( WP_Post::class, get_post( $picked ), 'the picked image stays in the library' );
        $this->assertSame( 0, (int) get_post( $picked )->post_parent, 'and is detached from the post' );
        $this->assertSame( [ $uploaded ], $this->stored_ids( $post_id ), 'and is out of the field' );
    }

    public function test_uploaded_image_removed_on_edit_is_deleted_as_before() {
        $uploaded = $this->uploaded_image( $this->author );
        $post_id  = $this->submit_then_remove( [ $uploaded ], $uploaded, [] );

        $this->assertNull( get_post( $uploaded ) );
        $this->assertSame( '', get_post_meta( $post_id, '_wpuf_picked_attachments', true ) );
        $this->assertSame( [], array_filter( $this->stored_ids( $post_id ) ) );
    }

    public function test_draft_records_the_picks() {
        $picked   = $this->image( $this->author );
        $uploaded = $this->uploaded_image( $this->author );

        $response = $this->send( 'drafts', [ $picked, $uploaded ] );
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [ $picked ], get_post_meta( $this->made_post( $response ), '_wpuf_picked_attachments', true ) );
    }

    public function test_deleting_the_post_keeps_picked_images() {
        $picked  = $this->image( $this->author );
        $trashed = $this->image( $this->author );

        $post_id = $this->made_post( $this->send( 'submissions', [ $picked ] ) );
        $this->assertSame( [ $picked ], $this->stored_ids( $post_id ) );
        wp_delete_post( $post_id, true );
        $this->assertInstanceOf( WP_Post::class, get_post( $picked ) );

        $post_id = $this->made_post( $this->send( 'submissions', [ $trashed ] ) );
        wp_trash_post( $post_id );
        $this->assertInstanceOf( WP_Post::class, get_post( $trashed ) );
    }

    public function test_own_image_from_another_own_post_is_reused_and_never_moved_or_deleted() {
        $first_post = $this->made_post( $this->send( 'submissions', [ $uploaded = $this->uploaded_image( $this->author ) ] ) );
        $this->assertSame( $first_post, (int) get_post( $uploaded )->post_parent );

        // A second post picks the same image: stored there, recorded as a pick, still on the first post.
        $response = $this->send( 'submissions', [ $uploaded ], [ 'post_title' => 'zz-media1990 second' ] );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $second = (int) get_posts( [ 'title' => 'zz-media1990 second', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1 ] )[0];
        $this->assertSame( [ $uploaded ], $this->stored_ids( $second ) );
        $this->assertSame( [ $uploaded ], get_post_meta( $second, '_wpuf_picked_attachments', true ) );
        $this->assertSame( $first_post, (int) get_post( $uploaded )->post_parent, 'never moved off its first post' );

        // Removed from the first post while the second still uses it: not deleted, only detached.
        $edit = $this->send( 'submissions/' . $first_post, [], [ 'post_id' => $first_post, 'delete_attachments' => [ (string) $uploaded ] ], 'PUT' );
        $this->assertSame( 200, $edit->get_status(), wp_json_encode( $edit->get_data() ) );
        $this->assertInstanceOf( WP_Post::class, get_post( $uploaded ) );
        $this->assertSame( [ $uploaded ], $this->stored_ids( $second ) );
    }

    public function test_images_attached_to_other_users_posts_are_refused() {
        $other_post = self::factory()->post->create( [ 'post_author' => $this->other ] );
        $theirs     = $this->image( $this->other, $other_post );
        $mine_there = $this->image( $this->author, $other_post );

        $post_id = $this->made_post( $this->send( 'submissions', [ $theirs, $mine_there ] ) );
        $this->assertSame( [], array_filter( $this->stored_ids( $post_id ) ) );
        $this->assertSame( $other_post, (int) get_post( $theirs )->post_parent );
        $this->assertSame( $other_post, (int) get_post( $mine_there )->post_parent );
    }

    public function test_classic_site_keeps_refusing_images_of_other_posts() {
        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        $own_post = self::factory()->post->create( [ 'post_author' => $this->author ] );
        $on_own   = $this->image( $this->author, $own_post );

        $method = new ReflectionMethod( \WeDevs\Wpuf\Frontend\Forms\Post_Form_Handler::class, 'is_attachment_associable' );
        $method->setAccessible( true );
        $this->assertFalse( $method->invoke( null, $on_own, self::factory()->post->create( [ 'post_author' => $this->author ] ) ) );

        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );
        $this->assertTrue( $method->invoke( null, $on_own, self::factory()->post->create( [ 'post_author' => $this->author ] ) ) );
    }
}
