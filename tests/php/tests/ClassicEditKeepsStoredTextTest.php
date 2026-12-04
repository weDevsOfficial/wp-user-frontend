<?php
/**
 * A classic edit keeps what is stored: textarea content is not texturized by a
 * block theme's page-level wptexturize(), and multiselect values that match no
 * option stay selected.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Legacy\Frontend\Fields\Form_Field_MultiDropdown;
use WeDevs\Wpuf\Legacy\Frontend\Frontend_Render_Form;

class ClassicEditKeepsStoredTextTest extends WP_UnitTestCase {

    public function tear_down() {
        remove_filter( 'no_texturize_tags', [ Frontend_Render_Form::class, 'no_texturize_textarea' ] );
        parent::tear_down();
    }

    public function test_textarea_content_is_not_texturized_after_a_classic_form_renders() {
        $page = '<p>"x"</p><textarea>He said &quot;hi&quot; -- "ok"</textarea>';

        $this->assertStringNotContainsString( '<textarea>He said &quot;hi&quot; -- "ok"</textarea>', wptexturize( $page ) );

        ob_start();
        ( new Frontend_Render_Form() )->render_form( 0 );
        ob_end_clean();

        $out = wptexturize( $page );
        $this->assertStringContainsString( '<textarea>He said &quot;hi&quot; -- "ok"</textarea>', $out );
        $this->assertStringContainsString( '&#8220;x&#8221;', $out );
    }

    public function test_multiselect_keeps_stored_values_that_match_no_option() {
        $post = self::factory()->post->create();
        update_post_meta( $post, 'zz_multi', 'opt-1 | ac' );

        $field = [
            'id'       => 1,
            'name'     => 'zz_multi',
            'label'    => 'Multi',
            'required' => 'no',
            'is_meta'  => 'yes',
            'first'    => '- Select -',
            'options'  => [ 'opt-1' => 'One', 'a<b>c' => 'a<b>c' ],
            'help'     => '',
            'css'      => '',
            'template' => 'multiple_select',
        ];

        ob_start();
        ( new Form_Field_MultiDropdown() )->render( $field, 0, 'post', $post );
        $html = ob_get_clean();

        $this->assertMatchesRegularExpression( '/<option value="opt-1"\s*selected=[^>]*>One</', $html );
        $this->assertStringContainsString( '<option value="ac" selected="selected">ac</option>', $html );
        $this->assertStringNotContainsString( '<option value="-1" selected', $html );
        $this->assertSame( 4, substr_count( $html, '<option' ) );
    }
}
