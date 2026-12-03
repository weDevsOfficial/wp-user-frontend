<?php

namespace WeDevs\Wpuf\Fields;

use WeDevs\Wpuf\Frontend\Forms\Upload_Handler;

/**
 * Image Field Class
 */
class Form_Field_Image extends Field_Contract {

    public function __construct() {
        $this->name       = __( 'Image Upload', 'wp-user-frontend' );
        $this->input_type = 'image_upload';
        $this->icon       = 'photograph';
    }

    /**
     * Render the Image field
     *
     * @param array  $field_settings
     * @param int    $form_id
     * @param string $type
     * @param int    $post_id
     *
     * @return void
     */
    public function render( $field_settings, $form_id, $type = 'post', $post_id = null ) {
        $this->enqueue_file_upload_scripts();

        $has_images = false;

        if ( isset( $post_id ) && $post_id !== 0 ) {
            $images = $this->get_meta( $post_id, $field_settings['name'], $type, false );

            if ( $this->is_meta( $field_settings ) && ! empty( $images[0] ) ) {
                if ( is_serialized( $images[0] ) ) {
                    $images = wpuf_safe_unserialize( $images[0] );
                }

                if ( is_array( $images[0] ) ) {
                    $images = $images[0];
                }

                $has_images = true;
            }
        }

        $unique_id = sprintf( '%s-%d', $field_settings['name'], $form_id );

        $this->field_print_label( $field_settings, $form_id );

        // Check for the existance of 'button_label' and fallback to label if it is not found
        $label = array_key_exists( 'button_label', $field_settings ) ? $field_settings['button_label'] : $field_settings['label']; ?>

            <div class="wpuf-fields">
                <div id="wpuf-<?php echo esc_attr( $unique_id ); ?>-upload-container">
                    <div class="wpuf-attachment-upload-filelist" data-type="file" data-required="<?php echo esc_attr( $field_settings['required'] ); ?>">
                        <a id="wpuf-<?php echo esc_attr( $unique_id ); ?>-pickfiles" data-form_id="<?php echo esc_attr( $form_id ); ?>" class="button file-selector <?php echo ' wpuf_' . esc_attr( $field_settings['name'] ) . '_' . esc_attr( $form_id ); ?>" href="#"><?php echo esc_html( $label ); ?></a>

                        <ul class="wpuf-attachment-list thumbnails">

                            <?php
                            if ( $has_images ) {
                                foreach ( $images as $attach_id ) {
                                    echo Upload_Handler::attach_html( $attach_id, $field_settings['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                }
                            }
                            ?>
                        </ul>
                    </div>
                </div><!-- .container -->

                <?php $this->help_text( $field_settings ); ?>

            </div> <!-- .wpuf-fields -->

            <script type="text/javascript">
                (function($) {
                    $(document).ready( function(){
                        var uploader = new WPUF_Uploader('wpuf-<?php echo esc_attr( $unique_id ); ?>-pickfiles', 'wpuf-<?php echo esc_attr( $unique_id ); ?>-upload-container', <?php echo esc_attr( isset( $field_settings['count'] ) ? $field_settings['count'] : 1 ); ?>, '<?php echo esc_attr( $field_settings['name'] ); ?>', 'jpg,jpeg,jfif,gif,png,bmp,webp', <?php echo esc_attr( isset( $field_settings['max_size'] ) ? $field_settings['max_size'] : 1024 ); ?>);
                        wpuf_plupload_items.push(uploader);
                    });
                })(jQuery);
            </script>


        <?php
        $this->after_field_print_label();
    }

    /**
     * Get field options setting
     *
     * @return array
     */
    public function get_options_settings() {
        $default_options = $this->get_default_option_settings( true, [ 'dynamic', 'width' ] ); // exclude dynamic

        $settings = [
            [
                'name'          => 'max_size',
                'title'         => __( 'Max. file size', 'wp-user-frontend' ),
                'type'          => 'text',
                'section'       => 'advanced',
                'priority'      => 20,
                'help_text'     => __( 'Enter maximum upload size limit in KB', 'wp-user-frontend' ),
            ],

            [
                'name'          => 'count',
                'title'         => __( 'Max. files', 'wp-user-frontend' ),
                'type'          => 'text',
                'section'       => 'advanced',
                'priority'      => 21,
                'help_text'     => __( 'Number of images can be uploaded', 'wp-user-frontend' ),
            ],
            [
                'name'          => 'button_label',
                'title'         => __( 'Button Label', 'wp-user-frontend' ),
                'type'          => 'text',
                'default'       => __( 'Select Image', 'wp-user-frontend' ),
                'section'       => 'basic',
                'priority'      => 22,
                'help_text'     => __( 'Enter a label for the Select button', 'wp-user-frontend' ),
            ],
            [
                'name'          => 'media_library',
                'title'         => __( 'Media Library', 'wp-user-frontend' ),
                'type'          => 'checkbox',
                'options'       => [ 'yes' => __( 'Allow choosing from the Media Library', 'wp-user-frontend' ) ],
                'is_single_opt' => true,
                'section'       => 'advanced',
                'priority'      => 22,
                'help_text'     => __( 'Logged-in users who can upload files may pick an image already in the Media Library. Users without the Edit Others Posts capability see only their own unattached images.', 'wp-user-frontend' ),
            ],
        ];

        return array_merge( $default_options, $settings );
    }

    /**
     * Get the field props
     *
     * @return array
     */
    public function get_field_props() {
        $defaults = $this->default_attributes();
        $props    = [
            'input_type'        => 'image_upload',
            'max_size'          => '1024',
            'count'             => '1',
            'button_label'      => __( 'Select Image', 'wp-user-frontend' ),
            'is_meta'           => 'yes',
            'id'                => 0,
            'is_new'            => true,
            'show_in_post'      => 'yes',
            'hide_field_label'  => 'no',
        ];

        return array_merge( $defaults, $props );
    }

    /**
     * Prepare entry
     *
     * @param array $field Field settings.
     *
     * @return int[] Sanitized attachment IDs for the field.
     */
    public function prepare_entry( $field ) {
        check_ajax_referer( 'wpuf_form_add' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every ID is cast with absint() below.
        $raw_files = isset( $_POST['wpuf_files'] ) && is_array( $_POST['wpuf_files'] ) ? wp_unslash( $_POST['wpuf_files'] ) : [];

        if ( ! isset( $raw_files[ $field['name'] ] ) ) {
            return [];
        }

        // Each field holds an array of attachment IDs, so sanitize every ID individually.
        return array_map( 'absint', (array) $raw_files[ $field['name'] ] );
    }
}
