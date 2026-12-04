<?php
/**
 * Pro Math Captcha: a wrong answer on a React form (REST, Ajax_Abort collecting)
 * comes back keyed by the field's name, so the form shows it under the captcha
 * field as the classic form does; outside a collect nothing is sent.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Http\Ajax_Abort;

class MathCaptchaFieldErrorTest extends WP_UnitTestCase {

    const FIELDS = [
        [ 'template' => 'post_title', 'name' => 'post_title' ],
        [ 'template' => 'math_captcha', 'input_type' => 'text', 'name' => 'math_captcha_1' ],
    ];

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Fields\Field_Math_Captcha' ) ) {
            $this->markTestSkipped( 'Math Captcha is WP User Frontend Pro' );
        }
    }

    public function test_react_submission_gets_the_error_keyed_by_the_captcha_field() {
        $error = Ajax_Abort::collect(
            function () {
                \WeDevs\Wpuf\Pro\Fields\Field_Math_Captcha::send_react_field_error( 'Invalid captcha.', self::FIELDS );

                return 'not stopped';
            }
        );

        $this->assertInstanceOf( WP_Error::class, $error );
        $data = $error->get_error_data();
        $this->assertSame( [ 'math_captcha_1' => 'Invalid captcha.' ], $data['errors'] );
        $this->assertSame( 'Invalid captcha.', $data['error'] );
    }

    public function test_classic_submission_is_left_to_the_caller() {
        $this->assertFalse( Ajax_Abort::collecting() );

        // Outside a collect (the classic AJAX path) it returns and the caller sends the plain message.
        \WeDevs\Wpuf\Pro\Fields\Field_Math_Captcha::send_react_field_error( 'Invalid captcha.', self::FIELDS );

        $this->assertFalse( Ajax_Abort::collecting() );
    }

    public function test_a_form_without_a_captcha_field_is_not_stopped() {
        $result = Ajax_Abort::collect(
            function () {
                \WeDevs\Wpuf\Pro\Fields\Field_Math_Captcha::send_react_field_error( 'Invalid captcha.', [ [ 'template' => 'post_title', 'name' => 'post_title' ] ] );

                return 'not stopped';
            }
        );

        $this->assertSame( 'not stopped', $result );
    }
}
