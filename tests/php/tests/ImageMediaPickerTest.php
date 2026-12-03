<?php
/**
 * The Image Upload field's "Allow choosing from the Media Library" option
 * (weDevsOfficial/wpuf-pro#1978): who gets the picker, the narrowed library
 * query, and the server rules for a picked image on submit and draft.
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

    private function send( $route, array $files ) {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $this->form_id . '/' . $route );

        foreach (
            [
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
        $attached = $this->image( $this->author, self::factory()->post->create() );

        $response = $this->send( 'submissions', [ $own, $others ] );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $post_id = $this->made_post( $response );
        $this->assertSame( [ $own ], $this->stored_ids( $post_id ) );
        $this->assertSame( 0, (int) get_post( $others )->post_parent, 'someone else\'s image stays untouched' );

        // An image attached to another post is never taken over.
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

    public function test_picker_needs_the_option_and_upload_files() {
        $on = $this->field_settings( 'yes' );

        $this->assertTrue( Upload_Service::can_pick_media( $on ) );
        $this->assertFalse( Upload_Service::can_pick_media( $this->field_settings( '' ) ) );
        $this->assertFalse( Upload_Service::can_pick_media( array_merge( $on, [ 'template' => 'file_upload' ] ) ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertFalse( Upload_Service::can_pick_media( $on ) );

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
        list( $field, $needs ) = $this->schema_field();
        $this->assertTrue( $field['media_picker'] );
        $this->assertTrue( $needs['media'] );

        $this->set_option( '' );
        list( $field, $needs ) = $this->schema_field();
        $this->assertArrayNotHasKey( 'media_picker', $field );
        $this->assertArrayNotHasKey( 'media', $needs );
    }

    public function test_library_query_is_narrowed_on_the_server() {
        $base = [ 'post_type' => 'attachment' ];

        // Not the picker: core's query is left alone.
        $this->assertSame( $base, apply_filters( 'ajax_query_attachments_args', $base ) );

        $_REQUEST['query'] = [
            'wpuf_form_id' => (string) $this->form_id,
            'wpuf_field'   => self::FIELD,
        ];

        $query = apply_filters( 'ajax_query_attachments_args', $base );
        $this->assertSame( 'image', $query['post_mime_type'] );
        $this->assertSame( 0, $query['post_parent'] );
        $this->assertSame( $this->author, $query['author'] );

        // An editor sees every unattached image.
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        $this->assertArrayNotHasKey( 'author', apply_filters( 'ajax_query_attachments_args', $base ) );

        // Option off, or a field that is not there: nothing is listed.
        $this->set_option( '' );
        $this->assertSame( [ 0 ], apply_filters( 'ajax_query_attachments_args', $base )['post__in'] );

        $_REQUEST['query']['wpuf_field'] = 'post_title';
        $this->assertSame( [ 0 ], apply_filters( 'ajax_query_attachments_args', $base )['post__in'] );
    }
}
