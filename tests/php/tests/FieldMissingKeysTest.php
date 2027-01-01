<?php
/**
 * Post title and multiselect fields from forms that lack some keys (The Events
 * Calendar templates have no `first`) render without PHP notices, classic and
 * server-rendered copies alike.
 *
 * @package WP_User_Frontend
 */

class FieldMissingKeysTest extends WP_UnitTestCase {

    public function test_fields_without_optional_keys_render_quietly() {
        $post   = self::factory()->post->create();
        $fields = [
            'Form_Field_Post_Title'    => [ 'name' => 'post_title', 'template' => 'post_title', 'label' => 'Title' ],
            'Form_Field_MultiDropdown' => [ 'name' => 'zz_m', 'template' => 'multiple_select', 'label' => 'M', 'options' => [ 'a' => 'A' ] ],
        ];
        $notices = [];

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- collects notices for the assertion.
        set_error_handler(
            function ( $no, $str, $file, $line ) use ( &$notices ) {
                $notices[] = basename( $file ) . ':' . $line . ' ' . $str;

                return true;
            }
        );

        foreach ( [ 'WeDevs\Wpuf\Legacy\Frontend\Fields\\', 'WeDevs\Wpuf\Fields\\' ] as $namespace ) {
            foreach ( $fields as $class => $field ) {
                $class = $namespace . $class;

                foreach ( [ null, $post ] as $post_id ) {
                    ob_start();
                    ( new $class() )->render( $field, 0, 'post', $post_id );
                    ob_end_clean();
                }
            }
        }

        restore_error_handler();

        $this->assertSame( [], $notices );
    }
}
