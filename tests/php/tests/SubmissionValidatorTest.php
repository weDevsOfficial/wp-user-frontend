<?php
/**
 * Server-side checks of a form submission: required fields, e-mail, URL,
 * number range; conditional and passive fields are not checked.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Forms\Submission_Validator;

class SubmissionValidatorTest extends WP_UnitTestCase {

    private function field( $name, $template, array $extra = [] ) {
        return array_merge(
            [
                'name'       => $name,
                'template'   => $template,
                'input_type' => 'text',
                'label'      => ucfirst( str_replace( '_', ' ', $name ) ),
                'required'   => 'yes',
                'wpuf_cond'  => [ 'condition_status' => 'no' ],
            ],
            $extra
        );
    }

    public function test_required_text_rejects_missing_blank_and_spaces_but_accepts_zero() {
        $validator = new Submission_Validator();
        $fields    = [ $this->field( 'post_title', 'post_title' ) ];

        $this->assertSame( 'Post title is required.', $validator->validate( $fields, [] ) );
        $this->assertSame( 'Post title is required.', $validator->validate( $fields, [ 'post_title' => '   ' ] ) );
        $this->assertSame( '', $validator->validate( $fields, [ 'post_title' => '0' ] ) );
        $this->assertSame( '', $validator->validate( $fields, [ 'post_title' => 'Hello' ] ) );
    }

    public function test_select_placeholder_and_empty_arrays_are_empty() {
        $validator = new Submission_Validator();

        $this->assertSame( 'Category is required.', $validator->validate( [ $this->field( 'category', 'taxonomy', [ 'input_type' => 'taxonomy' ] ) ], [ 'category' => '-1' ] ) );
        $this->assertSame( 'Colors is required.', $validator->validate( [ $this->field( 'colors', 'checkbox_field', [ 'input_type' => 'checkbox' ] ) ], [ 'colors' => [ '', '' ] ] ) );
        $this->assertSame( '', $validator->validate( [ $this->field( 'colors', 'checkbox_field', [ 'input_type' => 'checkbox' ] ) ], [ 'colors' => [ 'red' ] ] ) );
    }

    public function test_optional_fields_pass_empty_but_formats_are_checked_when_filled() {
        $validator = new Submission_Validator();
        $email     = $this->field( 'contact', 'email_address', [ 'input_type' => 'email', 'required' => 'no' ] );
        $url       = $this->field( 'site', 'website_url', [ 'input_type' => 'url', 'required' => 'no' ] );

        $this->assertSame( '', $validator->validate( [ $email, $url ], [] ) );
        $this->assertSame( 'Enter a valid email address in Contact.', $validator->validate( [ $email ], [ 'contact' => 'not-an-email' ] ) );
        $this->assertSame( 'Enter a web address starting with http:// or https:// in Site.', $validator->validate( [ $url ], [ 'site' => 'not a url' ] ) );
        $this->assertSame( '', $validator->validate( [ $email, $url ], [ 'contact' => 'a@example.com', 'site' => 'https://example.com' ] ) );
    }

    /**
     * Register a field type the way Pro does (Pro is not loaded in these tests).
     */
    private function with_field_type( $type, callable $run, $object = null ) {
        $manager  = wpuf()->fields;
        $manager->get_fields();
        $property = new ReflectionProperty( $manager, 'fields' );
        $property->setAccessible( true );
        $saved = $property->getValue( $manager );

        $property->setValue( $manager, array_merge( $saved, [ $type => $object ? $object : new stdClass() ] ) );

        try {
            $run();
        } finally {
            $property->setValue( $manager, $saved );
        }
    }

    public function test_unregistered_field_types_are_not_required() {
        $validator = new Submission_Validator();
        $logo      = $this->field( 'logo', 'file_upload', [ 'input_type' => 'file_upload', 'required' => 'yes' ] );

        // With Pro loaded the type is registered, so the "Pro off" half only runs on free.
        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->assertSame( '', $validator->validate( [ $logo ], [] ), 'a Pro field while Pro is off is not on the form, so it can not be required' );
        }

        $this->with_field_type(
            'file_upload',
            function () use ( $validator, $logo ) {
                $this->assertNotSame( '', $validator->validate( [ $logo ], [] ), 'registered (Pro on): required again' );
            }
        );
    }

    public function test_required_signature_needs_an_svg() {
        $this->with_field_type( 'signature_field', [ $this, 'signature_checks' ] );
    }

    public function signature_checks() {
        $validator = new Submission_Validator();
        $signature = $this->field( 'sign', 'signature_field', [ 'input_type' => 'signature_field' ] );

        $this->assertSame( 'Sign is required.', $validator->validate( [ $signature ], [] ) );
        $this->assertSame( 'Sign is required.', $validator->validate( [ $signature ], [ 'sign' => '' ] ) );
        $this->assertSame( 'Sign is required.', $validator->validate( [ $signature ], [ 'sign' => 'not a drawing' ] ) );
        $this->assertSame( '', $validator->validate( [ $signature ], [ 'sign' => '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>' ] ) );

        $optional = $this->field( 'sign', 'signature_field', [ 'input_type' => 'signature_field', 'required' => 'no' ] );
        $this->assertSame( '', $validator->validate( [ $optional ], [] ), 'optional signature may stay empty' );

        $conditional = $this->field( 'sign', 'signature_field', [ 'input_type' => 'signature_field', 'wpuf_cond' => [ 'condition_status' => 'yes' ] ] );
        $this->assertSame( '', $validator->validate( [ $conditional ], [] ), 'conditional logic may hide it' );
    }

    public function test_number_range() {
        $this->with_field_type( 'numeric_text_field', [ $this, 'number_range_checks' ] );
    }

    public function number_range_checks() {
        $validator = new Submission_Validator();
        $number    = $this->field( 'age', 'numeric_text_field', [ 'input_type' => 'numeric_text', 'min_value_field' => '18', 'max_value_field' => '0' ] );

        $this->assertSame( 'Enter a number in Age.', $validator->validate( [ $number ], [ 'age' => 'abc' ] ) );
        $this->assertSame( 'Age must be at least 18.', $validator->validate( [ $number ], [ 'age' => '12' ] ) );
        $this->assertSame( '', $validator->validate( [ $number ], [ 'age' => '99' ] ), 'max 0 means no maximum' );
    }

    public function test_uploads_conditional_passive_and_column_children() {
        $validator = new Submission_Validator();
        $image     = $this->field( 'photo', 'image_upload', [ 'input_type' => 'image_upload' ] );

        $this->assertSame( 'Photo is required.', $validator->validate( [ $image ], [ 'wpuf_files' => [ 'photo' => [] ] ] ) );
        $this->assertSame( '', $validator->validate( [ $image ], [ 'wpuf_files' => [ 'photo' => [ '12' ] ] ] ) );

        $conditional = $this->field( 'reason', 'text_field', [ 'wpuf_cond' => [ 'condition_status' => 'yes' ] ] );
        $this->assertSame( '', $validator->validate( [ $conditional, $this->field( 'note', 'custom_html' ) ], [] ) );

        $column = [
            'name'         => 'col',
            'template'     => 'column_field',
            'inner_fields' => [ 'column-1' => [ $this->field( 'inner_text', 'text_field' ) ], 'column-2' => [] ],
        ];
        $this->assertSame( 'Inner text is required.', $validator->validate( [ $column ], [] ) );
    }

    public function test_fields_inside_a_conditional_column_are_not_required() {
        $validator = new Submission_Validator();
        $column    = [
            'name'         => 'video_col',
            'template'     => 'column_field',
            'wpuf_cond'    => [ 'condition_status' => 'yes' ],
            'inner_fields' => [ 'column-1' => [ $this->field( 'video_url', 'text_field' ) ], 'column-2' => [] ],
        ];

        $this->assertSame( '', $validator->validate( [ $column ], [] ), 'the column was hidden by its own condition' );
    }

    /**
     * Fields that a column's or a step's condition may hide can be left out, but what they post is checked.
     */
    public function test_choices_inside_a_conditional_column_or_step_must_be_options() {
        $validator = new Submission_Validator();
        $yes       = [ 'condition_status' => 'yes' ];
        $choice    = $this->field( 'plan', 'pricing_multiselect', [ 'input_type' => 'pricing_multiselect', 'options' => [ 'gold' => 'Gold', 'silver' => 'Silver' ], 'prices' => [ 'gold' => '20', 'silver' => '5' ] ] );
        $column    = $this->field( 'col', 'column_field', [ 'inner_fields' => [ 'column-1' => [ $choice ], 'column-2' => [] ] ] );
        $step      = [ 'template' => 'step_start', 'name' => 'step', 'wpuf_cond' => $yes ];

        $this->with_field_type(
            'pricing_multiselect',
            function () use ( $validator, $yes, $choice, $column, $step ) {
                foreach ( [
                    'column'         => [ array_merge( $column, [ 'wpuf_cond' => $yes ] ) ],
                    'step'           => [ $step, $choice ],
                    'column in step' => [ $step, $column ],
                ] as $place => $fields ) {
                    foreach ( [ [], [ 'plan' => [ 'gold', 'silver' ] ], [ 'plan' => [ 'gold ' ] ], [ 'plan' => [ '' ] ] ] as $posted ) {
                        $this->assertSame( '', $validator->validate( $fields, $posted ), $place );
                    }

                    foreach ( [ 'gold | silver', '-1', 'bronze', "gold\xC2\xA0", 'gold<b></b>' ] as $pick ) {
                        $this->assertSame( 'Choose one of the options in Plan.', $validator->validate( $fields, [ 'plan' => [ $pick ] ] ), $place . ' ' . $pick );
                    }
                }

                // The next step without a condition is checked in full again.
                $this->assertSame( 'Plan is required.', $validator->validate( [ $step, array_merge( $step, [ 'wpuf_cond' => [ 'condition_status' => 'no' ] ] ), $choice ], [] ) );
            }
        );
    }

    public function test_required_content_with_only_media_is_filled() {
        $validator = new Submission_Validator();
        $content   = [ $this->field( 'post_content', 'post_content', [ 'input_type' => 'textarea' ] ) ];

        $this->assertSame( '', $validator->validate( $content, [ 'post_content' => '<p><img src="https://example.com/a.jpg" alt="" /></p>' ] ) );
        $this->assertSame( '', $validator->validate( $content, [ 'post_content' => '<figure><iframe src="https://example.com/v"></iframe></figure>' ] ) );
        $this->assertSame( '', $validator->validate( $content, [ 'post_content' => '[gallery ids="1,2"]' ] ) );
        $this->assertSame( 'Post content is required.', $validator->validate( $content, [ 'post_content' => '<p> </p>' ] ) );
    }

    public function test_fields_hidden_by_visibility_are_not_required() {
        $validator = new Submission_Validator();
        $members   = $this->field( 'members_note', 'text_field', [ 'css' => '', 'wpuf_visibility' => [ 'selected' => 'logged_in', 'choices' => [] ] ] );

        wp_set_current_user( 0 );
        $this->assertSame( '', $validator->validate( [ $members ], [] ), 'a visitor never saw the logged-in-only field' );

        wp_set_current_user( self::factory()->user->create() );
        $this->assertSame( 'Members note is required.', $validator->validate( [ $members ], [] ) );
    }

    public function test_render_fields_filter_shapes_the_checked_list() {
        $validator = new Submission_Validator();
        $drop      = function ( $fields ) {
            return array_values( array_filter( $fields, function ( $field ) { return 'extra' !== $field['name']; } ) );
        };

        add_filter( 'wpuf_render_fields', $drop );
        $error = $validator->validate( [ $this->field( 'extra', 'text_field' ) ], [], 123 );
        remove_filter( 'wpuf_render_fields', $drop );

        $this->assertSame( '', $error, 'a field the filter removed from the form is not required' );
    }
    public function test_upload_count_is_capped_by_the_field_setting() {
        $validator = new Submission_Validator();
        $images    = [ $this->field( 'photos', 'image_upload', [ 'input_type' => 'image_upload', 'count' => '2' ] ) ];

        $this->assertSame( 'You can upload at most 2 files.', $validator->validate( $images, [ 'wpuf_files' => [ 'photos' => [ 1, 2, 3 ] ] ] ) );
        $this->assertSame( '', $validator->validate( $images, [ 'wpuf_files' => [ 'photos' => [ 1, 2 ] ] ] ) );
        $this->assertSame( 'Photos is required.', $validator->validate( $images, [ 'wpuf_files' => [ 'photos' => [ 0, 'x' ] ] ] ) );
    }
    public function test_minus_one_is_a_placeholder_only_in_selects() {
        $this->with_field_type( 'numeric_text_field', [ $this, 'minus_one_checks' ] );
    }

    public function minus_one_checks() {
        $validator = new Submission_Validator();
        $number    = $this->field( 'temperature', 'numeric_text_field', [ 'input_type' => 'numeric_text' ] );
        $floor     = $this->field( 'floor', 'numeric_text_field', [ 'input_type' => 'numeric_text', 'min_value_field' => '0' ] );

        $this->assertSame( '', $validator->validate( [ $number ], [ 'temperature' => '-1' ] ) );
        $this->assertSame( 'Floor must be at least 0.', $validator->validate( [ $floor ], [ 'floor' => '-1' ] ) );
        $this->assertSame( '', $validator->validate( [ $this->field( 'note', 'text_field' ) ], [ 'note' => '-1' ] ) );
        $this->assertSame( 'Size is required.', $validator->validate( [ $this->field( 'size', 'dropdown_field', [ 'input_type' => 'select' ] ) ], [ 'size' => '-1' ] ) );
    }
    public function test_a_list_posted_to_a_one_value_field_is_refused() {
        $validator = new Submission_Validator();

        $this->assertSame( 'Post title is not valid.', $validator->validate( [ $this->field( 'post_title', 'post_title' ) ], [ 'post_title' => [ 'Hello' ] ] ) );
        $this->assertSame( 'Contact is not valid.', $validator->validate( [ $this->field( 'contact', 'email_address', [ 'input_type' => 'email' ] ) ], [ 'contact' => [ 'x@' ] ] ) );
        $this->assertSame( '', $validator->validate( [ $this->field( 'colors', 'checkbox_field', [ 'input_type' => 'checkbox' ] ) ], [ 'colors' => [ 'red', 'blue' ] ] ) );
    }
    public function test_content_limits_count_as_the_form_counts() {
        $validator = new Submission_Validator();
        $title     = $this->field( 'post_title', 'post_title', [ 'content_restriction' => '5', 'restriction_to' => 'max', 'restriction_type' => 'character' ] );
        $body      = $this->field( 'post_content', 'post_content', [ 'content_restriction' => '3', 'restriction_to' => 'min', 'restriction_type' => 'word' ] );
        $column    = $this->field( 'cols', 'column_field', [ 'inner_fields' => [ 'column-1' => [ $this->field( 'note', 'text_field', [ 'content_restriction' => '2', 'restriction_to' => 'max', 'restriction_type' => 'word' ] ) ] ] ] );

        $this->assertSame( '', $validator->validate( [ $title ], [ 'post_title' => 'ছবিটা' ] ), 'five letters, fifteen bytes' );
        $this->assertSame( 'Maximum 5 character is allowed for Post title', $validator->validate( [ $title ], [ 'post_title' => 'ছবিটাই' ] ) );
        $this->assertSame( 'Minimum 3 word is required for Post content', $validator->validate( [ $body ], [ 'post_content' => '<p>two words</p>' ] ) );
        $this->assertSame( '', $validator->validate( [ $body ], [ 'post_content' => '<p>আমার সোনার বাংলা</p>' ] ), 'non-Latin words count' );
        $this->assertSame( 'Maximum 2 word is allowed for Note', $validator->validate( [ $column ], [ 'note' => 'one two three' ] ), 'fields inside columns are checked' );
    }

    public function test_url_needs_http_or_https() {
        $validator = new Submission_Validator();
        $url       = $this->field( 'site', 'website_url', [ 'input_type' => 'url' ] );
        $message   = 'Enter a web address starting with http:// or https:// in Site.';

        $this->assertSame( $message, $validator->validate( [ $url ], [ 'site' => 'notaurl' ] ), 'was stored as http://notaurl' );
        $this->assertSame( $message, $validator->validate( [ $url ], [ 'site' => 'ftp://example.com' ] ) );
        $this->assertSame( '', $validator->validate( [ $url ], [ 'site' => 'https://example.com/a?b=1' ] ) );
        $this->assertSame( '', $validator->validate( [ $url ], [ 'site' => 'HTTP://example.com' ] ) );
    }

    public function test_choices_must_be_options_except_values_already_stored() {
        $validator = new Submission_Validator();
        $options   = [ 'red' => 'Red', 'blue' => 'Blue' ];
        $message   = 'Choose one of the options in Colour.';

        foreach ( [ 'dropdown_field', 'radio_field' ] as $template ) {
            $field = $this->field( 'colour', $template, [ 'options' => $options ] );

            $this->assertSame( '', $validator->validate( [ $field ], [ 'colour' => 'red' ] ), $template );
            $this->assertSame( $message, $validator->validate( [ $field ], [ 'colour' => 'green' ] ), $template );
        }

        foreach ( [ 'checkbox_field', 'multiple_select' ] as $template ) {
            $field = $this->field( 'colour', $template, [ 'options' => $options ] );

            $this->assertSame( '', $validator->validate( [ $field ], [ 'colour' => [ 'red', 'blue' ] ] ), $template );
            $this->assertSame( $message, $validator->validate( [ $field ], [ 'colour' => [ 'red', 'pink' ] ] ), $template );
            $this->assertSame( $message, $validator->validate( [ $field ], [ 'colour' => [ [ 'red' ] ] ] ), $template );
        }

        // An option removed after the post was saved: the stored value still saves on edit.
        $post_id = self::factory()->post->create();
        add_post_meta( $post_id, 'colour', 'red| teal' );
        $checkbox = $this->field( 'colour', 'checkbox_field', [ 'options' => $options ] );

        $this->assertSame( '', $validator->validate( [ $checkbox ], [ 'colour' => [ 'red', 'teal' ] ], 0, [ 'post_id' => $post_id ] ) );
        $this->assertSame( $message, $validator->validate( [ $checkbox ], [ 'colour' => [ 'red', 'teal' ] ] ), 'a new post does not get it' );

        $user_id = self::factory()->user->create();
        update_user_meta( $user_id, 'colour', 'olive' );
        $dropdown = $this->field( 'colour', 'dropdown_field', [ 'options' => $options ] );

        $this->assertSame( '', $validator->validate( [ $dropdown ], [ 'colour' => 'olive' ], 0, [ 'user_id' => $user_id ] ) );
    }

    public function test_read_only_fields_are_not_checked_and_not_saved() {
        $validator = new Submission_Validator();
        $read_only = $this->field( 'code', 'text_field', [ 'read_only' => true, 'is_meta' => 'yes' ] );

        $this->assertSame( '', $validator->validate( [ $read_only ], [] ), 'posts nothing: its input is disabled' );
        $this->assertTrue( Submission_Validator::is_read_only( [ 'read_only' => [ 'yes' ] ] ) );
        $this->assertFalse( Submission_Validator::is_read_only( [ 'read_only' => 'no' ] ) );

        $splitter = new class() {
            use \WeDevs\Wpuf\Traits\FieldableTrait;

            public $form_fields = [];
        };
        $editable = $this->field( 'city', 'text_field', [ 'is_meta' => 'yes' ] );

        $this->assertSame( [ 'city' ], wp_list_pluck( $splitter->get_input_fields( [ $read_only, $editable ] )[2], 'name' ) );

        // On edit the post title shown read-only keeps the stored title.
        $post_id                = self::factory()->post->create( [ 'post_title' => 'Stored title' ] );
        $splitter->form_fields  = [ $this->field( 'post_title', 'post_title', [ 'read_only' => 'yes' ] ) ];
        $postarr                = $splitter->without_read_only_columns( [ 'ID' => $post_id, 'post_title' => '' ] );

        $this->assertSame( 'Stored title', $postarr['post_title'] );
        $this->assertSame( [ 'post_title' => '' ], $splitter->without_read_only_columns( [ 'post_title' => '' ] ), 'a new post is left alone' );
    }

    /**
     * A taxonomy field takes only the terms it offers: a term the admin
     * excluded is refused, alone or in a list; "- Select -" (-1) is no term.
     */
    public function test_a_taxonomy_field_takes_only_the_terms_it_offers() {
        $shown     = self::factory()->category->create( [ 'name' => 'Shown' ] );
        $hidden    = self::factory()->category->create( [ 'name' => 'Hidden' ] );
        $field     = $this->field( 'category', 'taxonomy', [ 'input_type' => 'taxonomy', 'type' => 'select', 'required' => 'no', 'exclude_type' => 'exclude', 'exclude' => [ $hidden ] ] );
        $validator = new Submission_Validator();

        $this->assertSame( '', $validator->validate( [ $field ], [ 'category' => (string) $shown ] ) );
        $this->assertNotSame( '', $validator->validate( [ $field ], [ 'category' => (string) $hidden ] ) );
        $this->assertNotSame( '', $validator->validate( [ $field ], [ 'category' => [ (string) $shown, (string) $hidden ] ] ) );
        $this->assertSame( '', $validator->validate( [ $field ], [ 'category' => '-1' ] ), 'none chosen' );
    }

    /**
     * A required checkbox taxonomy with nothing ticked (the form posts a
     * hidden 0) is refused; a ticked term passes.
     */
    public function test_a_required_checkbox_taxonomy_with_nothing_ticked_is_refused() {
        $field     = $this->field( 'category', 'taxonomy', [ 'input_type' => 'taxonomy', 'type' => 'checkbox', 'exclude_type' => 'exclude', 'exclude' => [] ] );
        $validator = new Submission_Validator();

        $this->assertSame( 'Category is required.', $validator->validate( [ $field ], [ 'category' => '0' ] ) );
        $this->assertSame( '', $validator->validate( [ $field ], [ 'category' => [ (string) self::factory()->category->create() ] ] ) );
    }

    /**
     * A malformed request is refused before anything is written: a single upload value or a
     * too long website failed the save after the post or account existed.
     */
    public function test_request_shape_is_checked_before_anything_is_written() {
        $validator = new Submission_Validator();
        $title     = $this->field( 'post_title', 'post_title', [ 'required' => 'no' ] );

        $this->assertNotSame( '', $validator->validate( [ $title ], [ 'wpuf_files' => '1' ] ) );
        $this->assertNotSame( '', $validator->validate( [ $title ], [ 'wpuf_files' => [ 'photo' => '1' ] ] ) );
        $this->assertNotSame( '', $validator->validate( [ $title ], [ 'wpuf_files' => [ 'photo' => [ [ '1' ] ] ] ] ) );
        $this->assertSame( '', $validator->validate( [ $title ], [ 'wpuf_files' => [ 'photo' => [ '12' ] ] ] ) );

        $this->assertNotSame( '', $validator->validate( [ $title ], [ 'user_url' => 'https://example.com/' . str_repeat( 'a', 100 ) ] ) );
        $this->assertSame( '', $validator->validate( [ $title ], [ 'user_url' => 'https://example.com/' ] ) );
    }

    /**
     * A conditional field may be left out, but what it posts must still be one of its options and one value.
     */
    public function test_a_conditional_field_still_checks_its_options_and_shape() {
        $validator = new Submission_Validator();
        $color     = $this->field( 'color', 'radio_field', [ 'input_type' => 'radio', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ], 'wpuf_cond' => [ 'condition_status' => 'yes' ] ] );

        $this->assertSame( '', $validator->validate( [ $color ], [] ), 'left out: fine' );
        $this->assertSame( '', $validator->validate( [ $color ], [ 'color' => 'red' ] ) );
        $this->assertNotSame( '', $validator->validate( [ $color ], [ 'color' => 'green' ] ), 'not an option' );
        $this->assertNotSame( '', $validator->validate( [ $color ], [ 'color' => [ 'red', 'blue' ] ] ), 'a radio posts one value' );
    }

    /**
     * A pricing choice the form does not offer has no price: it is refused, not taken for free.
     */
    public function test_a_pricing_choice_the_form_does_not_offer_is_refused() {
        $validator = new Submission_Validator();

        foreach ( [ 'pricing_radio', 'pricing_dropdown', 'pricing_checkbox', 'pricing_multiselect' ] as $template ) {
            $field = $this->field( 'plan', $template, [ 'input_type' => $template, 'options' => [ 'gold' => 'Gold' ], 'prices' => [ 'gold' => '10' ] ] );

            $this->with_field_type(
                $template,
                function () use ( $validator, $field, $template ) {
                    $this->assertSame( '', $validator->validate( [ $field ], [ 'plan' => 'gold' ] ), $template );
                    $this->assertNotSame( '', $validator->validate( [ $field ], [ 'plan' => 'none' ] ), $template );
                }
            );
        }
    }

    /**
     * The empty choice (-1) belongs to selects, one-value price fields take no list, and what
     * Save Draft stored unchecked is no option when the draft is submitted.
     */
    public function test_a_pricing_field_takes_only_a_choice_that_has_a_price() {
        $validator = new Submission_Validator();
        $draft     = self::factory()->post->create( [ 'post_status' => 'draft' ] );
        $live      = self::factory()->post->create();

        foreach ( [ $draft, $live ] as $post_id ) {
            update_post_meta( $post_id, 'plan', '-1 | old' );
        }

        foreach ( [ 'pricing_radio' => false, 'pricing_dropdown' => false, 'pricing_checkbox' => true, 'pricing_multiselect' => true ] as $template => $list ) {
            foreach ( [ 'no', 'yes' ] as $condition ) {
                $field = $this->field( 'plan', $template, [ 'input_type' => $template, 'options' => [ 'gold' => 'Gold' ], 'prices' => [ 'gold' => '10' ], 'wpuf_cond' => [ 'condition_status' => $condition ] ] );

                $this->with_field_type(
                    $template,
                    function () use ( $validator, $field, $template, $list, $draft, $live ) {
                        $this->assertSame( $list, '' === $validator->validate( [ $field ], [ 'plan' => [ 'gold' ] ] ), $template . ' as a list' );
                        $this->assertSame( '', $validator->validate( [ $field ], [ 'plan' => 'gold' ], 0, [ 'post_id' => $draft ] ), $template . ' draft' );
                        $this->assertNotSame( '', $validator->validate( [ $field ], [ 'plan' => 'old' ], 0, [ 'post_id' => $draft ] ), $template . ' old value in a draft' );
                        $this->assertSame( '', $validator->validate( [ $field ], [ 'plan' => 'old' ], 0, [ 'post_id' => $live ] ), $template . ' old value in a live post' );

                        if ( 'pricing_dropdown' !== $template ) {
                            $this->assertNotSame( '', $validator->validate( [ $field ], [ 'plan' => '-1' ] ), $template . ' -1' );
                            $this->assertNotSame( '', $validator->validate( [ $field ], [ 'plan' => '-1' ], 0, [ 'post_id' => $draft ] ), $template . ' -1 in a draft' );
                        }
                    }
                );
            }
        }

        // "- Select -" left in an optional dropdown stays fine.
        $this->assertSame( '', $validator->validate( [ $this->field( 'color', 'dropdown_field', [ 'required' => 'no', 'options' => [ 'red' => 'Red' ] ] ) ], [ 'color' => '-1' ] ) );
    }

    /** Values 4.x stored or accepted stay accepted (QA on wpuf-pro#1732). */
    public function test_an_option_stored_with_an_outer_space_can_be_chosen() {
        $validator = new Submission_Validator();

        foreach ( [ 'dropdown_field' => 'Red ', 'radio_field' => 'Red ', 'checkbox_field' => [ 'Red ', 'Blue' ] ] as $template => $pick ) {
            $field = $this->field( 'color', $template, [ 'options' => [ 'Red ' => 'Red', 'Blue' => 'Blue' ] ] );

            $this->assertSame( '', $validator->validate( [ $field ], [ 'color' => $pick ] ), $template );
            $this->assertNotSame( '', $validator->validate( [ $field ], [ 'color' => 'Green' ] ), $template );
        }
    }

    public function test_an_address_with_letters_of_other_languages_is_accepted() {
        $validator = new Submission_Validator();
        $url       = $this->field( 'site', 'website_url', [ 'input_type' => 'url' ] );

        foreach ( [ 'https://example.com/বাংলা', 'https://example.com/a?q=ü&b=ß#größe', 'https://example.com/%E0%A6%AC' ] as $address ) {
            $this->assertSame( '', $validator->validate( [ $url ], [ 'site' => $address ] ), $address );
        }

        $this->assertNotSame( '', $validator->validate( [ $url ], [ 'site' => 'https://বাংলা' ] ), 'no domain, as in the browser' );
        $this->assertNotSame( '', $validator->validate( [ $url ], [ 'site' => 'javascript:বাংলা' ] ) );
    }

    public function test_words_are_separated_by_any_white_space() {
        $validator = new Submission_Validator();
        $note      = $this->field( 'note', 'textarea_field', [ 'content_restriction' => '3', 'restriction_to' => 'max', 'restriction_type' => 'word' ] );

        $this->assertSame( '', $validator->validate( [ $note ], [ 'note' => " one  two\nthree " ] ) );
        $this->assertNotSame( '', $validator->validate( [ $note ], [ 'note' => "one\ntwo\nthree\nfour" ] ) );
        $this->assertNotSame( '', $validator->validate( [ $note ], [ 'note' => "一\u{3000}二\u{00A0}三\u{3000}四" ] ), 'other white space, as the browser counts it' );
    }

    /** Pro's fields are required on the server too. */
    public function test_required_pro_fields_cannot_be_left_out() {
        $validator = new Submission_Validator();
        $values    = [
            'phone_field'        => '+8801700000000',
            'ratings'            => '3',
            'country_list_field' => 'BD',
            'google_map'         => '23.8 || 90.4',
            'repeat_field'       => [ [ 'item' => 'Table' ] ],
        ];
        update_option( 'wpuf_general', [ 'gmap_api_key' => 'key' ] );

        foreach ( $values as $template => $value ) {
            $this->with_field_type(
                $template,
                function () use ( $validator, $template, $value ) {
                    $field = $this->field( 'extra', $template );

                    $this->assertSame( 'Extra is required.', $validator->validate( [ $field ], [] ), $template );
                    $this->assertSame( '', $validator->validate( [ $field ], [ 'extra' => $value ] ), $template );
                    $this->assertSame( '', $validator->validate( [ $this->field( 'extra', $template, [ 'required' => 'no' ] ) ], [] ), $template );
                }
            );
        }
    }

    /** A required field inside a Repeat Field, in every entry; the classic form refuses it in the browser. */
    public function test_required_fields_inside_a_repeat_field() {
        $validator = new Submission_Validator();
        $this->with_field_type(
            'repeat_field',
            function () use ( $validator ) {
                $inner = [ $this->field( 'who', 'text_field' ), $this->field( 'pick', 'dropdown_field' ), $this->field( 'note', 'text_field', [ 'required' => 'no' ] ) ];
                $rows  = $this->field( 'rows', 'repeat_field', [ 'required' => 'no', 'inner_fields' => $inner ] );
                $check = function ( $posted, $field ) use ( $validator ) {
                    return $validator->validate( [ $field ], $posted );
                };

                foreach ( [
                    'nothing sent'  => [ [], 'Who is required.' ],
                    'no entries'    => [ [ 'rows' => [] ], 'Who is required.' ],
                    'made up'       => [ [ 'rows' => 'text' ], 'Who is required.' ],
                    'no first one'  => [ [ 'rows' => [ 5 => [ 'who' => 'A', 'pick' => 'x' ] ] ], 'Who is required.' ],
                    'a list'        => [ [ 'rows' => [ [ 'who' => [ 'A' ], 'pick' => 'x' ] ] ], 'Who is required.' ],
                    'not an entry'  => [ [ 'rows' => [ 'text' ] ], 'Who is required.' ],
                    'second empty'  => [ [ 'rows' => [ [ 'who' => 'A', 'pick' => 'x' ], [ 'who' => ' ', 'pick' => 'x' ] ] ], 'Who is required.' ],
                    'none selected' => [ [ 'rows' => [ [ 'who' => 'A', 'pick' => '-1' ] ] ], 'Pick is required.' ],
                    'filled'        => [ [ 'rows' => [ [ 'who' => 'A', 'pick' => 'x' ], [ 'who' => '0', 'pick' => 'x', 'note' => '' ] ] ], '' ],
                    // An option removed later must not block an old entry: only the empty ones are refused here.
                    'old option'    => [ [ 'rows' => [ [ 'who' => 'A', 'pick' => 'gone' ] ] ], '' ],
                ] as $case => list( $posted, $message ) ) {
                    $this->assertSame( $message, $check( $posted, $rows ), $case );
                }

                $many = $this->field( 'many', 'checkbox_field' );
                $this->assertSame( '', $check( [ 'rows' => [ [ 'many' => [ 'x' ] ] ] ], [ 'inner_fields' => [ $many ] ] + $rows ), 'a list where one belongs' );

                $yes = [ 'wpuf_cond' => [ 'condition_status' => 'yes' ] ];
                $this->assertSame( '', $check( [], $yes + $rows ), 'the whole field may be hidden' );
                $this->assertSame( '', $check( [], [ 'inner_fields' => [ $yes + $inner[0] ] ] + $rows ), 'one of its fields may be hidden' );
                $this->assertSame( '', $check( [], [ 'inner_fields' => [ $this->field( 'pic', 'image_upload' ) ] ] + $rows ), 'an entry stores no upload' );
                $this->assertSame( 'Rows is required.', $check( [], [ 'required' => 'yes', 'inner_fields' => [ $inner[2] ] ] + $rows ), 'the Repeat Field itself' );
            }
        );
    }

    /** With Pro off the form leaves the field out, but admin-ajax knows the builder's preview of it. */
    public function test_the_preview_of_a_pro_field_is_not_required() {
        $previews = ( new \WeDevs\Wpuf\Fields\Form_Pro_Upgrade_Fields() )->get_fields();

        foreach ( [ 'repeat_field', 'phone_field', 'pricing_radio', 'numeric_text_field' ] as $template ) {
            $this->with_field_type(
                $template,
                function () use ( $template ) {
                    $this->assertSame( '', ( new Submission_Validator() )->validate( [ $this->field( 'extra', $template ) ], [] ), $template );
                },
                $previews[ $template ]
            );
        }
    }

    /**
     * Through the save code of both designs, for the web address and Pro's embed (both `url`).
     */
    public function test_an_address_is_stored_as_it_was_typed() {
        $addresses = [
            'https://example.com/wiki/%E0%A6%AC?a=1&b=2#c' => 'https://example.com/wiki/%E0%A6%AC?a=1&b=2#c',
            'https://example.com/বাংলা'                    => 'https://example.com/বাংলা',
            ' https://example.com/<b>a</b> '               => 'https://example.com/a',
            'https://example.com/a"b'                      => 'https://example.com/ab',
            'https://example.com/{id}/^`'                  => 'https://example.com/%7Bid%7D/%5E%60',
            'https://example.com/[wpuf-login]'             => 'https://example.com/',
            'https://example.com/[wp"uf-login]'            => 'https://example.com/%5Bwpuf-login%5D',
            'example.com/a b'                              => 'example.com/a b',
            ''                                             => '',
        ];

        foreach ( [ \WeDevs\Wpuf\Frontend\Forms\Submission_Service::class, \WeDevs\Wpuf\Legacy\Frontend\Frontend_Form::class ] as $class ) {
            foreach ( $addresses as $typed => $stored ) {
                $_POST['site'] = wp_slash( $typed );
                $saved         = $class::prepare_meta_fields( [ $this->field( 'site', 'website_url', [ 'input_type' => 'url' ] ) ] );

                $this->assertSame( $stored, $saved[0]['site'], $class . ' ' . $typed );
            }

            $_POST['site'] = [ 'https://example.com' ];
            $this->assertSame( '', $class::prepare_meta_fields( [ $this->field( 'site', 'website_url', [ 'input_type' => 'url' ] ) ] )[0]['site'], 'a list is no address' );
        }

        unset( $_POST['site'] );
    }

    public function test_a_required_map_without_an_api_key_blocks_nobody() {
        update_option( 'wpuf_general', [ 'gmap_api_key' => '' ] );
        $this->with_field_type(
            'google_map',
            function () {
                $this->assertSame( '', ( new Submission_Validator() )->validate( [ $this->field( 'extra', 'google_map' ) ], [] ) );
            }
        );
    }

    public function test_the_required_parts_of_an_address() {
        $validator = new Submission_Validator();
        $part      = [ 'checked' => 'checked', 'required' => 'checked' ];
        $field     = $this->field( 'home', 'address_field', [ 'required' => 'no', 'address' => [ 'street_address' => $part, 'street_address2' => [ 'checked' => 'checked', 'required' => '' ], 'zip' => [ 'checked' => '', 'required' => 'checked' ], 'state' => $part, 'country_select' => $part ] ] );

        $this->with_field_type(
            'address_field',
            function () use ( $validator, $field ) {
                $this->assertSame( 'Home is required.', $validator->validate( [ $field ], [] ) );
                $this->assertSame( 'Home is required.', $validator->validate( [ $field ], [ 'home' => [ 'street_address' => 'Main street 1', 'country_select' => '-1' ] ] ) );
                $this->assertSame( '', $validator->validate( [ $field ], [ 'home' => [ 'street_address' => 'Main street 1', 'country_select' => 'MC' ] ] ), 'hidden parts and a country without states' );
                $this->assertSame( '', $validator->validate( [ array_merge( $field, [ 'wpuf_cond' => [ 'condition_status' => 'yes' ] ] ) ], [] ), 'may be hidden' );
            }
        );
    }
}
