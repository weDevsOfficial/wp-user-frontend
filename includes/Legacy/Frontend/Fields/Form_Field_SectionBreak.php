<?php

namespace WeDevs\Wpuf\Legacy\Frontend\Fields;

// Classic UI (ADR 0010): develop's includes/Fields/Form_Field_SectionBreak.php (4.3.x) as it was; namespace moved. Removed with the classic UI.

/**
 * Section Break Field Class
 */
class Form_Field_SectionBreak extends Field_Contract {

    public function __construct() {
        $this->name       = __( 'Section Break', 'wp-user-frontend' );
        $this->input_type = 'section_break';
        $this->icon       = 'menu-alt-4';
    }

    /**
     * Render the Section Break field
     *
     * @param array  $field_settings
     * @param int    $form_id
     * @param string $type
     * @param int    $post_id
     *
     * @return void
     */
    public function render( $field_settings, $form_id, $type = 'post', $post_id = null ) {
        $field_settings['name'] = isset( $field_settings['name'] ) ? $field_settings['name'] : $this->input_type;
        $field_settings['description'] = isset( $field_settings['description'] ) ? $field_settings['description'] : '';
        // Forms saved before the alignment option existed have no value: keep them centred.
        $alignment = isset( $field_settings['title_alignment'] ) && in_array( $field_settings['title_alignment'], [ 'left', 'right' ], true ) ? $field_settings['title_alignment'] : 'center'; ?>
        <li <?php $this->print_list_attributes( $field_settings ); ?>>
            <div class="wpuf-section-wrap wpuf-fields <?php echo esc_attr( 'section_' . $form_id ); ?><?php echo esc_attr( ' wpuf_' . $field_settings['name'] . '_' . $form_id ); ?>" style="width: 100%; text-align:<?php echo esc_attr( $alignment ); ?>">
                <h2 class="wpuf-section-title"><?php echo esc_attr( $field_settings['label'] ); ?></h2>
                <div class="wpuf-section-details"><?php echo esc_attr( $field_settings['description'] ); ?></div>
            </div>

        </li>
        <?php
    }

    /**
     * It's a full width block
     *
     * @return bool
     */
    public function is_full_width() {
        return true;
    }

    /**
     * Get field options setting
     *
     * @return array
     */
    public function get_options_settings() {
        $options = [
            [
                'name'      => 'label',
                'title'     => __( 'Title', 'wp-user-frontend' ),
                'type'      => 'text',
                'section'   => 'basic',
                'priority'  => 10,
                'help_text' => __( 'Title of the section', 'wp-user-frontend' ),
            ],
            [
                'name'      => 'description',
                'title'     => __( 'Description', 'wp-user-frontend' ),
                'type'      => 'textarea',
                'section'   => 'basic',
                'priority'  => 12,
                'help_text' => __( 'Some details text about the section', 'wp-user-frontend' ),
            ],
            [
                'name'      => 'title_alignment',
                'title'     => __( 'Title Alignment', 'wp-user-frontend' ),
                'type'      => 'select',
                'options'   => [
                    'left'   => __( 'Left', 'wp-user-frontend' ),
                    'center' => __( 'Center', 'wp-user-frontend' ),
                    'right'  => __( 'Right', 'wp-user-frontend' ),
                ],
                'default'   => 'center',
                'section'   => 'basic',
                'priority'  => 14,
                'help_text' => __( 'Alignment of the section title and description', 'wp-user-frontend' ),
            ],
        ];

        return $options;
    }

    /**
     * Get the field props
     *
     * @return array
     */
    public function get_field_props() {
        $props = [
            'input_type'       => 'section_break',
            'template'         => $this->get_type(),
            'label'            => $this->get_name(),
            'description'      => __( 'Some description about this section', 'wp-user-frontend' ),
            'id'               => 0,
            'is_new'           => true,
            'show_in_post'     => 'yes',
            'hide_field_label' => 'no',
            'wpuf_cond'        => null,
            'divider'          => 'regular',
        ];

        return $props;
    }
}
