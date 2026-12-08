<?php
/**
 * Classic Pro fields: the password field is not required on a profile edit
 * (an empty password keeps the current one) and stays required on
 * registration; the signature field puts the stored signature back into the
 * field on a post edit, so a re-save without redrawing keeps it.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\Field_Password;
use WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\Field_Signature;

class ProClassicFieldsTest extends WP_UnitTestCase {

    private function render_password( $user_id ) {
        if ( ! class_exists( Field_Password::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $field = array_merge( ( new Field_Password() )->get_field_props(), [ 'name' => 'password', 'required' => 'yes', 'id' => 4 ] );

        ob_start();
        ( new Field_Password() )->render( $field, 0, 'user', $user_id );

        return ob_get_clean();
    }

    public function test_required_only_when_registering() {
        $this->assertStringContainsString( 'data-required="yes"', $this->render_password( 0 ) );

        $html = $this->render_password( self::factory()->user->create() );
        $this->assertStringContainsString( 'data-required="no"', $html );
        $this->assertStringNotContainsString( 'data-required="yes"', $html );
    }

    private function render_signature( $post_id ) {
        if ( ! class_exists( Field_Signature::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $field = [
            'id'       => 7,
            'name'     => 'zz_sign',
            'label'    => 'Sign',
            'required' => 'no',
            'template' => 'signature_field',
        ];

        ob_start();
        ( new Field_Signature() )->render( $field, 0, 'post', $post_id );

        return ob_get_clean();
    }

    public function test_stored_signature_is_put_back_on_edit() {
        $post = self::factory()->post->create();
        $svg  = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M1 1"/></svg>';

        update_post_meta( $post, 'zz_sign', $svg );

        $this->assertStringContainsString( 'value="' . esc_attr( $svg ) . '"', $this->render_signature( $post ) );

        update_post_meta( $post, 'zz_sign', 'not a signature' );
        $this->assertStringContainsString( 'class="signature-data"' . "\n" . '                    value="">', $this->render_signature( $post ) );
    }
}
