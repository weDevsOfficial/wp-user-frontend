<?php
/**
 * The classic image (free) and file (Pro) fields read a stored comma list
 * ("12,34", an older storage format) as every file, so a re-save keeps them.
 *
 * @package WP_User_Frontend
 */

class ClassicUploadCommaListTest extends WP_UnitTestCase {

    private function ids_in( $html ) {
        preg_match_all( '/name="wpuf_files\[zz_up\]\[\]" value="(\d+)"/', $html, $m );

        return array_map( 'intval', $m[1] );
    }

    private function stored_post() {
        $post = self::factory()->post->create();
        $a    = self::factory()->attachment->create_object( 'a.txt', $post, [ 'post_mime_type' => 'text/plain' ] );
        $b    = self::factory()->attachment->create_object( 'b.txt', $post, [ 'post_mime_type' => 'text/plain' ] );

        update_post_meta( $post, 'zz_up', $a . ',' . $b );

        return [ $post, [ $a, $b ] ];
    }

    private function settings() {
        return [
            'id'           => 3,
            'name'         => 'zz_up',
            'label'        => 'Files',
            'required'     => 'no',
            'is_meta'      => 'yes',
            'count'        => 5,
            'max_size'     => 1024,
            'extension'    => [ 'pdf' ],
            'template'     => 'file_upload',
            'help'         => '',
            'css'          => '',
            'button_label' => 'Upload',
        ];
    }

    public function test_classic_image_field_reads_a_comma_list() {
        $class = 'WeDevs\Wpuf\Legacy\Frontend\Fields\Form_Field_Image';

        list( $post, $ids ) = $this->stored_post();

        ob_start();
        ( new $class() )->render( $this->settings(), 0, 'post', $post );

        $this->assertSame( $ids, $this->ids_in( ob_get_clean() ) );
    }

    public function test_classic_pro_file_field_reads_a_comma_list() {
        $class = 'WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\Field_File';

        if ( ! class_exists( $class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        list( $post, $ids ) = $this->stored_post();

        ob_start();
        ( new $class() )->render( $this->settings(), 0, 'post', $post );

        $this->assertSame( $ids, $this->ids_in( ob_get_clean() ) );
    }
}
