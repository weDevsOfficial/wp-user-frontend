<?php

namespace WeDevs\Wpuf\Fields;

trait Form_Field_Post_Trait {

    /**
     * Prints HTML5 required attribute
     *
     * @param array $attr
     *
     * @return string
     */
    public function required_html5( $attr ) {
        // Prints nothing: the form's own script checks required fields, not the browser.
    }

    /**
     * Print required class name
     *
     * @param array $attr
     *
     * @return string
     */
    public function required_class( $attr ) {
        if ( wpuf_is_checkbox_or_toggle_on( $attr['required'] ) ) {
            echo ' required';
        }
    }

    /**
     * Prints required field asterisk
     *
     * @param array $attr
     *
     * @return string
     */
    public function required_mark( $attr ) {
        if ( isset( $attr['required'] ) && wpuf_is_checkbox_or_toggle_on( $attr['required'] ) ) {
            return ' <span class="required">*</span>';
        }
    }
}
