<?php
/**
 * The Account Activated e-mail uses Pro's Settings > E-Mails text whenever Pro
 * is active and the setting is on, with or without the HTML Email Templates
 * module (wpuf-pro#2041). Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Free\Simple_Login;

class ActivationEmailTest extends WP_UnitTestCase {

    /** @var array Last mail wp_mail() was asked to send. */
    private $mail = [];

    public function set_up() {
        parent::set_up();

        if ( ! wpuf()->is_pro() ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        update_option( 'wpuf_pro_active_modules', [] );

        add_filter(
            'pre_wp_mail',
            function ( $short, $atts ) {
                $this->mail = $atts;

                return true;
            },
            10,
            2
        );
    }

    private function send( array $mails ) {
        update_option( 'wpuf_mails', $mails );

        $user   = self::factory()->user->create_and_get( [ 'user_login' => 'activ' . wp_rand(), 'role' => 'subscriber' ] );
        $method = new ReflectionMethod( Simple_Login::class, 'send_activation_email' );
        $method->setAccessible( true );
        $method->invoke( ( new ReflectionClass( Simple_Login::class ) )->newInstanceWithoutConstructor(), $user );

        return $this->mail;
    }

    public function test_custom_text_is_used_without_the_email_templates_module() {
        $mail = $this->send(
            [
                'account_activated_user_email_notification' => 'on',
                'account_activated_user_email_subject'      => 'Welcome aboard',
                'account_activated_user_email_body'         => 'Hello {username}, you are in.',
            ]
        );

        $this->assertSame( 'Welcome aboard', $mail['subject'] );
        $this->assertStringContainsString( 'you are in.', $mail['message'] );
    }

    public function test_switched_off_or_empty_custom_text_sends_the_default() {
        $off = $this->send(
            [
                'account_activated_user_email_notification' => 'off',
                'account_activated_user_email_subject'      => 'Welcome aboard',
                'account_activated_user_email_body'         => 'Hello {username}, you are in.',
            ]
        );

        $this->assertStringContainsString( 'Account has been activated', $off['subject'] );

        $empty = $this->send(
            [
                'account_activated_user_email_notification' => 'on',
                'account_activated_user_email_subject'      => 'Welcome aboard',
                'account_activated_user_email_body'         => '',
            ]
        );

        $this->assertStringContainsString( 'Account has been activated', $empty['subject'] );
    }
}
